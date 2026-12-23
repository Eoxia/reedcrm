<?php

// Quick add project/task
if ($permissiontoaddproject) {
	print '<div class="reedcrm-quickcreation-card">';

	print reedcrm_quickcreation_card_title($langs->trans('QuickCreationProjectTitle'), 'project');

	print '<table class="reedcrm-quickcreation-fields">';

	$defaultref = '';
	$modele = empty($conf->global->PROJECT_ADDON) ? 'mod_project_simple' : $conf->global->PROJECT_ADDON;

	// Search template files
	$file = '';
	$classname = '';
	$filefound = 0;
	$dirmodels = array_merge(['/'], $conf->modules_parts['models']);
	foreach ($dirmodels as $reldir) {
		$file = dol_buildpath($reldir . 'core/modules/project/' . $modele . '.php');
		if (file_exists($file)) {
			$filefound = 1;
			$classname = $modele;
			break;
		}
	}

	if ($filefound) {
		$result = dol_include_once($reldir . 'core/modules/project/' . $modele . '.php');
		$modProject = new $classname();

		$defaultref = $modProject->getNextValue($thirdparty, $project);
	}

	if (is_numeric($defaultref) && $defaultref <= 0) {
		$defaultref = '';
	}

	// Ref
	$suggestedref = (GETPOST('ref') ? GETPOST('ref') : $defaultref);
	print '<input type="hidden" name="ref" value="' . dol_escape_htmltag($suggestedref) . '">';

	// Project contact (PROJECTCONTRIBUTOR role): the one of the contact block, or a new one. It fills the contact details of the
	// project (see reedcrm_quickcreation_actions.tpl.php), whose fields are opened for a new one only
	if ($permissiontoaddcontact) {
		$projectContactOther = GETPOSTINT('project_contact_other') > 0;

		print '<tr><td class="titlefieldcreate">' . $langs->trans('QuickCreationProjectContact') . '</td><td>';
		print '<div class="reedcrm-quickcreation-switch" title="' . dol_escape_htmltag($langs->transnoentities('QuickCreationProjectContactHelp')) . '">';
		foreach ([0 => 'QuickCreationProjectContactSame', 1 => 'QuickCreationContactNew'] as $value => $label) {
			print '<input type="radio" name="project_contact_other" id="project_contact_other_' . $value . '" class="reedcrm-other-contact" data-target="project-contact-fields" value="' . $value . '"' . ((int) $projectContactOther === $value ? ' checked' : '') . '>';
			print '<label for="project_contact_other_' . $value . '">' . $langs->trans($label) . '</label>';
		}
		print '</div>';
		print '</td></tr>';

		$projectContactFields = [
			'lastname_project'  => ['Lastname', '', 'maxlength="50"'],
			'firstname_project' => ['Firstname', '', 'maxlength="50"'],
			'phone_pro_project' => ['PhonePro', 'object_phoning', ''],
			'email_project'     => ['Email', 'object_email', ''],
		];
		// Its website has no field in the contact of Dolibarr: it goes to the contact details of the project
		$extrafields->fetch_name_optionals_label($project->table_element);
		if (getDolGlobalInt('REEDCRM_PROJECT_EXTRAFIELDS_VISIBLE') > 0 && isset($extrafields->attributes[$project->table_element]['label']['reedcrm_website']) && empty($extrafields->attributes[$project->table_element]['required']['reedcrm_website'])) {
			$projectContactFields['options_reedcrm_website'] = ['Web', 'globe', ''];
		}

		foreach ($projectContactFields as $fieldName => [$fieldLabel, $fieldPicto, $fieldMore]) {
			print '<tr class="project-contact-fields' . ($fieldName == 'options_reedcrm_website' ? '' : ' reedcrm-quickcreation-half') . ($projectContactOther ? '' : ' hideobject') . '">';
			print '<td><label for="' . $fieldName . '">' . $langs->trans($fieldLabel) . '</label></td>';
			print '<td>' . ($fieldPicto !== '' ? img_picto('', $fieldPicto, 'class="pictofixedwidth"') . ' ' : '');
			print '<input type="text" name="' . $fieldName . '" id="' . $fieldName . '" ' . $fieldMore . ' value="' . dol_escape_htmltag(GETPOST($fieldName, 'alpha')) . '"></td>';
			print '</tr>';
		}
	}

	// Label
	if (getDolGlobalInt('REEDCRM_PROJECT_LABEL_VISIBLE') > 0) {
		print '<tr><td class="titlefieldcreate fieldrequired"><label for="title">' . $langs->trans('Label') . '</label></td>';
		print '<td><input type="text" name="title" id="title" maxlength="255" value="' . dol_escape_htmltag((GETPOSTISSET('title') ? GETPOST('title') : '')) . '"></td>';
		print '</tr>';
	}

	if (!empty($conf->global->PROJECT_USE_OPPORTUNITIES)) {
		// Opportunity status
		if (getDolGlobalInt('REEDCRM_PROJECT_OPPORTUNITY_STATUS_VISIBLE') > 0) {
			print '<tr class="reedcrm-quickcreation-half"><td><label for="opp_status">' . $langs->trans('OpportunityStatus') . '</label></td>';
			print '<td>' . $formproject->selectOpportunityStatus('opp_status', GETPOSTISSET('opp_status') ? GETPOST('opp_status') : $conf->global->REEDCRM_PROJECT_OPPORTUNITY_STATUS_VALUE, 1, 0, 0, 0, '', 0, 1) . '</td>';
			print '</tr>';
		}

		// Opportunity amount
		if (getDolGlobalInt('REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VISIBLE') > 0) {
			print '<tr class="reedcrm-quickcreation-half"><td><label for="opp_amount">' . $langs->trans('OpportunityAmount') . '</label></td>';
			print '<td><div class="reedcrm-quickcreation-amount"><input type="text" name="opp_amount" id="opp_amount" inputmode="decimal" value="' . dol_escape_htmltag(GETPOSTISSET('opp_amount') ? GETPOST('opp_amount') : $conf->global->REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VALUE) . '"><span class="reedcrm-quickcreation-currency">' . $langs->getCurrencySymbol($conf->currency) . '</span></div></td>';
			print '</tr>';
		}
	}

	// Commercial
	if (getDolGlobalInt('REEDCRM_PROJECT_COMMERCIAL_VISIBLE') > 0 && !getDolGlobalInt('REEDCRM_PROJECT_COMMERCIAL_INHERIT')) {
		print '<tr class="reedcrm-quickcreation-wide"><td><label for="commercial_project">' . $langs->trans('QuickCreationProjectSalesReps') . '</label></td>';
		print '<td>' . reedcrm_quickcreation_user_select('commercial_project', $salesRepsUsers, $salesRepsProject) . '</td>';
		print '</tr>';
	}

	// Date start
	if (getDolGlobalInt('REEDCRM_PROJECT_DATE_START_VISIBLE') > 0) {
		print '<tr class="reedcrm-quickcreation-narrow"><td><label for="projectstart">' . $langs->trans('DateStart') . '</label></td>';
		print '<td>' . $form->selectDate(($date_start ?: ''), 'projectstart') . '</td>';
		print '</tr>';
	}

	// Origin of the opportunity, an extrafield with its own setting. Mandatory, it cannot be hidden
	$extrafields->fetch_name_optionals_label($project->table_element);
	if (isset($extrafields->attributes[$project->table_element]['label']['opporigin']) && (getDolGlobalInt('REEDCRM_PROJECT_ORIGIN_VISIBLE') > 0 || !empty($extrafields->attributes[$project->table_element]['required']['opporigin']))) {
		print '<tr><td' . (!empty($extrafields->attributes[$project->table_element]['required']['opporigin']) ? ' class="fieldrequired"' : '') . '><label for="options_opporigin">' . $langs->trans('OpportunityOrigin') . '</label></td>';
		print '<td>' . $extrafields->showInputField('opporigin', GETPOST('options_opporigin', 'alphanohtml'), '', '', '', 'centpercent', $project, $project->table_element) . '</td>';
		print '</tr>';
	}

    // Description
    if (getDolGlobalInt('REEDCRM_PROJECT_DESCRIPTION_VISIBLE') > 0 && isModEnabled('fckeditor')) {
        print '<tr><td><label for="description">' . $langs->trans('Description') . '</label></td>';
        print '<td>';
        $dolEditor = new DolEditor('description', GETPOST('description', 'restricthtml'), '', 90, 'dolibarr_details', '', false, true, getDolGlobalString('FCKEDITOR_ENABLE_SOCIETE'), ROWS_3, '100%');
        print $dolEditor->Create(1);
        print '</td></tr>';
    }

    // Other attributes
    if (getDolGlobalInt('REEDCRM_PROJECT_EXTRAFIELDS_VISIBLE') > 0) {
        print reedcrm_quickcreation_extrafields_rows($project, $extrafields, $hookmanager, $action, (bool) $permissiontoaddcontact);
    }

	// Categories
	if (isModEnabled('categorie') && getDolGlobalInt('REEDCRM_PROJECT_CATEGORIES_VISIBLE') > 0) {
		print reedcrm_quickcreation_tags($form, 'categories_project', Categorie::TYPE_PROJECT);
	}

	print '</table>';

	print '</div>';
}
