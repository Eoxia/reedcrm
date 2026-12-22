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
 * \file    ajax/create_call_actioncomm.php
 * \ingroup reedcrm
 * \brief   Creates an ActionComm (phone call) for a CallListLine via AJAX POST.
 */

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once __DIR__ . '/../class/calllistline.class.php';
require_once __DIR__ . '/../lib/reedcrm_call_list.lib.php';
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

global $db, $langs, $user;

header('Content-Type: application/json');

if (!getDolGlobalInt('REEDCRM_CALL_LIST_CREATE_ACTIONCOMM')) {
    echo json_encode(['success' => false, 'error' => 'Feature disabled']);
    exit;
}

if (!$user->hasRight('reedcrm', 'call_list', 'write')) {
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$lineId = GETPOSTINT('line_id');

if ($lineId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid line_id']);
    exit;
}

$line = new CallListLine($db);
if ($line->fetch($lineId) <= 0) {
    echo json_encode(['success' => false, 'error' => 'Line not found']);
    exit;
}

saturne_load_langs();

$result = reedcrm_call_list_record_call($db, $user, $line);

if (!$result['success']) {
    echo json_encode(['success' => false, 'error' => $result['error']]);
    exit;
}

$actioncomm = $result['event'];

// Shown at once on the card as its last call (view/frontend/pwa_call_list.php)
echo json_encode([
    'success'         => true,
    'last_call'       => $langs->transnoentities('CallListLineLastCall', dol_print_date($actioncomm->datep, 'dayhour', 'tzuser')),
    'last_call_label' => $actioncomm->label,
]);
exit;
