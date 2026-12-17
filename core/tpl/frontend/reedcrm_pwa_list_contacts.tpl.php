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
 * \file    core/tpl/frontend/reedcrm_pwa_list_contacts.tpl.php
 * \ingroup reedcrm
 * \brief   Contact cards of the App. Expects $list (reedcrm_pwa_list_fetch_contacts() output).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

foreach ($list['rows'] as $row) : ?>
    <div class="pwa-list-card">
        <div class="pwa-list-card-main">
            <div class="pwa-list-card-names">
                <a class="pwa-list-card-title" href="<?php echo dol_escape_htmltag(dol_buildpath('/contact/card.php', 1) . '?id=' . ((int) $row->rowid)); ?>"><?php echo dol_escape_htmltag(trim($row->lastname . ' ' . $row->firstname)); ?></a>
                <?php if (trim((string) $row->poste) !== '') : ?>
                    <span class="pwa-list-card-line"><i class="fas fa-briefcase"></i> <?php echo dol_escape_htmltag($row->poste); ?></span>
                <?php endif; ?>
                <?php if (!empty($row->socid)) : ?>
                    <a class="pwa-list-card-line" href="<?php echo dol_escape_htmltag(dol_buildpath('/societe/card.php', 1) . '?socid=' . ((int) $row->socid)); ?>"><i class="fas fa-building"></i> <?php echo dol_escape_htmltag($row->soc_name); ?></a>
                <?php endif; ?>
                <?php if (trim((string) $row->town) !== '') : ?>
                    <span class="pwa-list-card-line"><i class="fas fa-map-marker-alt"></i> <?php echo dol_escape_htmltag($row->town); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php require __DIR__ . '/reedcrm_pwa_list_actions.tpl.php'; ?>
    </div>
<?php endforeach; ?>
