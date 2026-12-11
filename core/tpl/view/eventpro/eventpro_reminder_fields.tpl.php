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
 * \file    core/tpl/view/eventpro/eventpro_reminder_fields.tpl.php
 * \ingroup reedcrm
 * \brief   Fields of a reminder - who, what, type, when and how long - shared by the direct reminder form
 *          (view_eventpro_reminder.tpl.php), the reminder of the complete event form
 *          (view_eventpro_actioncomm_note.tpl.php) and the one of the quick close modal
 *          (reedcrm_event_quick_close_modal.tpl.php), so that all of them read the same.
 *          On the desktop each box carries its picto; the App titles each field instead (eventpro-app-only).
 *          Expects $form, $langs, $user and:
 *          - $reminderFormName         id of the form, which selectDate() drives its hidden inputs through
 *          - $reminderTypeName         name of the type radios (actioncode, or reminder_actioncode beside an event)
 *          - $reminderTypeCode         type checked
 *          - $reminderDate             date offered
 *          - $reminderTitlePlaceholder placeholder of the subject
 *          - $reminderAutofocus        whether the subject takes the focus
 *          and optionally:
 *          - $reminderFieldPrefix      prefix of the ids and names of the fields (reminder_ by default): the quick
 *                                      close modal lies in the footer of pages holding a reminder form of their own
 *          - $reminderTitleMaxLength   most characters of the subject, counted under it rather than cut while typing
 *          - $reminderMentionable      whether the subject takes "@" mentions and the "/" type (#851): only the forms
 *                                      posting to eventpro_actions.tpl.php, which saves them
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

// Not loaded by every host page, and a missing date.lib.php only shows up at runtime
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

global $langs, $user;

$reminderFieldPrefix    = !empty($reminderFieldPrefix) ? $reminderFieldPrefix : 'reminder_';
$reminderTitleMaxLength = !empty($reminderTitleMaxLength) ? (int) $reminderTitleMaxLength : 0;
$reminderTitleName      = $reminderFieldPrefix . 'title';
$reminderUserName       = $reminderFieldPrefix . 'user_id';

$reminderShortcuts = [
    1 => ['picto' => 'arrow-right', 'label' => 'RelaunchInOneDay'],
    3 => ['picto' => 'angle-double-right', 'label' => 'RelaunchInThreeDays'],
    7 => ['picto' => 'calendar-week', 'label' => 'RelaunchInOneWeek'],
];
?>

<div class="reedcrm-reminder-field">
    <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-user reedcrm-reminder-label-picto"></i><?php echo $langs->trans('RelaunchWho'); ?></span>
    <label for="<?php echo $reminderUserName; ?>" class="reedcrm-reminder-box">
        <span class="reedcrm-reminder-box-picto"><?php echo img_picto('', 'user'); ?></span>
        <?php echo $form->select_dolusers(GETPOSTISSET($reminderUserName) ? GETPOSTINT($reminderUserName) : $user->id, $reminderUserName, 0, null, 0, '', '', 0, 0, 0, '', 0, '', 'minwidth200 maxwidth300'); ?>
    </label>
</div>

<div class="reedcrm-reminder-field">
    <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-pen reedcrm-reminder-label-picto"></i><?php echo $langs->trans('RelaunchWhat'); ?></span>
    <label for="<?php echo $reminderTitleName; ?>" class="reedcrm-reminder-box">
        <span class="fas fa-pen reedcrm-reminder-box-picto"></span>
        <input type="text" id="<?php echo $reminderTitleName; ?>" name="<?php echo $reminderTitleName; ?>" class="noborderfocus<?php echo !empty($reminderMentionable) ? ' reedcrm-mention-field' : ''; ?>"<?php echo !empty($reminderMentionable) ? ' autocomplete="off"' : ''; ?><?php echo $reminderTitleMaxLength > 0 ? ' data-max-length="' . $reminderTitleMaxLength . '"' : ' maxlength="255"'; ?><?php echo !empty($reminderAutofocus) ? ' autofocus' : ''; ?>
               aria-label="<?php echo dol_escape_htmltag($langs->trans('RelaunchWhat')); ?>"
               placeholder="<?php echo dol_escape_htmltag($reminderTitlePlaceholder); ?>"
               value="<?php echo dol_escape_htmltag(GETPOSTISSET($reminderTitleName) ? GETPOST($reminderTitleName) : ''); ?>">
    </label>
    <?php if ($reminderTitleMaxLength > 0) : ?>
        <span id="<?php echo $reminderTitleName; ?>_counter" class="reedcrm-reminder-title-counter" aria-live="polite"></span>
    <?php endif; ?>
</div>

<div class="reedcrm-reminder-field">
    <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-tags reedcrm-reminder-label-picto"></i><?php echo $langs->trans('Type'); ?></span>
    <?php
    $typeChoicesSelected = $reminderTypeCode;
    $typeChoicesClass    = 'reedcrm-reminder-type-choices-reminder';
    $typeChoicesName     = $reminderTypeName;
    require __DIR__ . '/eventpro_type_choices.tpl.php';
    // The event form includes the chips of its own type: they keep their default name
    unset($typeChoicesName);
    ?>
</div>

<div class="reedcrm-reminder-field reedcrm-reminder-when">
    <span class="eventpro-field-title eventpro-app-only"><i class="far fa-clock reedcrm-reminder-label-picto"></i><?php echo $langs->trans('RelaunchWhen'); ?></span>
    <div class="reedcrm-reminder-shortcuts">
        <?php foreach ($reminderShortcuts as $shortcutDays => $shortcut) : ?>
            <button type="button" class="reedcrm-reminder-shortcut" data-days="<?php echo (int) $shortcutDays; ?>">
                <i class="fas fa-<?php echo $shortcut['picto']; ?>"></i><?php echo $langs->trans($shortcut['label']); ?>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="reedcrm-reminder-box reedcrm-reminder-date">
        <span class="far fa-clock reedcrm-reminder-box-picto"></span>
        <?php echo $form->selectDate($reminderDate, $reminderFieldPrefix, 1, 1, 0, $reminderFormName, 1, 0, 0, '', '', '', '', 1, '', '', 'tzuserrel'); ?>
        <?php
        // As beside the date of the event: how long it should take
        $durationName     = $reminderFieldPrefix . 'duration';
        $durationTypeName = $reminderTypeName;
        $durationTypeCode = $reminderTypeCode;
        $durationHelp     = $langs->trans('ReminderDurationHelp');
        require __DIR__ . '/eventpro_event_duration.tpl.php';
        ?>
    </div>
</div>

<?php
// The next form including these fields keeps the default ones
unset($reminderFieldPrefix, $reminderTitleMaxLength, $reminderMentionable);
