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
 * \file    core/tpl/oppkanban/opportunity_kanban_title.tpl.php
 * \ingroup reedcrm
 * \brief   Title of the opportunity board: totals of the board, switch to the list, new opportunity
 *
 * Rendered by view/opportunity_kanban.php (inherits its scope). Expects:
 * - $title           string    Title of the page
 * - $oppKanbanTotals array     Totals from reedcrmOppKanbanGetTotals()
 * - $langs           Translate Translation object
 * - $user            User      Connected user
 */

// The list of the opportunities the board is the other view of, and the page creating one
$oppKanbanListUrl = dol_buildpath('/saturne/view/saturne_list.php', 1) . '?object_type=project&search_usage_opportunity=1&mainmenu=reedcrm&leftmenu=opportunities';
$oppKanbanNewUrl  = dol_buildpath('/reedcrm/view/quickcreation.php', 1) . '?mainmenu=reedcrm&leftmenu=quickcreation';

$oppKanbanTitleButtons  = dolGetButtonTitle($langs->trans('ViewList'), '', 'fa fa-bars imgforviewmode', $oppKanbanListUrl, '', 1, ['morecss' => 'reposition']);
$oppKanbanTitleButtons .= dolGetButtonTitle($langs->trans('ViewKanban'), '', 'fa fa-th imgforviewmode', $_SERVER['PHP_SELF'], '', 2, ['morecss' => 'reposition']);
$oppKanbanTitleButtons .= dolGetButtonTitleSeparator();
$oppKanbanTitleButtons .= dolGetButtonTitle($langs->trans('OppKanbanNewOpportunity'), '', 'fa fa-plus-circle', $oppKanbanNewUrl, '', $user->hasRight('projet', 'creer') ? 1 : 0);

print load_fiche_titre($title, $oppKanbanTitleButtons, 'project');
?>

<?php // Read as one sentence, the weighted amount being the amount times the probability of each opportunity ?>
<div class="opk-summary" data-amount="<?php echo (float) $oppKanbanTotals['total']['amount']; ?>" data-weighted="<?php echo (float) $oppKanbanTotals['total']['weighted']; ?>">
    <?php echo $langs->trans(
        $oppKanbanTotals['total']['count'] > 1 ? 'OppKanbanSummary' : 'OppKanbanSummaryOne',
        '<span class="opk-summary-count">' . ((int) $oppKanbanTotals['total']['count']) . '</span>',
        '<span class="opk-summary-amount">' . reedcrmOppKanbanPrice((float) $oppKanbanTotals['total']['amount']) . '</span>',
        '<span class="opk-summary-weighted">' . reedcrmOppKanbanPrice((float) $oppKanbanTotals['total']['weighted']) . '</span>'
    ); ?>
</div>
