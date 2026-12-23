<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    lib/reedcrm.lib.php
 * \ingroup reedcrm
 * \brief   Library files with common functions for ReedCRM
 */

/**
 * Prepare admin pages header
 *
 * @return array
 */
function reedcrm_admin_prepare_head(): array
{
    // Global variables definitions
    global $conf, $langs;

    // Load translation files required by the page
    saturne_load_langs(['products', 'sendings']);

    // Initialize values: the Modules tab first, missing with a Saturne older than it. The tabs of the features turned off
    // there are removed by Saturne (completeTabsHead)
    $head = function_exists('saturne_feature_admin_head') ? saturne_feature_admin_head('ReedCRM') : [];
    $h    = count($head);

    $head[$h][0] = dol_buildpath('/reedcrm/admin/setup.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-cog pictofixedwidth"></i>' . $langs->trans('ModuleSettings') : '<i class="fas fa-cog"></i>';
    $head[$h][2] = 'settings';
    $h++;

    // The settings of the App, its QR code included: the generic App page of Saturne (admin/pwa.php) only repeated them
    $head[$h][0] = dol_buildpath('/reedcrm/admin/App-ReedCRM.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-mobile pictofixedwidth"></i>' . $langs->trans('App-ReedCRM') : '<i class="fas fa-mobile"></i>';
    $head[$h][2] = 'pwa_reedcrm';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/call_notifications.php', 1) . '?module_name=ReedCRM';
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-bell pictofixedwidth"></i>' . $langs->trans('CallNotifications') : '<i class="fas fa-bell"></i>';
    $head[$h][2] = 'notifications';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/call_list.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-list pictofixedwidth"></i>' . $langs->trans('CallList') : '<i class="fas fa-list"></i>';
    $head[$h][2] = 'call_list';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/newsletter.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-envelope-open-text pictofixedwidth"></i>' . $langs->trans('Newsletters') : '<i class="fas fa-envelope-open-text"></i>';
    $head[$h][2] = 'newsletter';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/product.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-cube pictofixedwidth"></i>' . $langs->trans('Product') : '<i class="fas fa-cube"></i>';
    $head[$h][2] = 'product';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/propal.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-file-contract pictofixedwidth"></i>' . 'Propositions' : '<i class="fas fa-file-contract"></i>';
    $head[$h][2] = 'propal';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/pocket.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-microphone pictofixedwidth"></i>' . $langs->trans('Pocket') : '<i class="fas fa-microphone"></i>';
    $head[$h][2] = 'pocket';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/sales_goals.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-bullseye pictofixedwidth"></i>' . $langs->trans('SalesGoals') : '<i class="fas fa-bullseye"></i>';
    $head[$h][2] = 'sales_goals';
    $h++;

    $head[$h][0] = dol_buildpath('/reedcrm/admin/ticket.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-ticket-alt pictofixedwidth"></i>' . $langs->trans('Ticket') : '<i class="fas fa-ticket-alt"></i>';
    $head[$h][2] = 'ticket';
    $h++;

    $head[$h][0] = dol_buildpath('/saturne/admin/about.php', 1) . '?module_name=ReedCRM';
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fab fa-readme pictofixedwidth"></i>' . $langs->trans('About') : '<i class="fab fa-readme"></i>';
    $head[$h][2] = 'about';
    $h++;

    complete_head_from_modules($conf, $langs, null, $head, $h, 'reedcrm@reedcrm');

    complete_head_from_modules($conf, $langs, null, $head, $h, 'reedcrm@reedcrm', 'remove');

    // One tab per group (#1402); the app joins the settings and about tabs in the group that Saturne gives every module
    return saturne_admin_head_set_groups($head, [
        'settings' => [
            'tabs' => ['settings', 'pwa_reedcrm', 'about'],
        ],
        'calls' => [
            'label' => $langs->trans('TabGroupCalls'),
            'picto' => 'fas fa-phone',
            'tabs'  => ['call_list', 'notifications', 'pocket'],
        ],
        'communication' => [
            'label' => $langs->trans('TabGroupCommunication'),
            'picto' => 'fas fa-envelope-open-text',
            'tabs'  => ['newsletter', 'ticket'],
        ],
        'sales' => [
            'label' => $langs->trans('TabGroupSales'),
            'picto' => 'fas fa-chart-line',
            'tabs'  => ['propal', 'product', 'sales_goals'],
        ],
    ]);
}

/**
 * Statuses that make a document of a chain step cancelled or refused, per step.
 * Proposal not signed = 3, sales order cancelled = -1, invoice abandoned = 3. Supplier pieces deferred to v2.
 *
 * @return array<string,int[]> [step key => cancelled statuses]
 */
function reedcrm_chain_cancelled_statuses(): array
{
    return ['propal' => [3], 'commande' => [-1], 'facture' => [3]];
}

/**
 * Statuses of the accepted documents of a step, per step: proposal signed = 2 or billed = 4.
 *
 * @return array<string,int[]> [step key => accepted statuses]
 */
function reedcrm_chain_accepted_statuses(): array
{
    return ['propal' => [2, 4]];
}

/**
 * Steps whose documents get a total in the documents panel of the chain bar: orders, invoices and payments.
 * Proposals are alternatives or renewals of one another, so their amounts are never added up.
 *
 * @return string[] Step keys
 */
function reedcrm_chain_totalled_steps(): array
{
    return ['commande', 'facture', 'payment'];
}

/**
 * Build the entry of one chain step from all the documents of its type.
 * The step stands for its latest live document (for a proposal, the latest signed or billed one first; a
 * credit note only when the step has no other live invoice), or for its latest document when every one is
 * cancelled; 'documents' keeps them all, oldest first.
 *
 * @param  string $key       Step key (propal, commande, facture...)
 * @param  array  $documents Documents of the step, oldest first: ['ref','amount','status','url'(,'credit_note')]
 * @return array             ['ref','amount','status','url','documents' => [['ref','amount','status','url','cancelled'], ...]]
 */
function reedcrm_chain_step_entry(string $key, array $documents): array
{
    $cancelledStatuses = reedcrm_chain_cancelled_statuses()[$key] ?? [];
    $preferredStatuses = reedcrm_chain_accepted_statuses()[$key] ?? [];

    $latest = null;
    $latestLive = null;
    $latestLiveMain = null;
    $latestPreferred = null;
    foreach ($documents as $index => $document) {
        $status = isset($document['status']) ? (int) $document['status'] : null;
        $documents[$index]['cancelled'] = $status !== null && in_array($status, $cancelledStatuses, true);

        $latest = $index;
        if (!$documents[$index]['cancelled']) {
            $latestLive = $index;
            if (empty($document['credit_note'])) {
                $latestLiveMain = $index;
            }
        }
        if ($status !== null && in_array($status, $preferredStatuses, true)) {
            $latestPreferred = $index;
        }
    }

    $representative = $documents[$latestPreferred ?? $latestLiveMain ?? $latestLive ?? $latest] ?? ['ref' => null, 'amount' => null, 'status' => null, 'url' => ''];
    unset($representative['cancelled']);
    $representative['documents'] = array_values($documents);

    return $representative;
}

/**
 * Total of the live documents of a step, shown in its documents panel only: the amount check of
 * reedcrm_compute_opportunity_chain() keeps the document the step stands for, since a project often carries
 * one invoice a year for the same proposal and a sum would then raise a false mismatch.
 *
 * @param  string     $key  Step key
 * @param  array|null $step Step entry of reedcrm_get_pwa_projects_documents()
 * @return array{total:float|null,count:int} Total of the live documents with an amount, and their number
 */
function reedcrm_chain_step_total(string $key, ?array $step): array
{
    $total = null;
    $count = 0;
    if (!empty($step['documents']) && in_array($key, reedcrm_chain_totalled_steps(), true)) {
        foreach ($step['documents'] as $document) {
            if (empty($document['cancelled']) && isset($document['amount'])) {
                $total = (float) $total + (float) $document['amount'];
                $count++;
            }
        }
    }

    return ['total' => $total, 'count' => $count];
}

/**
 * Condition keeping the projects the user may read, for the customsql filter of saturne_fetch_all_object_type()
 * (alias t). Same rule as the project list of Dolibarr: without "Read all projects", the public projects and those
 * the user is a contact of.
 *
 * @param  User   $user User
 * @return string       SQL condition, empty when the user reads all projects
 */
function reedcrm_get_readable_projects_sql(User $user): string
{
    global $db;

    if ($user->hasRight('projet', 'all', 'lire')) {
        return '';
    }

    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
    $project = new Project($db);

    return 't.rowid IN (' . $db->sanitize($project->getProjectsAuthorizedForUser($user, 0, 1)) . ')';
}

/**
 * Extrafields of the project shown by the quick opportunity creation of the App, in their order: those of ReedCRM
 * (contact of the opportunity) and the phone. The GravityForm link is filled in by the incoming form, never typed.
 *
 * @param  ExtraFields $extraFields Extrafields, those of the project loaded
 * @return string[]                 Keys of the extrafields
 */
function reedcrm_pwa_quickcreation_extrafields(ExtraFields $extraFields): array
{
    $positions = $extraFields->attributes['projet']['pos'] ?? [];
    asort($positions);

    $keys = [];
    foreach (array_keys($positions) as $key) {
        if ((strpos($key, 'reedcrm') !== false || $key == 'projectphone') && $key != 'reedcrm_gravityform') {
            $keys[] = (string) $key;
        }
    }

    return $keys;
}

/**
 * Fields of the quick opportunity creation of the App that its settings show, hide or make required. The probability
 * is always shown, at 0 % it may close the project.
 *
 * @param  ExtraFields $extraFields Extrafields, those of the project loaded
 * @return array<string,string>     Label of each field by its code, in the order of the form
 */
function reedcrm_pwa_quickcreation_fields(ExtraFields $extraFields): array
{
    global $langs;

    $langs->loadLangs(['commercial', 'projects']);

    $fields = [
        'TITLE'       => $langs->transnoentities('ProjectLabel'),
        'DESCRIPTION' => $langs->transnoentities('Description'),
        'THIRDPARTY'  => $langs->transnoentities('ThirdParty'),
    ];
    foreach (reedcrm_pwa_quickcreation_extrafields($extraFields) as $key) {
        $fields[strtoupper($key)] = $langs->transnoentities($extraFields->attributes['projet']['label'][$key]);
    }
    if (getDolGlobalString('PROJECT_USE_OPPORTUNITIES')) {
        $fields['AMOUNT']        = $langs->transnoentities('OpportunityAmount');
        $fields['SIGNATUREDATE'] = $langs->transnoentities('ExpectedSignatureDate');
    }
    $fields['SALESREP'] = $langs->transnoentities('SalesRepresentative');
    if (isModEnabled('categorie')) {
        $fields['CATEGORIES'] = $langs->transnoentities('Categories');
    }

    return $fields;
}

/**
 * Fields of the quick opportunity creation of the App hidden until shown in its settings: the label of the project, a
 * lead is typed quicker without it and its reference names it. The other fields are shown until hidden.
 *
 * @return string[] Codes of the fields, see reedcrm_pwa_quickcreation_fields()
 */
function reedcrm_pwa_quickcreation_hidden_by_default(): array
{
    return ['TITLE'];
}

/**
 * Whether a field of the quick opportunity creation of the App is shown, as set in its settings.
 *
 * @param  string $field Code of the field, see reedcrm_pwa_quickcreation_fields()
 * @return bool          True when the field is shown
 */
function reedcrm_pwa_quickcreation_field_visible(string $field): bool
{
    // Stored as "visible" for a field hidden by default, as "hidden" for the others: no constant to create at the activation
    if (in_array($field, reedcrm_pwa_quickcreation_hidden_by_default(), true)) {
        return getDolGlobalInt('REEDCRM_PWA_QUICKCREATION_' . $field . '_VISIBLE') > 0;
    }

    return !getDolGlobalInt('REEDCRM_PWA_QUICKCREATION_' . $field . '_HIDDEN');
}

/**
 * Whether a field of the quick opportunity creation of the App must be filled in. A hidden field never is.
 *
 * @param  string $field Code of the field, see reedcrm_pwa_quickcreation_fields()
 * @return bool          True when the field is required
 */
function reedcrm_pwa_quickcreation_field_required(string $field): bool
{
    return reedcrm_pwa_quickcreation_field_visible($field) && getDolGlobalInt('REEDCRM_PWA_QUICKCREATION_' . $field . '_REQUIRED') > 0;
}

/**
 * Bulk fetch the documents of a list of project IDs, one query per document type.
 *
 * @param array $projectIds Array of project IDs
 * @return array Multi-dimensional array: [project_id][doc_type] => ['ref', 'amount', 'status', 'url', 'documents' => [...]]
 *               (see reedcrm_chain_step_entry()); 'montant' has no 'documents'; [project_id]['totals'] => ['invoiced', 'paid']
 */
function reedcrm_get_pwa_projects_documents(array $projectIds): array
{
    global $db, $conf;

    $results = [];
    if (empty($projectIds)) {
        return $results;
    }

    $idListStr = implode(',', array_map('intval', $projectIds));

    // Initialize defaults for all project IDs
    foreach ($projectIds as $id) {
        $results[$id] = [
            'montant' => null,
            'propal' => null,
            'commande' => null,
            'commande_fourn' => null,
            'reception' => null,
            'facture_fourn' => null,
            'expedition' => null,
            'facture' => null,
            'payment' => null,
        ];
    }

    // 1. Montant (Opportunity)
    if (!empty($conf->global->REEDCRM_PWA_SHOW_OPP_AMOUNT)) {
        $sql = "SELECT rowid as fk_projet, ref, opp_amount as total_ht FROM " . MAIN_DB_PREFIX . "projet WHERE rowid IN (" . $idListStr . ")";
        $res = $db->query($sql);
        if ($res) {
            while ($row = $db->fetch_object($res)) {
                $results[$row->fk_projet]['montant'] = [
                    'ref' => $row->ref,
                    'amount' => (float)$row->total_ht,
                    'status' => null,
                    'url' => DOL_URL_ROOT . '/projet/card.php?id=' . $row->fk_projet
                ];
            }
        }
    }

    // Helper closure to query simple tables: every document of the projects, oldest first, in one query
    $querySimpleTable = function ($constantName, $tableName, $key, $urlPath, $hasAmount = true, $hasCreditNotes = false) use ($db, $idListStr, &$results) {
        global $conf;
        if (empty($conf->global->$constantName)) {
            return;
        }

        $sql = "SELECT t.fk_projet, t.rowid, t.ref, t.fk_statut AS status" . ($hasAmount ? ", t.total_ht" : "") . ($hasCreditNotes ? ", t.type" : "") . "
                FROM " . MAIN_DB_PREFIX . $tableName . " t
                WHERE t.fk_projet IN (" . $idListStr . ")
                ORDER BY t.fk_projet, t.rowid";

        $res = $db->query($sql);
        if ($res) {
            $documents = [];
            while ($row = $db->fetch_object($res)) {
                $documents[$row->fk_projet][] = [
                    'ref' => $row->ref,
                    'amount' => $hasAmount ? (float)$row->total_ht : null,
                    'status' => isset($row->status) ? (int) $row->status : null,
                    'url' => DOL_URL_ROOT . $urlPath . $row->rowid,
                    'credit_note' => $hasCreditNotes && (int) $row->type === 2, // Facture::TYPE_CREDIT_NOTE, class not loaded on every page
                ];
            }
            foreach ($documents as $projectId => $projectDocuments) {
                $results[$projectId][$key] = reedcrm_chain_step_entry($key, $projectDocuments);
            }
        }
    };

    // 2. Propal
    $querySimpleTable('REEDCRM_PWA_SHOW_PROPAL', 'propal', 'propal', '/comm/propal/card.php?id=');

    // 3. Commande
    $querySimpleTable('REEDCRM_PWA_SHOW_COMMANDE', 'commande', 'commande', '/commande/card.php?id=');

    // 4. Commande fournisseur
    $querySimpleTable('REEDCRM_PWA_SHOW_COMMANDE_FOURN', 'commande_fournisseur', 'commande_fourn', '/fourn/commande/card.php?id=');

    // 5. Reception
    $querySimpleTable('REEDCRM_PWA_SHOW_RECEPTION', 'reception', 'reception', '/reception/card.php?id=', false);

    // 6. Facture fournisseur
    $querySimpleTable('REEDCRM_PWA_SHOW_FACTURE_FOURN', 'facture_fourn', 'facture_fourn', '/fourn/facture/card.php?id=', true, true);

    // 7. Expedition
    $querySimpleTable('REEDCRM_PWA_SHOW_EXPEDITION', 'expedition', 'expedition', '/expedition/card.php?id=', false);

    // 8. Facture
    $querySimpleTable('REEDCRM_PWA_SHOW_FACTURE', 'facture', 'facture', '/compta/facture/card.php?id=', true, true);

    // 9. Payment (transitively linked via payments on invoices): every payment, with the part paid on the invoices of the project
    if (!empty($conf->global->REEDCRM_PWA_SHOW_PAYMENT)) {
        $sql = "SELECT f.fk_projet, p.rowid, p.ref, SUM(pf.amount) AS amount
                FROM " . MAIN_DB_PREFIX . "paiement p
                JOIN " . MAIN_DB_PREFIX . "paiement_facture pf ON pf.fk_paiement = p.rowid
                JOIN " . MAIN_DB_PREFIX . "facture f ON f.rowid = pf.fk_facture
                WHERE f.fk_projet IN (" . $idListStr . ")
                GROUP BY f.fk_projet, p.rowid, p.ref
                ORDER BY f.fk_projet, p.rowid";

        $res = $db->query($sql);
        if ($res) {
            $documents = [];
            while ($row = $db->fetch_object($res)) {
                $documents[$row->fk_projet][] = [
                    'ref' => $row->ref,
                    'amount' => (float)$row->amount,
                    'status' => null,
                    'url' => DOL_URL_ROOT . '/compta/paiement/card.php?id=' . $row->rowid
                ];
            }
            foreach ($documents as $projectId => $projectDocuments) {
                $results[$projectId]['payment'] = reedcrm_chain_step_entry('payment', $projectDocuments);
            }
        }
    }

    // Project-level totals for the "encaissement incomplet" rule — only needed for the invoice/payment pieces
    if (!empty($conf->global->REEDCRM_PWA_SHOW_FACTURE) || !empty($conf->global->REEDCRM_PWA_SHOW_PAYMENT)) {
        $sqlInv = "SELECT fk_projet, SUM(total_ttc) AS invoiced FROM " . MAIN_DB_PREFIX . "facture"
            . " WHERE fk_projet IN (" . $idListStr . ") AND fk_statut IN (1, 2) GROUP BY fk_projet";
        $resInv = $db->query($sqlInv);
        if ($resInv) {
            while ($row = $db->fetch_object($resInv)) {
                $results[$row->fk_projet]['totals']['invoiced'] = (float) $row->invoiced;
            }
        }
        $sqlPaid = "SELECT f.fk_projet, SUM(pf.amount) AS paid FROM " . MAIN_DB_PREFIX . "paiement_facture pf"
            . " JOIN " . MAIN_DB_PREFIX . "facture f ON f.rowid = pf.fk_facture"
            . " WHERE f.fk_projet IN (" . $idListStr . ") GROUP BY f.fk_projet";
        $resPaid = $db->query($sqlPaid);
        if ($resPaid) {
            while ($row = $db->fetch_object($resPaid)) {
                $results[$row->fk_projet]['totals']['paid'] = (float) $row->paid;
            }
        }
    }

    return $results;
}

/**
 * Compute, per piece, the chain state (done/current/todo) and the inconsistencies for one opportunity.
 * Pure function: everything is derived from the documents array of reedcrm_get_pwa_projects_documents().
 *
 * @param  array $docs One project entry: [ key => ['ref','amount','status','url','documents'] | null, 'totals' => ['invoiced','paid'] ]
 * @return array<string,array{state:string,issues:array<array{level:string,msg:string}>}>
 */
function reedcrm_compute_opportunity_chain(array $docs): array
{
    global $langs;

    // Full display order (matches the admin pieces order)
    $order = ['montant', 'propal', 'commande', 'commande_fourn', 'reception', 'facture_fourn', 'expedition', 'facture', 'payment'];

    $present = [];
    foreach ($order as $key) {
        $present[$key] = !empty($docs[$key]) && !empty($docs[$key]['ref']);
    }

    // Current = last present piece in the display order
    $current = '';
    foreach ($order as $key) {
        if ($present[$key]) {
            $current = $key;
        }
    }

    $chain = [];
    foreach ($order as $key) {
        $state = !$present[$key] ? 'todo' : ($key === $current ? 'current' : 'done');
        $chain[$key] = ['state' => $state, 'issues' => []];
    }

    $addIssue = function ($key, $level, $msg) use (&$chain) {
        if (isset($chain[$key])) {
            $chain[$key]['issues'][] = ['level' => $level, 'msg' => $msg];
        }
    };

    // Reference amount: opportunity amount, fallback to the proposal amount (the latest accepted one, see reedcrm_chain_step_entry())
    $ref = null;
    if (!empty($docs['montant']['amount'])) {
        $ref = (float) $docs['montant']['amount'];
    } elseif (!empty($docs['propal']['amount'])) {
        $ref = (float) $docs['propal']['amount'];
    }
    $tolerance = (float) getDolGlobalString('REEDCRM_PWA_AMOUNT_TOLERANCE', '0.01');

    // 1. Montant divergent (warn) — customer-side amount pieces vs the reference amount
    // Each step is checked on the document it stands for: its latest live one, the latest accepted proposal first.
    if ($ref !== null && $ref > 0) {
        // When montant is absent, propal becomes the reference, so the propal check below is a harmless no-op.
        foreach (['propal', 'commande', 'facture'] as $key) {
            if ($present[$key] && isset($docs[$key]['amount']) && abs((float) $docs[$key]['amount'] - $ref) > $tolerance) {
                $addIssue($key, 'warn', $langs->trans('PwaIssueAmountMismatch', price($docs[$key]['amount']), price($ref)));
            }
        }
    }

    // 2. Document annulé/refusé (warn) — the step stands for its latest live document, so its status is
    // a cancelled one only when every document of the step is cancelled or refused
    foreach (reedcrm_chain_cancelled_statuses() as $key => $badStatuses) {
        if ($present[$key] && isset($docs[$key]['status']) && in_array((int) $docs[$key]['status'], $badStatuses, true)) {
            $addIssue($key, 'warn', $langs->trans('PwaIssueCancelled'));
        }
    }

    // 3. Étape manquante (err) — a downstream customer piece exists without its upstream
    $requires = ['facture' => 'commande', 'expedition' => 'commande', 'payment' => 'facture'];
    foreach ($requires as $downstream => $upstream) {
        if ($present[$downstream] && !$present[$upstream]) {
            $addIssue($upstream, 'err', $langs->trans('PwaIssueMissingStep', $langs->trans('PwaPieceLabel_' . $downstream)));
        }
    }

    // 4. Encaissement incomplet (err) — paid total below invoiced total
    $invoiced = (float) ($docs['totals']['invoiced'] ?? 0);
    $paid = (float) ($docs['totals']['paid'] ?? 0);
    if ($invoiced > 0 && $paid + $tolerance < $invoiced) {
        $addIssue('payment', 'err', $langs->trans('PwaIssuePaymentIncomplete', price($paid), price($invoiced)));
    }

    return $chain;
}

/**
 * Return the <style> and <script> blocks of the opportunity chain bar, once per request only.
 * Shared by the PWA opportunities list, the project Overview hook and procard.php, which do not all load
 * the reedcrm.min.js bundle: the script that opens the documents panel of a step stays inline.
 *
 * @return string The <style> and <script> blocks on the first call, '' afterwards.
 */
function reedcrm_chain_bar_assets(): string
{
    static $emitted = false;
    if ($emitted) {
        return '';
    }
    $emitted = true;

    return '<style>
    .pwa-doc-bar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; background: #f6faf8; padding: 8px 10px; border-radius: 8px; border: 1px solid #dde8e5; margin-top: 10px; width: 100%; box-sizing: border-box; }
    .pwa-doc-item { position: relative; display: inline-flex; align-items: center; gap: 6px; font-size: 0.85em; background: #fff; padding: 4px 10px; border-radius: 6px; border: 1px solid #c2d3d0; color: #325054; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
    .pwa-doc-item.na { border-style: dashed; color: #8aa0a2; background: #fbfdfc; box-shadow: none; }
    .pwa-doc-item a { color: #014751; font-weight: 600; text-decoration: none; border-bottom: 1px dashed #c2d3d0; }
    .pwa-doc-item a:hover { color: #014751; }
    .pwa-doc-item.is-done { background:#e6f9ef; border-color:#94ecbe; color:#0f6b4c; }
    .pwa-doc-item.is-current { background:#f1f9f5; border-color:#014751; box-shadow:0 0 0 2px rgba(1, 71, 81,.25); color:#014751; }
    .pwa-doc-item.is-todo { background:#f8fbfa; border-style:dashed; color:#8aa0a2; box-shadow:none; }
    .pwa-doc-item.has-warn { border-color:#dfb32f !important; box-shadow:0 0 0 2px rgba(232,146,59,.25); }
    .pwa-doc-item.has-err { border-color:#d34a4a !important; box-shadow:0 0 0 2px rgba(211,74,74,.25); }
    .pwa-doc-badge { position:absolute; top:-7px; right:-7px; width:16px; height:16px; border-radius:50%; color:#fff; font-size:10px; line-height:16px; text-align:center; background:#dfb32f; }
    .pwa-doc-badge.err { background:#d34a4a; }
    .pwa-doc-curtag { position:absolute; top:-8px; left:50%; transform:translateX(-50%); background:#014751; color:#fff; font-size:8px; padding:1px 6px; border-radius:8px; font-weight:700; white-space:nowrap; }
    .pwa-doc-bar.icons-only .pwa-doc-item { padding:0; width:34px; height:34px; justify-content:center; }
    .pwa-doc-bar.icons-only .pwa-doc-label, .pwa-doc-bar.icons-only .pwa-doc-item > span:not(.pwa-doc-badge):not(.pwa-doc-count), .pwa-doc-bar.icons-only .pwa-doc-item > a { display:none; }
    .pwa-doc-label { font-weight: 500; color: #4d6468; }
    .pwa-doc-item.has-docs { cursor:pointer; }
    .pwa-doc-count { position:absolute; bottom:-7px; right:-7px; min-width:16px; height:16px; padding:0 4px; box-sizing:border-box; border-radius:8px; background:#325054; color:#fff; font-size:10px; line-height:16px; text-align:center; font-weight:700; }
    .pwa-doc-panel { display:none; position:absolute; top:calc(100% + 6px); left:0; z-index:50; min-width:240px; max-width:calc(100vw - 24px); background:#fff; border:1px solid #c2d3d0; border-radius:8px; box-shadow:0 6px 18px rgba(1, 42, 48,.15); padding:6px 0; color:#1f3d42; font-size:1em; font-weight:400; text-align:left; cursor:default; }
    .pwa-doc-item.is-open .pwa-doc-panel { display:block; }
    .pwa-doc-panel-title { padding:2px 10px 6px; margin-bottom:4px; border-bottom:1px solid #dde8e5; font-weight:600; color:#4d6468; white-space:nowrap; }
    .pwa-doc-panel-row, .pwa-doc-panel-total { display:flex; align-items:baseline; gap:10px; padding:3px 10px; white-space:nowrap; }
    .pwa-doc-panel-amount { margin-left:auto; font-variant-numeric:tabular-nums; }
    .pwa-doc-panel-status { color:#4d6468; font-size:.9em; }
    .pwa-doc-panel-row.is-cancelled, .pwa-doc-panel-row.is-cancelled a, .pwa-doc-panel-row.is-cancelled .pwa-doc-panel-status { color:#8aa0a2; text-decoration:line-through; }
    .pwa-doc-panel-total { margin-top:4px; padding-top:5px; border-top:1px solid #dde8e5; font-weight:600; }
</style>
<script>
(function () {
    if (window.reedcrmChainBarPanel) {
        return;
    }
    window.reedcrmChainBarPanel = true;

    // Horizontal bounds left visible by the viewport and by every ancestor that clips its overflow (.page-content of the PWA)
    function visibleBounds(element) {
        var bounds = { left: 0, right: document.documentElement.clientWidth };
        for (var parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
            if (getComputedStyle(parent).overflowX !== "visible") {
                var rect = parent.getBoundingClientRect();
                bounds.left = Math.max(bounds.left, rect.left);
                bounds.right = Math.min(bounds.right, rect.right);
            }
        }
        return bounds;
    }

    // Open under the step, shifted sideways (and narrowed if need be) to stay whole inside the visible bounds
    function placePanel(item, panel) {
        var bounds = visibleBounds(item);
        var available = Math.max(160, bounds.right - bounds.left - 8);
        panel.style.left = "";
        panel.style.maxWidth = available + "px";
        panel.style.minWidth = Math.min(240, available) + "px";
        var rect = panel.getBoundingClientRect();
        var shift = 0;
        if (rect.right > bounds.right - 4) {
            shift = bounds.right - 4 - rect.right;
        }
        if (rect.left + shift < bounds.left + 4) {
            shift = bounds.left + 4 - rect.left;
        }
        if (shift) {
            panel.style.left = shift + "px";
        }
        // The PWA lists scroll inside .page-content: bring a panel opened near its bottom fully into view
        panel.scrollIntoView({ block: "nearest", inline: "nearest" });
    }

    function closeAll(except) {
        document.querySelectorAll(".pwa-doc-item.is-open").forEach(function (item) {
            if (item !== except) {
                item.classList.remove("is-open");
                item.setAttribute("aria-expanded", "false");
            }
        });
    }

    // A click on a step with documents toggles its panel; its links still navigate, a click elsewhere closes it
    document.addEventListener("click", function (event) {
        var item = event.target.closest ? event.target.closest(".pwa-doc-item.has-docs") : null;
        if (!item) {
            closeAll(null);
            return;
        }
        if (event.target.closest("a") || event.target.closest(".pwa-doc-panel")) {
            return;
        }
        event.preventDefault();
        var open = !item.classList.contains("is-open");
        closeAll(item);
        item.classList.toggle("is-open", open);
        item.setAttribute("aria-expanded", open ? "true" : "false");
        var panel = item.querySelector(".pwa-doc-panel");
        if (open && panel) {
            placePanel(item, panel);
        }
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeAll(null);
        } else if ((event.key === "Enter" || event.key === " ") && event.target.classList && event.target.classList.contains("has-docs")) {
            event.preventDefault();
            event.target.click();
        }
    });
})();
</script>';
}
