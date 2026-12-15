<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    admin/call_notifications.php
 * \ingroup reedcrm
 * \brief   ReedCRM call notifications configuration page
 */

// Load Dolibarr environment
if (file_exists(__DIR__ . '/../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../saturne/saturne.main.inc.php';
} elseif (file_exists(__DIR__ . '/../../saturne/saturne.main.inc.php')) {
    require_once __DIR__ . '/../../saturne/saturne.main.inc.php';
} else {
    die('Include of saturne main fails: install Saturne next to this module (same parent folder, usually custom/; if this module is a symbolic link, next to its target)');
}

global $db, $langs, $user, $conf;

// Libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../lib/reedcrm.lib.php';
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';

// Translations
$langs->loadLangs(array("admin", "reedcrm@reedcrm"));

// Access control
if (!$user->admin) {
    accessforbidden();
}

// Parameters
$action = GETPOST('action', 'alpha');
$backtopage = GETPOST('backtopage', 'alpha');

// Initialize technical objects
$form      = new Form($db);
$phoneCall = new ReedcrmPhoneCall($db);

/*
 * Actions
 */

if ($action == 'updateconfig') {
    $call_notifications_disabled = GETPOST('REEDCRM_CALL_NOTIFICATIONS_DISABLED', 'alpha') ? 1 : 0;
    $call_check_frequency = GETPOSTINT('REEDCRM_CALL_CHECK_FREQUENCY');
    $auto_open_contact = GETPOST('REEDCRM_AUTO_OPEN_CONTACT', 'alpha') ? 1 : 0;
    $open_in_new_tab = GETPOST('REEDCRM_OPEN_IN_NEW_TAB', 'alpha') ? 1 : 0;
    $keyyo_token = GETPOST('REEDCRM_KEYYO_EXPECTED_TOKEN', 'alpha');

    // Validate frequency
    if ($call_check_frequency < 2) $call_check_frequency = 2;
    if ($call_check_frequency > 60) $call_check_frequency = 60;

    dolibarr_set_const($db, 'REEDCRM_CALL_NOTIFICATIONS_DISABLED', $call_notifications_disabled, 'int', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_CALL_CHECK_FREQUENCY', $call_check_frequency, 'int', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_AUTO_OPEN_CONTACT', $auto_open_contact, 'int', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_OPEN_IN_NEW_TAB', $open_in_new_tab, 'int', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_KEYYO_EXPECTED_TOKEN', $keyyo_token, 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
}

if ($action == 'update_lines') {
    // The lines come as lines[<row id>][<field>], an unchecked box is not posted
    $postedLines = GETPOST('lines', 'array');
    $error       = 0;
    foreach ($phoneCall->getLines() as $line) {
        $postedLine = $postedLines[$line->id] ?? null;
        if (!is_array($postedLine)) {
            continue;
        }
        $label   = dol_string_nohtmltag((string) ($postedLine['label'] ?? ''));
        $service = dol_string_nohtmltag((string) ($postedLine['service'] ?? ''));
        if ($phoneCall->updateLine($line->id, $label, $service, !empty($postedLine['ring_group']), !empty($postedLine['active'])) < 0) {
            $error++;
        }
    }

    if ($error > 0) {
        setEventMessages($phoneCall->error, null, 'errors');
    } else {
        setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/*
 * View
 */

$title = "ReedCRM - " . $langs->trans('CallNotifications');
$help_url = 'EN:Module_ReedCRM|FR:Module_ReedCRM|ES:Módulo_ReedCRM';
saturne_header(0,'', $title, $help_url);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'reedcrm_color@reedcrm');

// Configuration header
$head = reedcrm_admin_prepare_head();
print saturne_get_tabs_head($head, 'notifications', $title, 'reedcrm_color@reedcrm');

// Configuration form
print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="updateconfig">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans("Parameter") . '</td>';
print '<td>' . $langs->trans("Description") . '</td>';
print '<td class="center">' . $langs->trans("Value") . '</td>';
print '</tr>';

// Call notifications disabled
print '<tr class="oddeven">';
print '<td>' . $langs->trans('CallNotificationsDisabled') . '</td>';
print '<td>' . $langs->trans('CallNotificationsDisabledDesc') . '</td>';
print '<td class="center">';
print '<input type="checkbox" name="REEDCRM_CALL_NOTIFICATIONS_DISABLED" value="1"' . (getDolGlobalInt('REEDCRM_CALL_NOTIFICATIONS_DISABLED') ? ' checked' : '') . '>';
print '</td></tr>';

// Call check frequency
print '<tr class="oddeven">';
print '<td>' . $langs->trans('CallCheckFrequency') . '</td>';
print '<td>' . $langs->trans('CallCheckFrequencyDesc') . '</td>';
print '<td class="center">';
print '<input type="number" name="REEDCRM_CALL_CHECK_FREQUENCY" min="2" max="60" value="' . getDolGlobalInt('REEDCRM_CALL_CHECK_FREQUENCY', 5) . '">';
print '</td></tr>';

// Auto open contact
print '<tr class="oddeven">';
print '<td>' . $langs->trans('AutoOpenContact') . '</td>';
print '<td>' . $langs->trans('AutoOpenContactDesc') . '</td>';
print '<td class="center">';
print '<input type="checkbox" name="REEDCRM_AUTO_OPEN_CONTACT" value="1"' . (getDolGlobalInt('REEDCRM_AUTO_OPEN_CONTACT') ? ' checked' : '') . '>';
print '</td></tr>';

// Open in new tab
print '<tr class="oddeven">';
print '<td>' . $langs->trans('OpenInNewTab') . '</td>';
print '<td>' . $langs->trans('OpenInNewTabDesc') . '</td>';
print '<td class="center">';
print '<input type="checkbox" name="REEDCRM_OPEN_IN_NEW_TAB" value="1"' . (getDolGlobalInt('REEDCRM_OPEN_IN_NEW_TAB', 1) ? ' checked' : '') . '>';
print '</td></tr>';

// Keyyo token
print '<tr class="oddeven">';
print '<td>' . $langs->trans('KeyyoWebhookToken') . '</td>';
print '<td>' . $langs->trans('ReedCRMKeyyoSecurityToken') . '</td>';
print '<td class="center">';
print '<input type="text" name="REEDCRM_KEYYO_EXPECTED_TOKEN" value="' . getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN') . '" size="30">';
print '</td></tr>';

print '</table>';

print '<div class="center">';
print '<input type="submit" class="button button-save" value="' . $langs->trans("Save") . '">';
print '</div>';

print '</form>';

// Information section
print '<br>';
print load_fiche_titre($langs->trans('Information'), '', 'info');

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td colspan="2">' . $langs->trans("WebhookConfiguration") . '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td><strong>' . $langs->trans('WebhookURL') . '</strong></td>';
// URL to paste in the Keyyo Manager: Keyyo replaces the _KEYWORDS_ on each notification
$webhookUrl = dol_buildpath('/reedcrm/webhook/keyyo_webhook.php', 2) . '?';
if (getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN')) {
    $webhookUrl .= 'token=' . urlencode(getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN')) . '&';
}
$webhookUrl .= 'account=_ACCOUNT_&caller=_CALLER_&callee=_CALLEE_&callref=_CALLREF_&type=_N_TYPE_';
$webhookUrl .= '&dref=_DREF_&drefreplace=_DREF_REPLACE_&session=_SESSION_ID_&redirecting=_REDIRECTING_NUMBER_';
print '<td class="wordbreak">' . showValueWithClipboardCPButton($webhookUrl, 0) . '</td></tr>';

print '<tr class="oddeven">';
print '<td><strong>' . $langs->trans('Method') . '</strong></td>';
print '<td>POST ou GET</td></tr>';

print '<tr class="oddeven">';
print '<td><strong>' . $langs->trans('Parameters') . '</strong></td>';
print '<td>' . $langs->trans('KeyyoWebhookParametersHelp') . '</td></tr>';

print '</table>';

// Telephone lines, created by their first notification
print '<br>';
print load_fiche_titre($langs->trans('TelephonyLines'), '', 'fontawesome_fa-phone_fas_#63ACC9');
print '<div class="opacitymedium marginbottomonly">' . $langs->trans('TelephonyLinesHelp') . '</div>';

$phoneLines = $phoneCall->getLines();
if (empty($phoneLines)) {
    print '<div class="info">' . $langs->trans('TelephonyNoLineYet') . '</div>';
} else {
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update_lines">';

    print '<datalist id="telephony-services">';
    foreach (array_unique(array_filter(array_column($phoneLines, 'service'))) as $service) {
        print '<option value="' . dol_escape_htmltag($service) . '"></option>';
    }
    print '</datalist>';

    print '<div class="div-table-responsive-no-min">';
    print '<table class="noborder centpercent">';
    print '<tr class="liste_titre">';
    print '<td>' . $langs->trans('TelephonyNumber') . '</td>';
    print '<td>' . $langs->trans('Label') . '</td>';
    print '<td>' . $langs->trans('TelephonyService') . '</td>';
    print '<td class="center">' . $form->textwithpicto($langs->trans('TelephonyRingGroup'), $langs->trans('TelephonyRingGroupHelp')) . '</td>';
    print '<td class="center">' . $form->textwithpicto($langs->trans('TelephonyLineCounted'), $langs->trans('TelephonyLineCountedHelp')) . '</td>';
    print '<td class="center">' . $langs->trans('TelephonyLastCall') . '</td>';
    print '</tr>';

    foreach ($phoneLines as $line) {
        $fieldName = 'lines[' . $line->id . ']';

        print '<tr class="oddeven">';
        print '<td class="nowraponall">+' . dol_escape_htmltag($line->number) . '</td>';
        // The label is always posted, it tells the lines of the form from the ones created since it was displayed
        print '<td><input type="text" class="minwidth200" maxlength="128" name="' . $fieldName . '[label]" value="' . dol_escape_htmltag($line->label) . '"></td>';
        print '<td><input type="text" class="minwidth150" maxlength="128" list="telephony-services" name="' . $fieldName . '[service]" value="' . dol_escape_htmltag($line->service) . '"></td>';
        print '<td class="center"><input type="checkbox" name="' . $fieldName . '[ring_group]" value="1"' . ($line->ring_group ? ' checked' : '') . '></td>';
        print '<td class="center"><input type="checkbox" name="' . $fieldName . '[active]" value="1"' . ($line->active ? ' checked' : '') . '></td>';
        print '<td class="center">' . ($line->last_call > 0 ? dol_print_date($line->last_call, 'dayhour', 'tzuserrel') : '-') . '</td>';
        print '</tr>';
    }

    print '</table>';
    print '</div>';

    print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
    print '</form>';
}

// End of page
llxFooter();
