<?php
/**
 * \file    view/frontend/pwa_devis.php
 * \ingroup reedcrm
 * \brief   Page to list Commercial Proposals (Devis) on frontend App view
 */

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once DOL_DOCUMENT_ROOT . '/comm/propal/class/propal.class.php';
require_once __DIR__ . '/../../lib/reedcrm_pwa_list.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs(['propal', 'projects', 'users', 'companies']);

$title    = $langs->trans('CommercialProposals');
$help_url = 'FR:Module_ReedCRM';
$moreJS   = ['/saturne/js/saturne.min.js', '/reedcrm/js/reedcrm.min.js'];
$moreCSS  = ['/reedcrm/css/reedcrm.min.css'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;
$conf->global->MAIN_FAVICON_URL = dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1);

// Before the header: accessforbidden() prints its own page
if (!$user->hasRight('propal', 'lire')) {
    accessforbidden($langs->trans('NotEnoughPermissions'));
    exit;
}

$criteria = reedcrm_pwa_list_get_criteria(array_keys(reedcrm_pwa_list_get_proposal_filters()));
$list     = reedcrm_pwa_list_fetch_proposals($db, $user, $criteria);

$listPicto   = 'fa-file-invoice-dollar';
$listSummary = $langs->transnoentities('PwaListProposalsSummary', $list['pagination']['total'], price($list['amount'], 0, $langs, 1, -1, 'MT', $conf->currency));
$listFilters = [
    ''          => $langs->transnoentities('PwaListAll'),
    'draft'     => $langs->transnoentities('PwaListProposalDraft'),
    'open'      => $langs->transnoentities('PwaListProposalOpen'),
    'signed'    => $langs->transnoentities('PwaListProposalSigned'),
    'notsigned' => $langs->transnoentities('PwaListProposalNotSigned'),
    'billed'    => $langs->transnoentities('PwaListProposalBilled'),
];

$proposalStatic     = new Propal($db);
$canReadThirdparty  = $user->hasRight('societe', 'lire');
$canOpenOpportunity = $user->hasRight('reedcrm', 'eventpro', 'read');

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-devis-list');

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_toolbar.tpl.php';

print '<div class="pwa-list-container">';

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_head.tpl.php';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_proposals.tpl.php';
require __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_list_pages.tpl.php';

print '</div>';

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
