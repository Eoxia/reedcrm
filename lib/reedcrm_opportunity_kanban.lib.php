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
 * \file    lib/reedcrm_opportunity_kanban.lib.php
 * \ingroup reedcrm
 * \brief   Opportunity board: the opportunities on a Kanban whose columns are the steps of the opportunity
 *          status dictionary (c_lead_status), each with its probability
 */

require_once __DIR__ . '/reedcrm.lib.php';
require_once __DIR__ . '/reedcrm_features.lib.php';
require_once __DIR__ . '/reedcrm_todo.lib.php';
require_once __DIR__ . '/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrm_project_model.lib.php';

/**
 * Criteria of the state of the opportunities shown, in the order of the selector
 *
 * @return string[] Keys of the states
 */
function reedcrmOppKanbanGetStates(): array
{
    return ['open', 'late', 'won', 'lost', 'all'];
}

/**
 * Columns of the board: the active steps of the dictionary in its order, the one of the project card
 *
 * The opportunities on no step, or on a step taken out of the dictionary since, gather in a first
 * column that is only shown when it holds some: it takes no card, a step being picked from the others.
 *
 * @param  DoliDB $db Database handler
 * @return array      Columns: key, id and code of the step, label, probability, kind (open, won, lost or none), tone
 */
function reedcrmOppKanbanGetColumns(DoliDB $db): array
{
    global $langs;

    $columns = [[
        'key'     => 'none',
        'id'      => 0,
        'code'    => '',
        'label'   => $langs->trans('OppKanbanNoStep'),
        'percent' => null,
        'kind'    => 'none',
        'tone'    => 'none',
    ]];

    $sql   = 'SELECT rowid, code, label, percent FROM ' . MAIN_DB_PREFIX . 'c_lead_status';
    $sql  .= ' WHERE active = 1 ORDER BY position ASC, rowid ASC';
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $columns;
    }

    // The open steps take their tone in their order, from the coldest to the hottest
    $openStep = 0;
    while ($obj = $db->fetch_object($resql)) {
        $code  = (string) $obj->code;
        $label = $langs->trans('OppStatus' . $code);
        if ($label === 'OppStatus' . $code) {
            $label = (string) $obj->label;
        }

        $kind = 'open';
        if ($code === 'WON') {
            $kind = 'won';
        } elseif ($code === 'LOST') {
            $kind = 'lost';
        }

        $columns[] = [
            'key'     => 'status_' . (int) $obj->rowid,
            'id'      => (int) $obj->rowid,
            'code'    => $code,
            'label'   => $label,
            'percent' => (int) round((float) $obj->percent),
            'kind'    => $kind,
            'tone'    => $kind === 'open' ? 'step-' . min($openStep++, 5) : $kind,
        ];
    }
    $db->free($resql);

    return $columns;
}

/**
 * Find a column of the board by its key
 *
 * @param  array  $columns Columns from reedcrmOppKanbanGetColumns()
 * @param  string $key     Key of the column
 * @return array           Column, empty when there is none of that key
 */
function reedcrmOppKanbanFindColumn(array $columns, string $key): array
{
    foreach ($columns as $column) {
        if ($column['key'] === $key) {
            return $column;
        }
    }

    return [];
}

/**
 * Amount as the board writes it: in the currency, rounded as a total, the way the JS module writes it back after a change
 *
 * @param  float  $amount Amount
 * @return string         Formatted amount
 */
function reedcrmOppKanbanPrice(float $amount): string
{
    global $conf, $langs;

    return price($amount, 0, $langs, 1, -1, 'MT', $conf->currency);
}

/**
 * Read the criteria of the board
 *
 * The board always opens on the open opportunities of the connected user: the filter bar posts `filtered` with its
 * criteria, a page opened without it takes the default ones, whatever was searched before. The criteria the board is
 * drawn with are kept per entity in the session for the calls of the board itself (next page of a column, call list
 * of a column), which come without criteria.
 *
 * @param  bool  $boardCall True for a call of the board itself: it works on the criteria the board was drawn with
 * @return array            Criteria: state (see reedcrmOppKanbanGetStates()), users (IDs of the sales
 *                          representatives), group (of the sales representative), tags (IDs of the tags of the
 *                          project), origin, search
 */
function reedcrmOppKanbanGetFilters(bool $boardCall = false): array
{
    global $conf, $user;

    $defaults   = ['state' => 'open', 'users' => [(int) $user->id], 'group' => 0, 'tags' => [], 'origin' => 0, 'search' => ''];
    $sessionKey = 'reedcrm_oppkanban_filters_' . (int) $conf->entity;

    if ($boardCall) {
        $filters = array_merge($defaults, array_intersect_key((array) ($_SESSION[$sessionKey] ?? []), $defaults));
    } elseif (GETPOSTINT('filtered') && !GETPOSTINT('removefilter')) {
        $filters = [
            'state'  => GETPOST('search_state', 'aZ09'),
            'users'  => reedcrmOppKanbanGetPostedIds('search_user'),
            'group'  => GETPOSTINT('search_group'),
            'tags'   => reedcrmOppKanbanGetPostedIds('search_tag'),
            'origin' => GETPOSTINT('search_origin'),
            'search' => trim(GETPOST('search_text', 'alphanohtml')),
        ];
    } else {
        $filters = $defaults;
    }

    if (!in_array($filters['state'], reedcrmOppKanbanGetStates(), true)) {
        $filters['state'] = 'open';
    }
    $filters['group']  = (int) $filters['group'];
    $filters['origin'] = (int) $filters['origin'];
    $filters['search'] = (string) $filters['search'];

    $_SESSION[$sessionKey] = $filters;

    return $filters;
}

/**
 * Read a criteria taking several IDs, sent as a list by the filter bar or as a single value by a link
 *
 * @param  string $name Name of the parameter
 * @return int[]        IDs picked, empty for no restriction (value 0, "all")
 */
function reedcrmOppKanbanGetPostedIds(string $name): array
{
    // "intcomma" reads both: it glues the values of a list together
    $ids = array_map('intval', explode(',', (string) GETPOST($name, 'intcomma')));

    return array_values(array_unique(array_filter($ids, static function (int $id): bool {
        return $id > 0;
    })));
}

/**
 * Tables the board reads: the project (t), its third party (s), its step (ls) and its extrafields (ef)
 *
 * @return string FROM clause
 */
function reedcrmOppKanbanGetFrom(): string
{
    $sql  = ' FROM ' . MAIN_DB_PREFIX . 'projet as t';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = t.fk_soc';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_lead_status as ls ON ls.rowid = t.fk_opp_status';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields as ef ON ef.fk_object = t.rowid';

    return $sql;
}

/**
 * Opportunities matching the criteria, whatever their column
 *
 * An opportunity won is no longer followed as such (close_record.php unticks "Follow an opportunity" on it), its
 * step keeps it on the board. A user without "read all projects" only sees the projects he may open.
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  array  $filters Criteria from reedcrmOppKanbanGetFilters()
 * @return string          WHERE clause
 */
function reedcrmOppKanbanGetWhere(DoliDB $db, User $user, array $filters): string
{
    $wonId = (int) dol_getIdFromCode($db, 'WON', 'c_lead_status', 'code', 'rowid');

    $sql  = ' WHERE t.entity IN (' . getEntity('project') . ')';
    $sql .= ' AND (t.usage_opportunity = 1' . ($wonId > 0 ? ' OR t.fk_opp_status = ' . $wonId : '') . ')';

    $readableSql = reedcrm_get_readable_projects_sql($user);
    if ($readableSql !== '') {
        $sql .= ' AND ' . $readableSql;
    }

    if ($filters['state'] === 'open' || $filters['state'] === 'late') {
        // Lost closes the project, a project closed by hand is no longer worked on either
        $sql .= ' AND t.fk_statut IN (0, 1)';
        $sql .= " AND (ls.code IS NULL OR ls.code NOT IN ('WON', 'LOST'))";
        if ($filters['state'] === 'late') {
            $sql .= " AND t.datee IS NOT NULL AND t.datee < '" . $db->idate(dol_get_first_hour(dol_now())) . "'";
        }
    } elseif ($filters['state'] === 'won') {
        $sql .= " AND ls.code = 'WON'";
    } elseif ($filters['state'] === 'lost') {
        $sql .= " AND ls.code = 'LOST'";
    }

    // Several sales representatives: the opportunities of any of them
    if (!empty($filters['users'])) {
        $sql .= ' AND ' . reedcrmOppKanbanGetSalesRepCondition(implode(',', array_map('intval', $filters['users'])));
    }

    // Same membership as the sales team of the goals (reedcrm_sales_team_get_user_ids())
    if ($filters['group'] > 0) {
        $groupSql  = 'SELECT ugu.fk_user FROM ' . MAIN_DB_PREFIX . 'usergroup_user as ugu';
        $groupSql .= ' WHERE ugu.fk_usergroup = ' . ((int) $filters['group']) . ' AND ugu.entity IN (' . getEntity('usergroup') . ')';

        $sql .= ' AND ' . reedcrmOppKanbanGetSalesRepCondition($groupSql);
    }

    // Any of the tags, or one of their sub tags
    if (!empty($filters['tags'])) {
        $sql .= ' AND EXISTS (SELECT 1 FROM ' . MAIN_DB_PREFIX . 'categorie_project as cp';
        $sql .= ' WHERE cp.fk_project = t.rowid AND cp.fk_categorie IN (' . implode(',', reedcrmOppKanbanGetTagBranches($db, $filters['tags'])) . '))';
    }

    if ($filters['origin'] > 0) {
        $sql .= ' AND ef.opporigin = ' . ((int) $filters['origin']);
    }

    if ($filters['search'] !== '') {
        $sql .= natural_search(['t.ref', 't.title', 's.nom', 's.name_alias'], $filters['search']);
    }

    return $sql;
}

/**
 * Condition keeping the opportunities whose sales representative is among some users, the project leader standing in
 * for him, as on the cards
 *
 * @param  string $usersSql IDs of users, comma separated, or a subquery selecting user IDs
 * @return string           SQL condition
 */
function reedcrmOppKanbanGetSalesRepCondition(string $usersSql): string
{
    $sql  = 'EXISTS (SELECT 1 FROM ' . MAIN_DB_PREFIX . 'element_contact as ec';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact';
    $sql .= " WHERE ec.element_id = t.rowid AND ctc.element = 'project' AND ctc.source = 'internal'";
    $sql .= " AND ctc.code IN ('SALESREPINTERNAL', 'PROJECTLEADER') AND ec.fk_socpeople IN (" . $usersSql . '))';

    return $sql;
}

/**
 * Condition putting an opportunity in a column
 *
 * @param  array  $column Column from reedcrmOppKanbanGetColumns()
 * @return string         SQL condition
 */
function reedcrmOppKanbanGetColumnCondition(array $column): string
{
    if ($column['kind'] === 'none') {
        return '(ls.rowid IS NULL OR ls.active <> 1)';
    }

    return 't.fk_opp_status = ' . ((int) $column['id']);
}

/**
 * Number of opportunities, amount and weighted amount of each column, and of the whole board
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  array  $filters Criteria from reedcrmOppKanbanGetFilters()
 * @param  array  $columns Columns from reedcrmOppKanbanGetColumns()
 * @return array           [column key => [count, amount, weighted]], the whole board under the key 'total'
 */
function reedcrmOppKanbanGetTotals(DoliDB $db, User $user, array $filters, array $columns): array
{
    $totals = ['total' => ['count' => 0, 'amount' => 0.0, 'weighted' => 0.0]];
    foreach ($columns as $column) {
        $totals[$column['key']] = ['count' => 0, 'amount' => 0.0, 'weighted' => 0.0];
    }

    $statusExpression = 'CASE WHEN ls.rowid IS NULL OR ls.active <> 1 THEN 0 ELSE t.fk_opp_status END';

    $sql  = 'SELECT ' . $statusExpression . ' as status_id, COUNT(t.rowid) as nb,';
    $sql .= ' SUM(t.opp_amount) as amount, SUM(t.opp_amount * t.opp_percent / 100) as weighted';
    $sql .= reedcrmOppKanbanGetFrom();
    $sql .= reedcrmOppKanbanGetWhere($db, $user, $filters);
    $sql .= ' GROUP BY ' . $statusExpression;

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return $totals;
    }

    while ($obj = $db->fetch_object($resql)) {
        $key = (int) $obj->status_id > 0 ? 'status_' . (int) $obj->status_id : 'none';
        if (!isset($totals[$key])) {
            continue;
        }
        $totals[$key] = ['count' => (int) $obj->nb, 'amount' => (float) $obj->amount, 'weighted' => (float) $obj->weighted];

        $totals['total']['count']    += (int) $obj->nb;
        $totals['total']['amount']   += (float) $obj->amount;
        $totals['total']['weighted'] += (float) $obj->weighted;
    }
    $db->free($resql);

    return $totals;
}

/**
 * Number of cards a column shows at once, the next ones coming with "load more"
 *
 * @return int Page size
 */
function reedcrmOppKanbanGetPageSize(): int
{
    $pageSize = getDolGlobalInt('REEDCRM_OPPORTUNITY_KANBAN_PAGE_SIZE', 30);

    return $pageSize > 0 ? $pageSize : 30;
}

/**
 * Order of the cards of a column: the closest end date first, the opportunities without one last, the biggest first
 *
 * @return string ORDER BY clause
 */
function reedcrmOppKanbanGetOrder(): string
{
    return ' ORDER BY CASE WHEN t.datee IS NULL THEN 1 ELSE 0 END ASC, t.datee ASC, t.opp_amount DESC, t.rowid DESC';
}

/**
 * IDs of all the opportunities of a column, in the order of its cards
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  array  $filters Criteria from reedcrmOppKanbanGetFilters()
 * @param  array  $column  Column from reedcrmOppKanbanGetColumns()
 * @return int[]           Project IDs
 */
function reedcrmOppKanbanGetColumnProjectIds(DoliDB $db, User $user, array $filters, array $column): array
{
    $sql  = 'SELECT t.rowid' . reedcrmOppKanbanGetFrom();
    $sql .= reedcrmOppKanbanGetWhere($db, $user, $filters);
    $sql .= ' AND ' . reedcrmOppKanbanGetColumnCondition($column);
    $sql .= reedcrmOppKanbanGetOrder();

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $projectIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $projectIds[] = (int) $obj->rowid;
    }
    $db->free($resql);

    return $projectIds;
}

/**
 * A page of cards of a column
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  array  $filters Criteria from reedcrmOppKanbanGetFilters()
 * @param  array  $column  Column from reedcrmOppKanbanGetColumns()
 * @param  int    $offset  Cards already shown
 * @param  int    $limit   Cards to read
 * @return array           Cards: id, ref, title, url, third party, start and end dates, late flag, amount, probability,
 *                         won or lost, contact (name, phone, e-mail), sales representative
 */
function reedcrmOppKanbanGetCards(DoliDB $db, User $user, array $filters, array $column, int $offset, int $limit): array
{
    global $conf, $langs;

    $sql  = 'SELECT t.rowid, t.ref, t.title, t.fk_soc, t.dateo, t.datee, t.opp_amount, t.opp_percent, s.nom as soc_name';
    $sql .= ', ef.reedcrm_firstname, ef.reedcrm_lastname, ef.projectphone, ef.reedcrm_email';
    $sql .= reedcrmOppKanbanGetFrom();
    $sql .= reedcrmOppKanbanGetWhere($db, $user, $filters);
    $sql .= ' AND ' . reedcrmOppKanbanGetColumnCondition($column);
    $sql .= reedcrmOppKanbanGetOrder();
    $sql .= $db->plimit($limit, $offset);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $today = dol_get_first_hour(dol_now());
    $cards = [];
    $hasTodoBoard = reedcrm_feature_enabled('relaunch');
    while ($obj = $db->fetch_object($resql)) {
        $dateStart = $db->jdate($obj->dateo);
        $dateEnd   = $db->jdate($obj->datee);
        $amount  = (float) $obj->opp_amount;

        $cards[(int) $obj->rowid] = [
            'id'             => (int) $obj->rowid,
            'ref'            => (string) $obj->ref,
            'title'          => (string) $obj->title,
            'url'            => DOL_URL_ROOT . '/projet/card.php?id=' . ((int) $obj->rowid),
            // The events of the project, whoever has to do them, as a search of the todo board: the criteria it kept
            // would hide some of them
            'todo_url'       => !$hasTodoBoard ? '' : dol_buildpath('/reedcrm/view/todo_list.php', 1) . '?' . http_build_query([
                'filtered'         => 1,
                'search_user'      => 0,
                'search_project'   => (int) $obj->rowid,
                'search_hide_auto' => 1,
                'mainmenu'         => 'reedcrm',
                'leftmenu'         => 'reedcrmtodo',
            ]),
            'soc_id'         => (int) $obj->fk_soc,
            'soc_name'       => (string) $obj->soc_name,
            'soc_url'        => (int) $obj->fk_soc > 0 ? DOL_URL_ROOT . '/societe/card.php?socid=' . ((int) $obj->fk_soc) : '',
            'date_start'     => !empty($dateStart) ? dol_print_date($dateStart, 'day') : '',
            'date_end'       => !empty($dateEnd) ? dol_print_date($dateEnd, 'day') : '',
            // The way the date pickers read them, each date going back with the other one when it is changed
            'date_start_raw' => !empty($dateStart) ? dol_print_date($dateStart, '%Y-%m-%d') : '',
            'date_end_raw'   => !empty($dateEnd) ? dol_print_date($dateEnd, '%Y-%m-%d') : '',
            // Won and lost are decided, only an opportunity still open runs late
            'late'           => !empty($dateEnd) && $dateEnd < $today && in_array($column['kind'], ['open', 'none'], true),
            'amount'         => $amount,
            'amount_fmt'     => reedcrmOppKanbanPrice($amount),
            'percent'        => $obj->opp_percent !== null ? (int) round((float) $obj->opp_percent) : null,
            'decided'        => in_array($column['kind'], ['won', 'lost'], true),
            // Contact of the opportunity, the one ReedCRM keeps on it
            'contact_name'   => trim(((string) $obj->reedcrm_firstname) . ' ' . ((string) $obj->reedcrm_lastname)),
            'contact_phone'  => trim((string) $obj->projectphone),
            'contact_email'  => trim((string) $obj->reedcrm_email),
            'salesrep'       => [],
            'people'         => [],
            'elements'       => [],
            // Project template it was filled from when it was won
            'model'          => '',
            // The overview of the project lists them all
            'elements_url'   => DOL_URL_ROOT . '/projet/element.php?id=' . ((int) $obj->rowid),
        ];
    }
    $db->free($resql);

    // The first person is the sales representative changed in place, the others are shown beside him
    foreach (reedcrmOppKanbanGetSalesReps($db, array_keys($cards)) as $projectId => $people) {
        $cards[$projectId]['salesrep'] = array_shift($people);
        $cards[$projectId]['people']   = $people;
    }
    foreach (reedcrmOppKanbanGetElementCounts($db, $user, array_keys($cards)) as $projectId => $elements) {
        $cards[$projectId]['elements'] = $elements;
    }
    foreach (reedcrm_project_model_get_applied($db, array_keys($cards)) as $projectId => $model) {
        $cards[$projectId]['model'] = $model;
    }

    return array_values($cards);
}

/**
 * Documents linked to a project that a card counts, each one only with its module enabled and the right to read it
 *
 * @param  User  $user Connected user
 * @return array       [type => table, project field, entity element, picto, translation key of the count]
 */
function reedcrmOppKanbanGetElementTypes(User $user): array
{
    $types = [
        'propal'    => ['module' => 'propal', 'right' => ['propal', 'lire'], 'table' => 'propal', 'field' => 'fk_projet', 'entity' => 'propal', 'picto' => 'propal', 'label' => 'OppKanbanElementsPropal'],
        'commande'  => ['module' => 'order', 'right' => ['commande', 'lire'], 'table' => 'commande', 'field' => 'fk_projet', 'entity' => 'commande', 'picto' => 'order', 'label' => 'OppKanbanElementsOrder'],
        'facture'   => ['module' => 'invoice', 'right' => ['facture', 'lire'], 'table' => 'facture', 'field' => 'fk_projet', 'entity' => 'invoice', 'picto' => 'bill', 'label' => 'OppKanbanElementsInvoice'],
        'contrat'   => ['module' => 'contract', 'right' => ['contrat', 'lire'], 'table' => 'contrat', 'field' => 'fk_projet', 'entity' => 'contract', 'picto' => 'contract', 'label' => 'OppKanbanElementsContract'],
        'fichinter' => ['module' => 'intervention', 'right' => ['ficheinter', 'lire'], 'table' => 'fichinter', 'field' => 'fk_projet', 'entity' => 'intervention', 'picto' => 'intervention', 'label' => 'OppKanbanElementsIntervention'],
        'ticket'    => ['module' => 'ticket', 'right' => ['ticket', 'read'], 'table' => 'ticket', 'field' => 'fk_project', 'entity' => 'ticket', 'picto' => 'ticket', 'label' => 'OppKanbanElementsTicket'],
    ];

    return array_filter($types, function (array $type) use ($user) {
        return isModEnabled($type['module']) && $user->hasRight($type['right'][0], $type['right'][1]);
    });
}

/**
 * Number of documents of each type linked to each opportunity, in a single query for a page of cards
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       Connected user
 * @param  int[]  $projectIds Project IDs
 * @return array              [project ID => [type => ['count', 'picto', 'label']]], only the types it holds
 */
function reedcrmOppKanbanGetElementCounts(DoliDB $db, User $user, array $projectIds): array
{
    $projectIds = array_filter(array_map('intval', $projectIds));
    $types      = reedcrmOppKanbanGetElementTypes($user);
    if (empty($projectIds) || empty($types)) {
        return [];
    }

    $queries = [];
    foreach ($types as $key => $type) {
        $queries[] = "SELECT '" . $key . "' as type, d." . $type['field'] . ' as fk_project, COUNT(d.rowid) as nb'
            . ' FROM ' . MAIN_DB_PREFIX . $type['table'] . ' as d'
            . ' WHERE d.' . $type['field'] . ' IN (' . implode(',', $projectIds) . ')'
            . ' AND d.entity IN (' . getEntity($type['entity']) . ')'
            . ' GROUP BY d.' . $type['field'];
    }

    $resql = $db->query(implode(' UNION ALL ', $queries));
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $counts = [];
    while ($obj = $db->fetch_object($resql)) {
        $counts[(int) $obj->fk_project][$obj->type] = (int) $obj->nb;
    }
    $db->free($resql);

    // In the order of the types, the one of the sale
    $elements = [];
    foreach ($counts as $projectId => $projectCounts) {
        foreach ($types as $key => $type) {
            if (!empty($projectCounts[$key])) {
                $elements[$projectId][$key] = ['count' => $projectCounts[$key], 'picto' => $type['picto'], 'label' => $type['label']];
            }
        }
    }

    return $elements;
}

/**
 * People of each opportunity: its internal sales representatives, then its project leaders, each user once. The first
 * one is the sales representative of the card, a project leader standing in for him when there is none
 *
 * @param  DoliDB $db         Database handler
 * @param  int[]  $projectIds Project IDs
 * @return array              [project ID => list of user infos of reedcrmTodoBuildUserInfos(), with their 'role']
 */
function reedcrmOppKanbanGetSalesReps(DoliDB $db, array $projectIds): array
{
    global $langs;

    $projectIds = array_filter(array_map('intval', $projectIds));
    if (empty($projectIds)) {
        return [];
    }

    $sql  = 'SELECT ec.element_id, ctc.code, ctc.libelle, u.rowid, u.firstname, u.lastname, u.photo, u.email, u.entity';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_contact as ec';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = ec.fk_socpeople';
    $sql .= " WHERE ctc.element = 'project' AND ctc.source = 'internal' AND ctc.code IN ('SALESREPINTERNAL', 'PROJECTLEADER')";
    $sql .= ' AND ec.element_id IN (' . implode(',', $projectIds) . ')';
    // The sales representatives first, then the project leaders, each in the order they were linked
    $sql .= " ORDER BY ec.element_id, CASE WHEN ctc.code = 'SALESREPINTERNAL' THEN 0 ELSE 1 END, ec.rowid";

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $salesReps = [];
    while ($obj = $db->fetch_object($resql)) {
        $projectId = (int) $obj->element_id;
        // A user both sales representative and project leader shows once, as the first
        if (isset($salesReps[$projectId][(int) $obj->rowid])) {
            continue;
        }

        $roleKey = 'TypeContact_project_internal_' . $obj->code;
        $role    = $langs->trans($roleKey);

        $salesReps[$projectId][(int) $obj->rowid] = reedcrmTodoBuildUserInfos($obj) + [
            'role' => $role !== $roleKey ? $role : (string) $obj->libelle,
        ];
    }
    $db->free($resql);

    $salesReps = array_map('array_values', $salesReps);

    return $salesReps;
}

/**
 * Active origins of the opportunities (dictionary c_input_reason, the extrafield opporigin), for the criteria selector
 *
 * @param  DoliDB $db Database handler
 * @return array      [row ID => translated label]
 */
function reedcrmOppKanbanGetOrigins(DoliDB $db): array
{
    global $langs;

    $langs->load('dict');

    $origins = [];
    $resql   = $db->query('SELECT rowid, code, label FROM ' . MAIN_DB_PREFIX . 'c_input_reason WHERE active = 1 ORDER BY rowid');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $label = $langs->trans('DemandReasonType' . $obj->code);
            $origins[(int) $obj->rowid] = ($label === 'DemandReasonType' . $obj->code ? (string) $obj->label : $label);
        }
        $db->free($resql);
    }
    asort($origins, SORT_NATURAL | SORT_FLAG_CASE);

    return $origins;
}

/**
 * Tags of the projects, for the criteria selector: in the order of their tree, read once
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user Connected user
 * @return array        Tags from reedcrmOppKanbanSortTags(), empty without the module or the right to read the tags
 */
function reedcrmOppKanbanGetTags(DoliDB $db, User $user): array
{
    static $tags = null;

    if ($tags !== null) {
        return $tags;
    }

    $tags = [];
    if (!isModEnabled('category') || !$user->hasRight('categorie', 'lire')) {
        return $tags;
    }

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category = new Categorie($db);
    $tree     = $category->get_full_arbo(Categorie::TYPE_PROJECT);
    if (!is_array($tree)) {
        return $tags;
    }

    $children = [];
    foreach ($tree as $node) {
        // A parent left out of the tree, in another entity, leaves its child at the root
        $parentId = (int) $node['fk_parent'];
        $children[isset($tree[$parentId]) ? $parentId : 0][] = $node;
    }
    $tags = reedcrmOppKanbanSortTags($children);

    return $tags;
}

/**
 * Tags in the order of their tree, each one followed by its sub tags, with the lines drawn before it
 *
 * @param  array $children Nodes of the tree, by the ID of their parent, 0 for the root
 * @param  int   $parentId Tag whose sub tags are read
 * @param  array $parent   That tag, as returned here, empty for the root
 * @return array           [tag ID => [
 *                             'label'   => its own label,
 *                             'color'   => its colour, else the one of its closest coloured parent,
 *                             'path'    => IDs of its parents, then its own,
 *                             'parents' => labels of its parents,
 *                             'guides'  => one per parent under the root: 'line' when that parent has tags below it, else 'blank',
 *                             'branch'  => 'last' for the last tag of its parent, else 'mid', '' at the root,
 *                         ]]
 */
function reedcrmOppKanbanSortTags(array $children, int $parentId = 0, array $parent = []): array
{
    $tags   = [];
    $nodes  = $children[$parentId] ?? [];
    $guides = empty($parent['branch']) ? [] : array_merge($parent['guides'], [$parent['branch'] === 'last' ? 'blank' : 'line']);

    foreach ($nodes as $index => $node) {
        $id     = (int) $node['id'];
        $branch = $index === count($nodes) - 1 ? 'last' : 'mid';

        $tags[$id] = [
            'label'   => (string) $node['label'],
            'color'   => !empty($node['color']) ? (string) $node['color'] : ($parent['color'] ?? ''),
            'path'    => array_merge($parent['path'] ?? [], [$id]),
            'parents' => empty($parent) ? [] : array_merge($parent['parents'], [$parent['label']]),
            'guides'  => $guides,
            'branch'  => empty($parent) ? '' : $branch,
        ];
        $tags += reedcrmOppKanbanSortTags($children, $id, $tags[$id]);
    }

    return $tags;
}

/**
 * Tags and their sub tags, whose projects the tag criteria keeps
 *
 * @param  DoliDB $db     Database handler
 * @param  int[]  $tagIds Tags picked
 * @return int[]          IDs of the tags and of the tags under them
 */
function reedcrmOppKanbanGetTagBranches(DoliDB $db, array $tagIds): array
{
    global $user;

    $branches = array_map('intval', $tagIds);
    foreach (reedcrmOppKanbanGetTags($db, $user) as $id => $tag) {
        // The path of a tag goes from its root down to itself
        if (!in_array($id, $branches, true) && array_intersect($tag['path'], $tagIds)) {
            $branches[] = $id;
        }
    }

    return $branches;
}

/**
 * User groups of the entity, for the criteria selector
 *
 * @param  DoliDB $db Database handler
 * @return array      [group ID => name]
 */
function reedcrmOppKanbanGetGroups(DoliDB $db): array
{
    $groups = [];
    $resql  = $db->query('SELECT rowid, nom FROM ' . MAIN_DB_PREFIX . 'usergroup WHERE entity IN (' . getEntity('usergroup') . ') ORDER BY nom');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $groups[(int) $obj->rowid] = (string) $obj->nom;
        }
        $db->free($resql);
    }

    return $groups;
}

/**
 * Create a call list holding all the opportunities of a column, assigned to the user
 *
 * The opportunities go through the same door as the other ways of adding to a call list: one with no phone number
 * to call (opportunity, contacts, third party) is left out and counted.
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    Connected user
 * @param  array  $filters Criteria from reedcrmOppKanbanGetFilters()
 * @param  array  $column  Column from reedcrmOppKanbanGetColumns()
 * @param  string $label   Label of the call list
 * @return array           success, error, id and url of the call list, number added, left without phone, failed
 */
function reedcrmOppKanbanCreateCallList(DoliDB $db, User $user, array $filters, array $column, string $label): array
{
    global $conf, $langs;

    dol_include_once('/reedcrm/class/calllist.class.php');
    dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

    $projectIds = reedcrmOppKanbanGetColumnProjectIds($db, $user, $filters, $column);
    if (empty($projectIds)) {
        return ['success' => false, 'error' => $langs->transnoentitiesnoconv('OppKanbanCallListEmpty')];
    }

    $callList                 = new CallList($db);
    $callList->label          = dol_trunc($label, 255, 'right', 'UTF-8', 1);
    $callList->status         = CallList::STATUS_DRAFT;
    $callList->fk_user_assign = $user->id;
    $callList->entity         = $conf->entity;

    if ($callList->create($user) <= 0) {
        return ['success' => false, 'error' => $callList->error ?: $langs->transnoentitiesnoconv('CallListWidgetError')];
    }
    // Validated right away, as the default call list of a user: the definitive ref and the active status
    $callList->validate($user);

    // A long column takes a while: one line after the other, each one looking for the number to call
    if (count($projectIds) > 200) {
        @set_time_limit(0);
    }

    $added        = 0;
    $withoutPhone = 0;
    $failed       = 0;
    foreach ($projectIds as $projectId) {
        $result = reedcrm_add_element_to_call_list($db, $user, (int) $callList->id, 'project', $projectId);
        if (!empty($result['success'])) {
            $added++;
        } elseif (!empty($result['need_phone'])) {
            $withoutPhone++;
        } else {
            $failed++;
        }
    }

    return [
        'success'       => true,
        'id'            => (int) $callList->id,
        'ref'           => (string) $callList->ref,
        'url'           => dol_buildpath('/reedcrm/view/call_list_card.php', 1) . '?id=' . ((int) $callList->id),
        'added'         => $added,
        'without_phone' => $withoutPhone,
        'failed'        => $failed,
    ];
}
