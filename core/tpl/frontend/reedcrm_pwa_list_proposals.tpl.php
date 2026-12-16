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
 * \file    core/tpl/frontend/reedcrm_pwa_list_proposals.tpl.php
 * \ingroup reedcrm
 * \brief   Proposal cards of the App.
 *          Expects $list (reedcrm_pwa_list_fetch_proposals() output), $proposalStatic (Propal), $canReadThirdparty
 *          and $canOpenOpportunity (the App page of an opportunity has a right of its own).
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $conf, $db, $langs;

foreach ($list['rows'] as $row) :
    $authorName     = trim($row->author_firstname . ' ' . $row->author_lastname);
    $authorInitials = dol_strtoupper(dol_substr((string) $row->author_firstname, 0, 1) . dol_substr((string) $row->author_lastname, 0, 1));
    ?>
    <div class="pwa-list-card">
        <div class="pwa-list-card-head">
            <a class="pwa-list-card-ref" href="<?php echo dol_escape_htmltag(dol_buildpath('/comm/propal/card.php', 1) . '?id=' . ((int) $row->rowid)); ?>"><?php echo dol_escape_htmltag($row->ref); ?></a>
            <span class="pwa-list-card-date"><i class="far fa-calendar-alt"></i> <?php echo dol_print_date($db->jdate($row->datep), 'day'); ?></span>
            <?php if ($authorInitials !== '') : ?>
                <span class="pwa-list-author" title="<?php echo dol_escape_htmltag($authorName); ?>"><?php echo dol_escape_htmltag($authorInitials); ?></span>
            <?php endif; ?>
            <span class="pwa-list-card-status"><?php echo $proposalStatic->LibStatut((int) $row->status, 5); ?></span>
        </div>

        <div class="pwa-list-card-main">
            <div class="pwa-list-card-names">
                <?php if ($canReadThirdparty) : ?>
                    <a class="pwa-list-card-title" href="<?php echo dol_escape_htmltag(dol_buildpath('/societe/card.php', 1) . '?socid=' . ((int) $row->socid)); ?>"><?php echo dol_escape_htmltag($row->soc_name); ?></a>
                <?php else : ?>
                    <span class="pwa-list-card-title"><?php echo dol_escape_htmltag($row->soc_name); ?></span>
                <?php endif; ?>
                <?php if ($row->contact_name !== '') : ?>
                    <a class="pwa-list-card-line" href="<?php echo dol_escape_htmltag(dol_buildpath('/contact/card.php', 1) . '?id=' . $row->contact_id); ?>"><i class="fas fa-user"></i> <?php echo dol_escape_htmltag($row->contact_name); ?></a>
                <?php endif; ?>
                <?php if (trim((string) $row->ref_client) !== '') : ?>
                    <span class="pwa-list-card-line"><i class="fas fa-tag"></i> <?php echo dol_escape_htmltag($row->ref_client); ?></span>
                <?php endif; ?>
                <?php if (!empty($row->project_id) && !$canOpenOpportunity) : ?>
                    <span class="pwa-list-card-line"><i class="fas fa-project-diagram"></i> <?php echo dol_escape_htmltag($row->project_title); ?></span>
                <?php endif; ?>
            </div>
            <div class="pwa-list-card-amount">
                <?php echo price((float) $row->total_ht, 0, $langs, 1, -1, 'MT', $conf->currency); ?> <span class="pwa-list-card-ht"><?php echo $langs->trans('HT'); ?></span>
                <span class="pwa-list-card-ttc"><?php echo price((float) $row->total_ttc, 0, $langs, 1, -1, 'MT', $conf->currency) . ' ' . $langs->trans('TTC'); ?></span>
            </div>
        </div>

        <?php if (!empty($row->lines['shown']) || $row->pdf_url !== '') : ?>
            <div class="pwa-list-lines">
                <?php foreach ($row->lines['shown'] as $line) : ?>
                    <div class="pwa-list-product">
                        <span class="pwa-list-product-label"><?php echo dol_escape_htmltag($line['label']); ?></span>
                        <span class="pwa-list-product-amount"><?php echo dol_escape_htmltag($line['amount']); ?></span>
                    </div>
                <?php endforeach; ?>
                <?php if ($row->lines['more'] > 0 || $row->pdf_url !== '') : ?>
                    <div class="pwa-list-lines-foot">
                        <?php if ($row->lines['more'] > 0) : ?>
                            <span><?php echo $langs->trans($row->lines['more'] > 1 ? 'PwaListOtherLines' : 'PwaListOtherLine', $row->lines['more']); ?></span>
                        <?php endif; ?>
                        <?php if ($row->pdf_url !== '') : ?>
                            <a class="pwa-list-pdf" href="<?php echo dol_escape_htmltag($row->pdf_url); ?>" target="_blank" rel="noopener"><i class="fas fa-file-pdf"></i> <?php echo $langs->trans('PwaListOpenPdf'); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php
        $details = reedcrm_pwa_list_get_proposal_details($db, $row);
        require __DIR__ . '/reedcrm_pwa_list_details.tpl.php';
        ?>

        <?php if (!empty($row->project_id) && $canOpenOpportunity) : ?>
            <a class="pwa-call-opp-link" href="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/view/frontend/pwa_opportunity.php', 1) . '?from_id=' . ((int) $row->project_id) . '&from_type=project'); ?>">
                <span class="pwa-call-opp-link-body">
                    <span class="pwa-call-opp-link-title"><?php echo dol_escape_htmltag($row->project_title); ?></span>
                    <span class="pwa-call-opp-link-action"><?php echo $langs->trans('SeeOpportunityTimeline'); ?></span>
                </span>
                <span class="pwa-call-opp-link-chevron"><i class="fas fa-chevron-right"></i></span>
            </a>
        <?php endif; ?>

        <?php require __DIR__ . '/reedcrm_pwa_list_actions.tpl.php'; ?>
    </div>
<?php endforeach; ?>
