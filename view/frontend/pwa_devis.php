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

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs(['propal', 'users', 'companies']);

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

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-devis-list');

// Define specific indicators for this page (optional)
$pwaHeaderCenterHtml = '<div style="background: #dde8e5; padding: 4px 10px; border-radius: 12px; font-size: 13px; font-weight: bold; color: #325054;"><i class="fas fa-file-invoice-dollar"></i> 99 Devis</div>';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_header.tpl.php';

print '<div class="pwa-container" style="padding: 15px;">';
print '  <h2><i class="fas fa-file-invoice-dollar" style="color: #4d6468;"></i> ' . $langs->trans('CommercialProposals') . '</h2>';
print '  <p style="color: #4d6468;">La liste optimisée App sera développée ici lors de la prochaine étape !</p>';
print '</div>';

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
