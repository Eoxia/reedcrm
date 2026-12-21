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
 * \file    core/tpl/frontend/reedcrm_pwa_signature_date.tpl.php
 * \ingroup reedcrm
 * \brief   Expected signature date of ONE opportunity of the App (end date of the project), saved as soon as it is picked
 *          (js/modules/pwa_signature_date.js, action updateoppdates of the quick creation page).
 *          Expects $project (Project). Set $signatureDateEditable = false to only show the date.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;

$signatureDateEditable = $signatureDateEditable ?? true;

// The lists of Saturne fill in the column of the table, fetch() the property of the class
$signatureDate = $project->date_end ?: ($project->datee ?? '');

// A date nobody may set is not worth an empty line
if (!$signatureDateEditable && empty($signatureDate)) {
    return;
}
?>
<div class="pwa-signature-date">
    <i class="far fa-calendar-check"></i>
    <span class="pwa-signature-date__label" title="<?php echo dol_escape_htmltag($langs->trans('ExpectedSignatureDate')); ?>"><?php echo $langs->trans('ExpectedSignature'); ?></span>
    <?php if ($signatureDateEditable) : ?>
        <input type="date" class="pwa-signature-date__input" aria-label="<?php echo dol_escape_htmltag($langs->trans('ExpectedSignatureDate')); ?>"
               value="<?php echo !empty($signatureDate) ? dol_print_date($signatureDate, '%Y-%m-%d') : ''; ?>"
               data-project-id="<?php echo (int) $project->id; ?>" data-token="<?php echo newToken(); ?>" data-error="<?php echo dol_escape_htmltag($langs->trans('Error')); ?>">
    <?php else : ?>
        <strong><?php echo dol_print_date($signatureDate, 'day'); ?></strong>
    <?php endif; ?>
</div>
