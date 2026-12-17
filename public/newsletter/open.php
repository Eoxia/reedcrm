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
 * \file    public/newsletter/open.php
 * \ingroup reedcrm
 * \brief   Image of one pixel at the end of the newsletter mails: loaded, it counts the opening of the mail
 *
 * The image carries the line of the mail in the log and a key computed from it. It is answered the same way whatever
 * happens (link altered, module off): a mail client gets an image, never an error. A HEAD request, as the link
 * checkers of the mail servers send, counts nothing
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
    define('NOREQUIREAJAX', 1);
}
if (!defined('NOREQUIRETRAN')) {
    define('NOREQUIRETRAN', 1);
}
if (!defined('NOLOGIN')) {     // This means this output page does not require to be logged
    define('NOLOGIN', 1);
}
if (!defined('NOCSRFCHECK')) { // A mail client loads an image, it has no token
    define('NOCSRFCHECK', 1);
}
if (!defined('NOIPCHECK')) {   // Do not check IP defined into conf $dolibarr_main_restrict_ip
    define('NOIPCHECK', 1);
}
if (!defined('NOBROWSERNOTIF')) {
    define('NOBROWSERNOTIF', 1);
}
if (!defined('NOSESSION')) {   // One session per mail opened would fill the folder of the sessions
    define('NOSESSION', 1);
}

// The entity of the newsletter, needed before the configuration is loaded, as on the public pages of Dolibarr
$entity = (!empty($_GET['entity']) && is_scalar($_GET['entity']) ? (int) $_GET['entity'] : 1);
if ($entity > 0) {
    define('DOLENTITY', $entity);
}

// Dolibarr environment, without saturne.main.inc.php: the image must answer even when ReedCRM is off in the entity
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

require_once __DIR__ . '/../../lib/reedcrm_newsletter_tracking.lib.php';

global $conf, $db;

$sendId = is_scalar($_GET['s'] ?? null) ? (int) $_GET['s'] : 0;
$key    = is_scalar($_GET['k'] ?? null) ? (string) $_GET['k'] : '';
$entity = (int) $conf->entity;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isModEnabled('reedcrm') && $sendId > 0 && $key !== '' && hash_equals(reedcrm_newsletter_tracking_key('open', $sendId, $entity), $key)) {
    reedcrm_newsletter_record_open($db, $sendId, $entity);
}

$db->close();

// A transparent GIF of one pixel, never kept: each opening asks again
header('Content-Type: image/gif');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Robots-Tag: noindex, nofollow');
print base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
