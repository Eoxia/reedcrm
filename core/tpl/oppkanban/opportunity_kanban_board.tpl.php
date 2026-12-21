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
 * \file    core/tpl/oppkanban/opportunity_kanban_board.tpl.php
 * \ingroup reedcrm
 * \brief   Board of the opportunities, one column per step of the opportunity status, with the columns and cards of
 *          the todo board
 *
 * Rendered by view/opportunity_kanban.php (inherits its scope). Expects:
 * - $oppKanbanColumns     array     Columns from reedcrmOppKanbanGetColumns(), the empty "no step" one taken out
 * - $oppKanbanPages       array     First page of cards per column key
 * - $oppKanbanTotals      array     Totals from reedcrmOppKanbanGetTotals()
 * - $oppKanbanUsers       array     Selectable users, the sales representatives a card may be given
 * - $permissionToWrite    bool      Whether the user may move or change a card
 * - $permissionToCallList bool      Whether the user may create a call list
 * - $projectModels        array     Project templates offered on a win, from reedcrm_project_model_get_models()
 * - $langs                Translate Translation object
 */

$oppKanbanToday = dol_print_date(dol_now(), 'day');
?>

<?php if ($permissionToWrite) : ?>
    <?php // Rendered once for the whole board: the JS module copies it into the sales representative selector of the card
          // it opens on, so a card carries no user list ?>
    <div class="todo-user-options-template" id="opkUserOptions">
        <div class="todo-user-option todo-user-option-none" data-value="0" data-initial="?" data-search="<?php echo dol_escape_htmltag(dol_strtolower($langs->trans('OppKanbanNoSalesRep'))); ?>">
            <?php echo dol_escape_htmltag($langs->trans('OppKanbanNoSalesRep')); ?>
        </div>
        <?php foreach ($oppKanbanUsers as $oppKanbanUser) : ?>
            <div class="todo-user-option" data-value="<?php echo $oppKanbanUser['id']; ?>" data-initial="<?php echo dol_escape_htmltag($oppKanbanUser['initials']); ?>" data-photo="<?php echo dol_escape_htmltag($oppKanbanUser['photo']); ?>" data-search="<?php echo dol_escape_htmltag(dol_strtolower($oppKanbanUser['fullname'])); ?>">
                <?php echo dol_escape_htmltag($oppKanbanUser['fullname']); ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php // Sent with every update of the board. Outside the form of the criteria, which goes in the address of the page ?>
<input type="hidden" name="token" value="<?php echo newToken(); ?>">

<?php // Amounts written back by the JS module after a move, in the format of the page ?>
<div class="opk-board" data-editable="<?php echo $permissionToWrite ? 1 : 0; ?>"
     data-locale="<?php echo dol_escape_htmltag(str_replace('_', '-', $langs->defaultlang)); ?>"
     data-currency="<?php echo dol_escape_htmltag($conf->currency); ?>"
     data-empty-label="<?php echo dol_escape_htmltag($langs->trans('OppKanbanNoOpportunity')); ?>"
     data-load-more-label="<?php echo dol_escape_htmltag($langs->trans('TodoLoadMore', '%s')); ?>"
     data-calllist-help="<?php echo dol_escape_htmltag($langs->trans('OppKanbanCallListHelp', '%count%', '%column%')); ?>"
     data-calllist-slow="<?php echo dol_escape_htmltag($langs->trans('OppKanbanCallListSlow')); ?>"
     data-calllist-busy="<?php echo dol_escape_htmltag($langs->trans('OppKanbanCallListBusy')); ?>"
     data-today="<?php echo dol_print_date(dol_now(), '%Y-%m-%d'); ?>"
     data-late-label="<?php echo dol_escape_htmltag($langs->trans('TodoLateEvent')); ?>"
     data-late-help="<?php echo dol_escape_htmltag($langs->trans('OppKanbanLateHelp')); ?>"
     data-no-salesrep-label="<?php echo dol_escape_htmltag($langs->trans('OppKanbanNoSalesRep')); ?>"
     data-error-label="<?php echo dol_escape_htmltag($langs->trans('OppKanbanSaveError')); ?>">
    <?php foreach ($oppKanbanColumns as $column) :
        $columnKey       = $column['key'];
        $columnCards     = $oppKanbanPages[$columnKey] ?? [];
        $columnTotals    = $oppKanbanTotals[$columnKey];
        $columnRemaining = max(0, (int) $columnTotals['count'] - count($columnCards));
    ?>
        <div class="todo-column opk-column opk-tone-<?php echo $column['tone']; ?>" data-column="<?php echo dol_escape_htmltag($columnKey); ?>"
             data-kind="<?php echo $column['kind']; ?>" data-status-id="<?php echo (int) $column['id']; ?>"
             data-percent="<?php echo $column['percent'] !== null ? (int) $column['percent'] : ''; ?>"
             data-count="<?php echo (int) $columnTotals['count']; ?>"
             data-amount="<?php echo (float) $columnTotals['amount']; ?>" data-weighted="<?php echo (float) $columnTotals['weighted']; ?>">
            <div class="todo-column-header opk-column-header">
                <span class="todo-column-title"><?php echo dol_escape_htmltag($column['label']); ?></span>
                <?php if ($column['percent'] !== null) : ?>
                    <span class="opk-column-percent"><?php echo (int) $column['percent']; ?> %</span>
                <?php endif; ?>
                <span class="todo-column-count"><?php echo (int) $columnTotals['count']; ?></span>
                <?php // Every opportunity of the column, as the criteria show it, goes into a new call list: a phone with the
                      // "+", which alone read as adding an opportunity ?>
                <?php if ($permissionToCallList) : ?>
                    <button type="button" class="opk-column-calllist" data-column="<?php echo dol_escape_htmltag($columnKey); ?>"
                            data-column-label="<?php echo dol_escape_htmltag($column['label']); ?>"
                            data-default-label="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('OppKanbanCallListDefaultLabel', $column['label'], $oppKanbanToday)); ?>"
                            title="<?php echo dol_escape_htmltag($langs->trans('OppKanbanCreateCallList')); ?>"
                            aria-label="<?php echo dol_escape_htmltag($langs->trans('OppKanbanCreateCallList')); ?>"
                            <?php echo empty($columnTotals['count']) ? 'disabled' : ''; ?>>
                        <span class="opk-phone-plus"><i class="fas fa-phone-alt fa-flip-horizontal"></i><i class="fas fa-plus"></i></span>
                    </button>
                <?php endif; ?>
            </div>
            <div class="opk-column-amounts">
                <span class="opk-column-amount"><?php echo reedcrmOppKanbanPrice((float) $columnTotals['amount']); ?></span>
                <span class="opk-column-separator">·</span>
                <span class="opk-column-weighted-wrapper">
                    <?php echo $langs->trans('OppKanbanWeighted', '<span class="opk-column-weighted">' . reedcrmOppKanbanPrice((float) $columnTotals['weighted']) . '</span>'); ?>
                </span>
            </div>
            <?php // The column carries how far it has been read: "load more" is only there when something is left behind it ?>
            <div class="todo-column-body opk-sortable" data-column="<?php echo dol_escape_htmltag($columnKey); ?>" data-offset="<?php echo count($columnCards); ?>">
                <?php if (empty($columnCards)) : ?>
                    <div class="todo-empty"><?php echo $langs->trans('OppKanbanNoOpportunity'); ?></div>
                <?php endif; ?>
                <?php foreach ($columnCards as $card) {
                    require __DIR__ . '/opportunity_kanban_card.tpl.php';
                } ?>
                <?php if ($columnRemaining > 0) : ?>
                    <button type="button" class="todo-load-more opk-load-more" data-remaining="<?php echo $columnRemaining; ?>">
                        <i class="fas fa-chevron-down"></i> <span class="todo-load-more-text"><?php echo $langs->trans('TodoLoadMore', $columnRemaining); ?></span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php // Pinned at the bottom of the screen, it drives the board sideways, as the one of the todo board ?>
<div class="todo-board-scrollbar" id="opkBoardScrollbar" aria-hidden="true">
    <div class="todo-board-scrollbar-inner"></div>
</div>

<?php if ($permissionToCallList) : ?>
    <?php // Opened under the "+" of a column, moved there by the JS module ?>
    <div class="opk-popover" id="opkCallListPopover" hidden>
        <form class="opk-popover-form" id="opkCallListForm">
            <div class="opk-popover-title"><span class="opk-phone-plus"><i class="fas fa-phone-alt fa-flip-horizontal"></i><i class="fas fa-plus"></i></span> <?php echo $langs->trans('NewCallList'); ?></div>
            <label class="opk-popover-label" for="opkCallListLabel"><?php echo $langs->trans('Label'); ?></label>
            <input type="text" class="flat opk-popover-input" id="opkCallListLabel" name="label" maxlength="255" autocomplete="off">
            <div class="opk-popover-help"></div>
            <div class="opk-popover-actions">
                <button type="button" class="opk-popover-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                <button type="submit" class="opk-popover-submit"><?php echo $langs->trans('OppKanbanCreateCallListSubmit'); ?></button>
            </div>
        </form>
    </div>
<?php endif; ?>

<?php if ($permissionToWrite) : ?>
    <?php // A card dropped on the lost column asks why, as the probability gauge of the project card does ?>
    <div class="opk-popover opk-popover-lost" id="opkLostPopover" hidden>
        <div class="opk-popover-title"><?php echo $langs->trans('OppKanbanWhyLost'); ?></div>
        <div class="opk-reasons">
            <?php foreach (reedcrm_get_refusal_reasons() as $reasonId => $reasonLabel) : ?>
                <button type="button" class="opk-reason" data-reason="<?php echo (int) $reasonId; ?>"><?php echo dol_escape_htmltag($reasonLabel); ?></button>
            <?php endforeach; ?>
        </div>
        <div class="opk-popover-details">
            <input type="text" class="flat opk-popover-input" id="opkLostComment" autocomplete="off"
                   placeholder="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerLostDetails')); ?>">
            <button type="button" class="opk-popover-cancel"><?php echo $langs->trans('Cancel'); ?></button>
        </div>
    </div>

    <?php // Asked beside a card moved to won, as on the project card, only when there are templates ?>
    <?php if (!empty($projectModels)) : ?>
        <div class="opk-popover opk-popover-models reedcrm-project-models" id="opkModelPopover" tabindex="-1" hidden>
            <?php require __DIR__ . '/../reedcrm_project_model_choices.tpl.php'; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
