<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    admin/setup.php
 * \ingroup reedcrm
 * \brief   ReedCRM setup page.
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

if (isModEnabled('project')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';
}
if (isModEnabled('societe')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formcompany.class.php';
}
if (isModEnabled('agenda')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formactions.class.php';
}
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

require_once __DIR__ . '/../lib/reedcrm.lib.php';
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../lib/reedcrm_todo.lib.php';

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin', 'categories']);

// Get parameters
$action     = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');

// Initialize view objects
$form = new Form($db);
if (isModEnabled('project')) {
    $formproject = new FormProjets($db);
}
if (isModEnabled('societe')) {
    $formcompany = new FormCompany($db);
}
if (isModEnabled('agenda')) {
    $formactions = new FormActions($db);
}

// Security check - Protection if external user
$permissiontoread = $user->hasRight('reedcrm', 'adminpage', 'read');
saturne_check_access($permissiontoread);

/*
 * Actions
 */

if ($action == 'set_config') {
    $projectOpportunityStatus = GETPOST('project_opportunity_status');
    $projectOpportunityAmount = GETPOST('project_opportunity_amount');
    $client                   = GETPOST('client');
    $taskLabel                = GETPOST('task_label');
    $timespent                = GETPOST('timespent');
    $typeEvent                = GETPOST('actioncode');
    $statusEvent              = (GETPOST('status') == 'NA' ? -1 : GETPOST('status'));
    $quickEventLabelLength    = GETPOST('quick_event_label_length');

    if (!empty($projectOpportunityStatus)) {
        dolibarr_set_const($db, 'REEDCRM_PROJECT_OPPORTUNITY_STATUS_VALUE', $projectOpportunityStatus, 'integer', 0, '', $conf->entity);
    }
    if ($projectOpportunityAmount >= 0) {
        dolibarr_set_const($db, 'REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VALUE', $projectOpportunityAmount, 'integer', 0, '', $conf->entity);
    }
    if (!empty($client)) {
        dolibarr_set_const($db, 'REEDCRM_THIRDPARTY_CLIENT_VALUE', $client, 'integer', 0, '', $conf->entity);
    }
    if (!empty($taskLabel)) {
        dolibarr_set_const($db, 'REEDCRM_TASK_LABEL_VALUE', $taskLabel, 'chaine', 0, '', $conf->entity);
    }
    if ($timespent >= 0) {
        dolibarr_set_const($db, 'REEDCRM_TASK_TIMESPENT_VALUE', $timespent, 'chaine', 0, '', $conf->entity);
    }
    if (!empty($typeEvent)) {
        dolibarr_set_const($db, 'REEDCRM_EVENT_TYPE_CODE_VALUE', $typeEvent, 'chaine', 0, '', $conf->entity);
    }
    if (!empty($quickEventLabelLength)) {
        dolibarr_set_const($db, 'REEDCRM_EVENT_LABEL_MAX_LENGTH_VALUE', $quickEventLabelLength, 'integer', 0, '', $conf->entity);
    }
    dolibarr_set_const($db, 'REEDCRM_EVENT_STATUS_VALUE', $statusEvent, 'integer', 0, '', $conf->entity);
    foreach (array_keys(reedcrm_get_event_default_durations()) as $relaunchTypeKey) {
        if (GETPOSTISSET('event_duration_' . $relaunchTypeKey)) {
            dolibarr_set_const($db, 'REEDCRM_EVENT_DURATION_' . strtoupper($relaunchTypeKey), max(0, GETPOSTINT('event_duration_' . $relaunchTypeKey)), 'integer', 0, '', $conf->entity);
        }
    }

    $projectCommercialInherit = GETPOST('project_commercial_inherit', 'int');
    dolibarr_set_const($db, 'REEDCRM_PROJECT_COMMERCIAL_INHERIT', $projectCommercialInherit, 'integer', 0, '', $conf->entity);

    setEventMessage('SavedConfig');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'set_config_quick_close') {
    $delayUnit   = GETPOST('quick_close_delay_unit', 'aZ09') === 'd' ? 'd' : 'm';
    $delayValue  = GETPOSTINT('quick_close_delay_value');
    $delayMonths = GETPOSTINT('quick_close_delay_months');

    if ($delayValue < 1) {
        $delayValue = 1;
    }
    if ($delayMonths < 1) {
        $delayMonths = 1;
    }

    dolibarr_set_const($db, 'REEDCRM_QUICK_CLOSE_DELAY_UNIT', $delayUnit, 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_QUICK_CLOSE_DELAY_VALUE', $delayValue, 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_QUICK_CLOSE_DELAY_MONTHS', $delayMonths, 'integer', 0, '', $conf->entity);

    setEventMessage('SavedConfig');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'set_config_todo_relaunch') {
    dolibarr_set_const($db, 'REEDCRM_TODO_RELAUNCH_DURATION', min(240, max(0, GETPOSTINT('todo_relaunch_duration'))), 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_TODO_RELAUNCH_PER_DAY', min(100, max(0, GETPOSTINT('todo_relaunch_per_day'))), 'integer', 0, '', $conf->entity);

    setEventMessage('SavedConfig');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'add_api_quick_affected_user') {
    $config = getDolGlobalString('REEDCRM_API_QUICK_CREATIONS');
    $config = json_decode($config, true);
    if (!is_array($config)) {
        $config = [];
    }

    $selectedUser = GETPOSTINT('selecteduser');
    $affectedUser = GETPOSTINT('affacteduser');
    $affectedTag  = GETPOST('affectedtag');

    if (empty($selectedUser) || empty($affectedUser) || (empty($affectedTag) || $affectedTag == -1)) {
        setEventMessage('ErrorFieldsRequired', 'errors');
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }

    $config[$selectedUser] = ['user_id' => $affectedUser, 'tag' => $affectedTag];
    dolibarr_set_const($db, 'REEDCRM_API_QUICK_CREATIONS', json_encode($config), 'chaine', 0, '', $conf->entity);
    setEventMessage('SavedConfig');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'delete_api_quick_affected_user') {
    $userId = GETPOSTINT('user_id');
    if ($userId) {
        $config = getDolGlobalString('REEDCRM_API_QUICK_CREATIONS');
        $config = json_decode($config, true);
        if (is_array($config) && isset($config[$userId])) {
            unset($config[$userId]);
            dolibarr_set_const($db, 'REEDCRM_API_QUICK_CREATIONS', json_encode($config), 'chaine', 0, '', $conf->entity);
            setEventMessage('DeletedConfig');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}


/*
 * View
 */

$title    = $langs->trans('ModuleSetup', 'ReedCRM');
$help_url = 'FR:Module_ReedCRM';

saturne_header(0,'', $title, $help_url);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'reedcrm_color@reedcrm');

// Configuration header
$head = reedcrm_admin_prepare_head();
print saturne_get_tabs_head($head, 'settings', $title, 'reedcrm_color@reedcrm');

// Optional features, left off on a fresh install until an admin turns them on. They are in the Modules page (admin/modules.php
// of Saturne), missing with a Saturne older than it
if (!function_exists('saturne_feature_admin_head')) {
    print load_fiche_titre($langs->trans('OptionalFeatures'), '', '');

    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('Name') . '</td>';
    print '<td>' . $langs->trans('Description') . '</td>';
    print '<td class="center">' . $langs->trans('Status') . '</td>';
    print '</tr>';

    // Client DU follow-up: reload the page so the left menu picks the new state up right away.
    print '<tr class="oddeven"><td>';
    print $langs->trans('DuFollowupEnabled');
    print '</td><td>';
    print $langs->trans('DuFollowupEnabledDescription');
    print '</td>';
    print '<td class="center">' . ajax_constantonoff('REEDCRM_DU_FOLLOWUP_ENABLED', [], null, 0, 0, 1) . '</td>';
    print '</tr>';
    print '</table>';
}

print load_fiche_titre($langs->trans('Configs', $langs->trans('QuickCreations')), '', '');

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="quickcreation_data">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="set_config">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Name') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td class="center">' . $langs->trans('Visible') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';

// THIRDPARTY
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->trans('QuickThirdPartyCreations')) . '</div></td></tr>';

// ProspectCustomer
print '<tr class="oddeven"><td>';
print $langs->trans('ProspectCustomer');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('ProspectCustomer'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_THIRDPARTY_CLIENT_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_THIRDPARTY_CLIENT_VISIBLE') > 0 && isModEnabled('societe')) {
    print '<td>' . $formcompany->selectProspectCustomerType($conf->global->REEDCRM_THIRDPARTY_CLIENT_VALUE, 'client', 'customerprospect', 'form', 'minwidth200') . '</td>';
} else {
    print '<td></td>';
}
print '</tr>';

// ThirdPartyName
print '<tr class="oddeven"><td>';
print $langs->trans('ThirdPartyName');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('ThirdPartyName'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_THIRDPARTY_NAME_VISIBLE');
print '</td></td><td></td></tr>';

// Address, zip and town, country
print '<tr class="oddeven"><td>';
print $langs->trans('Address');
print '</td><td>';
print $langs->trans('QuickCreationThirdPartyAddressDescription');
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_ADDRESS_VISIBLE');
print '</td><td></td></tr>';

// Phone
print '<tr class="oddeven"><td>';
print $langs->trans('Phone');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Phone'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_PHONE_VISIBLE');
print '</td></td><td></td></tr>';

// Email
print '<tr class="oddeven"><td>';
print $langs->trans('Email');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Email'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_EMAIL_VISIBLE');
print '</td></td><td></td></tr>';

// Web
print '<tr class="oddeven"><td>';
print $langs->trans('Web');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Web'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_WEB_VISIBLE');
print '</td></td><td></td></tr>';

// Commercial
print '<tr class="oddeven"><td>';
print $langs->trans('AllocateCommercial');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('AllocateCommercial'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_COMMERCIAL_VISIBLE');
print '</td></td><td></td></tr>';

// CustomersProspectsCategoriesShort
print '<tr class="oddeven"><td>';
print $langs->trans('CustomersProspectsCategoriesShort');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('CustomersProspectsCategoriesShort'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_THIRDPARTY_CATEGORIES_VISIBLE');
print '</td></td><td></td></tr>';

// CONTACT
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->trans('QuickContactCreations')) . '</div></td></tr>';

// Lastname
print '<tr class="oddeven"><td>';
print $langs->trans('Lastname');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Lastname'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_CONTACT_LASTNAME_VISIBLE');
print '</td></td><td></td></tr>';

// Firstname
print '<tr class="oddeven"><td>';
print $langs->trans('Firstname');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Firstname'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_CONTACT_FIRSTNAME_VISIBLE');
print '</td></td><td></td></tr>';

// Job
print '<tr class="oddeven"><td>';
print $langs->trans('PostOrFunction');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('PostOrFunction'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_CONTACT_JOB_VISIBLE');
print '</td></td><td></td></tr>';

// Phone pro
print '<tr class="oddeven"><td>';
print $langs->trans('PhonePro');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('PhonePro'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_CONTACT_PHONEPRO_VISIBLE');
print '</td></td><td></td></tr>';

// Email
print '<tr class="oddeven"><td>';
print $langs->trans('Email');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Email'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_CONTACT_EMAIL_VISIBLE');
print '</td></td><td></td></tr>';

// ContactCategoriesShort
print '<tr class="oddeven"><td>';
print $langs->trans('ContactCategoriesShort');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('ContactCategoriesShort'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_CONTACT_CATEGORIES_VISIBLE');
print '</td></td><td></td></tr>';

// PROJECT
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->transnoentities('QuickProjectCreations')) . '</div></td></tr>';

// ProjectLabel
print '<tr class="oddeven"><td>';
print $langs->trans('ProjectLabel');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('ProjectLabel'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_PROJECT_LABEL_VISIBLE');
print '</td></td><td></td></tr>';

// OpportunityStatus
print '<tr class="oddeven"><td>';
print $langs->trans('OpportunityStatus');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('OpportunityStatus'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_OPPORTUNITY_STATUS_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_PROJECT_OPPORTUNITY_STATUS_VISIBLE') > 0 && isModEnabled('project')) {
    print '<td>';
    print $formproject->selectOpportunityStatus('project_opportunity_status', $conf->global->REEDCRM_PROJECT_OPPORTUNITY_STATUS_VALUE, 1, 0, 0, 0, 'minwidth200', 0, 1);
    print '</td>';
}
print '</td></tr>';

// OpportunityAmount
print '<tr class="oddeven"><td>';
print $langs->trans('OpportunityAmount');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('OpportunityAmount'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VISIBLE') > 0) {
    print '<td><input type="number" name="project_opportunity_amount" class="minwidth200" value="' . $conf->global->REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VALUE . '"></td>';
} else {
    print '<td></td>';
}
print '</tr>';

// Commercial
print '<tr class="oddeven"><td>';
print $langs->trans('AllocateCommercial');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('AllocateCommercial'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_COMMERCIAL_VISIBLE');
print '</td>';
print '<td><input type="checkbox" name="project_commercial_inherit" value="1" ' . (!empty($conf->global->REEDCRM_PROJECT_COMMERCIAL_INHERIT) ? 'checked="checked"' : '') . '> Hériter l\'assignation des commerciaux du tiers</td></tr>';

// DateStart
print '<tr class="oddeven"><td>';
print $langs->trans('DateStart');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('DateStart'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_DATE_START_VISIBLE');
print '</td></td><td></td></tr>';

// Description
print '<tr class="oddeven"><td>';
print $langs->trans('Description');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Description'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_DESCRIPTION_VISIBLE');
print '</td></td><td></td></tr>';

// Description written by the AI from the voice note
if (getDolGlobalInt('REEDCRM_PROJECT_DESCRIPTION_VISIBLE') > 0) {
    require_once __DIR__ . '/../class/reedcrmvoicedescription.class.php';

    print '<tr class="oddeven"><td>';
    print $langs->trans('VoiceDescription');
    print '</td><td>';
    print $langs->trans('VoiceDescriptionHelp');
    if (!ReedcrmVoiceDescription::isAvailable()) {
        print '<br><span class="warning">' . $langs->trans('VoiceDescriptionNeedsChatGPT') . '</span>';
    }
    print '</td>';

    print '<td class="center">';
    print ajax_constantonoff('REEDCRM_PROJECT_DESCRIPTION_FROM_VOICE');
    print '</td><td></td></tr>';
}

// Extrafields
print '<tr class="oddeven"><td>';
print $langs->trans('Extrafields');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Extrafields'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_EXTRAFIELDS_VISIBLE');
print '</td></td><td></td></tr>';

// OpportunityOrigin
print '<tr class="oddeven"><td>';
print $langs->trans('OpportunityOrigin');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('OpportunityOrigin'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_ORIGIN_VISIBLE');
print '</td><td></td></tr>';

// Categories
print '<tr class="oddeven"><td>';
print $langs->trans('Categories');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Categories'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_PROJECT_CATEGORIES_VISIBLE');
print '</td></td><td></td></tr>';

// TASK
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->transnoentities('QuickTaskCreations')) . '</div></td></tr>';

// TaskLabel
print '<tr class="oddeven"><td>';
print $langs->trans('Label');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Label'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_TASK_LABEL_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_TASK_LABEL_VISIBLE') > 0 && isModEnabled('project')) {
    print '<td><input type="text" id="task_label" name="task_label" value="' . $conf->global->REEDCRM_TASK_LABEL_VALUE . '"></td>';
} else {
    print '<td></td>';
}
print '</tr>';

// TimeSpent
print '<tr class="oddeven"><td>';
print $langs->trans('TimeSpent');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('TimeSpent'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_TASK_TIMESPENT_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_TASK_TIMESPENT_VISIBLE') > 0) {
    print '<td><input type="number" id="timespent" name="timespent" value="' . $conf->global->REEDCRM_TASK_TIMESPENT_VALUE . '"></td>';
} else {
    print '<td></td>';
}
print '</tr>';

// Duration of the done events of the event form (procard, App) not logged as time spent: no follow-up task for it
print '<tr class="oddeven"><td>';
print $langs->trans('EventTimeSpentDisabled');
print '</td><td>';
print $langs->trans('EventTimeSpentDisabledDescription');
print '</td>';
print '<td class="center">';
print ajax_constantonoff('REEDCRM_EVENT_TIMESPENT_DISABLED');
print '</td><td></td></tr>';

// EVENT
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->transnoentities('QuickEventCreations')) . '</div></td></tr>';

// Type
print '<tr class="oddeven"><td>';
print $langs->trans('Type');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Type'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_EVENT_TYPE_CODE_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_EVENT_TYPE_CODE_VISIBLE') > 0) {
    print '<td>';
    print $formactions->select_type_actions($conf->global->REEDCRM_EVENT_TYPE_CODE_VALUE, 'actioncode', 'systemauto', 0, -1, 0, 1);
    print '</td>';
}
print '</td></tr>';

// Label
print '<tr class="oddeven"><td>';
print $langs->trans('Label');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Label'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_EVENT_LABEL_VISIBLE');
print '</td></td><td></td></tr>';

// LabelLength
print '<tr class="oddeven"><td>';
print $langs->trans('LabelLength');
print '</td><td>';
print $langs->trans('LabelLengthDescription');

print '<td class="center"></td>';

print '<td><input type="number" name="quick_event_label_length" class="minwidth200" value="' . getDolGlobalInt('REEDCRM_EVENT_LABEL_MAX_LENGTH_VALUE') . '" min="1" max="128"></td>';

print '</tr>';

// Date start
print '<tr class="oddeven"><td>';
print $langs->trans('DateStart');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('DateStart'));
print '</td>';

print '<td class="center">';
//print ajax_constantonoff('REEDCRM_EVENT_DATE_START_VISIBLE');
print '</td></td><td></td></tr>';

// Date end
print '<tr class="oddeven"><td>';
print $langs->trans('DateEnd');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('DateEnd'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_EVENT_DATE_END_VISIBLE');
print '</td></td><td></td></tr>';

// Default duration of each type of event
print '<tr class="oddeven"><td>';
print $langs->trans('EventDefaultDuration');
print '</td><td>';
print $langs->trans('EventDefaultDurationDescription');
print '</td>';

print '<td class="center"></td>';

print '<td>';
$relaunchTypeOptions = reedcrm_get_relaunch_type_options();
foreach (reedcrm_get_event_default_durations() as $relaunchTypeKey => $relaunchTypeDuration) {
    print '<div class="nowraponall paddingbottom">';
    print '<input type="number" id="event_duration_' . $relaunchTypeKey . '" name="event_duration_' . $relaunchTypeKey . '" class="width50 right" min="0" value="' . $relaunchTypeDuration . '"> ' . $langs->trans('MinuteShort');
    print ' <label for="event_duration_' . $relaunchTypeKey . '">' . ($relaunchTypeKey === 'voicemail' ? $langs->trans('Voicemail') : $relaunchTypeOptions[reedcrm_get_relaunch_types()[$relaunchTypeKey]['actioncode']]) . '</label>';
    print '</div>';
}
print '</td></tr>';

// Status
print '<tr class="oddeven"><td>';
print $langs->trans('Status');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Status'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_EVENT_STATUS_VISIBLE');
print '</td>';

if (getDolGlobalInt('REEDCRM_EVENT_STATUS_VISIBLE') > 0) {
    $listofstatus = [
        'NA' => $langs->trans('ActionNotApplicable'),
        0    => $langs->trans('ActionsToDoShort'),
        50   => $langs->trans('ActionRunningShort'),
        100  => $langs->trans('ActionDoneShort')
    ];
    print '<td>' . $form->selectarray('status', $listofstatus, (GETPOSTISSET('status') ? GETPOST('status') : $conf->global->REEDCRM_EVENT_STATUS_VALUE), 0, 0, 0, '', 0, 0, 0, '', 'maxwidth200 widthcentpercentminusx') . '</td>';
} else {
    print '<td></td>';
}
print '</tr>';

// Description
print '<tr class="oddeven"><td>';
print $langs->trans('Description');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->trans('Description'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_EVENT_DESCRIPTION_VISIBLE');
print '</td></td><td></td></tr>';

// Categories
print '<tr class="oddeven"><td>';
print $langs->trans('Categories');
print '</td><td>';
print $langs->trans('ObjectVisibleDescription', $langs->transnoentities('Categories'));
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_EVENT_CATEGORIES_VISIBLE');
print '</td></td><td></td></tr>';

// EXPEDITION
print '<tr class="oddeven"><td colspan="4" class="center"><div class="titre inline-block">' . $langs->trans('Configs', $langs->transnoentities('Shipments')) . '</div></td></tr>';

// ShippingDateEqualsCreationDate
print '<tr class="oddeven"><td>';
print $langs->trans('ShippingDateEqualsCreationDate');
print '</td><td>';
print $langs->trans('ShippingDateEqualsCreationDateHelp');
print '</td>';

print '<td class="center">';
print ajax_constantonoff('REEDCRM_EXPEDITION_SHIPPING_DATE_AS_CREATION_DATE');
print '</td><td></td></tr>';

print '</table>';
print '<div class="tabsAction"><input type="submit" class="butAction" name="save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

print '<script>
$(document).ready(function() {
    var $checkbox = $("input[name=\'project_commercial_inherit\']");
    var $toggleContainer = $checkbox.closest("tr").find("td.center");

    function updateToggleState() {
        if ($checkbox.is(":checked")) {
            $toggleContainer.css({ "pointer-events": "none", "opacity": "0.5" });
        } else {
            $toggleContainer.css({ "pointer-events": "auto", "opacity": "1" });
        }
    }

    $checkbox.on("change", updateToggleState);
    updateToggleState();
});
</script>';

// Quick events
print load_fiche_titre($langs->trans('Configs', $langs->transnoentities('QuickEventCreations')), '', '');
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="quickcreation_api">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="set_config_quick_creation">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Name') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';


// Remind offset value
print '<tr class="oddeven"><td>';
print $langs->trans('ReminderValue');
print '</td><td>';
print $langs->trans('ReminderValueDescription', $langs->transnoentities('Categories'));
print '</td>';

print '<td class="">';
print '<input type="number" name="remind_offset" class="minwidth200" value="'.getDolGlobalString('REEDCRM_QUICK_CREATION_REMINDER_OFFSET').'" min="1">';
print '</td></td></tr>';


$offsetUnits = [
    'd' => $langs->trans('Day'),
    'i' => $langs->trans('Minute'),
    's' => $langs->trans('Second')
];
// Remind offset unit
print '<tr class="oddeven"><td>';
print $langs->trans('ReminderUnit');
print '</td><td>';
print $langs->trans('ReminderUnitDescription', $langs->transnoentities('Categories'));
print '</td>';

print '<td class="">';
print $form->selectarray('remind_unit', $offsetUnits, getDolGlobalString('REEDCRM_QUICK_CREATION_REMINDER_UNIT'));
print '</td></td></tr>';


print '</table>';
print '<div class="tabsAction"><input type="submit" class="butAction" name="save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Quick close of an event
print load_fiche_titre($langs->trans('Configs', $langs->transnoentities('QuickCloseEvents')), '', '');
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="quick_close">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="set_config_quick_close">';
print '<table class="noborder centpercent">';

print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Name') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';

// Delay preselected in the reschedule block of the quick close modal
$quickCloseUnits = [
    'm' => $langs->transnoentities('QuickCloseEventInMonthsLabel'),
    'd' => $langs->transnoentities('QuickCloseEventInDaysLabel')
];

print '<tr class="oddeven"><td>';
print $langs->trans('QuickCloseEventDefaultDelay');
print '</td><td>';
print $langs->trans('QuickCloseEventDefaultDelayDescription');
print '</td><td>';
print $form->selectarray('quick_close_delay_unit', $quickCloseUnits, getDolGlobalString('REEDCRM_QUICK_CLOSE_DELAY_UNIT', 'm'), 0, 0, 0, '', 0, 0, 0, '', 'maxwidth200 widthcentpercentminusx');
print '</td></tr>';

// Number of months proposed when the delay is expressed in months
print '<tr class="oddeven"><td>';
print $langs->trans('QuickCloseEventDefaultMonths');
print '</td><td>';
print $langs->trans('QuickCloseEventDefaultMonthsDescription');
print '</td><td>';
print '<input type="number" name="quick_close_delay_months" class="minwidth200" value="' . getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_MONTHS', 1) . '" min="1" max="120">';
print '</td></tr>';

// Number of days proposed when the delay is expressed in days
print '<tr class="oddeven"><td>';
print $langs->trans('QuickCloseEventDefaultDays');
print '</td><td>';
print $langs->trans('QuickCloseEventDefaultDaysDescription');
print '</td><td>';
print '<input type="number" name="quick_close_delay_value" class="minwidth200" value="' . getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_VALUE', 7) . '" min="1" max="3650">';
print '</td></tr>';

print '</table>';
print '<div class="tabsAction"><input type="submit" class="butAction" name="save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Relaunches of the todo board put into the calendar of DoliCal, in the working hours of DoliSIRH
if (reedcrmTodoCanScheduleRelaunches()) {
    print load_fiche_titre($langs->trans('Configs', $langs->transnoentities('TodoRelaunches')), '', '');
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="todo_relaunch">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="set_config_todo_relaunch">';
    print '<table class="noborder centpercent">';

    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('Name') . '</td>';
    print '<td>' . $langs->trans('Description') . '</td>';
    print '<td>' . $langs->trans('Value') . '</td>';
    print '</tr>';

    print '<tr class="oddeven"><td>';
    print $langs->trans('TodoRelaunchDuration');
    print '</td><td>';
    print $langs->trans('TodoRelaunchDurationDescription');
    print '</td><td>';
    print '<input type="number" name="todo_relaunch_duration" class="minwidth200" value="' . getDolGlobalInt('REEDCRM_TODO_RELAUNCH_DURATION', REEDCRM_TODO_RELAUNCH_DEFAULT_DURATION) . '" min="0" max="240" step="5">';
    print '</td></tr>';

    print '<tr class="oddeven"><td>';
    print $langs->trans('TodoRelaunchPerDay');
    print '</td><td>';
    print $langs->trans('TodoRelaunchPerDayDescription');
    print '</td><td>';
    print '<input type="number" name="todo_relaunch_per_day" class="minwidth200" value="' . getDolGlobalInt('REEDCRM_TODO_RELAUNCH_PER_DAY', REEDCRM_TODO_RELAUNCH_DEFAULT_PER_DAY) . '" min="0" max="100">';
    print '</td></tr>';

    print '</table>';
    print '<div class="tabsAction"><input type="submit" class="butAction" name="save" value="' . $langs->trans('Save') . '"></div>';
    print '</form>';
}

// Quick creations API
print load_fiche_titre($langs->trans('Configs', $langs->trans('ApiQuickCreations')), '', '');

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="quickcreation_api">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('ApiUser') . '</td>';
print '<td>' . $langs->trans('ProjectAffectedUser') . '</td>';
print '<td>' . $langs->trans('ProjectAffectedTag') . '</td>';
print '<td>' . $langs->trans('Action') . '</td>';
print '</tr>';

$tmpUser      = new User($db);
$tmpCategorie = new Categorie($db);

$config = getDolGlobalString('REEDCRM_API_QUICK_CREATIONS');
$config = json_decode($config, true);
if (!is_array($config)) {
    $config = [];
}

foreach ($config as $userId => $tmpConf) {
    $affactedUserId = isset($tmpConf['user_id']) ? $tmpConf['user_id'] : '';
    $affectedTag    = isset($tmpConf['tag']) ? $tmpConf['tag'] : '';
    if (empty($userId) || empty($affactedUserId) || empty($affectedTag)) {
        continue;
    }

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" name="quickcreation_api_delete">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="user_id" value="' . $userId . '">';
    print '<tr class="oddeven">';
    $tmpUser->fetch($userId);
    print '<td>' . $tmpUser->getNomUrl(1) . '</td>';
    $tmpUser->fetch($affactedUserId);
    print '<td>' . $tmpUser->getNomUrl(1) . '</td>';
    $tmpCategorie->fetch($affectedTag);
    $url = DOL_URL_ROOT.'/categories/viewcat.php?id='.$tmpCategorie->id.'&type='.$tmpCategorie->type.'&backtopage='.urlencode($_SERVER['PHP_SELF']);
    print '<td><a href="' . $url . '" class="wpeo-link">' . img_object('', $tmpCategorie->picto) . ' ' . $tmpCategorie->label . '</a></td>';
    print '<td><button type="submit" name="action" value="delete_api_quick_affected_user" class="wpeo-button button-red"><i class="fas fa-trash-alt"></i></button></td>';
    print '</tr>';
    print '</form>';
}

// Direct SQL: the core forbids api_key in the universal search filters and replaces the condition with 1=1
$excludedUsers = array_keys($config);
$resql         = $db->query('SELECT rowid FROM ' . $db->prefix() . "user WHERE api_key IS NULL OR api_key = ''");
if ($resql) {
    while ($obj = $db->fetch_object($resql)) {
        $excludedUsers[] = (int) $obj->rowid;
    }
    $db->free($resql);
} else {
    setEventMessage($db->lasterror(), 'errors');
}

// QuickEventLabelLength
print '<tr class="oddeven">';
print '<td>' . $form->select_dolusers('', 'selecteduser', 0, $excludedUsers) . '</td>';
print '<td>' . $form->select_dolusers('', 'affacteduser') . '</td>';
print '<td>' . $form->select_all_categories('project', '', 'affectedtag') . '</td>';
print '<td><button type="submit" name="action" value="add_api_quick_affected_user" class="wpeo-button button-blue"><i class="fas fa-plus"></i></button></td>';
print '</tr>';



print '</table>';
print '</form>';

$db->close();
llxFooter();
