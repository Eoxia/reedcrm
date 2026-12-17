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
 * \file    core/tpl/newsletter/newsletter_stats.tpl.php
 * \ingroup reedcrm
 * \brief   Tab "Statistics" of a newsletter, with the tiles, the chart and the cards of the home page of ReedCRM: one
 *          tile per figure (a click shows its recipients), openings and clicks day by day beside the links clicked,
 *          then the recipients, the ones who clicked first
 *
 * Variables from view/newsletter/newsletter_stats.php:
 * @var ReedcrmNewsletter $object     Newsletter
 * @var Translate         $langs      Translations
 * @var User              $user       User
 * @var DoliDB            $db         Database handler
 * @var string            $selfUrl    URL of the tab
 * @var string            $filter     Recipients shown: '', opened, notopened, clicked, unsubscribed
 * @var string            $param      Filter and limit of the links
 * @var int               $page       Page
 * @var int               $limit      Lines per page
 * @var array             $stats      Results, see ReedcrmNewsletter::getSendStats()
 * @var array             $timeline   Day by day, see reedcrm_newsletter_stats_timeline()
 * @var array             $links      Links clicked, see ReedcrmNewsletter::fetchClickedLinks()
 * @var int               $nbLines    Mails of the filter the user may see
 * @var array             $statsLines Mails of the page, see ReedcrmNewsletter::fetchStatsLines()
 */

// The chart draws in a fixed box stretched over the plot, as the one of the home page: a day is 100 units wide
$chartHeight = 300;
$isMeasured  = $stats['tracked'] > 0;
$isProject   = $object->target_type === ReedcrmNewsletter::TARGET_PROJECT;
$listAnchor  = '#reedcrm-newsletter-stats-recipients';
$filterUrl   = function (string $value) use ($selfUrl, $limit, $conf): string {
    return $selfUrl . ($value !== '' ? '&filter=' . $value : '') . ($limit !== (int) $conf->liste_limit ? '&limit=' . $limit : '');
};

$notMeasured = '<span class="opacitymedium">' . $langs->trans('NewsletterStatsNotMeasured') . '</span>';
$kpis        = [
    [
        'tone'   => 'revenue',
        'icon'   => 'fas fa-paper-plane',
        'title'  => $langs->trans('NewsletterStatsSent'),
        'value'  => (string) $stats['sent'],
        'detail' => $stats['errors'] > 0 ? reedcrm_newsletter_trans_count($langs, 'NewsletterStatsErrors', $stats['errors']) : (!empty($object->date_last_send) ? $langs->trans('NewsletterStatsLastSend', dol_print_date($object->date_last_send, 'day')) : ''),
        'filter' => '',
    ],
    [
        'tone'   => 'signed',
        'icon'   => 'fas fa-envelope-open',
        'title'  => $langs->trans('NewsletterStatsOpenRate'),
        'value'  => $isMeasured ? reedcrm_newsletter_rate_text($stats['opened'], $stats['tracked']) : '–',
        'detail' => $isMeasured ? reedcrm_newsletter_trans_count($langs, 'NewsletterStatsPeopleOf', $stats['opened'], (string) $stats['tracked']) : $notMeasured,
        'filter' => 'opened',
    ],
    [
        'tone'   => 'pipeline',
        'icon'   => 'fas fa-mouse-pointer',
        'title'  => $langs->trans('NewsletterStatsClickRate'),
        'value'  => $isMeasured ? reedcrm_newsletter_rate_text($stats['clicked'], $stats['tracked']) : '–',
        'detail' => $isMeasured ? reedcrm_newsletter_trans_count($langs, 'NewsletterStatsClickDetail', $stats['clicked'],reedcrm_newsletter_rate_text($stats['clicked'], $stats['opened'])) : $notMeasured,
        'filter' => 'clicked',
    ],
    [
        'tone'   => 'cash',
        'icon'   => 'fas fa-user-slash',
        'title'  => $langs->trans('NewsletterUnsubscribeRate'),
        'value'  => reedcrm_newsletter_rate_text($stats['unsubscribed'], $stats['sent']),
        'detail' => reedcrm_newsletter_trans_count($langs, 'NewsletterStatsPeople', $stats['unsubscribed']),
        'filter' => 'unsubscribed',
    ],
];

$filterLabels = [
    ''             => 'NewsletterStatsFilterAll',
    'opened'       => 'NewsletterStatsFilterOpened',
    'notopened'    => 'NewsletterStatsFilterNotOpened',
    'clicked'      => 'NewsletterStatsFilterClicked',
    'unsubscribed' => 'NewsletterStatsFilterUnsubscribed',
];
$nbColumns = 5 + ($isProject ? 1 : 0);
?>
<div class="reedcrm-home reedcrm-newsletter-stats">
    <?php if ($stats['sent'] === 0) : ?>
        <section class="reedcrm-home-card">
            <div class="reedcrm-home-empty"><i class="fas fa-paper-plane"></i><?php echo $langs->trans('NewsletterStatsNothingSent'); ?></div>
        </section>
    <?php else : ?>
        <div class="reedcrm-home__kpis">
            <?php foreach ($kpis as $kpi) : ?>
                <a class="reedcrm-home-kpi reedcrm-home-kpi--<?php echo $kpi['tone']; ?><?php echo $filter === $kpi['filter'] && $filter !== '' ? ' is-active' : ''; ?>" href="<?php echo dol_escape_htmltag($filterUrl($kpi['filter']) . $listAnchor); ?>">
                    <span class="reedcrm-home-kpi__head">
                        <span class="reedcrm-home-kpi__icon"><i class="<?php echo $kpi['icon']; ?>"></i></span>
                        <span class="reedcrm-home-kpi__title"><?php echo $kpi['title']; ?></span>
                    </span>
                    <span class="reedcrm-home-kpi__value"><?php echo dol_escape_htmltag($kpi['value']); ?></span>
                    <span class="reedcrm-home-kpi__detail"><?php echo $kpi['detail']; ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php // In clear: what the figures can and cannot say, a phone would never show the help of a picto ?>
        <div class="opacitymedium small reedcrm-newsletter-stats-help">
            <div><?php echo $langs->trans('NewsletterStatsOpenHelp'); ?></div>
            <?php if ($stats['sent'] > $stats['tracked']) : ?>
                <div><?php echo reedcrm_newsletter_trans_count($langs, 'NewsletterStatsUntracked', $stats['sent'] - $stats['tracked']); ?></div>
            <?php endif; ?>
            <?php if (!reedcrm_newsletter_tracking_enabled()) : ?>
                <div class="warning"><?php echo $langs->trans('NewsletterStatsTrackingOff'); ?></div>
            <?php endif; ?>
        </div>

        <div class="reedcrm-home__grid">
            <section class="reedcrm-home-card reedcrm-home-card--wide">
                <header class="reedcrm-home-card__header">
                    <h3 class="reedcrm-home-card__title"><i class="fas fa-chart-bar"></i><?php echo $langs->trans('NewsletterStatsChartTitle'); ?></h3>
                    <?php if (!empty($timeline)) : ?>
                        <span class="opacitymedium small"><?php echo $langs->trans('NewsletterStatsChartRange', dol_print_date($timeline['start'], 'day', 'tzuserrel'), dol_print_date($timeline['end'], 'day', 'tzuserrel')); ?></span>
                    <?php endif; ?>
                </header>
                <?php if (empty($timeline)) : ?>
                    <div class="reedcrm-home-empty"><i class="fas fa-chart-bar"></i><?php echo $langs->trans('NewsletterStatsNothingMeasured'); ?></div>
                <?php else : ?>
                    <div class="reedcrm-home-legend">
                        <span class="reedcrm-home-legend__item reedcrm-home-legend__item--current"><?php echo $langs->trans('NewsletterStatsOpenedPeople'); ?></span>
                        <span class="reedcrm-home-legend__item reedcrm-newsletter-stats-legend--clicked"><?php echo $langs->trans('NewsletterStatsClickedPeople'); ?></span>
                        <?php if ($timeline['firstFuture'] >= 0) : ?>
                            <span class="reedcrm-home-legend__item reedcrm-home-legend__item--future"><?php echo $langs->trans('HomeRevenueChartFuture'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="reedcrm-home-chart<?php echo count($timeline['buckets']) > 16 ? ' reedcrm-home-chart--daily' : ''; ?>">
                        <div class="reedcrm-home-chart__ticks">
                            <?php foreach ($timeline['ticks'] as $tick) : ?>
                                <span class="reedcrm-home-chart__tick"><?php echo $tick; ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="reedcrm-home-chart__plot">
                            <svg class="reedcrm-home-chart__bars" viewBox="0 0 <?php echo count($timeline['buckets']) * 100; ?> <?php echo $chartHeight; ?>" preserveAspectRatio="none" role="img" aria-label="<?php echo dol_escape_htmltag($langs->trans('NewsletterStatsChartTitle')); ?>">
                                <?php if ($timeline['firstFuture'] >= 0) : ?>
                                    <rect class="reedcrm-home-chart__future" x="<?php echo $timeline['firstFuture'] * 100; ?>" y="0" width="<?php echo (count($timeline['buckets']) - $timeline['firstFuture']) * 100; ?>" height="<?php echo $chartHeight; ?>"></rect>
                                <?php endif; ?>
                                <?php foreach ($timeline['buckets'] as $index => $bucket) :
                                    $openedHeight  = round($bucket['opened'] / $timeline['scale'] * $chartHeight, 1);
                                    $clickedHeight = round($bucket['clicked'] / $timeline['scale'] * $chartHeight, 1); ?>
                                    <rect class="reedcrm-home-chart__bar reedcrm-home-chart__bar--current" x="<?php echo $index * 100 + 16; ?>" y="<?php echo $chartHeight - $openedHeight; ?>" width="32" height="<?php echo $openedHeight; ?>"></rect>
                                    <rect class="reedcrm-home-chart__bar reedcrm-home-chart__bar--previous" x="<?php echo $index * 100 + 52; ?>" y="<?php echo $chartHeight - $clickedHeight; ?>" width="32" height="<?php echo $clickedHeight; ?>"></rect>
                                    <?php // The tooltip of the home page: the openings as its first line, the clicks as its second ?>
                                    <rect class="reedcrm-home-chart__hit" x="<?php echo $index * 100; ?>" y="0" width="100" height="<?php echo $chartHeight; ?>"
                                          data-index="<?php echo $index; ?>"
                                          data-heading="<?php echo dol_escape_htmltag(dol_ucfirst($bucket['heading'])); ?>"
                                          data-evolution=""
                                          data-title="<?php echo dol_escape_htmltag($langs->transnoentities('NewsletterStatsOpenedPeople')); ?>"
                                          data-current="<?php echo $bucket['isFuture'] ? dol_escape_htmltag($langs->transnoentities('HomeRevenueChartFuture')) : $bucket['opened']; ?>"
                                          data-previous-title="<?php echo $bucket['isFuture'] ? '' : dol_escape_htmltag($langs->transnoentities('NewsletterStatsClickedPeople')); ?>"
                                          data-previous="<?php echo $bucket['clicked']; ?>"></rect>
                                <?php endforeach; ?>
                            </svg>
                            <div class="reedcrm-home-chart__tooltip" hidden></div>
                        </div>
                        <div class="reedcrm-home-chart__axis">
                            <?php foreach ($timeline['buckets'] as $bucket) : ?>
                                <span><?php echo dol_escape_htmltag($bucket['label']); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <details class="reedcrm-home-chart__table">
                        <summary><?php echo $langs->trans('NewsletterStatsChartDetail'); ?></summary>
                        <div class="div-table-responsive-no-min">
                            <table class="noborder centpercent">
                                <tr class="liste_titre">
                                    <td><?php echo $langs->trans('Day'); ?></td>
                                    <td class="right"><?php echo $langs->trans('NewsletterStatsOpenedPeople'); ?></td>
                                    <td class="right"><?php echo $langs->trans('NewsletterStatsClickedPeople'); ?></td>
                                </tr>
                                <?php foreach ($timeline['buckets'] as $bucket) : ?>
                                    <?php if (!$bucket['isFuture']) : ?>
                                        <tr class="oddeven">
                                            <td><?php echo dol_escape_htmltag(dol_ucfirst($bucket['heading'])); ?></td>
                                            <td class="right"><?php echo $bucket['opened']; ?></td>
                                            <td class="right"><?php echo $bucket['clicked']; ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            </section>

            <section class="reedcrm-home-card reedcrm-home-card--narrow">
                <header class="reedcrm-home-card__header">
                    <h3 class="reedcrm-home-card__title"><i class="fas fa-link"></i><?php echo $langs->trans('NewsletterStatsLinksTitle'); ?></h3>
                </header>
                <?php if (!empty($links)) :
                    $maxClicks = max(array_column($links, 'clicks')); ?>
                    <div class="reedcrm-home-legend">
                        <span class="reedcrm-home-legend__item reedcrm-home-legend__item--amount"><?php echo $langs->trans('NewsletterStatsClicks'); ?></span>
                        <span class="reedcrm-home-legend__item reedcrm-home-legend__item--weighted"><?php echo $langs->trans('NewsletterStatsPeopleLegend'); ?></span>
                    </div>
                    <ul class="reedcrm-home-pipe reedcrm-newsletter-stats-links">
                        <?php foreach ($links as $link) :
                            $host = (string) parse_url($link['url'], PHP_URL_HOST);
                            $rest = substr($link['url'], (int) strpos($link['url'], $host) + strlen($host)); ?>
                            <li>
                                <a class="reedcrm-home-pipe__stage" href="<?php echo dol_escape_htmltag($link['url']); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo dol_escape_htmltag($link['url']); ?>">
                                    <span class="reedcrm-home-pipe__label reedcrm-newsletter-stats-link"><span class="reedcrm-newsletter-stats-link__host"><?php echo dol_escape_htmltag(preg_replace('/^www\./i', '', $host)); ?></span><span class="reedcrm-newsletter-stats-link__path"><?php echo dol_escape_htmltag($rest !== '/' ? $rest : ''); ?></span></span>
                                    <span class="reedcrm-home-pipe__amount"><?php echo reedcrm_newsletter_trans_count($langs, 'NewsletterStatsNbClicks', $link['clicks']); ?></span>
                                    <svg class="reedcrm-home-pipe__bar" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true">
                                        <rect class="reedcrm-home-pipe__amount-bar" width="<?php echo round($link['clicks'] / $maxClicks * 100, 1); ?>" height="10"></rect>
                                        <rect class="reedcrm-home-pipe__weighted-bar" width="<?php echo round($link['people'] / $maxClicks * 100, 1); ?>" height="10"></rect>
                                    </svg>
                                    <span class="reedcrm-home-pipe__weighted"><?php echo reedcrm_newsletter_trans_count($langs, 'NewsletterStatsPeople', $link['people']) . ' · ' . $langs->trans('NewsletterStatsLastClick', dol_print_date($link['last'], 'dayhour', 'tzuserrel')); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else : ?>
                    <div class="reedcrm-home-empty"><i class="fas fa-link"></i><?php echo $langs->trans($isMeasured ? 'NewsletterStatsNoClick' : 'NewsletterStatsNothingMeasured'); ?></div>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</div>

<?php if ($stats['sent'] > 0) : ?>
    <?php // A form for the number of lines per page of the list bar, which submits it ?>
    <form method="GET" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" id="reedcrm-newsletter-stats-recipients" class="reedcrm-newsletter-stats-recipients">
        <input type="hidden" name="id" value="<?php echo (int) $object->id; ?>">
        <?php if ($filter !== '') : ?>
            <input type="hidden" name="filter" value="<?php echo dol_escape_htmltag($filter); ?>">
        <?php endif; ?>
        <?php
        // The filters as the periods of the home page: a segmented row of links over the list
        $morehtmlright  = '<nav class="reedcrm-home-segmented reedcrm-newsletter-stats-filters" aria-label="' . dol_escape_htmltag($langs->trans('Filters')) . '">';
        foreach ($filterLabels as $value => $label) {
            $morehtmlright .= '<a class="reedcrm-home-segmented__item' . ($filter === $value ? ' is-active' : '') . '" href="' . dol_escape_htmltag($filterUrl($value) . $listAnchor) . '">' . $langs->trans($label) . '</a>';
        }
        $morehtmlright .= '</nav>';
        print_barre_liste($langs->trans('NewsletterStatsRecipientsTitle'), $page, $_SERVER['PHP_SELF'], '&id=' . $object->id . $param, '', '', '', count($statsLines), $nbLines, 'fontawesome_fa-users_fas', 0, $morehtmlright, '', $limit, 0, 0, 1);
        ?>
        <div class="div-table-responsive">
            <table class="noborder centpercent reedcrm-newsletter-stats-table">
                <tr class="liste_titre">
                    <th><?php echo $langs->trans('NewsletterRecipient'); ?></th>
                    <?php if ($isProject) : ?>
                        <th class="hideonsmartphone"><?php echo $langs->trans('Project'); ?></th>
                    <?php endif; ?>
                    <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterResultsSent'); ?></th>
                    <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterStatsOpenings'); ?></th>
                    <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterStatsClicks'); ?></th>
                    <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterUnsubscribes'); ?></th>
                </tr>
                <?php if (empty($statsLines)) : ?>
                    <tr class="oddeven">
                        <td colspan="<?php echo $nbColumns; ?>"><span class="opacitymedium"><?php echo $langs->trans('NoRecordFound'); ?></span></td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($statsLines as $line) : ?>
                    <?php $canOpen = reedcrm_newsletter_user_can_open_thirdparty($user, $db, (int) $line->fk_soc); ?>
                    <tr class="oddeven">
                        <td class="tdoverflowmax250">
                            <?php if (!empty($line->fk_contact)) : ?>
                                <?php $who = img_picto('', 'contact', 'class="pictofixedwidth"') . dol_escape_htmltag(dolGetFirstLastname((string) $line->firstname, (string) $line->lastname)); ?>
                                <?php echo $canOpen ? '<a href="' . DOL_URL_ROOT . '/contact/card.php?id=' . ((int) $line->fk_contact) . '">' . $who . '</a>' : $who; ?>
                            <?php elseif (!empty($line->fk_soc)) : ?>
                                <?php $who = img_picto('', 'company', 'class="pictofixedwidth"') . dol_escape_htmltag((string) $line->thirdparty_name); ?>
                                <?php echo $canOpen ? '<a href="' . DOL_URL_ROOT . '/societe/card.php?socid=' . ((int) $line->fk_soc) . '">' . $who . '</a>' : $who; ?>
                            <?php endif; ?>
                            <div class="small opacitymedium tdoverflowmax250"><?php echo dol_escape_htmltag($line->email); ?></div>
                            <?php // On a phone the opening and the clicks go under the address: their columns would leave the screen ?>
                            <div class="showonsmartphone wrapimp"><?php echo reedcrm_newsletter_engagement_html($line, $langs); ?></div>
                        </td>
                        <?php if ($isProject) : ?>
                            <td class="tdoverflowmax150 hideonsmartphone">
                                <?php if (!empty($line->fk_project)) : ?>
                                    <a href="<?php echo DOL_URL_ROOT . '/projet/card.php?id=' . ((int) $line->fk_project); ?>"><?php echo img_picto('', 'project', 'class="pictofixedwidth"') . dol_escape_htmltag((string) $line->project_ref); ?></a>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td class="nowraponall hideonsmartphone"><?php echo dol_print_date($line->date_send, 'dayhour'); ?></td>
                        <td class="nowraponall hideonsmartphone">
                            <?php if (empty($line->tracking)) : ?>
                                <span class="opacitymedium">–</span>
                            <?php elseif (!empty($line->date_open)) : ?>
                                <?php echo dol_print_date($line->date_open, 'dayhour'); ?>
                                <?php if ((int) $line->nb_open > 1) : ?>
                                    <span class="opacitymedium small">(<?php echo $langs->trans('NewsletterTimes', (int) $line->nb_open); ?>)</span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="opacitymedium"><?php echo $langs->trans('NewsletterNotOpened'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="nowraponall hideonsmartphone">
                            <?php if (!empty($line->date_click)) : ?>
                                <span class="badge badge-status4 badge-status"><?php echo reedcrm_newsletter_trans_count($langs, 'NewsletterStatsNbClicks', (int) $line->nb_click); ?></span>
                                <div class="small opacitymedium"><?php echo dol_print_date($line->date_click, 'dayhour'); ?></div>
                            <?php else : ?>
                                <span class="opacitymedium">–</span>
                            <?php endif; ?>
                        </td>
                        <td class="nowraponall hideonsmartphone">
                            <?php if (!empty($line->date_unsubscribe)) : ?>
                                <span class="warning"><?php echo dol_print_date($line->date_unsubscribe, 'day'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </form>
<?php endif; ?>
