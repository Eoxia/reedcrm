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
 * \file    core/tpl/view/eventpro/view_eventpro_reminder.tpl.php
 * \ingroup reedcrm
 * \brief   Direct reminder form (#873): what the right-hand button of the relaunch widget opens.
 *          Deliberately short - a reminder is "who calls back, about what, when" and nothing else.
 *          The complete event form stays behind the left-hand button.
 *          Expects $object, $id, $fromType, $form and $permissiontoadd, exactly like the event form.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

// Not loaded by every host page, and a missing date.lib.php only shows up at runtime
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

global $conf, $langs, $user;

$reminderProjectId = ($object->element === 'project') ? (int) $object->id : (int) GETPOSTINT('project_id');
$reminderSocId     = ($object->element === 'societe') ? (int) $object->id : (int) ($object->socid ?? 0);
$reminderContactId = (int) (GETPOST('contactid', 'array:int')[0] ?? 0); // Contact who called, when opened from the list of the missed calls
$selectedType      = GETPOST('actioncode', 'aZ09') ?: 'AC_TEL';
$reminderDate      = GETPOSTISSET('reminder_year') ? dol_mktime(0, 0, 0, GETPOSTINT('reminder_month'), GETPOSTINT('reminder_day'), GETPOSTINT('reminder_year')) : dol_time_plus_duree(dol_now(), 1, 'd');
?>

<form action="<?php echo $_SERVER['PHP_SELF'] . '?from_id=' . $id . '&from_type=' . $fromType; ?>" method="POST" class="border" id="addreminderform">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <input type="hidden" name="action" value="add_reminder">
    <input type="hidden" name="from_id" value="<?php echo (int) $id; ?>">
    <input type="hidden" name="from_type" value="<?php echo dol_escape_htmltag($fromType); ?>">
    <input type="hidden" name="project_id" value="<?php echo $reminderProjectId; ?>">
    <input type="hidden" name="socid" value="<?php echo $reminderSocId; ?>">
    <?php if (GETPOSTINT('ticket_id') > 0) : ?>
        <input type="hidden" name="ticket_id" value="<?php echo GETPOSTINT('ticket_id'); ?>">
    <?php endif; ?>
    <?php if (GETPOSTINT('phone_call_id') > 0) : ?>
        <input type="hidden" name="phone_call_ids[]" value="<?php echo GETPOSTINT('phone_call_id'); ?>">
        <input type="hidden" name="contactid" value="<?php echo $reminderContactId; ?>">
    <?php endif; ?>
    <?php if (!empty($callListId)) : ?>
        <input type="hidden" name="call_list_id" value="<?php echo (int) $callListId; ?>">
    <?php endif; ?>

    <div id="id-container" class="template-pwa reedcrm-reminder-form">
        <?php // Title of the side modal (eventpro.js copies it there): the name of the button of the widget, as the event form ?>
        <div id="reedcrm-modal-title-data" hidden>
            <?php echo img_picto('', 'action', 'class="pictofixedwidth"'); ?>
            <?php echo dol_escape_htmltag($langs->trans('RelaunchAddDirectReminder')); ?>
            <?php if (!empty($object->ref)) : ?>
                <span class="eventpro-modal-ref"><?php echo dol_escape_htmltag($object->ref); ?></span>
            <?php endif; ?>
        </div>

        <?php // "@" mentions a colleague or a contact, "/" picks the type, in the reminder title (#851) ?>
        <?php require __DIR__ . '/eventpro_mention_config.tpl.php'; ?>
        <?php require __DIR__ . '/eventpro_opportunity_context.tpl.php'; ?>

        <?php
        // The same fields as the reminder of the complete event form
        $reminderFormName         = 'addreminderform';
        $reminderTypeName         = 'actioncode';
        $reminderTypeCode         = $selectedType;
        $reminderTitlePlaceholder = $langs->trans('RelaunchReminderTitlePlaceholder');
        $reminderAutofocus        = true;
        $reminderMentionable      = true;
        require __DIR__ . '/eventpro_reminder_fields.tpl.php';

        // What the reminder is about, on one line until a proposal is ticked: the form stays short
        $proposalsFolded = true;
        require __DIR__ . '/eventpro_proposals.tpl.php';
        ?>

        <?php if (!empty($permissiontoadd)) : ?>
            <div class="reedcrm-reminder-submit">
                <button type="submit" class="butAction">
                    <i class="far fa-bell"></i><?php echo $langs->trans('EventProAddReminder'); ?>
                </button>
            </div>
        <?php endif; ?>
    </div>
</form>
