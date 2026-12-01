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
 * \file    lib/reedcrm_origin.lib.php
 * \ingroup reedcrm
 * \brief   Origin of a business (dictionary c_input_reason) shared by the proposal, its opportunity and its third party.
 *          The origin of the proposal is the core field "Source", those of the opportunity and of the third party are
 *          extrafields of ReedCRM reading the same dictionary.
 */

/**
 * Name of the extrafield holding the origin of an opportunity or of a third party
 *
 * @param  DoliDB $db          Database handler
 * @param  string $elementType Element type of the extrafields: projet or societe
 * @return string              Name of the extrafield, empty when it is not created yet (module not enabled again since)
 */
function reedcrm_origin_extrafield(DoliDB $db, string $elementType): string
{
    static $names = [];

    if (!array_key_exists($elementType, $names)) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

        $name        = ($elementType == 'projet' ? 'opporigin' : 'reedcrm_origin');
        $extraFields = new ExtraFields($db);
        $extraFields->fetch_name_optionals_label($elementType);

        $names[$elementType] = (isset($extraFields->attributes[$elementType]['type'][$name]) ? $name : '');
    }

    return $names[$elementType];
}

/**
 * Opportunity and third party of a proposal, loaded with their extrafields, keyed by the name of their origin extrafield
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $projectId Id of the opportunity, 0 if none
 * @param  int    $socId     Id of the third party, 0 if none
 * @return array<string, CommonObject> Objects in the order their origin is offered to a proposal: opportunity, then third party
 */
function reedcrm_origin_load_holders(DoliDB $db, int $projectId, int $socId): array
{
    $holders = [];

    $field = reedcrm_origin_extrafield($db, 'projet');
    if ($projectId > 0 && $field !== '' && isModEnabled('project')) {
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $project = new Project($db);
        if ($project->fetch($projectId) > 0) {
            $project->fetch_optionals();
            $holders[$field] = $project;
        }
    }

    $field = reedcrm_origin_extrafield($db, 'societe');
    if ($socId > 0 && $field !== '') {
        require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

        $thirdparty = new Societe($db);
        if ($thirdparty->fetch($socId) > 0) {
            $thirdparty->fetch_optionals();
            $holders[$field] = $thirdparty;
        }
    }

    return $holders;
}

/**
 * Origin a new proposal takes when none is chosen: the one of its opportunity, otherwise the one of its third party
 *
 * @param  DoliDB $db        Database handler
 * @param  int    $projectId Id of the opportunity, 0 if none
 * @param  int    $socId     Id of the third party, 0 if none
 * @return int               Id of the origin, 0 when neither has one
 */
function reedcrm_origin_get_default(DoliDB $db, int $projectId, int $socId): int
{
    foreach (reedcrm_origin_load_holders($db, $projectId, $socId) as $field => $holder) {
        if (!empty($holder->array_options['options_' . $field])) {
            return (int) $holder->array_options['options_' . $field];
        }
    }

    return 0;
}

/**
 * Origin of a proposal shared with its opportunity and its third party: a proposal created without origin takes the one
 * of its opportunity, otherwise of its third party; then its origin goes to the opportunity and to the third party
 * still without one. An origin already set is never replaced
 *
 * @param  DoliDB $db         Database handler
 * @param  Propal $propal     Proposal created, modified or validated
 * @param  User   $user       User doing it
 * @param  bool   $isCreation True when the proposal has just been created: it may then take an origin
 * @return int                Number of objects updated, <0 if KO
 */
function reedcrm_origin_sync_propal(DoliDB $db, Propal $propal, User $user, bool $isCreation): int
{
    $holders = reedcrm_origin_load_holders($db, (int) $propal->fk_project, (int) $propal->socid);
    $updated = 0;

    $originId = (int) $propal->demand_reason_id;
    if ($originId <= 0 && $isCreation) {
        foreach ($holders as $field => $holder) {
            if (!empty($holder->array_options['options_' . $field])) {
                $originId = (int) $holder->array_options['options_' . $field];
                // Without trigger: the creation of the proposal is still running
                if ($propal->set_demand_reason($user, $originId, 1) < 0) {
                    return -1;
                }
                $updated++;
                break;
            }
        }
    }
    if ($originId <= 0) {
        return $updated;
    }

    foreach ($holders as $field => $holder) {
        if (empty($holder->array_options['options_' . $field])) {
            $holder->array_options['options_' . $field] = $originId;
            if ($holder->updateExtraField($field) < 0) {
                return -1;
            }
            $updated++;
        }
    }

    return $updated;
}
