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
 * \file    core/tpl/view/eventpro/eventpro_opportunity_context.tpl.php
 * \ingroup reedcrm
 * \brief   The opportunity an event or a reminder is added to, on top of both forms of the relaunch widget
 *          (view_eventpro_actioncomm.tpl.php, view_eventpro_reminder.tpl.php): its label, then its probability and
 *          its amount, edited on a click (eventpro.js, bindModalContentEvents). Nothing for another object.
 *          Expects $object and $langs.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $conf, $langs;

if ($object->element !== 'project' || empty($object->usage_opportunity)) {
    return;
}

$oppAmount  = (float) $object->opp_amount;
$oppPercent = (float) $object->opp_percent;
?>
<div class="eventpro-opp-context">
    <img src="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/img/reedcrm.png', 1)); ?>" class="eventpro-opp-context__logo" alt="ReedCRM">
    <div class="eventpro-opp-context__body">
        <div class="eventpro-opp-context__label">
            <span class="eventpro-opp-context__name"><?php echo dol_escape_htmltag($langs->trans('Label')); ?> :</span>
            <strong><?php echo dol_escape_htmltag($object->title); ?></strong>
        </div>
        <div class="eventpro-opp-context__opp">
            <span class="inline-edit-proj-percent" data-project-id="<?php echo (int) $object->id; ?>" data-val="<?php echo $oppPercent; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityProbability')); ?>"><?php echo price2num($oppPercent, 1); ?> %</span>
            <span class="eventpro-opp-context__sep">·</span>
            <span class="inline-edit-proj-amount" data-project-id="<?php echo (int) $object->id; ?>" data-val="<?php echo $oppAmount; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityAmount')); ?>"><?php echo price($oppAmount, 0, $langs, 1, -1, -1, $conf->currency); ?></span>
        </div>
    </div>
</div>
