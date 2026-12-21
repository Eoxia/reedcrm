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
 * \file    core/tpl/reedcrm_caller_contact_matches.tpl.php
 * \ingroup reedcrm
 * \brief   Contacts found for the number of a caller, under their third party, each with the button adding the number to
 *          it (view/caller_contact.php, printed again by ajax/search_caller_contacts.php while the user types)
 *
 * Expects $number (international format, digits only), $term (words typed) and $backtopage
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print "Error, template page can't be called as URL";
    exit;
}

// Global variables definitions
global $db, $langs, $user;

if (dol_strlen(trim($term)) >= 2) {
    $phoneCall = new ReedcrmPhoneCall($db);
    $found     = $phoneCall->searchContacts($term, $user);

    // The third parties found come with or without contact: the one calling may still have to be created there
    $thirdParties = reedcrm_quickcreation_find_thirdparties($db, $user, $term, ReedcrmPhoneCall::CONTACT_SEARCH_LIMIT);
    $groups       = [];
    foreach ($found['contacts'] as $match) {
        if (!isset($groups[$match->fk_soc])) {
            $groups[$match->fk_soc] = ['name' => $match->soc_name, 'alias' => $match->soc_alias, 'contacts' => []];
        }
        $groups[$match->fk_soc]['contacts'][] = $match;
    }
    foreach ($thirdParties['thirdparties'] as $thirdParty) {
        if (!isset($groups[$thirdParty['id']])) {
            $groups[$thirdParty['id']] = ['name' => $thirdParty['name'], 'alias' => $thirdParty['alias'], 'contacts' => []];
        }
    }

    if (empty($groups)) {
        print '<div class="reedcrm-caller-contact-empty">' . $langs->trans('TelephonyContactSearchNone', dol_escape_htmltag(trim($term)));
        print ' <a href="' . dol_escape_htmltag(ReedcrmPhoneCall::getCreateContactUrl($number, $backtopage)) . '">' . $langs->trans('TelephonyCreateContact') . '</a></div>';
    }

    foreach ($groups as $socId => $group) {
        print '<div class="reedcrm-caller-contact-group">';
        print '<div class="reedcrm-caller-contact-thirdparty">';
        if ($socId > 0) {
            print img_picto('', 'company', 'class="pictofixedwidth"');
            if ($user->hasRight('societe', 'lire')) {
                print '<a href="' . DOL_URL_ROOT . '/societe/card.php?socid=' . ((int) $socId) . '" target="_blank">' . dol_escape_htmltag($group['name']) . '</a>';
            } else {
                print dol_escape_htmltag($group['name']);
            }
            if ($group['alias'] !== '') {
                print ' <span class="opacitymedium">' . dol_escape_htmltag($group['alias']) . '</span>';
            }
            print '<a class="reedcrm-caller-contact-new" href="' . dol_escape_htmltag(ReedcrmPhoneCall::getCreateContactUrl($number, $backtopage, (int) $socId)) . '">' . img_picto('', 'add', 'class="paddingright"') . $langs->trans('TelephonyCreateContactHere') . '</a>';
        } else {
            print $langs->trans('TelephonyContactWithoutThirdParty');
        }
        print '</div>';

        // Beyond the number of contacts listed, the ones of this third party may be among the others
        if (empty($group['contacts']) && !$found['more']) {
            print '<div class="reedcrm-caller-contact-match opacitymedium">' . $langs->trans('TelephonyThirdPartyWithoutMatch') . '</div>';
        }
        foreach ($group['contacts'] as $match) {
            // The same number, typed in two phones or in two ways, is shown once
            $phones = [];
            foreach (array_filter(array_map('trim', $match->phones)) as $phone) {
                $phoneNumber          = ReedcrmPhoneCall::normalizeNumber($phone);
                $phones[$phoneNumber] = str_replace(' ', "\u{00A0}", $phoneNumber !== '' ? ReedcrmPhoneCall::getTypedNumber($phoneNumber) : $phone);
            }
            $details   = array_filter(array_merge([$match->poste], array_values($phones)));
            $freePhone = ReedcrmPhoneCall::getFreePhone($number, $match->phones);

            print '<div class="reedcrm-caller-contact-match">';
            print img_picto('', 'contact', 'class="pictofixedwidth"');
            print '<span class="reedcrm-caller-contact-who"><a href="' . DOL_URL_ROOT . '/contact/card.php?id=' . $match->id . '" target="_blank">' . dol_escape_htmltag(dolGetFirstLastname($match->firstname, $match->lastname)) . '</a>';
            if (!empty($details)) {
                print ' <span class="opacitymedium">' . dol_escape_htmltag(implode(' · ', $details)) . '</span>';
            }
            print '</span>';
            if ($freePhone['field'] !== '') {
                $fieldLabel = $langs->transnoentities(ReedcrmPhoneCall::CONTACT_PHONES[$freePhone['field']]);
                print '<button type="submit" class="butAction" name="contactid" value="' . $match->id . '" title="' . dol_escape_htmltag($langs->transnoentities('TelephonyAddToContactIn', $fieldLabel)) . '">' . $langs->trans('TelephonyAddToContactSave') . '</button>';
            } else {
                print '<span class="reedcrm-caller-contact-refused opacitymedium">' . $langs->trans($freePhone['error'] . 'Short') . '</span>';
            }
            print '</div>';
        }
        print '</div>';
    }

    if ($found['more'] || $thirdParties['more']) {
        print '<div class="reedcrm-caller-contact-more opacitymedium">' . $langs->trans('QuickCreationThirdpartyMore') . '</div>';
    }
}
