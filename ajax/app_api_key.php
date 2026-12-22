<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    ajax/app_api_key.php
 * \ingroup reedcrm
 * \brief   API key of the logged in user, for the Android app of ReedCRM. The app shows the App of ReedCRM, where the
 *          user logs in as usual, then reads his key here with the cookie of that session: the screen of the car
 *          calls the API with it, and nobody has to copy a key from the user card. A user without a key gets one,
 *          if he may manage it on his own card.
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
if (!defined('NOREQUIREAJAX')) {
    define('NOREQUIREAJAX', '1');
}

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

global $db, $langs, $user;

$langs->loadLangs(['reedcrm@reedcrm']);

top_httphead('application/json');
// A credential: never kept by a cache on the way
header('Cache-Control: no-store');

/**
 * Stop with an error the app shows as is.
 *
 * @param  int    $status HTTP status
 * @param  string $code   Machine code the app may act upon
 * @param  string $error  Translated message
 * @return void
 */
function reedcrm_app_api_key_fail(int $status, string $code, string $error)
{
    http_response_code($status);
    echo json_encode(['success' => false, 'code' => $code, 'error' => $error]);
    exit;
}

// Only the app asks for it: a header a page of another site cannot add without a CORS preflight, which this page
// never answers. Without it a link or an image elsewhere could make a key for the logged in user
if (($_SERVER['HTTP_X_REEDCRM_APP'] ?? '') !== '1') {
    reedcrm_app_api_key_fail(400, 'not_the_app', 'Missing X-ReedCRM-App header');
}

if (!isModEnabled('api')) {
    reedcrm_app_api_key_fail(409, 'api_disabled', $langs->transnoentitiesnoconv('ReedcrmAppApiDisabled'));
}
// Keys kept in the token table (several per user, by entity) are not handled yet: the app says so
if (getDolGlobalString('API_IN_TOKEN_TABLE')) {
    reedcrm_app_api_key_fail(409, 'token_table', $langs->transnoentitiesnoconv('ReedcrmAppApiTokenTable'));
}
// The right the user card asks to show or change one's own key
if (!$user->admin && !$user->hasRight('user', 'self', 'password')) {
    reedcrm_app_api_key_fail(403, 'no_right', $langs->transnoentitiesnoconv('ReedcrmAppApiNoRight'));
}

// Fetched again: the logged in user object carries the rights and the state of the page
$self = new User($db);
if ($self->fetch($user->id) <= 0) {
    reedcrm_app_api_key_fail(500, 'error', $self->error ?: 'Fetch of the user fails');
}

$generated = false;
if (empty($self->api_key)) {
    // As the generate button of the user card, saved as the card saves it (encrypted, USER_MODIFY trigger)
    $self->api_key = getRandomPassword(true);
    if ($self->update($user) < 0) {
        reedcrm_app_api_key_fail(500, 'error', $self->error ?: 'Update of the user fails');
    }
    $generated = true;
    dol_syslog('reedcrm app: API key generated for user ' . $self->login, LOG_NOTICE);
}

echo json_encode(['success' => true, 'api_key' => $self->api_key, 'login' => $self->login, 'generated' => $generated]);
