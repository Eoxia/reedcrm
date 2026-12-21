<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    ajax/search_caller_contacts.php
 * \ingroup reedcrm
 * \brief   Contacts the number of a caller may be added to, found while the user types (view/caller_contact.php)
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

// Load ReedCRM libraries
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['companies']);

// Get parameters
$number     = ReedcrmPhoneCall::normalizeNumber(GETPOST('number', 'alphanohtml'));
$term       = GETPOST('term', 'alphanohtml');
$backtopage = GETPOST('backtopage', 'alpha');

// Security check - The one of view/caller_contact.php
$permissionToAdd = $user->hasRight('societe', 'contact', 'creer') && empty($user->socid);
saturne_check_access($permissionToAdd && strlen($number) >= ReedcrmPhoneCall::MATCH_DIGITS);

/*
 * View
 */

top_httphead();

require __DIR__ . '/../core/tpl/reedcrm_caller_contact_matches.tpl.php';

$db->close();
