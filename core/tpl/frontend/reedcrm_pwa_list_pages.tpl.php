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
 * \file    core/tpl/frontend/reedcrm_pwa_list_pages.tpl.php
 * \ingroup reedcrm
 * \brief   Reusable fragment: arrows of the pages of a list of the App, beside its total then under its last card.
 *          Expects $criteria (reedcrm_pwa_list_get_criteria() output) and $list (output of a reedcrm_pwa_list_fetch_*()).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;

$listPages = $list['pagination'];
if ($listPages['last'] === 0) {
    return;
}

$listPageLinks = [
    ['label' => $langs->trans('PwaListPreviousPage'), 'picto' => 'fa-chevron-left', 'page' => $listPages['page'] - 1],
    ['label' => $langs->trans('PwaListNextPage'), 'picto' => 'fa-chevron-right', 'page' => $listPages['page'] + 1],
];
?>
<div class="pwa-list-pages">
    <span class="pwa-list-pages-range"><?php echo $langs->trans('PwaListRange', $listPages['from'], $listPages['to'], $listPages['total']); ?></span>
    <?php foreach ($listPageLinks as $listPageLink) : ?>
        <?php if ($listPageLink['page'] >= 0 && $listPageLink['page'] <= $listPages['last']) : ?>
            <a class="pwa-list-page-btn" href="<?php echo dol_escape_htmltag(reedcrm_pwa_list_get_url($criteria, ['page' => $listPageLink['page']])); ?>" aria-label="<?php echo dol_escape_htmltag($listPageLink['label']); ?>"><i class="fas <?php echo $listPageLink['picto']; ?>"></i></a>
        <?php else : ?>
            <span class="pwa-list-page-btn pwa-list-page-btn--disabled"><i class="fas <?php echo $listPageLink['picto']; ?>"></i></span>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
