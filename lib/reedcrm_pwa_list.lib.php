<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    lib/reedcrm_pwa_list.lib.php
 * \ingroup reedcrm
 * \brief   Data of the proposal, contact and third party lists of the App (search, filter, pagination).
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';
require_once __DIR__ . '/reedcrm.lib.php';
require_once __DIR__ . '/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrm_call_list.lib.php';
require_once __DIR__ . '/reedcrm_relaunch.lib.php';
require_once __DIR__ . '/reedcrm_todo.lib.php';

/**
 * Read the search, the filter and the page asked by the URL of a list of the App.
 *
 * @param  string[] $filters Filters the list knows, any other one is ignored
 * @return array{search: string, filter: string, page: int, limit: int}
 */
function reedcrm_pwa_list_get_criteria(array $filters = []): array
{
    $filter = GETPOST('filter', 'aZ09');
    // Same number of cards per page as the opportunity list of the App
    $limit = getDolGlobalInt('REEDCRM_NB_LATEST_OPPORTUNITIES_FRONTEND', 15);

    return [
        'search' => trim(GETPOST('s', 'alphanohtml')),
        'filter' => in_array($filter, $filters, true) ? $filter : '',
        'page'   => max(0, GETPOSTINT('page')),
        'limit'  => $limit > 0 ? $limit : 15,
    ];
}

/**
 * Place the page asked in the records found. A page past the last one (search narrowed down, record deleted since)
 * gives the last one rather than an empty list.
 *
 * @param  array{search: string, filter: string, page: int, limit: int} $criteria Output of reedcrm_pwa_list_get_criteria()
 * @param  int                                                          $total    Number of records found
 * @return array{page: int, offset: int, from: int, to: int, total: int, last: int}
 */
function reedcrm_pwa_list_paginate(array $criteria, int $total): array
{
    $last   = max(0, (int) ceil($total / $criteria['limit']) - 1);
    $page   = min($criteria['page'], $last);
    $offset = $page * $criteria['limit'];

    return [
        'page'   => $page,
        'offset' => $offset,
        'from'   => $total > 0 ? $offset + 1 : 0,
        'to'     => min($offset + $criteria['limit'], $total),
        'total'  => $total,
        'last'   => $last,
    ];
}

/**
 * URL of a list of the App, keeping the search and the filter in use.
 *
 * @param  array{search: string, filter: string, page: int, limit: int} $criteria Output of reedcrm_pwa_list_get_criteria()
 * @param  array<string, int|string>                                    $changes  Parameters to change: s, filter, page
 * @return string                                                                 URL, not escaped
 */
function reedcrm_pwa_list_get_url(array $criteria, array $changes = []): string
{
    $params = array_merge(['s' => $criteria['search'], 'filter' => $criteria['filter'], 'page' => 0], $changes);
    $params = array_filter($params, function ($value) {
        return (string) $value !== '' && $value !== 0;
    });

    // source=pwa: same URL as the items of the bottom navigation
    return $_SERVER['PHP_SELF'] . '?' . http_build_query(array_merge(['source' => 'pwa'], $params));
}

/**
 * SQL condition keeping the third parties the user may read, as the cards of Dolibarr do: their own one for an external
 * user, those they are a sales representative of without the right to see them all.
 *
 * @param  User   $user          Current user
 * @param  string $field         SQL field holding the id of the third party
 * @param  bool   $allowNoParent Also keep the records without third party (contacts)
 * @return string                SQL condition starting with AND, empty when the user reads them all
 */
function reedcrm_pwa_list_get_thirdparty_sql(User $user, string $field, bool $allowNoParent = false): string
{
    if ($user->socid > 0) {
        return ' AND ' . $field . ' = ' . ((int) $user->socid);
    }
    if ($user->hasRight('societe', 'client', 'voir')) {
        return '';
    }

    $sql = 'EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux AS sc WHERE sc.fk_soc = ' . $field . ' AND sc.fk_user = ' . ((int) $user->id) . ')';

    return ' AND (' . $sql . ($allowNoParent ? ' OR ' . $field . ' IS NULL' : '') . ')';
}

/**
 * SQL condition keeping the active contacts, without the private contacts of the other users.
 *
 * @param  User   $user  Current user
 * @param  string $alias SQL alias of the contact table
 * @return string        SQL condition starting with AND
 */
function reedcrm_pwa_list_get_contact_sql(User $user, string $alias): string
{
    return ' AND ' . $alias . '.statut = 1 AND (' . $alias . '.priv = 0 OR ' . $alias . '.fk_user_creat = ' . ((int) $user->id) . ')';
}

/**
 * Whether the contacts of a third party may be offered to the user: a third party he may read, or the one of a project
 * he may read, whose contacts the banner of the project card offers as well.
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  Current user
 * @param  int    $socId Id of the third party
 * @return bool          true if its contacts may be offered
 */
function reedcrm_pwa_list_can_offer_contacts(DoliDB $db, User $user, int $socId): bool
{
    if ($socId <= 0 || !$user->hasRight('societe', 'contact', 'lire')) {
        return false;
    }

    $sql  = 'SELECT s.rowid FROM ' . MAIN_DB_PREFIX . 'societe AS s';
    $sql .= ' WHERE s.rowid = ' . $socId . ' AND s.entity IN (' . getEntity('societe') . ')' . reedcrm_pwa_list_get_thirdparty_sql($user, 's.rowid');
    $resql = $db->query($sql);
    if ($resql && $db->num_rows($resql) > 0) {
        return true;
    }
    if ($user->socid > 0 || !$user->hasRight('projet', 'lire')) {
        return false;
    }

    $readableProjects = reedcrm_get_readable_projects_sql($user);

    $sql  = 'SELECT t.rowid FROM ' . MAIN_DB_PREFIX . 'projet AS t';
    $sql .= ' WHERE t.fk_soc = ' . $socId . ' AND t.entity IN (' . getEntity('project') . ')' . ($readableProjects !== '' ? ' AND ' . $readableProjects : '') . $db->plimit(1);
    $resql = $db->query($sql);

    return $resql && $db->num_rows($resql) > 0;
}

/**
 * SQL condition of the search field: every word typed is looked for in the text fields, and a phone number in the
 * phone ones whatever the way both are written ("0612345678" finds "06 12 34 56 78" and "+33 6 12 34 56 78").
 *
 * @param  DoliDB   $db          Database handler
 * @param  string   $search      Search typed
 * @param  string[] $fields      Text fields
 * @param  string[] $phoneFields Phone fields
 * @return string                SQL condition starting with AND, empty without search
 */
function reedcrm_pwa_list_get_search_sql(DoliDB $db, string $search, array $fields, array $phoneFields = []): string
{
    if ($search === '') {
        return '';
    }

    $conditions = [natural_search($fields, $search, 0, 1)];

    // The last nine digits are what a number has in common whether it starts with 0 or with +33
    $digits = substr(preg_replace('/[^0-9]/', '', $search), -9);

    // Four digits at least, a shorter number would match nearly every phone
    if (!empty($phoneFields) && preg_match('/^[0-9 .+()\/-]+$/', $search) && strlen($digits) >= 4) {
        foreach ($phoneFields as $phoneField) {
            $digitsSql = $phoneField;
            foreach ([' ', '.', '-', '/', '(', ')'] as $separator) {
                $digitsSql = 'REPLACE(' . $digitsSql . ", '" . $separator . "', '')";
            }
            $conditions[] = $digitsSql . " LIKE '%" . $db->escape($digits) . "%'";
        }
    }

    return ' AND (' . implode(' OR ', $conditions) . ')';
}

/**
 * First phone number filled in.
 *
 * @param  string|null ...$phones Phone numbers, the preferred one first
 * @return string                 Phone number, empty when there is none
 */
function reedcrm_pwa_list_pick_phone(?string ...$phones): string
{
    foreach ($phones as $phone) {
        if (trim((string) $phone) !== '') {
            return trim((string) $phone);
        }
    }

    return '';
}

/**
 * Tell whether the user may read events, theirs at least.
 *
 * @param  User $user Current user
 * @return bool
 */
function reedcrm_pwa_list_can_read_events(User $user): bool
{
    return isModEnabled('agenda') && ($user->hasRight('agenda', 'myactions', 'read') || $user->hasRight('agenda', 'allactions', 'read'));
}

/**
 * SQL condition of the events that are an exchange with the customer: started, no longer to do, and not one Dolibarr
 * logs by itself. An e-mail sent from a card is logged with an automatic type, it is an exchange nonetheless.
 *
 * The module logs its own changes ("contacts of the opportunity changed") with the type "Other", which is also the one a
 * relaunch takes by default: such an event only counts with the tag of the relaunches.
 *
 * @param  DoliDB $db Database handler
 * @return string     SQL condition on the events (alias a)
 */
function reedcrm_pwa_list_get_exchange_sql(DoliDB $db): string
{
    $sql         = "(a.percent < 0 OR a.percent >= 100) AND a.datep <= '" . $db->idate(dol_now()) . "'";
    $autoTypeIds = reedcrmTodoGetAutoTypeIds($db);
    if (!empty($autoTypeIds)) {
        $sql .= " AND (a.code LIKE '%SENTBYMAIL' OR COALESCE(a.fk_action, 0) NOT IN (" . $db->sanitize(implode(',', $autoTypeIds)) . '))';
    }

    $sql .= " AND (a.code <> 'AC_OTH' OR EXISTS (SELECT 1 FROM " . MAIN_DB_PREFIX . 'categorie_actioncomm AS ca';
    $sql .= ' WHERE ca.fk_actioncomm = a.id AND ca.fk_categorie = ' . getDolGlobalInt('REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG') . '))';

    return $sql;
}

/**
 * SQL condition of the events still to do: a percentage between 0 and 99, the rule of the todo.
 *
 * @param  DoliDB $db   Database handler
 * @param  bool   $late Those whose date is over, otherwise those still to come
 * @return string       SQL condition on the events (alias a)
 */
function reedcrm_pwa_list_get_todo_sql(DoliDB $db, bool $late): string
{
    return 'a.percent >= 0 AND a.percent < 100 AND a.datep ' . ($late ? '<' : '>=') . " '" . $db->idate(dol_now()) . "'";
}

/**
 * Day of an event as a card tells it: how long ago as long as it is recent, its date afterwards.
 *
 * @param  int    $timestamp Date of the event
 * @return string            Label ready to print
 */
function reedcrm_pwa_list_get_event_day(int $timestamp): string
{
    if ($timestamp < dol_now() - 30 * 86400) {
        return dol_print_date($timestamp, 'day', 'tzuserrel');
    }

    return dol_html_entity_decode(reedcrm_get_relaunch_day_label($timestamp), ENT_QUOTES);
}

/**
 * Events of a card, as lines of core/tpl/frontend/reedcrm_pwa_list_details.tpl.php.
 *
 * The action to come and the overdue one are two lines: an action forgotten for months would hide the next appointment.
 *
 * @param  stdClass $row Record, with its last_exchange, next_event and late_event (['datep' => , 'label' => ] or null)
 * @return array<int, array<string, mixed>>
 */
function reedcrm_pwa_list_get_event_details(stdClass $row): array
{
    global $langs;

    $details = [];
    foreach (['last_exchange' => 'PwaListLastExchange', 'next_event' => 'PwaListNextAction', 'late_event' => 'PwaListLateAction'] as $field => $label) {
        if (!empty($row->$field)) {
            $details[] = [
                'label' => $langs->transnoentities($label),
                'value' => reedcrm_pwa_list_get_event_day((int) $row->$field['datep']),
                'note'  => $row->$field['label'],
                'late'  => $field === 'late_event',
            ];
        }
    }

    return $details;
}

/**
 * Filters of the proposal list and the status each one keeps.
 *
 * @return array<string, int>
 */
function reedcrm_pwa_list_get_proposal_filters(): array
{
    require_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propal.class.php';

    return [
        'draft'     => Propal::STATUS_DRAFT,
        'open'      => Propal::STATUS_VALIDATED,
        'signed'    => Propal::STATUS_SIGNED,
        'notsigned' => Propal::STATUS_NOTSIGNED,
        'billed'    => Propal::STATUS_BILLED,
    ];
}

/**
 * Proposals of a page of the App, the latest first, with the total of each status for the search in use.
 *
 * The opportunity is only given when the user may read it, see reedcrm_get_readable_projects_sql(). Everything a card
 * shows is read for the whole page at once: the number of queries does not depend on the number of cards.
 *
 * @param  DoliDB                                                       $db       Database handler
 * @param  User                                                         $user     Current user
 * @param  array{search: string, filter: string, page: int, limit: int} $criteria Output of reedcrm_pwa_list_get_criteria()
 * @return array{rows: array<int, stdClass>, counts: array<string, int>, amount: float, pagination: array<string, int>}
 */
function reedcrm_pwa_list_fetch_proposals(DoliDB $db, User $user, array $criteria): array
{
    $filters = reedcrm_pwa_list_get_proposal_filters();

    // An opportunity the user may not read stays out of the join, hence out of the card and out of the search
    $projectSql = ' AND 1 = 0';
    if (isModEnabled('project') && $user->hasRight('projet', 'lire')) {
        $readableProjectsSql = reedcrm_get_readable_projects_sql($user);
        $projectSql          = ' AND t.entity IN (' . getEntity('project') . ')' . ($readableProjectsSql !== '' ? ' AND ' . $readableProjectsSql : '');
    }

    $from  = ' FROM ' . MAIN_DB_PREFIX . 'propal AS p';
    $from .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = p.fk_soc';
    $from .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet AS t ON t.rowid = p.fk_projet' . $projectSql;

    $where  = ' WHERE p.entity IN (' . getEntity('propal') . ')';
    $where .= reedcrm_pwa_list_get_thirdparty_sql($user, 'p.fk_soc');
    $where .= reedcrm_pwa_list_get_search_sql($db, $criteria['search'], ['p.ref', 'p.ref_client', 's.nom', 's.name_alias', 's.town', 't.ref', 't.title']);

    $counts  = ['' => 0];
    $amounts = ['' => 0.0];
    $resql   = $db->query('SELECT p.fk_statut AS status, COUNT(p.rowid) AS nb, SUM(p.total_ht) AS amount' . $from . $where . ' GROUP BY p.fk_statut');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $filter = array_search((int) $obj->status, $filters, true);
            if ($filter !== false) {
                $counts[$filter]  = (int) $obj->nb;
                $amounts[$filter] = (float) $obj->amount;
            }
            $counts['']  += (int) $obj->nb;
            $amounts[''] += (float) $obj->amount;
        }
        $db->free($resql);
    }

    $pagination = reedcrm_pwa_list_paginate($criteria, $counts[$criteria['filter']] ?? 0);

    $sql  = 'SELECT p.rowid, p.entity, p.ref, p.ref_client, p.datep, p.fin_validite, p.date_signature, p.total_ht, p.total_ttc, p.fk_statut AS status, p.last_main_doc,';
    $sql .= ' s.rowid AS socid, s.nom AS soc_name, s.phone, s.phone_mobile, s.email,';
    $sql .= ' t.rowid AS project_id, t.title AS project_title, t.usage_opportunity, t.opp_percent, ls.code AS opp_status_code, ls.label AS opp_status_label,';
    $sql .= ' cs.label AS commercial_status, cr.label AS refusal_reason,';
    $sql .= ' u.firstname AS author_firstname, u.lastname AS author_lastname';
    $sql .= $from;
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_lead_status AS ls ON ls.rowid = t.fk_opp_status';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'propal_extrafields AS pe ON pe.fk_object = p.rowid';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_commercial_status AS cs ON cs.rowid = pe.commstatus';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_refusal_reason AS cr ON cr.rowid = pe.commrefusal';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'user AS u ON u.rowid = p.fk_user_author';
    $sql .= $where;
    if ($criteria['filter'] !== '') {
        $sql .= ' AND p.fk_statut = ' . ((int) $filters[$criteria['filter']]);
    }
    $sql .= ' ORDER BY p.datep DESC, p.rowid DESC';
    $sql .= $db->plimit($criteria['limit'], $pagination['offset']);

    $rows = reedcrm_pwa_list_fetch_rows($db, $sql);

    $proposalIds = array_keys($rows);
    $toBill      = reedcrm_pwa_list_fetch_proposals_to_bill($db, $proposalIds);
    $lines       = empty($proposalIds) ? [] : reedcrmTodoGetOriginLines($db, 'propaldet', 'fk_propal', $proposalIds);

    $lastExchanges = [];
    $nextEvents    = [];
    $lateEvents    = [];
    $relaunches    = [];
    if (!empty($rows) && reedcrm_pwa_list_can_read_events($user)) {
        $origins = [];
        foreach ($rows as $proposalId => $row) {
            $origins[$proposalId] = ['id' => $proposalId, 'event_element' => 'propal', 'project' => (int) $row->project_id, 'soc_id' => (int) $row->socid];
        }
        $lastExchanges = reedcrm_call_list_get_closest_events($db, $origins, reedcrm_pwa_list_get_exchange_sql($db), 'DESC');
        $nextEvents    = reedcrm_call_list_get_closest_events($db, $origins, reedcrm_pwa_list_get_todo_sql($db, false), 'ASC');
        $lateEvents    = reedcrm_call_list_get_closest_events($db, $origins, reedcrm_pwa_list_get_todo_sql($db, true), 'ASC');
        $relaunches    = reedcrmTodoCountRelaunches($db, $origins);
    }

    // The person to call about the proposal goes before the switchboard of their company
    $contacts = reedcrm_pwa_list_fetch_proposal_contacts($db, $user, $proposalIds);
    foreach ($rows as $proposalId => $row) {
        $row->to_bill       = in_array($proposalId, $toBill, true);
        $row->lines         = reedcrm_pwa_list_pick_lines($lines[$proposalId]['lines'] ?? [], (int) ($lines[$proposalId]['more'] ?? 0));
        $row->last_exchange = $lastExchanges[$proposalId] ?? null;
        $row->next_event    = $nextEvents[$proposalId] ?? null;
        $row->late_event    = $lateEvents[$proposalId] ?? null;
        $row->relaunches    = (int) ($relaunches[$proposalId] ?? 0);
        $row->pdf_url       = reedcrm_pwa_list_get_proposal_pdf_url($row);

        $contact           = $contacts[(int) $row->rowid] ?? null;
        $contactPhone      = $contact ? reedcrm_pwa_list_pick_phone($contact->phone, $contact->phone_mobile, $contact->phone_perso) : '';
        $row->contact_id   = $contact ? (int) $contact->rowid : 0;
        $row->contact_name = $contact ? trim($contact->firstname . ' ' . $contact->lastname) : '';
        $row->call_phone   = reedcrm_pwa_list_pick_phone($contactPhone, $row->phone, $row->phone_mobile);
        $row->mail_to      = trim((string) ($contact && trim((string) $contact->email) !== '' ? $contact->email : $row->email));
        $row->expired      = (int) $row->status === Propal::STATUS_VALIDATED && !empty($row->fin_validite) && $db->jdate($row->fin_validite) < dol_get_first_hour(dol_now());
    }

    return ['rows' => $rows, 'counts' => $counts, 'amount' => $amounts[$criteria['filter']] ?? 0.0, 'pagination' => $pagination];
}

/**
 * Proposals signed and not billed yet, by the rule of the "not billed" tag of the module.
 *
 * @param  DoliDB $db          Database handler
 * @param  int[]  $proposalIds Ids of the proposals
 * @return int[]               Ids of those to bill
 */
function reedcrm_pwa_list_fetch_proposals_to_bill(DoliDB $db, array $proposalIds): array
{
    if (empty($proposalIds) || !isModEnabled('invoice')) {
        return [];
    }

    require_once __DIR__ . '/reedcrm_propal_unbilled.lib.php';

    $sql  = 'SELECT pr.rowid FROM ' . MAIN_DB_PREFIX . 'propal AS pr';
    $sql .= ' WHERE pr.rowid IN (' . $db->sanitize(implode(',', array_map('intval', $proposalIds))) . ')';
    $sql .= ' AND ' . reedcrmPropalUnbilledSql();

    return array_keys(reedcrm_pwa_list_fetch_rows($db, $sql));
}

/**
 * Lines telling what a proposal sells: the most expensive ones. The free ones (welcome booklet, terms...) are left out,
 * unless the proposal has nothing else.
 *
 * @param  array<int, array{label: string, amount: string, total_ht: float}> $lines Lines, from reedcrmTodoGetOriginLines()
 * @param  int                                                               $more  Number of lines it did not return
 * @return array{shown: array<int, array{label: string, amount: string, total_ht: float}>, more: int}
 */
function reedcrm_pwa_list_pick_lines(array $lines, int $more): array
{
    $paid = array_filter($lines, function (array $line): bool {
        return $line['label'] !== '' && $line['total_ht'] != 0;
    });
    if (empty($paid)) {
        $paid = array_filter($lines, function (array $line): bool {
            return $line['label'] !== '';
        });
    }

    // The order of the proposal between two lines of the same amount: usort() alone does not keep it before PHP 8
    $positions = array_keys($paid);
    usort($positions, function (int $a, int $b) use ($paid): int {
        return $paid[$b]['total_ht'] <=> $paid[$a]['total_ht'] ?: $a <=> $b;
    });

    $shown = [];
    foreach (array_slice($positions, 0, 2) as $position) {
        $shown[] = $paid[$position];
    }

    return ['shown' => $shown, 'more' => count($lines) + $more - count($shown)];
}

/**
 * URL of the PDF of a proposal.
 *
 * @param  stdClass $row Proposal, with its entity and its last_main_doc
 * @return string        URL, not escaped, empty without PDF on the disk
 */
function reedcrm_pwa_list_get_proposal_pdf_url(stdClass $row): string
{
    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

    $file = (string) $row->last_main_doc;
    // The path starts with the number of the entity for the other entities than the first one
    if (!preg_match('/^(?:\d+\/)?propale\/(.+\.pdf)$/i', $file, $matches) || !dol_is_file(DOL_DATA_ROOT . '/' . $file)) {
        return '';
    }

    return DOL_URL_ROOT . '/document.php?' . http_build_query(['modulepart' => 'propal', 'entity' => (int) $row->entity, 'file' => $matches[1]]);
}

/**
 * Lines of the card of a proposal, for core/tpl/frontend/reedcrm_pwa_list_details.tpl.php.
 *
 * @param  DoliDB   $db  Database handler
 * @param  stdClass $row Proposal, from reedcrm_pwa_list_fetch_proposals()
 * @return array<int, array<string, mixed>>
 */
function reedcrm_pwa_list_get_proposal_details(DoliDB $db, stdClass $row): array
{
    global $langs;

    $status  = (int) $row->status;
    $details = [];

    if ($status === Propal::STATUS_VALIDATED && !empty($row->fin_validite)) {
        $details[] = [
            'label' => $langs->transnoentities($row->expired ? 'PwaListProposalExpired' : 'PwaListProposalValidUntil'),
            'value' => dol_print_date($db->jdate($row->fin_validite), 'day'),
            'late'  => $row->expired,
        ];
    }
    if (in_array($status, [Propal::STATUS_SIGNED, Propal::STATUS_BILLED], true) && (!empty($row->date_signature) || $row->to_bill)) {
        $details[] = [
            'label' => $langs->transnoentities('PwaListProposalSignedOn'),
            'value' => !empty($row->date_signature) ? dol_print_date($db->jdate($row->date_signature), 'day') : '',
            'badge' => $row->to_bill ? $langs->transnoentities('PwaListProposalToBill') : '',
        ];
    }
    if (!empty($row->commercial_status)) {
        $details[] = ['label' => $langs->transnoentities('CommercialStatus'), 'value' => $langs->transnoentities($row->commercial_status)];
    }
    if (!empty($row->refusal_reason)) {
        $details[] = ['label' => $langs->transnoentities('RefusalReason'), 'value' => $langs->transnoentities($row->refusal_reason)];
    }

    // Once the proposal is signed or refused, the chances of winning the opportunity tell nothing anymore
    if (in_array($status, [Propal::STATUS_DRAFT, Propal::STATUS_VALIDATED], true) && !empty($row->project_id) && !empty($row->usage_opportunity)) {
        $step = '';
        if (!empty($row->opp_status_code)) {
            $step = $langs->transnoentitiesnoconv('OppStatus' . $row->opp_status_code);
            // A step added to the dictionary has no translation
            $step = $step === 'OppStatus' . $row->opp_status_code ? (string) $row->opp_status_label : $step;
        }
        $percent = (float) $row->opp_percent > 0 ? price((float) $row->opp_percent, 0, $langs, 1, 0) . ' %' : '';
        if ($step !== '' || $percent !== '') {
            $details[] = ['label' => $langs->transnoentities('PwaListOpportunity'), 'value' => $step !== '' ? $step : $percent, 'note' => $step !== '' ? $percent : ''];
        }
    }

    if ($row->relaunches > 0) {
        $details[] = ['label' => $langs->transnoentities('PwaListRelaunches'), 'value' => (string) $row->relaunches];
    }

    return array_merge($details, reedcrm_pwa_list_get_event_details($row));
}

/**
 * Contact to call of each proposal: the one following it up, failing that the first external one.
 *
 * @param  DoliDB                $db          Database handler
 * @param  User                  $user        Current user
 * @param  int[]                 $proposalIds Ids of the proposals
 * @return array<int, stdClass>               Contact by proposal id, only for those having one
 */
function reedcrm_pwa_list_fetch_proposal_contacts(DoliDB $db, User $user, array $proposalIds): array
{
    if (empty($proposalIds) || !$user->hasRight('societe', 'contact', 'lire')) {
        return [];
    }

    $sql  = 'SELECT ec.element_id, tc.code, c.rowid, c.firstname, c.lastname, c.phone, c.phone_mobile, c.phone_perso, c.email';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS tc ON tc.rowid = ec.fk_c_type_contact AND tc.element = 'propal' AND tc.source = 'external'";
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'socpeople AS c ON c.rowid = ec.fk_socpeople';
    $sql .= ' WHERE ec.element_id IN (' . $db->sanitize(implode(',', array_map('intval', $proposalIds))) . ')';
    $sql .= reedcrm_pwa_list_get_contact_sql($user, 'c');
    $sql .= ' ORDER BY ec.rowid ASC';

    $contacts = [];
    $resql    = $db->query($sql);
    if (!$resql) {
        return $contacts;
    }
    while ($obj = $db->fetch_object($resql)) {
        $proposalId = (int) $obj->element_id;
        if (!isset($contacts[$proposalId]) || ($obj->code === 'CUSTOMER' && $contacts[$proposalId]->code !== 'CUSTOMER')) {
            $contacts[$proposalId] = $obj;
        }
    }
    $db->free($resql);

    return $contacts;
}

/**
 * Contacts of a page of the App, in alphabetical order.
 *
 * @param  DoliDB                                                       $db       Database handler
 * @param  User                                                         $user     Current user
 * @param  array{search: string, filter: string, page: int, limit: int} $criteria Output of reedcrm_pwa_list_get_criteria()
 * @return array{rows: array<int, stdClass>, pagination: array<string, int>}
 */
function reedcrm_pwa_list_fetch_contacts(DoliDB $db, User $user, array $criteria): array
{
    // The company is only named to those who may read the third parties
    $canReadThirdparty = $user->hasRight('societe', 'lire');

    $from  = ' FROM ' . MAIN_DB_PREFIX . 'socpeople AS c';
    $from .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = c.fk_soc' . ($canReadThirdparty ? '' : ' AND 1 = 0');
    $from .= ' WHERE c.entity IN (' . getEntity('contact') . ')';
    $from .= reedcrm_pwa_list_get_contact_sql($user, 'c');
    $from .= reedcrm_pwa_list_get_thirdparty_sql($user, 'c.fk_soc', true);
    $from .= reedcrm_pwa_list_get_search_sql($db, $criteria['search'], ['c.lastname', 'c.firstname', 'c.poste', 'c.town', 'c.email', 's.nom', 's.name_alias'], ['c.phone', 'c.phone_mobile', 'c.phone_perso']);

    $total = 0;
    $resql = $db->query('SELECT COUNT(c.rowid) AS nb' . $from);
    if ($resql) {
        $obj   = $db->fetch_object($resql);
        $total = $obj ? (int) $obj->nb : 0;
        $db->free($resql);
    }

    $pagination = reedcrm_pwa_list_paginate($criteria, $total);

    $sql  = 'SELECT c.rowid, c.firstname, c.lastname, c.poste, c.town, c.email, c.phone, c.phone_mobile, c.phone_perso,';
    $sql .= ' s.rowid AS socid, s.nom AS soc_name';
    $sql .= $from;
    $sql .= ' ORDER BY c.lastname ASC, c.firstname ASC, c.rowid ASC';
    $sql .= $db->plimit($criteria['limit'], $pagination['offset']);

    $rows = reedcrm_pwa_list_fetch_rows($db, $sql);
    foreach ($rows as $row) {
        $row->call_phone = reedcrm_pwa_list_pick_phone($row->phone, $row->phone_mobile, $row->phone_perso);
        $row->mail_to    = trim((string) $row->email);
    }

    return ['rows' => $rows, 'pagination' => $pagination];
}

/**
 * Filters of the third party list and the condition each one stands for.
 *
 * @return array<string, string>
 */
function reedcrm_pwa_list_get_thirdparty_filters(): array
{
    // client: 1 = customer, 2 = prospect, 3 = both
    return [
        'customer' => 's.client IN (1, 3)',
        'prospect' => 's.client IN (2, 3)',
        'supplier' => 's.fournisseur = 1',
    ];
}

/**
 * Third parties of a page of the App, in alphabetical order, with the number of each kind for the search in use.
 *
 * Everything a card shows is read for the whole page at once: the number of queries does not depend on the number of cards.
 *
 * @param  DoliDB                                                       $db       Database handler
 * @param  User                                                         $user     Current user
 * @param  array{search: string, filter: string, page: int, limit: int} $criteria Output of reedcrm_pwa_list_get_criteria()
 * @return array{rows: array<int, stdClass>, counts: array<string, int>, pagination: array<string, int>}
 */
function reedcrm_pwa_list_fetch_thirdparties(DoliDB $db, User $user, array $criteria): array
{
    $filters = reedcrm_pwa_list_get_thirdparty_filters();

    $from  = ' FROM ' . MAIN_DB_PREFIX . 'societe AS s';
    $from .= ' WHERE s.entity IN (' . getEntity('societe') . ') AND s.status = 1';
    $from .= reedcrm_pwa_list_get_thirdparty_sql($user, 's.rowid');
    if (!$user->hasRight('fournisseur', 'lire')) {
        // Same rule as the third party list of Dolibarr: a pure supplier needs the right to read the suppliers
        $from .= ' AND (s.fournisseur <> 1 OR s.client <> 0)';
    }
    $from .= reedcrm_pwa_list_get_search_sql($db, $criteria['search'], ['s.nom', 's.name_alias', 's.code_client', 's.town', 's.zip', 's.email'], ['s.phone', 's.phone_mobile']);

    $sqlCounts = 'SELECT COUNT(s.rowid) AS nb';
    foreach ($filters as $filter => $condition) {
        $sqlCounts .= ', SUM(CASE WHEN ' . $condition . ' THEN 1 ELSE 0 END) AS nb_' . $filter;
    }

    $counts = ['' => 0];
    $resql  = $db->query($sqlCounts . $from);
    if ($resql) {
        $obj = $db->fetch_object($resql);
        if ($obj) {
            $counts[''] = (int) $obj->nb;
            foreach (array_keys($filters) as $filter) {
                $counts[$filter] = (int) $obj->{'nb_' . $filter};
            }
        }
        $db->free($resql);
    }

    $pagination = reedcrm_pwa_list_paginate($criteria, $counts[$criteria['filter']] ?? 0);

    $sql  = 'SELECT s.rowid, s.nom AS name, s.name_alias, s.code_client, s.address, s.zip, s.town, s.email, s.url, s.phone, s.phone_mobile, s.client, s.fournisseur, s.fk_stcomm, s.fk_prospectlevel';
    $sql .= $from;
    if ($criteria['filter'] !== '') {
        $sql .= ' AND ' . $filters[$criteria['filter']];
    }
    $sql .= ' ORDER BY s.nom ASC, s.rowid ASC';
    $sql .= $db->plimit($criteria['limit'], $pagination['offset']);

    $rows = reedcrm_pwa_list_fetch_rows($db, $sql);

    $thirdpartyIds = array_keys($rows);
    $contacts      = reedcrm_pwa_list_fetch_thirdparty_contacts($db, $user, $thirdpartyIds);
    $salesReps     = reedcrm_pwa_list_fetch_thirdparty_sales_reps($db, $thirdpartyIds);
    $opportunities = reedcrm_pwa_list_fetch_thirdparty_opportunities($db, $user, $thirdpartyIds);
    $proposals     = reedcrm_pwa_list_fetch_thirdparty_proposals($db, $user, $thirdpartyIds);
    $invoices      = reedcrm_pwa_list_fetch_thirdparty_invoices($db, $user, $thirdpartyIds);
    $events        = reedcrm_pwa_list_fetch_thirdparty_events($db, $user, $thirdpartyIds);

    foreach ($rows as $thirdpartyId => $row) {
        $row->contact       = $contacts[$thirdpartyId] ?? null;
        $row->sales_reps    = $salesReps[$thirdpartyId] ?? [];
        $row->opportunities = $opportunities[$thirdpartyId] ?? null;
        $row->proposals     = $proposals[$thirdpartyId] ?? null;
        $row->invoices      = $invoices[$thirdpartyId] ?? null;
        $row->last_exchange = $events['last'][$thirdpartyId] ?? null;
        $row->next_event    = $events['next'][$thirdpartyId] ?? null;
        $row->late_event    = $events['late'][$thirdpartyId] ?? null;

        // Without a number of its own, the company is reached through its contact: the card then names them on the button
        $row->call_phone = reedcrm_pwa_list_pick_phone($row->phone, $row->phone_mobile);
        $row->call_name  = '';
        if ($row->call_phone === '' && $row->contact !== null && $row->contact->call_phone !== '') {
            $row->call_phone = $row->contact->call_phone;
            $row->call_name  = $row->contact->name;
        }
        $row->mail_to = trim((string) $row->email);
        if ($row->mail_to === '' && $row->contact !== null) {
            $row->mail_to = trim((string) $row->contact->email);
        }

        $row->is_customer = in_array((int) $row->client, [1, 3], true);
        $row->is_prospect = in_array((int) $row->client, [2, 3], true);
        $row->is_supplier = (int) $row->fournisseur === 1;
    }

    return ['rows' => $rows, 'counts' => $counts, 'pagination' => $pagination];
}

/**
 * Contact of each third party: the first one that can be called, failing that the first one, with the number of contacts.
 *
 * @param  DoliDB                $db            Database handler
 * @param  User                  $user          Current user
 * @param  int[]                 $thirdpartyIds Ids of the third parties
 * @return array<int, stdClass>                 Contact by third party id (name, poste, email, call_phone, nb)
 */
function reedcrm_pwa_list_fetch_thirdparty_contacts(DoliDB $db, User $user, array $thirdpartyIds): array
{
    if (empty($thirdpartyIds) || !$user->hasRight('societe', 'contact', 'lire')) {
        return [];
    }

    $sql  = 'SELECT c.rowid, c.fk_soc, c.firstname, c.lastname, c.poste, c.phone, c.phone_mobile, c.phone_perso, c.email';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'socpeople AS c';
    $sql .= ' WHERE c.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' AND c.entity IN (' . getEntity('contact') . ')';
    $sql .= reedcrm_pwa_list_get_contact_sql($user, 'c');
    $sql .= ' ORDER BY c.rowid ASC';

    $contacts = [];
    $numbers  = [];
    foreach (reedcrm_pwa_list_fetch_rows($db, $sql) as $contact) {
        $thirdpartyId           = (int) $contact->fk_soc;
        $numbers[$thirdpartyId] = ($numbers[$thirdpartyId] ?? 0) + 1;
        $contact->name          = trim($contact->firstname . ' ' . $contact->lastname);
        $contact->call_phone    = reedcrm_pwa_list_pick_phone($contact->phone, $contact->phone_mobile, $contact->phone_perso);
        if (!isset($contacts[$thirdpartyId]) || ($contacts[$thirdpartyId]->call_phone === '' && $contact->call_phone !== '')) {
            $contacts[$thirdpartyId] = $contact;
        }
    }
    foreach ($contacts as $thirdpartyId => $contact) {
        $contact->nb = $numbers[$thirdpartyId];
    }

    return $contacts;
}

/**
 * Active sales representatives of each third party.
 *
 * @param  DoliDB                    $db            Database handler
 * @param  int[]                     $thirdpartyIds Ids of the third parties
 * @return array<int, array<string>>                Names by third party id
 */
function reedcrm_pwa_list_fetch_thirdparty_sales_reps(DoliDB $db, array $thirdpartyIds): array
{
    if (empty($thirdpartyIds)) {
        return [];
    }

    $sql  = 'SELECT sc.rowid, sc.fk_soc, u.firstname, u.lastname, u.login';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux AS sc';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user AS u ON u.rowid = sc.fk_user AND u.statut = 1';
    $sql .= ' WHERE sc.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' ORDER BY u.lastname ASC, u.firstname ASC';

    $names = [];
    foreach (reedcrm_pwa_list_fetch_rows($db, $sql) as $salesRep) {
        $name                            = trim($salesRep->firstname . ' ' . $salesRep->lastname);
        $names[(int) $salesRep->fk_soc][] = $name !== '' ? $name : $salesRep->login;
    }

    return $names;
}

/**
 * Number and amount of the open opportunities of each third party, among those the user may read. Open as on the board of
 * the opportunities: neither won, lost nor closed.
 *
 * @param  DoliDB               $db            Database handler
 * @param  User                 $user          Current user
 * @param  int[]                $thirdpartyIds Ids of the third parties
 * @return array<int, stdClass>                nb and amount by third party id
 */
function reedcrm_pwa_list_fetch_thirdparty_opportunities(DoliDB $db, User $user, array $thirdpartyIds): array
{
    if (empty($thirdpartyIds) || !isModEnabled('project') || !$user->hasRight('projet', 'lire')) {
        return [];
    }

    $readableProjectsSql = reedcrm_get_readable_projects_sql($user);

    $sql  = 'SELECT t.fk_soc AS rowid, COUNT(t.rowid) AS nb, SUM(t.opp_amount) AS amount';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet AS t';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_lead_status AS ls ON ls.rowid = t.fk_opp_status';
    $sql .= ' WHERE t.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' AND t.entity IN (' . getEntity('project') . ') AND t.usage_opportunity = 1 AND t.fk_statut IN (0, 1)';
    $sql .= " AND (ls.code IS NULL OR ls.code NOT IN ('WON', 'LOST'))";
    $sql .= ($readableProjectsSql !== '' ? ' AND ' . $readableProjectsSql : '') . ' GROUP BY t.fk_soc';

    return reedcrm_pwa_list_fetch_rows($db, $sql);
}

/**
 * Number and amount of the proposals of each third party waiting for an answer.
 *
 * @param  DoliDB               $db            Database handler
 * @param  User                 $user          Current user
 * @param  int[]                $thirdpartyIds Ids of the third parties
 * @return array<int, stdClass>                nb and amount by third party id
 */
function reedcrm_pwa_list_fetch_thirdparty_proposals(DoliDB $db, User $user, array $thirdpartyIds): array
{
    if (empty($thirdpartyIds) || !isModEnabled('propal') || !$user->hasRight('propal', 'lire')) {
        return [];
    }

    $sql  = 'SELECT p.fk_soc AS rowid, COUNT(p.rowid) AS nb, SUM(p.total_ht) AS amount';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'propal AS p';
    $sql .= ' WHERE p.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' AND p.entity IN (' . getEntity('propal') . ') AND p.fk_statut = ' . reedcrm_pwa_list_get_proposal_filters()['open'];
    $sql .= ' GROUP BY p.fk_soc';

    return reedcrm_pwa_list_fetch_rows($db, $sql);
}

/**
 * What each third party still has to pay, and what it was billed over the last twelve months.
 *
 * The remain to pay is the one of Societe::getOutstandingBills(): the payments, the credit notes and the deposits used are
 * taken off. The credit notes are not counted among the invoices to pay, their amount lowers the total.
 *
 * @param  DoliDB               $db            Database handler
 * @param  User                 $user          Current user
 * @param  int[]                $thirdpartyIds Ids of the third parties
 * @return array<int, stdClass>                unpaid_nb, late_nb, unpaid_amount and billed_amount by third party id
 */
function reedcrm_pwa_list_fetch_thirdparty_invoices(DoliDB $db, User $user, array $thirdpartyIds): array
{
    if (empty($thirdpartyIds) || !isModEnabled('invoice') || !$user->hasRight('facture', 'lire')) {
        return [];
    }

    require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';

    $today     = dol_get_first_hour(dol_now());
    $unpaidSql = 'f.paye = 0 AND f.fk_statut = ' . Facture::STATUS_VALIDATED;
    $billedSql = "f.datef >= '" . $db->idate(dol_time_plus_duree($today, -1, 'y')) . "'";
    if (getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS')) {
        // The deposit is billed again with the final invoice
        $billedSql .= ' AND f.type <> ' . Facture::TYPE_DEPOSIT;
    }

    $remainSql  = 'f.total_ttc';
    $remainSql .= ' - COALESCE((SELECT SUM(pf.amount) FROM ' . MAIN_DB_PREFIX . 'paiement_facture AS pf WHERE pf.fk_facture = f.rowid), 0)';
    $remainSql .= ' - COALESCE((SELECT SUM(rc.amount_ttc) FROM ' . MAIN_DB_PREFIX . 'societe_remise_except AS rc WHERE rc.fk_facture = f.rowid AND rc.fk_facture_source > 0), 0)';

    $sql  = 'SELECT f.fk_soc AS rowid,';
    $sql .= ' SUM(CASE WHEN ' . $unpaidSql . ' AND f.type <> ' . Facture::TYPE_CREDIT_NOTE . ' THEN 1 ELSE 0 END) AS unpaid_nb,';
    $sql .= ' SUM(CASE WHEN ' . $unpaidSql . ' AND f.type <> ' . Facture::TYPE_CREDIT_NOTE . " AND f.date_lim_reglement < '" . $db->idate($today) . "' THEN 1 ELSE 0 END) AS late_nb,";
    $sql .= ' SUM(CASE WHEN ' . $unpaidSql . ' THEN ' . $remainSql . ' ELSE 0 END) AS unpaid_amount,';
    $sql .= ' SUM(CASE WHEN ' . $billedSql . ' THEN f.total_ht ELSE 0 END) AS billed_amount';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'facture AS f';
    $sql .= ' WHERE f.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' AND f.entity IN (' . getEntity('invoice') . ') AND f.fk_statut IN (' . Facture::STATUS_VALIDATED . ', ' . Facture::STATUS_CLOSED . ')';
    $sql .= ' GROUP BY f.fk_soc';

    return reedcrm_pwa_list_fetch_rows($db, $sql);
}

/**
 * Last exchange with each third party, its next event to do and its most overdue one.
 *
 * Without the right on every action, only the events the user owns or is assigned to count, as on the todo.
 *
 * @param  DoliDB $db            Database handler
 * @param  User   $user          Current user
 * @param  int[]  $thirdpartyIds Ids of the third parties
 * @return array<string, array<int, array{datep: int, label: string}>> Events by kind (last, next, late) and third party id
 */
function reedcrm_pwa_list_fetch_thirdparty_events(DoliDB $db, User $user, array $thirdpartyIds): array
{
    $events = ['last' => [], 'next' => [], 'late' => []];
    if (empty($thirdpartyIds) || !reedcrm_pwa_list_can_read_events($user)) {
        return $events;
    }

    // The date then the id, as one value that sorts on the date and tells which event it is
    $keySql = "CONCAT(a.datep, '|', LPAD(a.id, 11, '0'))";

    $sql  = 'SELECT a.fk_soc AS rowid,';
    $sql .= ' MAX(CASE WHEN ' . reedcrm_pwa_list_get_exchange_sql($db) . ' THEN ' . $keySql . ' END) AS last_key,';
    $sql .= ' MIN(CASE WHEN ' . reedcrm_pwa_list_get_todo_sql($db, false) . ' THEN ' . $keySql . ' END) AS next_key,';
    $sql .= ' MIN(CASE WHEN ' . reedcrm_pwa_list_get_todo_sql($db, true) . ' THEN ' . $keySql . ' END) AS late_key';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm AS a';
    $sql .= ' WHERE a.fk_soc IN (' . $db->sanitize(implode(',', array_map('intval', $thirdpartyIds))) . ')';
    $sql .= ' AND a.entity IN (' . getEntity('agenda') . ') AND a.datep IS NOT NULL';
    if (!$user->hasRight('agenda', 'allactions', 'read')) {
        $sql .= ' AND ' . reedcrmTodoGetUserCondition((int) $user->id);
    }
    $sql .= ' GROUP BY a.fk_soc';

    $eventIds = [];
    foreach (reedcrm_pwa_list_fetch_rows($db, $sql) as $thirdpartyId => $keys) {
        foreach (array_keys($events) as $kind) {
            if (!empty($keys->{$kind . '_key'})) {
                $eventIds[$kind][$thirdpartyId] = (int) substr(strrchr($keys->{$kind . '_key'}, '|'), 1);
            }
        }
    }
    if (empty($eventIds)) {
        return $events;
    }

    $allIds = array_merge(...array_map('array_values', array_values($eventIds)));
    $labels = reedcrm_pwa_list_fetch_rows($db, 'SELECT a.id AS rowid, a.label, a.datep FROM ' . MAIN_DB_PREFIX . 'actioncomm AS a WHERE a.id IN (' . $db->sanitize(implode(',', $allIds)) . ')');
    foreach ($eventIds as $kind => $idsByThirdparty) {
        foreach ($idsByThirdparty as $thirdpartyId => $eventId) {
            if (isset($labels[$eventId])) {
                $events[$kind][$thirdpartyId] = ['datep' => (int) $db->jdate($labels[$eventId]->datep), 'label' => (string) $labels[$eventId]->label];
            }
        }
    }

    return $events;
}

/**
 * Key figures of the card of a third party, those that are nil left out.
 *
 * @param  stdClass $row Third party, from reedcrm_pwa_list_fetch_thirdparties()
 * @return array<int, array{label: string, value: string, note: string, late: bool}>
 */
function reedcrm_pwa_list_get_thirdparty_figures(stdClass $row): array
{
    global $conf, $langs;

    $figures = [];
    foreach (['opportunities' => 'Opportunities', 'proposals' => 'PwaListFigureProposals'] as $field => $label) {
        if ($row->$field !== null) {
            $number    = $langs->transnoentities('PwaListFigureOpen', (int) $row->$field->nb);
            $hasAmount = (float) $row->$field->amount > 0;
            $figures[] = [
                'label' => $langs->transnoentities($label),
                // An opportunity is often followed before it has an amount
                'value' => $hasAmount ? price((float) $row->$field->amount, 0, $langs, 1, 0, 0, $conf->currency) : $number,
                'note'  => $hasAmount ? $number : '',
                'late'  => false,
            ];
        }
    }
    if ($row->invoices !== null && (int) $row->invoices->unpaid_nb > 0 && (float) $row->invoices->unpaid_amount > 0) {
        $late      = (int) $row->invoices->late_nb;
        $figures[] = [
            'label' => $langs->transnoentities('PwaListFigureUnpaid'),
            'value' => price((float) $row->invoices->unpaid_amount, 0, $langs, 1, 0, 0, $conf->currency),
            'note'  => $langs->transnoentities($late > 0 ? 'PwaListFigureLate' : 'PwaListFigureInvoices', $late > 0 ? $late : (int) $row->invoices->unpaid_nb),
            'late'  => $late > 0,
        ];
    }
    if ($row->invoices !== null && (float) $row->invoices->billed_amount > 0) {
        $figures[] = [
            'label' => $langs->transnoentities('PwaListFigureBilled'),
            'value' => price((float) $row->invoices->billed_amount, 0, $langs, 1, 0, 0, $conf->currency),
            'note'  => $langs->transnoentities('PwaListFigureTwelveMonths'),
            'late'  => false,
        ];
    }

    return $figures;
}

/**
 * Lines of the card of a third party, for core/tpl/frontend/reedcrm_pwa_list_details.tpl.php.
 *
 * @param  stdClass $row Third party, from reedcrm_pwa_list_fetch_thirdparties()
 * @return array<int, array<string, mixed>>
 */
function reedcrm_pwa_list_get_thirdparty_details(stdClass $row): array
{
    global $langs;

    $details = [];
    if ($row->contact !== null && $row->contact->name !== '') {
        $others    = $row->contact->nb - 1;
        $details[] = [
            'label' => $langs->transnoentities('PwaListContact'),
            'value' => $row->contact->name,
            'url'   => dol_buildpath('/contact/card.php', 1) . '?id=' . ((int) $row->contact->rowid),
            'note'  => trim((string) $row->contact->poste),
            'badge' => $others > 0 ? $langs->transnoentities($others > 1 ? 'PwaListOtherContacts' : 'PwaListOtherContact', $others) : '',
        ];
    }
    if (!empty($row->sales_reps)) {
        $details[] = [
            'label' => $langs->transnoentities(count($row->sales_reps) > 1 ? 'SalesRepresentatives' : 'SalesRepresentative'),
            'value' => implode(', ', $row->sales_reps),
        ];
    }

    $details = array_merge($details, reedcrm_pwa_list_get_event_details($row));

    // 0 is the status of every third party nobody ever qualified
    if ((int) $row->fk_stcomm !== 0) {
        $details[] = ['label' => $langs->transnoentities('ProspectStatus'), 'value' => $langs->transnoentities('StatusProspect' . ((int) $row->fk_stcomm))];
    }
    if (!empty($row->fk_prospectlevel)) {
        $details[] = ['label' => $langs->transnoentities('ProspectLevelShort'), 'value' => $langs->transnoentities($row->fk_prospectlevel)];
    }
    if (!empty($row->code_client)) {
        $details[] = ['label' => $langs->transnoentities('CustomerCode'), 'value' => $row->code_client];
    }
    $website = trim((string) $row->url);
    if ($website !== '') {
        $details[] = [
            'label'    => $langs->transnoentities('PwaListWebsite'),
            'value'    => rtrim(preg_replace('#^https?://(www\.)?#i', '', $website), '/'),
            'url'      => preg_match('#^https?://#i', $website) ? $website : 'https://' . $website,
            'external' => true,
        ];
    }

    return $details;
}

/**
 * Run the query of a page of a list.
 *
 * @param  DoliDB               $db  Database handler
 * @param  string               $sql Query, rowid being one of its fields
 * @return array<int, stdClass>      Records by id, in the order of the query
 */
function reedcrm_pwa_list_fetch_rows(DoliDB $db, string $sql): array
{
    $rows  = [];
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return $rows;
    }
    while ($obj = $db->fetch_object($resql)) {
        $rows[(int) $obj->rowid] = $obj;
    }
    $db->free($resql);

    return $rows;
}
