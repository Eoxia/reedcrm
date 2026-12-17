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
 * \file    webhook/keyyo_webhook.php
 * \ingroup reedcrm
 * \brief   Receives the calls Keyyo notifies, each time their state changes: they feed the statistics, the call list of the
 *          missed calls, and the call window of the called user
 */

if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', '1');
}
if (!defined('NOLOGIN')) {
    define('NOLOGIN', '1');
}

// Load Dolibarr environment
if (file_exists(__DIR__ . '/../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../saturne/saturne.main.inc.php';
} elseif (file_exists(__DIR__ . '/../../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../../saturne/saturne.main.inc.php';
} else {
    die('Include of saturne main fails: install Saturne next to this module (same parent folder, usually custom/; if this module is a symbolic link, next to its target)');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../class/reedcrmcallnotification.class.php';
require_once __DIR__ . '/../class/reedcrmmissedcalllist.class.php';
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';

// Global variables definitions
global $db;

// Initialize technical objects
$callNotification = new ReedcrmCallNotification($db);
$missedCallList   = new ReedcrmMissedCallList($db);
$phoneCall        = new ReedcrmPhoneCall($db);

/*
 * Actions
 */

header('Content-Type: text/plain; charset=utf-8');

// The token is only read in the address, where it was pasted with it. It is never written in the log
if (!ReedcrmCallNotification::isTokenValid(is_string($_GET['token'] ?? null) ? $_GET['token'] : '')) {
    $callNotification->log('Refused, wrong token, from ' . getUserRemoteIP());
    http_response_code(403);
    exit;
}

$notification = ReedcrmCallNotification::readNotification((string) file_get_contents('php://input', false, null, 0, 65536), $_POST, $_GET);
$outcome      = [];

// Statistics: every state of the call is recorded, on the line that notifies it
$phoneCallId = $phoneCall->recordNotification($notification, dol_now());
if ($phoneCallId > 0) {
    $outcome[] = 'call ' . $phoneCallId;

    // Call list: the caller enters it once the call is missed, and is told called once reached
    if ($missedCallList->syncCall($phoneCallId) < 0) {
        $outcome[] = 'call list not updated: ' . $missedCallList->error;
    }
} else {
    $outcome[] = $phoneCallId < 0 ? 'call not recorded: ' . $phoneCall->error : 'no line or no reference, call not recorded';
}

// Only the call window closes the event of a call, when showing it: disabled, the event would stay to do in the agenda
if (ReedcrmCallNotification::isEnabled() && ReedcrmCallNotification::isCallStart($notification)) {
    $eventId   = $callNotification->create($notification['caller'], $notification['callee']);
    $outcome[] = $eventId > 0 ? 'event ' . $eventId : ($eventId < 0 ? 'event not created: ' . $callNotification->error : 'no user has the called number');
}

$callNotification->log(json_encode(array_filter($notification), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ' -> ' . implode(', ', $outcome));

print 'OK';

$db->close();
