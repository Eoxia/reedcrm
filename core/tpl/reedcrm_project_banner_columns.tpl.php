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
 *          probability, amount, dates). Printed hidden by the formDolBanner hook: project_banner_card.js
 *          puts the columns in the card and moves into them the blocks the other scripts mount (company, contact,
 *          origin, sales rep). The fields of the body already shown here are listed for the script to hide them.
 *          Expects: $object (Project), $langs, $bannerPercentStr, $bannerAmountStr.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

$langs->loadLangs(['projects', 'reedcrm@reedcrm']);

$bannerDateStart = !empty($object->date_start) ? dol_print_date($object->date_start, '%Y-%m-%d') : '';
$bannerDateEnd   = !empty($object->date_end) ? dol_print_date($object->date_end, '%Y-%m-%d') : '';

// Fields of the body shown in this card: the extrafields by their key, the native rows (no id) by their label
$bannerBodyFields = ['projectphone', 'reedcrm_lastname', 'reedcrm_firstname', 'reedcrm_email', 'reedcrm_website'];
$bannerBodyLabels = [$langs->trans('Dates')];
?>
<div class="reedcrm-banner-columns" hidden
     data-body-fields="<?php echo dol_escape_htmltag(json_encode($bannerBodyFields)); ?>"
     data-body-labels="<?php echo dol_escape_htmltag(json_encode($bannerBodyLabels)); ?>">
    <div class="reedcrm-banner-col reedcrm-banner-col-contact">
        <span class="reedcrm-banner-col-title"><?php echo $langs->trans('ReedCRMBannerContact'); ?></span>
    </div>
    <div class="reedcrm-banner-col reedcrm-banner-col-deal">
        <span class="reedcrm-banner-col-title"><?php echo $langs->trans('ReedCRMBannerDeal'); ?></span>
        <?php // The probability and the amount, edited on click by contact_inline.js like on the opportunity list ?>
        <span class="reedcrm-banner-field reedcrm-banner-percent">
            <i class="fas fa-chart-line"></i>
            <span class="reedcrm-banner-field-label"><?php echo $langs->trans('ReedCRMBannerProbability'); ?></span>
            <span class="inline-edit-proj-percent" data-project-id="<?php echo (int) $object->id; ?>" data-val="<?php echo (int) $object->opp_percent; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityProbability')); ?>"><?php echo dol_escape_htmltag($bannerPercentStr); ?></span>
        </span>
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
