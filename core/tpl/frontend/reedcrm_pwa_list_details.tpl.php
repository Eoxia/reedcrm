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
 * \file    core/tpl/frontend/reedcrm_pwa_list_details.tpl.php
 * \ingroup reedcrm
 * \brief   Reusable fragment: the labelled information of a card of the App lists.
 *          Expects $details, a list of ['label' => string, 'value' => string] with, when they apply, 'note' (second
 *          line), 'badge', 'url', 'external' (opened beside the App) and 'late' (in red). Nothing in it is escaped.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

if (empty($details)) {
    return;
}
?>
<dl class="pwa-list-details">
    <?php foreach ($details as $detail) : ?>
        <div class="pwa-list-detail<?php echo !empty($detail['late']) ? ' pwa-list-detail--late' : ''; ?>">
            <dt><?php echo dol_escape_htmltag($detail['label']); ?></dt>
            <dd>
                <?php if (!empty($detail['url'])) : ?>
                    <a href="<?php echo dol_escape_htmltag($detail['url']); ?>"<?php echo !empty($detail['external']) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo dol_escape_htmltag($detail['value']); ?></a>
                <?php else : ?>
                    <?php echo dol_escape_htmltag($detail['value']); ?>
                <?php endif; ?>
                <?php if (!empty($detail['badge'])) : ?>
                    <span class="pwa-list-detail-badge"><?php echo dol_escape_htmltag($detail['badge']); ?></span>
                <?php endif; ?>
                <?php if (!empty($detail['note'])) : ?>
                    <span class="pwa-list-detail-note"><?php echo dol_escape_htmltag($detail['note']); ?></span>
                <?php endif; ?>
            </dd>
        </div>
    <?php endforeach; ?>
</dl>
