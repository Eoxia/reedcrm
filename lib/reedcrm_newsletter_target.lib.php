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
 * \file    lib/reedcrm_newsletter_target.lib.php
 * \ingroup reedcrm
 * \brief   Sources of the recipients added to a newsletter by hand, as the selectors of the emailings of Dolibarr:
 *          contacts, third parties, projects, invoices, recurring invoice templates, a call list, addresses typed,
 *          a file
 *
 * Every source gives rows [email, firstname, lastname, fk_contact, fk_soc, fk_project], and source_id for the invoices
 * and the templates, within the third parties the user may open. ReedcrmNewsletter::addListedRecipients() checks the addresses and stores them
 */

require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once __DIR__ . '/reedcrm_newsletter.lib.php';

/**
 * Ids of some tags and of all their sub-tags: "Customers" holds the third parties tagged "Customers / VIP"
 *
 * @param  DoliDB $db           Database handler
 * @param  string $categoryType Categorie::TYPE_CONTACT, Categorie::TYPE_CUSTOMER…
 * @param  int[]  $tagIds       Tags chosen
 * @return int[]
 */
function reedcrm_newsletter_target_tags_with_descendants(DoliDB $db, string $categoryType, array $tagIds): array
{
    $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds))));
    if (empty($tagIds)) {
        return [];
    }

    $category = new Categorie($db);
    $typeId   = $category->MAP_ID[$categoryType] ?? -1;

    $children = [];
    $resql    = $db->query('SELECT rowid, fk_parent FROM ' . MAIN_DB_PREFIX . 'categorie WHERE type = ' . ((int) $typeId) . ' AND entity IN (' . getEntity('category') . ')');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $children[(int) $obj->fk_parent][] = (int) $obj->rowid;
        }
        $db->free($resql);
    }

    $result = [];
    $queue  = $tagIds;
    while (!empty($queue)) {
        $tagId = array_shift($queue);
        if (isset($result[$tagId])) {
            continue;
        }
        $result[$tagId] = $tagId;
        foreach ($children[$tagId] ?? [] as $childId) {
            $queue[] = $childId;
        }
    }

    return array_values($result);
}

/**
 * First valid address of a field: a third party may hold several in its email field
 *
 * @param  string $value Field
 * @return string        '' when there is none
 */
function reedcrm_newsletter_target_first_email(string $value): string
{
    foreach (preg_split('/[\s,;]+/', $value) as $candidate) {
        if (isValidEmail($candidate)) {
            return $candidate;
        }
    }

    return '';
}

/**
 * Condition "the address did not unsubscribe", as the selectors of the emailings of Dolibarr count their emails
 *
 * @param  string $column Column of the email
 * @return string         " AND …"
 */
function reedcrm_newsletter_target_not_unsubscribed_sql(string $column): string
{
    return ' AND NOT EXISTS (SELECT mu.rowid FROM ' . MAIN_DB_PREFIX . 'mailing_unsubscribe as mu WHERE LOWER(mu.email) = LOWER(' . $column . ') AND mu.entity IN (' . getEntity('mailing') . '))';
}

/**
 * Conditions every contact of the contacts source meets: active, with an email that did not unsubscribe, not a
 * private contact of another user, in the perimeter of the user. The tables are socpeople as sp and societe as s
 *
 * @param  User   $user User adding
 * @return string       SQL from WHERE
 */
function reedcrm_newsletter_target_contacts_base_sql(User $user): string
{
    $sql  = ' WHERE sp.entity IN (' . getEntity('contact') . ')';
    $sql .= ' AND sp.statut = 1';
    $sql .= " AND sp.email LIKE '%@%'";
    $sql .= reedcrm_newsletter_target_not_unsubscribed_sql('sp.email');
    $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
    $sql .= ReedcrmNewsletter::getPerimeterSql($user, 'sp.fk_soc');

    return $sql;
}

/**
 * Condition "the third party of the contact (or the third party) carries this tag or one of its sub-tags"
 *
 * @param  DoliDB $db           Database handler
 * @param  string $categoryType Categorie::TYPE_CUSTOMER or Categorie::TYPE_SUPPLIER
 * @param  int    $tagId        Tag chosen
 * @param  string $socIdColumn  Column of the third party
 * @return string               " AND …", '' when no tag is chosen
 */
function reedcrm_newsletter_target_thirdparty_tag_sql(DoliDB $db, string $categoryType, int $tagId, string $socIdColumn): string
{
    $tagIds = reedcrm_newsletter_target_tags_with_descendants($db, $categoryType, [$tagId]);
    if (empty($tagIds)) {
        return '';
    }
    $table = $categoryType === Categorie::TYPE_SUPPLIER ? 'categorie_fournisseur' : 'categorie_societe';

    return ' AND ' . $socIdColumn . ' IN (SELECT ct.fk_soc FROM ' . MAIN_DB_PREFIX . $table . ' as ct WHERE ct.fk_categorie IN (' . $db->sanitize(implode(',', $tagIds)) . '))';
}

/**
 * FROM and WHERE of the contacts source, with the filters of the selector "Contacts" of the emailings of Dolibarr
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @return string          SQL from FROM
 */
function reedcrm_newsletter_target_contacts_sql(DoliDB $db, User $user, array $filters): string
{
    $sql  = ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = sp.fk_soc';
    $sql .= reedcrm_newsletter_target_contacts_base_sql($user);

    if (($filters['jobposition'] ?? '') !== '') {
        $sql .= " AND sp.poste = '" . $db->escape($filters['jobposition']) . "'";
    }
    $contactTagIds = reedcrm_newsletter_target_tags_with_descendants($db, Categorie::TYPE_CONTACT, [(int) ($filters['category'] ?? 0)]);
    if (!empty($contactTagIds)) {
        $sql .= ' AND sp.rowid IN (SELECT cc.fk_socpeople FROM ' . MAIN_DB_PREFIX . 'categorie_contact as cc WHERE cc.fk_categorie IN (' . $db->sanitize(implode(',', $contactTagIds)) . '))';
    }

    // Nature of the third party: prospects (of a level), customers, suppliers. A prospect-customer is both
    $nature = (string) ($filters['nature'] ?? '');
    if ($nature === 'prospects' || strpos($nature, 'prospectslevel') === 0) {
        $sql .= ' AND s.client IN (2, 3)';
        if ($nature !== 'prospects') {
            $sql .= " AND s.fk_prospectlevel = '" . $db->escape(substr($nature, strlen('prospectslevel'))) . "'";
        }
    } elseif ($nature === 'customers') {
        $sql .= ' AND s.client IN (1, 3)';
    } elseif ($nature === 'suppliers') {
        $sql .= ' AND s.fournisseur = 1';
    }

    $sql .= reedcrm_newsletter_target_thirdparty_tag_sql($db, Categorie::TYPE_CUSTOMER, (int) ($filters['category_customer'] ?? 0), 'sp.fk_soc');
    $sql .= reedcrm_newsletter_target_thirdparty_tag_sql($db, Categorie::TYPE_SUPPLIER, (int) ($filters['category_supplier'] ?? 0), 'sp.fk_soc');

    if (($filters['lang'] ?? '') !== '') {
        $sql .= " AND sp.default_lang LIKE '" . $db->escape($filters['lang']) . "%'";
    }

    return $sql;
}

/**
 * FROM and WHERE of the third parties source, with the filters of the selector "Third parties" of the emailings of
 * Dolibarr: a tag (customer or supplier), prospect / customer, supplier, status. The third parties of the perimeter of
 * the user, with an email
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @return string          SQL from FROM
 */
function reedcrm_newsletter_target_thirdparties_sql(DoliDB $db, User $user, array $filters): string
{
    $sql  = ' FROM ' . MAIN_DB_PREFIX . 'societe as s';
    $sql .= ' WHERE s.entity IN (' . getEntity('societe') . ')';
    $sql .= " AND s.email LIKE '%@%'";
    $sql .= reedcrm_newsletter_target_not_unsubscribed_sql('s.email');

    // The tag is a customer or a supplier one, each in its own table. Another id gives nobody rather than everybody
    $tagId = (int) ($filters['category'] ?? 0);
    if ($tagId > 0) {
        $tagChoices = reedcrm_newsletter_target_thirdparty_tag_choices($db);
        if (isset($tagChoices[$tagId])) {
            $sql .= reedcrm_newsletter_target_thirdparty_tag_sql($db, $tagChoices[$tagId]['supplier'] ? Categorie::TYPE_SUPPLIER : Categorie::TYPE_CUSTOMER, $tagId, 's.rowid');
        } else {
            $sql .= ' AND 1 = 0';
        }
    }
    foreach (['client' => 's.client', 'supplier' => 's.fournisseur', 'status' => 's.status'] as $key => $column) {
        if ((int) ($filters[$key] ?? -1) >= 0) {
            $sql .= ' AND ' . $column . ' = ' . ((int) $filters[$key]);
        }
    }
    $sql .= ReedcrmNewsletter::getPerimeterSql($user, 's.rowid');

    return $sql;
}

/**
 * Choices of the filters of the contacts source, as the selector "Contacts" of the emailings of Dolibarr shows them:
 * each one with its number of emails, within the perimeter of the user
 *
 * @param  DoliDB    $db    Database handler
 * @param  User      $user  User adding
 * @param  Translate $langs Translations
 * @return array            [jobpositions => [position => nb], contact_tags, customer_tags, supplier_tags => [id => [label, nb]], prospect_levels => [code => label]]
 */
function reedcrm_newsletter_target_contact_filter_choices(DoliDB $db, User $user, Translate $langs): array
{
    $choices = ['jobpositions' => [], 'contact_tags' => [], 'customer_tags' => [], 'supplier_tags' => [], 'prospect_levels' => []];
    $from    = ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = sp.fk_soc';
    $where   = reedcrm_newsletter_target_contacts_base_sql($user);

    $resql = $db->query('SELECT sp.poste, COUNT(DISTINCT LOWER(sp.email)) as nb' . $from . $where . " AND sp.poste IS NOT NULL AND sp.poste <> '' GROUP BY sp.poste ORDER BY sp.poste");
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $choices['jobpositions'][(string) $obj->poste] = (int) $obj->nb;
        }
        $db->free($resql);
    }

    if (isModEnabled('categorie')) {
        $tagJoins = [
            'contact_tags'  => MAIN_DB_PREFIX . 'categorie_contact as ct ON ct.fk_socpeople = sp.rowid',
            'customer_tags' => MAIN_DB_PREFIX . 'categorie_societe as ct ON ct.fk_soc = sp.fk_soc',
            'supplier_tags' => MAIN_DB_PREFIX . 'categorie_fournisseur as ct ON ct.fk_soc = sp.fk_soc',
        ];
        foreach ($tagJoins as $key => $join) {
            $sql   = 'SELECT c.rowid, c.label, COUNT(DISTINCT LOWER(sp.email)) as nb' . $from;
            $sql  .= ' INNER JOIN ' . $join . ' INNER JOIN ' . MAIN_DB_PREFIX . 'categorie as c ON c.rowid = ct.fk_categorie';
            $sql  .= $where . ' GROUP BY c.rowid, c.label ORDER BY c.label';
            $resql = $db->query($sql);
            if ($resql) {
                while ($obj = $db->fetch_object($resql)) {
                    $choices[$key][(int) $obj->rowid] = ['label' => (string) $obj->label, 'nb' => (int) $obj->nb];
                }
                $db->free($resql);
            }
        }
    }

    $resql = $db->query('SELECT code, label FROM ' . MAIN_DB_PREFIX . 'c_prospectlevel WHERE active > 0 ORDER BY label');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $level = $langs->trans($obj->code);
            $choices['prospect_levels'][(string) $obj->code] = $level !== $obj->code ? $level : $langs->trans($obj->label);
        }
        $db->free($resql);
    }

    return $choices;
}

/**
 * Tags offered by the third parties source, as the selector "Third parties" of the emailings of Dolibarr: the customer
 * and the supplier tags, each with its kind
 *
 * @param  DoliDB $db Database handler
 * @return array      [id => [label, supplier => bool]]
 */
function reedcrm_newsletter_target_thirdparty_tag_choices(DoliDB $db): array
{
    $choices = [];
    if (!isModEnabled('categorie')) {
        return $choices;
    }

    $category = new Categorie($db);
    $types    = [(int) ($category->MAP_ID[Categorie::TYPE_SUPPLIER] ?? 1), (int) ($category->MAP_ID[Categorie::TYPE_CUSTOMER] ?? 2)];
    $resql    = $db->query('SELECT rowid, label, type FROM ' . MAIN_DB_PREFIX . 'categorie WHERE type IN (' . $db->sanitize(implode(',', $types)) . ') AND entity IN (' . getEntity('category') . ') ORDER BY label');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $choices[(int) $obj->rowid] = ['label' => (string) $obj->label, 'supplier' => (int) $obj->type === $types[0]];
        }
        $db->free($resql);
    }

    return $choices;
}

/**
 * Fields of the opportunity kept on the projects (ReedCRM extrafields): an administrator may have removed some
 *
 * @param  DoliDB $db Database handler
 * @return string[]   Among reedcrm_email, reedcrm_firstname, reedcrm_lastname; no reedcrm_email = no source
 */
function reedcrm_newsletter_target_project_fields(DoliDB $db): array
{
    static $fields = null;
    if ($fields === null) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
        $extrafields = new ExtraFields($db);
        $extrafields->fetch_name_optionals_label('projet');
        $fields = array_values(array_filter(['reedcrm_email', 'reedcrm_firstname', 'reedcrm_lastname'], function ($field) use ($extrafields) {
            return !empty($extrafields->attributes['projet']['type'][$field]);
        }));
    }

    return $fields;
}

/**
 * Whether the projects source can be offered: projects on, readable by the user, the email of the opportunity kept
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user User adding
 * @return bool
 */
function reedcrm_newsletter_target_projects_enabled(DoliDB $db, User $user): bool
{
    return isModEnabled('project') && $user->hasRight('projet', 'lire') && in_array('reedcrm_email', reedcrm_newsletter_target_project_fields($db), true);
}

/**
 * FROM and WHERE every project of the projects source meets: an email of the opportunity that did not unsubscribe, a
 * project the user may read (as the project list of Dolibarr) and a third party of his perimeter
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  User adding
 * @param  string $joins More joins, before the WHERE
 * @return string        SQL from FROM, tables projet as p and projet_extrafields as pe
 */
function reedcrm_newsletter_target_projects_base_sql(DoliDB $db, User $user, string $joins = ''): string
{
    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

    $sql  = ' FROM ' . MAIN_DB_PREFIX . 'projet as p';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields as pe ON pe.fk_object = p.rowid';
    $sql .= $joins;
    $sql .= ' WHERE p.entity IN (' . getEntity('project') . ')';
    $sql .= " AND pe.reedcrm_email LIKE '%@%'";
    $sql .= reedcrm_newsletter_target_not_unsubscribed_sql('pe.reedcrm_email');
    if (!$user->hasRight('projet', 'all', 'lire')) {
        $project = new Project($db);
        $sql    .= ' AND p.rowid IN (' . $db->sanitize($project->getProjectsAuthorizedForUser($user, 0, 1)) . ')';
    }
    $sql .= ReedcrmNewsletter::getPerimeterSql($user, 'p.fk_soc');

    return $sql;
}

/**
 * FROM and WHERE of the projects source with its filters: tag of the project, status of the opportunity, status of
 * the project
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @return string          SQL from FROM
 */
function reedcrm_newsletter_target_projects_sql(DoliDB $db, User $user, array $filters): string
{
    $sql = reedcrm_newsletter_target_projects_base_sql($db, $user);

    $tagIds = reedcrm_newsletter_target_tags_with_descendants($db, Categorie::TYPE_PROJECT, [(int) ($filters['category'] ?? 0)]);
    if (!empty($tagIds)) {
        $sql .= ' AND p.rowid IN (SELECT cp.fk_project FROM ' . MAIN_DB_PREFIX . 'categorie_project as cp WHERE cp.fk_categorie IN (' . $db->sanitize(implode(',', $tagIds)) . '))';
    }
    if ((int) ($filters['opp_status'] ?? -1) > 0) {
        $sql .= ' AND p.fk_opp_status = ' . ((int) $filters['opp_status']);
    }
    if ((int) ($filters['status'] ?? -1) >= 0) {
        $sql .= ' AND p.fk_statut = ' . ((int) $filters['status']);
    }

    return $sql;
}

/**
 * People of the projects source: the name, first name and email typed on each project. The project and its third
 * party go with them, the keys of the project are filled in the mail
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @param  int    $limit   Most rows read, 0 = all
 * @return array           Rows
 */
function reedcrm_newsletter_target_fetch_projects(DoliDB $db, User $user, array $filters, int $limit = 0): array
{
    $fields = reedcrm_newsletter_target_project_fields($db);
    if (!in_array('reedcrm_email', $fields, true)) {
        return [];
    }

    $sql  = 'SELECT p.rowid, p.fk_soc, pe.' . implode(', pe.', $fields);
    $sql .= reedcrm_newsletter_target_projects_sql($db, $user, $filters);
    $sql .= ' ORDER BY p.rowid DESC';
    $sql .= $limit > 0 ? $db->plimit($limit) : '';

    $rows  = [];
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $rows[] = [
                'email'      => trim((string) $obj->reedcrm_email),
                'firstname'  => (string) ($obj->reedcrm_firstname ?? ''),
                'lastname'   => (string) ($obj->reedcrm_lastname ?? ''),
                'fk_contact' => 0,
                'fk_soc'     => (int) $obj->fk_soc,
                'fk_project' => (int) $obj->rowid,
            ];
        }
        $db->free($resql);
    }

    return $rows;
}

/**
 * Choices of the filters of the projects source, each with its number of emails
 *
 * @param  DoliDB    $db    Database handler
 * @param  User      $user  User adding
 * @param  Translate $langs Translations
 * @return array            [project_tags => [id => [label, nb]], opp_statuses => [id => [label, nb]], statuses => [status => [label, nb]]]
 */
function reedcrm_newsletter_target_project_filter_choices(DoliDB $db, User $user, Translate $langs): array
{
    $choices = ['project_tags' => [], 'opp_statuses' => [], 'statuses' => []];

    if (isModEnabled('categorie')) {
        $sql   = 'SELECT c.rowid, c.label, COUNT(DISTINCT LOWER(pe.reedcrm_email)) as nb';
        $sql  .= reedcrm_newsletter_target_projects_base_sql($db, $user, ' INNER JOIN ' . MAIN_DB_PREFIX . 'categorie_project as cp ON cp.fk_project = p.rowid INNER JOIN ' . MAIN_DB_PREFIX . 'categorie as c ON c.rowid = cp.fk_categorie');
        $sql  .= ' GROUP BY c.rowid, c.label ORDER BY c.label';
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $choices['project_tags'][(int) $obj->rowid] = ['label' => (string) $obj->label, 'nb' => (int) $obj->nb];
            }
            $db->free($resql);
        }
    }

    // Statuses of the opportunities, in the order of the dictionary, named as Dolibarr names them
    $sql   = 'SELECT ls.rowid, ls.code, ls.label, COUNT(DISTINCT LOWER(pe.reedcrm_email)) as nb';
    $sql  .= reedcrm_newsletter_target_projects_base_sql($db, $user, ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_lead_status as ls ON ls.rowid = p.fk_opp_status');
    $sql  .= ' GROUP BY ls.rowid, ls.code, ls.label, ls.position ORDER BY ls.position, ls.rowid';
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $label = $langs->transnoentitiesnoconv('OppStatus' . $obj->code);
            $choices['opp_statuses'][(int) $obj->rowid] = ['label' => $label !== 'OppStatus' . $obj->code ? $label : (string) $obj->label, 'nb' => (int) $obj->nb];
        }
        $db->free($resql);
    }

    $statusLabels = [0 => 'Draft', 1 => 'Opened', 2 => 'Closed'];
    $resql        = $db->query('SELECT p.fk_statut, COUNT(DISTINCT LOWER(pe.reedcrm_email)) as nb' . reedcrm_newsletter_target_projects_base_sql($db, $user) . ' GROUP BY p.fk_statut ORDER BY p.fk_statut');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            if (isset($statusLabels[(int) $obj->fk_statut])) {
                $choices['statuses'][(int) $obj->fk_statut] = ['label' => $langs->transnoentitiesnoconv($statusLabels[(int) $obj->fk_statut]), 'nb' => (int) $obj->nb];
            }
        }
        $db->free($resql);
    }

    return $choices;
}

/**
 * Whether the invoices and the recurring invoice templates sources can be offered: invoices on, readable by the user
 *
 * @param  User $user User adding
 * @return bool
 */
function reedcrm_newsletter_target_invoices_enabled(User $user): bool
{
    return isModEnabled('invoice') && $user->hasRight('facture', 'lire');
}

/**
 * State of a recurring invoice template in SQL, as FactureRec::LibStatut() names it: disabled once suspended, else
 * active with a frequency and draft without one
 *
 * @return string SQL giving disabled, active or draft, the template being f
 */
function reedcrm_newsletter_target_template_state_sql(): string
{
    return "CASE WHEN f.suspended = 1 THEN 'disabled' WHEN f.frequency > 0 THEN 'active' ELSE 'draft' END";
}

/**
 * FROM and WHERE of the invoices source, or of the recurring invoice templates one, with its filters: product or
 * service, status and year of the invoices; title, product or service, frequency and state of the templates. A credit
 * note takes an invoice back, it is not one the client has
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  string $source  ReedcrmNewsletter::SOURCE_INVOICE or SOURCE_INVOICEREC
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @param  string $joins   More joins, before the WHERE
 * @return string          SQL from FROM, tables facture or facture_rec as f and societe as s
 */
function reedcrm_newsletter_target_invoices_sql(DoliDB $db, User $user, string $source, array $filters = [], string $joins = ''): string
{
    require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';

    $isTemplate = $source === ReedcrmNewsletter::SOURCE_INVOICEREC;

    $sql  = ' FROM ' . MAIN_DB_PREFIX . ($isTemplate ? 'facture_rec' : 'facture') . ' as f';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = f.fk_soc';
    $sql .= $joins;
    $sql .= ' WHERE f.entity IN (' . getEntity('invoice') . ')';
    $sql .= ReedcrmNewsletter::getPerimeterSql($user, 'f.fk_soc');

    if ((int) ($filters['product'] ?? 0) > 0) {
        $sql .= ' AND f.rowid IN (SELECT fp.fk_facture FROM ' . MAIN_DB_PREFIX . ($isTemplate ? 'facturedet_rec' : 'facturedet') . ' as fp WHERE fp.fk_product = ' . ((int) $filters['product']) . ')';
    }

    if ($isTemplate) {
        if (($filters['title'] ?? '') !== '') {
            $sql .= natural_search('f.titre', $filters['title']);
        }
        if (preg_match('/^(\d+)([a-z])$/', (string) ($filters['frequency'] ?? ''), $matches)) {
            $sql .= ' AND f.frequency = ' . ((int) $matches[1]) . " AND f.unit_frequency = '" . $db->escape($matches[2]) . "'";
        }
        if (($filters['state'] ?? '') !== '') {
            $sql .= ' AND ' . reedcrm_newsletter_target_template_state_sql() . " = '" . $db->escape($filters['state']) . "'";
        }
    } else {
        $sql .= ' AND f.type <> ' . Facture::TYPE_CREDIT_NOTE;
        if ((int) ($filters['status'] ?? -1) >= 0) {
            $sql .= ' AND f.fk_statut = ' . ((int) $filters['status']);
        }
        if ((int) ($filters['year'] ?? 0) > 0) {
            $year = sprintf('%04d', (int) $filters['year']);
            $sql .= " AND f.datef BETWEEN '" . $year . "-01-01' AND '" . $year . "-12-31'";
        }
    }

    return $sql;
}

/**
 * Choices of the filters of the invoices source, or of the recurring invoice templates one, each with its number of
 * clients
 *
 * @param  DoliDB    $db     Database handler
 * @param  User      $user   User adding
 * @param  string    $source ReedcrmNewsletter::SOURCE_INVOICE or SOURCE_INVOICEREC
 * @param  Translate $langs  Translations
 * @return array             Invoices: [products, statuses, years]; templates: [products, frequencies, states], each
 *                           one [value => [label, nb]]
 */
function reedcrm_newsletter_target_invoice_filter_choices(DoliDB $db, User $user, string $source, Translate $langs): array
{
    $isTemplate = $source === ReedcrmNewsletter::SOURCE_INVOICEREC;
    $choices    = ['products' => []];

    $joins  = ' INNER JOIN ' . MAIN_DB_PREFIX . ($isTemplate ? 'facturedet_rec' : 'facturedet') . ' as fd ON fd.fk_facture = f.rowid';
    $joins .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'product as p ON p.rowid = fd.fk_product';
    $sql    = 'SELECT p.rowid, p.ref, p.label, COUNT(DISTINCT f.fk_soc) as nb';
    $sql   .= reedcrm_newsletter_target_invoices_sql($db, $user, $source, [], $joins);
    $sql   .= ' GROUP BY p.rowid, p.ref, p.label ORDER BY p.ref';
    $resql  = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $choices['products'][(int) $obj->rowid] = ['label' => $obj->ref . ' - ' . dol_trunc((string) $obj->label, 60), 'nb' => (int) $obj->nb];
        }
        $db->free($resql);
    }

    // Clients of each value of a column, the values without a label left out
    $countBy = function (string $column, callable $getLabel) use ($db, $user, $source): array {
        $options = [];
        $resql   = $db->query('SELECT ' . $column . ' as value, COUNT(DISTINCT f.fk_soc) as nb' . reedcrm_newsletter_target_invoices_sql($db, $user, $source) . ' GROUP BY ' . $column . ' ORDER BY ' . $column);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $label = $getLabel((string) $obj->value);
                if ($label !== '') {
                    $options[(string) $obj->value] = ['label' => $label, 'nb' => (int) $obj->nb];
                }
            }
            $db->free($resql);
        }

        return $options;
    };

    if ($isTemplate) {
        $stateLabels            = ['active' => 'Active', 'draft' => 'Draft', 'disabled' => 'Disabled'];
        $choices['frequencies'] = $countBy('CONCAT(f.frequency, f.unit_frequency)', function (string $value) use ($langs): string {
            return preg_match('/^([1-9]\d*)([a-z])$/', $value, $matches) ? reedcrm_newsletter_frequency_text((int) $matches[1], $matches[2], $langs) : '';
        });
        $choices['states']      = $countBy(reedcrm_newsletter_target_template_state_sql(), function (string $value) use ($langs, $stateLabels): string {
            return $langs->transnoentitiesnoconv($stateLabels[$value]);
        });
    } else {
        $statusLabels        = [Facture::STATUS_DRAFT => 'BillShortStatusDraft', Facture::STATUS_VALIDATED => 'BillShortStatusNotPaid', Facture::STATUS_CLOSED => 'BillShortStatusPaid', Facture::STATUS_ABANDONED => 'BillShortStatusCanceled'];
        $choices['statuses'] = $countBy('f.fk_statut', function (string $value) use ($langs, $statusLabels): string {
            return isset($statusLabels[(int) $value]) ? $langs->transnoentitiesnoconv($statusLabels[(int) $value]) : '';
        });
        $choices['years']    = array_reverse($countBy("date_format(f.datef, '%Y')", function (string $value): string {
            return $value;
        }), true);
    }

    return $choices;
}

/**
 * People of the clients of some invoices, or of some recurring invoice templates. For each client, the first found of:
 * the billing contacts of these invoices (a template has none: the ones of the last invoice it generated), the default
 * billing contacts of the client, the email of the client, its contacts. Each address once, with the invoice or the
 * template it comes from: the last one of the contact, else of the client
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  string $source  ReedcrmNewsletter::SOURCE_INVOICE or SOURCE_INVOICEREC
 * @param  array  $filters See reedcrm_newsletter_target_filters_from_post()
 * @param  int    $noEmail Set to the number of clients without any address
 * @return array           Rows
 */
function reedcrm_newsletter_target_fetch_invoice_clients(DoliDB $db, User $user, string $source, array $filters, int &$noEmail = 0): array
{
    $noEmail = 0;
    $from    = reedcrm_newsletter_target_invoices_sql($db, $user, $source, $filters);

    $clients = [];
    $resql   = $db->query('SELECT s.rowid, s.nom, s.email, MAX(f.rowid) as source_id' . $from . ' GROUP BY s.rowid, s.nom, s.email ORDER BY s.nom, s.rowid');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $clients[(int) $obj->rowid] = $obj;
        }
        $db->free($resql);
    }
    if (empty($clients)) {
        return [];
    }

    $billingTypeIds = [];
    $resql          = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_type_contact WHERE element = 'facture' AND source = 'external' AND code = 'BILLING'");
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $billingTypeIds[] = (int) $obj->rowid;
        }
        $db->free($resql);
    }
    $billingTypes = $db->sanitize(implode(',', $billingTypeIds ?: [0]));

    // Contacts of the clients no person was found for yet, each with its last invoice or template when the query has it
    $people      = [];
    $addContacts = function (string $fromContacts, string $clientColumn, string $sourceColumn = '0') use ($db, $user, $clients, &$people): void {
        $sql  = 'SELECT ' . $clientColumn . ' as client_id, MAX(' . $sourceColumn . ') as source_id, sp.rowid, sp.email, sp.firstname, sp.lastname' . $fromContacts;
        $sql .= ' AND sp.entity IN (' . getEntity('contact') . ')';
        $sql .= ' AND sp.statut = 1';
        $sql .= " AND sp.email LIKE '%@%'";
        $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
        $sql .= ' GROUP BY ' . $clientColumn . ', sp.rowid, sp.email, sp.firstname, sp.lastname';
        $sql .= ' ORDER BY sp.lastname, sp.firstname, sp.rowid';

        $found = [];
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $email = reedcrm_newsletter_target_first_email((string) $obj->email);
                if ($email !== '') {
                    $clientId           = (int) $obj->client_id;
                    $found[$clientId][] = ['email' => $email, 'firstname' => (string) $obj->firstname, 'lastname' => (string) $obj->lastname, 'fk_contact' => (int) $obj->rowid, 'fk_soc' => $clientId, 'fk_project' => 0, 'source_id' => (int) $obj->source_id ?: (int) $clients[$clientId]->source_id];
                }
            }
            $db->free($resql);
        }
        $people += $found;
    };

    $invoiceIds   = 'SELECT f.rowid' . $from;
    $sourceColumn = 'i.rowid';
    if ($source === ReedcrmNewsletter::SOURCE_INVOICEREC) {
        $sourceColumn = 'i.fk_fac_rec_source';
        $invoiceIds   = 'SELECT MAX(fg.rowid) FROM ' . MAIN_DB_PREFIX . 'facture as fg WHERE fg.fk_fac_rec_source IN (' . $invoiceIds . ') GROUP BY fg.fk_fac_rec_source';
    }
    $fromContacts  = ' FROM ' . MAIN_DB_PREFIX . 'element_contact as ec';
    $fromContacts .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'facture as i ON i.rowid = ec.element_id';
    $fromContacts .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'socpeople as sp ON sp.rowid = ec.fk_socpeople';
    $fromContacts .= ' WHERE ec.fk_c_type_contact IN (' . $billingTypes . ') AND i.rowid IN (' . $invoiceIds . ')';
    $addContacts($fromContacts, 'i.fk_soc', $sourceColumn);

    foreach (array_chunk(array_diff(array_keys($clients), array_keys($people)), 500) as $chunk) {
        $fromContacts  = ' FROM ' . MAIN_DB_PREFIX . 'societe_contacts as sc';
        $fromContacts .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'socpeople as sp ON sp.rowid = sc.fk_socpeople';
        $fromContacts .= ' WHERE sc.fk_c_type_contact IN (' . $billingTypes . ') AND sc.fk_soc IN (' . $db->sanitize(implode(',', $chunk)) . ')';
        $addContacts($fromContacts, 'sc.fk_soc');
    }

    foreach (array_diff(array_keys($clients), array_keys($people)) as $clientId) {
        $email = reedcrm_newsletter_target_first_email((string) $clients[$clientId]->email);
        if ($email !== '') {
            $people[$clientId][] = ['email' => $email, 'firstname' => '', 'lastname' => (string) $clients[$clientId]->nom, 'fk_contact' => 0, 'fk_soc' => $clientId, 'fk_project' => 0, 'source_id' => (int) $clients[$clientId]->source_id];
        }
    }

    foreach (array_chunk(array_diff(array_keys($clients), array_keys($people)), 500) as $chunk) {
        $addContacts(' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp WHERE sp.fk_soc IN (' . $db->sanitize(implode(',', $chunk)) . ')', 'sp.fk_soc');
    }

    $rows = [];
    foreach (array_keys($clients) as $clientId) {
        if (!isset($people[$clientId])) {
            $noEmail++;
            continue;
        }
        foreach ($people[$clientId] as $row) {
            $key = dol_strtolower($row['email']);
            if (!isset($rows[$key])) {
                $rows[$key] = $row;
            }
        }
    }

    return array_values($rows);
}

/**
 * Names of what the recipients of some lines come from: ref of the call list or of the invoice, title of the recurring
 * invoice template. One deleted since has no name
 *
 * @param  DoliDB $db    Database handler
 * @param  array  $lines Lines of the tab, see ReedcrmNewsletter::fetchListedRecipients()
 * @return array         [source => [id => name]]
 */
function reedcrm_newsletter_target_source_names(DoliDB $db, array $lines): array
{
    $columns = [
        ReedcrmNewsletter::SOURCE_CALLLIST   => ['reedcrm_call_list', 'ref'],
        ReedcrmNewsletter::SOURCE_INVOICE    => ['facture', 'ref'],
        ReedcrmNewsletter::SOURCE_INVOICEREC => ['facture_rec', 'titre'],
    ];

    $ids = [];
    foreach ($lines as $line) {
        if (isset($columns[$line['source_type']]) && $line['source_id'] > 0) {
            $ids[$line['source_type']][$line['source_id']] = $line['source_id'];
        }
    }

    $names = [];
    foreach ($ids as $source => $sourceIds) {
        list($table, $column) = $columns[$source];
        $resql                = $db->query('SELECT rowid, ' . $column . ' as name FROM ' . MAIN_DB_PREFIX . $table . ' WHERE rowid IN (' . $db->sanitize(implode(',', $sourceIds)) . ')');
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $names[$source][(int) $obj->rowid] = (string) $obj->name;
            }
            $db->free($resql);
        }
    }

    return $names;
}

/**
 * What a recipient comes from, under the name of its source: the call list, the project, the invoice or the recurring
 * invoice template, linked when the user may open it
 *
 * @param  array $line    Line of the tab, see ReedcrmNewsletter::fetchListedRecipients()
 * @param  array $names   See reedcrm_newsletter_target_source_names()
 * @param  User  $user    User
 * @param  bool  $canOpen Whether the user may open the third party of the line
 * @return string         HTML, '' when the source has nothing to name
 */
function reedcrm_newsletter_target_source_html(array $line, array $names, User $user, bool $canOpen): string
{
    $source = $line['source_type'];
    if ($source === ReedcrmNewsletter::SOURCE_PROJECT) {
        $name    = $line['project_ref'];
        $picto   = 'project';
        $url     = DOL_URL_ROOT . '/projet/card.php?id=' . $line['fk_project'];
        $canRead = $canOpen && isModEnabled('project') && $user->hasRight('projet', 'lire');
    } elseif ($source === ReedcrmNewsletter::SOURCE_CALLLIST) {
        $name    = $names[$source][$line['source_id']] ?? '';
        $picto   = 'fontawesome_fa-phone_fas';
        $url     = dol_buildpath('/reedcrm/view/call_list_card.php', 1) . '?id=' . $line['source_id'];
        $canRead = (bool) $user->hasRight('reedcrm', 'call_list', 'read');
    } elseif ($source === ReedcrmNewsletter::SOURCE_INVOICE || $source === ReedcrmNewsletter::SOURCE_INVOICEREC) {
        $isTemplate = $source === ReedcrmNewsletter::SOURCE_INVOICEREC;
        $name       = $names[$source][$line['source_id']] ?? '';
        $picto      = $isTemplate ? 'recurring' : 'bill';
        $url        = DOL_URL_ROOT . '/compta/facture/' . ($isTemplate ? 'card-rec.php' : 'card.php') . '?id=' . $line['source_id'];
        $canRead    = $canOpen && reedcrm_newsletter_target_invoices_enabled($user);
    } else {
        return '';
    }
    if ($name === '') {
        return '';
    }

    $label = img_picto('', $picto, 'class="pictofixedwidth"') . dol_escape_htmltag($name);

    return '<div class="tdoverflowmax250" title="' . dol_escape_htmltag($name) . '">' . ($canRead ? '<a href="' . $url . '">' . $label . '</a>' : $label) . '</div>';
}

/**
 * Number of unique emails a source would add, as the column of the selectors of the emailings of Dolibarr
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  string $source  One of ReedcrmNewsletter::FILTERED_SOURCES
 * @param  array  $filters Filters of the source
 * @return int
 */
function reedcrm_newsletter_target_count(DoliDB $db, User $user, string $source, array $filters = []): int
{
    if (in_array($source, [ReedcrmNewsletter::SOURCE_INVOICE, ReedcrmNewsletter::SOURCE_INVOICEREC], true)) {
        if (!reedcrm_newsletter_target_invoices_enabled($user)) {
            return 0;
        }
        $emails = array_column(reedcrm_newsletter_target_fetch_invoice_clients($db, $user, $source, $filters), 'email');

        return count($emails) - count((new ReedcrmNewsletter($db))->fetchUnsubscribedEmails($emails));
    }

    if ($source === ReedcrmNewsletter::SOURCE_THIRDPARTY) {
        $sql = 'SELECT COUNT(DISTINCT LOWER(s.email)) as nb' . reedcrm_newsletter_target_thirdparties_sql($db, $user, $filters);
    } elseif ($source === ReedcrmNewsletter::SOURCE_PROJECT) {
        if (!reedcrm_newsletter_target_projects_enabled($db, $user)) {
            return 0;
        }
        $sql = 'SELECT COUNT(DISTINCT LOWER(pe.reedcrm_email)) as nb' . reedcrm_newsletter_target_projects_sql($db, $user, $filters);
    } else {
        $sql = 'SELECT COUNT(DISTINCT LOWER(sp.email)) as nb' . reedcrm_newsletter_target_contacts_sql($db, $user, $filters);
    }

    $resql = $db->query($sql);
    if (!$resql) {
        return 0;
    }
    $obj = $db->fetch_object($resql);
    $db->free($resql);

    return $obj ? (int) $obj->nb : 0;
}

/**
 * Contacts of the contacts source
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_contacts_sql()
 * @param  int    $limit   Most rows read, 0 = all
 * @return array           Rows
 */
function reedcrm_newsletter_target_fetch_contacts(DoliDB $db, User $user, array $filters, int $limit = 0): array
{
    $sql  = 'SELECT sp.rowid, sp.email, sp.firstname, sp.lastname, sp.fk_soc';
    $sql .= reedcrm_newsletter_target_contacts_sql($db, $user, $filters);
    $sql .= ' ORDER BY sp.lastname, sp.firstname, sp.rowid';
    $sql .= $limit > 0 ? $db->plimit($limit) : '';

    $rows  = [];
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $rows[] = [
                'email'      => trim((string) $obj->email),
                'firstname'  => (string) $obj->firstname,
                'lastname'   => (string) $obj->lastname,
                'fk_contact' => (int) $obj->rowid,
                'fk_soc'     => (int) $obj->fk_soc,
                'fk_project' => 0,
            ];
        }
        $db->free($resql);
    }

    return $rows;
}

/**
 * Third parties of the third parties source, mailed at their own address: the name of the third party stands as the
 * last name, as in the emailings of Dolibarr
 *
 * @param  DoliDB $db      Database handler
 * @param  User   $user    User adding
 * @param  array  $filters See reedcrm_newsletter_target_thirdparties_sql()
 * @param  int    $limit   Most rows read, 0 = all
 * @return array           Rows
 */
function reedcrm_newsletter_target_fetch_thirdparties(DoliDB $db, User $user, array $filters, int $limit = 0): array
{
    $sql  = 'SELECT s.rowid, s.nom, s.email';
    $sql .= reedcrm_newsletter_target_thirdparties_sql($db, $user, $filters);
    $sql .= ' ORDER BY s.nom, s.rowid';
    $sql .= $limit > 0 ? $db->plimit($limit) : '';

    $rows  = [];
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $rows[] = [
                'email'      => reedcrm_newsletter_target_first_email((string) $obj->email),
                'firstname'  => '',
                'lastname'   => (string) $obj->nom,
                'fk_contact' => 0,
                'fk_soc'     => (int) $obj->rowid,
                'fk_project' => 0,
            ];
        }
        $db->free($resql);
    }

    return $rows;
}

/**
 * Call lists of ReedCRM offered as a source: not deleted, the active ones first
 *
 * @param  DoliDB $db Database handler
 * @return array      [id => [label, ref, status, nb_lines]]
 */
function reedcrm_newsletter_target_call_lists(DoliDB $db): array
{
    $sql  = 'SELECT cl.rowid, cl.ref, cl.label, cl.status, COUNT(l.rowid) as nb_lines';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list as cl';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line as l ON l.fk_call_list = cl.rowid';
    $sql .= ' WHERE cl.entity IN (' . getEntity('call_list') . ')';
    $sql .= ' AND cl.status >= 0';
    $sql .= ' GROUP BY cl.rowid, cl.ref, cl.label, cl.status';
    $sql .= ' ORDER BY cl.status = 1 DESC, cl.rowid DESC';

    $lists = [];
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $lists[(int) $obj->rowid] = ['label' => (string) $obj->label, 'ref' => (string) $obj->ref, 'status' => (int) $obj->status, 'nb_lines' => (int) $obj->nb_lines];
        }
        $db->free($resql);
    }

    return $lists;
}

/**
 * People of a call list: the contact of each line, else the email of the opportunity (ReedCRM fields of the project),
 * else the email of the third party of the line (its own, or the one of its project, proposal or invoice). Lines out of the perimeter of the
 * user are left out
 *
 * @param  DoliDB $db         Database handler
 * @param  User   $user       User adding
 * @param  int    $callListId Call list
 * @param  int    $noEmail    Set to the number of lines without any address
 * @return array              Rows
 */
function reedcrm_newsletter_target_fetch_call_list(DoliDB $db, User $user, int $callListId, int &$noEmail = 0): array
{
    $noEmail = 0;

    $sql  = 'SELECT l.rowid, l.element_type, l.element_id, l.fk_contact,';
    $sql .= ' sp.email as contact_email, sp.firstname, sp.lastname, sp.fk_soc as contact_soc, sp.statut as contact_status,';
    $sql .= ' p.rowid as project_id, p.fk_soc as project_soc,';
    $sql .= ' pr.fk_soc as propal_soc, pr.fk_projet as propal_project,';
    $sql .= ' f.fk_soc as invoice_soc, f.fk_projet as invoice_project';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line as l';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_call_list as cl ON cl.rowid = l.fk_call_list';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'socpeople as sp ON sp.rowid = l.fk_contact';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "projet as p ON l.element_type = 'project' AND p.rowid = l.element_id";
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "propal as pr ON l.element_type = 'propal' AND pr.rowid = l.element_id";
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "facture as f ON l.element_type = 'facture' AND f.rowid = l.element_id";
    $sql .= ' WHERE l.fk_call_list = ' . $callListId;
    $sql .= ' AND cl.entity IN (' . getEntity('call_list') . ')';
    $sql .= ' ORDER BY l.position, l.rowid';

    $lines = [];
    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }
    while ($obj = $db->fetch_object($resql)) {
        $lines[] = $obj;
    }
    $db->free($resql);

    // Addresses of the third parties and of the opportunities, read once for the whole list
    $socIds     = [];
    $projectIds = [];
    foreach ($lines as $line) {
        $line->socId     = (int) ($line->contact_soc ?: ($line->project_soc ?: ($line->propal_soc ?: $line->invoice_soc)));
        if ($line->element_type === 'societe') {
            $line->socId = (int) $line->element_id;
        }
        $line->projectId = (int) ($line->project_id ?: ($line->propal_project ?: $line->invoice_project));
        if ($line->socId > 0) {
            $socIds[$line->socId] = $line->socId;
        }
        if ($line->projectId > 0) {
            $projectIds[$line->projectId] = $line->projectId;
        }
    }
    $thirdparties = [];
    foreach (array_chunk(array_values($socIds), 500) as $chunk) {
        $resql = $db->query('SELECT rowid, nom, email FROM ' . MAIN_DB_PREFIX . 'societe WHERE rowid IN (' . $db->sanitize(implode(',', $chunk)) . ')');
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $thirdparties[(int) $obj->rowid] = $obj;
            }
            $db->free($resql);
        }
    }
    $opportunities = reedcrm_newsletter_target_fetch_opportunity_emails($db, array_values($projectIds));

    $rows = [];
    foreach ($lines as $line) {
        if (!reedcrm_newsletter_user_can_open_thirdparty($user, $db, $line->socId)) {
            continue;
        }

        $row = ['email' => '', 'firstname' => '', 'lastname' => '', 'fk_contact' => 0, 'fk_soc' => $line->socId, 'fk_project' => $line->projectId];
        if ((int) $line->fk_contact > 0 && (int) $line->contact_status === 1 && isValidEmail(trim((string) $line->contact_email))) {
            $row['email']      = trim((string) $line->contact_email);
            $row['firstname']  = (string) $line->firstname;
            $row['lastname']   = (string) $line->lastname;
            $row['fk_contact'] = (int) $line->fk_contact;
        } elseif (!empty($opportunities[$line->projectId])) {
            $row = array_merge($row, $opportunities[$line->projectId]);
        } elseif (isset($thirdparties[$line->socId])) {
            $row['email']    = reedcrm_newsletter_target_first_email((string) $thirdparties[$line->socId]->email);
            $row['lastname'] = (string) $thirdparties[$line->socId]->nom;
        }

        if ($row['email'] === '') {
            $noEmail++;
            continue;
        }
        $rows[] = $row;
    }

    return $rows;
}

/**
 * Email of the opportunity of some projects (ReedCRM fields of the project), when an administrator kept them
 *
 * @param  DoliDB $db         Database handler
 * @param  int[]  $projectIds Projects
 * @return array              [project id => [email, firstname, lastname]]
 */
function reedcrm_newsletter_target_fetch_opportunity_emails(DoliDB $db, array $projectIds): array
{
    if (empty($projectIds)) {
        return [];
    }

    require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';
    $extrafields = new ExtraFields($db);
    $extrafields->fetch_name_optionals_label('projet');
    if (empty($extrafields->attributes['projet']['type']['reedcrm_email'])) {
        return [];
    }
    $nameFields = array_filter(['reedcrm_firstname', 'reedcrm_lastname'], function ($field) use ($extrafields) {
        return !empty($extrafields->attributes['projet']['type'][$field]);
    });

    $result = [];
    foreach (array_chunk($projectIds, 500) as $chunk) {
        $sql   = 'SELECT fk_object, reedcrm_email' . (!empty($nameFields) ? ', ' . implode(', ', $nameFields) : '');
        $sql  .= ' FROM ' . MAIN_DB_PREFIX . 'projet_extrafields WHERE fk_object IN (' . $db->sanitize(implode(',', $chunk)) . ')';
        $resql = $db->query($sql);
        if (!$resql) {
            continue;
        }
        while ($obj = $db->fetch_object($resql)) {
            $email = trim((string) $obj->reedcrm_email);
            if (isValidEmail($email)) {
                $result[(int) $obj->fk_object] = ['email' => $email, 'firstname' => (string) ($obj->reedcrm_firstname ?? ''), 'lastname' => (string) ($obj->reedcrm_lastname ?? '')];
            }
        }
        $db->free($resql);
    }

    return $result;
}

/**
 * Addresses typed or read from a file. One recipient per line, as the files of the emailings of Dolibarr:
 * "email;lastname;firstname" (separated by ";", "," or a tab, as a copy from a spreadsheet), "First Last <email>",
 * or several bare addresses on one line. A line without an address (a header) is counted as ignored
 *
 * @param  string $text    Text
 * @param  int    $ignored Set to the number of lines without a valid address
 * @param  int    $max     Most lines read
 * @return array           Rows
 */
function reedcrm_newsletter_target_parse_text(string $text, int &$ignored = 0, int $max = 0): array
{
    $ignored = 0;

    // A file saved by a spreadsheet of Windows is often in Windows-1252, with a BOM when it is UTF-8
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
    $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);

    $clean = function ($value): string {
        return dol_trunc(trim(dol_string_nohtmltag(trim((string) $value, " \t\"'"))), 255, 'right', 'UTF-8', 1);
    };

    $rows  = [];
    $lines = preg_split('/\r\n|\r|\n/', $text);
    foreach ($lines as $line) {
        if ($max > 0 && count($rows) >= $max) {
            break;
        }
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        // "Jean Dupont <jean@example.com>", possibly several on one line
        if (preg_match_all('/([^<>,;\t]*)<\s*([^<>\s]+@[^<>\s]+)\s*>/u', $line, $matches, PREG_SET_ORDER)) {
            $found = 0;
            foreach ($matches as $match) {
                $email = trim($match[2]);
                if (!isValidEmail($email)) {
                    continue;
                }
                $name  = preg_split('/\s+/', $clean($match[1]), 2);
                $rows[] = ['email' => $email, 'firstname' => count($name) > 1 ? $name[0] : '', 'lastname' => count($name) > 1 ? $name[1] : ($name[0] ?? ''), 'fk_contact' => 0, 'fk_soc' => 0, 'fk_project' => 0];
                $found++;
            }
            if ($found === 0) {
                $ignored++;
            }
            continue;
        }

        $cells  = array_map($clean, preg_split('/[;\t,]/', $line));
        $emails = [];
        $others = [];
        foreach ($cells as $cell) {
            $cell = preg_replace('/^mailto:/i', '', $cell);
            if (isValidEmail($cell)) {
                $emails[] = $cell;
            } elseif ($cell !== '') {
                $others[] = $cell;
            }
        }

        if (empty($emails)) {
            $ignored++;
            continue;
        }
        // Several addresses on a line: a list pasted from a mail, without names
        if (count($emails) > 1) {
            foreach ($emails as $email) {
                $rows[] = ['email' => $email, 'firstname' => '', 'lastname' => '', 'fk_contact' => 0, 'fk_soc' => 0, 'fk_project' => 0];
            }
            continue;
        }
        $rows[] = ['email' => $emails[0], 'firstname' => $others[1] ?? '', 'lastname' => $others[0] ?? '', 'fk_contact' => 0, 'fk_soc' => 0, 'fk_project' => 0];
    }

    return $rows;
}

/**
 * Addresses typed or read from a file that belong to a contact: the recipient is linked to it (its third party
 * fills the keys of the mail, its card links from the list), and takes its name when none was typed. Only the
 * contacts the user may see
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user User adding
 * @param  array  $rows Rows of reedcrm_newsletter_target_parse_text()
 * @return array        Rows
 */
function reedcrm_newsletter_target_link_contacts(DoliDB $db, User $user, array $rows): array
{
    $emails = [];
    foreach ($rows as $row) {
        $emails[dol_strtolower($row['email'])] = true;
    }

    $contacts = [];
    foreach (array_chunk(array_keys($emails), 500) as $chunk) {
        $quoted = array_map(function ($email) use ($db) {
            return "'" . $db->escape($email) . "'";
        }, $chunk);

        $sql  = 'SELECT sp.rowid, LOWER(sp.email) as email, sp.firstname, sp.lastname, sp.fk_soc';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp';
        $sql .= ' WHERE sp.entity IN (' . getEntity('contact') . ')';
        $sql .= ' AND sp.statut = 1';
        $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
        $sql .= ' AND LOWER(sp.email) IN (' . implode(',', $quoted) . ')';
        $sql .= ReedcrmNewsletter::getPerimeterSql($user, 'sp.fk_soc');
        $sql .= ' ORDER BY sp.rowid';

        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                // The oldest contact of an address shared by several
                if (!isset($contacts[$obj->email])) {
                    $contacts[$obj->email] = $obj;
                }
            }
            $db->free($resql);
        }
    }

    foreach ($rows as $index => $row) {
        $contact = $contacts[dol_strtolower($row['email'])] ?? null;
        if ($contact === null) {
            continue;
        }
        $rows[$index]['fk_contact'] = (int) $contact->rowid;
        $rows[$index]['fk_soc']     = (int) $contact->fk_soc;
        if ($row['firstname'] === '' && $row['lastname'] === '') {
            $rows[$index]['firstname'] = (string) $contact->firstname;
            $rows[$index]['lastname']  = (string) $contact->lastname;
        }
    }

    return $rows;
}

/**
 * Filters of a source, read from its form. The ones of the contacts and third parties have the names of the selectors
 * of the emailings of Dolibarr, -1 meaning "no filter"
 *
 * @param  string $source One of ReedcrmNewsletter::FILTERED_SOURCES
 * @return array          Contacts: [jobposition, category, nature, category_customer, category_supplier, lang];
 *                        third parties: [category, client, supplier, status]; projects: [category, opp_status, status];
 *                        invoices: [product, status, year]; templates: [title, product, frequency, state]
 */
function reedcrm_newsletter_target_filters_from_post(string $source): array
{
    $choice = function (string $name, array $allowed): int {
        $value = GETPOSTINT($name);
        return GETPOST($name, 'alpha') !== '' && in_array($value, $allowed, true) ? $value : -1;
    };

    if ($source === ReedcrmNewsletter::SOURCE_PROJECT) {
        return [
            'category'   => max(0, GETPOSTINT('filter_category_project')),
            'opp_status' => max(0, GETPOSTINT('filter_opp_status')),
            'status'     => $choice('filter_status_project', [0, 1, 2]),
        ];
    }

    if ($source === ReedcrmNewsletter::SOURCE_INVOICE) {
        return [
            'product' => max(0, GETPOSTINT('filter_product_invoice')),
            'status'  => $choice('filter_status_invoice', [0, 1, 2, 3]),
            'year'    => max(0, GETPOSTINT('filter_year_invoice')),
        ];
    }

    if ($source === ReedcrmNewsletter::SOURCE_INVOICEREC) {
        $frequency = (string) GETPOST('filter_frequency_invoicerec', 'aZ09');
        $state     = (string) GETPOST('filter_state_invoicerec', 'aZ09');

        return [
            'title'     => trim((string) GETPOST('filter_title_invoicerec', 'alphanohtml')),
            'product'   => max(0, GETPOSTINT('filter_product_invoicerec')),
            'frequency' => preg_match('/^\d+[a-z]$/', $frequency) ? $frequency : '',
            'state'     => in_array($state, ['active', 'draft', 'disabled'], true) ? $state : '',
        ];
    }

    if ($source === ReedcrmNewsletter::SOURCE_THIRDPARTY) {
        return [
            'category' => max(0, GETPOSTINT('filter_thirdparties')),
            'client'   => $choice('filter_client_thirdparties', [0, 1, 2, 3]),
            'supplier' => $choice('filter_supplier_thirdparties', [0, 1]),
            'status'   => $choice('filter_status', [0, 1]),
        ];
    }

    $jobposition = trim((string) GETPOST('filter_jobposition', 'alphanohtml'));
    $nature      = (string) GETPOST('filter', 'aZ09');
    $lang        = (string) GETPOST('filter_lang', 'aZ09');

    return [
        'jobposition'       => $jobposition !== '-1' ? $jobposition : '',
        'category'          => max(0, GETPOSTINT('filter_category')),
        'nature'            => preg_match('/^(prospects|customers|suppliers|prospectslevel\w+)$/', $nature) ? $nature : '',
        'category_customer' => max(0, GETPOSTINT('filter_category_customer')),
        'category_supplier' => max(0, GETPOSTINT('filter_category_supplier')),
        'lang'              => $lang !== '-1' && $lang !== '0' ? $lang : '',
    ];
}
