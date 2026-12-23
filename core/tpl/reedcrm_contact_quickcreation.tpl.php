<?php

// Quick add contact
if ($permissiontoaddcontact) {
	print '<div class="reedcrm-quickcreation-card">';

	print reedcrm_quickcreation_card_title($langs->trans('QuickCreationContactMode'), 'contact');

	print '<table class="reedcrm-quickcreation-fields">';

	// The contact is created with the third party: identical to it (its phone, email and address, its name when none is
	// typed) or a new blank one, whose details are typed below and which is created only when it has a name
	$contactSame = $permissiontoaddthirdparty && GETPOST('contact_mode', 'aZ09') !== 'new';
	if ($permissiontoaddthirdparty) {
		print '<tr><td class="titlefieldcreate">' . $langs->trans('QuickCreationContactMode') . '</td><td>';
		print '<div class="reedcrm-quickcreation-switch">';
		print '<input type="radio" name="contact_mode" id="contact_mode_same" class="reedcrm-contact-mode" value="same"' . ($contactSame ? ' checked' : '') . '>';
		print '<label for="contact_mode_same" title="' . dol_escape_htmltag($langs->transnoentities('QuickCreationContactSameHelp')) . '">' . $langs->trans('QuickCreationContactSame') . '</label>';
		print '<input type="radio" name="contact_mode" id="contact_mode_new" class="reedcrm-contact-mode" value="new"' . ($contactSame ? '' : ' checked') . '>';
		print '<label for="contact_mode_new">' . $langs->trans('QuickCreationContactNew') . '</label>';
		print '</div>';
		print '</td></tr>';
	}

	// Name, firstname. An identical contact left without a name takes the one of the third party, shown as placeholder
	if (getDolGlobalInt('REEDCRM_CONTACT_LASTNAME_VISIBLE') > 0) {
		print '<tr class="reedcrm-quickcreation-half"><td class="titlefieldcreate"><label for="lastname">' . $langs->trans('Lastname') . '</label></td>';
		print '<td><input type="text" name="lastname" id="lastname" maxlength="50" value="' . dol_escape_htmltag(GETPOSTISSET('lastname') ? GETPOST('lastname', 'alpha') : '') . '"' . ($contactSame ? ' placeholder="' . dol_escape_htmltag(GETPOST('name', 'alpha')) . '"' : '') . '></td>';
		print '</tr>';
	}

	if (getDolGlobalInt('REEDCRM_CONTACT_FIRSTNAME_VISIBLE') > 0) {
		print '<tr class="reedcrm-quickcreation-half"><td><label for="firstname">' . $langs->trans('Firstname') . '</label></td>';
		print '<td><input type="text" name="firstname" id="firstname" maxlength="50" value="' . dol_escape_htmltag(GETPOSTISSET('firstname') ? GETPOST('firstname', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

	// Job position
	if (getDolGlobalInt('REEDCRM_CONTACT_JOB_VISIBLE') > 0) {
		print '<tr><td><label for="job">' . $langs->trans('PostOrFunction') . '</label></td>';
		print '<td><input type="text" name="job" id="job" maxlength="255" value="' . dol_escape_htmltag(GETPOSTISSET('job') ? GETPOST('job') : '') . '"></td>';
		print '</tr>';
	}

	// Phone and email of a new contact, those of the third party for an identical one
	if (getDolGlobalInt('REEDCRM_CONTACT_PHONEPRO_VISIBLE') > 0) {
		print '<tr class="reedcrm-contact-own-details reedcrm-quickcreation-half' . ($contactSame ? ' hideobject' : '') . '"><td><label for="phone_pro">' . $langs->trans('PhonePro') . '</label></td>';
		print '<td>' . img_picto('', 'object_phoning', 'class="pictofixedwidth"') . ' <input type="text" name="phone_pro" id="phone_pro" value="' . dol_escape_htmltag(GETPOSTISSET('phone_pro') ? GETPOST('phone_pro', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

	if (getDolGlobalInt('REEDCRM_CONTACT_EMAIL_VISIBLE') > 0) {
		print '<tr class="reedcrm-contact-own-details reedcrm-quickcreation-half' . ($contactSame ? ' hideobject' : '') . '"><td><label for="email_contact">' . $langs->trans('Email') . '</label></td>';
		print '<td>' . img_picto('', 'object_email', 'class="pictofixedwidth"') . ' <input type="text" name="email_contact" id="email_contact" value="' . dol_escape_htmltag(GETPOSTISSET('email_contact') ? GETPOST('email_contact', 'alpha') : '') . '"></td>';
		print '</tr>';
	}

	// Address of the project, carried by a contact linked to it (PROJECTADDRESS role): the contact typed above, or the person
	// named here
	if ($permissiontoaddproject) {
		print '<tr><td class="titlefieldcreate"><label for="address_detail">' . $langs->trans('QuickCreationProjectAddress') . '</label></td>';
		print '<td>' . img_picto('', 'map-marker-alt', 'class="pictofixedwidth"') . '<textarea name="address_detail" id="address_detail" rows="' . ROWS_2 . '">' . dol_escape_htmltag(GETPOSTISSET('address_detail') ? GETPOST('address_detail', 'restricthtml') : '') . '</textarea></td>';
		print '</tr>';

		// Asked once there is an address
		print '<tr class="reedcrm-address-contact' . (trim(GETPOST('address_detail', 'restricthtml')) !== '' ? '' : ' hideobject') . '"><td><label for="lastname_address">' . $langs->trans('QuickCreationAddressContactName') . '</label></td>';
		print '<td><input type="text" name="lastname_address" id="lastname_address" maxlength="50" value="' . dol_escape_htmltag(GETPOST('lastname_address', 'alpha')) . '"></td>';
		print '</tr>';
	}

	print '</table>';

	// Categories, folded
	if (isModEnabled('categorie') && getDolGlobalInt('REEDCRM_CONTACT_CATEGORIES_VISIBLE') > 0) {
		print reedcrm_quickcreation_more_fields('contact', reedcrm_quickcreation_tags($form, 'categories_contact', Categorie::TYPE_CONTACT));
	}

	print '</div>';
}
