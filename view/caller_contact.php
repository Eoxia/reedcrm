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

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['companies']);

// Get parameters
$action     = GETPOST('action', 'aZ09');
$cancel     = GETPOST('cancel', 'alpha');
$number     = ReedcrmPhoneCall::normalizeNumber(GETPOST('number', 'alphanohtml'));
$contactId  = GETPOSTINT('contactid');
$backtopage = GETPOST('backtopage', 'alpha');
if (empty($backtopage)) {
    $backtopage = dol_buildpath('/reedcrm/view/telephony_dashboard.php', 1);
}

// Initialize technical objects
$form   = new Form($db);
$object = null;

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
        $field   = '';
        $error   = '';
        if ($contactId <= 0 || $contact->fetch($contactId) <= 0 || !in_array((int) $contact->entity, array_map('intval', explode(',', getEntity('contact'))), true)) {
            $error = $langs->trans('ErrorFieldRequired', $langs->transnoentities('Contact'));
        } elseif (in_array($number, array_map([ReedcrmPhoneCall::class, 'normalizeNumber'], [(string) $contact->phone_pro, (string) $contact->phone_perso, (string) $contact->phone_mobile]), true)) {
            $error = $langs->trans('TelephonyContactHasNumber');
        } else {
            // A phone filled in is never replaced: it may be the one the contact is called on
            foreach (['phone_perso' => 'PhonePerso', 'phone_mobile' => 'PhoneMobile', 'phone_pro' => 'PhonePro'] as $property => $label) {
                if (trim((string) $contact->$property) === '') {
                    $field = $property;
                    break;
                }
            }
            if ($field === '') {
                $error = $langs->trans('TelephonyContactPhonesFull');
            }
        }

        if ($error === '') {
            $dialedNumber = ReedcrmPhoneCall::getTypedNumber($number);
            $fieldLabel   = $langs->transnoentities(['phone_perso' => 'PhonePerso', 'phone_mobile' => 'PhoneMobile', 'phone_pro' => 'PhonePro'][$field]);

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
            setEventMessages($error, [], 'errors');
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

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="add">';
print '<input type="hidden" name="number" value="' . dol_escape_htmltag($number) . '">';
print '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($backtopage) . '">';

print dol_get_fiche_head();

print '<table class="border centpercent tableforfieldcreate">';

// A company may have thousands of contacts: they are searched by name, never all loaded in the page
$searchToSelect = getDolGlobalString('CONTACT_USE_SEARCH_TO_SELECT');
if (empty($searchToSelect)) {
    $conf->global->CONTACT_USE_SEARCH_TO_SELECT = 2;
}
print '<tr><td class="titlefieldcreate fieldrequired">' . $langs->trans('Contact') . '</td><td>';
print img_picto('', 'contact', 'class="pictofixedwidth"') . $form->select_contact(0, $contactId > 0 ? $contactId : '', 'contactid', 1, '', '', 0, 'minwidth300 widthcentpercentminusx maxwidth500', false, 1);
print '</td></tr>';
$conf->global->CONTACT_USE_SEARCH_TO_SELECT = $searchToSelect;

print '<tr><td>' . $langs->trans('TelephonyAddToContactField') . '</td><td class="opacitymedium">' . $langs->trans('TelephonyAddToContactFieldHelp') . '</td></tr>';

print '</table>';

print dol_get_fiche_end();

print $form->buttonsSaveCancel('TelephonyAddToContactSave');

print '</form>';

// End of page
llxFooter();
$db->close();
