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

llxHeader('', $title, $help_url, '', 0, 0, $moreJS, $moreCSS, '', 'template-pwa pwa-contacts-list');

// Define specific indicators for this page (optional)
$pwaHeaderCenterHtml = '<div style="background: #dde8e5; padding: 4px 10px; border-radius: 12px; font-size: 13px; font-weight: bold; color: #325054;"><i class="fas fa-address-book"></i> 99 Contacts</div>';
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_header.tpl.php';

print '<div class="pwa-container" style="padding: 15px;">';
print '  <h2><i class="fas fa-address-book" style="color: #4d6468;"></i> ' . $langs->trans('Contacts') . '</h2>';
print '  <p style="color: #4d6468;">La liste optimisée App sera développée ici lors de la prochaine étape !</p>';
print '</div>';

// Include the Bottom Navigation Bar for App
require_once __DIR__ . '/../../core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php';

llxFooter();
$db->close();
