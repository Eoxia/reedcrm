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
 * \file    ajax/quick_close_event.php
 * \ingroup reedcrm
 * \brief   Closes a to-do event (progress set to 100%, ended today), or only moves its progress to a lower percentage,
 *          renaming it if asked, with an optional comment, and optionally clones it as a new to-do event, renamed at will and
 *          postponed by X months, X days, or to a picked day, at the hour picked if any, for the user picked if any.
 *          With voicemail, nobody answered the call: the event is closed on the minutes it took, counted as time spent on its
 *          project, and repeated on the next working day.
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/cactioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../lib/reedcrm_timespent.lib.php';

global $db, $langs, $user;

// Load translation files required by the page
$langs->loadLangs(['agenda', 'errors', 'reedcrm@reedcrm']);

header('Content-Type: application/json');

$eventID     = GETPOSTINT('event_id');
$comment     = GETPOST('comment', 'alphanohtml');
$eventLabel  = GETPOST('event_label', 'alphanohtml');
$reschedule  = GETPOSTINT('reschedule');
$delayUnit   = GETPOST('delay_unit', 'aZ09');
$delayValue  = GETPOSTINT('delay_value');
$delayMonths = GETPOSTINT('delay_months');
$delayDate   = GETPOST('delay_date', 'aZ09');
$delayTime   = GETPOST('delay_time', 'alphanohtml');
$newLabel    = GETPOST('new_label', 'alphanohtml');
$newType     = GETPOST('new_type', 'aZ09');
$newUserID   = GETPOSTINT('new_user_id');
$newDuration = max(0, GETPOSTINT('new_duration'));
// 100% closes the event, what a caller sending nothing still asks for. A lower percentage only
// records how far the event went, it stays to do.
$percentage  = GETPOSTISSET('percentage') ? max(0, min(100, GETPOSTINT('percentage'))) : 100;
$closing     = ($percentage == 100);
$isVoicemail = GETPOSTINT('voicemail') > 0;

if ($eventID <= 0) {
    echo json_encode(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')]);
    exit;
}

$actionComm = new ActionComm($db);
if ($actionComm->fetch($eventID) <= 0) {
    echo json_encode(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')]);
    exit;
}

// Same rule as comm/action/card.php : all actions, or my actions when I am the author or the owner
$canClose = $user->hasRight('agenda', 'allactions', 'create')
    || (($actionComm->authorid == $user->id || $actionComm->userownerid == $user->id) && $user->hasRight('agenda', 'myactions', 'create'));

if (!$canClose) {
    echo json_encode(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')]);
    exit;
}

// Only a to-do event can be closed, a system event has no progress to set
if ($actionComm->percentage >= 100 || $actionComm->percentage < 0) {
    echo json_encode(['success' => false, 'error' => $langs->trans('QuickCloseEventNotTodo')]);
    exit;
}

// Keep an untouched copy to feed the clone, the closed event gets the comment appended
$originalDatep = $actionComm->datep;
$originalNote  = $actionComm->note_private;
$originalLabel = $actionComm->label;

// Nobody answered: the call is done whatever the fields of the modal say, and its repetition keeps the name, the type, the
// user and the hour of the event
if ($isVoicemail) {
    $percentage  = 100;
    $closing     = true;
    $eventLabel  = $langs->transnoentities('Voicemail') . ' - ' . (trim($eventLabel) !== '' ? trim($eventLabel) : $originalLabel);
    $reschedule  = 1;
    $delayUnit   = 'date';
    $delayDate   = dol_print_date(reedcrm_get_voicemail_callback_date(), '%Y-%m-%d');
    $delayTime   = '';
    $newLabel    = '';
    $newType     = '';
    $newUserID   = 0;
    $newDuration = reedcrm_get_event_default_durations()['call'];
}
$voicemailMinutes = $isVoicemail ? reedcrm_get_event_default_durations()['voicemail'] : 0;

$db->begin();

$actionComm->oldcopy    = clone $actionComm;
$actionComm->percentage = $percentage;

// The name is often only settled once the call is over, the modal lets it be rewritten here.
// An emptied field is not a rename, the event keeps the name it already carries.
$eventLabel = trim($eventLabel);
if ($eventLabel !== '') {
    $actionComm->label = dol_trunc($eventLabel, 255, 'right', 'UTF-8', 1);
}

// Finishing an event records when it was done: its end date is today. An event left in progress
// keeps its dates, it is not done yet
if ($closing) {
    $actionComm->datef = dol_now();
    // An event that never started, or that was due later, would otherwise end before it begins
    if (empty($originalDatep) || $originalDatep > $actionComm->datef) {
        $actionComm->datep = $actionComm->datef;
    }
    // A call that ended on the voicemail took place now, whenever it was planned
    if ($isVoicemail) {
        $actionComm->datep = $actionComm->datef - $voicemailMinutes * 60;
    }
}

if (dol_strlen($comment) > 0) {
    $stamp = dol_print_date(dol_now(), 'dayhour', 'tzuserrel') . ' - ' . $user->getFullName($langs);
    // The description is rendered with dol_htmlentitiesbr(), appending HTML keeps plain and rich notes readable
    $entry    = '<b>' . dol_escape_htmltag($stamp, 0, 1) . '</b><br>' . dol_nl2br(dol_escape_htmltag($comment, 0, 1));
    $existing = trim($originalNote);

    $actionComm->note_private = ($existing !== '') ? $existing . '<br><br>' . $entry : $entry;
}

if ($actionComm->update($user) <= 0) {
    $db->rollback();
    echo json_encode(['success' => false, 'error' => $actionComm->error]);
    exit;
}

$newEvent = ['id' => 0];

if ($reschedule > 0) {
    // A caller sending nothing falls back on the delay configured for the module
    if ($delayUnit !== 'm' && $delayUnit !== 'd' && $delayUnit !== 'date') {
        $delayUnit = getDolGlobalString('REEDCRM_QUICK_CLOSE_DELAY_UNIT', 'm') === 'd' ? 'd' : 'm';
    }
    if ($delayValue < 1) {
        $delayValue = getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_VALUE', 7);
    }
    if ($delayMonths < 1) {
        $delayMonths = getDolGlobalInt('REEDCRM_QUICK_CLOSE_DELAY_MONTHS', 1);
    }
    // The hour is optional, anything but a valid HH:MM is no hour picked
    $delayTime = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $delayTime) ? $delayTime . ':00' : '';

    if ($delayUnit === 'date') {
        // The picked day keeps the hour of the closed event, the current one when it had no date
        // at all, the way a relaunch raised by the cron has none. The hour is read and written back
        // in the same timezone as the dates of the board, so the new event falls on the hour shown
        $timeOfDay = ($delayTime !== '') ? $delayTime : dol_print_date(!empty($originalDatep) ? $originalDatep : dol_now(), '%H:%M:%S');
        // An empty day would let strtotime() answer today, the choice has to carry one
        $newDatep  = !empty($delayDate) ? strtotime($delayDate . ' ' . $timeOfDay) : 0;
        if (empty($newDatep)) {
            $db->rollback();
            echo json_encode(['success' => false, 'error' => $langs->trans('QuickCloseEventDateRequired')]);
            exit;
        }
    } elseif ($delayUnit === 'd') {
        $delayValue = max(1, min(3650, $delayValue));
        $newDatep   = dol_time_plus_duree(dol_now(), $delayValue, 'd');
    } else {
        $delayMonths = max(1, min(120, $delayMonths));
        $newDatep    = dol_time_plus_duree(dol_now(), $delayMonths, 'm');
    }

    // A delay counted from now falls at the current hour, an hour picked moves the event on that same day
    if ($delayUnit !== 'date' && $delayTime !== '') {
        $newDatep = strtotime(dol_print_date($newDatep, '%Y-%m-%d') . ' ' . $delayTime);
    }

    $clone = new ActionComm($db);
    if ($clone->fetch($eventID) <= 0) {
        $db->rollback();
        echo json_encode(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')]);
        exit;
    }

    // The reminder goes to the user picked in the modal, the closed event keeps its own. Someone already on
    // the event takes the lead and the former owner stays assigned, anyone else takes the place of that owner
    $formerOwnerID = (int) $clone->userownerid;
    $replaceOwner  = false;
    if ($newUserID > 0 && $newUserID !== $formerOwnerID) {
        $newOwner = new User($db);
        if ($newOwner->fetch($newUserID) <= 0 || (int) $newOwner->status !== User::STATUS_ENABLED) {
            $db->rollback();
            echo json_encode(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')]);
            exit;
        }
        $replaceOwner       = !array_key_exists($newUserID, $clone->userassigned);
        $clone->userownerid = $newUserID;
    } elseif ($newUserID <= 0 && $formerOwnerID !== (int) $user->id && array_key_exists((int) $user->id, $clone->userassigned)) {
        // A caller picking no one: an assignee of a shared event who sets a reminder leads it
        $clone->userownerid = $user->id;
    }

    // The clone repeats the event as it was, the closure comment belongs to the closed one only
    $clone->percentage   = 0;
    // A name typed in the modal renames the clone. An empty one keeps the name the event carried
    // before this closure: renaming the closed event says what was done, not what is left to do.
    $newLabel            = trim($newLabel);
    $clone->label        = ($newLabel !== '') ? dol_trunc($newLabel, 255, 'right', 'UTF-8', 1) : $originalLabel;

    // A type picked in the modal is the type of the reminder. Nothing picked keeps the type of the
    // closed event, which is what the clone already carries. Only the four types of the relaunch
    // chips are accepted, so the endpoint never writes a type the widgets cannot render.
    if (!empty($newType) && in_array($newType, array_column(reedcrm_get_relaunch_types(), 'actioncode'), true)) {
        $cActionComm = new CActionComm($db);
        if ($cActionComm->fetch($newType) > 0) {
            // create() writes the code of the closed event ahead of the type, an unchanged type keeps it: the
            // relaunches raised by the cron carry one of their own
            if ($cActionComm->code !== $clone->type_code) {
                $clone->code = $cActionComm->code;
            }
            $clone->type_id   = $cActionComm->id;
            $clone->type_code = $cActionComm->code;
        }
    }

    $clone->datep        = $newDatep;
    // A reminder lasts the minutes typed beside its date, none is a single moment: carrying over the span of the
    // closed event would push its end weeks after its start, an imported reminder running from its import day to
    // its deadline
    $clone->datef        = $newDatep + $newDuration * 60;
    // create() falls back on the deprecated note property when note_private is empty, both must be reset
    $clone->note_private = $originalNote;
    $clone->note         = $originalNote;

    $newID = $clone->createFromClone($user, $clone->socid);
    if ($newID <= 0) {
        $db->rollback();
        echo json_encode(['success' => false, 'error' => $clone->error]);
        exit;
    }

    // createFromClone() reads the assigned users again from the closed event, the former owner among them
    if ($replaceOwner && $formerOwnerID > 0) {
        $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources';
        $sql .= ' WHERE fk_actioncomm = ' . ((int) $newID) . " AND element_type = 'user' AND fk_element = " . $formerOwnerID;
        if (!$db->query($sql)) {
            $error = $db->lasterror();
            $db->rollback();
            echo json_encode(['success' => false, 'error' => $error]);
            exit;
        }
    }

    // Same reminder as the one of the event form: listed in the upcoming ones, and notified to its user
    if (reedcrm_flag_call_reminder($db, $user, $clone, $clone->userownerid > 0 ? [(int) $clone->userownerid] : [], $newDatep) < 0) {
        $db->rollback();
        echo json_encode(['success' => false, 'error' => $langs->trans('QuickCloseEventError')]);
        exit;
    }

    $newEvent = [
        'id'    => $newID,
        'ref'   => $clone->ref,
        // Same timezone as the dates the board and the event card show, so the confirmation
        // announces the hour the new event really carries
        'date'  => dol_print_date($newDatep, 'dayhour'),
        'url'   => DOL_URL_ROOT . '/comm/action/card.php?id=' . $newID
    ];
}

$db->commit();

$timeSpentError = reedcrm_timespent_add_from_event($db, $user, $actionComm, $voicemailMinutes);

if ($isVoicemail) {
    $message = $langs->trans('VoicemailLogged', $newEvent['date'] ?? '');
} elseif ($closing) {
    $message = $newEvent['id'] > 0 ? $langs->trans('QuickCloseEventDoneAndRescheduled', $newEvent['date']) : $langs->trans('QuickCloseEventDone');
} else {
    $message = $newEvent['id'] > 0 ? $langs->trans('QuickCloseEventProgressSavedAndRescheduled', $percentage . '%', $newEvent['date']) : $langs->trans('QuickCloseEventProgressSaved', $percentage . '%');
}

echo json_encode([
    'success'     => true,
    'percentage'  => $percentage,
    'status_html' => $actionComm->LibStatut($percentage, 2, 0, $actionComm->datep),
    // The latest events of a card (FormActions::showactions()) show the status as a bare dot
    'status_dot_html' => $actionComm->LibStatut($percentage, 3, 0, $actionComm->datep),
    // A renamed event still shows its former name wherever the closure repaints in place
    'label'       => $actionComm->label,
    'renamed'     => $actionComm->label !== $originalLabel ? 1 : 0,
    'new_event'   => $newEvent,
    'message'     => $message,
    // The event is saved, only the time spent on its project could not be logged
    'warning'     => $timeSpentError
]);
