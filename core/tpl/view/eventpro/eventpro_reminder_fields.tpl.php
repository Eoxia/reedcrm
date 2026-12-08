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
 * \brief   Fields of a reminder - what, type, when, who - shared by the direct reminder form
 *          (view_eventpro_reminder.tpl.php) and the reminder of the complete event form
 *          (view_eventpro_actioncomm_note.tpl.php), so that both read the same.
 *          On the desktop each box carries its picto; the App titles each field instead (eventpro-app-only).
 *          Expects $form, $langs, $user and:
 *          - $reminderFormName         id of the form, which selectDate() drives its hidden inputs through
 *          - $reminderTypeName         name of the type radios (actioncode, or reminder_actioncode beside an event)
 *          - $reminderTypeCode         type checked
 *          - $reminderDate             date offered
 *          - $reminderTitlePlaceholder placeholder of the subject
 *          - $reminderAutofocus        whether the subject takes the focus
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

// Not loaded by every host page, and a missing date.lib.php only shows up at runtime
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

global $langs, $user;

$reminderShortcuts = [
    1 => ['picto' => 'arrow-right', 'label' => 'RelaunchInOneDay'],
    3 => ['picto' => 'angle-double-right', 'label' => 'RelaunchInThreeDays'],
    7 => ['picto' => 'calendar-week', 'label' => 'RelaunchInOneWeek'],
];
?>

<div class="reedcrm-reminder-field">
    <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-pen reedcrm-reminder-label-picto"></i><?php echo $langs->trans('RelaunchWhat'); ?></span>
    <label for="reminder_title" class="reedcrm-reminder-box">
        <span class="fas fa-pen reedcrm-reminder-box-picto"></span>
        <input type="text" id="reminder_title" name="reminder_title" class="noborderfocus" maxlength="255"<?php echo !empty($reminderAutofocus) ? ' autofocus' : ''; ?>
               aria-label="<?php echo dol_escape_htmltag($langs->trans('RelaunchWhat')); ?>"
               placeholder="<?php echo dol_escape_htmltag($reminderTitlePlaceholder); ?>"
               value="<?php echo dol_escape_htmltag(GETPOSTISSET('reminder_title') ? GETPOST('reminder_title') : ''); ?>">
    </label>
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
        <?php echo $form->selectDate($reminderDate, 'reminder_', 1, 1, 0, $reminderFormName, 1, 0, 0, '', '', '', '', 1, '', '', 'tzuserrel'); ?>
    </div>
</div>

<div class="reedcrm-reminder-field">
    <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-user reedcrm-reminder-label-picto"></i><?php echo $langs->trans('RelaunchWho'); ?></span>
    <label for="reminder_user_id" class="reedcrm-reminder-box">
        <span class="reedcrm-reminder-box-picto"><?php echo img_picto('', 'user'); ?></span>
        <?php echo $form->select_dolusers(GETPOSTISSET('reminder_user_id') ? GETPOSTINT('reminder_user_id') : $user->id, 'reminder_user_id', 0, null, 0, '', '', 0, 0, 0, '', 0, '', 'minwidth200 maxwidth300'); ?>
    </label>
</div>
