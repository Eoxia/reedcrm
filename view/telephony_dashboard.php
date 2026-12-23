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
 * \file    view/telephony_dashboard.php
 * \ingroup reedcrm
 * \brief   Page with the dashboard of the telephony: calls answered and missed, busy hours, callers to call back, lines and services
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load Saturne libraries
dol_include_once('/saturne/class/saturnedashboard.class.php');

// Load ReedCRM libraries
require_once __DIR__ . '/../class/reedcrmkeyyomanager.class.php';
require_once __DIR__ . '/../class/reedcrmmissedcalllist.class.php';
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';
require_once __DIR__ . '/../lib/reedcrm_call_list.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $moduleName, $moduleNameLowerCase, $user;

// Load translation files required by the page
saturne_load_langs(['agenda', 'companies', 'commercial']);

// Get parameters
$action = GETPOST('action', 'aZ09');

// Initialize technical objects
$dashboard = new SaturneDashboard($db, $moduleNameLowerCase);
$object    = null;

// The CSV export of a graph writes in the temp directory of the module, dashboard_actions.tpl.php reads that name
$upload_dir = $conf->$moduleNameLowerCase->multidir_output[$conf->entity ?? 1];

$hookmanager->initHooks([$moduleNameLowerCase . 'telephonydashboard', 'globalcard']);

// Security check - Protection if external user
$permissionToRead = $user->hasRight($moduleNameLowerCase, 'dashboard', 'telephony');
saturne_check_access($permissionToRead);

/*
 * Actions
 */

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    // Actions adddashboardinfo, closedashboardinfo, dashboardfilter, generate_csv
    require_once dol_buildpath('/saturne/core/tpl/actions/dashboard_actions.tpl.php');
}

/*
 * View
 */

$title   = $langs->transnoentities('TelephonyDashboard');
$helpUrl = 'FR:Module_' . $moduleName;

// The first body class lets the wide lists of the dashboard scroll in their own box instead of stretching the page, the
// second one keeps the callers to call back on the first screen
saturne_header(0, '', $title, $helpUrl, '', 0, 0, [], [], '', 'reedcrm-steering-dashboard reedcrm-telephony-dashboard');

$morehtmlright = '';

// The callers to call back below are the lines of the call list: both tell the same
$missedCallList = new ReedcrmMissedCallList($db);
$missedCallList->sync();
$callList       = new CallList($db);
$callListId     = $missedCallList->getListId();
if ($callListId > 0 && $callList->fetch($callListId) > 0 && reedcrm_call_list_user_can_read($user, $callList) && reedcrm_feature_enabled('calllist')) {
    $morehtmlright .= '<a class="butAction" href="' . dol_buildpath('/reedcrm/view/call_list_card.php', 1) . '?id=' . $callListId . '">' . $langs->transnoentities('CallList') . '</a>';
}
if ($user->admin) {
    $morehtmlright .= '<a class="butAction" href="' . dol_buildpath('/reedcrm/admin/call_notifications.php', 1) . '">' . $langs->transnoentities('TelephonyLines') . '</a>';
}

print load_fiche_titre($title, $morehtmlright, 'fontawesome_fa-phone-volume_fas_#63ACC9');

// Told where the calls wrongly shown as missed are: nobody looks at the scheduled jobs
if (ReedcrmKeyyoManager::isLate()) {
    print info_admin($langs->trans('KeyyoManagerLate'), 0, 0, '1', 'warning');
}

print '<div class="fichecenter">';

$phoneCall = new ReedcrmPhoneCall($db);
if (empty($phoneCall->getLines())) {
    // Nothing was ever received: figures all at zero would read as a quiet day
    print '<div class="info">' . $langs->trans('TelephonyNoLineYet') . '</div>';
} else {
    $dashboard->show_dashboard(['LoadTelephonyDashboard' => 1]);

    // A period without call leaves nothing below the filters, which reads as a fault. The block is printed even when empty: a
    // change of filter replaces it with the one of its answer
    print '<div id="reedcrm-telephony-no-call">';
    if (class_exists('ReedcrmTelephonyDashboard') && ReedcrmTelephonyDashboard::$periodCallCount === 0) {
        print '<div class="opacitymedium center margintoponly marginbottomonly">' . $langs->trans('TelephonyNoCallInPeriod') . '</div>';
    }
    print '</div>';

    // Side modal the buttons of the missed calls open
    if (isModEnabled('agenda')) {
        require __DIR__ . '/../core/tpl/view/eventpro/eventpro_modal.tpl.php';
    }
}

print '</div>';

// End of page
llxFooter();
$db->close();
