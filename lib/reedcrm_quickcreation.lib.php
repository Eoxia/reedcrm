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
 * \file    lib/reedcrm_quickcreation.lib.php
 * \ingroup reedcrm
 * \brief   Building blocks of the quick creation of the desktop (view/quickcreation.php)
 */

/**
 * Extrafields of the project holding the contact details of the opportunity: left empty, they are filled with the ones
 * of the project contact (see core/tpl/reedcrm_quickcreation_actions.tpl.php)
 */
const REEDCRM_QUICKCREATION_CONTACT_EXTRAFIELDS = ['reedcrm_lastname', 'reedcrm_firstname', 'projectphone', 'reedcrm_email', 'reedcrm_website'];

/**
 * Extrafields of the project of no use when it is created, left to its card: the reason of a refusal, the address filled
 * by the address contact, the progress of GanttProject and the controls of DigiQuali
 */
const REEDCRM_QUICKCREATION_IGNORED_EXTRAFIELDS = ['opprefusal', 'projectaddress', 'ganttproprojectprogress', 'qc_frequency', 'qc_default_sheet'];

/**
 * Selector of several users showing their faces, as the user criteria of the Todo: turned into a select2 by
 * quickcreation.initUserSelects()
 *
 * @param  string $htmlName Name and id of the field
 * @param  array  $users    Selectable users, from reedcrmTodoGetSelectableUsers()
 * @param  int[]  $selected Selected users
 * @return string           HTML of the selector
 */
function reedcrm_quickcreation_user_select(string $htmlName, array $users, array $selected): string
{
    $out = '<select id="' . $htmlName . '" name="' . $htmlName . '[]" class="reedcrm-user-faces" multiple>';
    foreach ($users as $userInfos) {
        $out .= '<option value="' . (int) $userInfos['id'] . '"' . (in_array((int) $userInfos['id'], $selected, true) ? ' selected' : '');
        $out .= ' data-photo="' . dol_escape_htmltag($userInfos['photo']) . '" data-initials="' . dol_escape_htmltag($userInfos['initials']) . '">';
        $out .= dol_escape_htmltag($userInfos['fullname']) . '</option>';
    }
    $out .= '</select>';

    return $out;
}

/**
 * Title of a block of the quick creation
 *
 * @param  string $label Label, already translated
 * @param  string $picto Picto of Dolibarr
 * @return string        HTML of the title
 */
function reedcrm_quickcreation_card_title(string $label, string $picto): string
{
    return '<div class="reedcrm-quickcreation-title"><span class="reedcrm-quickcreation-title-picto">' . img_picto('', $picto) . '</span>' . $label . '</div>';
}

/**
 * Row of the tags of a block, the same field in the three of them
 *
 * @param  Form   $form     Form
 * @param  string $htmlName Name and id of the field
 * @param  string $type     Type of the categories
 * @return string           HTML of the row
 */
function reedcrm_quickcreation_tags(Form $form, string $htmlName, string $type): string
{
    global $langs;

    $out  = '<tr><td><label for="' . $htmlName . '">' . $langs->trans('QuickCreationTags') . '</label></td><td>';
    $out .= img_picto('', 'category', 'class="pictofixedwidth"');
    $out .= $form->multiselectarray($htmlName, $form->select_all_categories($type, '', 'parent', 64, 0, 1), GETPOST($htmlName, 'array'), 0, 0, 'centpercent');
    $out .= '</td></tr>';

    return $out;
}

/**
 * Whether the opportunities of the entity are given an origin: the field is not offered to the ones who do not use it
 *
 * @param  DoliDB $db Database handler
 * @return bool       An opportunity at least has an origin
 */
function reedcrm_quickcreation_origin_used(DoliDB $db): bool
{
    $sql  = 'SELECT pe.rowid FROM ' . MAIN_DB_PREFIX . 'projet_extrafields AS pe';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet AS p ON p.rowid = pe.fk_object';
    $sql .= ' WHERE pe.opporigin > 0 AND p.entity IN (' . getEntity('project') . ')';
    $sql .= $db->plimit(1);

    $resql = $db->query($sql);

    return $resql && $db->num_rows($resql) > 0;
}

/**
 * Fields of a block kept folded, so that the everyday ones hold in one screen
 *
 * @param  string $block     Name of the block, for the state of the fold: kept when the form comes back
 * @param  string $rows      Rows of the fields
 * @param  string $moreClass Class of the fold
 * @return string            HTML of the fold, empty without any field
 */
function reedcrm_quickcreation_more_fields(string $block, string $rows, string $moreClass = ''): string
{
    global $langs;

    // Neither the fields waiting for a box to be ticked nor the ones Dolibarr hides are announced
    preg_match_all('/<tr\b[^>]*>/', $rows, $matches);
    $count = count(array_filter($matches[0], static function (string $row): bool {
        return !preg_match('/hideobject|display:\s*none|reedcrm-quickcreation-heading/', $row);
    }));
    if ($count == 0) {
        return $rows === '' ? '' : '<table class="reedcrm-quickcreation-fields">' . $rows . '</table>';
    }

    $stateName = 'quickcreation_more_' . $block;
    $opened    = GETPOSTINT($stateName) > 0;

    $out  = '<input type="hidden" name="' . $stateName . '" id="' . $stateName . '" value="' . ($opened ? 1 : 0) . '">';
    $out .= '<details class="reedcrm-quickcreation-more' . ($moreClass !== '' ? ' ' . $moreClass : '') . '" data-state="' . $stateName . '"' . ($opened ? ' open' : '') . '>';
    $out .= '<summary><span class="reedcrm-quickcreation-more-show">' . $langs->trans('QuickCreationMoreFields', $count) . '</span>';
    $out .= '<span class="reedcrm-quickcreation-more-hide">' . $langs->trans('QuickCreationLessFields') . '</span></summary>';
    $out .= '<table class="reedcrm-quickcreation-fields">' . $rows . '</table>';
    $out .= '</details>';

    return $out;
}

/**
 * Rows of the extrafields of the project: the mandatory ones, which stay in sight, and the others. The contact details of
 * the opportunity come last under their own heading, only for who may not create a contact: the project contact fills them
 *
 * @param  Project     $project     Project
 * @param  ExtraFields $extrafields Extrafields, the ones of the project being loaded
 * @param  HookManager $hookmanager Hook manager
 * @param  string      $action      Action of the page
 * @param  bool        $withContact The form asks for the project contact
 * @return array                    ['required' => rows, 'optional' => rows]
 */
function reedcrm_quickcreation_extrafields_rows(Project $project, ExtraFields $extrafields, HookManager $hookmanager, string $action, bool $withContact): array
{
    global $db, $langs;

    $rows   = ['required' => '', 'optional' => ''];
    $labels = $extrafields->attributes[$project->table_element]['label'] ?? [];

    // The GravityForm link is filled in by the incoming form itself, never typed here.
    // Dropping the key from 'label' takes it out of the showOptionals() loop for this form only,
    // leaving the extrafield untouched everywhere else (project card button, API).
    // Same exclusion as the frontend form, see core/tpl/frontend/reedcrm_project_quickcreation_frontend.tpl.php.
    unset($labels['reedcrm_gravityform']);

    // Same hook as core/tpl/extrafields_add.tpl.php, whose rows are split here
    $parameters = [];
    $reshook    = $hookmanager->executeHooks('formObjectOptions', $parameters, $project, $action);

    $rows['optional'] .= $hookmanager->resPrint;
    if (!empty($reshook)) {
        return $rows;
    }

    $groups = ['required' => [], 'optional' => [], 'contact' => []];
    foreach ($labels as $key => $label) {
        if (!empty($extrafields->attributes[$project->table_element]['required'][$key])) {
            $groups['required'][$key] = $label;
        } elseif (in_array($key, REEDCRM_QUICKCREATION_IGNORED_EXTRAFIELDS, true) || ($key == 'opporigin' && !reedcrm_quickcreation_origin_used($db))) {
            continue;
        } elseif (in_array($key, REEDCRM_QUICKCREATION_CONTACT_EXTRAFIELDS, true)) {
            if (!$withContact) {
                $groups['contact'][$key] = $label;
            }
        } else {
            $groups['optional'][$key] = $label;
        }
    }

    foreach ($groups as $group => $groupLabels) {
        if (empty($groupLabels)) {
            continue;
        }

        $extrafields->attributes[$project->table_element]['label'] = $groupLabels;
        $groupRows = $project->showOptionals($extrafields, 'create', []);
        if ($group == 'contact' && strpos($groupRows, '<tr') !== false) {
            $groupRows = '<tr class="reedcrm-quickcreation-heading"><td>' . $langs->trans('QuickCreationProjectContactDetails') . '</td></tr>' . $groupRows;
        }
        $rows[$group == 'required' ? 'required' : 'optional'] .= $groupRows;
    }
    $extrafields->attributes[$project->table_element]['label'] = $labels;

    return $rows;
}
