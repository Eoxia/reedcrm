<?php
/* Copyright (C) 2025-2026 EVARISK <technique@evarisk.com>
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
 * \file    class/reedcrmcallnotification.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmCallNotification
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/reedcrmphonecall.class.php';

/**
 * Class for ReedcrmCallNotification
 *
 * An incoming call notified by Keyyo becomes an agenda event of the called user, still to do. The call window, which
 * asks for them from every page of the user, shows it and closes it. The statistics do not read these events: they have
 * the calls themselves, see ReedcrmPhoneCall.
 */
class ReedcrmCallNotification
{
    /**
     * @var string Code of the events of the calls, the one of any telephone call of the agenda
     */
    public const EVENT_CODE = 'AC_TEL';

    /**
     * @var int Minutes within which a new notification of the same caller is the same call, for the same user
     */
    public const SAME_CALL_DELAY = 5;

    /**
     * @var int[] Seconds between two checks of the call window: fastest, by default, slowest
     */
    public const CHECK_FREQUENCY = ['min' => 2, 'default' => 5, 'max' => 60];

    /**
     * @var string[] Parameters of the address to paste in the Keyyo Manager, and the keyword Keyyo replaces in each
     */
    public const WEBHOOK_PARAMETERS = [
        'account'     => '_ACCOUNT_',
        'caller'      => '_CALLER_',
        'callee'      => '_CALLEE_',
        'callref'     => '_CALLREF_',
        'type'        => '_N_TYPE_',
        'dref'        => '_DREF_',
        'drefreplace' => '_DREF_REPLACE_',
        'session'     => '_SESSION_ID_',
        'redirecting' => '_REDIRECTING_NUMBER_'
    ];

    /**
     * @var int Size, in bytes, beyond which the log of the webhook starts again, the former one being kept once
     */
    public const LOG_MAX_SIZE = 1048576;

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
     * Tell whether the call window is shown
     *
     * @return bool
     */
    public static function isEnabled(): bool
    {
        return !getDolGlobalInt('REEDCRM_CALL_NOTIFICATIONS_DISABLED');
    }

    /**
     * Get a number of seconds between two checks of the call window, kept within its limits
     *
     * @param  int $frequency Seconds, 0 for the default one
     * @return int            Seconds
     */
    public static function boundFrequency(int $frequency): int
    {
        if ($frequency <= 0) {
            return self::CHECK_FREQUENCY['default'];
        }

        return max(self::CHECK_FREQUENCY['min'], min($frequency, self::CHECK_FREQUENCY['max']));
    }

    /**
     * Check the token a notification carries
     *
     * @param  string $token Token received
     * @return bool          True when it is the expected one, or when none is expected
     */
    public static function isTokenValid(string $token): bool
    {
        $expected = getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN');

        return $expected === '' || hash_equals($expected, $token);
    }

    /**
     * Get the address to paste in the Keyyo Manager, for each line
     *
     * @return string URL, with the token when there is one
     */
    public static function getWebhookUrl(): string
    {
        // The keywords are left as they are: Keyyo looks for them, underscores included
        $parameters = http_build_query(self::WEBHOOK_PARAMETERS);
        $token      = getDolGlobalString('REEDCRM_KEYYO_EXPECTED_TOKEN');
        if ($token !== '') {
            $parameters = http_build_query(['token' => $token]) . '&' . $parameters;
        }

        return dol_buildpath('/reedcrm/webhook/keyyo_webhook.php', 2) . '?' . $parameters;
    }

    /**
     * Get the fields of a notification, sent as JSON, as a form or in the address
     *
     * @param  string               $body  Body of the request
     * @param  array<string,mixed>  $post  Form fields
     * @param  array<string,mixed>  $query Parameters of the address
     * @return array<string,string>        Values of ReedcrmPhoneCall::NOTIFICATION_FIELDS, empty when missing
     */
    public static function readNotification(string $body, array $post, array $query): array
    {
        $json = json_decode($body, true);
        $json = is_array($json) ? $json : [];

        $notification = [];
        foreach (ReedcrmPhoneCall::NOTIFICATION_FIELDS as $field) {
            $value                = $json[$field] ?? $post[$field] ?? $query[$field] ?? '';
            $notification[$field] = is_scalar($value) ? dol_substr(trim((string) $value), 0, 64) : '';
        }

        return $notification;
    }

    /**
     * Tell whether a notification is the start of a call, the only one the window shows
     *
     * Keyyo notifies a call each time its state changes: SETUP, CONNECT then RELEASE. An address pasted without the
     * type only notifies the start.
     *
     * @param  array<string,string> $notification Fields of readNotification()
     * @return bool
     */
    public static function isCallStart(array $notification): bool
    {
        return in_array(dol_strtoupper($notification['type']), ['', 'SETUP'], true);
    }

    /**
     * Create the event the window of the called user shows
     *
     * @param  string $caller Number calling
     * @param  string $callee Number called
     * @return int            Id of the event, the existing one for the same call, 0 when no user has the called number, < 0 on error
     */
    public function create(string $caller, string $callee): int
    {
        $calledUser = new User($this->db);
        $userId     = $this->findUser($callee);
        if ($userId <= 0 || $calledUser->fetch($userId) <= 0) {
            return 0;
        }

        $caller  = $this->cleanNumber($caller);
        $callee  = $this->cleanNumber($callee);
        $eventId = $this->findSameCall($userId, $caller);
        if ($eventId > 0) {
            return $eventId;
        }

        // A number shared by several third parties is given to none of them, as on the telephony dashboard
        $phoneCall  = new ReedcrmPhoneCall($this->db);
        $thirdParty = $phoneCall->findThirdParty(ReedcrmPhoneCall::normalizeNumber($caller));

        // The label lands in database and the webhook has no browser to read the language from
        $outputLangs = reedcrm_get_output_langs($userId, ['reedcrm@reedcrm', 'companies']);
        $callDate    = dol_print_date(dol_now(), 'dayhour');
        $callerName  = $this->getCallerName($thirdParty['fk_soc'], $thirdParty['fk_contact']);

        $actionComm               = new ActionComm($this->db);
        $actionComm->type_code    = self::EVENT_CODE;
        $actionComm->label        = $outputLangs->transnoentities('IncomingCall') . ' - ' . ($callerName !== '' ? $callerName : $outputLangs->transnoentities('UnknownContact'));
        $actionComm->datep        = dol_now();
        $actionComm->datef        = dol_now();
        $actionComm->percentage   = 0;
        $actionComm->userownerid  = $userId;
        $actionComm->socid        = $thirdParty['fk_soc'];
        $actionComm->contact_id   = $thirdParty['fk_contact'];
        $actionComm->note_private = implode("\n", [
            $outputLangs->transnoentities('IncomingCall'),
            $outputLangs->transnoentities('Caller') . ': ' . ($caller !== '' ? $caller : $outputLangs->transnoentities('CallerHidden')),
            $outputLangs->transnoentities('Callee') . ': ' . $callee,
            $outputLangs->transnoentities('CallDate') . ': ' . $callDate
        ]);
        // The caller tells these events from the calls typed by hand, see getPending() and ReedcrmSalesIndicators::loadCalls()
        $actionComm->extraparams  = json_encode(['caller' => $caller, 'callee' => $callee, 'call_date' => $callDate]);

        $result = $actionComm->create($calledUser);
        if ($result <= 0) {
            $this->error = $actionComm->error ?: implode(', ', $actionComm->errors);
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return -1;
        }

        return $result;
    }

    /**
     * Get the calls of a user the window has not shown yet
     *
     * A relaunch "Phone call" typed by hand has the same code and is also to do, but it has no caller.
     *
     * @param  int        $userId Id of the user
     * @return stdClass[]         Calls: id, date, caller, fk_soc, soc_name, fk_contact, contact_name, phone, email, the latest first
     */
    public function getPending(int $userId): array
    {
        $sql  = 'SELECT a.id, a.datep, a.extraparams, a.fk_soc, s.nom AS soc_name, a.fk_contact, sp.lastname, sp.firstname, sp.phone, sp.phone_mobile, sp.email';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm AS a';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = a.fk_soc';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'socpeople AS sp ON sp.rowid = a.fk_contact';
        $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
        $sql .= ' AND a.fk_user_action = ' . $userId;
        $sql .= " AND a.code = '" . $this->db->escape(self::EVENT_CODE) . "'";
        $sql .= ' AND a.percent = 0';
        // Bare caller, without quotes: ActionComm encodes extraparams twice, a backslash stands before each quote
        $sql .= " AND a.extraparams LIKE '%caller%'";
        $sql .= " AND a.datep <= '" . $this->db->idate(dol_now()) . "'";
        $sql .= ' ORDER BY a.datep DESC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return [];
        }

        $calls = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $extraParams = json_decode((string) $obj->extraparams, true);
            $extraParams = is_string($extraParams) ? json_decode($extraParams, true) : $extraParams;

            $calls[] = (object) [
                'id'           => (int) $obj->id,
                'date'         => (int) $this->db->jdate($obj->datep),
                'caller'       => $this->cleanNumber((string) ($extraParams['caller'] ?? '')),
                'fk_soc'       => (int) $obj->fk_soc,
                'soc_name'     => (string) $obj->soc_name,
                'fk_contact'   => (int) $obj->fk_contact,
                'contact_name' => trim($obj->firstname . ' ' . $obj->lastname),
                'phone'        => (string) ($obj->phone ?: $obj->phone_mobile),
                'email'        => (string) $obj->email
            ];
        }
        $this->db->free($resql);

        return $calls;
    }

    /**
     * Close the event of a call, once the window has shown it
     *
     * @param  int  $eventId Id of the event
     * @param  User $user    User who was shown the call
     * @return int           Positive on success, negative on error
     */
    public function close(int $eventId, User $user): int
    {
        $actionComm = new ActionComm($this->db);
        if ($actionComm->fetch($eventId) <= 0) {
            return -1;
        }
        $actionComm->percentage = 100;

        return $actionComm->update($user, 1);
    }

    /**
     * Write a line in the log of the webhook
     *
     * The caller gives neither the token nor the raw request: the log is read and copied when a line is set up.
     *
     * @param  string $message Message
     * @return void
     */
    public function log(string $message): void
    {
        global $conf;

        $dir  = !empty($conf->reedcrm->multidir_output[$conf->entity]) ? $conf->reedcrm->multidir_output[$conf->entity] : DOL_DATA_ROOT . '/reedcrm/' . $conf->entity;
        $file = $dir . '/keyyo_webhook.log';
        dol_mkdir($dir);

        if (dol_is_file($file) && dol_filesize($file) > self::LOG_MAX_SIZE) {
            dol_move($file, $file . '.1', '0', 1, 0, 0);
        }

        // Only the log is in Paris time: the dates stored in database follow the time zone of the server, as everywhere else
        $date = new DateTime('now', new DateTimeZone('Europe/Paris'));
        $line = '[' . $date->format('Y-m-d H:i:s') . '] ' . preg_replace('/\s+/', ' ', $message) . PHP_EOL;
        if (file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
            dol_syslog(__METHOD__ . ' log of the webhook not writable: ' . $message, LOG_WARNING);
        }
    }

    /**
     * Get a number as it is dialed and read in France, the way it is typed on the cards
     *
     * @param  string $number Number as kept in the event
     * @return string         06 12 34 56 78, the number with its dialing code for a foreign one, empty for a hidden one
     */
    public static function getReadableNumber(string $number): string
    {
        $digits = ReedcrmPhoneCall::normalizeNumber($number);
        if (preg_match('/^33[1-9]\d{8}$/', $digits)) {
            return reedcrm_format_phone('0' . substr($digits, 2));
        }

        return strlen($digits) > ReedcrmPhoneCall::MATCH_DIGITS ? '+' . $digits : $digits;
    }

    /**
     * Find the users whose card has a number, the one the window shows the calls to first
     *
     * @param  string $number Number, as notified or as stored for a line
     * @return int[]          Ids of the active users, empty when there is none
     */
    public function findUsers(string $number): array
    {
        $number = ReedcrmPhoneCall::normalizeNumber($number);
        if ($number === '') {
            return [];
        }

        $phoneCall = new ReedcrmPhoneCall($this->db);

        $sql  = 'SELECT u.rowid FROM ' . MAIN_DB_PREFIX . 'user AS u';
        $sql .= ' WHERE u.entity IN (' . getEntity('user') . ') AND u.statut = 1';
        $sql .= ' AND ' . $phoneCall->getNumberMatchSql(['u.office_phone', 'u.personal_mobile', 'u.user_mobile'], $number);
        $sql .= ' ORDER BY u.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return [];
        }

        $userIds = [];
        while ($row = $this->db->fetch_row($resql)) {
            $userIds[] = (int) $row[0];
        }
        $this->db->free($resql);

        return $userIds;
    }

    /**
     * Find the user a called number belongs to
     *
     * @param  string $callee Number called
     * @return int            Id of the user, 0 when there is none
     */
    protected function findUser(string $callee): int
    {
        return $this->findUsers($callee)[0] ?? 0;
    }

    /**
     * Find the event already created for a call
     *
     * Keyyo notifies one call several times, once per ringing line of the same user among others: an event of the same
     * caller created for that user a few minutes ago is that same call.
     *
     * @param  int    $userId Id of the called user
     * @param  string $caller Number calling, as kept in the event
     * @return int            Id of the event, 0 when the call is a new one
     */
    protected function findSameCall(int $userId, string $caller): int
    {
        if ($caller === '') {
            return 0;
        }

        $delay = getDolGlobalInt('REEDCRM_KEYYO_SAME_CALL_DELAY', self::SAME_CALL_DELAY) * 60;

        // The caller is matched as a bare string: extraparams is JSON encoded twice by ActionComm
        $sql  = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm AS a';
        $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
        $sql .= " AND a.code = '" . $this->db->escape(self::EVENT_CODE) . "'";
        $sql .= ' AND a.fk_user_action = ' . $userId;
        $sql .= " AND a.datec >= '" . $this->db->idate(dol_now() - $delay) . "'";
        $sql .= " AND a.extraparams LIKE '%" . $this->db->escape($this->db->escapeforlike($caller)) . "%'";
        $sql .= ' ORDER BY a.id DESC';
        $sql .= $this->db->plimit(1);

        return $this->fetchId($sql);
    }

    /**
     * Get the name an event is labelled with
     *
     * @param  int    $socId     Third party, 0 when unknown
     * @param  int    $contactId Contact, 0 when unknown
     * @return string            Name of the contact, of the third party otherwise, empty when both are unknown
     */
    protected function getCallerName(int $socId, int $contactId): string
    {
        $sql = '';
        if ($contactId > 0) {
            $sql = 'SELECT sp.lastname, sp.firstname FROM ' . MAIN_DB_PREFIX . 'socpeople AS sp WHERE sp.rowid = ' . $contactId;
        } elseif ($socId > 0) {
            $sql = "SELECT s.nom AS lastname, '' AS firstname FROM " . MAIN_DB_PREFIX . 'societe AS s WHERE s.rowid = ' . $socId;
        }
        if ($sql === '') {
            return '';
        }

        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;

        return $obj ? trim($obj->firstname . ' ' . $obj->lastname) : '';
    }

    /**
     * Keep what a telephone number is made of: the number comes from outside, and ends up in the agenda and in the window
     *
     * @param  string $number Number as received
     * @return string         Number, empty for a hidden one
     */
    protected function cleanNumber(string $number): string
    {
        return (string) preg_replace('/[^0-9+*#]/', '', $number);
    }

    /**
     * Get the first column of the first row of a query
     *
     * @param  string $sql SQL query
     * @return int         Id, 0 when there is none or on error
     */
    protected function fetchId(string $sql): int
    {
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_ERR);
            return 0;
        }
        $row = $this->db->fetch_row($resql);
        $this->db->free($resql);

        return $row ? (int) $row[0] : 0;
    }
}
