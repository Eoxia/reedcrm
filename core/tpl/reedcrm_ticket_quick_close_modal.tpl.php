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
 * \file    core/tpl/reedcrm_ticket_quick_close_modal.tpl.php
 * \ingroup reedcrm
 * \brief   Quick close modal of the ticket list (#1287), opened by the status badge of an open ticket, the way the status
 *          of a to-do event opens its own (reedcrm_event_quick_close_modal.tpl.php, whose look it shares).
 *          Loaded by the printCommonFooter hook ; js/modules/ticket_quick_close.js drives it.
 *
 * Variables set by the caller :
 *   $ticketQuickCloseLines array<int,array{ref:string,subject:string}> Open tickets of the list, by ID
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

global $langs;

// saturne_asset_full_url() used by the assets printed below: without a version, the browser keeps serving the previous release
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';

// The wpeo framework is not loaded on native Dolibarr pages, the modal needs it to display
?>
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/temp-framework.css')); ?>">
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')); ?>">

<div id="reedcrm-ticket-quick-close-config" hidden
     data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/ticket_quick_close.php', 1)); ?>"
     data-token="<?php echo dol_escape_htmltag(newToken()); ?>"
     data-tickets="<?php echo dol_escape_htmltag((string) json_encode((object) ($ticketQuickCloseLines ?? []))); ?>"
     data-trans-tooltip="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('TicketQuickCloseTooltip')); ?>"
     data-trans-error="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('TicketQuickCloseError')); ?>"></div>

<?php // Saturne closes any modal on a click on its backdrop, a selection released there included: the script closes this one
      // itself, only when the press started on the backdrop ?>
<div class="wpeo-modal modal-reedcrm-quick-close modal-reedcrm-ticket-quick-close modal-close-only-with-button" id="reedcrm-ticket-quick-close-modal">
    <div class="modal-container">
        <div class="modal-header">
            <h2 class="modal-title"><?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseTitle')); ?></h2>
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-content">
            <?php // Which ticket is on the table : its ref and its subject ?>
            <div class="reedcrm-ticket-quick-close-recall">
                <span class="reedcrm-ticket-quick-close-ref"></span>
                <span class="reedcrm-ticket-quick-close-subject"></span>
            </div>

            <?php // Solved or not : the two closings of the ticket card ?>
            <span class="reedcrm-quick-close-label"><?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseOutcome')); ?></span>
            <div class="reedcrm-quick-close-type-choices">
                <label class="reedcrm-quick-close-type-choice reedcrm-ticket-quick-close-solved">
                    <input type="radio" name="reedcrm-ticket-quick-close-abandon" value="0" checked>
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseSolved')); ?></span>
                </label>
                <label class="reedcrm-quick-close-type-choice reedcrm-ticket-quick-close-abandoned">
                    <input type="radio" name="reedcrm-ticket-quick-close-abandon" value="1">
                    <i class="fas fa-times-circle"></i>
                    <span><?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseAbandoned')); ?></span>
                </label>
            </div>

            <?php // Checked by default when the ticket setup asks to notify at closing, as the confirmation of the ticket card ?>
            <label class="reedcrm-quick-close-toggle">
                <input type="checkbox" id="reedcrm-ticket-quick-close-notify" class="noborderfocus" data-default="<?php echo getDolGlobalString('TICKET_NOTIFY_AT_CLOSING') ? 1 : 0; ?>">
                <span><?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseNotify')); ?></span>
            </label>
        </div>
        <div class="modal-footer">
            <button type="button" class="wpeo-button button-grey reedcrm-ticket-quick-close-cancel"><?php echo dol_escape_htmltag($langs->trans('Cancel')); ?></button>
            <button type="button" class="wpeo-button button-blue reedcrm-ticket-quick-close-confirm"><i class="fas fa-check"></i>&nbsp;<?php echo dol_escape_htmltag($langs->trans('TicketQuickCloseConfirm')); ?></button>
        </div>
    </div>
</div>

<script type="text/javascript" src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/ticket_quick_close.js')); ?>"></script>
