<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/reedcrm_newsletter_tracking.lib.php
 * \ingroup reedcrm
 * \brief   Openings and clicks of the newsletter mails: an image of one pixel tells the opening, each link goes
 *          through a public page that counts the click then sends to the address. Both carry the line of the mail
 *          in the log and a key computed from it: nobody counts for a mail he did not receive, and the page of the
 *          clicks only sends to the addresses written in the mails
 */

/**
 * Status of a mail sent in the log, see ReedcrmNewsletter::SEND_STATUS_SENT: the public pages do not load the class
 */
const REEDCRM_NEWSLETTER_TRACKED_STATUS = 1;

/**
 * Whether the openings and the clicks of the newsletters are measured
 *
 * @return bool
 */
function reedcrm_newsletter_tracking_enabled(): bool
{
    return (bool) getDolGlobalInt('REEDCRM_NEWSLETTER_TRACKING', 1);
}

/**
 * Key of a link of measure: the line of the mail, its entity and, for a click, the address it goes to
 *
 * @param  string $type   open or click
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @param  string $url    Address of the link clicked, '' for the opening
 * @return string         Key
 */
function reedcrm_newsletter_tracking_key(string $type, int $sendId, int $entity, string $url = ''): string
{
    global $conf;

    $secret = !empty($conf->file->instance_unique_id) ? $conf->file->instance_unique_id : DOL_DOCUMENT_ROOT . getDolGlobalString('MAIN_INFO_SOCIETE_NOM');

    return substr(hash_hmac('sha256', 'reedcrm_newsletter_' . $type . '|' . $sendId . '|' . $entity . '|' . $url, $secret), 0, 32);
}

/**
 * Address put in a link of measure: in base64 for URLs, so that the firewall of Dolibarr does not read the
 * parameters of the address as its own
 *
 * @param  string $url Address
 * @return string
 */
function reedcrm_newsletter_tracking_encode_url(string $url): string
{
    return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
}

/**
 * Address read back from a link of measure
 *
 * @param  string $encoded Address in base64 for URLs
 * @return string          Address, '' when unreadable
 */
function reedcrm_newsletter_tracking_decode_url(string $encoded): string
{
    if ($encoded === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $encoded)) {
        return '';
    }
    $decoded = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true);

    return is_string($decoded) ? $decoded : '';
}

/**
 * Public URL of the image of opening of a mail
 *
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @return string         URL with the domain of the configuration, the mails are also sent by the cron
 */
function reedcrm_newsletter_open_url(int $sendId, int $entity): string
{
    $params = ['entity' => $entity, 's' => $sendId, 'k' => reedcrm_newsletter_tracking_key('open', $sendId, $entity)];

    return dol_buildpath('/reedcrm/public/newsletter/open.php', 3) . '?' . http_build_query($params, '', '&');
}

/**
 * Public URL a link of a mail goes through: the click is counted, then the page sends to the address
 *
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @param  string $url    Address of the link
 * @return string         URL with the domain of the configuration
 */
function reedcrm_newsletter_click_url(int $sendId, int $entity, string $url): string
{
    $params = ['entity' => $entity, 's' => $sendId, 'u' => reedcrm_newsletter_tracking_encode_url($url), 'k' => reedcrm_newsletter_tracking_key('click', $sendId, $entity, $url)];

    return dol_buildpath('/reedcrm/public/newsletter/click.php', 3) . '?' . http_build_query($params, '', '&');
}

/**
 * Put the measure in the HTML of a mail: its web links go through the page of the clicks, an image of one pixel
 * closes the body. The mail and phone links, the anchors and the pages of the newsletters themselves (unsubscribe)
 * are left as they are
 *
 * @param  string $html   HTML of the mail, filled in for its recipient
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @return string         HTML
 */
function reedcrm_newsletter_add_tracking(string $html, int $sendId, int $entity): string
{
    $ownPages = dol_buildpath('/reedcrm/public/newsletter/', 3);

    // href only after a space: data-href and the like are not links
    $html = (string) preg_replace_callback('/(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is', function ($matches) use ($sendId, $entity, $ownPages) {
        $url = trim(html_entity_decode($matches[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!preg_match('#^https?://#i', $url) || strpos($url, $ownPages) === 0) {
            return $matches[0];
        }

        return $matches[1] . $matches[2] . htmlspecialchars(reedcrm_newsletter_click_url($sendId, $entity, $url), ENT_QUOTES, 'UTF-8') . $matches[2];
    }, $html);

    // Shown and of the size it says: some mail clients do not load an image hidden or without size
    $pixel = '<img src="' . htmlspecialchars(reedcrm_newsletter_open_url($sendId, $entity), ENT_QUOTES, 'UTF-8') . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;margin:0;padding:0;">';
    if (stripos($html, '</body>') !== false) {
        return (string) preg_replace('#</body>#i', $pixel . '</body>', $html, 1);
    }

    return $html . $pixel;
}

/**
 * Count an opening of a mail: the first one keeps its date
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @return bool           Whether a mail measured got it
 */
function reedcrm_newsletter_record_open(DoliDB $db, int $sendId, int $entity): bool
{
    $now   = "'" . $db->idate(dol_now()) . "'";
    $sql   = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_newsletter_send SET nb_open = nb_open + 1, date_open = COALESCE(date_open, ' . $now . ')';
    $sql  .= ' WHERE rowid = ' . $sendId . ' AND entity = ' . $entity . ' AND tracking = 1 AND status = ' . REEDCRM_NEWSLETTER_TRACKED_STATUS;
    $resql = $db->query($sql);

    return $resql && $db->affected_rows($resql) > 0;
}

/**
 * Count a click on a link of a mail. A click tells the mail was opened, even when its images were not loaded:
 * the opening is counted then if it was not yet
 *
 * @param  DoliDB $db     Database handler
 * @param  int    $sendId Line of the mail in the log
 * @param  int    $entity Entity of the newsletter
 * @param  string $url    Address of the link
 * @return bool           Whether a mail measured got it
 */
function reedcrm_newsletter_record_click(DoliDB $db, int $sendId, int $entity, string $url): bool
{
    $sql   = 'SELECT fk_newsletter FROM ' . MAIN_DB_PREFIX . 'reedcrm_newsletter_send';
    $sql  .= ' WHERE rowid = ' . $sendId . ' AND entity = ' . $entity . ' AND tracking = 1 AND status = ' . REEDCRM_NEWSLETTER_TRACKED_STATUS;
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;
    if (!$obj) {
        return false;
    }

    $now = "'" . $db->idate(dol_now()) . "'";
    $db->begin();

    $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'reedcrm_newsletter_click (entity, fk_newsletter, fk_send, url, url_hash, date_click)';
    $sql .= ' VALUES (' . $entity . ', ' . ((int) $obj->fk_newsletter) . ', ' . $sendId . ", '" . $db->escape($url) . "', '" . md5($url) . "', " . $now . ')';
    $ok   = (bool) $db->query($sql);

    $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_newsletter_send SET nb_click = nb_click + 1, date_click = COALESCE(date_click, ' . $now . '),';
    $sql .= ' date_open = COALESCE(date_open, ' . $now . '), nb_open = CASE WHEN nb_open = 0 THEN 1 ELSE nb_open END';
    $sql .= ' WHERE rowid = ' . $sendId;
    $ok   = $ok && $db->query($sql);

    if (!$ok) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        $db->rollback();
        return false;
    }
    $db->commit();

    return true;
}

/**
 * Part of a whole as a rate: "12.5 %", "–" when there is no whole
 *
 * @param  int    $part  Part
 * @param  int    $total Whole
 * @return string
 */
function reedcrm_newsletter_rate_text(int $part, int $total): string
{
    return $total > 0 ? price(round(100 * $part / $total, 1), 0, '', 0, -1, 1) . ' %' : '–';
}

/**
 * Translation of a count, singular or plural: the key ends with "Plural" past one ("1 person", "2 people")
 *
 * @param  Translate $langs Translations
 * @param  string    $key   Key of the singular
 * @param  int       $count Count, the first parameter of the text
 * @param  mixed     ...$more Other parameters of the text
 * @return string
 */
function reedcrm_newsletter_trans_count(Translate $langs, string $key, int $count, ...$more): string
{
    return $langs->trans($key . ($count > 1 ? 'Plural' : ''), (string) $count, ...$more);
}

/**
 * Openings and clicks of a mail of the log, under its status: "Opened on …", "Clicked 2 times". Nothing for a mail
 * that left without the measure
 *
 * @param  object    $line  Line of the log, with tracking, date_open, nb_open, date_click, nb_click
 * @param  Translate $langs Translations
 * @return string           HTML
 */
function reedcrm_newsletter_engagement_html(object $line, Translate $langs): string
{
    if (empty($line->tracking) || (int) ($line->status ?? REEDCRM_NEWSLETTER_TRACKED_STATUS) !== REEDCRM_NEWSLETTER_TRACKED_STATUS) {
        return '';
    }

    if (empty($line->date_open)) {
        return '<div class="small opacitymedium reedcrm-newsletter-engagement">' . img_picto('', 'fontawesome_fa-envelope_far', 'class="pictofixedwidth"') . $langs->trans('NewsletterNotOpened') . '</div>';
    }

    $html  = '<div class="small reedcrm-newsletter-engagement reedcrm-newsletter-engagement--opened">';
    $html .= img_picto('', 'fontawesome_fa-envelope-open_far', 'class="pictofixedwidth"') . $langs->trans('NewsletterOpenedOn', dol_print_date($line->date_open, 'dayhour'));
    if ((int) $line->nb_open > 1) {
        $html .= ' <span class="opacitymedium">(' . $langs->trans('NewsletterTimes', (int) $line->nb_open) . ')</span>';
    }
    $html .= '</div>';
    if (!empty($line->date_click)) {
        $html .= '<div class="small reedcrm-newsletter-engagement reedcrm-newsletter-engagement--clicked">';
        $html .= img_picto('', 'fontawesome_fa-mouse-pointer_fas', 'class="pictofixedwidth"') . $langs->trans('NewsletterClickedOn', dol_print_date($line->date_click, 'dayhour'));
        if ((int) $line->nb_click > 1) {
            $html .= ' <span class="opacitymedium">(' . $langs->trans('NewsletterTimes', (int) $line->nb_click) . ')</span>';
        }
        $html .= '</div>';
    }

    return $html;
}

/**
 * Step between the lines of a chart of people: 1, 2, 5, 10, 20, 50…, never a half person
 *
 * @param  int $max Highest value of the chart
 * @return int      Step, four steps reach the highest value
 */
function reedcrm_newsletter_chart_step(int $max): int
{
    $rawStep = max(1, $max / 4);
    $magnitude = (int) pow(10, floor(log10($rawStep)));
    foreach ([1, 2, 5, 10] as $factor) {
        if ($rawStep <= $factor * $magnitude) {
            return $factor * $magnitude;
        }
    }

    return 10 * $magnitude;
}

/**
 * People who opened and who clicked, day by day, for the chart of the tab "Statistics". A newsletter sent on a date
 * shows the days after its sending, at least two weeks (the days to come shaded); one that sends after the creation
 * or a reminder shows the last 30 days
 *
 * @param  ReedcrmNewsletter $object Newsletter
 * @param  Translate         $langs  Translations
 * @return array{}|array{buckets: list<array{label: string, heading: string, opened: int, clicked: int, isFuture: bool}>, scale: int, ticks: list<string>, firstFuture: int, isOneShot: bool, start: int, end: int} Empty when no mail was measured
 */
function reedcrm_newsletter_stats_timeline(ReedcrmNewsletter $object, Translate $langs): array
{
    $dates = $object->fetchEngagementDates();
    if ($dates['first_send'] <= 0) {
        return [];
    }

    // Days of the user: an opening at 0:30 in Paris is on the day it was read, whatever the zone of the server
    $now      = dol_now();
    $dayKey   = function (int $date): string {
        return dol_print_date($date, '%Y-%m-%d', 'tzuserrel');
    };
    $dayStart = function (int $date) use ($dayKey): int {
        list($year, $month, $day) = array_map('intval', explode('-', $dayKey($date)));
        return (int) dol_mktime(0, 0, 0, $month, $day, $year, 'tzuserrel');
    };

    $opened  = [];
    $clicked = [];
    $last    = 0;
    foreach ($dates['lines'] as $line) {
        if ($line['date_open'] > 0) {
            $opened[$dayKey($line['date_open'])] = ($opened[$dayKey($line['date_open'])] ?? 0) + 1;
            $last = max($last, $line['date_open']);
        }
        if ($line['date_click'] > 0) {
            $clicked[$dayKey($line['date_click'])] = ($clicked[$dayKey($line['date_click'])] ?? 0) + 1;
            $last = max($last, $line['date_click']);
        }
    }

    $isOneShot = !$object->isAfterCreation() && !$object->isRecurring();
    if ($isOneShot) {
        $start  = $dayStart($dates['first_send']);
        $nbDays = 14;
        if ($last > 0) {
            $nbDays = (int) min(30, max($nbDays, floor(($dayStart($last) - $start) / 86400) + 1));
        }
    } else {
        $nbDays = 30;
        $start  = $dayStart((int) dol_time_plus_duree($now, -($nbDays - 1), 'd'));
    }

    $buckets = [];
    $max     = 0;
    for ($i = 0; $i < $nbDays; $i++) {
        $day      = (int) dol_time_plus_duree($start, $i, 'd');
        // Named from its middle: a change of hour between the zones of the server and of the user moves its start
        $noon      = $day + 12 * 3600;
        $key       = $dayKey($noon);
        $isFuture  = $day > $now;
        $nbOpened  = $opened[$key] ?? 0;
        $nbClick   = $clicked[$key] ?? 0;
        $buckets[] = [
            'label'    => (string) (int) dol_print_date($noon, '%d', 'tzuserrel'),
            'heading'  => dol_print_date($noon, '%A %d %B', 'tzuserrel'),
            'opened'   => $nbOpened,
            'clicked'  => $nbClick,
            'isFuture' => $isFuture,
        ];
        $max = max($max, $nbOpened, $nbClick);
    }

    $step  = reedcrm_newsletter_chart_step($max);
    $ticks = [];
    for ($i = 4; $i >= 0; $i--) {
        $ticks[] = (string) ($step * $i);
    }
    $futureRows = array_filter(array_column($buckets, 'isFuture'));

    return [
        'buckets'     => $buckets,
        'scale'       => $step * 4,
        'ticks'       => $ticks,
        'firstFuture' => !empty($futureRows) ? (int) array_key_first($futureRows) : -1,
        'isOneShot'   => $isOneShot,
        'start'       => $start,
        'end'         => (int) dol_time_plus_duree($start, $nbDays - 1, 'd'),
    ];
}
