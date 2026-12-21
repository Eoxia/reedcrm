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
 * \file    view/closed_projects.php
 * \ingroup reedcrm
 * \brief   Bin of the closed projects: what was closed lately and by whom, the people met on each project to keep as
 *          contacts, then the project opened again or deleted for good
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_closed_projects.lib.php';
require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

// Global variables definitions
global $conf, $db, $langs, $moduleName, $user;

// Load translation files required by the page
saturne_load_langs(['projects', 'companies']);

// Get parameters
$action  = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$id      = GETPOSTINT('id');
$filters = reedcrm_closed_projects_filters();
$page    = max(0, GETPOSTINT('page'));
$limit   = 20;

// Initialize view objects
$form = new Form($db);

// Security check
$permissionToRead          = $user->hasRight('reedcrm', 'read') && $user->hasRight('projet', 'lire');
$permissionToWrite         = $user->hasRight('projet', 'creer');
$permissionToDelete        = $user->hasRight('projet', 'supprimer');
$permissionToCreateContact = $user->hasRight('societe', 'contact', 'creer');
saturne_check_access($permissionToRead);

$param   = '&search_period=' . $filters['period'] . ($filters['search'] !== '' ? '&search_text=' . urlencode($filters['search']) : '');
$pageUrl = $_SERVER['PHP_SELF'] . '?page=' . $page . $param;

// Closed project the action is about: the user must be allowed to change, or to delete, this very project
$project = new Project($db);
if ($id > 0) {
    if ($project->fetch($id) <= 0 || (int) $project->status !== Project::STATUS_CLOSED) {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
        $action = '';
    } elseif ($project->restrictedProjectArea($user, strpos($action, 'delete') !== false ? 'delete' : 'write') <= 0) {
        setEventMessages($langs->trans('NotEnoughPermissions'), null, 'errors');
        $action = '';
    }
}

/*
 * Actions
 */

if ($id > 0 && in_array($action, ['savecontact', 'reopen', 'confirm_delete'], true)) {
    if ($action === 'savecontact' && $permissionToCreateContact) {
        $contact = reedcrm_closed_projects_save_contact($db, $project, $user);
        if ($contact->id > 0) {
            setEventMessages($langs->trans('ClosedProjectsContactSaved', $contact->getFullName($langs)), null);
        } else {
            setEventMessages($contact->error, $contact->errors, 'errors');
        }
    } elseif ($action === 'reopen' && $permissionToWrite) {
        if (reedcrm_closed_projects_reopen($project, $user) > 0) {
            setEventMessages($langs->trans('ClosedProjectsReopened', $project->ref), null);
        } else {
            setEventMessages($project->error, $project->errors, 'errors');
        }
    } elseif ($action === 'confirm_delete' && $confirm === 'yes' && $permissionToDelete) {
        if (reedcrm_closed_projects_delete($db, $project, $user) > 0) {
            setEventMessages($langs->trans('ClosedProjectsDeleted', $project->ref), null);
        } else {
            setEventMessages($project->error ?: $langs->trans('ErrorFailToDeleteFile', $project->ref), $project->errors, 'errors');
        }
    }

    header('Location: ' . $pageUrl);
    exit;
}

/*
 * View
 */

$title    = $langs->trans('ClosedProjectsBin');
$helpUrl  = 'FR:Module_' . $moduleName;
$total    = reedcrm_closed_projects_count($db, $user, $filters);
$projects = reedcrm_closed_projects_fetch($db, $user, $filters, $limit, $page * $limit);

saturne_header(0, '', $title, $helpUrl);

if ($action === 'ask_delete' && $permissionToDelete) {
    // The person typed on the project goes with it: said before, not found out after
    $question = $langs->trans('ClosedProjectsConfirmDelete', $project->ref);
    foreach ($projects[$id]['people'] ?? [] as $person) {
        if (empty($person['contact_id'])) {
            $question .= '<br><br>' . img_warning() . ' ' . $langs->trans('ClosedProjectsConfirmDeleteLost', dol_escape_htmltag(trim($person['firstname'] . ' ' . $person['lastname']) ?: ($person['email'] ?: $person['phone'])));
        }
    }
    print $form->formconfirm($pageUrl . '&id=' . $id, $langs->trans('ClosedProjectsDelete'), $question, 'confirm_delete', [], 'no', 1, 0);
}

print_barre_liste($title, $page, $_SERVER['PHP_SELF'], $param, '', '', '', $total - $page * $limit, $total, 'fa-trash-alt', 0, '', '', $limit, -1);

// Period and text criteria
require __DIR__ . '/../core/tpl/closedprojects/closed_projects_filters.tpl.php';

// One card per project
require __DIR__ . '/../core/tpl/closedprojects/closed_projects_list.tpl.php';

// End of page
llxFooter();
$db->close();
