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
 * \file    core/tpl/reedcrm_project_banner_columns.tpl.php
 * \ingroup reedcrm
 * \brief   Two columns of the project banner card: Contact (company and contact person) and Deal (origin, sales rep,
 *          probability gauge, amount, dates). Printed hidden by the formDolBanner hook: project_banner_card.js
 *          puts the columns in the card and moves into them the blocks the other scripts mount (company, contact,
 *          origin, sales rep). The fields of the body already shown here are listed for the script to hide them.
 *          Expects: $object (Project, its extrafields fetched), $db, $langs, $user, $bannerPercentStr,
 *          $bannerAmountStr, the functions of lib/reedcrm_function.lib.php.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

require_once __DIR__ . '/../../lib/reedcrm_project_model.lib.php';

$langs->loadLangs(['projects', 'reedcrm@reedcrm']);

$bannerDateStart = !empty($object->date_start) ? dol_print_date($object->date_start, '%Y-%m-%d') : '';
$bannerDateEnd   = !empty($object->date_end) ? dol_print_date($object->date_end, '%Y-%m-%d') : '';

// Opportunity won or lost: the gauge says so, the line under it says when (and why when lost)
$bannerOppDecision    = reedcrm_get_project_opp_decision($object);
$bannerRefusalReasons = reedcrm_get_refusal_reasons();
$bannerOppClosedText  = '';
if ($bannerOppDecision['state'] !== 'open') {
    $bannerOppStateKey   = ($bannerOppDecision['state'] === 'won' ? 'ReedCRMBannerWon' : 'ReedCRMBannerLost');
    $bannerOppClosedText = $bannerOppDecision['date'] > 0
        ? $langs->trans($bannerOppStateKey . 'On', dol_print_date($bannerOppDecision['date'], 'day'))
        : $langs->trans($bannerOppStateKey);
    if ($bannerOppDecision['reason'] !== '') {
        $bannerOppClosedText .= ' - ' . $bannerOppDecision['reason'];
    }
}

// Templates offered when the opportunity is won. Nothing to ask for a project already filled from one, nor for a template
$bannerModelApplied = reedcrm_project_model_get_applied($db, [(int) $object->id])[(int) $object->id] ?? '';
$projectModels      = ($bannerModelApplied === '' && $user->hasRight('projet', 'creer')) ? reedcrm_project_model_get_models($db, $user) : [];
if (isset($projectModels[(int) $object->id])) {
    $projectModels = [];
}

// Fields of the body shown in this card: the extrafields by their key, the native rows (no id) by their label
$bannerBodyFields = ['projectphone', 'reedcrm_lastname', 'reedcrm_firstname', 'reedcrm_email', 'reedcrm_website'];
$bannerBodyLabels = [$langs->trans('Dates')];
?>
<div class="reedcrm-banner-columns" hidden
     data-body-fields="<?php echo dol_escape_htmltag(json_encode($bannerBodyFields)); ?>"
     data-body-labels="<?php echo dol_escape_htmltag(json_encode($bannerBodyLabels)); ?>">
    <?php // Wording of the panel of the "+ Contact" link, where an existing contact is picked (project_banner_card.js) ?>
    <div class="reedcrm-banner-col reedcrm-banner-col-contact"
         data-trans-pick="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerPickContact')); ?>"
         data-trans-project="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerProjectContacts')); ?>"
         data-trans-company="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerCompanyContacts', '%s')); ?>"
         data-trans-search="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerSearchContact')); ?>"
         data-trans-none="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerNoContactFound')); ?>"
         data-trans-new="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerNewContact')); ?>">
        <span class="reedcrm-banner-col-title"><?php echo $langs->trans('ReedCRMBannerContact'); ?></span>
    </div>
    <div class="reedcrm-banner-col reedcrm-banner-col-deal">
        <span class="reedcrm-banner-col-title"><?php echo $langs->trans('ReedCRMBannerDeal'); ?></span>
        <?php // The probability on a gauge (opp_gauge.js): a step sets it, the faces close the opportunity, won or lost.
        // Its value is still edited on click by contact_inline.js, the amount too, like on the opportunity list ?>
        <span class="reedcrm-banner-field reedcrm-banner-percent reedcrm-opp-gauge" data-project-id="<?php echo (int) $object->id; ?>" data-state="<?php echo $bannerOppDecision['state']; ?>" data-percent="<?php echo (int) $object->opp_percent; ?>" data-error="<?php echo dol_escape_htmltag($langs->trans('Error')); ?>">
            <i class="fas fa-chart-line"></i>
            <span class="reedcrm-banner-field-label"><?php echo $langs->trans('ReedCRMBannerProbability'); ?></span>
            <span class="inline-edit-proj-percent" data-project-id="<?php echo (int) $object->id; ?>" data-val="<?php echo (int) $object->opp_percent; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityProbability')); ?>"><?php echo dol_escape_htmltag($bannerPercentStr); ?></span>
            <?php // Beside the value, under it when the column is too narrow ?>
            <span class="reedcrm-opp-gauge-controls">
                <button type="button" class="reedcrm-opp-gauge-face reedcrm-opp-gauge-lost" title="<?php echo dol_escape_htmltag($langs->trans('OppStatusLOST')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('OppStatusLOST')); ?>" aria-pressed="false">&#x1F622;</button>
                <span class="reedcrm-opp-gauge-bar">
                    <span class="reedcrm-opp-gauge-fill"></span>
                    <span class="reedcrm-opp-gauge-steps">
                        <?php foreach ([20, 40, 60, 80, 100] as $bannerStep) : ?>
                            <button type="button" data-percent="<?php echo $bannerStep; ?>" title="<?php echo $bannerStep; ?> %" aria-label="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerProbabilityStep', $bannerStep . ' %')); ?>"></button>
                        <?php endforeach; ?>
                    </span>
                </span>
                <button type="button" class="reedcrm-opp-gauge-face reedcrm-opp-gauge-won" title="<?php echo dol_escape_htmltag($langs->trans('OppStatusWON')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('OppStatusWON')); ?>" aria-pressed="false">&#x1F60D;</button>
            </span>
        </span>
        <?php // Why the opportunity is lost: a reason closes it, the details typed before go to the closing event ?>
        <div class="reedcrm-banner-opp-why" hidden>
            <span class="reedcrm-banner-opp-why-title"><?php echo $langs->trans('ReedCRMBannerWhyLost'); ?></span>
            <span class="reedcrm-banner-opp-why-reasons">
                <?php foreach ($bannerRefusalReasons as $bannerReasonId => $bannerReasonLabel) : ?>
                    <button type="button" data-reason="<?php echo (int) $bannerReasonId; ?>"><?php echo dol_escape_htmltag($bannerReasonLabel); ?></button>
                <?php endforeach; ?>
            </span>
            <span class="reedcrm-banner-opp-why-details">
                <input type="text" maxlength="255" placeholder="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerLostDetails')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerLostDetails')); ?>">
                <button type="button" class="reedcrm-banner-opp-why-cancel"><?php echo $langs->trans('Cancel'); ?></button>
            </span>
        </div>
        <?php // Which template fills the project of an opportunity won, asked only when there are templates ?>
        <?php if (!empty($projectModels)) : ?>
            <div class="reedcrm-banner-opp-models reedcrm-project-models" tabindex="-1" hidden>
                <?php include __DIR__ . '/reedcrm_project_model_choices.tpl.php'; ?>
            </div>
        <?php endif; ?>
        <div class="reedcrm-banner-opp-closed reedcrm-banner-opp-closed-<?php echo $bannerOppDecision['state']; ?>"<?php echo $bannerOppClosedText === '' ? ' hidden' : ''; ?>>
            <?php echo dol_escape_htmltag($bannerOppClosedText); ?>
            <?php if ($bannerOppDecision['state'] === 'won' && $bannerModelApplied !== '') : ?>
                <span class="reedcrm-banner-opp-model"><?php echo $langs->trans('ProjectModelUsed', dol_escape_htmltag($bannerModelApplied, 0, 0, '', 1)); ?></span>
            <?php endif; ?>
        </div>
        <span class="reedcrm-banner-field reedcrm-banner-amount">
            <i class="fas fa-money-check-alt"></i>
            <span class="reedcrm-banner-field-label"><?php echo $langs->trans('ReedCRMBannerAmount'); ?></span>
            <span class="inline-edit-proj-amount" data-project-id="<?php echo (int) $object->id; ?>" data-val="<?php echo (float) $object->opp_amount; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityAmount')); ?>"><?php echo dol_escape_htmltag($bannerAmountStr); ?></span>
        </span>
        <span class="reedcrm-banner-field reedcrm-banner-dates">
            <i class="far fa-calendar-alt"></i>
            <span class="reedcrm-banner-field-label"><?php echo $langs->trans('ReedCRMBannerDates'); ?></span>
            <span class="reedcrm-banner-edit inline-edit-proj-dates" data-start="<?php echo $bannerDateStart; ?>" data-end="<?php echo $bannerDateEnd; ?>" data-trans-start="<?php echo dol_escape_htmltag($langs->trans('DateStart')); ?>" data-trans-end="<?php echo dol_escape_htmltag($langs->trans('DateEnd')); ?>" title="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerEditDates')); ?>">
                <?php echo $bannerDateStart !== '' ? dol_print_date($object->date_start, 'day') : '?'; ?>
                <span class="reedcrm-banner-dates-sep">&rarr;</span>
                <?php echo $bannerDateEnd !== '' ? dol_print_date($object->date_end, 'day') : '?'; ?>
            </span>
        </span>
    </div>
</div>
