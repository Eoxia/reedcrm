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
 * \file    lib/reedcrm_relaunch.lib.php
 * \ingroup reedcrm
 * \brief   Single source of truth for the commercial relaunch widget.
 *
 *          Before this file the same four per-type pills were rebuilt in four places (the saturne
 *          list helper, the card footer hook, the legacy project list hook and the App bar) and the
 *          bucketing was re-implemented three times. Everything that answers "how many relaunches
 *          does this project have and in what state" now lives here, so the surfaces only choose a
 *          chrome.
 *
 *          Buckets follow the #873 mockup: the left button holds the PAST, the right one the events
 *          still TO DO in the future, and overdue items raise a warning on the left button instead
 *          of moving anywhere.
 */

require_once __DIR__ . '/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrm_todo.lib.php';

/**
 * Categories that make an agenda event a relaunch.
 *
 * Relaunches and reminders are deliberately tagged apart (a reminder must not inflate the relaunch
 * count), so every read has to union both or the "upcoming" button is structurally empty: reminders
 * are the only events this module ever creates with a future date and a to-do status.
 *
 * @return int[] Category ids, empty when the module was never configured
 */
function reedcrm_get_relaunch_category_ids(): array
{
    $ids = [
        getDolGlobalInt('REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG'),
        getDolGlobalInt('REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG'),
    ];

    return array_values(array_filter($ids, static function ($id) {
        return $id > 0;
    }));
}

/**
 * Delay after which a late relaunch stops being amber and turns red.
 *
 * Defaults to the native agenda threshold (MAIN_DELAY_ACTIONS_TODO, in days) so the widget agrees
 * with what Dolibarr already paints elsewhere, and stays overridable per install.
 *
 * @return int Delay in seconds
 */
function reedcrm_get_relaunch_late_delay(): int
{
    $days = getDolGlobalInt('REEDCRM_RELAUNCH_LATE_DELAY_DAYS');
    if ($days <= 0) {
        $days = getDolGlobalInt('MAIN_DELAY_ACTIONS_TODO', 7);
    }

    return $days * 24 * 3600;
}

/**
 * SQL restriction selecting the relaunch events of one project (or one thirdparty).
 *
 * $socid is only used when there is no project: on the saturne list the fetched row carries no
 * socid at all, and 4 of the tagged events of this base have a NULL fk_soc while their project has
 * one - filtering on both would silently hide them. Do not "repair" this.
 *
 * @param  DoliDB $db          Database handler
 * @param  int    $projectId   Project id, 0 when rendering on a thirdparty or proposal card
 * @param  int    $socid       Thirdparty id, used only when $projectId is 0
 * @param  bool   $withUntagged Also the relaunches the cron jobs raise and the events without a date, tagged or not
 * @return string              SQL fragment, empty when nothing can be scoped
 */
function reedcrm_get_relaunch_sql_filter(DoliDB $db, int $projectId, int $socid = 0, bool $withUntagged = false): string
{
    if ($projectId > 0) {
        $scope = 'a.fk_project = ' . $projectId;
    } elseif ($socid > 0) {
        $scope = 'a.fk_soc = ' . $socid;
    } else {
        return '';
    }

    return reedcrm_get_relaunch_scope_sql_filter($scope, $withUntagged);
}

/**
 * SQL restriction selecting the relaunch events matching a scope condition on the agenda events (alias a).
 *
 * @param  string $scope       Condition on the events, a correlation with the list row in a subquery
 * @param  bool   $withUntagged Also the relaunches the cron jobs raise and the events without a date, tagged or not
 * @return string              SQL fragment, empty when the module was never configured
 */
function reedcrm_get_relaunch_scope_sql_filter(string $scope, bool $withUntagged = false): string
{
    $categoryIds = reedcrm_get_relaunch_category_ids();
    if (empty($categoryIds) && !$withUntagged) {
        return '';
    }

    $kinds = [];
    if (!empty($categoryIds)) {
        $kinds[] = 'a.id IN (SELECT c.fk_actioncomm FROM ' . MAIN_DB_PREFIX . 'categorie_actioncomm as c WHERE c.fk_categorie IN (' . implode(',', $categoryIds) . '))';
    }
    if ($withUntagged) {
        // The relaunches raised by the cron jobs carry no tag, only their code (reedcrmtodocron.class.php)
        $kinds[] = reedcrmTodoGetRelaunchCodeCondition('a');
        $kinds[] = 'a.datep IS NULL';
    }

    $sql = ' AND a.entity IN (' . getEntity('agenda') . ')';
    $sql .= ' AND ' . $scope;
    $sql .= ' AND (' . implode(' OR ', $kinds) . ')';

    return $sql;
}

/**
 * Events still waiting for someone: percent -1 is not applicable, 0 to do, 100 done, only 0..99 is open.
 *
 * @return string SQL condition on the agenda events (alias a)
 */
function reedcrm_get_relaunch_todo_sql(): string
{
    return '(a.percent >= 0 AND a.percent < 100)';
}

/**
 * Sort criteria of the relaunch column of the opportunity list, by sort field.
 *
 * Each criterion is selected under its own name by reedcrm_get_relaunch_sort_sql(); the project id
 * after it breaks the ties, which are the rule on counts (most projects have nothing overdue) and
 * would otherwise let a project show on two pages.
 *
 * @return array<string, string> Translation key of the label, by sort field
 */
function reedcrm_get_relaunch_sort_keys(): array
{
    return [
        'relaunch_next,t.rowid'    => 'RelaunchSortNext',
        'relaunch_overdue,t.rowid' => 'RelaunchSortOverdue',
    ];
}

/**
 * Value of one sort criterion of the relaunch column, computed for each project of the list.
 *
 * Same buckets as reedcrm_get_relaunch_counts(), so the sort follows the numbers of the widget:
 * next = the closest date still to do from now on (right button), overdue = still to do while
 * already past (the "!N" of the left button).
 *
 * @param  DoliDB $db        Database handler
 * @param  string $criterion relaunch_next or relaunch_overdue
 * @param  string $sortOrder asc or desc
 * @param  string $alias     Alias of the project table in the list query
 * @return string            SQL expression, empty for an unknown criterion or an unconfigured module
 */
function reedcrm_get_relaunch_sort_sql(DoliDB $db, string $criterion, string $sortOrder, string $alias = 't'): string
{
    $filter = reedcrm_get_relaunch_scope_sql_filter('a.fk_project = ' . $alias . '.rowid');
    if (empty($filter)) {
        return '';
    }

    $now   = "'" . $db->idate(dol_now()) . "'";
    $where = ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a WHERE ' . reedcrm_get_relaunch_todo_sql() . $filter;

    switch ($criterion) {
        case 'relaunch_overdue':
            return '(SELECT COUNT(a.id)' . $where . ' AND a.datep < ' . $now . ')';
        case 'relaunch_next':
            $next = '(SELECT MIN(a.datep)' . $where . ' AND a.datep >= ' . $now . ')';
            // The projects with nothing planned come last in both orders: an ascending sort puts NULL first
            return strtolower(trim($sortOrder)) === 'desc' ? $next : 'COALESCE(' . $next . ", '9999-12-31 23:59:59')";
        default:
            return '';
    }
}

/**
 * Counters behind the two buttons, in a single aggregated query.
 *
 * The previous implementation ran ActionComm::getActions() per row, which fetches every matching
 * event in full (1 + 2N queries) only to increment four integers. Here nothing leaves the database
 * but the four numbers and the two days printed under them, and the result is memoised for the page.
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $projectId Project id
 * @param  int    $socid     Thirdparty id, used only when $projectId is 0
 * @return array{past: int, upcoming: int, overdue: int, late: int, last: int, next: int} last and next are timestamps, 0 when there is none
 */
function reedcrm_get_relaunch_counts(DoliDB $db, int $projectId, int $socid = 0): array
{
    static $cache = [];

    $cacheKey = $projectId . '-' . $socid;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $empty = ['past' => 0, 'upcoming' => 0, 'overdue' => 0, 'late' => 0, 'last' => 0, 'next' => 0];

    $filter = reedcrm_get_relaunch_sql_filter($db, $projectId, $socid);
    if (empty($filter)) {
        return $cache[$cacheKey] = $empty;
    }

    $now  = "'" . $db->idate(dol_now()) . "'";
    $late = "'" . $db->idate(dol_now() - reedcrm_get_relaunch_late_delay()) . "'";

    $todo = reedcrm_get_relaunch_todo_sql();

    $sql  = 'SELECT';
    $sql .= ' SUM(CASE WHEN a.datep < ' . $now . ' THEN 1 ELSE 0 END) as past,';
    $sql .= ' SUM(CASE WHEN a.datep >= ' . $now . ' AND ' . $todo . ' THEN 1 ELSE 0 END) as upcoming,';
    $sql .= ' SUM(CASE WHEN a.datep < ' . $now . ' AND ' . $todo . ' THEN 1 ELSE 0 END) as overdue,';
    $sql .= ' SUM(CASE WHEN a.datep < ' . $late . ' AND ' . $todo . ' THEN 1 ELSE 0 END) as late,';
    // Same two buckets as the counters: the most recent of the past, the closest of what is to come
    $sql .= ' MAX(CASE WHEN a.datep < ' . $now . ' THEN a.datep END) as last_date,';
    $sql .= ' MIN(CASE WHEN a.datep >= ' . $now . ' AND ' . $todo . ' THEN a.datep END) as next_date';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' WHERE 1 = 1' . $filter;

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('reedcrm_get_relaunch_counts ' . $db->lasterror(), LOG_ERR);
        return $cache[$cacheKey] = $empty;
    }

    $obj = $db->fetch_object($resql);
    $db->free($resql);

    return $cache[$cacheKey] = [
        'past'     => (int) ($obj->past ?? 0),
        'upcoming' => (int) ($obj->upcoming ?? 0),
        'overdue'  => (int) ($obj->overdue ?? 0),
        'late'     => (int) ($obj->late ?? 0),
        'last'     => !empty($obj->last_date) ? (int) $db->jdate($obj->last_date) : 0,
        'next'     => !empty($obj->next_date) ? (int) $db->jdate($obj->next_date) : 0,
    ];
}

/**
 * Day of a relaunch as printed under its counter: "Today", "Yesterday", "3 d ago" on the past
 * side, "Tomorrow" or the short weekday and date on the side still to come.
 *
 * Days are compared on the calendar of the user, not as 24 h slices: an event at 23:00 yesterday
 * is "Yesterday" at 08:00 today, not "Today".
 *
 * @param  int    $timestamp Date of the event
 * @return string            Label ready to print
 */
function reedcrm_get_relaunch_day_label(int $timestamp): string
{
    global $langs;

    $utc   = new DateTimeZone('UTC');
    $today = new DateTime(dol_print_date(dol_now(), '%Y-%m-%d', 'tzuserrel'), $utc);
    $day   = new DateTime(dol_print_date($timestamp, '%Y-%m-%d', 'tzuserrel'), $utc);
    $diff  = (int) $today->diff($day)->format('%r%a');

    if ($diff === 0) {
        return $langs->trans('Today');
    }
    if ($diff === -1) {
        return $langs->trans('Yesterday');
    }
    if ($diff === 1) {
        return $langs->trans('Tomorrow');
    }
    if ($diff < 0) {
        return $langs->trans('RelaunchDaysAgo', -$diff);
    }

    // The short date of the language without its year, so the order of day and month follows it
    $dayMonth = preg_replace('/[^%a-zA-Z]*%Y[^%a-zA-Z]*/', '', $langs->trans('FormatDateShort'));

    return dol_print_date($timestamp, '%a ' . $dayMonth, 'tzuserrel');
}

/**
 * Rows behind the panel, for one bucket.
 *
 * Two queries whatever the volume: one for the events, one for the assigned contacts. The contact
 * is read from the resources table because the event handler only ever writes socpeopleassigned -
 * a.fk_contact stays null, which is why the "Qui" column of the old tooltip was always empty.
 *
 * @param  DoliDB $db          Database handler
 * @param  int    $projectId   Project id
 * @param  int    $socid       Thirdparty id, used only when $projectId is 0
 * @param  string $scope       'past', 'upcoming', 'todo' (still to do, past or not, the oldest first) or '' for everything
 * @param  int    $limit       Maximum number of rows
 * @param  bool   $withUntagged Also the relaunches the cron jobs raise and the events without a date, tagged or not
 * @param  int    $assignedTo  User the events must be assigned to, 0 for everybody's
 * @return array[]             Rows ready to print
 */
function reedcrm_get_relaunch_rows(DoliDB $db, int $projectId, int $socid = 0, string $scope = '', int $limit = 20, bool $withUntagged = false, int $assignedTo = 0): array
{
    $filter = reedcrm_get_relaunch_sql_filter($db, $projectId, $socid, $withUntagged);
    if (empty($filter)) {
        return [];
    }

    if ($assignedTo > 0) {
        $filter .= ' AND EXISTS (SELECT 1 FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as ar WHERE ar.fk_actioncomm = a.id AND ar.element_type = 'user' AND ar.fk_element = " . $assignedTo . ')';
    }

    $now  = "'" . $db->idate(dol_now()) . "'";
    $todo = reedcrm_get_relaunch_todo_sql();

    if ($scope === 'upcoming') {
        $filter .= ' AND a.datep >= ' . $now . ' AND ' . $todo;
        $order   = ' ORDER BY a.datep ASC';
    } elseif ($scope === 'past') {
        $filter .= ' AND a.datep < ' . $now;
        $order   = ' ORDER BY a.datep DESC';
    } elseif ($scope === 'todo') {
        // The most overdue first. An event without a date is late on nothing, it comes last
        $filter .= ' AND ' . $todo;
        $order   = ' ORDER BY a.datep IS NULL, a.datep ASC, a.id ASC';
    } else {
        $order = ' ORDER BY a.datep DESC';
    }

    $sql  = 'SELECT a.id, a.datep, a.percent, a.label, a.note, a.code, a.fk_user_action, a.fk_user_author,';
    $sql .= ' u.rowid as user_id, u.lastname as user_lastname, u.firstname as user_firstname, u.photo as user_photo,';
    $sql .= ' (SELECT r.fk_element FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as r';
    $sql .= '  WHERE r.fk_actioncomm = a.id AND r.element_type = \'socpeople\' LIMIT 1) as contact_id';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = a.fk_user_action';
    $sql .= ' WHERE 1 = 1' . $filter;
    $sql .= $order;
    $sql .= $db->plimit($limit > 0 ? $limit : 20, 0);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('reedcrm_get_relaunch_rows ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $rows       = [];
    $contactIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $rows[] = [
            'id'            => (int) $obj->id,
            'datep'         => $db->jdate($obj->datep),
            'percent'       => (int) $obj->percent,
            'label'         => (string) $obj->label,
            'note'          => (string) $obj->note,
            'code'          => (string) $obj->code,
            'type_key'      => reedcrm_get_relaunch_type_key((string) $obj->code),
            'user_id'       => (int) $obj->user_id,
            'author_id'     => (int) $obj->fk_user_author,
            'user_name'     => trim(trim((string) $obj->user_lastname) . ' ' . trim((string) $obj->user_firstname)),
            'user_photo'    => (string) $obj->user_photo,
            'contact_id'    => (int) $obj->contact_id,
            'contact_name'  => '',
        ];
        if (!empty($obj->contact_id)) {
            $contactIds[(int) $obj->contact_id] = (int) $obj->contact_id;
        }
    }
    $db->free($resql);

    if (!empty($contactIds)) {
        $sqlContacts  = 'SELECT rowid, lastname, firstname FROM ' . MAIN_DB_PREFIX . 'socpeople';
        $sqlContacts .= ' WHERE rowid IN (' . implode(',', $contactIds) . ')';

        $resqlContacts = $db->query($sqlContacts);
        if ($resqlContacts) {
            $names = [];
            while ($obj = $db->fetch_object($resqlContacts)) {
                $names[(int) $obj->rowid] = trim(trim((string) $obj->lastname) . ' ' . trim((string) $obj->firstname));
            }
            $db->free($resqlContacts);

            foreach ($rows as &$row) {
                if (!empty($row['contact_id']) && isset($names[$row['contact_id']])) {
                    $row['contact_name'] = $names[$row['contact_id']];
                }
            }
            unset($row);
        }
    }

    return $rows;
}

/**
 * Descriptions of relaunches, as plain text, for the tooltip of the panel.
 *
 * Read with the rule of comm/action/card.php: every event, or the events the user wrote, owns or is assigned to.
 *
 * @param  DoliDB             $db   Database handler
 * @param  User               $user User reading the panel
 * @param  array[]            $rows Rows of reedcrm_get_relaunch_rows()
 * @return array<int, string>       Descriptions by id of the event, without the empty ones
 */
function reedcrm_get_relaunch_descriptions(DoliDB $db, User $user, array $rows): array
{
    $descriptions = [];
    foreach ($rows as $row) {
        // The editor writes a line feed after each <br> and each block: only one line break is kept for them
        $text = preg_replace('/<\/(p|div|li|tr|h[1-6])>\s*/i', '<br>', $row['note']);
        $text = trim(preg_replace('/\n\s*\n\s*/', "\n\n", dol_string_nohtmltag($text, 2)));
        if ($text !== '') {
            $descriptions[$row['id']] = dol_trunc($text, 1500);
        }
    }

    if (empty($descriptions) || $user->hasRight('agenda', 'allactions', 'read')) {
        return $descriptions;
    }
    if (!$user->hasRight('agenda', 'myactions', 'read')) {
        return [];
    }

    $sql  = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' WHERE a.id IN (' . $db->sanitize(implode(',', array_keys($descriptions))) . ')';
    $sql .= ' AND (a.fk_user_author = ' . ((int) $user->id) . ' OR a.fk_user_action = ' . ((int) $user->id);
    $sql .= ' OR EXISTS (SELECT 1 FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as ar';
    $sql .= " WHERE ar.fk_actioncomm = a.id AND ar.element_type = 'user' AND ar.fk_element = " . ((int) $user->id) . '))';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $readable = [];
    while ($obj = $db->fetch_object($resql)) {
        $readable[(int) $obj->id] = true;
    }
    $db->free($resql);

    return array_intersect_key($descriptions, $readable);
}

/**
 * State of one relaunch row, as shown by its badge.
 *
 * @param  array $row Row of reedcrm_get_relaunch_rows()
 * @param  int   $now Reference timestamp
 * @return array{key: string, css: string, late_days: int}
 */
function reedcrm_get_relaunch_row_state(array $row, int $now): array
{
    $choices = reedcrm_get_relaunch_status_choices();
    $status  = reedcrm_get_relaunch_status_choice($row['percent']);

    if ($status === -1 || $status === 100) {
        return $choices[$status] + ['late_days' => 0];
    }

    // Started or not, a relaunch whose day has passed is still waiting for someone
    $lateDays = (!empty($row['datep']) && $row['datep'] < $now) ? (int) floor(($now - $row['datep']) / 86400) : 0;
    if ($status === 0 && !empty($row['datep']) && $row['datep'] < $now) {
        return ['key' => 'RelaunchOverdue', 'css' => 'badge-status8 reedcrm-relaunch-row-overdue', 'late_days' => $lateDays];
    }

    return $choices[$status] + ['late_days' => $lateDays];
}

/**
 * Statuses offered by the selector of the panel, the four of the native agenda filter, keyed by the
 * progress written for each one. "Running" writes 50 % as the agenda does. Its badge is not
 * badge-status3: eldy paints it almost like badge-status1 and the modern theme exactly like it.
 *
 * @return array<int, array{key: string, css: string}> In the order of the selector
 */
function reedcrm_get_relaunch_status_choices(): array
{
    return [
        0   => ['key' => 'ToDo', 'css' => 'badge-status1'],
        50  => ['key' => 'ActionRunningShort', 'css' => 'reedcrm-relaunch-badge-running'],
        100 => ['key' => 'Done', 'css' => 'badge-status4'],
        -1  => ['key' => 'ActionNotApplicable', 'css' => 'badge-status9'],
    ];
}

/**
 * Status of the selector matching a progress: any progress between 1 and 99 % is "running".
 *
 * @param  int $percent Progress of the event
 * @return int          Key of reedcrm_get_relaunch_status_choices()
 */
function reedcrm_get_relaunch_status_choice(int $percent): int
{
    if ($percent < 0) {
        return -1;
    }
    if ($percent >= 100) {
        return 100;
    }

    return $percent > 0 ? 50 : 0;
}

/**
 * Whether the user may change the status of a relaunch, with the rule of comm/action/card.php:
 * every event, or the events the user wrote or owns.
 *
 * @param  User $user     User
 * @param  int  $authorId Author of the event
 * @param  int  $ownerId  Owner of the event
 * @return bool
 */
function reedcrm_user_can_edit_relaunch(User $user, int $authorId, int $ownerId): bool
{
    if ($user->hasRight('agenda', 'allactions', 'create')) {
        return true;
    }

    return ($authorId == $user->id || $ownerId == $user->id) && $user->hasRight('agenda', 'myactions', 'create');
}

/**
 * Whether an agenda event is tagged as a relaunch or a reminder, the events the widget counts.
 *
 * @param  DoliDB $db      Database handler
 * @param  int    $eventId Agenda event id
 * @return bool
 */
function reedcrm_is_relaunch_event(DoliDB $db, int $eventId): bool
{
    $categoryIds = reedcrm_get_relaunch_category_ids();
    if ($eventId <= 0 || empty($categoryIds)) {
        return false;
    }

    $sql  = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'categorie_actioncomm';
    $sql .= ' WHERE fk_actioncomm = ' . $eventId;
    $sql .= ' AND fk_categorie IN (' . implode(',', $categoryIds) . ')';

    $resql = $db->query($sql);
    if (!$resql) {
        return false;
    }

    $obj = $db->fetch_object($resql);
    $db->free($resql);

    return !empty($obj->nb);
}

/**
 * Dates of a relaunch closed ahead of time. One of the past keeps its dates. One still to come moves to now, or it
 * would stay in the future, counted on neither button. Now is the minute already started, strictly before the
 * instant the counters are worked out next, or the event would sit on the boundary, neither past nor to come.
 *
 * @param  ActionComm $actionComm Event about to be closed, its dates changed in place
 * @return array{datep: int, datef: int}|null Dates it carried before, null when they are kept
 */
function reedcrm_relaunch_close_ahead_of_time(ActionComm $actionComm): ?array
{
    $now = dol_now();
    if (!empty($actionComm->datep) && $actionComm->datep <= $now) {
        return null;
    }

    $previous = [
        'datep' => (int) $actionComm->datep,
        'datef' => (int) $actionComm->datef,
    ];

    $doneAt            = ($now - 1) - (($now - 1) % 60);
    $actionComm->datep = $doneAt;
    $actionComm->datef = $doneAt;

    return $previous;
}

/**
 * Project and thirdparty whose relaunches belong to an object, as the relaunch widget of its card reads them: the
 * project for a project, the thirdparty otherwise.
 *
 * @param  CommonObject $object Project, thirdparty, or any object carrying a thirdparty
 * @return array{0: int, 1: int} Project id, thirdparty id
 */
function reedcrm_get_relaunch_object_scope(CommonObject $object): array
{
    if ($object->element === 'project') {
        return [(int) $object->id, 0];
    }

    return [0, $object->element === 'societe' ? (int) $object->id : (int) $object->socid];
}

/**
 * Relaunches still to do of a project (or a thirdparty) that the user may close, the most overdue first: listed under
 * the complete event form, to tick the ones whose subject the exchange dealt with. The relaunches the cron jobs raise
 * are listed too, though untagged, and so are the events still to do without a date, which come last.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      User filling the form
 * @param  int    $projectId Project id
 * @param  int    $socid     Thirdparty id, used only when $projectId is 0
 * @return array[]           Rows of reedcrm_get_relaunch_rows()
 */
function reedcrm_get_relaunch_closable_rows(DoliDB $db, User $user, int $projectId, int $socid = 0): array
{
    $rows = reedcrm_get_relaunch_rows($db, $projectId, $socid, 'todo', 50, true);

    return array_values(array_filter($rows, static function (array $row) use ($user): bool {
        return reedcrm_user_can_edit_relaunch($user, (int) $row['author_id'], (int) $row['user_id']);
    }));
}

/**
 * Close the relaunches ticked under the complete event form: their subjects were dealt with during the exchange the
 * new event logs. Only what the form could list is closed, an open relaunch (tagged, raised by the cron jobs, or an open
 * event without a date) of the
 * same project (or thirdparty) that the user may edit. One still to come, or without a date, is closed now, as from the
 * panel of the widget. Each one closed names the new event at the end of its description.
 *
 * @param  DoliDB          $db           Database handler
 * @param  User            $user         User closing them
 * @param  array           $eventIds     Ids of the ticked events
 * @param  int             $projectId    Project of the form
 * @param  int             $socid        Thirdparty of the form, used only when $projectId is 0
 * @param  ActionComm|null $closingEvent Event just added by the form, which closes them
 * @return int                           Number of events closed
 */
function reedcrm_close_relaunch_events(DoliDB $db, User $user, array $eventIds, int $projectId, int $socid = 0, ?ActionComm $closingEvent = null): int
{
    global $langs;

    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

    // Written in the description of each event closed: once Done, nothing else told which exchange dealt with it
    $closedByNote = '';
    if ($closingEvent !== null && $closingEvent->id > 0) {
        $closingLabel = trim((string) $closingEvent->label);
        $closedByNote = $langs->transnoentities('RelaunchClosedByEvent', $closingLabel !== '' ? $closingLabel : $langs->transnoentities('RelaunchNoTitle'), dol_print_date($closingEvent->datep, 'dayhour', 'tzuserrel'), (string) ($closingEvent->ref ?: $closingEvent->id));
    }

    $closed = 0;
    foreach (array_unique(array_map('intval', $eventIds)) as $eventId) {
        $actionComm = new ActionComm($db);
        if ($eventId <= 0 || $actionComm->fetch($eventId) <= 0) {
            continue;
        }

        $inScope = $projectId > 0 ? (int) $actionComm->fk_project === $projectId : ($socid > 0 && (int) $actionComm->socid === $socid);
        $isOpen  = $actionComm->percentage >= 0 && $actionComm->percentage < 100;
        // The form lists the relaunches of the cron jobs and the events without a date whatever their tags
        $isCronRelaunch = in_array((string) $actionComm->code, [REEDCRM_TODO_CODE_PROPAL_RELAUNCH, REEDCRM_TODO_CODE_INVOICE_RELAUNCH], true);
        $isListed       = empty($actionComm->datep) || $isCronRelaunch || reedcrm_is_relaunch_event($db, $eventId);
        if (!$inScope || !$isOpen || !$isListed
            || !reedcrm_user_can_edit_relaunch($user, (int) $actionComm->authorid, (int) $actionComm->userownerid)) {
            continue;
        }

        $actionComm->oldcopy = clone $actionComm;
        reedcrm_relaunch_close_ahead_of_time($actionComm);
        $actionComm->percentage = 100;
        if ($closedByNote !== '') {
            // On a line of its own, escaped when the description is HTML
            $actionComm->note_private = dol_concatdesc((string) $actionComm->note_private, $closedByNote);
        }

        if ($actionComm->update($user) > 0) {
            $closed++;
        } else {
            dol_syslog('reedcrm_close_relaunch_events ' . $eventId . ' ' . $actionComm->error, LOG_ERR);
        }
    }

    return $closed;
}

/**
 * Proposals a relaunch may be about: the open ones (validated, waiting for an answer) of the third party, those of the
 * project first. The proposal the form was opened from is listed too, whatever its status. Only what the user may read.
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       User filling the form
 * @param  int    $socid      Third party relaunched, 0 to list the proposals of the project alone
 * @param  int    $projectId  Project relaunched, 0 for none
 * @param  int    $proposalId Proposal the form was opened from, 0 for none
 * @return array<int, array{id: int, ref: string, ref_client: string, date: int, total_ht: float, project: string}> Keyed by proposal id
 */
function reedcrm_get_relaunch_proposals(DoliDB $db, User $user, int $socid, int $projectId = 0, int $proposalId = 0): array
{
    if (($socid <= 0 && $projectId <= 0) || !isModEnabled('propal') || !$user->hasRight('propal', 'lire')) {
        return [];
    }

    require_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propal.class.php';
    require_once __DIR__ . '/reedcrm_pwa_list.lib.php';

    $sql  = 'SELECT p.rowid, p.ref, p.ref_client, p.datep, p.total_ht, pr.title as project_title';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'propal as p';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet as pr ON pr.rowid = p.fk_projet';
    $sql .= ' WHERE p.entity IN (' . getEntity('propal') . ')';
    $sql .= $socid > 0 ? ' AND p.fk_soc = ' . $socid : ' AND p.fk_projet = ' . $projectId;
    $sql .= ' AND (p.fk_statut = ' . Propal::STATUS_VALIDATED . ' OR p.rowid = ' . $proposalId . ')';
    $sql .= reedcrm_pwa_list_get_thirdparty_sql($user, 'p.fk_soc');
    $sql .= ' ORDER BY CASE WHEN p.rowid = ' . $proposalId . ' THEN 0 WHEN p.fk_projet = ' . $projectId . ' THEN 1 ELSE 2 END, p.datep DESC, p.rowid DESC';
    $sql .= $db->plimit(50);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('reedcrm_get_relaunch_proposals ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $proposals = [];
    while ($obj = $db->fetch_object($resql)) {
        $proposals[(int) $obj->rowid] = [
            'id'         => (int) $obj->rowid,
            'ref'        => (string) $obj->ref,
            'ref_client' => (string) $obj->ref_client,
            'date'       => (int) $db->jdate($obj->datep),
            'total_ht'   => (float) $obj->total_ht,
            'project'    => (string) $obj->project_title,
        ];
    }
    $db->free($resql);

    return $proposals;
}

/**
 * Project and third party whose proposals the forms of the relaunch widget list. Unlike its relaunches
 * (reedcrm_get_relaunch_object_scope()), the proposals of a project are searched on its whole third party: one call may
 * deal with the proposals of several projects.
 *
 * @param  CommonObject $object Project, third party, or any object carrying a third party
 * @return array{0: int, 1: int} Project id, third party id
 */
function reedcrm_get_relaunch_proposal_scope(CommonObject $object): array
{
    return [
        $object->element === 'project' ? (int) $object->id : 0,
        $object->element === 'societe' ? (int) $object->id : (int) $object->socid,
    ];
}

/**
 * Proposals ticked under the forms of the relaunch widget, reduced to the ones those forms could list.
 *
 * @param  DoliDB       $db     Database handler
 * @param  User         $user   User posting the form
 * @param  CommonObject $object Object of the form
 * @return int[]                Ids of the proposals
 */
function reedcrm_get_posted_relaunch_proposals(DoliDB $db, User $user, CommonObject $object): array
{
    $ticked = array_map('intval', GETPOST('proposal_ids', 'array:int'));
    if (empty($ticked)) {
        return [];
    }

    [$projectId, $socid] = reedcrm_get_relaunch_proposal_scope($object);

    return array_values(array_intersect($ticked, array_keys(reedcrm_get_relaunch_proposals($db, $user, $socid, $projectId, GETPOSTINT('propal_id')))));
}

/**
 * Ticket the forms of the relaunch widget were opened from, reduced to one the user may read and that belongs to the
 * third party (or the project) of the form.
 *
 * @param  DoliDB       $db     Database handler
 * @param  User         $user   User posting the form
 * @param  CommonObject $object Object of the form
 * @return int                  Id of the ticket, 0 for none
 */
function reedcrm_get_posted_relaunch_ticket(DoliDB $db, User $user, CommonObject $object): int
{
    $ticketId = GETPOSTINT('ticket_id');
    if ($ticketId <= 0 || !isModEnabled('ticket') || !$user->hasRight('ticket', 'read')) {
        return 0;
    }

    require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

    $ticket = new Ticket($db);
    if ($ticket->fetch($ticketId) <= 0) {
        return 0;
    }

    [$projectId, $socid] = reedcrm_get_relaunch_object_scope($object);
    $inScope = $projectId > 0 ? (int) $ticket->fk_project === $projectId : ($socid > 0 && (int) $ticket->fk_soc === $socid);

    return $inScope ? (int) $ticket->id : 0;
}

/**
 * Proposals agenda events are about: the linked object of the event, then the other proposals relaunched with it, kept
 * in the links between objects (reedcrm_create_relaunch_event()).
 *
 * @param  DoliDB $db       Database handler
 * @param  User   $user     User reading them
 * @param  int[]  $eventIds Ids of the events
 * @return array<int, array<int, string>> References of the proposals by proposal id, by event id
 */
function reedcrm_get_events_proposals(DoliDB $db, User $user, array $eventIds): array
{
    $eventIds = array_filter(array_map('intval', $eventIds));
    if (empty($eventIds) || !isModEnabled('propal') || !$user->hasRight('propal', 'lire')) {
        return [];
    }

    $idList = implode(',', $eventIds);
    $entity = ' AND p.entity IN (' . getEntity('propal') . ')';

    $sql  = 'SELECT a.id as event_id, p.rowid, p.ref FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'propal as p ON p.rowid = a.fk_element';
    $sql .= " WHERE a.elementtype = 'propal' AND a.id IN (" . $idList . ')' . $entity;
    $sql .= ' UNION SELECT ee.fk_target as event_id, p.rowid, p.ref FROM ' . MAIN_DB_PREFIX . 'element_element as ee';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'propal as p ON p.rowid = ee.fk_source';
    $sql .= " WHERE ee.sourcetype = 'propal' AND ee.targettype = 'action' AND ee.fk_target IN (" . $idList . ')' . $entity;

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog('reedcrm_get_events_proposals ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $proposals = [];
    while ($obj = $db->fetch_object($resql)) {
        $proposals[(int) $obj->event_id][(int) $obj->rowid] = (string) $obj->ref;
    }
    $db->free($resql);

    return $proposals;
}

/**
 * Widen the query of the events of a proposal or of a ticket to the relaunches kept in the links between objects
 * (reedcrm_create_relaunch_event()): the core only reads the linked object of the event, it would not show them.
 *
 * @param  string $sql         Query of the core listing the events of the object (events under the alias a)
 * @param  string $condition   Condition of that query on the linked object of the event
 * @param  string $elementType Type of the object, 'propal' or 'ticket'
 * @param  int    $objectId    Object
 * @return string              Query, unchanged when the condition is not in it
 */
function reedcrm_add_linked_relaunches(string $sql, string $condition, string $elementType, int $objectId): string
{
    global $db;

    $linked  = 'a.id IN (SELECT ee.fk_target FROM ' . MAIN_DB_PREFIX . 'element_element as ee';
    $linked .= " WHERE ee.sourcetype = '" . $db->escape($elementType) . "' AND ee.targettype = 'action' AND ee.fk_source = " . $objectId . ')';

    return str_replace($condition, '((' . $condition . ') OR ' . $linked . ')', $sql);
}

/**
 * What the two buttons print for a set of counters: the content of each one and the classes that
 * colour it. Shared by the widget and by the status toggle of the panel, which repaints the buttons
 * of the page after a change instead of reloading it.
 *
 * @param  array $counts reedcrm_get_relaunch_counts()
 * @return array<string, array{content: string, classes: string[]}> Keyed by scope, 'past' then 'upcoming'
 */
function reedcrm_get_relaunch_segments(array $counts): array
{
    global $langs;

    $segments = [
        'past' => [
            'picto' => 'headset',
            'count' => $counts['past'],
            'day'   => $counts['last'] > 0 ? reedcrm_get_relaunch_day_label($counts['last']) : $langs->trans('RelaunchNever'),
        ],
        'upcoming' => [
            'picto' => $counts['upcoming'] > 0 ? 'bell' : 'bell-slash',
            'count' => $counts['upcoming'],
            'day'   => $counts['next'] > 0 ? reedcrm_get_relaunch_day_label($counts['next']) : $langs->trans('RelaunchNothingPlanned'),
        ],
    ];

    $result = [];
    foreach ($segments as $scope => $segment) {
        $classes = [];
        if ($scope === 'past' && $counts['overdue'] > 0) {
            $classes[] = $counts['late'] > 0 ? 'is-late' : 'is-overdue';
        }
        if ($segment['count'] === 0) {
            $classes[] = 'is-empty';
        }

        // Spans, not divs: the list cells flatten every div they contain (saturne _list-cell.scss)
        $content  = '<span class="reedcrm-relaunch-line">';
        $content .= '<i class="fas fa-' . $segment['picto'] . '"></i>';
        $content .= '<span class="reedcrm-relaunch-count">' . (int) $segment['count'] . '</span>';
        if ($scope === 'past' && $counts['overdue'] > 0) {
            $content .= '<span class="reedcrm-relaunch-overdue" title="' . dol_escape_htmltag($langs->trans('RelaunchOverdueCount', $counts['overdue'])) . '">';
            $content .= '<i class="fas fa-exclamation"></i>' . (int) $counts['overdue'];
            $content .= '</span>';
        }
        $content .= '</span>';
        $content .= '<span class="reedcrm-relaunch-day">' . $segment['day'] . '</span>';

        $result[$scope] = ['content' => $content, 'classes' => $classes];
    }

    return $result;
}

/**
 * The two-button relaunch widget, shared by every surface.
 *
 * Left button holds the past and raises the overdue warning, right button holds what is still to be
 * done. Each one prints its counter on top and, underneath, the day of the last relaunch or of the
 * next one. The "+" of the left button opens the complete event form (event + optional reminder),
 * the one of the right button opens the direct reminder form.
 *
 * @param  array $params projectId, socid, mode ('modal' on desktop, 'link' in the App), canCreate,
 *                       extraQuery appended to the creation urls, wrapperClass, fullEventFocus (selector
 *                       of the complete event form when the page already shows it, as the CardPro does:
 *                       the "+" of the left button goes to it instead of opening a second copy, with the
 *                       same ids, in the modal), hoverPanel (false: hovering a button does not open the list
 *                       of the relaunches, as in the App: opportunity page and call list)
 * @return string        HTML output
 */
function reedcrm_render_relaunch_widget(array $params): string
{
    global $db, $langs, $user;

    $projectId      = (int) ($params['projectId'] ?? 0);
    $socid          = (int) ($params['socid'] ?? 0);
    $mode           = (string) ($params['mode'] ?? 'modal');
    $extraQuery     = (string) ($params['extraQuery'] ?? '');
    $wrapperClass   = (string) ($params['wrapperClass'] ?? '');
    $fullEventFocus = (string) ($params['fullEventFocus'] ?? '');
    $hoverPanel     = (bool) ($params['hoverPanel'] ?? true);
    // The "+" open the CardPro form (view/procard.php, view/frontend/pwa_relaunch.php), refused without the
    // EventPro rights: an agenda right alone showed the access denied page inside the modal
    $canCreate    = array_key_exists('canCreate', $params)
        ? (bool) $params['canCreate']
        : $user->hasRight('agenda', 'myactions', 'create') && $user->hasRight('reedcrm', 'eventpro', 'write');

    $langs->loadLangs(['reedcrm@reedcrm', 'agenda']);

    $counts    = reedcrm_get_relaunch_counts($db, $projectId, $socid);
    $dialogUrl = dol_buildpath('/reedcrm/ajax/get_relaunches_list.php', 1);

    if ($mode === 'link') {
        $createBase = dol_buildpath('/reedcrm/view/frontend/pwa_relaunch.php', 1);
        $createBase .= '?from_id=' . $projectId . '&from_type=project';
    } elseif ($projectId > 0) {
        $createBase = dol_buildpath('/reedcrm/view/procard.php', 1) . '?from_id=' . $projectId . '&from_type=project&project_id=' . $projectId;
    } else {
        $createBase = dol_buildpath('/reedcrm/view/procard.php', 1) . '?from_id=' . $socid . '&from_type=societe';
    }
    $createBase .= $extraQuery;

    $states   = reedcrm_get_relaunch_segments($counts);
    $segments = [
        'past' => [
            'title' => $langs->trans('RelaunchScopePastTooltip'),
            // Without javascript, the link opens the note tab of the form of the page
            'add'   => $fullEventFocus !== '' ? $createBase . '&tab=note#addeventform' : $createBase,
            'addTitle' => $langs->trans('RelaunchAddFullEvent'),
            'focus' => $fullEventFocus,
        ],
        'upcoming' => [
            'title' => $langs->trans('RelaunchScopeUpcomingTooltip'),
            'add'   => $createBase . '&mode=reminder',
            'addTitle' => $langs->trans('RelaunchAddDirectReminder'),
        ],
    ];

    // Framed with the ReedCRM logo on every surface, so that the buttons read as ReedCRM's among those of the page
    $out  = '<div class="reedcrm-relaunch-wrapper' . ($wrapperClass !== '' ? ' ' . $wrapperClass : '') . '">';
    $out .= '<img src="' . dol_buildpath('/reedcrm/img/reedcrm_color.png', 1) . '" class="reedcrm-relaunch-logo" alt="ReedCRM">';
    $out .= '<div class="reedcrm-relaunch-buttons reedcrm-relaunch-duo" data-project-id="' . $projectId . '" data-socid="' . $socid . '">';

    foreach ($segments as $scope => $segment) {
        $classes = array_merge(['reedcrm-relaunch-button', 'reedcrm-relaunch-seg', 'reedcrm-relaunch-seg-' . $scope], $states[$scope]['classes']);
        if (!$hoverPanel) {
            // Skipped by the hover panel (eventpro.js) and drawn without the look of a clickable button
            $classes[] = 'is-static';
        }

        $out .= '<div class="' . implode(' ', $classes) . '"';
        $out .= ' data-relaunch-scope="' . $scope . '"';
        $out .= ' data-project-id="' . $projectId . '"';
        $out .= ' data-socid="' . $socid . '"';
        if ($hoverPanel) {
            // Kept for the hover panel, which still keys on the historical attribute
            $out .= ' data-relaunch-type="all"';
            $out .= ' data-dialog-url="' . dol_escape_htmltag($dialogUrl) . '"';
            $out .= ' data-dialog-title="' . dol_escape_htmltag($segment['title']) . '"';
            $out .= ' data-limit="20"';
        }
        $out .= '>';

        $out .= '<div class="reedcrm-relaunch-btn-content">' . $states[$scope]['content'] . '</div>';

        if ($canCreate) {
            if ($mode === 'link' || !empty($segment['focus'])) {
                $out .= '<a class="reedcrm-relaunch-add" href="' . dol_escape_htmltag($segment['add']) . '"';
                if (!empty($segment['focus'])) {
                    $out .= ' data-focus="' . dol_escape_htmltag($segment['focus']) . '"';
                }
                $out .= ' title="' . dol_escape_htmltag($segment['addTitle']) . '" aria-label="' . dol_escape_htmltag($segment['addTitle']) . '">';
                $out .= '<i class="fas fa-plus"></i>';
                $out .= '</a>';
            } else {
                $out .= '<div class="reedcrm-relaunch-add modal-open reedcrm-modal-open"';
                $out .= ' title="' . dol_escape_htmltag($segment['addTitle']) . '"';
                $out .= ' data-project-id="' . $projectId . '"';
                $out .= ' data-modal-url="' . dol_escape_htmltag($segment['add']) . '">';
                $out .= '<i class="fas fa-plus"></i>';
                $out .= '<input type="hidden" class="modal-options" data-modal-to-open="eventproCardModal">';
                $out .= '</div>';
            }
        }

        $out .= '</div>';
    }

    $out .= '</div>';
    $out .= '</div>';

    return $out;
}
