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
 * \file    ajax/check_call_events.php
 * \ingroup reedcrm
 * \brief   Gives the call window the calls of the connected user it has not shown yet, and closes them
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
    define('NOREQUIREAJAX', '1');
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

// Global variables definitions
global $db, $langs, $user;

// Load translation files required by the page
$langs->load('reedcrm@reedcrm');

// Asked for every few seconds: the other pages of the user do not wait for this one
session_write_close();

/*
 * View
 */

top_httphead('application/json');

$calls = [];
if ($user->id > 0 && empty($user->socid) && ReedcrmCallNotification::isEnabled()) {
    $callNotification = new ReedcrmCallNotification($db);
    foreach ($callNotification->getPending((int) $user->id) as $call) {
        $number = ReedcrmCallNotification::getReadableNumber($call->caller);
        if ($call->fk_soc > 0) {
            $url = dol_buildpath('/reedcrm/view/procard.php', 1) . '?from_id=' . $call->fk_soc . '&from_type=societe';
        } elseif ($call->fk_contact > 0) {
            $url = DOL_URL_ROOT . '/contact/card.php?id=' . $call->fk_contact;
        } else {
            $url = DOL_URL_ROOT . '/societe/card.php?action=create&phone=' . urlencode($number);
        }

        // Plain texts, the window writes them as such
        $calls[] = [
            'id'      => $call->id,
            'name'    => implode(' - ', array_filter([$call->contact_name, $call->soc_name])) ?: $langs->transnoentities('UnknownContact'),
            'caller'  => $number !== '' ? $number : $langs->transnoentities('CallerHidden'),
            'date'    => dol_print_date($call->date, 'dayhour', 'tzuserrel'),
            'phone'   => reedcrm_format_phone($call->phone),
            'email'   => $call->email,
            'url'     => $url,
            'isKnown' => $call->fk_soc > 0 || $call->fk_contact > 0
        ];

        $callNotification->close($call->id, $user);
    }
}

print json_encode($calls);

$db->close();
