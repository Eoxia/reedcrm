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
 * \file    ajax/ticket_quick_close.php
 * \ingroup reedcrm
 * \brief   Quick closing of tickets from the lists (#1287), one ticket or a selection. Each one is closed as solved, the way
 *          the close button of the ticket card does it : status, closing date, TICKET_CLOSE trigger (event in the history,
 *          notifications), the customer being notified as TICKET_NOTIFY_AT_CLOSING proposes it by default. Answers what was
 *          closed and what was not ; the page then refreshes its list in place.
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

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_ticket_quick_close.lib.php';

global $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['ticket', 'errors', 'reedcrm@reedcrm']);

// Every message goes into the page as text, never as HTML: no entity encoding (transnoentitiesnoconv)
top_httphead('application/json');

// What the core prints while closing would break the JSON : held, then dropped before the answer. Seen with display_errors
// on : Ticket::listeContact() of Dolibarr 24 warns about the phone of the internal contacts, called by the closing trigger
ob_start();
$outputLevel = ob_get_level();

/**
 * Send the answer, alone : whatever was printed before it is dropped
 *
 * @param  array<string,mixed> $answer      Answer
 * @param  int                 $outputLevel Level of the output buffer opened for the answer
 * @return void
 */
function reedcrm_ticket_quick_close_answer(array $answer, int $outputLevel)
{
    while (ob_get_level() >= $outputLevel && ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode($answer);
}

/**
 * Stop with an error the page shows in a notification
 *
 * @param  string $error       Translated message
 * @param  int    $outputLevel Level of the output buffer opened for the answer
 * @return void
 */
function reedcrm_ticket_quick_close_fail(string $error, int $outputLevel)
{
    reedcrm_ticket_quick_close_answer(['success' => false, 'closed' => [], 'message' => '', 'errors' => [$error]], $outputLevel);
    exit;
}

// A closing writes, it never rides on a GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    reedcrm_ticket_quick_close_fail('Method not allowed', $outputLevel);
}
if (GETPOST('token', 'alpha') !== currentToken()) {
    reedcrm_ticket_quick_close_fail($langs->transnoentitiesnoconv('ErrorBadValueForParameter', 'token', 'CSRF'), $outputLevel);
}
if (!reedcrm_ticket_user_can_close($user)) {
    reedcrm_ticket_quick_close_fail($langs->transnoentitiesnoconv('NotEnoughPermissions'), $outputLevel);
}

$ticketIds = array_values(array_unique(array_filter(array_map('intval', (array) GETPOST('ids', 'array:int')), function ($ticketId) {
    return $ticketId > 0;
})));
if (empty($ticketIds)) {
    reedcrm_ticket_quick_close_fail($langs->transnoentitiesnoconv('ErrorBadParameters'), $outputLevel);
}

// Who is told about the closing : the choice the confirmation of the ticket card selects by default (all the contacts of the
// third party or nobody), the list offering no question
$notifyContact = getDolGlobalString('TICKET_NOTIFY_AT_CLOSING') ? -2 : -3;

$closed = [];
$errors = [];
foreach ($ticketIds as $ticketId) {
    $ticket = new Ticket($db);
    // fetch() keeps to the tickets of the entities the user can see
    if ($ticket->fetch($ticketId) <= 0) {
        $errors[] = $langs->transnoentitiesnoconv('ErrorRecordNotFound') . ' (#' . $ticketId . ')';
        continue;
    }
    // An external user only reaches the tickets of their own company
    if ($user->socid > 0 && (int) $ticket->fk_soc !== (int) $user->socid) {
        $errors[] = $ticket->ref . ' : ' . $langs->transnoentitiesnoconv('NotEnoughPermissions');
        continue;
    }
    // Closed meanwhile, from another page or by someone else : nothing to do, the refreshed list shows it
    if (!reedcrm_ticket_is_closable_status((int) $ticket->status)) {
        $errors[] = $langs->transnoentitiesnoconv('TicketQuickCloseAlreadyClosed', $ticket->ref);
        continue;
    }

    $ticket->context['contact_id'] = $notifyContact;
    if ($ticket->close($user) > 0) {
        $closed[] = ['id' => (int) $ticket->id, 'ref' => $ticket->ref];
    } else {
        $errors[] = $ticket->ref . ' : ' . ($ticket->error ?: implode(', ', $ticket->errors) ?: $langs->transnoentitiesnoconv('Error'));
    }
}

$message = '';
if (count($closed) === 1) {
    $message = $langs->transnoentitiesnoconv('TicketQuickClosed', $closed[0]['ref']);
} elseif (count($closed) > 1) {
    $message = $langs->transnoentitiesnoconv('TicketQuickClosedMany', count($closed));
}

reedcrm_ticket_quick_close_answer([
    'success' => !empty($closed),
    'closed'  => array_column($closed, 'id'),
    'message' => $message,
    'errors'  => $errors,
], $outputLevel);

$db->close();
