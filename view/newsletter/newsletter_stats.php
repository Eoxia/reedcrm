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
 * \file    view/newsletter/newsletter_stats.php
 * \ingroup reedcrm
 * \brief   Tab "Statistics" of a newsletter: mails sent, openings, clicks and unsubscribes, day by day, the links
 *          clicked and each recipient with what he did
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once __DIR__ . '/../../class/reedcrmnewsletter.class.php';
require_once __DIR__ . '/../../lib/reedcrm_newsletter.lib.php';
require_once __DIR__ . '/../../lib/reedcrm_newsletter_tracking.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs(['mails', 'companies', 'projects']);

$id     = GETPOSTINT('id');
$ref    = GETPOST('ref', 'alpha');
$action = GETPOST('action', 'aZ09');

// Recipients shown: all the mails sent, or the ones who opened, did not open, clicked, unsubscribed
$filters = ['', 'opened', 'notopened', 'clicked', 'unsubscribed'];
$filter  = GETPOST('filter', 'aZ09');
$filter  = in_array($filter, $filters, true) ? $filter : '';

$limit  = GETPOSTINT('limit') ?: (int) $conf->liste_limit;
$page   = GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1) : GETPOSTINT('page');
$page   = max(0, $page);
$offset = $limit * $page;

$object = new ReedcrmNewsletter($db);

$hookmanager->initHooks(['newsletterstats', 'reedcrmglobal', 'globalcard']);

$permissiontoread = $user->hasRight('reedcrm', 'newsletter', 'read');

if ($id > 0 || !empty($ref)) {
    $object->fetch($id, $ref);
}

saturne_check_access($permissiontoread, $object);

if ($object->id <= 0) {
    accessforbidden($langs->trans('ErrorRecordNotFound'));
}

$selfUrl = dol_buildpath('/reedcrm/view/newsletter/newsletter_stats.php', 1) . '?id=' . $object->id;
$listUrl = dol_buildpath('/saturne/view/saturne_list.php', 1) . '?object_type=newsletter';
$param   = ($filter !== '' ? '&filter=' . urlencode($filter) : '') . ($limit !== (int) $conf->liste_limit ? '&limit=' . $limit : '');

/*
 * Actions
 */

$parameters = ['id' => $object->id];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title   = $langs->trans('Newsletter') . ' - ' . $object->ref . ' - ' . $langs->trans('NewsletterStatsTab');
$helpUrl = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $helpUrl);

saturne_get_fiche_head($object, 'stats', $title);

$linkBack = '<a href="' . $listUrl . '&restore_lastsearch_values=1">' . $langs->trans('BackToList') . '</a>';
saturne_banner_tab($object, 'id', $linkBack, 1, 'rowid', 'ref');

// Totals of the whole newsletter; the names and addresses of the recipients only within the reach of the user
$stats      = $object->getSendStats();
$timeline   = reedcrm_newsletter_stats_timeline($object, $langs);
$links      = $object->fetchClickedLinks(20);
$nbLines    = $object->countStatsLines($filter, $user);
$statsLines = $object->fetchStatsLines($filter, $limit, $offset, $user);

require __DIR__ . '/../../core/tpl/newsletter/newsletter_stats.tpl.php';

print dol_get_fiche_end();

llxFooter();
$db->close();
