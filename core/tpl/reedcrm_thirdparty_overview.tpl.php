<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/reedcrm_thirdparty_overview.tpl.php
 * \ingroup reedcrm
 * \brief   Block of the third party card, under its banner: open proposals, projects in progress, and the last relaunches
 *          with what was said, the latest first.
 *          Expects $object (Societe) and $overview (reedcrm_get_thirdparty_overview()), and is included by
 *          ActionsReedcrm, which knows whether the stylesheet is already on the page.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $conf, $db, $langs;

$overviewProposal = new Propal($db);
$overviewProject  = new Project($db);
$relaunchTypes    = reedcrm_get_relaunch_types();
$now              = dol_now();
$proCardUrl       = dol_buildpath('/reedcrm/view/procard.php', 1) . '?from_id=' . ((int) $object->id) . '&from_type=societe';
?>
<?php if (!self::$mainCssLoaded) : ?>
    <link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')); ?>">
    <?php self::$mainCssLoaded = true; ?>
<?php endif; ?>
<div class="reedcrm-overview">
    <?php if ($overview['proposals'] !== null) : ?>
        <div class="reedcrm-overview__column">
            <div class="reedcrm-overview__title">
                <?php echo img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule"'); ?>
                <a href="<?php echo DOL_URL_ROOT . '/comm/propal/list.php?socid=' . ((int) $object->id); ?>"><?php echo $langs->trans('OverviewOpenProposals'); ?></a>
                <span class="reedcrm-overview__count"><?php echo $overview['proposals']['count']; ?></span>
            </div>
            <?php foreach ($overview['proposals']['rows'] as $row) :
                $overviewProposal->id         = (int) $row['rowid'];
                $overviewProposal->ref        = $row['ref'];
                $overviewProposal->ref_client = $row['ref_client'];
                $overviewProposal->total_ht   = (float) $row['total_ht'];
                $isDraft                      = (int) $row['fk_statut'] === Propal::STATUS_DRAFT;
                $isExpired                    = !$isDraft && !empty($row['fin_validite']) && $db->jdate($row['fin_validite']) < dol_get_first_hour($now); ?>
                <div class="reedcrm-overview__line">
                    <div class="reedcrm-overview__main"><?php echo $overviewProposal->getNomUrl(1); ?><strong><?php echo price($row['total_ht'], 0, $langs, 1, -1, 'MT', $conf->currency); ?></strong></div>
                    <div class="reedcrm-overview__detail">
                        <?php echo dol_print_date($db->jdate($row['datep']), 'day'); ?>
                        <?php if ($isDraft) : ?>
                            <span class="reedcrm-overview__flag"><?php echo $langs->trans('Draft'); ?></span>
                        <?php elseif ($isExpired) : ?>
                            <span class="reedcrm-overview__flag reedcrm-overview__flag--late"><?php echo $langs->trans('OverviewExpiredOn', dol_print_date($db->jdate($row['fin_validite']), 'day')); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($overview['proposals']['rows'])) : ?>
                <div class="reedcrm-overview__empty"><?php echo $langs->trans('OverviewNoOpenProposal'); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($overview['projects'] !== null) : ?>
        <div class="reedcrm-overview__column">
            <div class="reedcrm-overview__title">
                <?php echo img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule"'); ?>
                <a href="<?php echo DOL_URL_ROOT . '/projet/list.php?socid=' . ((int) $object->id) . '&search_status=1'; ?>"><?php echo $langs->trans('OverviewOpenProjects'); ?></a>
                <span class="reedcrm-overview__count"><?php echo $overview['projects']['count']; ?></span>
            </div>
            <?php foreach ($overview['projects']['rows'] as $row) :
                $overviewProject->id    = (int) $row['rowid'];
                $overviewProject->ref   = $row['ref'];
                $overviewProject->title = $row['title'];
                $details                = [];
                if (!empty($row['usage_opportunity'])) {
                    $details[] = round((float) $row['opp_percent']) . ' %';
                    if ((float) $row['opp_amount'] > 0) {
                        $details[] = price($row['opp_amount'], 0, $langs, 1, -1, 'MT', $conf->currency);
                    }
                }
                if (!empty($row['datee'])) {
                    $details[] = $langs->trans('OverviewUntil', dol_print_date($db->jdate($row['datee']), 'day'));
                } ?>
                <div class="reedcrm-overview__line">
                    <div class="reedcrm-overview__main"><?php echo $overviewProject->getNomUrl(1); ?><span class="reedcrm-overview__name" title="<?php echo dol_escape_htmltag($row['title']); ?>"><?php echo dol_escape_htmltag($row['title']); ?></span></div>
                    <?php if (!empty($details)) : ?>
                        <div class="reedcrm-overview__detail"><?php echo implode(' · ', $details); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <?php if (empty($overview['projects']['rows'])) : ?>
                <div class="reedcrm-overview__empty"><?php echo $langs->trans('OverviewNoOpenProject'); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($overview['relaunches'] !== null) : ?>
        <div class="reedcrm-overview__column reedcrm-overview__column--relaunches">
            <div class="reedcrm-overview__title">
                <?php echo img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule"'); ?>
                <a href="<?php echo dol_escape_htmltag($proCardUrl); ?>"><?php echo $langs->trans('OverviewLastRelaunches'); ?></a>
            </div>
            <?php foreach ($overview['relaunches'] as $row) :
                $state = reedcrm_get_relaunch_row_state($row, $now);
                $type  = $relaunchTypes[$row['type_key']] ?? $relaunchTypes['other'];
                $note  = trim(preg_replace('/\s*\n\s*/', "\n", reedcrm_quicknote_text($row['note']))); ?>
                <div class="reedcrm-overview__relaunch">
                    <i class="fas fa-<?php echo dol_escape_htmltag($type['picto']); ?> reedcrm-relaunch-type-picto reedcrm-relaunch-type-<?php echo dol_escape_htmltag($row['type_key']); ?>" title="<?php echo dol_escape_htmltag($langs->trans('RelaunchType' . ucfirst($row['type_key']))); ?>"></i>
                    <div class="reedcrm-overview__relaunch-body">
                        <div class="reedcrm-overview__main">
                            <a class="reedcrm-overview__name" href="<?php echo DOL_URL_ROOT . '/comm/action/card.php?id=' . $row['id']; ?>"><?php echo dol_escape_htmltag($row['label'] !== '' ? $row['label'] : $langs->trans('RelaunchNoTitle')); ?></a>
                            <?php // Only what is left to do needs a word: a relaunch of the past is done otherwise ?>
                            <?php if ($row['percent'] >= 0 && $row['percent'] < 100) : ?>
                                <span class="badge <?php echo dol_escape_htmltag($state['css']); ?>"><?php echo $langs->trans($state['key']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="reedcrm-overview__detail"><?php echo implode(' · ', array_filter([dol_print_date($row['datep'], 'dayhour', 'tzuserrel'), dol_escape_htmltag($row['user_name']), $row['contact_name'] !== '' ? $langs->trans('OverviewWith', dol_escape_htmltag($row['contact_name'])) : ''])); ?></div>
                        <?php if ($note !== '') : ?>
                            <div class="reedcrm-overview__note" title="<?php echo dol_escape_htmltag($note, 0, 1); ?>"><?php echo dol_escape_htmltag($note, 0, 1); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($overview['relaunches'])) : ?>
                <div class="reedcrm-overview__empty"><?php echo $langs->trans('RelaunchNoPast'); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
