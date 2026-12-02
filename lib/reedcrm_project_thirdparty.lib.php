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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file    lib/reedcrm_project_thirdparty.lib.php
 * \ingroup reedcrm
 * \brief   Third party of an opportunity, set from the banner of the project card: an existing one picked in place, or a
 *          new one created from the modal of core/tpl/reedcrm_thirdparty_quick_create_modal.tpl.php (#634).
 */

require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

require_once __DIR__ . '/reedcrm_origin.lib.php';

/**
 * Whether a user may create a third party from the banner of an opportunity and link it there
 *
 * @param  User    $user    User
 * @param  Project $project Opportunity
 * @return bool             True when allowed
 */
function reedcrm_project_can_quick_create_thirdparty(User $user, Project $project): bool
{
    return empty($user->socid)
        && $user->hasRight('reedcrm', 'read')
        && $user->hasRight('societe', 'creer')
        && $user->hasRight('projet', 'creer')
        && $project->restrictedProjectArea($user, 'write') > 0;
}

/**
 * Link a third party to an opportunity, and keep the change in its history with an event
 *
 * @param  DoliDB  $db      Database handler
 * @param  Project $project Opportunity
 * @param  int     $socId   Id of the third party, 0 to unlink it
 * @param  User    $user    User doing it
 * @return array<string, mixed> Answer for the page: success, error, and the new third party (name, link, status badge, card URL)
 */
function reedcrm_project_set_thirdparty(DoliDB $db, Project $project, int $socId, User $user): array
{
    $res = ['success' => false];

    $oldCompanyName = '';
    if ($project->socid > 0) {
        $oldSoc = new Societe($db);
        if ($oldSoc->fetch($project->socid) > 0) {
            $oldCompanyName = $oldSoc->name;
        }
    }

    $project->socid = $socId;
    if ($project->update($user) <= 0) {
        $res['error'] = !empty($project->errors) ? $project->errors : $project->error;
        return $res;
    }

    $res['success'] = true;

    $newSoc         = new Societe($db);
    $newCompanyName = '';
    $newCompanyUrl  = '';
    if ($socId > 0 && $newSoc->fetch($socId) > 0) {
        $newCompanyName = $newSoc->name;
        $newCompanyUrl  = $newSoc->getNomUrl(1);
    }

    $res['new_socid']            = $socId;
    $res['new_company_name']     = $newCompanyName;
    $res['new_company_url']      = $newCompanyUrl;
    $res['new_company_badge']    = ($socId > 0) ? $newSoc->getLibStatut(3) : '';
    $res['new_company_card_url'] = ($socId > 0) ? DOL_URL_ROOT . '/societe/card.php?socid=' . $socId : '';

    $autoEvent              = new ActionComm($db);
    $autoEvent->type_code   = 'AC_OTH';
    $autoEvent->label       = "Modification de l'entreprise rattachée";
    $autoEvent->datep       = dol_now();
    $autoEvent->datef       = dol_now();
    $autoEvent->percentage  = 100;
    $autoEvent->userownerid = $user->id;
    $autoEvent->fk_project  = $project->id;
    $autoEvent->socid       = $socId;

    $oldNameStr = empty($oldCompanyName) ? '(Aucune)' : $oldCompanyName;
    $newNameStr = empty($newCompanyName) ? '(Aucune)' : $newCompanyName;
    $autoEvent->note_private = "Mise à jour par " . $user->login . " :\n- Tiers : " . $oldNameStr . " -> " . $newNameStr;
    $autoEvent->create($user);

    return $res;
}

/**
 * Create a third party from the details typed in the modal, then link it to the opportunity. Both or nothing: a third
 * party the opportunity could not take is not left behind
 *
 * @param  DoliDB               $db      Database handler
 * @param  Project              $project Opportunity, loaded with its extrafields
 * @param  array<string,string> $fields  Typed details: name, client (prospect / customer type), phone, email, url
 * @param  User                 $user    User doing it
 * @return array<string, mixed>          Same answer as reedcrm_project_set_thirdparty()
 */
function reedcrm_project_quick_create_thirdparty(DoliDB $db, Project $project, array $fields, User $user): array
{
    global $mysoc;

    $db->begin();

    $thirdparty              = new Societe($db);
    $thirdparty->name        = $fields['name'];
    $thirdparty->client      = (int) $fields['client'];
    $thirdparty->fournisseur = 0;
    $thirdparty->code_client = '-1';
    $thirdparty->phone       = $fields['phone'];
    $thirdparty->email       = $fields['email'];
    $thirdparty->url         = $fields['url'];
    $thirdparty->country_id  = $mysoc->country_id;

    // The origin of the opportunity goes to its new third party, as it does with the third party of a proposal (#1352)
    $projectOriginField    = reedcrm_origin_extrafield($db, 'projet');
    $thirdpartyOriginField = reedcrm_origin_extrafield($db, 'societe');
    if ($projectOriginField !== '' && $thirdpartyOriginField !== '' && !empty($project->array_options['options_' . $projectOriginField])) {
        $thirdparty->array_options['options_' . $thirdpartyOriginField] = $project->array_options['options_' . $projectOriginField];
    }

    if ($thirdparty->create($user) <= 0) {
        $db->rollback();
        $errors = array_filter(array_merge([$thirdparty->error], $thirdparty->errors));
        return ['success' => false, 'error' => dol_string_nohtmltag(implode(', ', array_unique($errors)))];
    }

    $res = reedcrm_project_set_thirdparty($db, $project, $thirdparty->id, $user);
    if (empty($res['success'])) {
        $db->rollback();
        $res['error'] = dol_string_nohtmltag(is_array($res['error']) ? implode(', ', $res['error']) : (string) $res['error']);
        return $res;
    }

    $db->commit();

    return $res;
}
