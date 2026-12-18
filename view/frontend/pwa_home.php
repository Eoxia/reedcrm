<?php
/**
 * \file    view/frontend/pwa_home.php
 * \ingroup reedcrm
 * \brief   App Dashboard / Home
 */

if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

require_once __DIR__ . '/../../lib/reedcrm_pwa_icon.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

saturne_load_langs();

$title    = $langs->trans('Home');
$help_url = 'FR:Module_ReedCRM';
$moreJS   = ['/saturne/js/saturne.min.js', '/reedcrm/js/reedcrm.min.js'];
$moreCSS  = ['/reedcrm/css/reedcrm.min.css'];

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

llxHeader(reedcrm_pwa_icon_head(), $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-home');

// Define specific indicators for this page (optional)
$pwaHeaderCenterHtml = '<div style="background: #dde8e5; padding: 4px 10px; border-radius: 12px; font-size: 13px; font-weight: bold; color: #325054;"><i class="fas fa-home"></i> Accueil</div>';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_header.tpl.php';

print '<div class="pwa-container" style="padding: 15px;">';
print '  <h2><i class="fas fa-home" style="color: #4d6468;"></i> Accueil App</h2>';
print '</div>';

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_home_graphs.tpl.php';

require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
