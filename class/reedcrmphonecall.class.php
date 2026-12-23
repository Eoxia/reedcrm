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
 * \file    class/reedcrmphonecall.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmPhoneCall
 */

require_once __DIR__ . '/../lib/reedcrm_features.lib.php';

/**
 * Class for ReedcrmPhoneCall
 *
 * Records the calls notified by Keyyo: one row per call and per telephone line, dated when it rings (SETUP), when
 * somebody picks up (CONNECT) and when it ends (RELEASE). The dashboards read these rows, the agenda events feeding
 * the incoming call popup stay apart: they belong to a user, a call belongs to a line.
 */
class ReedcrmPhoneCall
{
    /**
     * @var string Line of the calls answered on a phone Keyyo notifies nothing of. One for all of them, without their
     *             numbers: such a phone is often somebody's own mobile, and the statistics are never per person
     */
    public const EXTERNAL_LINE = 'external';

    /**
     * @var int Seconds within which the call answered on another phone rang our lines
     */
    public const EXTERNAL_DELAY = 3600;

    /**
     * @var string Direction of a call received by the line
     */
    public const DIRECTION_IN = 'in';

    /**
     * @var string Direction of a call made from the line
     */
    public const DIRECTION_OUT = 'out';

    /**
     * @var array<string,string> Column dated by each call state
     */
    public const STATE_COLUMNS = ['SETUP' => 'date_start', 'CONNECT' => 'date_connect', 'RELEASE' => 'date_end'];

    /**
     * @var string[] Fields read in a notification, the ones of the URL given to Keyyo
     */
    public const NOTIFICATION_FIELDS = ['account', 'caller', 'callee', 'callref', 'type', 'dref', 'drefreplace', 'session', 'redirecting'];

    /**
     * @var int Seconds within which a forwarded call still belongs to the call that rang the forwarding line
     */
    public const FORWARD_DELAY = 600;

    /**
     * @var int Number of last digits comparing a number typed by hand with a number sent by Keyyo
     */
    public const MATCH_DIGITS = 9;

    /**
     * @var string[] First digits, after +33, of the numbers France keeps for the call centers selling by phone since 2023
     */
    public const MARKETING_PREFIXES = ['162', '163', '270', '271', '377', '378', '424', '425', '568', '569', '948', '949'];

    /**
     * @var string First name ReedCRM gives to the contact carrying the address of an opportunity nobody is named on, its
     *             last name being the reference of the project. It has the phone of the opportunity, and is nobody
     */
    public const ADDRESS_CONTACT_FIRSTNAME = 'Address';

    /**
     * @var array<string,string> Phones of a contact a number is added to, the first free one, with their translation key
     */
    public const CONTACT_PHONES = ['phone_perso' => 'PhonePerso', 'phone_mobile' => 'PhoneMobile', 'phone_pro' => 'PhonePro'];

    /**
     * @var int Number of contacts listed by a search
     */
    public const CONTACT_SEARCH_LIMIT = 20;

    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var string Last error
     */
    public string $error = '';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Get a phone number in international format, digits only, so the same number always compares equal
     *
     * @param  string $number   Number as sent by Keyyo or typed by hand
     * @param  string $dialCode International dialing code a national number belongs to
     * @return string           33467000000, the short number as is, empty for a hidden number
     */
    public static function normalizeNumber(string $number, string $dialCode = '33'): string
    {
        // The national prefix of +33 (0)4 67 is not dialed from abroad
        $number = preg_replace('/\(0\)/', '', $number);
        $digits = (string) preg_replace('/\D/', '', $number);

        if (strpos($digits, '00') === 0) {
            return substr($digits, 2);
        }
        if (strlen($digits) == 10 && $digits[0] == '0') {
            return $dialCode . substr($digits, 1);
        }

        return $digits;
    }

    /**
     * Get a number as it is dialed in the country, or in international format
     *
     * @param  string $number Number in international format, digits only
     * @return string         National number for a French one, +32... for a foreign one, a short number as is
     */
    public static function getDialedNumber(string $number): string
    {
        if (strlen($number) == 11 && strpos($number, '33') === 0) {
            return '0' . substr($number, 2);
        }

        return (strlen($number) >= self::MATCH_DIGITS ? '+' : '') . $number;
    }

    /**
     * Get a number as it is typed in a phone field of Dolibarr
     *
     * @param  string $number Number in international format, digits only
     * @return string         04 67 00 00 00 for a French one, as dialed otherwise (see getDialedNumber())
     */
    public static function getTypedNumber(string $number): string
    {
        $dialed = self::getDialedNumber($number);

        return preg_match('/^0\d{9}$/', $dialed) ? trim(chunk_split($dialed, 2, ' ')) : $dialed;
    }

    /**
     * Tell whether a number belongs to a range kept for the call centers selling by phone
     *
     * The other way round proves nothing: such a call may come from any other number, in breach of the rule.
     *
     * @param  string $number Number in international format, digits only
     * @return bool           True for such a number
     */
    public static function isMarketingNumber(string $number): bool
    {
        return preg_match('/^33(?:' . implode('|', self::MARKETING_PREFIXES) . ')\d{6}$/', $number) === 1;
    }

    /**
     * Get the badge telling that a caller most likely sells by phone
     *
     * @param  string $number Number in international format, digits only
     * @return string         HTML, empty for any other number
     */
    public static function getMarketingBadge(string $number): string
    {
        global $langs;

        if (!self::isMarketingNumber($number)) {
            return '';
        }

        return '<span class="badge badge-status1" title="' . dol_escape_htmltag($langs->transnoentities('TelephonyMarketingHelp')) . '">' . $langs->trans('TelephonyMarketing') . '</span>';
    }

    /**
     * Get the url of the card creating a contact, the number already typed in
     *
     * The contact saved, the calls already received from the number are given to it (the trigger of CONTACT_CREATE).
     *
     * @param  string $number     Number in international format, digits only
     * @param  string $backToPage Url the contact card goes back to once saved
     * @param  int    $socId      Third party of the contact, 0 for none
     * @return string             Url
     */
    public static function getCreateContactUrl(string $number, string $backToPage, int $socId = 0): string
    {
        // A French mobile goes in its own field: the one the button to send a text message reads
        $field = preg_match('/^33[67]\d{8}$/', $number) ? 'phone_mobile' : 'phone_pro';

        return DOL_URL_ROOT . '/contact/card.php?action=create' . ($socId > 0 ? '&socid=' . $socId : '') . '&' . $field . '=' . urlencode(self::getTypedNumber($number)) . '&backtopage=' . urlencode($backToPage);
    }

    /**
     * Get the link creating a contact for a caller nobody knows, the number already typed in
     *
     * @param  string $number     Number in international format, digits only
     * @param  string $backToPage Url the contact card goes back to once saved
     * @return string             HTML, empty for a hidden number, a number selling by phone or a user who may not create a contact
     */
    public static function getCreateContactLink(string $number, string $backToPage): string
    {
        global $langs, $user;

        if (strlen($number) < self::MATCH_DIGITS || self::isMarketingNumber($number) || !$user->hasRight('societe', 'contact', 'creer')) {
            return '';
        }

        return '<a class="reedcrm-create-caller-contact" href="' . dol_escape_htmltag(self::getCreateContactUrl($number, $backToPage)) . '" title="' . dol_escape_htmltag($langs->transnoentities('TelephonyCreateContactHelp')) . '">' . img_picto('', 'fa-user-plus', 'class="paddingright"') . $langs->trans('TelephonyCreateContact') . '</a>';
    }

    /**
     * Get the links saving a caller nobody knows: as a new contact, or on a contact who called from another number
     *
     * @param  string $number     Number in international format, digits only
     * @param  string $backToPage Url to go back to once the contact is saved
     * @return string             HTML, one link a line, empty when none applies (see getCreateContactLink())
     */
    public static function getUnknownCallerLinks(string $number, string $backToPage): string
    {
        global $langs;

        $createLink = self::getCreateContactLink($number, $backToPage);
        if ($createLink === '' || !reedcrm_feature_enabled('telephony')) {
            return '';
        }

        $url     = dol_buildpath('/reedcrm/view/caller_contact.php', 1) . '?number=' . urlencode($number) . '&backtopage=' . urlencode($backToPage);
        $addLink = '<a class="reedcrm-add-caller-to-contact" href="' . dol_escape_htmltag($url) . '" title="' . dol_escape_htmltag($langs->transnoentities('TelephonyAddToContactHelp')) . '">' . img_picto('', 'fa-address-book', 'class="paddingright"') . $langs->trans('TelephonyAddToContact') . '</a>';

        return $createLink . '<br>' . $addLink;
    }

    /**
     * Get the condition leaving out the contacts who are nobody: the ones carrying the address of an opportunity nobody
     * is named on, and the ones the App used to save without any name for the same reason
     *
     * @param  string $alias Alias of the table of the contacts
     * @return string        SQL
     */
    public static function getPersonSql(string $alias): string
    {
        return "(COALESCE(" . $alias . ".firstname, '') <> '" . self::ADDRESS_CONTACT_FIRSTNAME . "' AND CONCAT(COALESCE(" . $alias . ".firstname, ''), COALESCE(" . $alias . ".lastname, '')) <> '')";
    }

    /**
     * Get the phone of a contact a number goes in
     *
     * A phone filled in is never replaced: it may be the one the contact is called on.
     *
     * @param  string                            $number Number in international format, digits only
     * @param  array<string,string|null>         $phones Phones of the contact, keyed as CONTACT_PHONES
     * @return array{field:string,error:string}          Key of the first free phone, or the translation key of what prevents it
     */
    public static function getFreePhone(string $number, array $phones): array
    {
        if (in_array($number, array_map([self::class, 'normalizeNumber'], array_map('strval', $phones)), true)) {
            return ['field' => '', 'error' => 'TelephonyContactHasNumber'];
        }
        foreach (array_keys(self::CONTACT_PHONES) as $field) {
            if (trim((string) ($phones[$field] ?? '')) === '') {
                return ['field' => $field, 'error' => ''];
            }
        }

        return ['field' => '', 'error' => 'TelephonyContactPhonesFull'];
    }

    /**
     * Get the tables and the conditions reading the contacts a user may add a number to
     *
     * @param  User   $user User
     * @return string       SQL from the FROM, aliases sp for the contact and s for its third party
     */
    protected function getContactsSql(User $user): string
    {
        $sql  = ' FROM ' . MAIN_DB_PREFIX . 'socpeople AS sp';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = sp.fk_soc';
        $sql .= ' WHERE sp.entity IN (' . getEntity('contact') . ') AND sp.statut = 1';
        $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
        $sql .= ' AND ' . self::getPersonSql('sp');
        if (!$user->hasRight('societe', 'client', 'voir')) {
            $sql .= ' AND (sp.fk_soc IS NULL OR EXISTS (SELECT sc.rowid FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux AS sc WHERE sc.fk_soc = sp.fk_soc AND sc.fk_user = ' . ((int) $user->id) . '))';
        }

        return $sql;
    }

    /**
     * Tell if a user may add a number to a contact
     *
     * @param  int  $contactId Id of the contact
     * @param  User $user      User
     * @return bool
     */
    public function isContactOffered(int $contactId, User $user): bool
    {
        return $contactId > 0 && $this->fetchInt('SELECT COUNT(*)' . $this->getContactsSql($user) . ' AND sp.rowid = ' . $contactId) > 0;
    }

    /**
     * Search the contacts a number may be added to, by their name, the one of their third party or its alternative name
     *
     * @param  string                                  $term Words typed, each one found anywhere in these names
     * @param  User                                    $user User
     * @return array{contacts:stdClass[],more:bool}          Contacts: id, lastname, firstname, poste, phones (keyed as
     *                                                       CONTACT_PHONES), fk_soc, soc_name, soc_alias ; more: others match
     */
    public function searchContacts(string $term, User $user): array
    {
        $found = ['contacts' => [], 'more' => false];
        if (dol_strlen(trim($term)) < 2) {
            return $found;
        }

        $sql  = 'SELECT sp.rowid, sp.lastname, sp.firstname, sp.poste, sp.phone, sp.phone_perso, sp.phone_mobile, s.rowid AS fk_soc, s.nom, s.name_alias';
        $sql .= $this->getContactsSql($user);
        $sql .= natural_search(['sp.lastname', 'sp.firstname', 's.nom', 's.name_alias'], trim($term));
        $sql .= ' ORDER BY s.rowid IS NULL, s.nom, s.rowid, sp.lastname, sp.firstname';
        // One more than shown: tells there are others, to be narrowed down by typing more
        $sql .= $this->db->plimit(self::CONTACT_SEARCH_LIMIT + 1);

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return $found;
        }

        while ($obj = $this->db->fetch_object($resql)) {
            if (count($found['contacts']) >= self::CONTACT_SEARCH_LIMIT) {
                $found['more'] = true;
                break;
            }
            $found['contacts'][] = (object) [
                'id'        => (int) $obj->rowid,
                'lastname'  => (string) $obj->lastname,
                'firstname' => (string) $obj->firstname,
                'poste'     => (string) $obj->poste,
                'phones'    => ['phone_perso' => (string) $obj->phone_perso, 'phone_mobile' => (string) $obj->phone_mobile, 'phone_pro' => (string) $obj->phone],
                'fk_soc'    => (int) $obj->fk_soc,
                'soc_name'  => (string) $obj->nom,
                'soc_alias' => (string) $obj->name_alias
            ];
        }
        $this->db->free($resql);

        return $found;
    }

    /**
     * Record a notification of Keyyo
     *
     * @param  array<string,string> $notification Values of NOTIFICATION_FIELDS, missing ones allowed
     * @param  int                  $date         Timestamp the notification was received at, Keyyo sends none
     * @return int                                Row id of the call, 0 when the notification holds no call to record, < 0 on error
     */
    public function recordNotification(array $notification, int $date): int
    {
        global $conf;

        $fields = [];
        foreach (self::NOTIFICATION_FIELDS as $field) {
            $value = trim((string) ($notification[$field] ?? ''));
            // A keyword Keyyo does not know comes back as is: kept, it would gather every call under one reference
            $fields[$field] = preg_match('/^_[A-Z_]+_$/', $value) ? '' : dol_substr(dol_string_nohtmltag($value), 0, 64);
        }

        $state  = dol_strtoupper($fields['type']);
        $line   = substr(self::normalizeNumber($fields['account']), 0, 32);
        $caller = substr(self::normalizeNumber($fields['caller']), 0, 32);
        $callee = substr(self::normalizeNumber($fields['callee']), 0, 32);

        // Without the line and the reference of the call, its states cannot be put together
        if ($line === '' || $fields['callref'] === '' || !isset(self::STATE_COLUMNS[$state])) {
            return 0;
        }

        $callId = $this->fetchCallId($line, $fields['callref']);
        if ($callId == 0) {
            $direction   = $caller === $line ? self::DIRECTION_OUT : self::DIRECTION_IN;
            $otherNumber = $direction == self::DIRECTION_OUT ? $callee : $caller;
            $forwarded   = substr(self::normalizeNumber($fields['redirecting']), 0, 32);

            if ($this->createLine($line, $date) < 0) {
                return -1;
            }

            $thirdParty = $this->findThirdParty($otherNumber);

            $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
            $sql .= ' (entity, call_ref, group_ref, dialog_ref, line_number, direction, other_number, forwarded_from, fk_soc, fk_contact, date_start)';
            $sql .= ' VALUES (' . ((int) $conf->entity);
            $sql .= ", '" . $this->db->escape($fields['callref']) . "'";
            $sql .= ", '" . $this->db->escape($this->getGroupRef($fields, $otherNumber, $forwarded, $date)) . "'";
            $sql .= ", '" . $this->db->escape($fields['dref']) . "'";
            $sql .= ", '" . $this->db->escape($line) . "'";
            $sql .= ", '" . $this->db->escape($direction) . "'";
            $sql .= ", '" . $this->db->escape($otherNumber) . "'";
            $sql .= ", '" . $this->db->escape($forwarded) . "'";
            $sql .= ', ' . ($thirdParty['fk_soc'] > 0 ? $thirdParty['fk_soc'] : 'NULL');
            $sql .= ', ' . ($thirdParty['fk_contact'] > 0 ? $thirdParty['fk_contact'] : 'NULL');
            $sql .= ", '" . $this->db->idate($date) . "')";

            if ($this->db->query($sql)) {
                $callId = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . 'reedcrm_phone_call');
            } elseif ($this->db->lasterrno() == 'DB_ERROR_RECORD_ALREADY_EXISTS') {
                // Another state of the same call was recorded in between
                $callId = $this->fetchCallId($line, $fields['callref']);
            }
        }

        if ($callId <= 0) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        // The start is dated by the insert; a state notified twice keeps its first date
        if ($state != 'SETUP') {
            $column = self::STATE_COLUMNS[$state];

            $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
            $sql .= ' SET ' . $column . " = '" . $this->db->idate($date) . "'";
            $sql .= ' WHERE rowid = ' . $callId . ' AND ' . $column . ' IS NULL';

            if (!$this->db->query($sql)) {
                $this->error = $this->db->lasterror();
                dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
                return -1;
            }
        }

        return $callId;
    }

    /**
     * Record a call answered on a phone Keyyo notifies nothing of, from the record of the switchboard that rang it, or of
     * the line that forwarded the call to it
     *
     * The reference of the record is the one of the notifications. Its first part is shared by every phone the call rang:
     * the call joins the lines that rang along, which then read answered elsewhere.
     *
     * A line also records the calls dialed from it, under references of their own: only a record joining an incoming call
     * nobody answered is a forward. A call answered on the line, then transferred, already counts as answered.
     *
     * @param  array<string,mixed> $record    Call detail record of the Keyyo Manager
     * @param  bool                $forwarded True for a record of a line, false for one of a switchboard
     * @return int                            Row id of the call, 0 when there is nothing to record or when it already is, < 0 on error
     */
    public function recordExternalAnswer(array $record, bool $forwarded = false): int
    {
        global $conf;

        $callRef  = dol_substr(dol_string_nohtmltag(trim((string) ($record['call_id'] ?? ''))), 0, 64);
        $answered = (int) ($record['start_time'] ?? 0);
        $duration = (int) ($record['quantity'] ?? 0);

        // A phone that rang in vain has a record too, of no duration. The other units count messages
        if ($callRef === '' || $answered <= 0 || $duration <= 0 || ($record['unit'] ?? '') !== 'second') {
            return 0;
        }
        $callId = $this->fetchCallId(self::EXTERNAL_LINE, $callRef);
        if ($callId != 0) {
            return min(0, $callId);
        }

        $sharedRef = explode(';', $callRef)[0];

        $sql  = 'SELECT group_ref, other_number, fk_soc, fk_contact, date_start FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . " AND direction = '" . $this->db->escape(self::DIRECTION_IN) . "'";
        $sql .= " AND date_start >= '" . $this->db->idate($answered - self::EXTERNAL_DELAY) . "'";
        $sql .= " AND date_start <= '" . $this->db->idate($answered + self::EXTERNAL_DELAY) . "'";
        $sql .= " AND (call_ref = '" . $this->db->escape($sharedRef) . "' OR call_ref LIKE '" . $this->db->escape($this->db->escapeforlike($sharedRef)) . ";%')";
        $sql .= ' ORDER BY date_start, rowid' . $this->db->plimit(1);

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        $rung = $this->db->fetch_object($resql);
        if ($forwarded && (!$rung || $this->isGroupAnswered((string) $rung->group_ref))) {
            return 0;
        }
        if ($rung) {
            $groupRef    = (string) $rung->group_ref;
            $otherNumber = (string) $rung->other_number;
            $thirdParty  = ['fk_soc' => (int) $rung->fk_soc, 'fk_contact' => (int) $rung->fk_contact];
            $start       = min($answered, (int) $this->db->jdate($rung->date_start));
        } else {
            // No line rang along: this record is all there is to know of the call
            $groupRef    = $sharedRef;
            $otherNumber = substr(self::normalizeNumber((string) ($record['caller_presentation_raw'] ?? '')), 0, 32);
            $thirdParty  = $this->findThirdParty($otherNumber);
            $start       = $answered;
        }

        if ($this->createLine(self::EXTERNAL_LINE, $answered) < 0) {
            return -1;
        }

        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' (entity, call_ref, group_ref, line_number, direction, other_number, forwarded_from, fk_soc, fk_contact, date_start, date_connect, date_end)';
        $sql .= ' VALUES (' . ((int) $conf->entity);
        $sql .= ", '" . $this->db->escape($callRef) . "'";
        $sql .= ", '" . $this->db->escape($groupRef) . "'";
        $sql .= ", '" . $this->db->escape(self::EXTERNAL_LINE) . "'";
        $sql .= ", '" . $this->db->escape(self::DIRECTION_IN) . "'";
        $sql .= ", '" . $this->db->escape($otherNumber) . "'";
        $sql .= ", '" . $this->db->escape(substr(self::normalizeNumber((string) ($record['caller_raw'] ?? '')), 0, 32)) . "'";
        $sql .= ', ' . ($thirdParty['fk_soc'] > 0 ? $thirdParty['fk_soc'] : 'NULL');
        $sql .= ', ' . ($thirdParty['fk_contact'] > 0 ? $thirdParty['fk_contact'] : 'NULL');
        $sql .= ", '" . $this->db->idate($start) . "', '" . $this->db->idate($answered) . "', '" . $this->db->idate($answered + $duration) . "')";

        if (!$this->db->query($sql)) {
            // Recorded by another reading in between
            if ($this->db->lasterrno() == 'DB_ERROR_RECORD_ALREADY_EXISTS') {
                return 0;
            }
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        return (int) $this->db->last_insert_id(MAIN_DB_PREFIX . 'reedcrm_phone_call');
    }

    /**
     * Tell if one of our lines picked up a call
     *
     * @param  string $groupRef Reference shared by the rows of the call
     * @return bool             True when answered, true as well on error: the call is then left as it is
     */
    protected function isGroupAnswered(string $groupRef): bool
    {
        global $conf;

        $sql  = 'SELECT COUNT(*) AS nb FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . " AND group_ref = '" . $this->db->escape($groupRef) . "'";
        $sql .= " AND line_number <> '" . $this->db->escape(self::EXTERNAL_LINE) . "' AND date_connect IS NOT NULL";

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return true;
        }

        $obj = $this->db->fetch_object($resql);

        return !$obj || (int) $obj->nb > 0;
    }

    /**
     * Get the row of a call on a line
     *
     * @param  string $line    Number of the line
     * @param  string $callRef Reference of the call
     * @return int             Row id, 0 when the call is not recorded yet, < 0 on error
     */
    protected function fetchCallId(string $line, string $callRef): int
    {
        global $conf;

        $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity);
        $sql .= " AND line_number = '" . $this->db->escape($line) . "'";
        $sql .= " AND call_ref = '" . $this->db->escape($callRef) . "'";

        return $this->fetchInt($sql);
    }

    /**
     * Get the number of the correspondent of a call
     *
     * @param  int    $callId Row id of the call
     * @return string         Number in international format, empty when it is hidden
     */
    public function getOtherNumber(int $callId): string
    {
        $resql = $this->db->query('SELECT other_number FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call WHERE rowid = ' . $callId);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;

        return $obj ? (string) $obj->other_number : '';
    }

    /**
     * Get the reference shared by every row of the same conversation
     *
     * A call to a group rings several lines, a forwarded or transferred call goes from one line to another: these rows
     * are one call for the person who called.
     *
     * @param  array<string,string> $fields      Cleaned fields of the notification
     * @param  string               $otherNumber Number of the correspondent
     * @param  string               $forwarded   Number of the line the call was forwarded from
     * @param  int                  $date        Timestamp of the notification
     * @return string                            Reference of the group
     */
    protected function getGroupRef(array $fields, string $otherNumber, string $forwarded, int $date): string
    {
        global $conf;

        if ($fields['session'] !== '') {
            return $fields['session'];
        }

        $where = '';
        if ($fields['drefreplace'] !== '') {
            $where = " AND dialog_ref = '" . $this->db->escape($fields['drefreplace']) . "'";
        } elseif ($forwarded !== '' && $otherNumber !== '') {
            $where  = " AND line_number = '" . $this->db->escape($forwarded) . "'";
            $where .= " AND other_number = '" . $this->db->escape($otherNumber) . "'";
            $where .= " AND date_start >= '" . $this->db->idate($date - self::FORWARD_DELAY) . "'";
        }

        if ($where !== '') {
            $sql  = 'SELECT group_ref FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
            $sql .= ' WHERE entity = ' . ((int) $conf->entity) . $where;
            $sql .= ' ORDER BY rowid DESC' . $this->db->plimit(1);

            $resql = $this->db->query($sql);
            $obj   = $resql ? $this->db->fetch_object($resql) : null;
            if ($obj) {
                return $obj->group_ref;
            }
        }

        return $fields['callref'];
    }

    /**
     * Create a line at its first notification
     *
     * @param  string $line Number of the line
     * @param  int    $date Timestamp of the notification
     * @return int          1 if OK, < 0 on error
     */
    protected function createLine(string $line, int $date): int
    {
        global $conf;

        $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_line';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . " AND line_number = '" . $this->db->escape($line) . "'";

        $lineId = $this->fetchInt($sql);
        if ($lineId != 0) {
            return $lineId > 0 ? 1 : -1;
        }

        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'reedcrm_phone_line (entity, line_number, date_creation)';
        $sql .= ' VALUES (' . ((int) $conf->entity) . ", '" . $this->db->escape($line) . "', '" . $this->db->idate($date) . "')";

        if (!$this->db->query($sql) && $this->db->lasterrno() != 'DB_ERROR_RECORD_ALREADY_EXISTS') {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        return 1;
    }

    /**
     * Find the third party and the contact a number belongs to
     *
     * A number shared by several third parties is given to none of them: a wrong name is worse than a bare number. The
     * number typed on an opportunity only tells when no third party and no contact has it.
     *
     * @param  string                              $number Number in international format
     * @return array{fk_soc: int, fk_contact: int}         Ids, 0 when unknown or ambiguous
     */
    public function findThirdParty(string $number): array
    {
        $result = ['fk_soc' => 0, 'fk_contact' => 0];
        if (strlen($number) < self::MATCH_DIGITS) {
            return $result;
        }

        $socIds     = [];
        $contactIds = [];

        $sql  = 'SELECT sp.rowid, sp.fk_soc FROM ' . MAIN_DB_PREFIX . 'socpeople AS sp';
        $sql .= ' WHERE sp.entity IN (' . getEntity('contact') . ') AND sp.statut = 1';
        $sql .= ' AND ' . self::getPersonSql('sp');
        $sql .= ' AND ' . $this->getNumberMatchSql(['sp.phone', 'sp.phone_perso', 'sp.phone_mobile'], $number);

        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $contactIds[] = (int) $obj->rowid;
            if ($obj->fk_soc > 0) {
                $socIds[(int) $obj->fk_soc] = (int) $obj->fk_soc;
            }
        }

        $sql  = 'SELECT s.rowid FROM ' . MAIN_DB_PREFIX . 'societe AS s';
        $sql .= ' WHERE s.entity IN (' . getEntity('societe') . ') AND s.status = 1';
        $sql .= ' AND ' . $this->getNumberMatchSql(['s.phone', 's.phone_mobile'], $number);

        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $socIds[(int) $obj->rowid] = (int) $obj->rowid;
        }

        if (empty($socIds) && empty($contactIds) && isModEnabled('project')) {
            $sql  = 'SELECT DISTINCT s.rowid FROM ' . MAIN_DB_PREFIX . 'projet AS p';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields AS pe ON pe.fk_object = p.rowid';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = p.fk_soc';
            $sql .= ' WHERE p.entity IN (' . getEntity('project') . ') AND s.entity IN (' . getEntity('societe') . ') AND s.status = 1';
            $sql .= ' AND ' . $this->getNumberMatchSql(['pe.projectphone'], $number);

            $resql = $this->db->query($sql);
            while ($resql && ($obj = $this->db->fetch_object($resql))) {
                $socIds[(int) $obj->rowid] = (int) $obj->rowid;
            }
        }

        if (count($socIds) == 1) {
            $result['fk_soc'] = (int) reset($socIds);
        }
        if (count($contactIds) == 1 && count($socIds) <= 1) {
            $result['fk_contact'] = $contactIds[0];
        }

        return $result;
    }

    /**
     * Find the opportunities these numbers were typed on
     *
     * A prospect is often an opportunity long before being a third party or a contact: its phone is only there.
     *
     * @param  string[]                   $numbers     Numbers in international format
     * @param  string                     $readableSql Condition on the projects the user may read, alias t, empty for all
     * @return array<int|string,stdClass>              Keyed by number, the latest opportunity still open, else the latest:
     *                                                 id, ref, title, status, public, fk_soc, soc_name, soc_alias, contact, nb
     *                                                 (opportunities)
     */
    public function findOpportunities(array $numbers, string $readableSql = ''): array
    {
        $tails = [];
        foreach ($numbers as $number) {
            if (strlen($number) >= self::MATCH_DIGITS) {
                $tails[substr($number, -self::MATCH_DIGITS)][] = $number;
            }
        }
        if (empty($tails) || !isModEnabled('project')) {
            return [];
        }

        $tailSql = 'RIGHT(' . $this->getBareNumberSql('ef.projectphone') . ', ' . self::MATCH_DIGITS . ')';

        $sql  = 'SELECT t.rowid, t.ref, t.title, t.fk_statut, t.public, t.fk_soc, s.nom AS soc_name, s.name_alias AS soc_alias, ef.reedcrm_lastname, ef.reedcrm_firstname, ' . $tailSql . ' AS tail';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet AS t';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields AS ef ON ef.fk_object = t.rowid';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = t.fk_soc';
        $sql .= ' WHERE t.entity IN (' . getEntity('project') . ')';
        $sql .= ' AND ' . $tailSql . " IN ('" . implode("', '", array_map([$this->db, 'escape'], array_map('strval', array_keys($tails)))) . "')";
        $sql .= $readableSql !== '' ? ' AND ' . $readableSql : '';
        $sql .= ' ORDER BY CASE WHEN t.fk_statut = 1 THEN 0 ELSE 1 END, t.datec DESC, t.rowid DESC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return [];
        }

        $opportunities = [];
        while ($obj = $this->db->fetch_object($resql)) {
            foreach ($tails[$obj->tail] ?? [] as $number) {
                if (isset($opportunities[$number])) {
                    $opportunities[$number]->nb++;
                    continue;
                }
                $opportunities[$number] = (object) [
                    'id'        => (int) $obj->rowid,
                    'ref'       => (string) $obj->ref,
                    'title'     => (string) $obj->title,
                    'status'    => (int) $obj->fk_statut,
                    'public'    => (int) $obj->public,
                    'fk_soc'    => (int) $obj->fk_soc,
                    'soc_name'  => (string) $obj->soc_name,
                    'soc_alias' => (string) $obj->soc_alias,
                    'contact'   => trim($obj->reedcrm_firstname . ' ' . $obj->reedcrm_lastname),
                    'nb'        => 1
                ];
            }
        }
        $this->db->free($resql);

        return $opportunities;
    }

    /**
     * Name whom these numbers belong to, for another Dolibarr: see ReedCRM::identifyCallers()
     *
     * @param  string[]                                                             $numbers Numbers in any format
     * @param  User                                                                 $user    User reading the names
     * @return array<int,array{number:string,type:string,id:int,label:string}>               Known ones only: number as it was
     *                                                                                       asked, type contact, thirdparty or opportunity
     */
    public function identifyNumbers(array $numbers, User $user): array
    {
        $callers = [];
        $unknown = [];
        foreach ($numbers as $asked) {
            $number     = self::normalizeNumber((string) $asked);
            $thirdParty = $this->findThirdParty($number);

            // Same rule as the cards of Dolibarr: a private contact is for its author only
            $contact = null;
            if ($thirdParty['fk_contact'] > 0 && $user->hasRight('societe', 'contact', 'lire')) {
                $sql     = 'SELECT lastname, firstname FROM ' . MAIN_DB_PREFIX . 'socpeople WHERE rowid = ' . $thirdParty['fk_contact'];
                $sql    .= ' AND (priv = 0 OR priv IS NULL OR fk_user_creat = ' . ((int) $user->id) . ')';
                $resql   = $this->db->query($sql);
                $contact = $resql ? $this->db->fetch_object($resql) : null;
            }
            $company = '';
            if ($thirdParty['fk_soc'] > 0) {
                $resql   = $this->db->query('SELECT nom FROM ' . MAIN_DB_PREFIX . 'societe WHERE rowid = ' . $thirdParty['fk_soc']);
                $obj     = $resql ? $this->db->fetch_object($resql) : null;
                $company = $obj ? (string) $obj->nom : '';
            }

            $person = $contact ? trim($contact->firstname . ' ' . $contact->lastname) : '';
            if ($person !== '') {
                $callers[] = [
                    'number' => (string) $asked,
                    'type'   => 'contact',
                    'id'     => $thirdParty['fk_contact'],
                    'label'  => $person . ($company !== '' ? ' (' . $company . ')' : '')
                ];
            } elseif ($company !== '') {
                $callers[] = ['number' => (string) $asked, 'type' => 'thirdparty', 'id' => $thirdParty['fk_soc'], 'label' => $company];
            } else {
                $unknown[$number][] = (string) $asked;
            }
        }

        if (!empty($unknown) && $user->hasRight('projet', 'lire')) {
            require_once __DIR__ . '/../lib/reedcrm.lib.php';
            foreach ($this->findOpportunities(array_map('strval', array_keys($unknown)), reedcrm_get_readable_projects_sql($user)) as $number => $opportunity) {
                foreach ($unknown[$number] as $asked) {
                    $callers[] = [
                        'number' => $asked,
                        'type'   => 'opportunity',
                        'id'     => $opportunity->id,
                        'label'  => ($opportunity->contact !== '' ? $opportunity->contact : $opportunity->title) . ' (' . $opportunity->ref . ')'
                    ];
                }
            }
        }

        return $callers;
    }

    /**
     * Give the calls of these numbers to the third party and the contact they now belong to
     *
     * A number is often typed in Dolibarr after the call, when calling back: the calls already received follow it. The
     * calls given to a third party or to a contact are left as they are.
     *
     * @param  string[] $numbers Numbers typed by hand on a third party, a contact or an opportunity
     * @return int               Number of rows updated, < 0 on error
     */
    public function attachNumbers(array $numbers): int
    {
        global $conf;

        $updated = 0;
        foreach (array_unique(array_map([self::class, 'normalizeNumber'], array_filter($numbers))) as $number) {
            if (strlen($number) < self::MATCH_DIGITS) {
                continue;
            }

            $where  = ' WHERE entity = ' . ((int) $conf->entity) . " AND other_number = '" . $this->db->escape($number) . "'";
            $where .= ' AND fk_soc IS NULL';
            // A contact who is nobody (see getPersonSql()) does not keep its calls: they are still to be given
            $where .= ' AND (fk_contact IS NULL OR fk_contact IN (SELECT sp.rowid FROM ' . MAIN_DB_PREFIX . 'socpeople AS sp WHERE NOT (' . self::getPersonSql('sp') . ')))';

            // Most numbers never called: the search among the third parties is only worth it for the others
            if ($this->fetchInt('SELECT COUNT(*) FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call' . $where) <= 0) {
                continue;
            }

            $thirdParty = $this->findThirdParty($number);
            if ($thirdParty['fk_soc'] <= 0 && $thirdParty['fk_contact'] <= 0) {
                continue;
            }

            $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
            $sql .= ' SET fk_soc = ' . ($thirdParty['fk_soc'] > 0 ? $thirdParty['fk_soc'] : 'NULL');
            $sql .= ', fk_contact = ' . ($thirdParty['fk_contact'] > 0 ? $thirdParty['fk_contact'] : 'NULL');

            $nb = $this->execute($sql . $where);
            if ($nb < 0) {
                return -1;
            }
            $updated += $nb;
        }

        return $updated;
    }

    /**
     * Make the calls follow a third party or a contact merged into another one, or deleted
     *
     * @param  string $field  Column to update: fk_soc or fk_contact
     * @param  int    $fromId Id the calls were given to
     * @param  int    $toId   Id they are given to, 0 for none
     * @return int            Number of rows updated, < 0 on error
     */
    public function replaceCaller(string $field, int $fromId, int $toId = 0): int
    {
        if ($fromId <= 0 || !in_array($field, ['fk_soc', 'fk_contact'], true)) {
            return 0;
        }

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' SET ' . $field . ' = ' . ($toId > 0 ? $toId : 'NULL') . ' WHERE ' . $field . ' = ' . $fromId;

        return $this->execute($sql);
    }

    /**
     * Link an event to the calls it answers
     *
     * @param  int[] $callIds   Row ids of the calls, one per conversation is enough
     * @param  int   $eventId   Id of the event
     * @param  int   $socId     Third party of the event, given to the calls that had none
     * @param  int   $contactId Contact of the event, given to the calls that had none
     * @return int              Number of links added, < 0 on error
     */
    public function linkEvent(array $callIds, int $eventId, int $socId = 0, int $contactId = 0): int
    {
        global $conf;

        $callIds = array_filter(array_unique(array_map('intval', $callIds)));
        if (empty($callIds) || $eventId <= 0) {
            return 0;
        }

        $now = "'" . $this->db->idate(dol_now()) . "'";

        // Read from the calls and the event: an id that is not a call of the entity links nothing. An event added once done
        // tells what happened at its date, which may be past but not to come
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event (entity, fk_phone_call, fk_actioncomm, date_done, date_creation)';
        $sql .= ' SELECT c.entity, c.rowid, a.id, CASE WHEN a.percent >= 100 THEN LEAST(COALESCE(a.datep2, a.datep, ' . $now . '), ' . $now . ') ELSE NULL END, ' . $now;
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'actioncomm AS a ON a.id = ' . $eventId;
        $sql .= ' WHERE c.entity = ' . ((int) $conf->entity) . ' AND c.rowid IN (' . $this->db->sanitize(implode(',', $callIds)) . ')';
        $sql .= ' AND NOT EXISTS (SELECT pe.rowid FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event AS pe';
        $sql .= ' WHERE pe.fk_phone_call = c.rowid AND pe.fk_actioncomm = ' . $eventId . ')';

        $nb = $this->execute($sql);
        if ($nb > 0 && $this->attachEventCaller($eventId, $socId, $contactId) < 0) {
            return -1;
        }

        return $nb;
    }

    /**
     * Give the calls linked to an event to its third party, when their number told none
     *
     * Only these calls: the number may be shared by several third parties, its other calls stay bare.
     *
     * @param  int $eventId   Id of the event
     * @param  int $socId     Third party of the event
     * @param  int $contactId Contact of the event
     * @return int            Number of rows updated, < 0 on error
     */
    public function attachEventCaller(int $eventId, int $socId, int $contactId = 0): int
    {
        global $conf;

        if ($eventId <= 0 || $socId <= 0) {
            return 0;
        }

        $sql  = 'SELECT DISTINCT c.group_ref FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event AS pe';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c ON c.rowid = pe.fk_phone_call';
        $sql .= ' WHERE pe.fk_actioncomm = ' . $eventId . ' AND c.entity = ' . ((int) $conf->entity) . ' AND c.fk_soc IS NULL';

        $groupRefs = [];
        $resql     = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $groupRefs[] = "'" . $this->db->escape($obj->group_ref) . "'";
        }
        if (empty($groupRefs)) {
            return 0;
        }

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_call SET fk_soc = ' . $socId;
        $sql .= $contactId > 0 ? ', fk_contact = COALESCE(fk_contact, ' . $contactId . ')' : '';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . ' AND fk_soc IS NULL';
        $sql .= ' AND group_ref IN (' . implode(', ', $groupRefs) . ')';

        return $this->execute($sql);
    }

    /**
     * Keep the date an event linked to calls was closed at, or forget it when the event is opened again
     *
     * @param  int  $eventId Id of the event
     * @param  bool $isDone  Whether the event is done
     * @return int           Number of links updated, < 0 on error
     */
    public function updateEventDone(int $eventId, bool $isDone): int
    {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event';
        $sql .= ' SET date_done = ' . ($isDone ? "'" . $this->db->idate(dol_now()) . "'" : 'NULL');
        $sql .= ' WHERE fk_actioncomm = ' . $eventId . ' AND date_done IS ' . ($isDone ? 'NULL' : 'NOT NULL');

        return $this->execute($sql);
    }

    /**
     * Forget the links of a deleted event
     *
     * @param  int $eventId Id of the event
     * @return int          Number of links removed, < 0 on error
     */
    public function unlinkEvent(int $eventId): int
    {
        return $this->execute('DELETE FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event WHERE fk_actioncomm = ' . $eventId);
    }

    /**
     * Forget the events a call list recorded for a call, its line being to call again: the events stay in the agenda
     *
     * @param  int $callId Row id of the call
     * @return int         Number of links removed, < 0 on error
     */
    public function unlinkCallListEvents(int $callId): int
    {
        $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event WHERE fk_phone_call = ' . $callId;
        $sql .= ' AND fk_actioncomm IN (SELECT a.id FROM ' . MAIN_DB_PREFIX . "actioncomm AS a WHERE a.elementtype = 'call_list@reedcrm')";

        return $this->execute($sql);
    }

    /**
     * Get the SQL condition matching a number against columns typed by hand: 04 67 00 00 00, 04.67.00.00.00, +33467000000
     *
     * @param  string[] $columns Columns to search
     * @param  string   $number  Number in international format
     * @return string            SQL condition, in brackets
     */
    public function getNumberMatchSql(array $columns, string $number): string
    {
        // A short number, an extension, is the whole number: it ends dozens of others
        $tail       = (strlen($number) < self::MATCH_DIGITS ? '' : '%') . $this->db->escape(substr($number, -self::MATCH_DIGITS));
        $conditions = [];
        foreach ($columns as $column) {
            $conditions[] = $this->getBareNumberSql($column) . " LIKE '" . $tail . "'";
        }

        return '(' . implode(' OR ', $conditions) . ')';
    }

    /**
     * Get the SQL expression of a number typed by hand, without its separators
     *
     * @param  string $column Column holding the number
     * @return string         SQL expression
     */
    protected function getBareNumberSql(string $column): string
    {
        foreach ([' ', '.', '-', '/', '(', ')'] as $separator) {
            $column = 'REPLACE(' . $column . ", '" . $separator . "', '')";
        }

        return $column;
    }

    /**
     * Get the telephone lines, with their last call
     *
     * @return stdClass[] Lines keyed by number: id, number, label, service, ring_group, active, last_call
     */
    public function getLines(): array
    {
        global $conf;

        $sql  = 'SELECT l.rowid, l.line_number, l.label, l.service, l.ring_group, l.active, MAX(c.date_start) AS last_call';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_line AS l';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c ON c.entity = l.entity AND c.line_number = l.line_number';
        $sql .= ' WHERE l.entity = ' . ((int) $conf->entity);
        $sql .= ' GROUP BY l.rowid, l.line_number, l.label, l.service, l.ring_group, l.active';
        $sql .= ' ORDER BY l.service, l.label, l.line_number';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return [];
        }

        $lines = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $lines[$obj->line_number] = (object) [
                'id'         => (int) $obj->rowid,
                'number'     => (string) $obj->line_number,
                'label'      => (string) $obj->label,
                'service'    => (string) $obj->service,
                'ring_group' => (int) $obj->ring_group,
                'active'     => (int) $obj->active,
                'last_call'  => (int) $this->db->jdate($obj->last_call)
            ];
        }
        $this->db->free($resql);

        return $lines;
    }

    /**
     * Get the date of the first call ever recorded, the one the statistics start at
     *
     * @return int Timestamp, 0 before any call
     */
    public function getFirstCallDate(): int
    {
        global $conf;

        $sql  = 'SELECT MIN(date_start) AS first_call FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity);

        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;

        return $obj && $obj->first_call ? (int) $this->db->jdate($obj->first_call) : 0;
    }

    /**
     * Update the settings of a line
     *
     * @param  int    $lineId    Row id of the line
     * @param  string $label     Label
     * @param  string $service   Service the line belongs to
     * @param  bool   $ringGroup True for the number of a call group
     * @param  bool   $active    True when the calls of the line feed the statistics
     * @return int               1 if OK, < 0 on error
     */
    public function updateLine(int $lineId, string $label, string $service, bool $ringGroup, bool $active): int
    {
        global $conf;

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_phone_line SET';
        $sql .= " label = '" . $this->db->escape(dol_substr(trim($label), 0, 128)) . "'";
        $sql .= ", service = '" . $this->db->escape(dol_substr(trim($service), 0, 128)) . "'";
        $sql .= ', ring_group = ' . ($ringGroup ? 1 : 0);
        $sql .= ', active = ' . ($active ? 1 : 0);
        $sql .= ' WHERE rowid = ' . $lineId . ' AND entity = ' . ((int) $conf->entity);

        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        return 1;
    }

    /**
     * Run a query writing in the database
     *
     * @param  string $sql SQL query
     * @return int         Number of rows written, < 0 on error
     */
    protected function execute(string $sql): int
    {
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        return (int) $this->db->affected_rows($resql);
    }

    /**
     * Get the first column of the first row of a query as an integer
     *
     * @param  string $sql SQL query
     * @return int         Value, 0 without any row, < 0 on error
     */
    protected function fetchInt(string $sql): int
    {
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        $row = $this->db->fetch_row($resql);
        $this->db->free($resql);

        return $row ? (int) $row[0] : 0;
    }
}
