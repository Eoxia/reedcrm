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
 * \file    core/tpl/oppkanban/opportunity_kanban_filters.tpl.php
 * \ingroup reedcrm
 * \brief   Criteria bar of the opportunity board (state, sales representatives, group, tags, origin, text), read as a
 *          sentence with the classes of the criteria bar of the todo board
 *
 * Rendered by view/opportunity_kanban.php (inherits its scope). Expects:
 * - $oppKanbanFilters array     Criteria from reedcrmOppKanbanGetFilters()
 * - $oppKanbanUsers   array     Selectable users
 * - $oppKanbanGroups  array     Selectable user groups
 * - $oppKanbanTags    array     Selectable tags of the projects, from reedcrmOppKanbanGetTags()
 * - $oppKanbanOrigins array     Selectable origins
 * - $langs            Translate Translation object
 */

// Keep the menu highlighted while filtering
$menuMain = GETPOST('mainmenu', 'aZ09');
$menuLeft = GETPOST('leftmenu', 'aZ09');
$menuId   = GETPOSTINT('idmenu');

// Back to the criteria of an untouched board: the connected user, every group, origin and text
$oppKanbanResetUrl = $_SERVER['PHP_SELF'] . '?removefilter=1';
if (!empty($menuMain)) {
    $oppKanbanResetUrl .= '&mainmenu=' . urlencode($menuMain);
}
if (!empty($menuLeft)) {
    $oppKanbanResetUrl .= '&leftmenu=' . urlencode($menuLeft);
}
if ($menuId > 0) {
    $oppKanbanResetUrl .= '&idmenu=' . $menuId;
}
?>

<form class="todo-filter-bar opk-filter-bar" method="GET" action="<?php echo $_SERVER['PHP_SELF']; ?>">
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

    <?php // The criteria read as a sentence: each linking word is the label of the field that follows it ?>
    <div class="tdf-sentence">
        <span class="tdf-part">
            <label class="tdf-word tdf-word-lead" for="search_state"><?php echo $langs->trans('OppKanbanSentenceOpportunities'); ?></label>
            <select class="flat form-field tdf-select" id="search_state" name="search_state">
                <?php foreach (reedcrmOppKanbanGetStates() as $state) : ?>
                    <option value="<?php echo $state; ?>" <?php echo ($oppKanbanFilters['state'] === $state) ? 'selected' : ''; ?>>
                        <?php echo $langs->trans('OppKanbanState' . ucfirst($state)); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </span>

        <span class="tdf-part">
            <label class="tdf-word" for="search_user"><?php echo $langs->trans('OppKanbanSentenceOf'); ?></label>
            <?php // Several may be picked, "all" being one of the options: opportunity_kanban.js keeps it apart from the others ?>
            <select class="flat form-field tdf-select" id="search_user" name="search_user[]" multiple size="1">
                <option value="0" <?php echo empty($oppKanbanFilters['users']) ? 'selected' : ''; ?>><?php echo $langs->trans('OppKanbanAllSalesReps'); ?></option>
                <?php // Photo and initials: opportunity_kanban.js shows the face of each user beside his name ?>
                <?php foreach ($oppKanbanUsers as $oppKanbanUser) : ?>
                    <option value="<?php echo $oppKanbanUser['id']; ?>" <?php echo in_array((int) $oppKanbanUser['id'], $oppKanbanFilters['users'], true) ? 'selected' : ''; ?>
                            data-photo="<?php echo dol_escape_htmltag($oppKanbanUser['photo']); ?>"
                            data-initials="<?php echo dol_escape_htmltag($oppKanbanUser['initials']); ?>">
                        <?php echo dol_escape_htmltag($oppKanbanUser['fullname']); ?>
                    </option>
                <?php endforeach; ?>
            </select><span class="tdf-word">,</span>
        </span>

        <?php if (!empty($oppKanbanGroups)) : ?>
            <span class="tdf-part">
                <label class="tdf-word" for="search_group"><?php echo $langs->trans('OppKanbanSentenceGroup'); ?></label>
                <select class="flat form-field tdf-select" id="search_group" name="search_group">
                    <option value="0"><?php echo $langs->trans('OppKanbanAllGroups'); ?></option>
                    <?php foreach ($oppKanbanGroups as $groupId => $groupName) : ?>
                        <option value="<?php echo $groupId; ?>" <?php echo ($oppKanbanFilters['group'] == $groupId) ? 'selected' : ''; ?>>
                            <?php echo dol_escape_htmltag($groupName); ?>
                        </option>
                    <?php endforeach; ?>
                </select><span class="tdf-word">,</span>
            </span>
        <?php endif; ?>

        <?php if (!empty($oppKanbanTags)) : ?>
            <span class="tdf-part">
                <label class="tdf-word" for="search_tag"><?php echo $langs->trans('OppKanbanSentenceTag'); ?></label>
                <select class="flat form-field tdf-select" id="search_tag" name="search_tag[]" multiple size="1">
                    <option value="0" <?php echo empty($oppKanbanFilters['tags']) ? 'selected' : ''; ?>><?php echo $langs->trans('OppKanbanAllTags'); ?></option>
                    <?php // Colour, parents and lines of the tree: opportunity_kanban.js draws the tags with them ?>
                    <?php foreach ($oppKanbanTags as $tagId => $tag) : ?>
                        <option value="<?php echo $tagId; ?>" <?php echo in_array($tagId, $oppKanbanFilters['tags'], true) ? 'selected' : ''; ?>
                                title="<?php echo dol_escape_htmltag(implode(' › ', array_merge($tag['parents'], [$tag['label']]))); ?>"
                                data-color="<?php echo dol_escape_htmltag($tag['color']); ?>"
                                data-parents="<?php echo dol_escape_htmltag(implode(' › ', $tag['parents'])); ?>"
                                data-guides="<?php echo implode(',', $tag['guides']); ?>"
                                data-branch="<?php echo $tag['branch']; ?>">
                            <?php echo dol_escape_htmltag($tag['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select><span class="tdf-word">,</span>
            </span>
        <?php endif; ?>

        <?php if (!empty($oppKanbanOrigins)) : ?>
            <span class="tdf-part">
                <label class="tdf-word" for="search_origin"><?php echo $langs->trans('OppKanbanSentenceOrigin'); ?></label>
                <select class="flat form-field tdf-select" id="search_origin" name="search_origin">
                    <option value="0"><?php echo $langs->trans('OppKanbanAllOrigins'); ?></option>
                    <?php foreach ($oppKanbanOrigins as $originId => $originLabel) : ?>
                        <option value="<?php echo $originId; ?>" <?php echo ($oppKanbanFilters['origin'] == $originId) ? 'selected' : ''; ?>>
                            <?php echo dol_escape_htmltag($originLabel); ?>
                        </option>
                    <?php endforeach; ?>
                </select><span class="tdf-word">,</span>
            </span>
        <?php endif; ?>

        <span class="tdf-part">
            <label class="tdf-word" for="search_text"><?php echo $langs->trans('OppKanbanSentenceContaining'); ?></label>
            <input type="text" class="flat form-field tdf-text" id="search_text" name="search_text"
                   value="<?php echo dol_escape_htmltag($oppKanbanFilters['search']); ?>"
                   placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('OppKanbanSearchPlaceholder')); ?>">
        </span>
    </div>

    <div class="tdf-actions">
        <?php // Icons alone, like the search and remove filter buttons of the Dolibarr lists ?>
        <button type="submit" class="tdf-btn tdf-btn-icon tdf-btn-search"
                title="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>"
                aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('Search')); ?>">
            <i class="fas fa-search"></i>
        </button>
        <?php // A funnel crossed by a small cross ?>
        <a class="tdf-btn tdf-btn-icon tdf-btn-reset" href="<?php echo dol_escape_htmltag($oppKanbanResetUrl); ?>"
           title="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>"
           aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('RemoveFilter')); ?>">
            <span class="tdf-icon-filter-remove" aria-hidden="true">
                <i class="fas fa-filter"></i>
                <i class="fas fa-times"></i>
            </span>
        </a>
    </div>
</form>
