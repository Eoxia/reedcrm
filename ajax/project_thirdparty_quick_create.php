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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file    ajax/project_thirdparty_quick_create.php
 * \ingroup reedcrm
 * \brief   Third party created from the banner of an opportunity without one (#634), with the details typed in the modal
 *          opened by the "+" next to "Assign a third party", then linked to the opportunity. The banner shows it in place.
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
require_once __DIR__ . '/../lib/reedcrm_project_thirdparty.lib.php';

global $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['companies', 'errors', 'projects', 'reedcrm@reedcrm']);

// Every message goes into the page as text, never as HTML: no entity encoding (transnoentitiesnoconv)
top_httphead('application/json');

// What the core prints while creating would break the JSON: held, then dropped before the answer
ob_start();
$outputLevel = ob_get_level();

/**
 * Send the answer, alone: whatever was printed before it is dropped
 *
 * @param  array<string,mixed> $answer      Answer
 * @param  int                 $outputLevel Level of the output buffer opened for the answer
 * @return void
 */
function reedcrm_project_thirdparty_quick_create_answer(array $answer, int $outputLevel)
{
    while (ob_get_level() >= $outputLevel && ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode($answer);
}

/**
 * Stop with an error the modal shows
 *
 * @param  string $error       Translated message
 * @param  int    $outputLevel Level of the output buffer opened for the answer
 * @return void
 */
function reedcrm_project_thirdparty_quick_create_fail(string $error, int $outputLevel)
{
    reedcrm_project_thirdparty_quick_create_answer(['success' => false, 'error' => $error], $outputLevel);
    exit;
}

// A creation writes, it never rides on a GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    reedcrm_project_thirdparty_quick_create_fail('Method not allowed', $outputLevel);
}
if (GETPOST('token', 'alpha') !== currentToken()) {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('ErrorBadValueForParameter', 'token', 'CSRF'), $outputLevel);
}

$projectId = GETPOSTINT('projectid');
$project   = new Project($db);
if ($projectId <= 0 || $project->fetch($projectId) <= 0) {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('ErrorRecordNotFound'), $outputLevel);
}
if (!reedcrm_project_can_quick_create_thirdparty($user, $project)) {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('NotEnoughPermissions'), $outputLevel);
}
// Given one meanwhile, from another tab or by someone else: the reloaded page shows it
if ($project->socid > 0) {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('ThirdPartyQuickCreateAlreadyLinked'), $outputLevel);
}

// Prospect / customer type, as the select of the modal offers it: neither (0), customer (1), prospect (2) or both (3)
$client = GETPOSTINT('client');
$fields = [
    'name'   => trim(GETPOST('name', 'alphanohtml')),
    'client' => (string) (in_array($client, [0, 1, 2, 3], true) ? $client : 2),
    'phone'  => trim(GETPOST('phone', 'alphanohtml')),
    'email'  => trim(GETPOST('email', 'custom', 0, FILTER_SANITIZE_EMAIL)),
    'url'    => trim(GETPOST('url', 'custom', 0, FILTER_SANITIZE_URL)),
];
if ($fields['name'] === '') {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('ErrorFieldRequired', $langs->transnoentitiesnoconv('ThirdPartyName')), $outputLevel);
}
if ($fields['email'] !== '' && !isValidEmail($fields['email'])) {
    reedcrm_project_thirdparty_quick_create_fail($langs->transnoentitiesnoconv('ErrorBadEMail', $fields['email']), $outputLevel);
}

$project->fetch_optionals();
$res = reedcrm_project_quick_create_thirdparty($db, $project, $fields, $user);
if (empty($res['success'])) {
    reedcrm_project_thirdparty_quick_create_fail($res['error'] ?: $langs->transnoentitiesnoconv('ThirdPartyQuickCreateError'), $outputLevel);
}

$res['message'] = $langs->transnoentitiesnoconv('ThirdPartyQuickCreated', $res['new_company_name']);
reedcrm_project_thirdparty_quick_create_answer($res, $outputLevel);

$db->close();
