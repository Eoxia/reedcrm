<?php
/**
 * \file    core/tpl/frontend/reedcrm_pwa_bottom_nav.tpl.php
 * \ingroup reedcrm
 * \brief   Bottom navigation bar for mobile/App frontend pages (every item, scrolled sideways when they do not fit)
 */

require_once __DIR__ . '/../../../lib/reedcrm_pwa_nav.lib.php';

global $langs, $user;

$navItems  = reedcrm_pwa_nav_get_items();
$navBadges = reedcrm_pwa_nav_get_badges($user);

// Find active tab based on the current page
$currentPage = basename($_SERVER['PHP_SELF']);

// Dolibarr entry point to leave the App. Dolibarr only applies MAIN_LANDING_PAGE at login,
// so reproduce it here to land on the page the user is used to instead of a raw index.php
$landingPage = getDolUserString('MAIN_LANDING_PAGE', getDolGlobalString('MAIN_LANDING_PAGE'));
$dolibarrUrl = !empty($landingPage) ? dol_buildpath($landingPage, 1) : DOL_URL_ROOT . '/index.php';
?>
<nav class="pwa-bottom-nav">
    <div class="pwa-nav-scroll">
        <?php foreach ($navItems as $navSlug => $navItem) { ?>
        <a href="<?= $navItem['url'] ?>" class="pwa-nav-item <?= ($currentPage == $navItem['page']) ? 'active' : '' ?>" data-nav-slug="<?= $navSlug ?>">
            <i class="fas <?= $navItem['icon'] ?>"></i>
            <span><?= $navItem['label'] ?></span>
            <?= reedcrm_pwa_nav_badge_html($navBadges[$navSlug] ?? 0) ?>
        </a>
        <?php } ?>
        <a href="<?= dol_escape_htmltag($dolibarrUrl) ?>" class="pwa-nav-item" title="<?= dol_escape_htmltag($langs->trans('BackToDolibarr')) ?>" aria-label="<?= dol_escape_htmltag($langs->trans('BackToDolibarr')) ?>">
            <i class="fas fa-sign-out-alt"></i>
            <span>Dolibarr</span>
        </a>
    </div>
</nav>
