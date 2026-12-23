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
 *  \file       view/quickcreation.php
 *  \ingroup    reedcrm
 *  \brief      Page to quick creation project/task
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
if (isModEnabled('project')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';

    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
    require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
}
if (isModEnabled('societe')) {
    require_once DOL_DOCUMENT_ROOT . '/core/class/html.formcompany.class.php';
    require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
}
if (isModEnabled('fckeditor')) {
    require_once DOL_DOCUMENT_ROOT.'/core/class/doleditor.class.php';
}
if (isModEnabled('categorie')) {
    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
}

// Load ReedCRM librairies
require_once __DIR__ . '/../class/geolocation.class.php';
require_once __DIR__ . '/../lib/reedcrm_quickcreation.lib.php';
require_once __DIR__ . '/../lib/reedcrm_todo.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $mysoc, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['categories']);

// Get parameters
$action      = GETPOST('action', 'aZ09');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'quickcretion'; // To manage different context of search
$cancel      = GETPOST('cancel', 'aZ09');
$backtopage  = GETPOST('backtopage', 'alpha');

// Initialize technical objects
$extrafields = new ExtraFields($db);
if (isModEnabled('project')) {
    $project = new Project($db);
    $task = new Task($db);
}
if (isModEnabled('categorie')) {
    $category = new Categorie($db);
}
if (isModEnabled('societe')) {
    $thirdparty = new Societe($db);
    $contact    = new Contact($db);
}
$geolocation = new Geolocation($db);

// Initialize view objects
$form = new Form($db);
if (isModEnabled('project')) {
    $formproject = new FormProjets($db);
}
if (isModEnabled('societe')) {
    $formcompany = new FormCompany($db);
}

$hookmanager->initHooks(['reedcrm_quickcreation']); // Note that conf->hooks_modules contains array

$date_start = dol_mktime(0, 0, 0, GETPOST('projectstartmonth', 'int'), GETPOST('projectstartday', 'int'), GETPOST('projectstartyear', 'int'));

// Security check - Protection if external user
$permissiontoread          = $user->hasRight('reedcrm', 'read');
$permissiontoaddproject    = $user->hasRight('projet', 'creer');
$permissiontoaddthirdparty = $user->hasRight('societe', 'creer');
$permissiontoaddcontact    = $user->hasRight('societe', 'contact', 'creer');
saturne_check_access($permissiontoread);

/*
 * Actions
 */

$parameters = [];
$reshook = $hookmanager->executeHooks('doActions', $parameters, $project, $action); // Note that $action and $project may have been modified by some hooks
if ($reshook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
    $error = 0;

    if ($cancel) {
        header('Location: ' . dol_buildpath('/reedcrm/reedcrmindex.php', 1));
        exit;
    }
    // Prefill the third party form with the company selected in the SIREN search (module Sirene), which tells it in its
    // own parameter, and did it in the action of the page in its former versions
    $sireneCompanySelected = GETPOST('sirene_action', 'aZ09') == 'sirene_set_company_infos' || $action == 'sirene_set_company_infos';
    if ($sireneCompanySelected && isModEnabled('societe') && isModEnabled('sirene') && dol_include_once('/sirene/class/actions_sirene.class.php')) {
        $actionsSirene = new ActionsSirene($db);

        // The module writes the first name of a sole trader, empty for a company, in the field the contact uses too: the one
        // already typed is kept
        $contactFirstname = GETPOST('firstname', 'alpha');
        $actionsSirene->doActions(['context' => 'thirdpartycard'], $thirdparty, $action, $hookmanager);
        if ($contactFirstname !== '') {
            $_GET['firstname']  = $contactFirstname;
            $_POST['firstname'] = $contactFirstname;
        }
    }

	require_once __DIR__ . '/../core/tpl/reedcrm_quickcreation_actions.tpl.php';
}

/*
 * View
 */


$title    = $langs->trans('QuickCreation');
$help_url = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $help_url);

if (empty($permissiontoaddthirdparty) && empty($permissiontoaddcontact) && empty($permissiontoaddproject)) {
    accessforbidden($langs->trans('NotEnoughPermissions'), 0);
    exit;
}

// Sales representatives, shown with their faces: the connected user follows what he creates unless told otherwise. Once
// the form was posted, a selection left empty was emptied on purpose
$salesRepsThirdparty = GETPOSTISSET('quickcreation_posted') ? array_map('intval', GETPOST('commercial', 'array')) : [(int) $user->id];
$salesRepsProject    = GETPOSTISSET('quickcreation_posted') ? array_map('intval', GETPOST('commercial_project', 'array')) : [(int) $user->id];
$salesRepsUsers      = reedcrmTodoGetSelectableUsers($db, array_merge($salesRepsThirdparty, $salesRepsProject));

print load_fiche_titre($title, '', '');

print '<form method="POST" class="reedcrm-quickcreation" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="add">';
print '<input type="hidden" name="quickcreation_posted" value="1">';
if ($backtopage) {
    print '<input type="hidden" name="backtopage" value="' . $backtopage . '">';
}

print '<div class="reedcrm-quickcreation-blocks">';

require_once __DIR__ . '/../core/tpl/reedcrm_thirdparty_quickcreation.tpl.php';

require_once __DIR__ . '/../core/tpl/reedcrm_contact_quickcreation.tpl.php';

require_once __DIR__ . '/../core/tpl/reedcrm_project_quickcreation.tpl.php';

print '</div>';

print '<div class="reedcrm-quickcreation-actions">' . $form->buttonsSaveCancel('Create', 'Cancel', [], true) . '</div>';

print '</form>';

// End of page
llxFooter();
$db->close();
