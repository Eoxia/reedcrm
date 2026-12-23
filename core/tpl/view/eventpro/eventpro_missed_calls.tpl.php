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
 * \file    core/tpl/view/eventpro/eventpro_missed_calls.tpl.php
 * \ingroup reedcrm
 * \brief   Missed calls of the third party or of the opportunity not dealt with yet, under the complete event form (desktop card, its modal
 *          and the App): the user ticks the ones the event answers, and they are linked when the event is added
 *          (add_event, eventpro_actions.tpl.php). Once the event is done, they leave the callers to call back of the
 *          telephony dashboard. Opened from another call, answered or made, the form names it above: the event is linked
 *          to it as well. Expects $object, $db, $user and $langs.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

require_once __DIR__ . '/../../../../lib/reedcrm_features.lib.php';

if (!$user->hasRight('reedcrm', 'dashboard', 'telephony') || !reedcrm_feature_enabled('telephony')) {
    return;
}

require_once __DIR__ . '/../../../../class/reedcrmtelephonydashboard.class.php';

$telephonyDashboard = new ReedcrmTelephonyDashboard($db);
$missedCallers      = $telephonyDashboard->getMissedCallersOf(
    $object->element === 'societe' ? (int) $object->id : (int) $object->socid,
    GETPOSTINT('phone_call_id'),
    $object->element === 'project' ? (string) ($object->array_options['options_projectphone'] ?? '') : ''
);

// The call the form was opened from, unless it is one of the missed calls below
$openedCall = '';
if (GETPOSTINT('phone_call_id') > 0 && empty(array_filter(array_column($missedCallers, 'requested')))) {
    $openedCall = $telephonyDashboard->getCallSummary(GETPOSTINT('phone_call_id'));
}
if ($openedCall !== '') : ?>
<div>
    <div class="eventpro-opened-call">
        <i class="fas fa-phone"></i>
        <span><?php echo dol_escape_htmltag($langs->transnoentities('TelephonyNoteLinked', $openedCall)); ?></span>
        <input type="hidden" name="phone_call_ids[]" value="<?php echo GETPOSTINT('phone_call_id'); ?>">
    </div>
</div>
<?php endif;

if (empty($missedCallers)) {
    return;
}

// Kept ticked when the form comes back with an error, and ticked at once from the list of the missed calls
$callTicked = array_map('intval', GETPOST('phone_call_ids', 'array:int'));
foreach ($missedCallers as $missedCaller) {
    if ($missedCaller->requested) {
        $callTicked[] = $missedCaller->id;
    }
}
$callTickedNb  = count(array_intersect(array_unique($callTicked), array_column($missedCallers, 'id')));
$callTickedTpl = $langs->trans('TelephonyMissedCallsTicked', '%s');

// Same block as the relaunches to close above it (eventpro_close_todo_events.tpl.php, eventpro.js), but unfolded: a
// third party seldom has more than one or two callers waiting, and the event may well be the answer to them
?>
<div>
<div class="eventpro-close-todo eventpro-missed-calls is-open" data-ticked-label="<?php echo dol_escape_htmltag($callTickedTpl); ?>">
    <button type="button" class="eventpro-close-todo__toggle" aria-expanded="true" aria-controls="eventpro-missed-calls-body">
        <i class="fas fa-phone-slash eventpro-close-todo__picto"></i>
        <span class="eventpro-close-todo__title"><?php echo $langs->trans('TelephonyMissedCallsTitle'); ?></span>
        <span class="eventpro-close-todo__badges">
            <span class="eventpro-close-todo__count"><?php echo count($missedCallers); ?></span>
            <span class="eventpro-close-todo__ticked"<?php echo $callTickedNb > 0 ? '' : ' hidden'; ?>><?php echo str_replace('%s', (string) $callTickedNb, $callTickedTpl); ?></span>
        </span>
        <i class="fas fa-chevron-down eventpro-close-todo__chevron"></i>
    </button>
    <div class="eventpro-close-todo__body" id="eventpro-missed-calls-body">
    <div class="eventpro-close-todo__tools">
        <span class="eventpro-close-todo__help"><?php echo $langs->trans('TelephonyMissedCallsHelp'); ?></span>
        <?php if (count($missedCallers) > 1) : ?>
            <span class="eventpro-close-todo__all">
                <input type="checkbox" class="eventpro-close-todo-all" aria-labelledby="eventpro-missed-calls-all-label">
                <span id="eventpro-missed-calls-all-label"><?php echo $langs->trans('RelaunchCloseTodoAll'); ?></span>
            </span>
        <?php endif; ?>
    </div>
    <div class="eventpro-close-todo__list">
        <?php foreach ($missedCallers as $missedCaller) :
            $ticked = in_array($missedCaller->id, $callTicked, true);
            $who    = implode(' - ', array_filter([
                $missedCaller->marketing ? $langs->transnoentities('TelephonyMarketing') : '',
                $missedCaller->contact,
                $missedCaller->lines,
                $missedCaller->nb > 1 ? $langs->trans('TelephonyMissedCallAttempts', $missedCaller->nb) : ''
            ])); ?>
            <div class="eventpro-close-todo__item<?php echo $ticked ? ' is-checked' : ''; ?>">
                <input type="checkbox" class="eventpro-close-todo-event" name="phone_call_ids[]" value="<?php echo $missedCaller->id; ?>"
                       aria-labelledby="eventpro-missed-call-label-<?php echo $missedCaller->id; ?>"<?php echo $ticked ? ' checked' : ''; ?>>
                <i class="fas fa-phone reedcrm-relaunch-type-picto reedcrm-relaunch-type-call"></i>
                <span class="eventpro-close-todo__what">
                    <span class="eventpro-close-todo__label" id="eventpro-missed-call-label-<?php echo $missedCaller->id; ?>"><?php echo dol_escape_htmltag($missedCaller->number); ?></span>
                    <span class="eventpro-close-todo__who"><?php echo dol_escape_htmltag($who); ?></span>
                </span>
                <span class="eventpro-close-todo__when"><?php echo dol_print_date($missedCaller->last, 'dayhour', 'tzuserrel'); ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    </div>
</div>
</div>
