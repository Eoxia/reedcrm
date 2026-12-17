<?php
/* Copyright (C) 2025-2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/reedcrm_call_window.tpl.php
 * \ingroup reedcrm
 * \brief   Settings of the call window (js/modules/call_notifications.js). Loaded by the printCommonFooter hook on every page
 *          of a connected user, unless the window is disabled.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

global $langs;

require_once __DIR__ . '/../../class/reedcrmcallnotification.class.php';

$langs->load('reedcrm@reedcrm');

$callWindowSettings = [
    'check-url'           => dol_buildpath('/reedcrm/ajax/check_call_events.php', 1),
    'frequency'           => ReedcrmCallNotification::boundFrequency(getDolGlobalInt('REEDCRM_CALL_CHECK_FREQUENCY')),
    'auto-open'           => getDolGlobalInt('REEDCRM_AUTO_OPEN_CONTACT'),
    'open-new-tab'        => getDolGlobalInt('REEDCRM_OPEN_IN_NEW_TAB', 1),
    'trans-incoming-call' => $langs->transnoentities('IncomingCall'),
    'trans-caller'        => $langs->transnoentities('Caller'),
    'trans-date'          => $langs->transnoentities('CallDate'),
    'trans-phone'         => $langs->transnoentities('Phone'),
    'trans-email'         => $langs->transnoentities('Email'),
    'trans-view'          => $langs->transnoentities('ViewContact'),
    'trans-create'        => $langs->transnoentities('CallCreateThirdParty')
];
?>
<div id="reedcrm-call-config" hidden<?php foreach ($callWindowSettings as $name => $value) {
    echo ' data-' . $name . '="' . dol_escape_htmltag((string) $value) . '"';
} ?>></div>
<script src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/call_notifications.js')); ?>"></script>
