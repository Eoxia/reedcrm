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
 * \file    core/tpl/view/eventpro/eventpro_voicemail.tpl.php
 * \ingroup reedcrm
 * \brief   "Voicemail" button of the complete event form (desktop card, its modal and the App), near its top: one click logs
 *          the call nobody answered, counts its minutes and puts it back to the next working day (add_event,
 *          eventpro_actions.tpl.php). The hidden field tells it from the button that adds the event (eventpro.js).
 *          Expects $permissiontoadd and $currentTab, and $eventProTask when the form adds a task.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

// The other tabs hold a form of their own, and a task is not a call
if (empty($permissiontoadd) || $currentTab !== 'note' || !empty($eventProTask)) {
    return;
}
?>
<div class="eventpro-voicemail">
    <input type="hidden" name="voicemail" value="0">
    <?php echo reedcrm_get_voicemail_button('eventpro-voicemail-submit'); ?>
</div>
