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
 * \file    core/tpl/todo/todo_filters.tpl.php
 * \ingroup reedcrm
 * \brief   Criteria bar of the todo board (user, project, period, type of event, probability, text), read as a
 *          sentence
 *
 * Variables expected from calling PHP:
 * - $todoFilters array     Criteria from reedcrmTodoGetFilters()
 * - $todoUsers   array     Selectable users
 * - $todoProject array     Project filtered on, from reedcrmTodoGetProjectChoice(), empty without one
 * - $todoTypes   array     Selectable types of event
 * - $todoCreateUrl string  Form of a new task, empty for a user who may not create one
 * - $langs       Translate Translation object
 */

// Keep the menu highlighted while filtering
$menuMain = GETPOST('mainmenu', 'aZ09');
$menuLeft = GETPOST('leftmenu', 'aZ09');
$menuId   = GETPOSTINT('idmenu');

// Wiping the criteria has to say so: a plain link would find the last ones back
$todoResetUrl = $_SERVER['PHP_SELF'] . '?removefilter=1';
if (!empty($menuMain)) {
    $todoResetUrl .= '&mainmenu=' . urlencode($menuMain);
}
if (!empty($menuLeft)) {
    $todoResetUrl .= '&leftmenu=' . urlencode($menuLeft);
}
if ($menuId > 0) {
    $todoResetUrl .= '&idmenu=' . $menuId;
}
?>

<form class="todo-filter-bar" method="GET" action="<?php echo $_SERVER['PHP_SELF']; ?>">
    <?php // Tells the criteria of an untouched page from the ones deliberately emptied ?>
    <input type="hidden" name="filtered" value="1">
    <?php if (!empty($menuMain)) : ?>
        <input type="hidden" name="mainmenu" value="<?php echo dol_escape_htmltag($menuMain); ?>">
    <?php endif; ?>
    <?php if (!empty($menuLeft)) : ?>
        <input type="hidden" name="leftmenu" value="<?php echo dol_escape_htmltag($menuLeft); ?>">
    <?php endif; ?>
    <?php if ($menuId > 0) : ?>
        <input type="hidden" name="idmenu" value="<?php echo $menuId; ?>">
    <?php endif; ?>

    <?php // The criteria read as a sentence: each linking word is the label of the field that follows it.
    // The fields draw their own underline, form-field keeps the boxes of the Saturne theme off them ?>
    <div class="tdf-sentence">
        <span class="tdf-part">
            <label class="tdf-word tdf-word-lead" for="search_user"><?php echo $langs->trans('TodoSentenceListOf'); ?></label>
            <select class="flat form-field tdf-select" id="search_user" name="search_user">
                <option value="0"><?php echo dol_escape_htmltag($langs->trans('TodoAllUsers')); ?></option>
                <?php // Photo and initials: todo_kanban.js shows the face of each user beside his name ?>
                <?php foreach ($todoUsers as $todoUser) : ?>
                    <option value="<?php echo $todoUser['id']; ?>" <?php echo ($todoFilters['user'] == $todoUser['id']) ? 'selected' : ''; ?>
                            data-photo="<?php echo dol_escape_htmltag($todoUser['photo']); ?>"
                            data-initials="<?php echo dol_escape_htmltag($todoUser['initials']); ?>">
                        <?php echo dol_escape_htmltag($todoUser['fullname']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </span>

        <?php // Only while set, by the button of a card of the Pipeline: "all projects" takes it off ?>
        <?php if (!empty($todoProject)) : ?>
            <span class="tdf-part">
                <label class="tdf-word" for="search_project"><?php echo $langs->trans('TodoSentenceProject'); ?></label>
                <select class="flat form-field tdf-select" id="search_project" name="search_project">
                    <option value="0"><?php echo dol_escape_htmltag($langs->trans('TodoAllProjects')); ?></option>
                    <option value="<?php echo $todoProject['id']; ?>" selected><?php echo dol_escape_htmltag($todoProject['label']); ?></option>
                </select>
            </span>
        <?php endif; ?>

        <span class="tdf-part">
            <label class="tdf-word" for="search_date_start"><?php echo $langs->trans('TodoSentenceFrom'); ?></label>
            <input type="date" class="flat form-field tdf-date" id="search_date_start" name="search_date_start"
                   value="<?php echo !empty($todoFilters['date_start']) ? dol_print_date($todoFilters['date_start'], 'dayrfc') : ''; ?>">
        </span>

        <span class="tdf-part">
            <label class="tdf-word" for="search_date_end"><?php echo $langs->trans('TodoSentenceTo'); ?></label>
            <input type="date" class="flat form-field tdf-date" id="search_date_end" name="search_date_end"
                   value="<?php echo !empty($todoFilters['date_end']) ? dol_print_date($todoFilters['date_end'], 'dayrfc') : ''; ?>"><span class="tdf-word">,</span>
        </span>

        <span class="tdf-part">
            <select class="flat form-field tdf-select" id="search_type" name="search_type"
                    title="<?php echo dol_escape_htmltag($langs->transnoentities('ActionType')); ?>"
                    aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('ActionType')); ?>">
                <option value="0"><?php echo dol_escape_htmltag($langs->trans('TodoAllTypes')); ?></option>
                <?php foreach ($todoTypes as $typeId => $typeLabel) : ?>
                    <option value="<?php echo $typeId; ?>" <?php echo ($todoFilters['type'] == $typeId) ? 'selected' : ''; ?>>
                        <?php echo dol_escape_htmltag($typeLabel); ?>
                    </option>
                <?php endforeach; ?>
            </select><span class="tdf-word">,</span>
        </span>

        <?php // Probability of the opportunity of the project, read like the numeric search fields of the Dolibarr lists ?>
        <span class="tdf-part">
            <label class="tdf-word" for="search_probability"><?php echo $langs->trans('TodoFilterProbability'); ?></label>
            <input type="text" class="flat form-field tdf-text tdf-probability" id="search_probability" name="search_probability"
                   value="<?php echo dol_escape_htmltag($todoFilters['probability']); ?>"
                   placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('TodoFilterProbabilityPlaceholder')); ?>"
                   title="<?php echo dol_escape_htmltag($langs->transnoentities('TodoFilterProbabilityHelp')); ?>"><span class="tdf-word">,</span>
        </span>

        <span class="tdf-part">
            <label class="tdf-word" for="search_text"><?php echo $langs->trans('TodoSentenceContaining'); ?></label>
            <input type="text" class="flat form-field tdf-text" id="search_text" name="search_text"
                   value="<?php echo dol_escape_htmltag($todoFilters['search']); ?>"
                   placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('TodoSearchPlaceholder')); ?>">
        </span>

        <?php // Unchecked boxes are not submitted: the hidden twin carries the "show them" choice ?>
        <input type="hidden" name="search_hide_auto" value="0">
        <label class="tdf-part tdf-toggle" title="<?php echo dol_escape_htmltag($langs->transnoentities('TodoFilterHideAutoHelp')); ?>">
            <input type="checkbox" name="search_hide_auto" value="1" <?php echo !empty($todoFilters['hide_auto']) ? 'checked' : ''; ?>>
            <?php echo $langs->trans('TodoFilterHideAuto'); ?>
        </label>
    </div>

    <div class="tdf-actions">
        <?php // Icons alone, like the search and remove filter buttons of the Dolibarr lists ?>
        <button type="submit" class="tdf-btn tdf-btn-icon tdf-btn-search"
                title="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>"
                aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>">
            <i class="fas fa-search"></i>
        </button>
        <?php // A funnel crossed by a small cross ?>
        <a class="tdf-btn tdf-btn-icon tdf-btn-reset" href="<?php echo dol_escape_htmltag($todoResetUrl); ?>"
           title="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>"
           aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>">
            <span class="tdf-icon-filter-remove" aria-hidden="true">
                <i class="fas fa-filter"></i>
                <i class="fas fa-times"></i>
            </span>
        </a>
        <?php if (!empty($todoCreateUrl)) : ?>
            <?php // The quick event form, in its side modal (eventpro.js) ?>
            <button type="button" class="tdf-btn tdf-btn-icon tdf-btn-create reedcrm-card-modal-open"
                    data-modal-url="<?php echo dol_escape_htmltag($todoCreateUrl); ?>"
                    title="<?php echo dol_escape_htmltag($langs->transnoentities('NewTask')); ?>"
                    aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('NewTask')); ?>">
                <i class="fas fa-plus"></i>
            </button>
        <?php endif; ?>
    </div>
</form>
