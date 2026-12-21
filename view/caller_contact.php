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
 * \file    view/caller_contact.php
 * \ingroup reedcrm
 * \brief   Page adding the number of a caller nobody knew to a contact already saved, who called from another number
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['companies']);

// Get parameters
$action     = GETPOST('action', 'aZ09');
$cancel     = GETPOST('cancel', 'alpha');
$number     = ReedcrmPhoneCall::normalizeNumber(GETPOST('number', 'alphanohtml'));
$contactId  = GETPOSTINT('contactid');
$term       = GETPOST('term', 'alphanohtml');
$backtopage = GETPOST('backtopage', 'alpha');
if (empty($backtopage)) {
    $backtopage = dol_buildpath('/reedcrm/view/telephony_dashboard.php', 1);
}

// Initialize technical objects
$phoneCall = new ReedcrmPhoneCall($db);
$object    = null;

$hookmanager->initHooks(['reedcrmcallercontact', 'globalcard']);

// Security check - The contact is changed as from its own card; a hidden or short number has nothing to add
$permissionToAdd = $user->hasRight('societe', 'contact', 'creer') && empty($user->socid);
saturne_check_access($permissionToAdd && strlen($number) >= ReedcrmPhoneCall::MATCH_DIGITS);

/*
 * Actions
 */

$parameters = ['number' => $number, 'contactid' => $contactId];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action may have been modified by some hooks
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    if ($cancel) {
        header('Location: ' . $backtopage);
        exit;
    }

    if ($action == 'add') {
        $contact = new Contact($db);
        if (!$phoneCall->isContactOffered($contactId, $user) || $contact->fetch($contactId) <= 0) {
            $freePhone = ['field' => '', 'error' => 'TelephonyContactNotFound'];
        } else {
            $freePhone = ReedcrmPhoneCall::getFreePhone($number, ['phone_perso' => $contact->phone_perso, 'phone_mobile' => $contact->phone_mobile, 'phone_pro' => $contact->phone_pro]);
        }

        if ($freePhone['error'] === '') {
            $field        = $freePhone['field'];
            $dialedNumber = ReedcrmPhoneCall::getTypedNumber($number);
            $fieldLabel   = $langs->transnoentities(ReedcrmPhoneCall::CONTACT_PHONES[$field]);

            $db->begin();

            // The trigger of CONTACT_MODIFY gives the calls of the number to the contact and to its third party
            $contact->$field = $dialedNumber;
            $result          = $contact->update($contact->id, $user);

            if ($result > 0 && isModEnabled('agenda')) {
                $resql    = $db->query('SELECT MAX(date_start) AS last_call FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call WHERE entity = ' . ((int) $conf->entity) . " AND other_number = '" . $db->escape($number) . "'");
                $obj      = $resql ? $db->fetch_object($resql) : null;
                $lastCall = $obj ? (int) $db->jdate($obj->last_call) : 0;

                $event                    = new ActionComm($db);
                $event->code              = 'AC_REEDCRM_PHONE';
                $event->type_code         = 'AC_OTH_AUTO';
                $event->elementtype       = $contact->element;
                $event->elementid         = $contact->id;
                $event->socid             = (int) $contact->socid;
                $event->contact_id        = $contact->id;
                $event->socpeopleassigned = [$contact->id => ['id' => $contact->id, 'mandatory' => 0, 'answer_status' => 0, 'transparency' => 0]];
                $event->label             = $langs->transnoentities('TelephonyAddToContactEvent', $fieldLabel);
                $event->note_private      = $langs->transnoentities('TelephonyAddToContactEventNote', $fieldLabel, $dialedNumber, $lastCall > 0 ? dol_print_date($lastCall, 'dayhour', 'tzuser') : '-');
                $event->datep             = dol_now();
                $event->userownerid       = $user->id;
                $event->percentage        = -1;

                // No trigger: this event answers no call, the ones of ReedCRM would read it as one
                $result = $event->create($user, 1);
                if ($result <= 0) {
                    $contact->error  = $event->error;
                    $contact->errors = $event->errors;
                }
            }

            if ($result > 0) {
                $db->commit();
                setEventMessages($langs->trans('TelephonyAddToContactDone', $dialedNumber, $contact->getFullName($langs), $fieldLabel), []);
                header('Location: ' . $backtopage);
                exit;
            }

            $db->rollback();
            setEventMessages($contact->error, $contact->errors, 'errors');
        } else {
            setEventMessages($langs->trans($freePhone['error']), [], 'errors');
        }
        $action = '';
    }
}

/*
 * View
 */

$title   = $langs->trans('TelephonyAddToContact');
$helpUrl = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $helpUrl);

print load_fiche_titre($langs->trans('TelephonyAddToContactTitle', dol_escape_htmltag(ReedcrmPhoneCall::getTypedNumber($number))), '', 'contact');

// The search is its own form: Enter searches, it never adds the number to the first contact found
print '<form method="GET" action="' . $_SERVER['PHP_SELF'] . '" class="reedcrm-caller-contact-search" data-search-url="' . dol_buildpath('/reedcrm/ajax/search_caller_contacts.php', 1) . '">';
print '<input type="hidden" name="number" value="' . dol_escape_htmltag($number) . '">';
print '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($backtopage) . '">';
print '<input type="search" name="term" value="' . dol_escape_htmltag($term) . '" placeholder="' . dol_escape_htmltag($langs->transnoentities('TelephonyContactSearch')) . '" aria-label="' . dol_escape_htmltag($langs->transnoentities('TelephonyContactSearch')) . '" autocomplete="off" autofocus>';
print '<div class="opacitymedium">' . $langs->trans('TelephonyAddToContactFieldHelp') . '</div>';
print '</form>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="add">';
print '<input type="hidden" name="number" value="' . dol_escape_htmltag($number) . '">';
print '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($backtopage) . '">';

print '<div class="reedcrm-caller-contact-matches" aria-live="polite">';
require __DIR__ . '/../core/tpl/reedcrm_caller_contact_matches.tpl.php';
print '</div>';

print '<input type="submit" class="button button-cancel" name="cancel" value="' . dol_escape_htmltag($langs->transnoentities('Cancel')) . '">';
print '</form>';

// End of page
llxFooter();
$db->close();
