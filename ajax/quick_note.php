<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    ajax/quick_note.php
 * \ingroup reedcrm
 * \brief   Quick note of the cards (#638): add a dated and signed entry to the public or private note of
 *          an object (see reedcrm_quicknote_elements()), and send back what the panel shows.
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', '1');
}

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_quicknote.lib.php';

global $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['errors', 'reedcrm@reedcrm']);

// Every message goes into the page as text, never as HTML: no entity encoding (transnoentitiesnoconv)
top_httphead('application/json');

/**
 * Stop with an error the panel prints under the text area.
 *
 * @param  string $error Translated message
 * @return void
 */
function reedcrm_quick_note_fail(string $error)
{
    echo json_encode(['success' => false, 'error' => $error]);
    exit;
}

// Adding to a note writes, it never rides on a GET, and always with the token of the card: main.inc.php
// only checks it when MAIN_SECURITY_CSRF_WITH_TOKEN is on
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    reedcrm_quick_note_fail('Method not allowed');
}
if (GETPOST('token', 'alpha') !== currentToken()) {
    reedcrm_quick_note_fail($langs->transnoentitiesnoconv('ErrorBadValueForParameter', 'token', 'CSRF'));
}

$element = GETPOST('element', 'aZ09');
$id      = GETPOSTINT('id');
$kind    = GETPOST('kind', 'aZ09');
// Plain text: the entry is escaped when it is written, whatever the editor of the note
$text    = trim((string) GETPOST('text', 'restricthtml'));
$text    = trim(dol_string_nohtmltag($text, 0, 'UTF-8', 0, 0));

if (GETPOST('action', 'aZ09') !== 'addnote' || !in_array($kind, ['public', 'private'], true)) {
    reedcrm_quick_note_fail($langs->transnoentitiesnoconv('ErrorBadParameters'));
}

$object = reedcrm_quicknote_fetch_object($element, $id);
if ($object === null) {
    reedcrm_quick_note_fail($langs->transnoentitiesnoconv('ErrorRecordNotFound'));
}

// The private note stays out of reach of the external users, as on the Notes tab
if (!reedcrm_quicknote_can_write($user, $object) || !in_array($kind, reedcrm_quicknote_kinds($user), true)) {
    reedcrm_quick_note_fail($langs->transnoentitiesnoconv('NotEnoughPermissions'));
}

if ($text === '') {
    reedcrm_quick_note_fail($langs->transnoentitiesnoconv('QuickNoteEmpty'));
}

if (reedcrm_quicknote_append($object, $kind, $text, $user) <= 0) {
    // A trigger that refuses the change gives its reason in errors, not in error (see call_trigger())
    $error = dol_string_nohtmltag($object->errorsToString(), 0);
    reedcrm_quick_note_fail($error !== '' ? $error : $langs->transnoentitiesnoconv('Error'));
}

// The badge of the Notes tab goes up when a note empty until now gets its first line
echo json_encode(['success' => true, 'tabcount' => reedcrm_quicknote_tab_count($object, $user)] + reedcrm_quicknote_state($object, $kind));

$db->close();
