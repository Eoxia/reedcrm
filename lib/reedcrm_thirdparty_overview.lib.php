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
 * \file    lib/reedcrm_thirdparty_overview.lib.php
 * \ingroup reedcrm
 * \brief   What is going on with a third party, read on its card without a click: its open proposals, its projects in
 *          progress and what was said in the last relaunches
 */

require_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propal.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once __DIR__ . '/reedcrm.lib.php';
require_once __DIR__ . '/reedcrm_features.lib.php';
require_once __DIR__ . '/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrm_relaunch.lib.php';
require_once __DIR__ . '/reedcrm_quicknote.lib.php';

/**
 * Overview of a third party. A list the user may not read, or whose module or feature is off, is null: its column is left out.
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  Connected user
 * @param  int    $socId Third party
 * @param  int    $limit Number of lines of each list
 * @return array{proposals: array{count: int, rows: array<int, array<string, mixed>>}|null, projects: array{count: int, rows: array<int, array<string, mixed>>}|null, relaunches: array<int, array<string, mixed>>|null}
 */
function reedcrm_get_thirdparty_overview(DoliDB $db, User $user, int $socId, int $limit = 5): array
{
    $overview = ['proposals' => null, 'projects' => null, 'relaunches' => null];

    // Same proposals as the "Open proposals" of the menu: the drafts are still to be sent
    if (isModEnabled('propal') && $user->hasRight('propal', 'lire') && reedcrm_feature_enabled('proposal')) {
        $sql  = 'SELECT t.rowid, t.ref, t.ref_client, t.total_ht, t.datep, t.fin_validite, t.fk_statut FROM ' . MAIN_DB_PREFIX . 'propal as t';
        $sql .= ' WHERE t.fk_soc = ' . $socId . ' AND t.entity IN (' . getEntity('propal') . ')';
        $sql .= ' AND t.fk_statut IN (' . Propal::STATUS_DRAFT . ', ' . Propal::STATUS_VALIDATED . ')';
        $sql .= ' ORDER BY t.datep DESC, t.rowid DESC';

        $overview['proposals'] = reedcrm_get_thirdparty_overview_rows($db, $sql, $limit);
    }

    if (isModEnabled('project') && $user->hasRight('projet', 'lire') && reedcrm_feature_enabled('opportunity')) {
        $readableSql = reedcrm_get_readable_projects_sql($user);

        $sql  = 'SELECT t.rowid, t.ref, t.title, t.usage_opportunity, t.opp_amount, t.opp_percent, t.datee FROM ' . MAIN_DB_PREFIX . 'projet as t';
        $sql .= ' WHERE t.fk_soc = ' . $socId . ' AND t.entity IN (' . getEntity('project') . ')';
        $sql .= ' AND t.fk_statut = ' . Project::STATUS_VALIDATED . ($readableSql !== '' ? ' AND ' . $readableSql : '');
        $sql .= ' ORDER BY t.datec DESC, t.rowid DESC';

        $overview['projects'] = reedcrm_get_thirdparty_overview_rows($db, $sql, $limit);
    }

    // Without the right to see every event, only the ones the user is assigned to, as in the agenda
    $canReadAllEvents = $user->hasRight('agenda', 'allactions', 'read');
    if (isModEnabled('agenda') && reedcrm_feature_enabled('relaunch') && ($canReadAllEvents || $user->hasRight('agenda', 'myactions', 'read'))) {
        $overview['relaunches'] = reedcrm_get_relaunch_rows($db, 0, $socId, 'past', $limit, false, $canReadAllEvents ? 0 : (int) $user->id);
    }

    return $overview;
}

/**
 * First rows of a query and number of rows it holds
 *
 * @param  DoliDB $db    Database handler
 * @param  string $sql   Query
 * @param  int    $limit Number of rows
 * @return array{count: int, rows: array<int, array<string, mixed>>} Number of rows of the query, the first ones
 */
function reedcrm_get_thirdparty_overview_rows(DoliDB $db, string $sql, int $limit): array
{
    $list  = ['count' => 0, 'rows' => []];
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return $list;
    }

    $list['count'] = (int) $db->num_rows($resql);
    while (count($list['rows']) < $limit && ($row = $db->fetch_array($resql))) {
        $list['rows'][] = $row;
    }
    $db->free($resql);

    return $list;
}
