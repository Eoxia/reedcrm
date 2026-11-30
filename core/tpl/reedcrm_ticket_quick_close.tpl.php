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
 * \file    core/tpl/reedcrm_ticket_quick_close.tpl.php
 * \ingroup reedcrm
 * \brief   Settings of the quick closing of tickets from a list (#1287), read by js/modules/ticket_quick_close.js.
 *
 * Variables set by the caller :
 *   $ticketQuickCloseRefresh     string Selector of the part of the page fetched again and swapped after a closing
 *   $ticketQuickCloseRefreshForm bool   True when that part is a form posting its filters (native list), sent again as it is
 *   $ticketQuickCloseLoadScript  bool   True on a page the module bundle never reaches (native list) : the script comes alone
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

global $langs;

// saturne_asset_full_url() used by the script printed below: without a version, the browser keeps serving the previous release
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';
?>
<div id="reedcrm-ticket-quick-close-config" hidden
     data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/ticket_quick_close.php', 1)); ?>"
     data-token="<?php echo dol_escape_htmltag(newToken()); ?>"
     data-refresh="<?php echo dol_escape_htmltag($ticketQuickCloseRefresh ?? ''); ?>"
     data-refresh-form="<?php echo !empty($ticketQuickCloseRefreshForm) ? 1 : 0; ?>"
     data-trans-confirm-many="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('TicketQuickCloseConfirmMany', '%s')); ?>"
     data-trans-none-selected="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('TicketQuickCloseNoneSelected')); ?>"
     data-trans-error="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('TicketQuickCloseError')); ?>"></div>
<?php if (!empty($ticketQuickCloseLoadScript)) { ?>
<script type="text/javascript" src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/ticket_quick_close.js')); ?>"></script>
<?php }
