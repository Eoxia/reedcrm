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
 * \file    public/newsletter/click.php
 * \ingroup reedcrm
 * \brief   Page the links of the newsletter mails go through: the click is counted, then the page sends to the address
 *
 * The link carries the line of the mail in the log, the address and a key computed from both: the page sends only to
 * an address written in a mail, it cannot be used to send anyone anywhere. A link altered shows a page that says so,
 * without the address. A HEAD request, as the link checkers of the mail servers send, is sent on without counting
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', 1);
}
if (!defined('NOLOGIN')) {     // This means this output page does not require to be logged
    define('NOLOGIN', 1);
}
if (!defined('NOCSRFCHECK')) { // A link of a mail has no token, the key guards the page
    define('NOCSRFCHECK', 1);
}
if (!defined('NOIPCHECK')) {   // Do not check IP defined into conf $dolibarr_main_restrict_ip
    define('NOIPCHECK', 1);
}
if (!defined('NOBROWSERNOTIF')) {
    define('NOBROWSERNOTIF', 1);
}
if (!defined('NOSESSION')) {   // One session per click would fill the folder of the sessions
    define('NOSESSION', 1);
}

// The entity of the newsletter, needed before the configuration is loaded, as on the public pages of Dolibarr
$entity = (!empty($_GET['entity']) && is_scalar($_GET['entity']) ? (int) $_GET['entity'] : 1);
if ($entity > 0) {
    define('DOLENTITY', $entity);
}

// Dolibarr environment, without saturne.main.inc.php: its check of the modules sends anyone to the login page of
// Dolibarr when ReedCRM is off in the entity of the link
$res = 0;
if (!empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
    $res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'] . '/main.inc.php';
}
if (!$res && file_exists(__DIR__ . '/../../../../main.inc.php')) {
    $res = @include __DIR__ . '/../../../../main.inc.php';
}
if (!$res && file_exists(__DIR__ . '/../../../main.inc.php')) {
    $res = @include __DIR__ . '/../../../main.inc.php';
}
if (!$res) {
    die('Include of main fails');
}

$moduleName          = 'ReedCRM';
$moduleNameLowerCase = 'reedcrm';
$moduleNameUpperCase = 'REEDCRM';
dol_include_once('/saturne/lib/saturne_functions.lib.php');

require_once __DIR__ . '/../../lib/reedcrm_newsletter_tracking.lib.php';

global $conf, $db, $langs;

$sendId = is_scalar($_GET['s'] ?? null) ? (int) $_GET['s'] : 0;
$key    = is_scalar($_GET['k'] ?? null) ? (string) $_GET['k'] : '';
$url    = reedcrm_newsletter_tracking_decode_url(is_scalar($_GET['u'] ?? null) ? (string) $_GET['u'] : '');
$entity = (int) $conf->entity;

// Only a web address, and only the one the key was made for
$isValid = isModEnabled('reedcrm') && $sendId > 0 && $key !== '' && preg_match('#^https?://#i', $url)
    && hash_equals(reedcrm_newsletter_tracking_key('click', $sendId, $entity, $url), $key);

if ($isValid) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        reedcrm_newsletter_record_click($db, $sendId, $entity, $url);
    }
    $db->close();

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    header('Location: ' . $url, true, 302);
    exit;
}

/*
 * View
 */

$langs->loadLangs(['main', 'mails', 'reedcrm@reedcrm']);
http_response_code(404);

$title = $langs->trans('NewsletterLinkInvalidTitle');
if (function_exists('saturne_header')) {
    saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'page-public-card page-public-newsletter-unsubscribe');
} else {
    top_htmlhead('', $title, 0, 0, [], [], 0, 0);
    print '<body class="page-public-card page-public-newsletter-unsubscribe">';
}

require __DIR__ . '/../../core/tpl/newsletter/newsletter_link_invalid.tpl.php';

llxFooter('', 'public');
$db->close();
