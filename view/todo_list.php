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
 * \file    view/todo_list.php
 * \ingroup reedcrm
 * \brief   Todo board: agenda events on a Kanban whose columns are the event statuses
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
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_todo.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $moduleName, $user;

// Load translation files required by the page
saturne_load_langs(['agenda', 'commercial', 'dict', 'projects']);

// Get parameters
$action = GETPOST('action', 'aZ09');

$object = null;

$hookmanager->initHooks(['reedcrmtodolist', 'globalcard']);

// Security check
// The board shows agenda events: a ReedCRM user without the right of the core to read their own events is told which
// one is missing, the permissions of ReedCRM alone not opening it (#1383)
if ($user->hasRight('reedcrm', 'read') && isModEnabled('agenda') && !$user->hasRight('agenda', 'myactions', 'read')) {
    $langs->load('admin');
    accessforbidden($langs->trans('TodoBoardNeedsAgendaRight', $langs->transnoentitiesnoconv('Permission2401')));
}
$permissionToRead  = $user->hasRight('reedcrm', 'read') && $user->hasRight('agenda', 'myactions', 'read');
$permissionToWrite = $user->hasRight('agenda', 'myactions', 'create') || $user->hasRight('agenda', 'allactions', 'create');
saturne_check_access($permissionToRead);

/**
 * Answer an AJAX call of the board and stop the page
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $payload JSON payload
 * @param  int    $code    HTTP status code
 * @return void
 */
function reedcrmTodoAjaxAnswer(DoliDB $db, array $payload, int $code = 200)
{
    if ($code != 200) {
        http_response_code($code);
    }
    print json_encode($payload);
    $db->close();
    exit;
}

/**
 * Load the event of an AJAX call, answering right away when it may not be changed
 *
 * The resources are loaded along with the event: ActionComm::update() rewrites the
 * assigned users and contacts from the object, an event updated without them would
 * lose everybody it was assigned to.
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  int    $eventId Event row ID
 * @return ActionComm      Loaded event
 */
function reedcrmTodoLoadEditableEvent(DoliDB $db, User $user, int $eventId): ActionComm
{
    $event = new ActionComm($db);
    if ($event->fetch($eventId) <= 0) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Event not found'], 404);
    }
    if (!reedcrmTodoCanEditEvent($event, $user)) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Not allowed'], 403);
    }
    $event->fetchResources();

    return $event;
}

/*
 * Actions
 */

// A column reads its cards by pages: the board only ever renders the first one, "load more"
// and a change of sorting come back here for the next
if ($action == 'loadColumn') {
    header('Content-Type: application/json');

    $todoFilters = reedcrmTodoGetFilters();
    $todoColumns = reedcrmTodoGetKanbanColumns();
    $columnKey   = GETPOST('column', 'aZ09');
    $direction   = GETPOST('direction', 'aZ09') == 'desc' ? 'desc' : 'asc';
    $sortKey     = GETPOST('sort', 'aZ09') == 'probability' ? 'probability' : 'date';
    $offset      = GETPOSTINT('offset');
    $pageSize    = reedcrmTodoGetPageSize();

    $column = [];
    foreach ($todoColumns as $todoColumn) {
        if ($todoColumn['key'] === $columnKey) {
            $column = $todoColumn;
            break;
        }
    }
    if (empty($column)) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Unknown column'], 400);
    }

    // Counted first: nothing left behind the offset, no need to read the column (see the board below)
    $counts     = reedcrmTodoCountByColumn($db, $todoFilters, $todoColumns);
    $total      = (int) ($counts[$columnKey] ?? 0);
    $todoEvents = $total > $offset ? reedcrmTodoGetEvents($db, $todoFilters, $column, $todoColumns, $direction, $offset, $pageSize, $sortKey) : [];

    $permissionToWrite = $user->hasRight('agenda', 'myactions', 'create') || $user->hasRight('agenda', 'allactions', 'create');

    ob_start();
    foreach ($todoEvents as $t) {
        require __DIR__ . '/../core/tpl/todo/todo_kanban_card.tpl.php';
    }
    $html = ob_get_clean();

    reedcrmTodoAjaxAnswer($db, [
        'success'   => 1,
        'html'      => $html,
        'loaded'    => count($todoEvents),
        'remaining' => max(0, $total - $offset - count($todoEvents)),
        'total'     => $total,
    ]);
}

// Cards of the events the quick event form has just created or closed. The ones the criteria of the board leave out -
// for somebody else, out of the period - do not come back
if ($action == 'loadCards') {
    header('Content-Type: application/json');

    $todoFilters = reedcrmTodoGetFilters();
    $todoColumns = reedcrmTodoGetKanbanColumns();

    $cards = [];
    foreach (GETPOST('event_ids', 'array:int') as $eventId) {
        $t      = reedcrmTodoGetEventCard($db, (int) $eventId, $todoFilters);
        $column = !empty($t) ? reedcrmTodoGetColumnForEvent($todoColumns, $t) : [];
        if (empty($column)) {
            continue;
        }

        ob_start();
        require __DIR__ . '/../core/tpl/todo/todo_kanban_card.tpl.php';
        $cards[] = ['id' => (int) $t['id'], 'column' => $column['key'], 'html' => ob_get_clean()];
    }

    reedcrmTodoAjaxAnswer($db, ['success' => 1, 'cards' => $cards]);
}

// Third parties, contacts or projects the links panel of a card offers as the user types
if ($action == 'searchLinkTargets') {
    header('Content-Type: application/json');

    if (!$permissionToWrite) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Not allowed'], 403);
    }

    $targets = reedcrmTodoSearchLinkTargets($db, GETPOST('type', 'aZ09'), trim(GETPOST('search', 'alphanohtml')), GETPOSTINT('socid'));
    reedcrmTodoAjaxAnswer($db, ['success' => 1, 'results' => $targets]);
}

$ajaxActions = ['updateEventPercent', 'updateEventLabel', 'updateEventDate', 'updateEventOwner', 'addEventAssigned', 'removeEventAssigned', 'updateEventLinks'];

if (in_array($action, $ajaxActions, true)) {
    header('Content-Type: application/json');

    $eventId = GETPOSTINT('event_id');
    if (empty($eventId)) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'No event ID'], 400);
    }
    if (!$permissionToWrite) {
        reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Not allowed'], 403);
    }

    $event = reedcrmTodoLoadEditableEvent($db, $user, $eventId);

    // Percentage of the event, moved by a drag & drop between columns or by the progress bar
    if ($action == 'updateEventPercent') {
        $newPercent = GETPOSTINT('new_percent');
        if ($newPercent < -1 || $newPercent > 100) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Percent out of range'], 400);
        }

        $event->percentage = $newPercent;
        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: updateEventPercent failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }
        reedcrmTodoAjaxAnswer($db, ['success' => 1, 'percent' => $newPercent]);
    }

    // Label of the event, edited in place on the card
    if ($action == 'updateEventLabel') {
        $newLabel = GETPOST('new_label', 'alphanohtml');
        if (empty(trim($newLabel))) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Empty label'], 400);
        }

        $event->label = $newLabel;
        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: updateEventLabel failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }
        reedcrmTodoAjaxAnswer($db, ['success' => 1, 'label' => $event->label]);
    }

    // Start or end date of the event
    if ($action == 'updateEventDate') {
        $field = GETPOST('field', 'alpha');
        $value = GETPOST('value', 'alpha');
        if (!in_array($field, ['date_start', 'date_end'], true)) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Unknown field'], 400);
        }

        $timestamp = !empty($value) ? strtotime($value) : 0;
        if (!empty($value) && empty($timestamp)) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Invalid date'], 400);
        }

        if ($field == 'date_start') {
            // An event always starts somewhere, only the end date may be cleared
            if (empty($timestamp)) {
                reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Empty start date'], 400);
            }
            $event->datep = $timestamp;
        } else {
            $event->datef = $timestamp > 0 ? $timestamp : null;
        }

        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: updateEventDate failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }

        // Same formats as the card: a readable date on screen, a picker-ready one in data-raw
        $format    = empty($event->fulldayevent) ? 'dayhour' : 'day';
        $rawFormat = empty($event->fulldayevent) ? '%Y-%m-%dT%H:%M' : '%Y-%m-%d';
        reedcrmTodoAjaxAnswer($db, [
            'success'   => 1,
            'formatted' => $timestamp > 0 ? dol_print_date($timestamp, $format) : '',
            'raw'       => $timestamp > 0 ? dol_print_date($timestamp, $rawFormat) : '',
        ]);
    }

    // Owner of the event
    if ($action == 'updateEventOwner') {
        $newUserId = GETPOSTINT('user_id');

        $event->userownerid = $newUserId;
        if ($newUserId > 0) {
            // The owner is also one of the assigned resources of the event
            $event->userassigned[$newUserId] = ['id' => $newUserId];
        }

        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: updateEventOwner failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }

        $ownerInfos = $newUserId > 0 ? reedcrmTodoGetUserInfos($db, [$newUserId]) : [];
        reedcrmTodoAjaxAnswer($db, ['success' => 1, 'owner' => $ownerInfos[$newUserId] ?? []]);
    }

    // Assigned users of the event
    if ($action == 'addEventAssigned' || $action == 'removeEventAssigned') {
        $assignedUserId = GETPOSTINT('user_id');
        if (empty($assignedUserId)) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'No user selected'], 400);
        }
        if ($action == 'removeEventAssigned' && $assignedUserId == $event->userownerid) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Owner can not be unassigned'], 400);
        }

        if ($action == 'addEventAssigned') {
            $event->userassigned[$assignedUserId] = ['id' => $assignedUserId];
        } else {
            unset($event->userassigned[$assignedUserId]);
        }

        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: ' . $action . ' failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }

        $assignedInfos = reedcrmTodoGetUserInfos($db, [$assignedUserId]);
        reedcrmTodoAjaxAnswer($db, ['success' => 1, 'user' => $assignedInfos[$assignedUserId] ?? []]);
    }

    // Third party, contact or project of the event, picked from the links panel of the card
    if ($action == 'updateEventLinks') {
        $linkTypes = ['socid' => 'thirdparty', 'contactid' => 'contact', 'projectid' => 'project'];
        $field     = GETPOST('field', 'aZ09');
        $value     = GETPOSTINT('value');
        if (!isset($linkTypes[$field]) || $value < 0) {
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Unknown field'], 400);
        }

        // Checked against the same search as the panel: what the user may read, and for a contact
        // or a project, what belongs to the third party of the event
        $target = [];
        if ($value > 0) {
            $targets = reedcrmTodoSearchLinkTargets($db, $linkTypes[$field], '', $field == 'socid' ? 0 : (int) $event->socid, $value);
            if (empty($targets)) {
                reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => 'Not allowed'], 403);
            }
            $target = $targets[0];
        }

        if ($field == 'socid') {
            $event->socid = $value;
        } elseif ($field == 'contactid') {
            // The contact also sits among the contacts of the event, the way the event card adds it
            unset($event->socpeopleassigned[(int) $event->contact_id]);
            $event->contact_id = $value;
            if ($value > 0) {
                $event->socpeopleassigned[$value] = ['id' => $value];
            }
        } else {
            $event->fk_project = $value;
        }

        // An event without a third party takes the one of the contact or the project picked,
        // then lets go of whatever no longer belongs to its third party
        if (empty($event->socid) && !empty($target['soc_id'])) {
            $event->socid = $target['soc_id'];
        }
        reedcrmTodoAlignEventLinks($db, $event);

        if ($event->update($user) <= 0) {
            dol_syslog('ReedCRM todo board: updateEventLinks failed on event ' . $eventId . ' - ' . $event->error, LOG_ERR);
            reedcrmTodoAjaxAnswer($db, ['success' => 0, 'error' => $event->error], 500);
        }

        // The links of the card are rendered again, budget and relaunches of the project included
        $t = reedcrmTodoGetEventCard($db, $eventId);
        if (empty($t)) {
            reedcrmTodoAjaxAnswer($db, ['success' => 1, 'html' => '']);
        }

        ob_start();
        require __DIR__ . '/../core/tpl/todo/todo_kanban_card_links.tpl.php';
        reedcrmTodoAjaxAnswer($db, ['success' => 1, 'html' => ob_get_clean()]);
    }
}

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title   = $langs->trans('TodoBoard');
$helpUrl = 'FR:Module_' . $moduleName;

// Displayed events criteria (user, period, type of event, text), shared by the board and its counters
$todoFilters = reedcrmTodoGetFilters();
$todoColumns = reedcrmTodoGetKanbanColumns();
// Counted apart, then read a page at a time: a board of thousands of events weighs the same
// as a small one, "load more" fetching the rest column by column. The six pages are enriched
// together, so what the cards display is resolved once for the whole board
$todoCounts  = reedcrmTodoCountByColumn($db, $todoFilters, $todoColumns);
$todoPage    = reedcrmTodoGetColumnPages($db, $todoFilters, $todoColumns, $todoCounts);
// The user being filtered on travels with the list, so the selector never shows a criteria
// other than the one the board applied
$todoUsers   = reedcrmTodoGetSelectableUsers($db, (int) $todoFilters['user']);
$todoProject = reedcrmTodoGetProjectChoice($db, $user, (int) $todoFilters['project']);
$todoTypes   = reedcrmTodoGetEventTypes($db);
// A new task: the quick event form, refused without the EventPro rights. To do, and for the user and the project the
// board is filtered on
$todoCreateUrl = '';
if ($permissionToWrite && $user->hasRight('reedcrm', 'eventpro', 'read') && $user->hasRight('reedcrm', 'eventpro', 'write')) {
    $todoCreateUrl = dol_buildpath('/reedcrm/view/procard.php', 1) . '?' . http_build_query([
        'from_type'        => 'project',
        'from_id'          => (int) $todoFilters['project'],
        'task'             => 1,
        'actioncode'       => 'AC_OTH',
        'event_percentage' => 0,
        'event_user_id'    => (int) $todoFilters['user'] > 0 ? (int) $todoFilters['user'] : (int) $user->id,
    ]);
}

// The board scrolls sideways inside the page: _todo-kanban.scss bounds it with contain: inline-size. The body class
// classforhorizontalscrolloftabs did it before, but it keeps the width of the open left menu aside even once minimized
saturne_header(0, '', $title, $helpUrl);

// No tab row: its single "Todo" tab repeated the menu
// User, period, type of event and text criteria
require __DIR__ . '/../core/tpl/todo/todo_filters.tpl.php';

// The board itself, one column per event status
require __DIR__ . '/../core/tpl/todo/todo_list_kanban.tpl.php';

// Side modal the button of a new task opens
if (!empty($todoCreateUrl)) {
    require __DIR__ . '/../core/tpl/view/eventpro/eventpro_modal.tpl.php';
}

// End of page
llxFooter();
$db->close();
