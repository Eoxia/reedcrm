<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    view/newsletter/newsletter_targets.php
 * \ingroup reedcrm
 * \brief   Tab "Recipients" of a newsletter, as the one of the emailings of Dolibarr: recipients added from contacts,
 *          third parties, projects, invoices, recurring invoice templates, a call list, addresses typed or a file,
 *          mailed beside the contacts of the tags
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

require_once __DIR__ . '/../../class/reedcrmnewsletter.class.php';
require_once __DIR__ . '/../../lib/reedcrm_newsletter.lib.php';
require_once __DIR__ . '/../../lib/reedcrm_newsletter_target.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs(['mails', 'categories', 'companies', 'commercial', 'suppliers', 'projects', 'products', 'bills']);

$id      = GETPOSTINT('id');
$ref     = GETPOST('ref', 'alpha');
$action  = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');
$search  = trim((string) GETPOST('search_recipient', 'alphanohtml'));
if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
    $search = '';
}

$limit  = GETPOSTINT('limit') ?: (int) $conf->liste_limit;
$page   = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT('page');
$page   = max(0, $page);
$offset = $limit * $page;

$object = new ReedcrmNewsletter($db);
$form   = new Form($db);

$hookmanager->initHooks(['newslettertargets', 'reedcrmglobal', 'globalcard']);

$permissiontoread = $user->hasRight('reedcrm', 'newsletter', 'read');

if ($id > 0 || !empty($ref)) {
    $object->fetch($id, $ref);
}

saturne_check_access($permissiontoread, $object);

if ($object->id <= 0) {
    accessforbidden($langs->trans('ErrorRecordNotFound'));
}

$selfUrl = dol_buildpath('/reedcrm/view/newsletter/newsletter_targets.php', 1) . '?id=' . $object->id;
$cardUrl = dol_buildpath('/reedcrm/view/newsletter/newsletter_card.php', 1) . '?id=' . $object->id;
$listUrl = dol_buildpath('/saturne/view/saturne_list.php', 1) . '?object_type=newsletter';
$param   = ($search !== '' ? '&search_recipient=' . urlencode($search) : '') . ($limit !== (int) $conf->liste_limit ? '&limit=' . $limit : '');

// The list changes as the newsletter does: not once sent or deleted, a planned one with the right to send
$lockedReason = '';
if ($object->isDeleted()) {
    $lockedReason = $langs->trans('NewsletterActionDeleted');
} elseif (!$object->isEditable()) {
    $lockedReason = $langs->trans('NewsletterActionState', $object->getLibStatut(1));
} elseif (!$user->hasRight('reedcrm', 'newsletter', 'write')) {
    $lockedReason = $langs->trans('NewsletterActionNoRight');
} elseif (!$object->canBeEditedBy($user)) {
    $lockedReason = $langs->trans('NewsletterEditScheduledNoRight', $object->getLibStatut(1));
}
$canEdit         = $lockedReason === '';
$canReadCallList = isModEnabled('reedcrm') && $user->hasRight('reedcrm', 'call_list', 'read');

/*
 * Actions
 */

$parameters = ['id' => $object->id];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    // A change refused says why, an URL typed by hand meets the same rules as a click
    if (in_array($action, ['add_recipients', 'remove_recipient', 'clear_recipients', 'confirm_clear_recipients'], true) && !$canEdit) {
        setEventMessages($langs->trans('NewsletterTargetsLocked', $lockedReason), null, 'errors');
        header('Location: ' . $selfUrl);
        exit;
    }

    if ($action === 'add_recipients') {
        $source    = GETPOST('source', 'aZ09');
        $rows      = [];
        $sourceId  = 0;
        $ignored   = 0;
        $errorText = '';
        $max       = ReedcrmNewsletter::MAX_ADDED_AT_ONCE;

        if ($source === ReedcrmNewsletter::SOURCE_CONTACT) {
            $rows = reedcrm_newsletter_target_fetch_contacts($db, $user, reedcrm_newsletter_target_filters_from_post(ReedcrmNewsletter::SOURCE_CONTACT), $max + 1);
        } elseif ($source === ReedcrmNewsletter::SOURCE_THIRDPARTY) {
            $rows = reedcrm_newsletter_target_fetch_thirdparties($db, $user, reedcrm_newsletter_target_filters_from_post(ReedcrmNewsletter::SOURCE_THIRDPARTY), $max + 1);
        } elseif ($source === ReedcrmNewsletter::SOURCE_PROJECT && reedcrm_newsletter_target_projects_enabled($db, $user)) {
            $rows = reedcrm_newsletter_target_fetch_projects($db, $user, reedcrm_newsletter_target_filters_from_post(ReedcrmNewsletter::SOURCE_PROJECT), $max + 1);
        } elseif (in_array($source, [ReedcrmNewsletter::SOURCE_INVOICE, ReedcrmNewsletter::SOURCE_INVOICEREC], true) && reedcrm_newsletter_target_invoices_enabled($user)) {
            $rows = reedcrm_newsletter_target_fetch_invoice_clients($db, $user, $source, reedcrm_newsletter_target_filters_from_post($source), $ignored);
        } elseif ($source === ReedcrmNewsletter::SOURCE_CALLLIST) {
            $sourceId  = GETPOSTINT('fk_call_list');
            $callLists = $canReadCallList ? reedcrm_newsletter_target_call_lists($db) : [];
            if ($sourceId <= 0) {
                $errorText = $langs->trans('NewsletterTargetCallListChoose');
            } elseif (!isset($callLists[$sourceId])) {
                $errorText = $langs->trans('NewsletterTargetCallListNotFound');
            } else {
                $rows = reedcrm_newsletter_target_fetch_call_list($db, $user, $sourceId, $ignored);
            }
        } elseif ($source === ReedcrmNewsletter::SOURCE_MANUAL) {
            // The addresses are checked one by one, the names cleaned of any tag: "Name <address>" must reach the parser
            $text = (string) GETPOST('recipients_text', 'none');
            if (trim($text) === '') {
                $errorText = $langs->trans('NewsletterTargetTextEmpty');
            } else {
                $rows = reedcrm_newsletter_target_link_contacts($db, $user, reedcrm_newsletter_target_parse_text($text, $ignored, $max + 1));
            }
        } elseif ($source === ReedcrmNewsletter::SOURCE_FILE) {
            $file     = $_FILES['recipients_file'] ?? null;
            $maxBytes = ReedcrmNewsletter::MAX_FILE_MB * 1024 * 1024;
            if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !empty($file['error'])) {
                $errorText = $langs->trans('NewsletterTargetFileMissing');
            } elseif (!preg_match('/\.(csv|txt)$/i', (string) $file['name'])) {
                $errorText = $langs->trans('NewsletterTargetFileBadType');
            } elseif ((int) $file['size'] > $maxBytes) {
                $errorText = $langs->trans('NewsletterTargetFileTooLarge', ReedcrmNewsletter::MAX_FILE_MB . ' ' . $langs->trans('Mb'));
            } else {
                $rows = reedcrm_newsletter_target_link_contacts($db, $user, reedcrm_newsletter_target_parse_text((string) file_get_contents($file['tmp_name']), $ignored, $max + 1));
            }
        } else {
            $errorText = $langs->trans('ErrorBadParameters');
        }

        if ($errorText !== '') {
            setEventMessages($errorText, null, 'errors');
        } elseif (empty($rows)) {
            setEventMessages($langs->trans('NewsletterTargetsNoneFound'), null, 'warnings');
        } else {
            if (count($rows) > $max) {
                $rows = array_slice($rows, 0, $max);
                setEventMessages($langs->trans('NewsletterTargetsTruncated', $max), null, 'warnings');
            }
            $result = $object->addListedRecipients($rows, $user, $source, $sourceId);
            if (isset($result['error'])) {
                setEventMessages($result['error'], null, 'errors');
            } else {
                // What was not added, and why, beside what was: nothing left to guess
                $parts = [];
                if ($result['already'] > 0) {
                    $parts[] = $langs->transnoentitiesnoconv('NewsletterTargetsAlready', $result['already']);
                }
                if ($result['unsubscribed'] > 0) {
                    $parts[] = $langs->transnoentitiesnoconv('NewsletterTargetsUnsubscribed', $result['unsubscribed']);
                }
                if ($result['invalid'] + $ignored > 0) {
                    $parts[] = $langs->transnoentitiesnoconv('NewsletterTargetsInvalid', $result['invalid'] + $ignored);
                }
                $message = $langs->trans($result['added'] > 0 ? 'NewsletterTargetsAdded' : 'NewsletterTargetsNothingAdded', $result['added']);
                if (!empty($parts)) {
                    $message .= ' ' . $langs->trans('NewsletterTargetsSkipped', implode(', ', $parts));
                }
                setEventMessages($message, null, $result['added'] > 0 ? 'mesgs' : 'warnings');
            }
        }

        header('Location: ' . $selfUrl);
        exit;
    }

    if ($action === 'remove_recipient') {
        $result = $object->removeListedRecipient(GETPOSTINT('lineid'), $user);
        if ($result < 0) {
            setEventMessages($object->error, $object->errors, 'errors');
        } elseif ($result > 0) {
            setEventMessages($langs->trans('NewsletterTargetRemoved'), null);
        }
        header('Location: ' . $selfUrl . $param . ($page > 0 ? '&page=' . $page : ''));
        exit;
    }

    if ($action === 'confirm_clear_recipients' && $confirm === 'yes') {
        $result = $object->clearListedRecipients($user);
        if ($result < 0) {
            setEventMessages($object->error, $object->errors, 'errors');
        } else {
            setEventMessages($langs->trans('NewsletterTargetsCleared', $result), null);
        }
        header('Location: ' . $selfUrl);
        exit;
    }
}

/*
 * View
 */

$title   = $langs->trans('Newsletter') . ' - ' . $object->ref . ' - ' . $langs->trans('NewsletterTargetsTab');
$helpUrl = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $helpUrl);

saturne_get_fiche_head($object, 'targets', $title);

$linkBack = '<a href="' . $listUrl . '&restore_lastsearch_values=1">' . $langs->trans('BackToList') . '</a>';
saturne_banner_tab($object, 'id', $linkBack, 1, 'rowid', 'ref');

// Recipients of the list the user may see, then the ones of the other sales representatives, counted only
$nbListed        = $object->countListedRecipients();
$nbVisible       = $object->countListedRecipients('', $user);
$nbFound         = $search !== '' ? $object->countListedRecipients($search, $user) : $nbVisible;
$hiddenListed    = $nbListed - $nbVisible;
$listedLines     = $object->fetchListedRecipients($search, $limit, $offset, $user);
$unsubscribed    = $object->fetchUnsubscribedEmails(array_column($listedLines, 'email'));
$recipients      = $object->getRecipients();
$totalRecipients = count($recipients);
// After the creation, each recipient leaves at its own date: the one of each line of the page, as on the card
$lineStates      = $object->isAfterCreation() ? $object->getListedRecipientStates($listedLines, $recipients, dol_now()) : [];

// Refs of the call lists the lines of the page come from
$callListRefs = [];
$callListIds  = array_filter(array_map(function ($line) {
    return $line['source_type'] === ReedcrmNewsletter::SOURCE_CALLLIST ? $line['source_id'] : 0;
}, $listedLines));
if (!empty($callListIds)) {
    $resql = $db->query('SELECT rowid, ref FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list WHERE rowid IN (' . $db->sanitize(implode(',', array_unique($callListIds))) . ')');
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $callListRefs[(int) $obj->rowid] = (string) $obj->ref;
        }
        $db->free($resql);
    }
}

if ($action === 'clear_recipients') {
    print $form->formconfirm($selfUrl, $langs->trans('NewsletterTargetsClear'), $langs->trans('NewsletterTargetsClearConfirm', $nbVisible), 'confirm_clear_recipients', '', 'no', 1);
}

// Sources: the choices of their filters, as the selectors of the emailings of Dolibarr, the call lists
$sources = [];
if ($canEdit) {
    $contactChoices       = reedcrm_newsletter_target_contact_filter_choices($db, $user, $langs);
    $thirdpartyTagChoices = reedcrm_newsletter_target_thirdparty_tag_choices($db);
    $langSelect           = '';
    if (getDolGlobalInt('MAIN_MULTILANGS')) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/html.formadmin.class.php';
        $formAdmin  = new FormAdmin($db);
        $langSelect = $formAdmin->select_language('', 'filter_lang', 0, [], $langs->trans('DefaultLang'), 0, 0, '', 0, 0, 0, [], 1);
    }
    $callLists = $canReadCallList ? reedcrm_newsletter_target_call_lists($db) : [];
    $sources   = [
        ReedcrmNewsletter::SOURCE_CONTACT    => ['picto' => 'contact', 'count' => reedcrm_newsletter_target_count($db, $user, ReedcrmNewsletter::SOURCE_CONTACT)],
        ReedcrmNewsletter::SOURCE_THIRDPARTY => ['picto' => 'company', 'count' => reedcrm_newsletter_target_count($db, $user, ReedcrmNewsletter::SOURCE_THIRDPARTY)],
    ];
    // The name, first name and email typed on the ReedCRM projects
    $projectChoices = [];
    if (reedcrm_newsletter_target_projects_enabled($db, $user)) {
        $projectChoices                              = reedcrm_newsletter_target_project_filter_choices($db, $user, $langs);
        $sources[ReedcrmNewsletter::SOURCE_PROJECT] = ['picto' => 'project', 'count' => reedcrm_newsletter_target_count($db, $user, ReedcrmNewsletter::SOURCE_PROJECT)];
    }
    // The clients who have some invoices, or some recurring invoice templates
    $invoiceChoices = [];
    if (reedcrm_newsletter_target_invoices_enabled($user)) {
        foreach ([ReedcrmNewsletter::SOURCE_INVOICE => 'bill', ReedcrmNewsletter::SOURCE_INVOICEREC => 'recurring'] as $invoiceSource => $picto) {
            $invoiceChoices[$invoiceSource] = reedcrm_newsletter_target_invoice_filter_choices($db, $user, $invoiceSource, $langs);
            $sources[$invoiceSource]        = ['picto' => $picto, 'count' => reedcrm_newsletter_target_count($db, $user, $invoiceSource)];
        }
    }
    if ($canReadCallList) {
        $sources[ReedcrmNewsletter::SOURCE_CALLLIST] = ['picto' => 'fontawesome_fa-phone_fas', 'count' => count($callLists)];
    }
    $sources[ReedcrmNewsletter::SOURCE_MANUAL] = ['picto' => 'fontawesome_fa-keyboard_fas', 'count' => ''];
    $sources[ReedcrmNewsletter::SOURCE_FILE]   = ['picto' => 'fontawesome_fa-file-csv_fas', 'count' => ''];
    $countUrl = dol_buildpath('/reedcrm/ajax/newsletter_editor.php', 1);

    require __DIR__ . '/../../core/tpl/newsletter/newsletter_target_sources.tpl.php';
} else {
    print '<div class="opacitymedium reedcrm-newsletter-notice">' . img_picto('', 'lock', 'class="pictofixedwidth"') . $langs->trans('NewsletterTargetsLocked', $lockedReason) . '</div>';
}

require __DIR__ . '/../../core/tpl/newsletter/newsletter_target_list.tpl.php';

print dol_get_fiche_end();

llxFooter();
$db->close();
