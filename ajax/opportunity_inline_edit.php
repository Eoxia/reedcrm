<?php

/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 * Copyright (C) 2026 Solauv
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
 * \file    ajax/opportunity_inline_edit.php
 * \ingroup reedcrm
 * \brief   AJAX endpoint of the edits of an opportunity made in place, out of the App: Pipeline, gauge and banner of
 *          the project card. It runs the actions of the quick creation of the App, whose page belongs to the "Mobile
 *          app" feature and answers 403 while it is off: this one belongs to "Opportunities"
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
dol_include_once('/reedcrm/lib/reedcrm.lib.php');

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['projects', 'users']);

// Get parameters
$action = GETPOST('action', 'aZ09');

// Every edit is posted, so it always needs the token, whatever the level of MAIN_SECURITY_CSRF_WITH_TOKEN
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// The actions template also creates opportunities and handles the media of the App: only the edits in place are
// answered here
if (!in_array($action, reedcrm_get_project_edit_actions(), true)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'BadRequest']);
    exit;
}

// Security check, as on the quick creation of the App: the actions check again each edited project
$permissionToRead       = $user->hasRight('reedcrm', 'read');
$permissionToAddProject = $user->hasRight('projet', 'creer');
saturne_check_access($permissionToRead);
if (empty($permissionToAddProject)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')]);
    exit;
}

$subaction = '';
$error     = 0;

// Each of these actions answers and stops
require_once __DIR__ . '/../core/tpl/frontend/reedcrm_quickcreation_actions_frontend.tpl.php';
