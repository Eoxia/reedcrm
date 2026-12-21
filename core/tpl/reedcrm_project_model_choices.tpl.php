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
 * \file    core/tpl/reedcrm_project_model_choices.tpl.php
 * \ingroup reedcrm
 * \brief   Question asked when an opportunity is won: which project template fills the project. Shared by the panel
 *          under the gauge of the project card and by the popover of the Pipeline, which print their own box around it.
 *          Expects: $langs, $projectModels (reedcrm_project_model_get_models()).
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}
?>
<span class="reedcrm-project-models-title"><?php echo $langs->trans('ProjectModelQuestion'); ?></span>
<span class="reedcrm-project-models-list">
    <?php foreach ($projectModels as $projectModelId => $projectModel) : ?>
        <button type="button" data-model="<?php echo (int) $projectModelId; ?>" title="<?php echo dol_escape_htmltag($projectModel['label']); ?>">
            <span class="reedcrm-project-models-name"><?php echo dol_escape_htmltag($projectModel['label']); ?></span>
            <small><?php echo dol_escape_htmltag(reedcrm_project_model_tasks_label($projectModel['tasks'])); ?></small>
        </button>
    <?php endforeach; ?>
</span>
<span class="reedcrm-project-models-actions">
    <button type="button" class="reedcrm-project-models-none"><?php echo $langs->trans('ProjectModelNone'); ?></button>
    <button type="button" class="reedcrm-project-models-cancel"><?php echo $langs->trans('Cancel'); ?></button>
</span>
