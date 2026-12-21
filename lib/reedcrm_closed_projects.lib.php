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
 * \file    lib/reedcrm_closed_projects.lib.php
 * \ingroup reedcrm
 * \brief   Bin of the closed projects (view/closed_projects.php): the projects closed lately and the people met on each
 *          one, those typed on the project alone being lost with it when it is deleted
 */

require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once __DIR__ . '/reedcrm.lib.php';
require_once __DIR__ . '/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrm_project_contact.lib.php';

/**
 * Periods the bin may go back to, in the order of the selector
 *
 * @return array<int, string> Translation key of each period by its number of days, 0 for no limit
 */
function reedcrm_closed_projects_periods(): array
{
    return [30 => 'ClosedProjectsPeriod30', 90 => 'ClosedProjectsPeriod90', 365 => 'ClosedProjectsPeriod365', 0 => 'ClosedProjectsPeriodAll'];
}

/**
 * Read the criteria of the bin
 *
 * @return array{period: int, search: string} Number of days since the closing, 0 for no limit, and text searched
 */
function reedcrm_closed_projects_filters(): array
{
    $period = GETPOSTISSET('search_period') ? GETPOSTINT('search_period') : 90;

    return [
        'period' => array_key_exists($period, reedcrm_closed_projects_periods()) ? $period : 90,
        'search' => trim(GETPOST('search_text', 'alphanohtml')),
    ];
}

/**
 * Closed projects matching the criteria, FROM and WHERE clauses. Without "read all projects", the user only finds the
 * projects he may open.
 *
 * @param  DoliDB               $db      Database handler
 * @param  User                 $user    Connected user
 * @param  array<string, mixed> $filters Criteria from reedcrm_closed_projects_filters()
 * @return string                        FROM and WHERE clauses
 */
function reedcrm_closed_projects_sql(DoliDB $db, User $user, array $filters): string
{
    $sql  = ' FROM ' . MAIN_DB_PREFIX . 'projet as t';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields as ef ON ef.fk_object = t.rowid';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = t.fk_soc';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_lead_status as ls ON ls.rowid = t.fk_opp_status';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = t.fk_user_close';
    $sql .= ' WHERE t.entity IN (' . getEntity('project') . ') AND t.fk_statut = ' . Project::STATUS_CLOSED;

    $readableSql = reedcrm_get_readable_projects_sql($user);
    if ($readableSql !== '') {
        $sql .= ' AND ' . $readableSql;
    }

    if ($filters['period'] > 0) {
        $sql .= " AND t.date_close >= '" . $db->idate(dol_time_plus_duree(dol_get_first_hour(dol_now()), -$filters['period'], 'd')) . "'";
    }

    if ($filters['search'] !== '') {
        $sql .= natural_search(['t.ref', 't.title', 's.nom', 's.name_alias', 'ef.reedcrm_lastname', 'ef.reedcrm_firstname', 'ef.reedcrm_email'], $filters['search']);
    }

    return $sql;
}

/**
 * Number of closed projects matching the criteria
 *
 * @param  DoliDB               $db      Database handler
 * @param  User                 $user    Connected user
 * @param  array<string, mixed> $filters Criteria from reedcrm_closed_projects_filters()
 * @return int                           Number of projects
 */
function reedcrm_closed_projects_count(DoliDB $db, User $user, array $filters): int
{
    $resql = $db->query('SELECT COUNT(t.rowid) as nb' . reedcrm_closed_projects_sql($db, $user, $filters));
    $obj   = $resql ? $db->fetch_object($resql) : false;
    if (!$obj) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return 0;
    }

    return (int) $obj->nb;
}

/**
 * Closed projects matching the criteria, the last closed first, each one with the people met on it
 *
 * @param  DoliDB               $db      Database handler
 * @param  User                 $user    Connected user
 * @param  array<string, mixed> $filters Criteria from reedcrm_closed_projects_filters()
 * @param  int                  $limit   Number of projects
 * @param  int                  $offset  Number of projects to skip
 * @return array<int, array<string, mixed>> Projects by their ID: ref, title, thirdparty, closing (date, user), outcome
 *                                          (state, reason), amount, typed (person of the project), people
 */
function reedcrm_closed_projects_fetch(DoliDB $db, User $user, array $filters, int $limit, int $offset): array
{
    $sql  = 'SELECT t.rowid, t.ref, t.title, t.fk_soc, t.date_close, t.opp_amount, ls.code as opp_code, s.nom as soc_name,';
    $sql .= ' u.firstname as closer_firstname, u.lastname as closer_lastname, ef.opprefusal, ef.projectaddress,';
    $sql .= ' ef.reedcrm_lastname, ef.reedcrm_firstname, ef.projectphone, ef.reedcrm_email';
    $sql .= reedcrm_closed_projects_sql($db, $user, $filters);
    $sql .= ' ORDER BY t.date_close DESC, t.rowid DESC';
    $sql .= $db->plimit($limit, $offset);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $reasons  = reedcrm_get_refusal_reasons();
    $projects = [];
    while ($obj = $db->fetch_object($resql)) {
        $state = ['WON' => 'won', 'LOST' => 'lost'][(string) $obj->opp_code] ?? '';

        $projects[(int) $obj->rowid] = [
            'id'         => (int) $obj->rowid,
            'ref'        => (string) $obj->ref,
            'title'      => (string) $obj->title,
            'soc_id'     => (int) $obj->fk_soc,
            'soc_name'   => (string) $obj->soc_name,
            'date_close' => (int) $db->jdate($obj->date_close),
            'closer'     => dolGetFirstLastname((string) $obj->closer_firstname, (string) $obj->closer_lastname),
            'state'      => $state,
            'reason'     => $state === 'lost' ? ($reasons[(int) $obj->opprefusal] ?? '') : '',
            'amount'     => (float) $obj->opp_amount,
            'contact_id' => (int) $obj->projectaddress,
            'typed'      => [
                'firstname' => trim((string) $obj->reedcrm_firstname),
                'lastname'  => trim((string) $obj->reedcrm_lastname),
                'phone'     => trim((string) $obj->projectphone),
                'email'     => trim((string) $obj->reedcrm_email),
            ],
            'people'     => [],
        ];
    }
    $db->free($resql);

    return reedcrm_closed_projects_add_people($db, $user, $projects);
}

/**
 * Put on each project the people met on it: the contacts linked to it, then the person typed on the opportunity when no
 * contact holds it yet. One query for all the projects of the page.
 *
 * @param  DoliDB                           $db       Database handler
 * @param  User                             $user     Connected user
 * @param  array<int, array<string, mixed>> $projects Projects from reedcrm_closed_projects_fetch()
 * @return array<int, array<string, mixed>>           The same projects, 'people' filled in
 */
function reedcrm_closed_projects_add_people(DoliDB $db, User $user, array $projects): array
{
    if (empty($projects)) {
        return $projects;
    }

    $contacts = [];
    $links    = [];
    if ($user->hasRight('societe', 'contact', 'lire')) {
        $projectIds = implode(',', array_keys($projects));
        $contactIds = implode(',', array_column($projects, 'contact_id'));
        $emails     = array_filter(array_column(array_column($projects, 'typed'), 'email'));

        // Beside the linked ones, those of the third parties and those of the same email tell whether the person typed is
        // already a contact
        $sql  = 'SELECT sp.rowid, sp.fk_soc, sp.lastname, sp.firstname, sp.poste, sp.email, sp.phone, sp.phone_mobile, sp.phone_perso, ec.element_id';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp';
        $sql .= ' LEFT JOIN (' . MAIN_DB_PREFIX . 'element_contact as ec';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact AND ctc.element = 'project' AND ctc.source = 'external')";
        $sql .= ' ON ec.fk_socpeople = sp.rowid AND ec.element_id IN (' . $projectIds . ')';
        $sql .= ' WHERE sp.entity IN (' . getEntity('contact') . ') AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
        $sql .= ' AND (ec.rowid IS NOT NULL OR sp.rowid IN (' . $contactIds . ')';
        $sql .= ' OR sp.fk_soc IN (' . implode(',', array_column($projects, 'soc_id')) . ')';
        if (!empty($emails)) {
            $sql .= " OR sp.email IN ('" . implode("','", array_map([$db, 'escape'], $emails)) . "')";
        }
        $sql .= ') ORDER BY sp.lastname, sp.firstname';

        $resql = $db->query($sql);
        if (!$resql) {
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        }
        while ($resql && ($obj = $db->fetch_object($resql))) {
            $contacts[(int) $obj->rowid] = [
                'contact_id' => (int) $obj->rowid,
                'soc_id'     => (int) $obj->fk_soc,
                'firstname'  => trim((string) $obj->firstname),
                'lastname'   => trim((string) $obj->lastname),
                'job'        => trim((string) $obj->poste),
                'phone'      => reedcrm_project_contact_phone($obj->phone, $obj->phone_mobile, $obj->phone_perso),
                'email'      => trim((string) $obj->email),
            ];
            if ($obj->element_id > 0) {
                $links[(int) $obj->element_id][(int) $obj->rowid] = (int) $obj->rowid;
            }
        }
    }

    foreach ($projects as $projectId => $project) {
        $linkedIds = $links[$projectId] ?? [];
        if ($project['contact_id'] > 0) {
            $linkedIds[$project['contact_id']] = $project['contact_id'];
        }

        $typed = $project['typed'];
        if (implode('', $typed) !== '') {
            $knownId = reedcrm_closed_projects_find_contact($typed, $project['soc_id'], $contacts, $linkedIds);
            if ($knownId > 0) {
                $linkedIds[$knownId] = $knownId;
            } else {
                $projects[$projectId]['people'][] = $typed + ['contact_id' => 0, 'job' => ''];
            }
        }

        foreach ($linkedIds as $linkedId) {
            if (isset($contacts[$linkedId])) {
                $projects[$projectId]['people'][] = $contacts[$linkedId];
            }
        }
    }

    return $projects;
}

/**
 * Find the contact holding the person typed on a project: same email, or same name among the contacts of the project and
 * of its third party
 *
 * @param  array<string, string>            $typed     Person typed: firstname, lastname, phone, email
 * @param  int                              $socId     Third party of the project
 * @param  array<int, array<string, mixed>> $contacts  Contacts by their ID
 * @param  array<int, int>                  $linkedIds IDs of the contacts of the project
 * @return int                                         ID of the contact, 0 when there is none
 */
function reedcrm_closed_projects_find_contact(array $typed, int $socId, array $contacts, array $linkedIds): int
{
    $name = static function (array $person): string {
        return dol_strtolower(dol_string_unaccent(trim($person['firstname'] . ' ' . $person['lastname'])));
    };

    foreach ($contacts as $contactId => $contact) {
        if ($typed['email'] !== '' && dol_strtolower($typed['email']) === dol_strtolower($contact['email'])) {
            return $contactId;
        }
        if ($name($typed) !== '' && $name($typed) === $name($contact) && (isset($linkedIds[$contactId]) || ($socId > 0 && $contact['soc_id'] === $socId))) {
            return $contactId;
        }
    }

    return 0;
}

/**
 * Keep the person typed on a closed project as a contact of its third party, linked to the project
 *
 * @param  DoliDB  $db      Database handler
 * @param  Project $project Closed project
 * @param  User    $user    User doing it
 * @return Contact          Contact created, its error property filled in and no ID when it failed
 */
function reedcrm_closed_projects_save_contact(DoliDB $db, Project $project, User $user): Contact
{
    $project->fetch_optionals();

    $contact            = new Contact($db);
    $contact->socid     = (int) $project->socid;
    $contact->firstname = trim((string) ($project->array_options['options_reedcrm_firstname'] ?? ''));
    $contact->lastname  = trim((string) ($project->array_options['options_reedcrm_lastname'] ?? ''));
    $contact->phone_pro = trim((string) ($project->array_options['options_projectphone'] ?? ''));
    $contact->email     = trim((string) ($project->array_options['options_reedcrm_email'] ?? ''));
    $contact->statut    = 1;
    $contact->priv      = 0;

    // A contact needs a last name: a person known by a phone or an email alone is named after it
    if ($contact->lastname === '') {
        $contact->lastname  = $contact->firstname ?: ($contact->email ?: $contact->phone_pro);
        $contact->firstname = '';
    }

    $db->begin();
    if ($contact->create($user) <= 0) {
        $db->rollback();
        $contact->id = 0;

        return $contact;
    }
    if ($project->add_contact($contact->id, 'PROJECTCONTRIBUTOR', 'external') < 0) {
        $db->rollback();
        $contact->id    = 0;
        $contact->error = $project->error;

        return $contact;
    }
    $db->commit();

    return $contact;
}

/**
 * Take a project out of the bin. A lost opportunity goes back to the first step of the pipeline: left as lost, the board
 * would not show it among the open ones.
 *
 * @param  Project $project Closed project
 * @param  User    $user    User doing it
 * @return int              Positive on success, negative on error
 */
function reedcrm_closed_projects_reopen(Project $project, User $user): int
{
    $result = $project->setValid($user);
    if ($result <= 0) {
        return -1;
    }

    if ($project->opp_status > 0 && getDictionaryValue('c_lead_status', 'code', (int) $project->opp_status) === 'LOST') {
        $project->opp_percent = 0;
        $project->opp_status  = reedcrm_get_opp_status_for_percent(0);

        return $project->update($user);
    }

    return 1;
}

/**
 * Delete a closed project for good, with the time spent on its tasks: Dolibarr refuses to delete a task holding some
 *
 * @param  DoliDB  $db      Database handler
 * @param  Project $project Closed project
 * @param  User    $user    User doing it
 * @return int              Positive on success, negative on error
 */
function reedcrm_closed_projects_delete(DoliDB $db, Project $project, User $user): int
{
    $db->begin();
    if (reedcrm_delete_projects_time_spent($db, [$project->id]) < 0 || $project->delete($user) <= 0) {
        $db->rollback();

        return -1;
    }
    $db->commit();

    return 1;
}
