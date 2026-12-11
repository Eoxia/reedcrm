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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file    lib/reedcrm_project_contact.lib.php
 * \ingroup reedcrm
 * \brief   Contact of an opportunity, shown in the banner of the project card: five fields of the project (name, first
 *          name, phone, email, website) typed in place, or filled from an existing contact of the project or of its
 *          third party. And its sales representatives, the first one linked being the one shown.
 */

require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
require_once __DIR__ . '/reedcrm_function.lib.php';

/**
 * Existing contacts an opportunity may take as its contact: those linked to the project first (any external role), then
 * the other contacts of its third party. Active contacts only, and not the private ones of other users
 *
 * @param  DoliDB  $db      Database handler
 * @param  Project $project Opportunity
 * @param  User    $user    User choosing
 * @return array{project: list<array{id: int, name: string, detail: string}>, company: list<array{id: int, name: string, detail: string}>, company_name: string}
 */
function reedcrm_project_contact_choices(DoliDB $db, Project $project, User $user): array
{
    $choices = ['project' => [], 'company' => [], 'company_name' => ''];
    if (!$user->hasRight('societe', 'contact', 'lire')) {
        return $choices;
    }

    $select = 'SELECT DISTINCT sp.rowid, sp.lastname, sp.firstname, sp.poste, sp.email, sp.phone, sp.phone_mobile, sp.phone_perso';
    $where  = ' AND sp.statut = 1 AND sp.entity IN (' . getEntity('contact') . ')'
        . ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
    $order  = ' ORDER BY sp.lastname, sp.firstname';

    $groups = [
        'project' => $select . ' FROM ' . MAIN_DB_PREFIX . 'element_contact as ec'
            . ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact AND ctc.element = 'project' AND ctc.source = 'external'"
            . ' INNER JOIN ' . MAIN_DB_PREFIX . 'socpeople as sp ON sp.rowid = ec.fk_socpeople'
            . ' WHERE ec.element_id = ' . ((int) $project->id) . $where . $order,
    ];
    if ($project->socid > 0) {
        $groups['company'] = $select . ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp'
            . ' WHERE sp.fk_soc = ' . ((int) $project->socid) . $where . $order . $db->plimit(200);

        $company = new Societe($db);
        if ($company->fetch($project->socid) > 0) {
            $choices['company_name'] = $company->name;
        }
    }

    $listed = [];
    foreach ($groups as $group => $sql) {
        $resql = $db->query($sql);
        if (!$resql) {
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
            continue;
        }
        while ($obj = $db->fetch_object($resql)) {
            // A contact of the third party already linked to the project is listed once, with the project
            if (isset($listed[(int) $obj->rowid])) {
                continue;
            }
            $listed[(int) $obj->rowid] = true;

            $phone               = reedcrm_project_contact_phone($obj->phone, $obj->phone_mobile, $obj->phone_perso);
            $choices[$group][] = [
                'id'     => (int) $obj->rowid,
                'name'   => dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname),
                'detail' => implode(' · ', array_filter([trim((string) $obj->poste), trim((string) $obj->email) ?: reedcrm_format_phone($phone)])),
            ];
        }
        $db->free($resql);
    }

    return $choices;
}

/**
 * Phone of a contact shown in the banner: the professional one, else the mobile, else the personal one
 *
 * @param  string|null $pro      Professional phone
 * @param  string|null $mobile   Mobile phone
 * @param  string|null $personal Personal phone
 * @return string                Phone, '' when none
 */
function reedcrm_project_contact_phone(?string $pro, ?string $mobile, ?string $personal): string
{
    foreach ([$pro, $mobile, $personal] as $phone) {
        if (trim((string) $phone) !== '') {
            return trim((string) $phone);
        }
    }

    return '';
}

/**
 * Check the phone and the email typed for the contact of an opportunity, before they are saved: a phone number holds
 * digits and + . - ( ) only (the rule of the call lists), an email is valid for Dolibarr. A value which does not change
 * is not checked, so a contact saved before these checks can still be edited field by field
 *
 * @param  DoliDB                $db      Database handler
 * @param  Project               $project Opportunity, with its extrafields fetched
 * @param  array<string, string> $values  firstname, lastname, phone, email, website
 * @return string                         Error to show, '' when the values may be saved
 */
function reedcrm_project_check_contact_fields(DoliDB $db, Project $project, array $values): string
{
    global $langs;

    require_once __DIR__ . '/reedcrm_call_list.lib.php';

    $phone = trim((string) ($values['phone'] ?? ''));
    if ($phone !== '' && $phone !== trim((string) ($project->array_options['options_projectphone'] ?? '')) && !reedcrm_call_list_is_valid_phone($db, $phone)) {
        return $langs->transnoentities('ReedCRMContactInvalidPhone');
    }

    $email = trim((string) ($values['email'] ?? ''));
    if ($email !== '' && $email !== trim((string) ($project->array_options['options_reedcrm_email'] ?? '')) && !isValidEmail($email)) {
        $langs->load('errors');
        return $langs->transnoentities('ErrorBadEMail', $email);
    }

    return '';
}

/**
 * Save the five contact fields of an opportunity, and keep what changed in its history with an event
 *
 * @param  DoliDB                $db      Database handler
 * @param  Project               $project Opportunity
 * @param  array<string, string> $values  firstname, lastname, phone, email, website
 * @param  User                  $user    User doing it
 * @return array<string, mixed>           Answer for the page: success, the saved values escaped for HTML
 */
function reedcrm_project_set_contact_fields(DoliDB $db, Project $project, array $values, User $user): array
{
    $fields = [
        'firstname' => ['reedcrm_firstname', 'Prénom'],
        'lastname'  => ['reedcrm_lastname', 'Nom'],
        'phone'     => ['projectphone', 'Téléphone'],
        'email'     => ['reedcrm_email', 'Email'],
        'website'   => ['reedcrm_website', 'Site Web'],
    ];

    $project->fetch_optionals();

    $noteChanges = [];
    $lastResult  = 0;
    foreach ($fields as $name => list($key, $label)) {
        $old = trim((string) ($project->array_options['options_' . $key] ?? ''));
        $new = trim((string) ($values[$name] ?? ''));

        $project->array_options['options_' . $key] = $new;
        $lastResult                                 = $project->updateExtraField($key);

        if ($old !== $new) {
            $noteChanges[] = '- ' . $label . ' : ' . ($old === '' ? '(vide)' : $old) . ' -> ' . ($new === '' ? '(vide)' : $new);
        }
    }
    dol_syslog('reedcrm: contact extrafields of project ' . $project->id . ' updated, last result ' . $lastResult, LOG_DEBUG);

    if (!empty($noteChanges)) {
        $autoEvent               = new ActionComm($db);
        $autoEvent->type_code    = 'AC_OTH';
        $autoEvent->label        = "Modification des contacts de l'opportunité";
        $autoEvent->datep        = dol_now();
        $autoEvent->datef        = dol_now();
        $autoEvent->percentage   = 100;
        $autoEvent->userownerid  = $user->id;
        $autoEvent->fk_project   = $project->id;
        $autoEvent->socid        = $project->socid;
        $autoEvent->note_private = 'Mise à jour par ' . $user->login . " :\n" . implode("\n", $noteChanges);
        $autoEvent->create($user);
    }

    $firstname = trim((string) ($values['firstname'] ?? ''));
    $lastname  = trim((string) ($values['lastname'] ?? ''));

    return [
        'success'      => true,
        'firstname'    => dol_escape_htmltag($firstname),
        'lastname'     => dol_escape_htmltag($lastname),
        'contactName'  => dol_escape_htmltag(trim($firstname . ' ' . $lastname)),
        'contactPhone' => dol_escape_htmltag(trim((string) ($values['phone'] ?? ''))),
        'contactEmail' => dol_escape_htmltag(trim((string) ($values['email'] ?? ''))),
    ];
}

/**
 * Sales representatives of an opportunity, in the order they were linked to it: the first one is its sales
 * representative in the banner of the project card, as on the cards of the Pipeline (reedcrmOppKanbanGetSalesReps())
 * and in the sales figures (ReedcrmSalesIndicators::getSalesRepJoin())
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $projectId Id of the opportunity
 * @return list<array{link_id: int, user_id: int, name: string}>
 */
function reedcrm_project_get_sales_reps(DoliDB $db, int $projectId): array
{
    $sql  = 'SELECT ec.rowid AS link_id, u.rowid AS user_id, u.firstname, u.lastname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_type_contact AS ctc ON ctc.rowid = ec.fk_c_type_contact';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user AS u ON u.rowid = ec.fk_socpeople';
    $sql .= ' WHERE ec.element_id = ' . $projectId;
    $sql .= " AND ctc.element = 'project' AND ctc.source = 'internal' AND ctc.code = 'SALESREPINTERNAL'";
    $sql .= ' ORDER BY ec.rowid';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $salesReps = [];
    while ($obj = $db->fetch_object($resql)) {
        $salesReps[] = [
            'link_id' => (int) $obj->link_id,
            'user_id' => (int) $obj->user_id,
            'name'    => trim($obj->firstname . ' ' . $obj->lastname),
        ];
    }
    $db->free($resql);

    return $salesReps;
}

/**
 * Change the sales representative of an opportunity, the first one linked. The other ones stay linked: without a new
 * one, the next of them becomes the sales representative
 *
 * @param  DoliDB  $db      Database handler
 * @param  Project $project Opportunity
 * @param  int     $userId  Id of the new sales representative, 0 for none
 * @param  User    $user    User doing it
 * @return int              1 when done, -1 on error
 */
function reedcrm_project_set_sales_rep(DoliDB $db, Project $project, int $userId, User $user): int
{
    $salesReps = reedcrm_project_get_sales_reps($db, (int) $project->id);

    if (empty($salesReps)) {
        return $userId <= 0 || $project->add_contact($userId, 'SALESREPINTERNAL', 'internal') > 0 ? 1 : -1;
    }
    if ($salesReps[0]['user_id'] == $userId) {
        return 1;
    }
    if ($userId <= 0) {
        return $project->delete_contact($salesReps[0]['link_id']) > 0 ? 1 : -1;
    }

    $salesRep = new User($db);
    if ($salesRep->fetch($userId) <= 0) {
        return -1;
    }

    $db->begin();

    // A user is linked once per role: the new one may already be among the other sales representatives
    $linkIds = array_column($salesReps, 'link_id', 'user_id');
    $result  = isset($linkIds[$userId]) ? $project->delete_contact($linkIds[$userId]) : 1;

    // The link is kept and only its user changes: a new link would come last, behind the other sales representatives
    if ($result > 0) {
        $result = $project->update_contact($salesReps[0]['link_id'], 4, 0, $userId) < 0 ? -1 : $project->call_trigger('PROJECT_ADD_CONTACT', $user);
    }

    if ($result < 0) {
        $db->rollback();
        return -1;
    }

    $db->commit();

    return 1;
}

/**
 * Take an existing contact as the contact of an opportunity: its name, phone and email fill the fields of the banner (the
 * website stays), and a contact of the third party not linked to the project yet is linked to it as a contributor
 *
 * @param  DoliDB  $db        Database handler
 * @param  Project $project   Opportunity
 * @param  int     $contactId Id of the contact, one of reedcrm_project_contact_choices()
 * @param  User    $user      User doing it
 * @return array<string, mixed> Answer for the page: success or error, the values now shown and whether the contact got linked
 */
function reedcrm_project_pick_contact(DoliDB $db, Project $project, int $contactId, User $user): array
{
    global $langs;

    $choices = reedcrm_project_contact_choices($db, $project, $user);
    $inGroup = function (string $group) use ($choices, $contactId): bool {
        return in_array($contactId, array_column($choices[$group], 'id'), true);
    };

    $linked = $inGroup('project');
    if (!$linked && !$inGroup('company')) {
        return ['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')];
    }

    $contact = new Contact($db);
    if ($contact->fetch($contactId) <= 0) {
        return ['success' => false, 'error' => $contact->error];
    }

    if (!$linked && $project->add_contact($contactId, 'PROJECTCONTRIBUTOR', 'external') < 0) {
        return ['success' => false, 'error' => $project->error];
    }

    $project->fetch_optionals();
    $values = [
        'firstname' => (string) $contact->firstname,
        'lastname'  => (string) $contact->lastname,
        'phone'     => reedcrm_project_contact_phone($contact->phone_pro, $contact->phone_mobile, $contact->phone_perso),
        'email'     => (string) $contact->email,
        'website'   => (string) ($project->array_options['options_reedcrm_website'] ?? ''),
    ];

    $res           = reedcrm_project_set_contact_fields($db, $project, $values, $user);
    $res['values'] = $values;
    $res['linked'] = !$linked;

    return $res;
}
