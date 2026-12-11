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
 * \file    lib/reedcrm_mention.lib.php
 * \ingroup reedcrm
 * \brief   "@" mentions of the eventPro forms (#851): people offered by the typeahead, mentions kept on save. A mention
 *          is "@" followed by the full name of the person, written in the text.
 */

/**
 * People the "@" typeahead offers: the active internal employees (as the sales representative selects of ReedCRM), then
 * the contacts of the third party and of the project of the event, among those the user may read
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      User typing the event
 * @param  int    $socId     Third party of the event, 0 if none
 * @param  int    $projectId Project of the event, 0 if none
 * @return array<int, array{type: string, id: int, label: string, detail: string}> Users first, then contacts
 */
function reedcrm_mention_candidates(DoliDB $db, User $user, int $socId, int $projectId): array
{
    $candidates = [];

    $sql  = 'SELECT u.rowid, u.firstname, u.lastname, u.login, u.job, u.email';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'user AS u';
    $sql .= ' WHERE u.statut = 1 AND u.employee = 1 AND (u.fk_soc IS NULL OR u.fk_soc = 0)';
    $sql .= ' AND u.entity IN (' . getEntity('user') . ')';
    $sql .= ' ORDER BY u.lastname, u.firstname, u.login';
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $label = trim(dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname));
            $candidates[] = [
                'type'   => 'user',
                'id'     => (int) $obj->rowid,
                'label'  => $label !== '' ? $label : (string) $obj->login,
                'detail' => (string) ($obj->job ?: $obj->email),
            ];
        }
        $db->free($resql);
    }

    if (!$user->hasRight('societe', 'contact', 'lire')) {
        return $candidates;
    }

    // Contacts of the third party and of the project, each only when the user may see it
    $scopes = [];
    if ($socId > 0 && restrictedArea($user, 'societe', $socId, '&societe', '', 'fk_soc', 'rowid', 0, 1)) {
        $scopes[] = 'sp.fk_soc = ' . $socId;
    }
    if ($projectId > 0 && isModEnabled('project') && $user->hasRight('projet', 'lire')) {
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $project = new Project($db);
        if ($project->fetch($projectId) > 0 && $project->restrictedProjectArea($user, 'read') > 0) {
            $scopes[] = 'sp.rowid IN (SELECT ec.fk_socpeople FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec'
                . ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS tc ON tc.rowid = ec.fk_c_type_contact AND tc.element = 'project' AND tc.source = 'external'"
                . ' WHERE ec.element_id = ' . $projectId . ')';
        }
    }
    if (empty($scopes)) {
        return $candidates;
    }

    $sql  = 'SELECT sp.rowid, sp.firstname, sp.lastname, sp.poste, s.nom AS socname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'socpeople AS sp';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = sp.fk_soc';
    $sql .= ' WHERE sp.statut = 1 AND sp.entity IN (' . getEntity('contact') . ')';
    $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
    $sql .= ' AND (' . implode(' OR ', $scopes) . ')';
    $sql .= ' ORDER BY sp.lastname, sp.firstname';
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $label = trim(dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname));
            if ($label === '') {
                continue;
            }
            $candidates[] = [
                'type'   => 'contact',
                'id'     => (int) $obj->rowid,
                'label'  => $label,
                'detail' => implode(' - ', array_filter([(string) $obj->poste, (string) $obj->socname])),
            ];
        }
        $db->free($resql);
    }

    return $candidates;
}

/**
 * Mentions kept on save: the people picked in the typeahead, still offered to the user, whose "@full name" is still
 * written in the text. A name deleted from the text drops its mention
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       User saving the event
 * @param  int    $socId      Third party of the event, 0 if none
 * @param  int    $projectId  Project of the event, 0 if none
 * @param  int[]  $userIds    Ids of the users picked
 * @param  int[]  $contactIds Ids of the contacts picked
 * @param  string $text       Texts of the event the mentions are looked for in
 * @return array{users: array<int, string>, contacts: array<int, string>} Full names of the people mentioned, by id
 */
function reedcrm_mention_resolve(DoliDB $db, User $user, int $socId, int $projectId, array $userIds, array $contactIds, string $text): array
{
    $mentions = ['users' => [], 'contacts' => []];
    $picked   = ['user' => array_map('intval', $userIds), 'contact' => array_map('intval', $contactIds)];
    if ((empty($picked['user']) && empty($picked['contact'])) || strpos($text, '@') === false) {
        return $mentions;
    }

    foreach (reedcrm_mention_candidates($db, $user, $socId, $projectId) as $candidate) {
        if (!in_array($candidate['id'], $picked[$candidate['type']], true)) {
            continue;
        }
        // Whole name only: "@Jean Martin" is not found in "@Jean Martinez"
        if (preg_match('/@' . preg_quote($candidate['label'], '/') . '(?![\p{L}\p{N}])/u', $text)) {
            $mentions[$candidate['type'] == 'user' ? 'users' : 'contacts'][$candidate['id']] = $candidate['label'];
        }
    }

    return $mentions;
}

/**
 * Colleagues to add to the events of the Dolibarr timeline: the users assigned to each event, except its owner, already
 * shown as its author. Only the events the user may read are looked at
 *
 * @param  DoliDB             $db       Database handler
 * @param  User               $user     User reading the timeline
 * @param  array<int|string>  $eventIds Ids of the events of the timeline
 * @return array<int, string>              Links to the colleagues (HTML), by id of the event
 */
function reedcrm_mention_event_colleagues(DoliDB $db, User $user, array $eventIds): array
{
    $colleagues = [];
    $eventIds   = array_filter(array_unique(array_map('intval', $eventIds)));
    if (empty($eventIds) || (!$user->hasRight('agenda', 'allactions', 'read') && !$user->hasRight('agenda', 'myactions', 'read'))) {
        return $colleagues;
    }

    $sql  = 'SELECT a.id, u.rowid AS user_id';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm AS a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "actioncomm_resources AS r ON r.fk_actioncomm = a.id AND r.element_type = 'user'";
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user AS u ON u.rowid = r.fk_element';
    $sql .= ' WHERE a.id IN (' . $db->sanitize(implode(',', $eventIds)) . ')';
    $sql .= ' AND a.entity IN (' . getEntity('agenda') . ')';
    $sql .= ' AND (a.fk_user_action IS NULL OR a.fk_user_action <> u.rowid)';
    if ($user->socid > 0) {
        $sql .= ' AND a.fk_soc = ' . ((int) $user->socid);
    }
    if (!$user->hasRight('agenda', 'allactions', 'read')) {
        $sql .= ' AND (a.fk_user_author = ' . ((int) $user->id) . ' OR a.fk_user_action = ' . ((int) $user->id);
        $sql .= ' OR EXISTS (SELECT mine.rowid FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources AS mine';
        $sql .= " WHERE mine.fk_actioncomm = a.id AND mine.element_type = 'user' AND mine.fk_element = " . ((int) $user->id) . '))';
    }
    $sql .= ' ORDER BY a.id, u.lastname, u.firstname';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return $colleagues;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php'; // Photo of User::getNomUrl()

    $links = []; // The same colleagues come back on many events
    while ($obj = $db->fetch_object($resql)) {
        $userId = (int) $obj->user_id;
        if (!isset($links[$userId])) {
            $colleague      = new User($db);
            $links[$userId] = $colleague->fetch($userId) > 0 ? $colleague->getNomUrl(-1, '', 0, 1) : '';
        }
        if ($links[$userId] !== '') {
            $colleagues[(int) $obj->id] = (isset($colleagues[(int) $obj->id]) ? $colleagues[(int) $obj->id] . ', ' : '') . $links[$userId];
        }
    }
    $db->free($resql);

    return $colleagues;
}
