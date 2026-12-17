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

require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once __DIR__ . '/../class/calllist.class.php';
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

$callList = new CallList($db);
$callList->fetch($line->fk_call_list);

$contact = new Contact($db);
if (!empty($line->fk_contact)) {
    $contact->fetch($line->fk_contact);
}

saturne_load_langs();

$actioncomm                  = new ActionComm($db);
$actioncomm->type_code       = 'AC_TEL';
// Raw, as the events of the status changes: escaped where shown, an escaped label printed "&mdash;" in the agenda
$actioncomm->label           = $langs->transnoentities('CallFrom') . ' ' . $callList->label;
$actioncomm->datep           = dol_now();
$actioncomm->datef           = dol_now();
// The call is over once its button is clicked: done. ActionComm reads percentage and socid, percent and fk_soc were lost
$actioncomm->percentage      = 100;
$actioncomm->userownerid     = $user->id;
$actioncomm->authorid        = $user->id;

if (!empty($line->fk_contact)) {
    $actioncomm->socpeopleassigned[$line->fk_contact] = ['id' => $line->fk_contact, 'mandatory' => 0];
    if (!empty($contact->socid)) {
        $actioncomm->socid = $contact->socid;
    }
}

if ($line->element_type === 'propal' && !empty($line->element_id)) {
    $actioncomm->fk_element  = $line->element_id;
    $actioncomm->elementtype = 'propal';
} elseif ($line->element_type === 'project' && !empty($line->element_id)) {
    $actioncomm->fk_element  = $line->element_id;
    $actioncomm->elementtype = 'project';
    // The agenda of the project, its relaunch buttons and the last call of the line read the project here, not in the element
    $actioncomm->fk_project  = $line->element_id;
} elseif ($line->element_type === 'facture' && !empty($line->element_id)) {
    $actioncomm->fk_element  = $line->element_id;
    $actioncomm->elementtype = 'invoice';
} elseif ($line->element_type === 'societe' && !empty($line->element_id)) {
    $actioncomm->socid = (int) $line->element_id;
} elseif ($line->element_type === 'phone_call' && !empty($line->element_id)) {
    $missedCaller = reedcrm_call_list_get_missed_callers($db, [(int) $line->element_id])[(int) $line->element_id] ?? null;
    if ($missedCaller !== null) {
        $actioncomm->label      .= ' - ' . reedcrm_format_phone($missedCaller->phone);
        $actioncomm->socid       = $actioncomm->socid ?: $missedCaller->soc_id;
        $actioncomm->fk_project  = $missedCaller->project_id;
        $actioncomm->fk_element  = $callList->id;
        $actioncomm->elementtype = 'call_list@reedcrm';
    }
}

$result = $actioncomm->create($user);

if ($result <= 0) {
    echo json_encode(['success' => false, 'error' => $actioncomm->error]);
    exit;
}

// Called back from a mobile phone, which Keyyo knows nothing of: the caller leaves the missed calls to call back
if (!empty($missedCaller)) {
    $phoneCall = new ReedcrmPhoneCall($db);
    $phoneCall->linkEvent([(int) $line->element_id], (int) $actioncomm->id, (int) $actioncomm->socid, (int) $line->fk_contact);
}

// Shown at once on the card as its last call (view/frontend/pwa_call_list.php)
echo json_encode([
    'success'         => true,
    'last_call'       => $langs->transnoentities('CallListLineLastCall', dol_print_date($actioncomm->datep, 'dayhour', 'tzuser')),
    'last_call_label' => $actioncomm->label,
]);
exit;
