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
 * \file    core/tpl/reedcrm_invoice_mass_mail_warning.tpl.php
 * \ingroup reedcrm
 * \brief   Invoices without a valid recipient, in the "To" field of the "Send by email" mass action (#344).
 *          Loaded by the getFormMail hook. The links open a new tab: leaving the form would lose the selection.
 *
 * Variables expected:
 *   $missingRecipients  array  Recipients to complete, see reedcrm_invoice_mass_mail_get_missing_recipients()
 *   $nbMissingInvoices  int    Number of invoices concerned
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}
?>
<div class="warning reedcrm-mass-mail-warning" role="alert">
    <details<?php echo count($missingRecipients) <= 10 ? ' open' : ''; ?>>
        <summary><?php echo dol_escape_htmltag($langs->trans('InvoiceMassMailMissingRecipients', $nbMissingInvoices)); ?></summary>
        <ul>
            <?php foreach ($missingRecipients as $missingRecipient) : ?>
                <li>
                    <?php if ($missingRecipient['contact_id'] > 0) : ?>
                        <a href="<?php echo DOL_URL_ROOT . '/contact/card.php?id=' . $missingRecipient['contact_id']; ?>" target="_blank" rel="noopener"><?php echo dol_escape_htmltag($missingRecipient['contact_name']); ?></a>
                        (<?php echo dol_escape_htmltag($missingRecipient['thirdparty_name']); ?>) :
                        <?php echo dol_escape_htmltag($langs->trans('InvoiceMassMailContactWithoutEmail')); ?>
                    <?php else : ?>
                        <a href="<?php echo DOL_URL_ROOT . '/societe/card.php?socid=' . $missingRecipient['thirdparty_id']; ?>" target="_blank" rel="noopener"><?php echo dol_escape_htmltag($missingRecipient['thirdparty_name']); ?></a> :
                        <?php echo dol_escape_htmltag($langs->trans('InvoiceMassMailThirdPartyWithoutEmail')); ?>
                    <?php endif; ?>
                    -
                    <?php foreach ($missingRecipient['invoices'] as $invoiceId => $invoiceRef) : ?>
                        <a href="<?php echo DOL_URL_ROOT . '/compta/facture/contact.php?id=' . $invoiceId; ?>" target="_blank" rel="noopener"><?php echo dol_escape_htmltag($invoiceRef); ?></a>
                    <?php endforeach; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </details>
</div>
