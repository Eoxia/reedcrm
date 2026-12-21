<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/frontend/reedcrm_quickcreation_actions_frontend.tpl.php
 * \ingroup reedcrm
 * \brief   Template page for quick creation action frontend
 */

/**
 * The following vars must be defined :
 * Global     : $conf, $langs, $user
 * Parameters : $action, $subaction
 * Objects    : $extraFields, $geolocation, $project
 * Variable   : $error, $permissionToAddProject
 */

// Protection to avoid direct call of template
if (empty($permissionToAddProject)) {
    accessforbidden();
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once __DIR__ . '/../../../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../../../lib/reedcrm_project_contact.lib.php';
require_once __DIR__ . '/../../../lib/reedcrm_pwa_list.lib.php';
require_once __DIR__ . '/../../../lib/reedcrm_quicknote.lib.php';
dol_include_once('/saturne/lib/medias.lib.php');

// --- Début des actions de la brique média Saturne ---
$saturneModule = GETPOST('module_name', 'alpha');
$saturneSubDir = GETPOST('sub_dir', 'alphanohtml');

// Upload folder of the quick creation block, the only one whose photos can be analysed
$quickCreationSubDir = 'tmp/' . saturne_get_upload_token('reedcrm_quickcreation_' . $user->id);

if ($action == 'uploadPhoto' && !empty($saturneModule)) {

    $moduleNameLowerCase = dol_strtolower($saturneModule);
    $uploadDir           = !empty($conf->$moduleNameLowerCase->dir_output)
        ? $conf->$moduleNameLowerCase->dir_output
        : $conf->ecm->dir_output . '/' . $moduleNameLowerCase;
    if (!empty($saturneSubDir)) {
        $uploadDir .= '/' . $saturneSubDir;
    }

    if (!dol_is_dir($uploadDir)) {
        dol_mkdir($uploadDir);
    }

    // Validate that every uploaded file is a real image via MIME type
    $uploadedFiles = isset($_FILES['userfile']) ? $_FILES['userfile'] : [];
    $invalidFile   = false;
    if (!empty($uploadedFiles['tmp_name'])) {
        require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

        $tmpNames  = is_array($uploadedFiles['tmp_name']) ? $uploadedFiles['tmp_name'] : [$uploadedFiles['tmp_name']];
        $origNames = is_array($uploadedFiles['name']) ? $uploadedFiles['name'] : [$uploadedFiles['name']];
        foreach ($tmpNames as $key => $tmpName) {
            if (empty($tmpName)) {
                continue;
            }
            $origName = (string) ($origNames[$key] ?? '');
            $finfo    = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = (string) $finfo->file($tmpName);
            if (strpos($mimeType, 'image/') !== 0 || $mimeType === 'image/svg+xml' || image_format_supported($origName) < 0) {
                $invalidFile = true;
                break;
            }
        }
    }

    if ($invalidFile) {
        setEventMessages($langs->trans('ErrorFileNotAnImage'), null, 'errors');
    } else {
        $allowOverwrite = GETPOSTINT('overwrite') ? 1 : 0;
        if (!dol_is_dir($uploadDir)) {
            dol_mkdir($uploadDir);
        }

        $res = dol_add_file_process($uploadDir, $allowOverwrite, 1, 'userfile', '', null, '', 1);

        if ($res > 0) {
            setEventMessages($langs->trans('PhotoWellSent'), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('PhotoNotSent'), null, 'errors');
        }

        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            if ($saturneModule === 'project' && $saturneSubDir === $quickCreationSubDir) {
                print reedcrm_quickcreation_media_block($saturneSubDir);
            } else {
                print saturne_render_media_block($saturneModule, $saturneSubDir);
            }
            exit;
        }
    }
}

if ($action == 'delete_audio' && !empty($saturneModule)) {
    $audioFilename = basename(GETPOST('filename', 'alpha'));

    // The browser names the folder: only the one of the quick creation of the user, or the one of an opportunity
    // he may edit (list of the App), may lose a recording
    $audioFolderAllowed = $saturneModule === 'project' && !empty($saturneSubDir)
        && ($saturneSubDir === $quickCreationSubDir || reedcrm_user_can_edit_project_folder($user, $saturneSubDir));

    $filePath = $conf->project->dir_output . '/' . $saturneSubDir . '/' . $audioFilename;
    if ($audioFolderAllowed && !empty($audioFilename) && dol_is_file($filePath) && dol_delete_file($filePath)) {
        setEventMessages($langs->trans('FileDeleted'), null, 'mesgs');
    } else {
        setEventMessages($langs->trans('ErrorFileNotDeleted'), null, 'errors');
    }
}

if ($action == 'add_audio' && !empty($saturneModule) && !empty($_FILES['audio']['tmp_name'])) {
    $fileInfo  = new finfo(FILEINFO_MIME_TYPE);
    $audioType = (string) $fileInfo->file($_FILES['audio']['tmp_name']);
    $isAudio   = strpos($audioType, 'audio/') === 0 || in_array($audioType, ['video/webm', 'video/mp4', 'application/ogg'], true);

    if ($isAudio && $_FILES['audio']['size'] <= getDolGlobalInt('MAIN_UPLOAD_DOC') * 1024) {
        $audioModLower  = dol_strtolower($saturneModule);

        $uploadDir = !empty($conf->$audioModLower->dir_output)
            ? $conf->$audioModLower->dir_output
            : $conf->ecm->dir_output . '/' . $audioModLower;
        if (!empty($saturneSubDir)) {
            $uploadDir .= '/' . $saturneSubDir;
        }

        if (!dol_is_dir($uploadDir)) {
            dol_mkdir($uploadDir);
        }

        $fileName = dol_print_date(dol_now(), 'dayhourlog') . '_audio.wav';
        $destFile = $uploadDir . '/' . $fileName;

        // Recording of the quick creation that describeAudio writes up, only once it is really saved
        $isQuickCreationAudio = $saturneModule === 'project' && $saturneSubDir === $quickCreationSubDir;
        if ($isQuickCreationAudio) {
            unset($_SESSION['reedcrm_quickcreation_audio']);
        }

        if (move_uploaded_file($_FILES['audio']['tmp_name'], $destFile)) {
            if ($isQuickCreationAudio) {
                $_SESSION['reedcrm_quickcreation_audio'] = $fileName;
            }
            setEventMessages($langs->trans('PhotoWellSent'), null, 'mesgs');
        } else {
            setEventMessages($langs->trans('PhotoNotSent'), null, 'errors');
        }
    }
}

if ($action == 'deletePhoto' && !empty($saturneModule)) {
    require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

    $photoName = basename(GETPOST('filename', 'alphanohtml'));
    $photoDir  = $conf->project->dir_output . '/' . $saturneSubDir;

    // The browser names the folder: only the one of the quick creation of the user, or the one of an opportunity
    // he may edit (list of the App), may lose a photo. The folder of an opportunity holds its documents as well
    $photoFolderAllowed = $saturneModule === 'project' && !empty($saturneSubDir)
        && ($saturneSubDir === $quickCreationSubDir || reedcrm_user_can_edit_project_folder($user, $saturneSubDir));

    if ($photoFolderAllowed && dol_strlen($photoName) > 0 && image_format_supported($photoName) >= 0 && dol_is_file($photoDir . '/' . $photoName) && dol_delete_file($photoDir . '/' . $photoName)) {
        foreach (['mini', 'small', 'medium', 'large'] as $photoSize) {
            $photoThumb = $photoDir . '/thumbs/' . saturne_get_thumb_name($photoName, $photoSize);
            if (dol_is_file($photoThumb)) {
                dol_delete_file($photoThumb);
            }
        }
    } else {
        setEventMessages($langs->trans('ErrorFileNotDeleted'), null, 'errors');
    }

    // The editor draws the gallery again from the answer
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        if ($photoFolderAllowed) {
            print $saturneSubDir === $quickCreationSubDir ? reedcrm_quickcreation_media_block($saturneSubDir) : saturne_render_media_block($saturneModule, $saturneSubDir);
        }
        exit;
    }
}
// --- Fin des actions de la brique média Saturne ---

// Edits of an existing project from its card: same rule as the project card of Dolibarr, the user must be allowed to
// edit that project (without "Create/modify all projects", a public project or one the user is a contact of)
$projectEditActions = ['updateopppercent', 'updateopporigin', 'updateoppsalesrep', 'updateopptitle', 'addoppcontact', 'removeoppcontact', 'updateoppsocid', 'updateoppamount', 'updateoppcontact', 'updateoppdates', 'getoppcontacts', 'pickoppcontact'];
if (in_array($action, $projectEditActions)) {
    $editedProjectId = GETPOSTINT('projectid');
    $editAllowed     = true;
    if ($action == 'removeoppcontact') {
        // The chip only sends its link, which must be a contact of a project (a link already removed is left to the action)
        $editedProjectId = 0;
        $resqlLink       = $db->query('SELECT ec.element_id, ctc.element FROM ' . MAIN_DB_PREFIX . 'element_contact as ec LEFT JOIN ' . MAIN_DB_PREFIX . 'c_type_contact as ctc ON ctc.rowid = ec.fk_c_type_contact WHERE ec.rowid = ' . GETPOSTINT('link_id'));
        if ($resqlLink && ($objLink = $db->fetch_object($resqlLink))) {
            $editedProjectId = (int) $objLink->element_id;
            $editAllowed     = ($objLink->element == 'project');
        }
    }

    if ($editAllowed && $editedProjectId > 0) {
        $editedProject = new Project($db);
        if ($editedProject->fetch($editedProjectId) > 0) {
            $editAllowed = ($editedProject->restrictedProjectArea($user, 'write') > 0);
        }
    }

    if (!$editAllowed) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')]);
        exit;
    }
}

if ($action == 'updateopppercent') {
    $projectId = GETPOST('projectid', 'int');
    $newPercent = GETPOST('percent', 'int');
    $res = array('success' => false);

    if ($projectId > 0) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0) {
            $oldPercent = $proj->opp_percent;
            $proj->opp_percent = $newPercent;
            // Status of the dictionary matching the probability: won and lost are left to the closing of the
            // opportunity (the gauge of the project card), the row IDs of the dictionary differ from one instance to the other
            $proj->opp_status = reedcrm_get_opp_status_for_percent((int) $newPercent);
            // A card of the opportunity board dropped on a step names it: two steps may share a probability
            $wantedStatusId = GETPOSTINT('oppstatus');
            if ($wantedStatusId > 0) {
                $wantedStatusCode = (string) getDictionaryValue('c_lead_status', 'code', $wantedStatusId);
                if ($wantedStatusCode !== '' && $wantedStatusCode !== 'WON' && $wantedStatusCode !== 'LOST') {
                    $proj->opp_status = $wantedStatusId;
                }
            }

            // Last event of the project before the update: the one the update adds comes after it
            $lastEventId = 0;
            $resqlLast   = $db->query('SELECT MAX(id) as id FROM ' . MAIN_DB_PREFIX . 'actioncomm WHERE fk_project = ' . ((int) $proj->id));
            if ($resqlLast && ($objLast = $db->fetch_object($resqlLast))) {
                $lastEventId = (int) $objLast->id;
            }

            // Update the project
            if ($proj->update($user) > 0) {
                $res['success'] = true;
                // The step the probability led to: the opportunity board moves the card to its column
                $res['opp_status'] = (int) $proj->opp_status;

                // Intercept the auto-generated "Projet modifié" Agenda event and overwrite its label. Only the one
                // this update added: another event of the same second (the project validated again by the gauge
                // of the project card, just before) keeps its label
                require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

                $sqlFindEvent = "SELECT id FROM " . MAIN_DB_PREFIX . "actioncomm
                                 WHERE fk_project = " . (int)$proj->id . " AND id > " . $lastEventId . "
                                 AND code = 'AC_PROJECT_MODIFY'
                                 ORDER BY id DESC LIMIT 1";
                $resqlFound = $db->query($sqlFindEvent);
                if ($resqlFound && $db->num_rows($resqlFound) > 0) {
                    $objEvent = $db->fetch_object($resqlFound);
                    $autoEvent = new ActionComm($db);
                    if ($autoEvent->fetch($objEvent->id) > 0) {
                        $autoEvent->label = $proj->ref . "-Status-Opp. : " . (int)$oldPercent . "% à " . (int)$newPercent . "%";
                        $autoEvent->note_private = "L'utilisateur " . $user->login . " a modifié la probabilité de " . (int)$oldPercent . "% à " . (int)$newPercent . "%.";
                        // Prevent infinite loop by not triggering the action update again
                        $autoEvent->update($user, 1);
                    }
                }
            } else {
                $res['error'] = !empty($proj->errors) ? $proj->errors : $proj->error;
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'updateopporigin') {
    $projectId = GETPOST('projectid', 'int');
    $newOrigin = GETPOST('origin', 'aZ09');
    $res = array('success' => false);

    if ($projectId > 0) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0) {
            $proj->fetch_optionals();
            $proj->array_options['options_opporigin'] = $newOrigin;
            
            if ($proj->insertExtraFields() > 0) {
                // If it worked, we might want to return the translated label of the origin
                $res['success'] = true;
                
                // Fetch the actual label from c_opporigin if it exists (assuming it is a dictionary)
                // Extrafields might be populated via dictionary, we'll return the raw value, the frontend JS can use the selected option text
                $res['new_origin'] = $newOrigin;
            } else {
                $res['error'] = !empty($proj->errors) ? $proj->errors : $proj->error;
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'updateoppsalesrep') {
    $projectId = GETPOST('projectid', 'int');
    $salesrepId = GETPOST('salesrepid', 'int');
    $res = array('success' => false);

    if ($projectId > 0) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0) {
            if (reedcrm_project_set_sales_rep($db, $proj, (int) $salesrepId, $user) > 0) {
                // Without a new one, the next sales representative still linked takes over
                $salesReps = reedcrm_project_get_sales_reps($db, (int) $proj->id);

                $res['success']           = true;
                $res['new_salesrep_id']   = $salesReps[0]['user_id'] ?? 0;
                $res['new_salesrep_name'] = $salesReps[0]['name'] ?? '';
            } else {
                $res['error'] = 'Could not update sales representative link';
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}


if ($action == 'updateopptitle') {
    $projectId = GETPOST('projectid', 'int');
    $newTitle = trim(GETPOST('title'));
    $res = array('success' => false);

    if ($projectId > 0 && !empty($newTitle)) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0) {
            $oldTitle = $proj->title;
            $proj->title = $newTitle;
            
            if ($proj->update($user) > 0) {
                $res['success'] = true;
                $res['escaped_title'] = dol_escape_htmltag($newTitle);
                
                // Intercept the auto-generated "Projet modifié" Agenda event and overwrite its label
                require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
                
                $sqlFindEvent = "SELECT id FROM " . MAIN_DB_PREFIX . "actioncomm 
                                 WHERE fk_project = " . (int)$proj->id . " 
                                 ORDER BY datec DESC LIMIT 1";
                $resqlFound = $db->query($sqlFindEvent);
                if ($resqlFound && $db->num_rows($resqlFound) > 0) {
                    $objEvent = $db->fetch_object($resqlFound);
                    $autoEvent = new ActionComm($db);
                    if ($autoEvent->fetch($objEvent->id) > 0) {
                        $autoEvent->label = $proj->ref . " - " . $oldTitle . " -> " . $newTitle;
                        $autoEvent->note_private = "L'utilisateur " . $user->login . " a modifié le libellé de l'opportunité : '" . $oldTitle . "' vers '" . $newTitle . "'.";
                        // Prevent infinite loop by not triggering the action update again
                        $autoEvent->update($user, 1);
                    }
                }
            } else {
                $res['error'] = !empty($proj->errors) ? $proj->errors : $proj->error;
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'search_tiers_ajax') {
    $q   = GETPOST('q', 'alpha');
    $res = ['results' => []];

    // Only the third parties the user may read, as the third party list of the App
    $readableSql = reedcrm_pwa_list_get_thirdparty_sql($user, 's.rowid');

    if (strlen($q) === 0) {
        // No search term: return the 20 most recently modified companies
        $sql = "SELECT s.rowid, s.nom FROM " . MAIN_DB_PREFIX . "societe AS s
                WHERE s.entity IN (" . getEntity('societe') . ")
                  AND s.client IN (1, 2, 3)" . $readableSql . "
                ORDER BY s.tms DESC
                LIMIT 20";
    } else {
        // Search by name (clients/prospects only)
        $sql = "SELECT s.rowid, s.nom FROM " . MAIN_DB_PREFIX . "societe AS s
                WHERE s.nom LIKE '%" . $db->escape($q) . "%'
                  AND s.entity IN (" . getEntity('societe') . ")
                  AND s.client IN (1, 2, 3)" . $readableSql . "
                ORDER BY s.nom
                LIMIT 50";
    }

    $resql = $user->hasRight('societe', 'lire') ? $db->query($sql) : false;
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $res['results'][] = ['id' => $obj->rowid, 'text' => $obj->nom];
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'search_contact_ajax') {
    $q         = GETPOST('q', 'alpha');
    $projectId = GETPOST('projectid', 'int');
    $socidDirect = GETPOST('socid', 'int');
    $res       = ['results' => []];

    // Resolve the socid: either passed directly or via projectid
    $targetSocId = 0;
    if ($socidDirect > 0) {
        $targetSocId = $socidDirect;
    } elseif ($projectId > 0) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0 && $proj->socid > 0) {
            $targetSocId = (int)$proj->socid;
        }
    }

    // Require minimum 2 chars only when q is provided and socid was resolved via projectid search
    // When called with socid directly (preload mode), q can be empty → returns all contacts
    if (($socidDirect > 0 || strlen($q) >= 2) && reedcrm_pwa_list_can_offer_contacts($db, $user, (int) $targetSocId)) {
        $whereQ = reedcrm_pwa_list_get_contact_sql($user, 'sp');
        if (strlen($q) >= 1) {
            $whereQ .= " AND (sp.firstname LIKE '%" . $db->escape($q) . "%' OR sp.lastname LIKE '%" . $db->escape($q) . "%')";
        }
        $sql   = "SELECT sp.rowid, sp.firstname, sp.lastname FROM " . MAIN_DB_PREFIX . "socpeople AS sp WHERE sp.fk_soc = " . ((int) $targetSocId) . $whereQ . " ORDER BY sp.lastname, sp.firstname LIMIT 100";
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $res['results'][] = ['id' => $obj->rowid, 'text' => trim($obj->firstname . ' ' . $obj->lastname)];
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}


if ($action == 'addoppcontact') {
    $projectId = GETPOST('projectid', 'int');
    $contactId = GETPOST('contactid', 'int');
    $res = ['success' => false];

    if ($projectId > 0 && $contactId > 0) {
        $proj = new Project($db);
        // Its details are copied on the project: only a contact the user could have been offered
        $contactToAdd = new Contact($db);
        if ($contactToAdd->fetch($contactId) <= 0 || !reedcrm_pwa_list_can_offer_contacts($db, $user, (int) $contactToAdd->socid) || ($contactToAdd->priv && $contactToAdd->user_creation_id != $user->id)) {
            $res['error'] = $langs->transnoentities('NotEnoughPermissions');
        } elseif ($proj->fetch($projectId) > 0) {
            // Add contact as PROJECTCONTRIBUTOR (Option A: fixed role)
            $resAdd = $proj->add_contact($contactId, 'PROJECTCONTRIBUTOR', 'external');

            // add_contact() returns 1, not the id of the link, which the chip sends back to be removed: look it up
            // (also when the contact was already linked, add_contact() then returns 0 or -4)
            $linkId = 0;
            if ($resAdd >= 0 || $resAdd == -4) {
                $sqlLinkId = "SELECT ec.rowid FROM " . MAIN_DB_PREFIX . "element_contact ec
                              JOIN " . MAIN_DB_PREFIX . "c_type_contact ctc ON ctc.rowid = ec.fk_c_type_contact
                             WHERE ec.element_id = " . (int)$projectId . "
                               AND ec.fk_socpeople = " . (int)$contactId . "
                               AND ctc.element = 'project'
                               AND ctc.source = 'external'
                               AND ctc.code = 'PROJECTCONTRIBUTOR'
                             ORDER BY ec.rowid DESC
                             LIMIT 1";
                $rLinkId = $db->query($sqlLinkId);
                $oLinkId = $rLinkId ? $db->fetch_object($rLinkId) : null;
                $linkId  = $oLinkId ? (int)$oLinkId->rowid : 0;
            }

            if ($resAdd > 0) {
                $res['success']  = true;
                $res['link_id']  = $linkId;
                $res['contact_url'] = DOL_URL_ROOT . '/contact/card.php?id=' . $contactId;

                // Update project extrafields with latest contact (optional — keeps row2 in sync)
                require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
                $contact = new Contact($db);
                if ($contact->fetch($contactId) > 0) {
                    $proj->fetch_optionals();
                    $proj->array_options['options_reedcrm_firstname'] = $contact->firstname;
                    $proj->array_options['options_reedcrm_lastname']  = $contact->lastname;
                    $proj->array_options['options_projectphone']      = !empty($contact->phone_pro) ? $contact->phone_pro : $contact->phone_perso;
                    $proj->array_options['options_reedcrm_email']     = $contact->email;
                    $proj->updateExtraField('reedcrm_firstname');
                    $proj->updateExtraField('reedcrm_lastname');
                    $proj->updateExtraField('projectphone');
                    $proj->updateExtraField('reedcrm_email');
                }

                // Log action event
                require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
                $autoEvent = new ActionComm($db);
                $autoEvent->type_code    = 'AC_OTH';
                $autoEvent->label        = "Ajout d'un contact au projet";
                $autoEvent->datep        = dol_now();
                $autoEvent->datef        = dol_now();
                $autoEvent->percentage   = 100;
                $autoEvent->fk_project   = $projectId;
                $autoEvent->note_private = "Le contact ID $contactId a été ajouté au projet depuis l'application ReedCRM.";
                $autoEvent->userownerid  = $user->id;
                $autoEvent->create($user);
            } elseif ($linkId > 0) {
                // Already linked — return the existing link_id
                $res['success']     = true;
                $res['link_id']     = $linkId;
                $res['contact_url'] = DOL_URL_ROOT . '/contact/card.php?id=' . $contactId;
            } else {
                $res['error'] = $proj->error . ' (code: ' . $resAdd . ')';
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'removeoppcontact') {
    $linkId = GETPOST('link_id', 'int');
    $res = ['success' => false];
    if ($linkId > 0) {
        $sql   = "DELETE FROM " . MAIN_DB_PREFIX . "element_contact WHERE rowid = " . (int)$linkId;
        $resql = $db->query($sql);
        if ($resql) {
            // Dolibarr affected_rows() takes no parameter
            $affected = $db->affected_rows($resql);
            // Consider success even if 0 rows (idempotent — already deleted)
            $res['success'] = true;
            if ($affected === 0) {
                $res['warning'] = 'Link already removed (link_id=' . $linkId . ')';
            }
        } else {
            $res['error'] = $db->lasterror();
        }
    } else {
        $res['error'] = 'Invalid link_id';
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}


if ($action == 'updateoppsocid') {
    $projectId = GETPOST('projectid', 'int');
    $newSocid = GETPOST('socid', 'int');
    $res = array('success' => false);

    if ($projectId > 0) {
        $proj = new Project($db);
        if ($newSocid > 0 && reedcrm_quicknote_fetch_object('societe', (int) $newSocid) === null) {
            $res['error'] = $langs->transnoentities('NotEnoughPermissions');
        } elseif ($proj->fetch($projectId) > 0) {
            // Shared with the third party created from the banner (#634)
            require_once __DIR__ . '/../../../lib/reedcrm_project_thirdparty.lib.php';
            $res = reedcrm_project_set_thirdparty($db, $proj, (int) $newSocid, $user);
        } else {
            $res['error'] = 'Project not found';
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'updateoppamount') {
    $projectId = GETPOST('projectid', 'int');
    $newAmount = reedcrm_read_typed_amount(GETPOST('amount', 'alpha'));
    $res = array('success' => false);

    if ($newAmount === null) {
        $langs->loadLangs(['errors', 'projects']);
        $res['error'] = $langs->trans('ErrorFieldMustBeANumeric', $langs->transnoentities('OpportunityAmount'));
    } elseif ($projectId > 0) {
        $proj = new Project($db);
        if ($proj->fetch($projectId) > 0) {
            $oldAmount = $proj->opp_amount;
            $proj->opp_amount = $newAmount;
            
            if ($proj->update($user) > 0) {
                $res['success'] = true;
                $res['formatted_amount'] = price($newAmount, 1, $langs, 1, -1, -1, $conf->currency);
                // The amount as read, for the totals of the opportunity board
                $res['amount'] = (float) $newAmount;

                // Intercept the auto-generated "Projet modifié" Agenda event and overwrite its label
                require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
                
                $sqlFindEvent = "SELECT id FROM " . MAIN_DB_PREFIX . "actioncomm 
                                 WHERE fk_project = " . (int)$proj->id . " 
                                 ORDER BY datec DESC LIMIT 1";
                $resqlFound = $db->query($sqlFindEvent);
                if ($resqlFound && $db->num_rows($resqlFound) > 0) {
                    $objEvent = $db->fetch_object($resqlFound);
                    $autoEvent = new ActionComm($db);
                    if ($autoEvent->fetch($objEvent->id) > 0) {
                        $autoEvent->label = $proj->ref . "-Montant-Opp. : " . price($oldAmount, 0, $langs, 0, -1, -1, $conf->currency) . " à " . price($newAmount, 0, $langs, 0, -1, -1, $conf->currency);
                        $autoEvent->note_private = "L'utilisateur " . $user->login . " a modifié le montant de " . price($oldAmount, 0, $langs, 0, -1, -1, $conf->currency) . " à " . price($newAmount, 0, $langs, 0, -1, -1, $conf->currency) . ".";
                        // Prevent infinite loop by not triggering the action update again
                        $autoEvent->update($user, 1);
                    }
                }
            } else {
                $res['error'] = !empty($proj->errors) ? $proj->errors : $proj->error;
            }
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

// Start and end dates of the project, from the Deal column of the banner card (YYYY-MM-DD, empty to clear), or the end one
// alone from the expected signature date of the App: a date left out of the request is kept
if ($action == 'updateoppdates') {
    $res   = ['success' => false];
    $dates = [];
    foreach (['start', 'end'] as $bound) {
        $dates[$bound] = '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', GETPOST('date_' . $bound, 'alpha'), $parts)) {
            // Midnight, like the date selectors of the project card
            $dates[$bound] = dol_mktime(0, 0, 0, (int) $parts[2], (int) $parts[3], (int) $parts[1]);
        }
    }
    $proj = new Project($db);

    if (GETPOSTINT('projectid') > 0 && $proj->fetch(GETPOSTINT('projectid')) > 0) {
        foreach (array_keys($dates) as $bound) {
            if (!GETPOSTISSET('date_' . $bound)) {
                $dates[$bound] = $proj->{'date_' . $bound} ?: '';
            }
        }
        $proj->date_start = $dates['start'];
        $proj->date_end   = $dates['end'];
        if ($dates['start'] !== '' && $dates['end'] !== '' && $dates['end'] < $dates['start']) {
            // The key Project::update() uses for this check has no translation
            $langs->load('errors');
            $res['error'] = $langs->transnoentities('ErrorStartDateGreaterEnd');
        } elseif ($proj->update($user) > 0) {
            $res['success']         = true;
            $res['start']           = $dates['start'] !== '' ? dol_print_date($dates['start'], '%Y-%m-%d') : '';
            $res['end']             = $dates['end'] !== '' ? dol_print_date($dates['end'], '%Y-%m-%d') : '';
            $res['start_formatted'] = $dates['start'] !== '' ? dol_print_date($dates['start'], 'day') : '?';
            $res['end_formatted']   = $dates['end'] !== '' ? dol_print_date($dates['end'], 'day') : '?';
        } else {
            $res['error'] = $proj->error;
        }
    }

    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'updateoppcontact') {
    $res  = ['success' => false];
    $proj = new Project($db);
    if (GETPOSTINT('projectid') > 0 && $proj->fetch(GETPOSTINT('projectid')) > 0) {
        $contactValues = [
            'firstname' => GETPOST('firstname'),
            'lastname'  => GETPOST('lastname'),
            'phone'     => GETPOST('phone'),
            'email'     => GETPOST('email'),
            'website'   => GETPOST('website'),
        ];
        $proj->fetch_optionals();
        $contactError = reedcrm_project_check_contact_fields($db, $proj, $contactValues);
        if ($contactError !== '') {
            $res['error'] = $contactError;
        } else {
            $res = reedcrm_project_set_contact_fields($db, $proj, $contactValues, $user);
        }
    } elseif (GETPOSTINT('projectid') > 0) {
        $res['error'] = 'Project not found';
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

// Existing contacts offered by the "+ Contact" link of the banner card: those of the project, then those of its third party
if ($action == 'getoppcontacts') {
    $res  = ['success' => false];
    $proj = new Project($db);
    if (GETPOSTINT('projectid') > 0 && $proj->fetch(GETPOSTINT('projectid')) > 0) {
        $res = ['success' => true] + reedcrm_project_contact_choices($db, $proj, $user);
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

// One of them taken as the contact of the opportunity
if ($action == 'pickoppcontact') {
    $res  = ['success' => false];
    $proj = new Project($db);
    if (GETPOSTINT('projectid') > 0 && $proj->fetch(GETPOSTINT('projectid')) > 0) {
        $res = reedcrm_project_pick_contact($db, $proj, GETPOSTINT('contactid'), $user);
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'get_contact_details') {
    $contactid = GETPOST('contactid', 'int');
    $res = array();
    if ($contactid > 0) {
        $contact = reedcrm_quicknote_fetch_object('contact', (int) $contactid);
        // The private contacts of the other users stay theirs
        if ($contact instanceof Contact && (!$contact->priv || $contact->user_creation_id == $user->id)) {
            $res = array(
                'id' => $contact->id,
                'firstname' => $contact->firstname,
                'lastname' => $contact->lastname,
                'phone' => $contact->phone_pro,
                'email' => $contact->email
            );
        }
    }
    header('Content-Type: application/json');
    echo json_encode($res);
    exit;
}

if ($action == 'add') {
    $numberingModules = [
        'project' => $conf->global->PROJECT_ADDON,
    ];

    list ($refProjectMod) = saturne_require_objects_mod($numberingModules);

    $project->ref         = $refProjectMod->getNextValue(null, $project);
    $project->title       = GETPOST('title');
    $project->socid       = GETPOST('socid', 'int');
    $project->description = GETPOST('description', 'restricthtml');
    $project->opp_percent = GETPOST('opp_percent','int');
    switch ($project->opp_percent) {
        case $project->opp_percent < 20:
            $project->opp_status = 1;
            break;
        case $project->opp_percent < 40:
            $project->opp_status = 2;
            break;
        case $project->opp_percent < 60:
            $project->opp_status = 3;
            break;
        case $project->opp_percent < 100:
            $project->opp_status = 4;
            break;
        case $project->opp_percent == 100:
            $project->opp_status = 5;
            break;
        default:
            break;
    }

    $typedAmount                = reedcrm_read_typed_amount(GETPOST('opp_amount', 'alpha'));
    $project->opp_amount        = (string) $typedAmount;
    $project->date_c            = dol_now();
    $project->date_start        = dol_now();
    // Expected signature date: the end date of the project, the one the pipeline sorts the opportunities by
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', GETPOST('date_end', 'alphanohtml'), $dateEndParts)) {
        $project->date_end = dol_mktime(0, 0, 0, (int) $dateEndParts[2], (int) $dateEndParts[3], (int) $dateEndParts[1]);
    }
    $project->status            = getDolGlobalInt('REEDCRM_PWA_CLOSE_PROJECT_WHEN_OPPORTUNITY_ZERO') > 0 && $project->opp_percent == 0 ? Project::STATUS_CLOSED : Project::STATUS_VALIDATED;
    $project->usage_opportunity = 1;
    $project->usage_task        = 0; // Followed from its first task on, see reedcrm_project_follow_tasks()

    $extraFields->setOptionalsFromPost(null, $project);

    $error = 0;
    if ($typedAmount === null) {
        $langs->loadLangs(['errors', 'projects']);
        setEventMessages($langs->trans('ErrorFieldMustBeANumeric', $langs->transnoentities('OpportunityAmount')), null, 'errors');
        $error++;
    }

    $projectPhone = GETPOST('options_projectphone', 'alpha');
    if (!empty($projectPhone)) {
        if (!preg_match('/^[+0-9\s.\-()]{2,20}$/', $projectPhone) || strlen($projectPhone) > 20) {
            setEventMessages($langs->trans('ErrorInvalidProjectPhone'), null, 'errors');
            $error++;
        }
    }

    // Fields made required in the App settings (admin/App-ReedCRM.php); a hidden field never is
    require_once __DIR__ . '/../../../lib/reedcrm.lib.php';
    $requiredValues = [
        'TITLE'         => GETPOST('title'),
        'DESCRIPTION'   => GETPOST('description', 'restricthtml'),
        'THIRDPARTY'    => GETPOSTINT('socid') > 0 ? GETPOSTINT('socid') : '',
        'AMOUNT'        => GETPOST('opp_amount', 'alpha'),
        'SIGNATUREDATE' => $project->date_end,
        'SALESREP'      => GETPOST('commercial_project', 'array'),
        'CATEGORIES'    => GETPOST('categories', 'array:int'),
    ];
    foreach (reedcrm_pwa_quickcreation_extrafields($extraFields) as $extraFieldKey) {
        // The website is posted with its protocol alone when nothing was typed
        $requiredValues[strtoupper($extraFieldKey)] = preg_replace('/^https?:\/\/$/', '', GETPOST('options_' . $extraFieldKey, 'alphanohtml'));
    }
    foreach (reedcrm_pwa_quickcreation_fields($extraFields) as $field => $fieldLabel) {
        $requiredValue = $requiredValues[$field] ?? '';
        if (reedcrm_pwa_quickcreation_field_required($field) && (is_array($requiredValue) ? empty($requiredValue) : trim((string) $requiredValue) === '')) {
            setEventMessages($langs->trans('ErrorFieldRequired', $fieldLabel), null, 'errors');
            $error++;
        }
    }

    if (!empty($project->date_end) && $project->date_end < dol_get_first_hour(dol_now())) {
        setEventMessages($langs->trans('ErrorExpectedSignatureDateInPast'), null, 'errors');
        $error++;
    }

    // Checked before creating anything: the opportunity must not be saved without the reminder the user asked for
    $reminderDate = 0;
    $reminderID   = 0;
    if (GETPOSTINT('add_reminder') > 0) {
        // datetime-local value (Y-m-d\TH:i), typed in the user's own timezone
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/', GETPOST('reminder_date', 'alphanohtml'), $reminderDateParts)) {
            $reminderDate = (int) dol_mktime((int) $reminderDateParts[4], (int) $reminderDateParts[5], 0, (int) $reminderDateParts[2], (int) $reminderDateParts[3], (int) $reminderDateParts[1], 'tzuserrel');
        }
        if ($reminderDate <= 0) {
            setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('QuickCreationReminderDate')), null, 'errors');
            $error++;
        } elseif ($reminderDate <= dol_now()) {
            setEventMessages($langs->trans('ErrorQuickCreationReminderDateInPast'), null, 'errors');
            $error++;
        }
    }

    $projectID = 0;
    if ($error == 0) {
        $projectID = $project->create($user);
    }
    
    if ($projectID > 0) {
        // Category association
        $categories = GETPOST('categories', 'array:int');
        if (!empty($categories)) {
            $result = $project->setCategories($categories);
            if ($result < 0) {
                setEventMessages($project->error, $project->errors, 'errors');
                $error++;
            }
        }

        $pathToProjectDir = $conf->project->multidir_output[$conf->entity] . '/' . $project->ref;
        if (!dol_is_dir($pathToProjectDir)) {
            dol_mkdir($pathToProjectDir);
        }

        // Saturne Media Module Migration
        dol_include_once('/saturne/lib/medias.lib.php');
        $uploadContext = 'reedcrm_quickcreation_' . $user->id;
        $subDir = 'tmp/' . saturne_get_upload_token($uploadContext);

        $uploadedFiles = saturne_get_media_files('project', $subDir);
        foreach ($uploadedFiles as $file) {
            $fullPath = $pathToProjectDir . '/' . $file['name'];
            dol_copy($file['fullname'], $fullPath);
            
            // Thumbnail generation for images
            if ($file['type'] === 'image' && function_exists('saturne_vignette')) {
                saturne_vignette($fullPath, $conf->global->REEDCRM_MEDIA_MAX_WIDTH_MINI ?? 120, $conf->global->REEDCRM_MEDIA_MAX_HEIGHT_MINI ?? 120, '_mini');
                saturne_vignette($fullPath, $conf->global->REEDCRM_MEDIA_MAX_WIDTH_SMALL ?? 240, $conf->global->REEDCRM_MEDIA_MAX_HEIGHT_SMALL ?? 240);
                saturne_vignette($fullPath, $conf->global->REEDCRM_MEDIA_MAX_WIDTH_MEDIUM ?? 500, $conf->global->REEDCRM_MEDIA_MAX_HEIGHT_MEDIUM ?? 500, '_medium');
                saturne_vignette($fullPath, $conf->global->REEDCRM_MEDIA_MAX_WIDTH_LARGE ?? 800, $conf->global->REEDCRM_MEDIA_MAX_HEIGHT_LARGE ?? 800, '_large');
            }
        }
        saturne_invalidate_upload_token($uploadContext, 'project', 'tmp');

        $project->add_contact($user->id, 'PROJECTLEADER', 'internal');

        $salesRepsProject = GETPOST('commercial_project', 'array');
        // Left empty: the sales representatives of the third party, when the quick creation inherits them (setup.php)
        if (empty($salesRepsProject) && getDolGlobalInt('REEDCRM_PROJECT_COMMERCIAL_INHERIT') && $project->socid > 0) {
            require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
            $projectThirdparty = new Societe($db);
            if ($projectThirdparty->fetch($project->socid) > 0) {
                $salesRepsProject = $projectThirdparty->getSalesRepresentatives($user, 1);
            }
        }
        if (!empty($salesRepsProject) && is_array($salesRepsProject) && count($salesRepsProject) > 0) {
            foreach ($salesRepsProject as $salesrepId) {
                $project->add_contact($salesrepId, 'SALESREPINTERNAL', 'internal');
            }
        }

        $lat = GETPOST('latitude');
        $lon = GETPOST('longitude');
        if (!empty(GETPOST('geolocation-error'))) {
            setEventMessage($langs->transnoentities('GeolocationError', GETPOST('geolocation-error')));
        }

        // No task is created here: the commercial follow-up task is created by the first time spent on the project
        // (event, quick event, call list), see reedcrm_timespent_get_or_create_task()

        $contactid = GETPOST('contactid', 'int');
        if ($contactid > 0) {
            $project->add_contact($contactid, 'PROJECTADDRESS', 'external');

            // Link geolocation to this existing contact instead of the project
            if (empty(GETPOST('geolocation-error')) && $lat !== '' && $lon !== '') {
                require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
                $existingContact = new Contact($db);
                if ($existingContact->fetch($contactid) > 0) {
                    $geolocation->latitude    = (float)$lat;
                    $geolocation->longitude   = (float)$lon;
                    $geolocation->element_type = $existingContact->element;
                    $geolocation->fk_element  = $contactid;
                    $geolocation->create($user);
                }
            }
        } else {
            // Create the contact named on the opportunity. Nobody named: it only carries the address, under the reference
            $contactFirstname = trim($project->array_options['options_reedcrm_firstname'] ?? '');
            $contactLastname  = trim($project->array_options['options_reedcrm_lastname'] ?? '');
            if (empty($contactFirstname) && empty($contactLastname)) {
                $contactFirstname = 'Address';
                $contactLastname  = $project->ref;
            }
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            $contact            = new Contact($db);
            $contact->firstname = $contactFirstname;
            $contact->lastname  = $contactLastname;
            $contact->socid     = $project->socid > 0 ? $project->socid : 0;
            $contact->phone_pro = $project->array_options['options_projectphone'] ?? '';
            $contact->email     = $project->array_options['options_reedcrm_email'] ?? '';
            $contact->url       = $project->array_options['options_reedcrm_website'] ?? '';
            $contact->address   = (empty(GETPOST('geolocation-error')) && $lat !== '' && $lon !== '')
                                  ? ($geolocation->getAddressFromLatLon((float)$lat, (float)$lon)['display_name'] ?? '')
                                  : '';
            $contact->status    = 1;
            $contactID = $contact->create($user);
            if ($contactID > 0) {
                $project->add_contact($contactID, 'PROJECTADDRESS', 'external');

                // Link geolocation to the contact instead of the project
                if (empty(GETPOST('geolocation-error')) && $lat !== '' && $lon !== '') {
                    $geolocation->latitude    = (float)$lat;
                    $geolocation->longitude   = (float)$lon;
                    $geolocation->element_type = $contact->element;
                    $geolocation->fk_element  = $contactID;
                    $geolocation->create($user);
                }
            } else {
                setEventMessages($contact->error, $contact->errors, 'errors');
            }
        }

        if ($reminderDate > 0) {
            $reminderLabel = trim(GETPOST('reminder_title', 'alphanohtml'));
            if ($reminderLabel === '') {
                // The label of the project is hidden by default in the App: its reference names it then
                $reminderLabel = $langs->transnoentities('QuickCreationReminderDefaultLabel', trim((string) $project->title) !== '' ? $project->title : $project->ref);
            }
            $reminderContactID = $contactid > 0 ? $contactid : (!empty($contactID) && $contactID > 0 ? $contactID : 0);

            // Type chosen in the reminder block, "Other" when none or an unknown one
            $reminderType = GETPOST('reminder_actioncode', 'aZ09');
            if (!array_key_exists($reminderType, reedcrm_get_relaunch_type_options())) {
                $reminderType = 'AC_OTH';
            }

            $reminderID = reedcrm_create_call_reminder($db, $user, $reminderLabel, $reminderDate, $user->id, $projectID, max(0, (int) $project->socid), (int) $reminderContactID, $reminderType);
            // The opportunity is already saved: a warning only, an error would keep the form filled and invite a duplicate
            if ($reminderID <= 0) {
                setEventMessages($langs->trans('ErrorQuickCreationReminder'), null, 'warnings');
            }
        }
    } else {
        $langs->load('errors');
        setEventMessages($project->error, $project->errors, 'errors');
        $error++;
    }

    if (!$error) {
        setEventMessage($langs->transnoentities('QuickCreationFrontendSuccess') . ' : <a href="' . DOL_URL_ROOT . '/projet/card.php?id=' . $projectID . '" target="_blank">'  . $project->ref . '</a>');
        if ($reminderID > 0) {
            setEventMessages($langs->trans('QuickCreationReminderCreated', dol_print_date($reminderDate, 'dayhourtext', 'tzuserrel')), null);
        }

        if (GETPOST('ajax_submission') == '1') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'redirect_url' => $_SERVER["PHP_SELF"]]);
            exit;
        }
        
        header('Location: ' . $_SERVER["PHP_SELF"]);
        exit;
    } else {
        $action = '';
    }
}

/* ADDED_FAR_AI */
if ($subaction == 'readFileAI' && isModEnabled('ai') && getDolGlobalString('AI_API_SERVICE') == 'chatgpt') {

    require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';
    require_once DOL_DOCUMENT_ROOT.'/ai/class/ai.class.php';
    saturne_load_langs(['medias']);

    $result = array();

    // GET AUTH INFO & ENDPOINT
    $activeAI = mb_strtoupper(getDolGlobalString('AI_API_SERVICE'));
    $aiToken = getDolGlobalString('AI_API_'.$activeAI.'_KEY');
    $aiEndpoint = getDolGlobalString('AI_API_'.$activeAI.'_URL');

    // The browser only names the photo: it is looked for in the quick creation folder of the user, nowhere else
    $fileName = dol_sanitizeFileName(basename(GETPOST('filename', 'alphanohtml')));
    $fullPath = $conf->project->dir_output . '/' . $quickCreationSubDir . '/' . $fileName;

    if (empty($activeAI) || empty($aiToken) || empty($aiEndpoint)) {
        $result['success'] = false;
        $result['error'] = 'AiConfigError - Token or Endpoint is empty';
    } elseif ($saturneModule !== 'project' || $saturneSubDir !== $quickCreationSubDir || empty($fileName) || !dol_is_file($fullPath) || image_format_supported($fileName) < 0) {
        $result['success'] = false;
        $result['error'] = 'AiFileError - Not a photo of the quick creation';
    } else {

        // HEADERS
        $headers = array(
            'Content-Type: application/json',
            'Authorization: Bearer '.getDolGlobalString('AI_API_CHATGPT_KEY')
        );

        // ENDPOINT
        $fullEndpoint = $aiEndpoint;
        if (!preg_match('#/$#', $fullEndpoint)) {
            $fullEndpoint .= '/';
        }
        $fullEndpoint .= 'chat/completions';

        // FILE
        $type = pathinfo($fullPath, PATHINFO_EXTENSION);
        $data = file_get_contents($fullPath);
        $base64 = 'data:image/' . $type . ';base64,' . base64_encode($data);

        //
        $instruction = 'Sur cette image, peux tu retrouver les informations suivantes: nom, prénom, téléphone, email ? Si oui, retourne moi ces données sous la forme d\'un json, sinon, décris moi les images en texte';

        $ins = "Sur cette image, si tu peux trouver des informations de contact, retourne moi **uniquement** ce tableau JSON et ne remplis que la partie contact_details:\n";
        $ins .= "{\"type\":\"contact\",\"contact_details\":[{\"nom\":\"\",\"prenom\":\"\",\"email\":\"\",\"telephone\":\"\"}]}\n";
        $ins .= "Sinon, fais une analyse synthétique de l'image et retourne moi **uniquement** ce tableau JSON et ne remplis que la partie content:\n";
        $ins .= "{\"type\":\"read\",\"content\":\"\"}\n";
        $ins .= "** IMPORTANT: ** Retourne moi seulement le JSON";

        // PAYLOAD
        $payload = array(
            'model' => 'gpt-5',
            'messages' => array(
                0 => array('role' => 'user', 'content' => array(
                    0 => array('type' => 'text', 'text' => $ins),
                    1 => array('type' => 'image_url', 'image_url' => array(
                        'url' => $base64
                    )),
                ))
            ),
        );

        // RES
        $res = getURLContent($fullEndpoint, 'POST', json_encode($payload), 1, $headers);
        $aiResponse = json_decode($res['content']);

        if (is_null($aiResponse)) {
            $result['success'] = false;
            $result['error'] = 'AiResponseError - Ai response return NULL';
        } elseif (empty($aiResponse->choices[0]->message->content)) {
            // A refused call (wrong key, quota...) still answers in JSON, with an error instead of a choice
            $result['success'] = false;
            $result['error'] = 'AiResponseError - ' . (!empty($aiResponse->error->message) ? $aiResponse->error->message : 'No answer');
        } else {

            $aiResponseMessage = $aiResponse->choices[0]->message->content;
            $aiResponseDecoded = json_decode($aiResponseMessage);
            // An answer that is not the JSON asked for is still a description of the image
            if (!is_object($aiResponseDecoded)) {
                $aiResponseDecoded = (object) ['type' => 'read', 'content' => $aiResponseMessage];
            }

            $result['success'] = true;
            $result['type'] = $aiResponseDecoded->type;
            $result['text'] = "**".$langs->transnoentities('AIAnalyseImage', $fileName)."**\n";

            if ($result['type'] == 'contact') {
                $result['contact'] = $aiResponseDecoded->contact_details[0];
                $result['text'] .= $langs->transnoentities('Contact').": ".$aiResponseDecoded->contact_details[0]->nom.' '.$aiResponseDecoded->contact_details[0]->prenom."\n";
                if (!empty($aiResponseDecoded->contact_details[0]->email)) {
                    $result['text'] .= $langs->transnoentities('Email').":".$aiResponseDecoded->contact_details[0]->email."\n";
                }
                if (!empty($aiResponseDecoded->contact_details[0]->telephone)) {
                    $result['text'] .= $langs->transnoentities('Phone').":".$aiResponseDecoded->contact_details[0]->telephone."\n";
                }
            } else if ($result['type'] == 'read') {
                $result['text'] .= $aiResponseDecoded->content;
            }
        }

    }
    echo json_encode($result);
    exit();
}

// Voice note of the quick creation written up into the description, see ReedcrmVoiceDescription
if ($subaction == 'describeAudio' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../../../class/reedcrmvoicedescription.class.php';

    // Only the recording the user has just saved in the quick creation folder, never a file named by the browser
    $fileName = basename((string) ($_SESSION['reedcrm_quickcreation_audio'] ?? ''));
    unset($_SESSION['reedcrm_quickcreation_audio']);
    // The calls below take seconds: the other requests of the user must not wait for the session
    session_write_close();

    $filePath = $conf->project->dir_output . '/' . $quickCreationSubDir . '/' . $fileName;
    $result   = ['success' => false];

    if (!ReedcrmVoiceDescription::isEnabled()) {
        $result['error'] = $langs->transnoentities('VoiceDescriptionNotConfigured');
    } elseif ($fileName === '' || !dol_is_file($filePath)) {
        $result['error'] = $langs->transnoentities('VoiceDescriptionNoRecording');
    } else {
        $voiceDescription = new ReedcrmVoiceDescription($db);
        $description      = $voiceDescription->describe($filePath);

        if ($description === null) {
            $result['error'] = $voiceDescription->error;
        } else {
            $result['success']     = true;
            $result['description'] = $description;
        }
    }

    header('Content-Type: application/json');
    echo json_encode($result);
    exit();
}
