<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/reedcrm_event_quick_close_modal.tpl.php
 * \ingroup reedcrm
 * \brief   Quick close modal for the to-do events listed by show_actions_done(),
 *          and for the event displayed alone on its own card.
 *          Loaded by the printCommonFooter hook on every page displaying one of them.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

global $db, $langs, $object, $user;

// The four relaunch types the module works with, shared with the relaunch chips, and
// saturne_asset_full_url() used by the assets printed below: without a version, the same
// stylesheet is a second cache entry the browser may serve stale.
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

// Postponement preselected in the reschedule block, set in the module configuration
$quickCloseDelayUnit   = getDolGlobalString('REEDCRM_QUICK_CLOSE_DELAY_UNIT', 'm') === 'd' ? 'd' : 'm';
$quickCloseDelayValue  = getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_VALUE', 7);
$quickCloseDelayMonths = max(1, getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_MONTHS', 1));

// Most characters the name of the rescheduled event keeps: ActionComm::create() cuts a longer one and
// ends it with "…", without a word, while the field opens on the name of the closed event, up to 255
$quickCloseNewLabelMaxLength = 128;

// On the event card the badge sits alone in the banner, the list markers the JS relies on are missing.
// The event is handed over here, a system event (percentage -1) and a done one have no progress to close.
$quickCloseCardID    = 0;
$quickCloseCardLabel = '';
$quickCloseCardType  = '';
$quickCloseCardUser  = 0;
if (is_object($object) && $object->element === 'action' && $object->id > 0
    && $object->percentage >= 0 && $object->percentage < 100) {
    // Same rule as the endpoint : all the events, or mine when I am the author or the owner
    $canQuickClose = $user->hasRight('agenda', 'allactions', 'create')
        || (($object->authorid == $user->id || $object->userownerid == $user->id) && $user->hasRight('agenda', 'myactions', 'create'));

    if ($canQuickClose) {
        $quickCloseCardID    = (int) $object->id;
        $quickCloseCardLabel = (string) $object->label;
        $quickCloseCardType  = (string) $object->type_code;
        // Someone on the event sets the reminder for themselves, anyone else for its owner
        $quickCloseCardUser  = array_key_exists((int) $user->id, (array) $object->userassigned) ? (int) $user->id : (int) $object->userownerid;
    }
}

// The wpeo framework is not loaded on native Dolibarr pages, the modal needs it to display
?>
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/temp-framework.css')); ?>">
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')); ?>">

<div id="reedcrm-quick-close-config"
     data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/quick_close_event.php', 1)); ?>"
     data-token="<?php echo dol_escape_htmltag(newToken()); ?>"
     data-default-unit="<?php echo dol_escape_htmltag($quickCloseDelayUnit); ?>"
     data-default-days="<?php echo (int) $quickCloseDelayValue; ?>"
     data-default-months="<?php echo (int) $quickCloseDelayMonths; ?>"
     data-card-event-id="<?php echo $quickCloseCardID; ?>"
     data-card-event-label="<?php echo dol_escape_htmltag($quickCloseCardLabel); ?>"
     data-card-event-type="<?php echo dol_escape_htmltag($quickCloseCardType); ?>"
     data-card-event-user="<?php echo $quickCloseCardUser; ?>"
     data-user-id="<?php echo (int) $user->id; ?>"
     data-trans-tooltip="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventTooltip')); ?>"
     data-trans-error="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventError')); ?>"
     data-trans-date-required="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventDateRequired')); ?>"
     data-trans-new-label-count="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventNewLabelCount', '%s', $quickCloseNewLabelMaxLength)); ?>"
     data-trans-new-label-too-long="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventNewLabelTooLong', $quickCloseNewLabelMaxLength)); ?>"
     data-trans-title-close="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventTitle')); ?>"
     data-trans-title-progress="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventProgressTitle')); ?>"
     data-trans-confirm-close="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventConfirm')); ?>"
     data-trans-confirm-progress="<?php echo dol_escape_htmltag($langs->trans('Save')); ?>"></div>

<?php // Saturne closes any modal on a click on its backdrop, a selection released there included: the JS of the
      // module closes this one itself, only when the press started on the backdrop ?>
<div class="wpeo-modal modal-reedcrm-quick-close modal-close-only-with-button" id="reedcrm-quick-close-modal">
    <div class="modal-container">
        <div class="modal-header">
            <h2 class="modal-title"><?php echo dol_escape_htmltag($langs->trans('QuickCloseEventTitle')); ?></h2>
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-content">
            <?php // The card of the event form (view_eventpro_actioncomm_note.tpl.php). The name of the event being closed
                  // both recalls which one it is and stays editable: a name is often only settled once the call is over ?>
            <div class="eventpro-note-card">
                <input type="text" id="reedcrm-quick-close-event-label" class="noborderfocus" maxlength="255" aria-label="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventCurrentLabel')); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventCurrentLabelPlaceholder')); ?>">
                <textarea id="reedcrm-quick-close-comment" rows="2" aria-label="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventDescription')); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventDescriptionPlaceholder')); ?>"></textarea>
            </div>

            <?php // 100% closes the event, which is what the modal is opened for. A lower percentage only records how
                  // far it went, the event stays to do. On the gauge of the probability of a project ?>
            <div class="reedcrm-reminder-field">
                <div class="reedcrm-reminder-box reedcrm-quick-close-gauge" data-level="100">
                    <span class="fas fa-chart-line reedcrm-reminder-box-picto"></span>
                    <label for="reedcrm-quick-close-percentage"><?php echo dol_escape_htmltag($langs->trans('QuickCloseEventPercentage')); ?></label>
                    <span class="reedcrm-quick-close-percentage-figure">
                        <input type="number" id="reedcrm-quick-close-percentage" class="noborderfocus reedcrm-quick-close-percentage-value" min="0" max="100" step="1" value="100">
                        <span>%</span>
                    </span>
                    <span class="reedcrm-opp-gauge-bar">
                        <span class="reedcrm-opp-gauge-fill"></span>
                        <input type="range" id="reedcrm-quick-close-percentage-range" class="reedcrm-quick-close-percentage-range" min="0" max="100" step="5" value="100" aria-label="<?php echo dol_escape_htmltag($langs->trans('QuickCloseEventPercentage')); ?>">
                    </span>
                </div>
            </div>

            <label class="eventpro-reminder-toggle">
                <input type="checkbox" id="reedcrm-quick-close-reschedule" class="noborderfocus">
                <i class="far fa-bell"></i>
                <?php echo dol_escape_htmltag($langs->trans('ScheduleReminder')); ?>
            </label>

            <?php // The fields of the reminder of the event form (view_eventpro_actioncomm_note.tpl.php): the new event is
                  // the closed one cloned, and it is set the same way. The JS fills them each time the modal opens ?>
            <div class="reminder-fields" id="reedcrm-quick-close-reminder">
                <?php
                $form                     = new Form($db);
                $reminderFormName         = '';
                $reminderFieldPrefix      = 'quick_close_';
                $reminderTypeName         = 'reedcrm-quick-close-new-type';
                $reminderTypeCode         = '';
                $reminderDate             = dol_time_plus_duree(dol_now(), $quickCloseDelayUnit === 'd' ? $quickCloseDelayValue : $quickCloseDelayMonths, $quickCloseDelayUnit);
                $reminderTitlePlaceholder = $langs->trans('RelaunchReminderTitlePlaceholder');
                $reminderTitleMaxLength   = $quickCloseNewLabelMaxLength;
                $reminderAutofocus        = false;
                require __DIR__ . '/view/eventpro/eventpro_reminder_fields.tpl.php';
                ?>
            </div>
        </div>
        <div class="modal-footer">
            <?php // One click for the call nobody answered, whatever the fields above ?>
            <?php echo reedcrm_get_voicemail_button('reedcrm-quick-close-voicemail'); ?>
            <button type="button" class="wpeo-button button-grey reedcrm-quick-close-cancel"><?php echo dol_escape_htmltag($langs->trans('Cancel')); ?></button>
            <button type="button" class="wpeo-button button-blue reedcrm-quick-close-confirm"><i class="fas fa-check"></i>&nbsp;<span class="reedcrm-quick-close-confirm-label"><?php echo dol_escape_htmltag($langs->trans('QuickCloseEventConfirm')); ?></span></button>
        </div>
    </div>
</div>

<script type="text/javascript" src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/event_quick_close.js')); ?>"></script>
