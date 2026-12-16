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
 * \file    core/tpl/frontend/reedcrm_pwa_list_thirdparties.tpl.php
 * \ingroup reedcrm
 * \brief   Third party cards of the App. Expects $list (reedcrm_pwa_list_fetch_thirdparties() output).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;

foreach ($list['rows'] as $row) :
    // The address is typed on several lines
    $address = trim(preg_replace('/\s*[\r\n]+\s*/', ', ', trim((string) $row->address)), ', ');
    $town    = trim($row->zip . ' ' . $row->town);
    $figures = reedcrm_pwa_list_get_thirdparty_figures($row);
    ?>
    <div class="pwa-list-card">
        <div class="pwa-list-card-main">
            <div class="pwa-list-card-names">
                <a class="pwa-list-card-title" href="<?php echo dol_escape_htmltag(dol_buildpath('/societe/card.php', 1) . '?socid=' . ((int) $row->rowid)); ?>"><?php echo dol_escape_htmltag($row->name); ?></a>
                <?php if (trim((string) $row->name_alias) !== '') : ?>
                    <span class="pwa-list-card-line"><?php echo dol_escape_htmltag($row->name_alias); ?></span>
                <?php endif; ?>
                <?php if ($address !== '' || $town !== '') : ?>
                    <span class="pwa-list-card-line"><i class="fas fa-map-marker-alt"></i> <?php echo dol_escape_htmltag(implode(', ', array_filter([$address, $town]))); ?></span>
                <?php endif; ?>
            </div>
            <div class="pwa-list-kinds">
                <?php if ($row->is_customer) : ?>
                    <span class="pwa-list-kind pwa-list-kind--customer"><?php echo $langs->trans('Customer'); ?></span>
                <?php endif; ?>
                <?php if ($row->is_prospect) : ?>
                    <span class="pwa-list-kind pwa-list-kind--prospect"><?php echo $langs->trans('Prospect'); ?></span>
                <?php endif; ?>
                <?php if ($row->is_supplier) : ?>
                    <span class="pwa-list-kind pwa-list-kind--supplier"><?php echo $langs->trans('Supplier'); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($figures)) : ?>
            <div class="pwa-list-figures">
                <?php foreach ($figures as $figure) : ?>
                    <div class="pwa-list-figure<?php echo $figure['late'] ? ' pwa-list-figure--late' : ''; ?>">
                        <span class="pwa-list-figure-label"><?php echo dol_escape_htmltag($figure['label']); ?></span>
                        <span class="pwa-list-figure-value"><?php echo dol_escape_htmltag(dol_html_entity_decode($figure['value'], ENT_QUOTES)); ?></span>
                        <?php if ($figure['note'] !== '') : ?>
                            <span class="pwa-list-figure-note"><?php echo dol_escape_htmltag($figure['note']); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php
        $details = reedcrm_pwa_list_get_thirdparty_details($row);
        require __DIR__ . '/reedcrm_pwa_list_details.tpl.php';
        ?>

        <?php require __DIR__ . '/reedcrm_pwa_list_actions.tpl.php'; ?>
    </div>
<?php endforeach; ?>
