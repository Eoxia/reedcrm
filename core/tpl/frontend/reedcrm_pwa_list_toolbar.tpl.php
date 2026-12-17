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
 * \file    core/tpl/frontend/reedcrm_pwa_list_toolbar.tpl.php
 * \ingroup reedcrm
 * \brief   Fixed header of a list of the App, with its search field.
 *          Expects $criteria (reedcrm_pwa_list_get_criteria() output).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;

ob_start();
?>
<div class="pwa-list-toolbar">
    <form class="pwa-list-search" method="GET" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" role="search">
        <input type="hidden" name="source" value="pwa">
        <?php if ($criteria['filter'] !== '') : ?>
            <input type="hidden" name="filter" value="<?php echo dol_escape_htmltag($criteria['filter']); ?>">
        <?php endif; ?>
        <i class="fas fa-search pwa-list-search-icon"></i>
        <input type="search" name="s" class="pwa-list-search-input" enterkeyhint="search" autocomplete="off" value="<?php echo dol_escape_htmltag($criteria['search']); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('Search')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Search')); ?>">
        <?php if ($criteria['search'] !== '') : ?>
            <a class="pwa-list-search-clear" href="<?php echo dol_escape_htmltag(reedcrm_pwa_list_get_url($criteria, ['s' => ''])); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('PwaListClearSearch')); ?>"><i class="fas fa-times"></i></a>
        <?php endif; ?>
    </form>
</div>
<?php
$pwaHeaderCenterHtml = ob_get_clean();

require_once __DIR__ . '/reedcrm_pwa_header.tpl.php';
