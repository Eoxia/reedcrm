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
 * \file    ajax/event_colleagues.php
 * \ingroup reedcrm
 * \brief   Colleagues assigned to the events of the Dolibarr timeline (#851), which only shows their owner and their
 *          contacts. Read only, JSON.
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

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once __DIR__ . '/../lib/reedcrm_mention.lib.php';

global $db, $langs, $user;

top_httphead('application/json');

if (!$user->hasRight('reedcrm', 'read') || !isModEnabled('agenda')) {
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$langs->load('reedcrm@reedcrm');

echo json_encode([
    'success'    => true,
    'label'      => $langs->transnoentities('EventColleague'),
    'colleagues' => (object) reedcrm_mention_event_colleagues($db, $user, explode(',', GETPOST('ids', 'intcomma'))),
]);
exit;
