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
 * \file    view/opportunity_kanban.php
 * \ingroup reedcrm
 * \brief   Opportunity board: the opportunities on a Kanban whose columns are the steps of the opportunity status,
 *          each column turning into a call list in one click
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
require_once __DIR__ . '/../lib/reedcrm_features.lib.php';
require_once __DIR__ . '/../lib/reedcrm_opportunity_kanban.lib.php';
require_once __DIR__ . '/../lib/reedcrm_project_model.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $moduleName, $user;

// Load translation files required by the page
saturne_load_langs(['projects', 'companies']);

// Get parameters
$action = GETPOST('action', 'aZ09');

$object = null;

$hookmanager->initHooks(['reedcrmopportunitykanban', 'globalcard']);

// Security check
$permissionToRead     = $user->hasRight('reedcrm', 'read') && $user->hasRight('projet', 'lire');
// Moving a card changes the step of the opportunity, each project being checked again when saved (restrictedProjectArea)
$permissionToWrite    = $user->hasRight('projet', 'creer');
$permissionToCallList = $user->hasRight('reedcrm', 'call_list', 'write') && reedcrm_feature_enabled('calllist');
saturne_check_access($permissionToRead);

// Project templates offered when a card is moved to won
$projectModels = $permissionToWrite ? reedcrm_project_model_get_models($db, $user) : [];

/**
 * Answer an AJAX call of the board and stop the page
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $payload JSON payload
 * @param  int    $code    HTTP status code
 * @return void
 */
function reedcrmOppKanbanAjaxAnswer(DoliDB $db, array $payload, int $code = 200)
{
    if ($code != 200) {
        http_response_code($code);
    }
    print json_encode($payload);
    $db->close();
    exit;
}

/*
 * Actions
 */

if ($action == 'loadColumn' || $action == 'createCallList') {
    header('Content-Type: application/json');

    $oppKanbanFilters = reedcrmOppKanbanGetFilters(true);
    $oppKanbanColumns = reedcrmOppKanbanGetColumns($db);
    $column          = reedcrmOppKanbanFindColumn($oppKanbanColumns, GETPOST('column', 'aZ09'));
    if (empty($column)) {
        reedcrmOppKanbanAjaxAnswer($db, ['success' => 0, 'error' => 'Unknown column'], 400);
    }

    // The next page of a column: only the first one comes with the board
    if ($action == 'loadColumn') {
        $offset = max(0, GETPOSTINT('offset'));
        $totals = reedcrmOppKanbanGetTotals($db, $user, $oppKanbanFilters, $oppKanbanColumns);
        $total  = (int) ($totals[$column['key']]['count'] ?? 0);
        $cards  = $total > $offset ? reedcrmOppKanbanGetCards($db, $user, $oppKanbanFilters, $column, $offset, reedcrmOppKanbanGetPageSize()) : [];

        ob_start();
        foreach ($cards as $card) {
            require __DIR__ . '/../core/tpl/oppkanban/opportunity_kanban_card.tpl.php';
        }

        reedcrmOppKanbanAjaxAnswer($db, [
            'success'   => 1,
            'html'      => ob_get_clean(),
            'loaded'    => count($cards),
            'remaining' => max(0, $total - $offset - count($cards)),
        ]);
    }

    // A call list holding every opportunity of the column, as the criteria show it, not only the cards loaded
    if (!$permissionToCallList) {
        reedcrmOppKanbanAjaxAnswer($db, ['success' => 0, 'error' => $langs->transnoentitiesnoconv('NotEnoughPermissions')], 403);
    }

    $label = trim(GETPOST('label', 'alphanohtml'));
    if ($label === '') {
        $label = $langs->transnoentitiesnoconv('OppKanbanCallListDefaultLabel', $column['label'], dol_print_date(dol_now(), 'day'));
    }

    $result = reedcrmOppKanbanCreateCallList($db, $user, $oppKanbanFilters, $column, $label);
    if (empty($result['success'])) {
        reedcrmOppKanbanAjaxAnswer($db, ['success' => 0, 'error' => $result['error']]);
    }

    // Told on the call list the page goes on to
    setEventMessages($langs->trans('OppKanbanCallListCreated', $result['ref'], $result['added']), null, 'mesgs');
    if ($result['without_phone'] > 0) {
        setEventMessages($langs->trans('OppKanbanCallListWithoutPhone', $result['without_phone']), null, 'warnings');
    }
    if ($result['failed'] > 0) {
        setEventMessages($langs->trans('OppKanbanCallListFailed', $result['failed']), null, 'errors');
    }

    reedcrmOppKanbanAjaxAnswer($db, ['success' => 1, 'url' => $result['url']]);
}

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title   = $langs->trans('OppKanban');
$helpUrl = 'FR:Module_' . $moduleName;

// State, sales representative, group, tag, origin and text criteria, then what they select, column by column
$oppKanbanFilters = reedcrmOppKanbanGetFilters();
$oppKanbanColumns = reedcrmOppKanbanGetColumns($db);
$oppKanbanTotals  = reedcrmOppKanbanGetTotals($db, $user, $oppKanbanFilters, $oppKanbanColumns);
$oppKanbanUsers   = reedcrmTodoGetSelectableUsers($db, $oppKanbanFilters['users']);
$oppKanbanGroups  = reedcrmOppKanbanGetGroups($db);
$oppKanbanTags    = reedcrmOppKanbanGetTags($db, $user);
$oppKanbanOrigins = reedcrmOppKanbanGetOrigins($db);

// Each column shows its first page, "load more" fetching the rest. The column of the opportunities without step
// only shows when it holds some
$oppKanbanPages = [];
foreach ($oppKanbanColumns as $columnIndex => $column) {
    $columnCount = (int) $oppKanbanTotals[$column['key']]['count'];
    if ($column['kind'] === 'none' && $columnCount === 0) {
        unset($oppKanbanColumns[$columnIndex]);
        continue;
    }
    $oppKanbanPages[$column['key']] = $columnCount > 0 ? reedcrmOppKanbanGetCards($db, $user, $oppKanbanFilters, $column, 0, reedcrmOppKanbanGetPageSize()) : [];
}

saturne_header(0, '', $title, $helpUrl);

// Title, totals, list or board, new opportunity
require __DIR__ . '/../core/tpl/oppkanban/opportunity_kanban_title.tpl.php';

// State, sales representative, origin and text criteria
require __DIR__ . '/../core/tpl/oppkanban/opportunity_kanban_filters.tpl.php';

// The board itself, one column per step
require __DIR__ . '/../core/tpl/oppkanban/opportunity_kanban_board.tpl.php';

// End of page
llxFooter();
$db->close();
