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
 * \file    core/tpl/view/eventpro/eventpro_proposals.tpl.php
 * \ingroup reedcrm
 * \brief   Open proposals of the third party, under the forms of the relaunch widget (complete event, direct reminder,
 *          App): the user ticks the ones the exchange was about, and the event is attached to them when it is added
 *          (eventpro_actions.tpl.php). Opened from a proposal (propal_id), that one is ticked. Expects $object, $db,
 *          $user and $langs, and optionally $proposalsFolded: folded until a proposal is ticked.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

require_once __DIR__ . '/../../../../lib/reedcrm_relaunch.lib.php';

global $conf;

$proposalFromId = GETPOSTINT('propal_id');

[$proposalProjectId, $proposalSocid] = reedcrm_get_relaunch_proposal_scope($object);
$relaunchProposals = reedcrm_get_relaunch_proposals($db, $user, $proposalSocid, $proposalProjectId, $proposalFromId);
if (empty($relaunchProposals)) {
    return;
}

// Kept ticked when the form comes back with an error
$proposalTicked    = GETPOSTISSET('proposal_ids') ? array_map('intval', GETPOST('proposal_ids', 'array:int')) : [$proposalFromId];
$proposalTickedNb  = count(array_intersect($proposalTicked, array_keys($relaunchProposals)));
$proposalTickedTpl = $langs->trans('RelaunchProposalsTicked', '%s');
$proposalOpen      = empty($proposalsFolded) || $proposalTickedNb > 0;

// Same block as the relaunches to close below it (eventpro_close_todo_events.tpl.php, eventpro.js)
?>
<div>
<div class="eventpro-close-todo eventpro-proposals<?php echo $proposalOpen ? ' is-open' : ''; ?>" data-ticked-label="<?php echo dol_escape_htmltag($proposalTickedTpl); ?>">
    <?php if ($proposalFromId > 0) : ?>
        <input type="hidden" name="propal_id" value="<?php echo $proposalFromId; ?>">
    <?php endif; ?>
    <button type="button" class="eventpro-close-todo__toggle" aria-expanded="<?php echo $proposalOpen ? 'true' : 'false'; ?>" aria-controls="eventpro-proposals-body">
        <i class="fas fa-file-signature eventpro-close-todo__picto"></i>
        <span class="eventpro-close-todo__title"><?php echo $langs->trans('RelaunchProposalsTitle'); ?></span>
        <span class="eventpro-close-todo__badges">
            <span class="eventpro-close-todo__count"><?php echo count($relaunchProposals); ?></span>
            <span class="eventpro-close-todo__ticked"<?php echo $proposalTickedNb > 0 ? '' : ' hidden'; ?>><?php echo str_replace('%s', (string) $proposalTickedNb, $proposalTickedTpl); ?></span>
        </span>
        <i class="fas fa-chevron-down eventpro-close-todo__chevron"></i>
    </button>
    <div class="eventpro-close-todo__body" id="eventpro-proposals-body"<?php echo $proposalOpen ? '' : ' hidden'; ?>>
    <div class="eventpro-close-todo__tools">
        <span class="eventpro-close-todo__help"><?php echo $langs->trans('RelaunchProposalsHelp'); ?></span>
        <?php if (count($relaunchProposals) > 1) : ?>
            <span class="eventpro-close-todo__all">
                <input type="checkbox" class="eventpro-close-todo-all" aria-labelledby="eventpro-proposals-all-label">
                <span id="eventpro-proposals-all-label"><?php echo $langs->trans('RelaunchCloseTodoAll'); ?></span>
            </span>
        <?php endif; ?>
    </div>
    <div class="eventpro-close-todo__list">
        <?php foreach ($relaunchProposals as $proposal) :
            $ticked = in_array($proposal['id'], $proposalTicked, true);
            $about  = implode(' - ', array_filter([$proposal['ref_client'], $proposal['project']])); ?>
            <div class="eventpro-close-todo__item<?php echo $ticked ? ' is-checked' : ''; ?>">
                <input type="checkbox" class="eventpro-close-todo-event" name="proposal_ids[]" value="<?php echo $proposal['id']; ?>"
                       aria-labelledby="eventpro-proposal-label-<?php echo $proposal['id']; ?>"<?php echo $ticked ? ' checked' : ''; ?>>
                <?php echo img_picto('', 'propal', 'class="reedcrm-relaunch-type-picto"'); ?>
                <span class="eventpro-close-todo__what">
                    <span class="eventpro-close-todo__label" id="eventpro-proposal-label-<?php echo $proposal['id']; ?>"><?php echo dol_escape_htmltag($proposal['ref']) . ' - ' . price($proposal['total_ht'], 0, $langs, 1, -1, 2, $conf->currency) . ' ' . $langs->trans('HT'); ?></span>
                    <?php if ($about !== '') : ?>
                        <span class="eventpro-close-todo__who"><?php echo dol_escape_htmltag($about); ?></span>
                    <?php endif; ?>
                </span>
                <span class="eventpro-close-todo__when"><?php echo dol_print_date($proposal['date'], 'day'); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    </div>
</div>
</div>
