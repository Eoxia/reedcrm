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
 * \file    core/tpl/frontend/reedcrm_pwa_list_head.tpl.php
 * \ingroup reedcrm
 * \brief   Top of a list of the App: total, pages, filters, and the message shown when nothing is found.
 *          Expects $criteria (reedcrm_pwa_list_get_criteria() output), $list (output of a reedcrm_pwa_list_fetch_*()),
 *          $listPicto, $listSummary (text) and $listFilters (label by filter, '' being the one without filter, may be []).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;
?>
<div class="pwa-list-head">
    <div class="pwa-list-head-row">
        <div class="pwa-list-summary"><i class="fas <?php echo $listPicto; ?>"></i> <?php echo dol_escape_htmltag($listSummary); ?></div>
        <?php require __DIR__ . '/reedcrm_pwa_list_pages.tpl.php'; ?>
    </div>

    <?php if (!empty($listFilters)) : ?>
        <div class="pwa-list-filters">
            <?php foreach ($listFilters as $listFilter => $listFilterLabel) :
                $listFilterCount  = $list['counts'][$listFilter] ?? 0;
                $listFilterActive = $listFilter === $criteria['filter'];
                // A filter giving nothing only takes room on a phone, unless it is the one in use
                if ($listFilterCount === 0 && $listFilter !== '' && !$listFilterActive) {
                    continue;
                }
                ?>
                <a class="pwa-list-filter<?php echo $listFilterActive ? ' active' : ''; ?>" href="<?php echo dol_escape_htmltag(reedcrm_pwa_list_get_url($criteria, ['filter' => $listFilter])); ?>"<?php echo $listFilterActive ? ' aria-current="true"' : ''; ?>><?php echo dol_escape_htmltag($listFilterLabel); ?> <span class="pwa-list-filter-count"><?php echo $listFilterCount; ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (empty($list['rows'])) : ?>
    <div class="pwa-list-empty"><i class="fas fa-inbox"></i> <?php echo $langs->trans('NoRecordFound'); ?></div>
<?php endif; ?>
