<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    view/frontend/quickcreation.php
 * \ingroup reedcrm
 * \brief   Page to quick creation on frontend view
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load Dolibarr libraries
if (isModEnabled('project')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';
    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
}
if (isModEnabled('categorie')) {
    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
}

// load ReedCRM libraries
require_once __DIR__ . '/../../class/geolocation.class.php';
require_once __DIR__ . '/../../class/reedcrmvoicedescription.class.php';
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';
dol_include_once('/reedcrm/lib/reedcrm.lib.php');

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['projects', 'users']);

// Get parameters
$action      = GETPOST('action', 'aZ09');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'quickcretion_frontend'; // To manage different context of search
$backtopage  = GETPOST('backtopage', 'alpha');
$subaction   = GETPOST('subaction', 'alpha');

// Initialize technical objects
$geolocation = new Geolocation($db);
$extraFields = new ExtraFields($db);
if (isModEnabled('project')) {
    $project = new Project($db);
    $task    = new Task($db);

    $extraFields->fetch_name_optionals_label($project->table_element);
}

// Initialize view objects
$form = new Form($db);
if (isModEnabled('project')) {
    $formProject = new FormProjets($db);
}

$hookmanager->initHooks(['reedcrm_quickcreation_frontend']); // Note that conf->hooks_modules contains array

// Security check - Protection if external user
$permissionToRead       = $user->hasRight('reedcrm', 'read');
$permissionToAddProject = $user->hasRight('projet', 'creer');
saturne_check_access($permissionToRead);

/*
 * Actions
 */

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $project, $action); // Note that $action and $project may have been modified by some hooks
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook) && !empty($permissionToAddProject)) {
    $error = 0;

    // Actions add_img, add
    require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_quickcreation_actions_frontend.tpl.php';
}

/*
 * View
 */

$title    = $langs->trans('QuickCreation');
$help_url = 'FR:Module_ReedCRM';
$moreJS   = [
    '/saturne/js/saturne.min.js',
    '/saturne/js/includes/signature-pad.min.js',
    '/saturne/js/includes/hammer.min.js',
    '/reedcrm/js/intl-tel-input/js/intlTelInput.min.js',
    '/reedcrm/js/reedcrm.min.js',
    '/reedcrm/js/modules/quickcreation.js'
];
$moreCSS  = ['/saturne/css/saturne.min.css', '/reedcrm/css/reedcrm.min.css'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

$conf->global->MAIN_FAVICON_URL = dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1);

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa quickcreation-frontend');

if (empty($permissionToAddProject)) {
    accessforbidden($langs->trans('NotEnoughPermissions'));
    exit;
}

print '<form class="quickcreation-form" method="POST" action="' . $_SERVER["PHP_SELF"] . '" enctype="multipart/form-data">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="add">';
if ($backtopage) {
    print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
}

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_project_quickcreation_frontend.tpl.php';

print '</form>';

// @todo Eoxia: Ajouter la gestion de la variable de configuration REEDCRM_NB_LATEST_OPPORTUNITIES_FRONTEND dans la page de setup du module
$nbLatestOpportunities = getDolGlobalInt('REEDCRM_NB_LATEST_OPPORTUNITIES_FRONTEND', 15);
if ($nbLatestOpportunities > 0) {
    // Only the projects the user may read, as in the project list of Dolibarr
    $filter              = [];
    $readableProjectsSql = reedcrm_get_readable_projects_sql($user);
    if (!empty($readableProjectsSql)) {
        $filter['customsql'] = $readableProjectsSql;
    }

    $latestProjects = saturne_fetch_all_object_type('Project', 'DESC', 't.datec', $nbLatestOpportunities, 0, $filter, 'AND', true, true, false, '', [], ', t.description, t.note_public, t.note_private', ['description', 'note_public', 'note_private']);
    if (!empty($latestProjects) && is_array($latestProjects)) {
        require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_opportunities_list_frontend.tpl.php';
    }
}

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

// Include Saturne Photo Editor Modal (Required for photo uploads)
include dol_buildpath('/saturne/core/tpl/medias/photo_editor_modal.tpl.php');

// End of page
llxFooter();
$db->close();
