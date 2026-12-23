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
 * \file    ajax/get_relaunches_list.php
 * \ingroup reedcrm
 * \brief   AJAX endpoint to get filtered list of relaunches for tooltip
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
if (!defined('NOREQUIREAJAX')) {
    define('NOREQUIREAJAX', '0');
}

// Load Dolibarr environment
if (file_exists('../../main.inc.php')) {
    require_once __DIR__ . '/../../main.inc.php';
} elseif (file_exists('../../../main.inc.php')) {
    require_once __DIR__ . '/../../../main.inc.php';
} else {
    die('Include of main fails');
}

global $conf, $db, $langs, $user;
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';

// This endpoint boots on the core main.inc.php, which only brings main.lang. Without this the
// module keys of the table header render as raw keys, while Date / Status / Done / ToDo work
// because they live in main.lang.
$langs->loadLangs(['reedcrm@reedcrm']);

// Security check
if (!$user->hasRight('agenda', 'myactions', 'read') && !$user->hasRight('agenda', 'allactions', 'read')) {
    top_httphead('application/json');
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit;
}

$projectId  = GETPOSTINT('project_id');
$actionType = GETPOST('action_type', 'aZ09'); // AC_TEL, AC_EMAIL, AC_RDV, or other
$socid      = GETPOSTINT('socid');
$scope      = GETPOST('scope', 'aZ09'); // #873: 'past' or 'upcoming'

// The two-button widget asks for a temporal bucket instead of a type. The legacy per-type path
// below is left untouched for the callers that still send action_type alone.
if (!empty($scope) && (!empty($projectId) || !empty($socid))) {
    require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

    $rows            = reedcrm_get_relaunch_rows($db, $projectId, $socid, $scope, GETPOSTINT('limit'));
    $rowProposals    = reedcrm_get_events_proposals($db, $user, array_column($rows, 'id'));
    $rowDescriptions = reedcrm_get_relaunch_descriptions($db, $user, $rows);

    ob_start();
    require __DIR__ . '/../core/tpl/view/eventpro/relaunch_list_panel.tpl.php';
    $html = ob_get_clean();

    top_httphead('application/json');
    echo json_encode(['success' => true, 'html' => $html]);

    $db->close();
    exit;
}

if (empty($actionType) || (empty($projectId) && empty($socid))) {
    top_httphead('application/json');
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing parameters']);
    exit;
}

$filter = ' AND a.id IN (SELECT c.fk_actioncomm FROM ' . MAIN_DB_PREFIX . 'categorie_actioncomm as c WHERE c.fk_categorie = ' . ((int) $conf->global->REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG) . ')';

$actionComm = new ActionComm($db);
if (!empty($projectId)) {
    // Load project to get its socid as fallback
    $project = new Project($db);
    if ($project->fetch($projectId) <= 0) {
        top_httphead('application/json');
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Project not found']);
        exit;
    }
    $actionComms = $actionComm->getActions($socid ?: $project->socid, $projectId, 'project', $filter, 'a.datec');
} else {
    // Thirdparty context: fetch all actions for the societe regardless of project
    $actionComms = $actionComm->getActions($socid, '', '', $filter, 'a.datec');
}

if (is_string($actionComms)) {
    top_httphead('application/json');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error fetching actions: ' . $actionComms]);
    exit;
}

ob_start();

if (is_array($actionComms) && !empty($actionComms)) {
    $limit = GETPOSTINT('limit');
    if ($limit > 0) {
        $actionComms = array_slice($actionComms, 0, $limit);
    }

    print '<div class="reedcrm-relaunch-tooltip-content">';
    print '<table class="noborder centpercent">';

    // Column order follows what a relance carries: when, who, what, where it stands
    print '<tr class="liste_titre">';
    print '<td style="width: 130px;">' . $langs->trans('Date') . '</td>';
    print '<td style="width: 50px;" class="center">' . $langs->trans('RelaunchWho') . '</td>';
    print '<td>' . $langs->trans('RelaunchWhat') . '</td>';
    print '<td style="width: 90px;" class="right">' . $langs->trans('Status') . '</td>';
    print '</tr>';

    foreach ($actionComms as $ac) {
        // When type is 'all', show every action without filtering
        if ($actionType !== 'all') {
            $matchesType = false;
            if ($actionType == 'AC_TEL' && ($ac->type_code == 'AC_TEL' || (isset($ac->code) && $ac->code == 'AC_TEL'))) {
                $matchesType = true;
            } elseif ($actionType == 'AC_EMAIL' && ($ac->type_code == 'AC_EMAIL' || (isset($ac->code) && $ac->code == 'AC_EMAIL'))) {
                $matchesType = true;
            } elseif ($actionType == 'AC_RDV' && ($ac->type_code == 'AC_RDV' || (isset($ac->code) && $ac->code == 'AC_RDV'))) {
                $matchesType = true;
            } elseif ($actionType != 'AC_TEL' && $actionType != 'AC_EMAIL' && $actionType != 'AC_RDV') {
                // For "other" type, exclude AC_TEL, AC_EMAIL, AC_RDV
                if ($ac->type_code != 'AC_TEL' && $ac->type_code != 'AC_EMAIL' && $ac->type_code != 'AC_RDV' &&
                    (!isset($ac->code) || ($ac->code != 'AC_TEL' && $ac->code != 'AC_EMAIL' && $ac->code != 'AC_RDV'))) {
                    $matchesType = true;
                }
            }

            if (!$matchesType) {
                continue;
            }
        }

        $contactName = '';
        if (!empty($ac->contact_id)) {
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            $contact = new Contact($db);
            if ($contact->fetch($ac->contact_id) > 0) {
                // getNomUrl(-2) returns ONLY the photo avatar without the text.
                $contactName = $contact->getNomUrl(-2, '', 0, '', -1, 0, '');
            }
        }

        $userName = '';
        if (!empty($ac->userownerid)) {
            require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
            $userOwner = new User($db);
            if ($userOwner->fetch($ac->userownerid) > 0) {
                // getNomUrl(-2) returns ONLY the photo avatar without the text.
                $userName = $userOwner->getNomUrl(-2, '', 0, 0, 24, 0, '', '');
            }
        }

        print '<tr class="oddeven">';

        // Date & Action ID
        print '<td class="nowrap" style="min-width: 130px;">';
        // getNomUrl(1, -1) prints the picto and the reference (ID) instead of the label
        print '<div class="opacitymedium" style="margin-bottom: 2px;">' . $ac->getNomUrl(1, -1) . '</div>';
        print dol_print_date($ac->datep, 'dayhour', 'tzuser');
        print '</td>';

        // Who
        print '<td class="nowrap center">';
        if ($contactName) {
            print '<div style="margin-bottom: 2px;">' . $contactName . '</div>';
        }
        if ($userName) {
            print '<div>' . $userName . '</div>';
        }
        print '</td>';

        // What: the label wraps instead of being cut on one line, which left barely 45 characters of it (#653)
        print '<td class="reedcrm-relaunch-tooltip-what">';
        if (dol_strlen($ac->label)) {
            print '<strong>' . dol_escape_htmltag($ac->label) . '</strong>';
        }
        if (!empty($ac->note_private)) {
            $note = dolGetFirstLineOfText(dol_string_nohtmltag($ac->note_private, 1));
            print (dol_strlen($ac->label) ? '<br>' : '') . '<span class="opacitymedium">' . dol_escape_htmltag(dol_trunc($note, 80)) . '</span>';
        }
        print '</td>';

        // Status
        print '<td class="right">';
        if (!isset($ac->percentage) || $ac->percentage < 0) {
            // -1 is the Dolibarr value for an event that does not track progress at all
            print '<span class="opacitymedium">' . $langs->trans('ActionNotApplicable') . '</span>';
        } elseif ($ac->percentage >= 100) {
            print '<span class="badge badge-status4">' . $langs->trans('Done') . '</span>';
        } elseif ($ac->percentage > 0) {
            print '<span class="badge">' . $ac->percentage . '%</span>';
        } else {
            print '<span class="badge badge-status1">' . $langs->trans('ToDo') . '</span>';
        }
        print '</td>';

        print '</tr>';
    }

    print '</table>';
    print '</div>';
} else {
    print '<div class="reedcrm-relaunch-tooltip-empty">' . $langs->trans('NoEvents') . '</div>';
}

$html = ob_get_clean();

top_httphead('application/json');

echo json_encode(['success' => true, 'html' => $html]);
exit;

