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
 * \file    lib/reedcrm_invoice_mass_mail.lib.php
 * \ingroup reedcrm
 * \brief   Check of the recipients of the invoices selected for the native "Send by email" mass action (#344).
 */

/**
 * Tell whether an email field holds usable addresses only.
 *
 * Several addresses separated by commas are accepted, the core sends to each of them.
 *
 * @param  string|null $email Email of a contact or of a third party
 * @return bool               True when there is at least one address and all of them are valid
 */
function reedcrm_invoice_mass_mail_is_valid_email(?string $email): bool
{
    foreach (explode(',', (string) $email) as $address) {
        if (!isValidEmail(trim($address))) {
            return false;
        }
    }

    return true;
}

/**
 * Get the recipients to complete before the selected invoices are sent by email.
 *
 * Same choice as the core mass action: every billing contact of the invoice, or the third party when it has none.
 * A billing contact without email is the trap: the core builds the address "NAME <>", which is not empty, so it
 * neither skips the invoice nor falls back on the third party, and the mail server refuses the email.
 *
 * @param  DoliDB            $db         Database handler
 * @param  array<int|string> $invoiceIds IDs of the selected invoices
 * @return array<string,array{contact_id:int,contact_name:string,thirdparty_id:int,thirdparty_name:string,invoices:array<int,string>}>
 *                                       One entry per contact, or per third party (contact_id = 0), with the refs of its invoices
 */
function reedcrm_invoice_mass_mail_get_missing_recipients(DoliDB $db, array $invoiceIds): array
{
    $invoiceIds = array_filter(array_map('intval', $invoiceIds));
    if (empty($invoiceIds)) {
        return [];
    }

    $sql  = 'SELECT f.rowid, f.ref, s.rowid AS thirdparty_id, s.nom AS thirdparty_name, s.email AS thirdparty_email,';
    $sql .= ' c.rowid AS contact_id, c.lastname, c.firstname, c.email AS contact_email';
    $sql .= ' FROM ' . $db->prefix() . 'facture AS f';
    $sql .= ' INNER JOIN ' . $db->prefix() . 'societe AS s ON s.rowid = f.fk_soc';
    $sql .= ' LEFT JOIN (' . $db->prefix() . 'element_contact AS ec';
    $sql .= ' INNER JOIN ' . $db->prefix() . "c_type_contact AS tc ON tc.rowid = ec.fk_c_type_contact AND tc.element = 'facture' AND tc.source = 'external' AND tc.code = 'BILLING' AND tc.active = 1";
    $sql .= ' INNER JOIN ' . $db->prefix() . 'socpeople AS c ON c.rowid = ec.fk_socpeople) ON ec.element_id = f.rowid';
    $sql .= ' WHERE f.rowid IN (' . $db->sanitize(implode(',', $invoiceIds)) . ')';
    $sql .= ' AND f.entity IN (' . getEntity('invoice') . ')';
    // The core skips the drafts whatever their recipient, with a message of its own
    if (!getDolGlobalString('FACTURE_SENDBYEMAIL_FOR_ALL_STATUS')) {
        $sql .= ' AND f.fk_statut > 0';
    }
    $sql .= ' ORDER BY s.nom ASC, f.ref ASC';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }

    $missingRecipients = [];
    while ($obj = $db->fetch_object($resql)) {
        $contactId = (int) $obj->contact_id;
        if (reedcrm_invoice_mass_mail_is_valid_email($contactId > 0 ? $obj->contact_email : $obj->thirdparty_email)) {
            continue;
        }

        $key = $contactId > 0 ? 'contact' . $contactId : 'thirdparty' . (int) $obj->thirdparty_id;
        if (!isset($missingRecipients[$key])) {
            $missingRecipients[$key] = [
                'contact_id'      => $contactId,
                'contact_name'    => dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname),
                'thirdparty_id'   => (int) $obj->thirdparty_id,
                'thirdparty_name' => (string) $obj->thirdparty_name,
                'invoices'        => [],
            ];
        }
        $missingRecipients[$key]['invoices'][(int) $obj->rowid] = (string) $obj->ref;
    }
    $db->free($resql);

    return $missingRecipients;
}
