<?php
/**
 * \file    view/frontend/pwa_contacts.php
 * \ingroup reedcrm
 * \brief   Page to list Contacts on frontend App view
 */

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once __DIR__ . '/../../lib/reedcrm_pwa_list.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs(['projects', 'users', 'companies']);

$title    = $langs->trans('Contacts');
$help_url = 'FR:Module_ReedCRM';
$moreJS   = ['/saturne/js/saturne.min.js', '/reedcrm/js/reedcrm.min.js'];
$moreCSS  = ['/reedcrm/css/reedcrm.min.css'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;
$conf->global->MAIN_FAVICON_URL = dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1);

// Before the header: accessforbidden() prints its own page
if (!$user->hasRight('societe', 'contact', 'lire')) {
    accessforbidden($langs->trans('NotEnoughPermissions'));
    exit;
}

$criteria = reedcrm_pwa_list_get_criteria();
$list     = reedcrm_pwa_list_fetch_contacts($db, $user, $criteria);

$listPicto   = 'fa-address-book';
$listSummary = $langs->transnoentities($list['pagination']['total'] > 1 ? 'PwaListContactsSummary' : 'PwaListContactSummary', $list['pagination']['total']);
$listFilters = [];

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-contacts-list');

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_toolbar.tpl.php';

print '<div class="pwa-list-container">';

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_head.tpl.php';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_contacts.tpl.php';
require __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_pages.tpl.php';

print '</div>';

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
