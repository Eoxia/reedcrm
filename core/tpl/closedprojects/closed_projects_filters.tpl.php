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
 * \file    core/tpl/closedprojects/closed_projects_filters.tpl.php
 * \ingroup reedcrm
 * \brief   Criteria of the bin of the closed projects, read as a sentence like those of the Pipeline and of the To-do.
 *          Expects $filters (reedcrm_closed_projects_filters()), $langs.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}
?>

<form class="todo-filter-bar" method="GET" action="<?php echo $_SERVER['PHP_SELF']; ?>">
    <div class="tdf-sentence">
        <span class="tdf-part">
            <label class="tdf-word tdf-word-lead" for="search_period"><?php echo $langs->trans('ClosedProjectsSentence'); ?></label>
            <select class="flat form-field tdf-select" id="search_period" name="search_period">
                <?php foreach (reedcrm_closed_projects_periods() as $period => $periodLabel) : ?>
                    <option value="<?php echo $period; ?>"<?php echo $filters['period'] === $period ? ' selected' : ''; ?>><?php echo $langs->trans($periodLabel); ?></option>
                <?php endforeach; ?>
            </select><span class="tdf-word">,</span>
        </span>
        <span class="tdf-part">
            <label class="tdf-word" for="search_text"><?php echo $langs->trans('OppKanbanSentenceContaining'); ?></label>
            <input type="text" class="flat form-field tdf-text" id="search_text" name="search_text"
                   value="<?php echo dol_escape_htmltag($filters['search']); ?>"
                   placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('ClosedProjectsSearchPlaceholder')); ?>">
        </span>
    </div>

    <div class="tdf-actions">
        <button type="submit" class="tdf-btn tdf-btn-icon tdf-btn-search" title="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>">
            <i class="fas fa-search"></i>
        </button>
        <a class="tdf-btn tdf-btn-icon tdf-btn-reset" href="<?php echo $_SERVER['PHP_SELF']; ?>" title="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>">
            <span class="tdf-icon-filter-remove" aria-hidden="true">
                <i class="fas fa-filter"></i>
                <i class="fas fa-times"></i>
            </span>
        </a>
    </div>
</form>
