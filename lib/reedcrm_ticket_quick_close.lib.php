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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file    lib/reedcrm_ticket_quick_close.lib.php
 * \ingroup reedcrm
 * \brief   Quick closing of a ticket from the ticket list (#1287) : who may close, and which ticket can still be closed.
 *          The status badge of such a ticket opens the modal of core/tpl/reedcrm_ticket_quick_close_modal.tpl.php.
 */

require_once DOL_DOCUMENT_ROOT . '/ticket/class/ticket.class.php';

/**
 * Whether the user may close tickets : the right asked by the close button of the ticket card (ticket/card.php, $permissiontomanage)
 *
 * @param  User $user User
 * @return bool       True when the user may close a ticket
 */
function reedcrm_ticket_user_can_close(User $user): bool
{
    if (!isModEnabled('ticket')) {
        return false;
    }

    $right = getDolGlobalString('MAIN_USE_ADVANCED_PERMS') ? $user->hasRight('ticket', 'manage_advance') : $user->hasRight('ticket', 'write');

    return $right > 0;
}

/**
 * Whether a ticket in this status can still be closed : neither solved nor abandoned yet
 *
 * @param  int  $status Status of the ticket (fk_statut)
 * @return bool         True when the ticket is still open
 */
function reedcrm_ticket_is_closable_status(int $status): bool
{
    return !in_array($status, [Ticket::STATUS_CLOSED, Ticket::STATUS_CANCELED], true);
}
