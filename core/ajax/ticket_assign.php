<?php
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
if (file_exists('../../reedcrm.main.inc.php')) {
    require_once '../../reedcrm.main.inc.php';
} elseif (file_exists('../../../reedcrm.main.inc.php')) {
    require_once '../../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../../lib/reedcrm_quicknote.lib.php';

global $db, $langs, $user;

header('Content-Type: application/json');

$action = GETPOST('action', 'alpha');
$ticket_id = GETPOSTINT('ticket_id');
$user_assign = GETPOSTINT('user_assign');

if ($action == 'save_assign' && $ticket_id > 0) {
    // Same rule as the properties of the ticket card: an internal user who reads this ticket and may edit the tickets
    $ticket = reedcrm_quicknote_fetch_object('ticket', $ticket_id);
    if (!$ticket instanceof Ticket || $user->socid > 0 || !reedcrm_quicknote_can_write($user, $ticket)) {
        echo json_encode(['success' => false, 'error' => $langs->transnoentitiesnoconv('NotEnoughPermissions')]);
        exit;
    }

    $res = $ticket->assignUser($user, $user_assign);
    if ($res >= 0) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $ticket->error]);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Bad request']);
}
