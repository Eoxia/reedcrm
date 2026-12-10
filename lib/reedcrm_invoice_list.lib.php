<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    lib/reedcrm_invoice_list.lib.php
 * \ingroup reedcrm
 * \brief   "Last event" column of the customer invoice list (compta/facture/list.php).
 *
 *          The column shows the latest event already held of each invoice, optionally of one event
 *          type chosen in the filter row: "Send email" also covers the emails sent from the card
 *          (BILL_SENTBYMAIL), saved with an automatic type.
 *
 *          One subquery of the SELECT picks the event of each invoice and returns its fields in a
 *          single string. The core counts the records without the fields of the SELECT: a join would
 *          have run the subquery for every invoice of the count (4 958 invoices: 527 ms instead of
 *          106 ms), the subquery only runs for the rows displayed, or for all of them while the list
 *          is sorted on the column. It looks the events up by idx_actioncomm_fk_element.
 */

/**
 * Key of the column in the arrayfields of the list, alias of the subquery and sort field.
 */
const REEDCRM_INVOICE_LIST_LAST_EVENT_KEY = 'reedcrm_last_event';

/**
 * Name of the filter on the event type.
 */
const REEDCRM_INVOICE_LIST_LAST_EVENT_FILTER = 'search_reedcrm_last_event_type';

/**
 * Tell whether the user may see the column: the events of the invoices are agenda events.
 *
 * @param  User $user Current user
 * @return bool       True when the column can be offered
 */
function reedcrm_invoice_list_last_event_allowed(User $user): bool
{
    return isModEnabled('agenda') && ($user->hasRight('agenda', 'myactions', 'read') || $user->hasRight('agenda', 'allactions', 'read'));
}

/**
 * Tell whether the list needs the last event: column shown, or list sorted on it.
 *
 * @param  array  $arrayfields Columns of the list, with their checked state
 * @param  string $sortfield   Sort fields of the list, comma separated
 * @return bool                True when the subquery is needed
 */
function reedcrm_invoice_list_last_event_needed(array $arrayfields, string $sortfield): bool
{
    if (!empty($arrayfields[REEDCRM_INVOICE_LIST_LAST_EVENT_KEY]['checked'])) {
        return true;
    }

    // Sorted on the column after it was hidden: without the subquery, the ORDER BY would end in an SQL error
    return in_array(REEDCRM_INVOICE_LIST_LAST_EVENT_KEY, array_map('trim', explode(',', $sortfield)), true);
}

/**
 * Get the event type chosen in the filter row, empty for all the events.
 *
 * @return string Code of the event type (AC_EMAIL, AC_TEL...), empty when none
 */
function reedcrm_invoice_list_last_event_type(): string
{
    // All tests are required to be compatible with all browsers, as in the core list
    if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter', 'alpha') || GETPOST('button_removefilter.x', 'alpha')) {
        return '';
    }

    $typeCode = GETPOST(REEDCRM_INVOICE_LIST_LAST_EVENT_FILTER, 'aZ09');

    return $typeCode === '-1' ? '' : (string) $typeCode;
}

/**
 * Get the event types of the dictionary, read once per page.
 *
 * @param  DoliDB  $db Database handler
 * @return array[]     Types by row ID: code, type, picto, color
 */
function reedcrm_invoice_list_event_types(DoliDB $db): array
{
    static $eventTypes = null;

    if ($eventTypes === null) {
        $eventTypes = [];

        $resql = $db->query('SELECT id, code, type, picto, color FROM ' . $db->prefix() . 'c_actioncomm');
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $eventTypes[(int) $obj->id] = ['code' => (string) $obj->code, 'type' => (string) $obj->type, 'picto' => (string) $obj->picto, 'color' => (string) $obj->color];
            }
            $db->free($resql);
        } else {
            dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        }
    }

    return $eventTypes;
}

/**
 * Get the event types the filter offers: the manual ones and those of the modules.
 *
 * The automatic type gathers events of every kind (validation, payment, sending), its only one
 * worth a filter is the sending by email, which the "Send email" type already includes.
 *
 * @param  DoliDB   $db Database handler
 * @return string[]     Labels of the event types, by code
 */
function reedcrm_invoice_list_last_event_type_options(DoliDB $db): array
{
    global $langs;

    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/cactioncomm.class.php';

    // Labels of the types (ActionAC_xxx), the invoice list does not load them
    $langs->load('commercial');

    $eventTypes = new CActionComm($db);
    $options    = $eventTypes->liste_array(1, 'code', 'systemauto');

    return is_array($options) ? $options : [];
}

/**
 * Build the subquery of the last event of each invoice, for the SELECT of the list.
 *
 * The events of a planning in the future are left out: the column tells what was last done
 * about the invoice. Without the right to read all the events, only the user's own count.
 * The string starts with the date of the event, so that the list sorts on it.
 *
 * @param  DoliDB $db           Database handler
 * @param  User   $user         Current user
 * @param  string $typeCode     Code of the event type to keep, empty for all
 * @param  string $invoiceAlias Alias of the invoice table in the list
 * @return string               SQL of the field, with a leading comma
 */
function reedcrm_invoice_list_last_event_select_sql(DoliDB $db, User $user, string $typeCode, string $invoiceAlias = 'f'): string
{
    $sql  = "SELECT CONCAT_WS('|', reedcrm_lea.datep, reedcrm_lea.id, COALESCE(reedcrm_lea.fk_action, 0), COALESCE(reedcrm_lea.code, ''), COALESCE(reedcrm_lea.label, ''))";
    $sql .= ' FROM ' . $db->prefix() . 'actioncomm AS reedcrm_lea';
    $sql .= ' WHERE reedcrm_lea.fk_element = ' . $invoiceAlias . '.rowid';
    $sql .= " AND reedcrm_lea.elementtype = 'invoice'";
    $sql .= ' AND reedcrm_lea.entity IN (' . getEntity('agenda') . ')';
    $sql .= " AND reedcrm_lea.datep <= '" . $db->idate(dol_now()) . "'";
    if (!$user->hasRight('agenda', 'allactions', 'read')) {
        $sql .= ' AND reedcrm_lea.fk_user_action = ' . ((int) $user->id);
    }
    if ($typeCode !== '') {
        $typeIds = [];
        foreach (reedcrm_invoice_list_event_types($db) as $typeId => $eventType) {
            if ($eventType['code'] === $typeCode) {
                $typeIds[] = $typeId;
            }
        }
        $typeFilter = 'reedcrm_lea.fk_action IN (' . (!empty($typeIds) ? implode(',', $typeIds) : '0') . ')';
        // An invoice sent from its card is saved with the automatic type and a code ending with SENTBYMAIL
        if ($typeCode === 'AC_EMAIL') {
            $typeFilter = '(' . $typeFilter . " OR reedcrm_lea.code LIKE '%SENTBYMAIL')";
        }
        $sql .= ' AND ' . $typeFilter;
    }
    $sql .= ' ORDER BY reedcrm_lea.datep DESC, reedcrm_lea.id DESC';
    $sql .= $db->plimit(1);

    return ', (' . $sql . ') AS ' . REEDCRM_INVOICE_LIST_LAST_EVENT_KEY;
}

/**
 * Print the cell of the filter row: the event type to keep.
 *
 * @param  DoliDB $db Database handler
 * @return string     HTML of the cell
 */
function reedcrm_invoice_list_last_event_search_cell(DoliDB $db): string
{
    global $form, $langs;

    if (!is_object($form)) {
        require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
        $form = new Form($db);
    }

    $out  = '<td class="liste_titre">';
    $out .= $form->selectarray(REEDCRM_INVOICE_LIST_LAST_EVENT_FILTER, reedcrm_invoice_list_last_event_type_options($db), reedcrm_invoice_list_last_event_type(), $langs->trans('LastEventAllTypes'), 0, 0, '', 0, 0, 0, '', 'maxwidth150', 1);
    $out .= '</td>';

    return $out;
}

/**
 * Print the cell of an invoice: date, type and label of its last event, linked to the event.
 *
 * @param  DoliDB $db  Database handler
 * @param  object $obj Row of the list
 * @return string      HTML of the cell
 */
function reedcrm_invoice_list_last_event_value_cell(DoliDB $db, $obj): string
{
    $lastEvent = (string) ($obj->{REEDCRM_INVOICE_LIST_LAST_EVENT_KEY} ?? '');
    if ($lastEvent === '') {
        return '<td></td>';
    }

    // Date, ID, type, code, label: the label comes last, it may hold the separator
    $parts = explode('|', $lastEvent, 5);
    if (count($parts) < 5) {
        return '<td></td>';
    }
    [$eventDate, $eventId, $typeId, $eventCode, $label] = $parts;

    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

    $eventType         = reedcrm_invoice_list_event_types($db)[(int) $typeId] ?? ['code' => '', 'type' => '', 'picto' => '', 'color' => ''];
    $event             = new ActionComm($db);
    $event->id         = (int) $eventId;
    $event->code       = $eventCode;
    $event->type_code  = $eventType['code'];
    $event->type       = $eventType['type'];
    $event->type_picto = $eventType['picto'];
    $event->type_color = $eventType['color'];

    $date = dol_print_date($db->jdate($eventDate), 'dayhour', 'tzuserrel');

    $out  = '<td class="nowraponall" title="' . dol_escape_htmltag($date . ' - ' . $label) . '">';
    $out .= '<a href="' . DOL_URL_ROOT . '/comm/action/card.php?id=' . $event->id . '">';
    $out .= $event->getTypePicto() . $date;
    $out .= '</a>';
    $out .= '<div class="opacitymedium small tdoverflowmax200">' . dol_escape_htmltag($label) . '</div>';
    $out .= '</td>';

    return $out;
}
