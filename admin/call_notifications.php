<?php
/* Copyright (C) 2025-2026 EVARISK <technique@evarisk.com>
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

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/security2.lib.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm.lib.php';
require_once __DIR__ . '/../class/reedcrmcallnotification.class.php';
require_once __DIR__ . '/../class/reedcrmmissedcalllist.class.php';
require_once __DIR__ . '/../class/reedcrmphonecall.class.php';
require_once __DIR__ . '/../class/reedcrmremotecaller.class.php';

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin']);

// Get parameters
$action     = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');

// Initialize technical objects
$form      = new Form($db);
$phoneCall = new ReedcrmPhoneCall($db);

// Security check - Administrators only, the page shows the token of the webhook
saturne_check_access(!empty($user->admin));

/*
 * Actions
 */

if ($action == 'update_webhook') {
    dolibarr_set_const($db, 'REEDCRM_KEYYO_EXPECTED_TOKEN', trim(GETPOST('REEDCRM_KEYYO_EXPECTED_TOKEN', 'alphanohtml')), 'chaine', 0, '', $conf->entity);

    setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'update_call_window') {
    // The page asks whether the window is shown, the constant tells it is disabled
    dolibarr_set_const($db, 'REEDCRM_CALL_NOTIFICATIONS_DISABLED', GETPOSTINT('call_window_shown') ? 0 : 1, 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_CALL_CHECK_FREQUENCY', ReedcrmCallNotification::boundFrequency(GETPOSTINT('REEDCRM_CALL_CHECK_FREQUENCY')), 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_AUTO_OPEN_CONTACT', GETPOSTINT('REEDCRM_AUTO_OPEN_CONTACT') ? 1 : 0, 'integer', 0, '', $conf->entity);
    dolibarr_set_const($db, 'REEDCRM_OPEN_IN_NEW_TAB', GETPOSTINT('REEDCRM_OPEN_IN_NEW_TAB') ? 1 : 0, 'integer', 0, '', $conf->entity);

    setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'update_missed_call_list') {
    $postedListId = GETPOSTINT(ReedcrmMissedCallList::PARAM);
    if ($postedListId == 0) {
        dolibarr_del_const($db, ReedcrmMissedCallList::PARAM, $conf->entity);
    } else {
        dolibarr_set_const($db, ReedcrmMissedCallList::PARAM, $postedListId, 'integer', 0, '', $conf->entity);
    }

    // The callers waiting go to the list at once
    $missedCallList = new ReedcrmMissedCallList($db);
    if ($missedCallList->sync() < 0) {
        setEventMessages($missedCallList->error, null, 'errors');
    } else {
        setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'update_remote_caller') {
    $postedUrl = trim(GETPOST(ReedcrmRemoteCaller::PARAM_URL, 'alphanohtml'));
    $remoteUrl = ReedcrmRemoteCaller::cleanUrl($postedUrl);
    $remoteKey = trim(GETPOST(ReedcrmRemoteCaller::PARAM_API_KEY, 'alphanohtml'));

    if ($postedUrl === '') {
        dolibarr_del_const($db, ReedcrmRemoteCaller::PARAM_URL, $conf->entity);
        dolibarr_del_const($db, ReedcrmRemoteCaller::PARAM_API_KEY, $conf->entity);
        setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
    } elseif ($remoteUrl === '') {
        setEventMessages($langs->trans('RemoteCallerBadUrl'), null, 'errors');
    } elseif ($remoteKey === '' && ($remoteUrl !== getDolGlobalString(ReedcrmRemoteCaller::PARAM_URL) || getDolGlobalString(ReedcrmRemoteCaller::PARAM_API_KEY) === '')) {
        // The key kept is for the address kept: it is not sent to another one
        setEventMessages($langs->trans('RemoteCallerKeyNeeded'), null, 'errors');
    } elseif (strpos($remoteKey, '://') !== false) {
        setEventMessages($langs->trans('RemoteCallerKeyIsAddress'), null, 'errors');
    } else {
        dolibarr_set_const($db, ReedcrmRemoteCaller::PARAM_URL, $remoteUrl, 'chaine', 0, '', $conf->entity);
        if ($remoteKey !== '') {
            dolibarr_set_const($db, ReedcrmRemoteCaller::PARAM_API_KEY, $remoteKey, 'chaine', 0, '', $conf->entity);
        }

        // Said right away: a wrong key would only show as a name missing in the list
        ReedcrmRemoteCaller::forgetAnswers();
        $remoteCaller = new ReedcrmRemoteCaller();
        if ($remoteCaller->ask([]) === null) {
            setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
            setEventMessages($remoteCaller->error, null, 'errors');
        } else {
            setEventMessages($langs->trans('RemoteCallerWorks', $remoteCaller->getName()), null, 'mesgs');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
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

$title   = $langs->trans('ModuleSetup', 'ReedCRM');
$helpUrl = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $helpUrl);

// Subheader
$linkback = '<a href="' . ($backtopage ?: DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1') . '">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'reedcrm_color@reedcrm');

// Configuration header
$head = reedcrm_admin_prepare_head();
print saturne_get_tabs_head($head, 'notifications', $title, 'reedcrm_color@reedcrm');

$phoneLines   = $phoneCall->getLines();
$lastCall     = empty($phoneLines) ? 0 : max(array_column($phoneLines, 'last_call'));
$webhookToken = getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN');

// Webhook: what Keyyo needs to notify the calls
print load_fiche_titre($langs->trans('KeyyoWebhook'), '', 'fontawesome_fa-link_fas_#63ACC9');
if ($webhookToken === '') {
    print info_admin($langs->trans('KeyyoWebhookNoToken'), 0, 0, '1', 'warning');
}

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update_webhook">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="titlefieldmiddle">' . $langs->trans('Parameter') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>' . $form->textwithpicto($langs->trans('KeyyoWebhookToken'), $langs->trans('KeyyoWebhookTokenHelp')) . '</td>';
print '<td><input type="text" class="minwidth300" id="REEDCRM_KEYYO_EXPECTED_TOKEN" name="REEDCRM_KEYYO_EXPECTED_TOKEN" value="' . dol_escape_htmltag($webhookToken) . '" autocomplete="off" spellcheck="false">';
if (!empty($conf->use_javascript_ajax)) {
    print ' ' . img_picto($langs->trans('Generate'), 'refresh', 'id="generate_token" class="linkobject"');
}
print '</td></tr>';

print '<tr class="oddeven">';
print '<td>' . $form->textwithpicto($langs->trans('WebhookURL'), $langs->trans('KeyyoWebhookParametersHelp')) . '</td>';
print '<td class="wordbreak">' . showValueWithClipboardCPButton(ReedcrmCallNotification::getWebhookUrl(), 0) . '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td>' . $langs->trans('TelephonyLastCall') . '</td>';
print '<td>' . ($lastCall > 0 ? dol_print_date($lastCall, 'dayhour', 'tzuserrel') : '<span class="opacitymedium">' . $langs->trans('KeyyoWebhookNoCall') . '</span>') . '</td>';
print '</tr>';

print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';
print dolJSToSetRandomPassword('REEDCRM_KEYYO_EXPECTED_TOKEN', 'generate_token');

// Call list the missed calls go to
$missedCallList     = new ReedcrmMissedCallList($db);
$missedCallListId   = $missedCallList->getListId();
$missedCallListNone = $missedCallListId == 0 && getDolGlobalInt(ReedcrmMissedCallList::PARAM) != 0;

$callList    = new CallList($db);
$callLists   = $callList->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, ['customsql' => 't.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')']);
$listOptions = [ReedcrmMissedCallList::NO_LIST => $langs->transnoentities('MissedCallListNone')];
if ($missedCallListId == 0) {
    $listOptions[0] = $langs->transnoentities('MissedCallListNew', $langs->transnoentities('MissedCallList'));
}
foreach (is_array($callLists) ? $callLists : [] as $optionList) {
    $listOptions[(int) $optionList->id] = $optionList->label;
}

print '<br>';
print load_fiche_titre($langs->trans('MissedCallList'), '', 'fontawesome_fa-phone-slash_fas_#63ACC9');
print '<div class="opacitymedium marginbottomonly">' . $langs->trans('MissedCallListHelp', ReedcrmMissedCallList::CALLED_DAYS) . '</div>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update_missed_call_list">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="titlefieldmiddle">' . $langs->trans('Parameter') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td><label for="' . ReedcrmMissedCallList::PARAM . '">' . $langs->trans('CallList') . '</label></td>';
print '<td>' . $form->selectarray(ReedcrmMissedCallList::PARAM, $listOptions, $missedCallListNone ? ReedcrmMissedCallList::NO_LIST : $missedCallListId, 0, 0, 0, '', 0, 0, 0, '', 'minwidth300') . '</td>';
print '</tr>';

print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Call window: what the called user sees
print '<br>';
print load_fiche_titre($langs->trans('CallWindow'), '', 'fontawesome_fa-bell_fas_#63ACC9');
print '<div class="opacitymedium marginbottomonly">' . $langs->trans('CallWindowHelp') . '</div>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update_call_window">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Parameter') . '</td>';
print '<td>' . $langs->trans('Description') . '</td>';
print '<td class="center">' . $langs->trans('Value') . '</td>';
print '</tr>';

$callWindowBoxes = [
    'call_window_shown'         => ['CallWindowShown', ReedcrmCallNotification::isEnabled()],
    'REEDCRM_AUTO_OPEN_CONTACT' => ['CallWindowAutoOpen', getDolGlobalInt('REEDCRM_AUTO_OPEN_CONTACT') > 0],
    'REEDCRM_OPEN_IN_NEW_TAB'   => ['CallWindowNewTab', getDolGlobalInt('REEDCRM_OPEN_IN_NEW_TAB', 1) > 0]
];
foreach ($callWindowBoxes as $fieldName => [$label, $checked]) {
    print '<tr class="oddeven">';
    print '<td><label for="' . $fieldName . '">' . $langs->trans($label) . '</label></td>';
    print '<td>' . $langs->trans($label . 'Description') . '</td>';
    print '<td class="center"><input type="checkbox" id="' . $fieldName . '" name="' . $fieldName . '" value="1"' . ($checked ? ' checked' : '') . '></td>';
    print '</tr>';
}

$frequency       = ReedcrmCallNotification::boundFrequency(getDolGlobalInt('REEDCRM_CALL_CHECK_FREQUENCY'));
$frequencyLimits = ReedcrmCallNotification::CHECK_FREQUENCY;

print '<tr class="oddeven">';
print '<td><label for="REEDCRM_CALL_CHECK_FREQUENCY">' . $langs->trans('CallCheckFrequency') . '</label></td>';
print '<td>' . $langs->trans('CallCheckFrequencyDescription', $frequencyLimits['min'], $frequencyLimits['max']) . '</td>';
print '<td class="center"><input type="number" class="width50 center" id="REEDCRM_CALL_CHECK_FREQUENCY" name="REEDCRM_CALL_CHECK_FREQUENCY" min="' . $frequencyLimits['min'] . '" max="' . $frequencyLimits['max'] . '" value="' . $frequency . '"></td>';
print '</tr>';

print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('Save') . '"></div>';
print '</form>';

// Telephone lines, created by their first notification
print '<br>';
print load_fiche_titre($langs->trans('TelephonyLines'), '', 'fontawesome_fa-phone_fas_#63ACC9');
print '<div class="opacitymedium marginbottomonly">' . $langs->trans('TelephonyLinesHelp') . '</div>';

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

// Another Dolibarr, asked for the callers nothing is known of here
$remoteKeySaved = getDolGlobalString(ReedcrmRemoteCaller::PARAM_API_KEY) !== '';

print '<br>';
print load_fiche_titre($langs->trans('RemoteCaller'), '', 'fontawesome_fa-address-book_fas_#63ACC9');
print '<div class="opacitymedium marginbottomonly">' . $langs->trans('RemoteCallerHelp') . '</div>';

print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
print '<input type="hidden" name="token" value="' . newToken() . '">';
print '<input type="hidden" name="action" value="update_remote_caller">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="titlefieldmiddle">' . $langs->trans('Parameter') . '</td>';
print '<td>' . $langs->trans('Value') . '</td>';
print '</tr>';

print '<tr class="oddeven">';
print '<td><label for="' . ReedcrmRemoteCaller::PARAM_URL . '">' . $form->textwithpicto($langs->trans('RemoteCallerUrl'), $langs->trans('RemoteCallerUrlHelp')) . '</label></td>';
print '<td><input type="url" class="minwidth300" id="' . ReedcrmRemoteCaller::PARAM_URL . '" name="' . ReedcrmRemoteCaller::PARAM_URL . '" value="' . dol_escape_htmltag(getDolGlobalString(ReedcrmRemoteCaller::PARAM_URL)) . '" placeholder="https://"></td>';
print '</tr>';

// The key is never shown again, a left empty field keeps it
print '<tr class="oddeven">';
print '<td><label for="' . ReedcrmRemoteCaller::PARAM_API_KEY . '">' . $form->textwithpicto($langs->trans('RemoteCallerKey'), $langs->trans('RemoteCallerKeyHelp')) . '</label></td>';
print '<td><input type="password" class="minwidth300" id="' . ReedcrmRemoteCaller::PARAM_API_KEY . '" name="' . ReedcrmRemoteCaller::PARAM_API_KEY . '" autocomplete="new-password" placeholder="' . ($remoteKeySaved ? dol_escape_htmltag($langs->transnoentities('RemoteCallerKeySaved')) : '') . '"></td>';
print '</tr>';

print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="' . $langs->trans('RemoteCallerSaveAndTest') . '"></div>';
print '</form>';

// Page end
print dol_get_fiche_end();
llxFooter();
$db->close();
