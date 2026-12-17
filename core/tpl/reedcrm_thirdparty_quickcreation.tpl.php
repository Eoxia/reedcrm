<?php

// Quick add thirdparty
if ($permissiontoaddthirdparty) {
	print load_fiche_titre($langs->trans('QuickThirdPartyCreation'), '', 'company');

	// Existing third party picked among the matches of the name (quickcreation.js): the opportunity and the contact join
	// it, no third party is created. The fields of a new one and the SIREN search give way to its name. Kept when the
	// form comes back on an error
	$existingThirdparty = null;
	if (GETPOSTINT('socid') > 0) {
		$existingThirdparty = new Societe($db);
		if ($existingThirdparty->fetch(GETPOSTINT('socid')) <= 0 || !restrictedArea($user, 'societe', $existingThirdparty->id, '&societe', '', 'fk_soc', 'rowid', 0, 1)) {
			$existingThirdparty = null;
		}
	}

	print '<div class="reedcrm-thirdparty-quickcreation' . ($existingThirdparty ? ' is-existing' : '') . '"';
	print ' data-search-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/search_thirdparties.php', 1)) . '"';
	print ' data-matches-label="' . dol_escape_htmltag($langs->trans('QuickCreationThirdpartyMatches')) . '"';
	print ' data-more-label="' . dol_escape_htmltag($langs->trans('QuickCreationThirdpartyMore')) . '"';
	print ' data-use-label="' . dol_escape_htmltag($langs->trans('QuickCreationThirdpartyUse')) . '">';

	print dol_get_fiche_head();

	// Address of the third party, typed in the form when the setup shows it
	$addressVisible = getDolGlobalInt('REEDCRM_THIRDPARTY_ADDRESS_VISIBLE') > 0;

	// The SIREN search of the module Sirene prefills the third party with the official company data
	$sireneEnabled = isModEnabled('sirene') && dol_include_once('/sirene/class/actions_sirene.class.php');
	if ($sireneEnabled) {
		// Data of the company selected in the search, kept in the form until the third party creation. The search posts
		// the page again with that data: the address fields shown below are filled with it, they are not kept twice
		$sireneFields = ['name_alias', 'address', 'zipcode', 'town', 'state_id', 'country_id', 'idprof1', 'idprof2', 'idprof3', 'idprof6', 'tva_intra', 'effectif_id', 'forme_juridique_code', 'options_sirene_company_admin_status'];
		if ($addressVisible) {
			$sireneFields = array_diff($sireneFields, ['address', 'zipcode', 'town', 'country_id']);
		}
		foreach ($sireneFields as $sireneField) {
			print '<input type="hidden" name="' . $sireneField . '" value="' . dol_escape_htmltag(GETPOST($sireneField, 'alphanohtml')) . '">';
		}
	}

	print '<table class="border centpercent tableforfieldcreate">';

	// SIREN search form, moved above the table by the module Sirene javascript
	if ($sireneEnabled) {
		$sireneThirdParty          = new Societe($db);
		$sireneThirdParty->name    = GETPOST('name', 'alphanohtml');
		$sireneThirdParty->idprof1 = GETPOST('idprof1', 'alphanohtml');
		$sireneThirdParty->idprof2 = GETPOST('idprof2', 'alphanohtml');
		$sireneThirdParty->idprof3 = GETPOST('idprof3', 'alphanohtml');
		$sireneThirdParty->idprof6 = GETPOST('idprof6', 'alphanohtml');
		$sireneThirdParty->zip     = GETPOST('zipcode', 'alphanohtml');
		$sireneThirdParty->town    = GETPOST('town', 'alphanohtml');

		$sireneAction  = 'create';
		$actionsSirene = new ActionsSirene($db);
		$actionsSirene->formObjectOptions(['context' => 'thirdpartycard'], $sireneThirdParty, $sireneAction, $hookmanager);
	}

	// Name, firstname. While typing, the existing third parties whose name holds it, to be used instead of a new one
	if (getDolGlobalInt('REEDCRM_THIRDPARTY_NAME_VISIBLE') > 0) {
		print '<tr><td class="titlefieldcreate fieldrequired"><label for="name">' . $langs->trans('ThirdPartyName') . '</label></td>';
		print '<td>';
		print '<input type="hidden" name="socid" id="reedcrm_existing_socid" value="' . ($existingThirdparty ? (int) $existingThirdparty->id : '') . '">';
		print '<input type="text" name="name" id="name" class="maxwidth200 widthcentpercentminusx" maxlength="128" autocomplete="off" value="' . dol_escape_htmltag($existingThirdparty ? $existingThirdparty->name : (GETPOSTISSET('name') ? GETPOST('name', 'alpha') : '')) . '" autofocus="autofocus">';
		print '<div class="reedcrm-thirdparty-existing">';
		print img_picto('', 'company', 'class="pictofixedwidth"');
		print '<a class="reedcrm-thirdparty-existing-link" href="' . ($existingThirdparty ? dol_escape_htmltag(dol_buildpath('/societe/card.php', 1) . '?socid=' . (int) $existingThirdparty->id) : '#') . '" target="_blank">' . ($existingThirdparty ? dol_escape_htmltag($existingThirdparty->name) : '') . '</a>';
		print ' <span class="opacitymedium">' . $langs->trans('QuickCreationThirdpartyExisting') . '</span>';
		print ' - <a href="#" class="reedcrm-thirdparty-existing-reset">' . $langs->trans('QuickCreationThirdpartyNew') . '</a>';
		print '</div>';
		print '<div class="reedcrm-thirdparty-matches hideobject"></div>';
		print '</td>';
		print '</tr>';
	}

	if (getDolGlobalInt('REEDCRM_THIRDPARTY_CLIENT_VISIBLE') > 0) {
		print '<tr class="reedcrm-thirdparty-new-only"><td class="titlefieldcreate fieldrequired"><label for="name">' . $langs->trans('ProspectCustomer') . '</label></td>';
		print '<td>' . $formcompany->selectProspectCustomerType(GETPOSTISSET('client') ? GETPOST('client') : getDolGlobalInt('REEDCRM_THIRDPARTY_CLIENT_VALUE'), 'client', 'customerprospect', 'form', 'maxwidth200 widthcentpercentminusx') . '</td>';
		print '</tr>';
	}

	// Address, zip and town, country: the fields of the third party card, the zip and the town completing each other
	if ($addressVisible) {
		print '<tr class="reedcrm-thirdparty-new-only"><td class="tdtop"><label for="address">' . $langs->trans('Address') . '</label></td>';
		print '<td>' . img_picto('', 'map-marker-alt', 'class="pictofixedwidth valignmiddle"');
		print '<textarea name="address" id="address" class="minwidth300 maxwidth500 widthcentpercentminusx valignmiddle" rows="' . ROWS_2 . '" wrap="soft">' . dol_escape_htmltag(GETPOST('address', 'alphanohtml')) . '</textarea>';
		// Address of the position detected by the quick creation javascript: shown once known, written in the fields on a click only
		print '<div class="reedcrm-detected-address hideobject paddingtop">';
		print '<span class="pictofixedwidth inline-block"></span>';
		print img_picto('', 'map-marker-alt', 'class="paddingright opacitymedium"');
		print '<span class="opacitymedium">' . $langs->trans('QuickCreationDetectedAddress') . '</span> <span class="reedcrm-detected-address-label"></span>';
		print ' - <a href="#" class="reedcrm-detected-address-use">' . $langs->trans('QuickCreationUseDetectedAddress') . '</a>';
		print '</div>';
		print '</td>';
		print '</tr>';

		// Aligned with the fields above, which all have a picto in front of them
		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="zipcode">' . $langs->trans('Zip') . ' / ' . $langs->trans('Town') . '</label></td>';
		print '<td><span class="pictofixedwidth inline-block"></span>';
		print $formcompany->select_ziptown(GETPOST('zipcode', 'alphanohtml'), 'zipcode', ['town', 'selectcountry_id', 'state_id'], 0, 0, '', 'maxwidth100');
		print ' ' . $formcompany->select_ziptown(GETPOST('town', 'alphanohtml'), 'town', ['zipcode', 'selectcountry_id', 'state_id'], 0, 0, '', 'maxwidth200 widthcentpercentminusx');
		print '</td></tr>';

		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="selectcountry_id">' . $langs->trans('Country') . '</label></td>';
		print '<td>' . img_picto('', 'country', 'class="pictofixedwidth"');
		print $form->select_country(GETPOSTINT('country_id') > 0 ? GETPOSTINT('country_id') : $mysoc->country_id, 'country_id', '', 0, 'maxwidth200 widthcentpercentminusx');
		print '</td></tr>';
	}

	// Phone
	if (getDolGlobalInt('REEDCRM_THIRDPARTY_PHONE_VISIBLE') > 0) {
		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="phone">' . $langs->trans('Phone') . '</label></td>';
		print '<td>' . img_picto('', 'phone', 'class="pictofixedwidth"') . ' <input type="text" name="phone" id="phone" class="maxwidth200 widthcentpercentminusx" value="' . (GETPOSTISSET('phone') ? GETPOST('phone', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

	// Email
	if (getDolGlobalInt('REEDCRM_THIRDPARTY_EMAIL_VISIBLE') > 0) {
		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="email_thirdparty">' . $langs->trans('Email') . '</label></td>';
		print '<td>' . img_picto('', 'object_email', 'class="pictofixedwidth"') . ' <input type="text" name="email_thirdparty" id="email_thirdparty" class="maxwidth200 widthcentpercentminusx" value="' . (GETPOSTISSET('email_thirdparty') ? GETPOST('email_thirdparty', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

	// Web
	if (getDolGlobalInt('REEDCRM_THIRDPARTY_WEB_VISIBLE') > 0) {
		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="url">' . $langs->trans('Web') . '</label></td>';
		print '<td>' . img_picto('', 'globe', 'class="pictofixedwidth"') . ' <input type="text" name="url" id="url" class="maxwidth200 widthcentpercentminusx" value="' . (GETPOSTISSET('url') ? GETPOST('url', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

    // Commercial
    if (getDolGlobalInt('REEDCRM_THIRDPARTY_COMMERCIAL_VISIBLE') > 0) {
        print '<tr class="reedcrm-thirdparty-new-only"><td>' . $langs->trans('AllocateCommercial') . '</td><td>';
        $userList = $form->select_dolusers('', '', 0, null, 0, '', '', 0, 0, 0, '((u.statut:=:1) AND (u.employee:=:1))', 0, '', '', 0, 1);
        print img_picto('', 'user', 'class="pictofixedwidth"') . $form->multiselectarray('commercial', $userList, GETPOST('commercial', 'array'), '', '', 'quatrevingtpercent widthcentpercentminusx');
        print '</td></tr>';
    }

	// Private note
	if (getDolGlobalInt('REEDCRM_THIRDPARTY_PRIVATE_NOTE_VISIBLE') > 0 && isModEnabled('fckeditor')) {
		print '<tr class="reedcrm-thirdparty-new-only"><td><label for="note_private">' . $langs->trans('NotePrivate') . '</label></td>';
		$doleditor = new DolEditor('note_private', (GETPOSTISSET('note_private') ? GETPOST('note_private', 'alpha') : ''), '', 80, 'dolibarr_notes', 'In', 0, false, ((empty(getDolGlobalInt('FCKEDITOR_ENABLE_NOTE_PRIVATE')) || $conf->browser->layout == 'phone') ? 0 : 1), ROWS_3, '90%');
		print '<td>' . $doleditor->Create(1) . '</td>';
		print '</tr>';
	}

	// Categories
	if (isModEnabled('categorie') && getDolGlobalInt('REEDCRM_THIRDPARTY_CATEGORIES_VISIBLE') > 0 ) {
		print '<tr class="reedcrm-thirdparty-new-only"><td>' . $langs->trans('CustomersProspectsCategoriesShort') . '</td><td>';
		$cate_arbo = $form->select_all_categories(Categorie::TYPE_CUSTOMER, '', 'parent', 64, 0, 1);
		print img_picto('', 'category', 'class="pictofixedwidth"') . $form->multiselectarray('categories_customer', $cate_arbo, GETPOST('categories_customer', 'array'), '', 0, 'quatrevingtpercent widthcentpercentminusx');
		print '</td></tr>';
	}

	print '</table>';

	print dol_get_fiche_end();

	print '</div>';
}
