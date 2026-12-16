<?php
/**
 * \file    view/frontend/pwa_tiers.php
 * \ingroup reedcrm
 * \brief   Page to list ThirdParties on frontend App view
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

$title    = $langs->trans('ThirdParties');
$help_url = 'FR:Module_ReedCRM';
$moreJS   = ['/saturne/js/saturne.min.js', '/reedcrm/js/reedcrm.min.js'];
$moreCSS  = ['/reedcrm/css/reedcrm.min.css'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;
$conf->global->MAIN_FAVICON_URL = dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1);

// Before the header: accessforbidden() prints its own page
if (!$user->hasRight('societe', 'lire')) {
    accessforbidden($langs->trans('NotEnoughPermissions'));
    exit;
}

$criteria = reedcrm_pwa_list_get_criteria(array_keys(reedcrm_pwa_list_get_thirdparty_filters()));
$list     = reedcrm_pwa_list_fetch_thirdparties($db, $user, $criteria);

$listPicto   = 'fa-building';
$listSummary = $langs->transnoentities($list['pagination']['total'] > 1 ? 'PwaListThirdPartiesSummary' : 'PwaListThirdPartySummary', $list['pagination']['total']);
$listFilters = [
    ''         => $langs->transnoentities('PwaListAll'),
    'customer' => $langs->transnoentities('PwaListCustomers'),
    'prospect' => $langs->transnoentities('PwaListProspects'),
    'supplier' => $langs->transnoentities('PwaListSuppliers'),
];

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-tiers-list');

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_toolbar.tpl.php';

print '<div class="pwa-list-container">';

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_head.tpl.php';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_thirdparties.tpl.php';
require __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_pages.tpl.php';

print '</div>';

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
