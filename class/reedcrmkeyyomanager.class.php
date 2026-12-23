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
 * \file    class/reedcrmkeyyomanager.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmKeyyoManager
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_features.lib.php';
require_once __DIR__ . '/reedcrmmissedcalllist.class.php';
require_once __DIR__ . '/reedcrmphonecall.class.php';

/**
 * Class for ReedcrmKeyyoManager
 *
 * Reads the call records of the Keyyo Manager, with a read only access. Keyyo notifies nothing when a switchboard rings a
 * phone which is not one of its lines, a mobile most of the time, nor when a line forwards a call there: the call looks
 * missed whereas somebody answered it. The records of the switchboard, and the ones of the line, tell it, a few minutes
 * after the end of the call.
 *
 * The documentation of Keyyo: https://api.keyyo.com/developers/docs/api/manager/rest
 */
class ReedcrmKeyyoManager
{
    /**
     * @var string Constants: application created on the developer site of Keyyo. Dolibarr encrypts the secret and the tokens, by their name
     */
    public const PARAM_CLIENT_ID     = 'REEDCRM_KEYYO_CLIENT_ID';
    public const PARAM_CLIENT_SECRET = 'REEDCRM_KEYYO_CLIENT_SECRET';

    /**
     * @var string Constants: token renewing the access, then access token with its end, as JSON
     */
    public const PARAM_REFRESH_TOKEN = 'REEDCRM_KEYYO_REFRESH_SECURITY_TOKEN';
    public const PARAM_ACCESS_TOKEN  = 'REEDCRM_KEYYO_ACCESS_SECURITY_TOKEN';

    /**
     * @var string Constant: timestamp of the last reading that went well
     */
    public const PARAM_LAST_READ = 'REEDCRM_KEYYO_LAST_READ';

    /**
     * @var string The only access asked for, and accepted
     */
    public const SCOPE = 'full_access_read_only';

    /**
     * @var string Addresses of Keyyo
     */
    public const AUTHORIZE_URL = 'https://ssl.keyyo.com/oauth2/authorize.php';
    public const TOKEN_URL     = 'https://api.keyyo.com/oauth2/token.php';
    public const API_URL       = 'https://api.keyyo.com/manager/1.0';

    /**
     * @var string Types of the services ringing several phones, then of the lines
     */
    public const SWITCHBOARD_TYPE = 'ACDService';
    public const LINE_TYPE        = 'UCaaSVoIPAccount';

    /**
     * @var int Records asked for at once, then read at most for a switchboard
     */
    public const PAGE_SIZE   = 100;
    public const MAX_RECORDS = 5000;

    /**
     * @var int Days read back at most, then seconds read again each time: a record only comes once its call is over
     */
    public const PERIOD_DAYS = 30;
    public const READ_AGAIN  = 86400;

    /**
     * @var int Seconds without any reading after which the page of the settings warns
     */
    public const LATE_DELAY = 7200;

    /**
     * @var int Seconds to connect, then to get the whole answer
     */
    public const CONNECT_TIMEOUT  = 5;
    public const RESPONSE_TIMEOUT = 20;

    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var string Last error, translated
     */
    public string $error = '';

    /**
     * @var string Outcome of the scheduled job
     */
    public string $output = '';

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
     * Tell if the application of Keyyo is set
     *
     * @return bool
     */
    public static function isConfigured(): bool
    {
        return getDolGlobalString(self::PARAM_CLIENT_ID) !== '' && getDolGlobalString(self::PARAM_CLIENT_SECRET) !== '';
    }

    /**
     * Tell if somebody gave access to the records
     *
     * @return bool
     */
    public static function isConnected(): bool
    {
        return self::isConfigured() && getDolGlobalString(self::PARAM_REFRESH_TOKEN) !== '';
    }

    /**
     * Tell if the records have not been read for too long: the access is over, or the scheduled jobs do not run
     *
     * @return bool
     */
    public static function isLate(): bool
    {
        return self::isConnected() && getDolGlobalInt(self::PARAM_LAST_READ) < dol_now() - self::LATE_DELAY;
    }

    /**
     * Get the address Keyyo sends the administrator back to, to type in the application of Keyyo
     *
     * @return string URL
     */
    public static function getRedirectUrl(): string
    {
        return dol_buildpath('/reedcrm/admin/call_notifications.php', 2);
    }

    /**
     * Get the page of Keyyo where the access is given
     *
     * @param  string $state Random value Keyyo sends back: an answer without it is not to our request
     * @return string        URL
     */
    public static function getAuthorizeUrl(string $state): string
    {
        return self::AUTHORIZE_URL . '?' . http_build_query([
            'client_id'     => getDolGlobalString(self::PARAM_CLIENT_ID),
            'response_type' => 'code',
            'state'         => $state,
            'scopes'        => self::SCOPE,
            'redirect_uri'  => self::getRedirectUrl()
        ]);
    }

    /**
     * Keep the access just given
     *
     * @param  string $code  Code sent back by Keyyo, used once
     * @param  string $state Random value of the request
     * @return bool          False on error
     */
    public function connect(string $code, string $state): bool
    {
        return $this->requestToken(['grant_type' => 'authorization_code', 'code' => $code, 'state' => $state]);
    }

    /**
     * Forget the access
     *
     * @param  bool $application True to forget the application as well
     * @return void
     */
    public function disconnect(bool $application = false): void
    {
        global $conf;

        $params = [self::PARAM_REFRESH_TOKEN, self::PARAM_ACCESS_TOKEN, self::PARAM_LAST_READ];
        if ($application) {
            array_push($params, self::PARAM_CLIENT_ID, self::PARAM_CLIENT_SECRET);
        }
        foreach ($params as $param) {
            dolibarr_del_const($this->db, $param, $conf->entity);
        }
    }

    /**
     * Job: count the calls answered on a phone Keyyo notifies nothing of
     *
     * @return int 0 if OK, < 0 if KO
     */
    public function readCallRecords(): int
    {
        global $langs;

        $this->output = reedcrm_feature_job_skipped('telephony');
        if ($this->output !== '') {
            return 0;
        }

        $langs->load('reedcrm@reedcrm');

        if (!self::isConnected()) {
            $this->output = $langs->transnoentities('KeyyoManagerNotConnected');
            return 0;
        }

        $recorded     = $this->sync();
        $this->output = $recorded < 0 ? $this->error : $langs->transnoentities('KeyyoManagerCallsRecorded', $recorded);

        return $recorded < 0 ? -1 : 0;
    }

    /**
     * Read the records of the switchboards and of the lines, and record the calls answered outside Keyyo
     *
     * @return int Number of calls recorded, < 0 on error
     */
    public function sync(): int
    {
        global $conf;

        $this->error = '';

        // The statistics start at the first call notified: older records would add calls answered, and none missed
        $phoneCall = new ReedcrmPhoneCall($this->db);
        $firstCall = $phoneCall->getFirstCallDate();
        $now       = dol_now();
        $lastRead  = getDolGlobalInt(self::PARAM_LAST_READ);
        $from      = max($firstCall, (int) dol_time_plus_duree($now, -self::PERIOD_DAYS, 'd'), $lastRead - self::READ_AGAIN);

        $lines    = $phoneCall->getLines();
        // A number used as a key is an integer: compared with the text of Keyyo, it would never be found
        $services = $firstCall > 0 ? $this->fetchServices(array_map('strval', array_keys($lines))) : [];
        if ($services === null) {
            return -1;
        }

        $recorded = 0;
        $numbers  = [];
        foreach ($services as $service => $isLine) {
            $records = $this->fetchRecords($service, $from);
            if ($records === null) {
                return -1;
            }
            foreach ($records as $record) {
                // Our lines notify their own calls
                if ((int) ($record['start_time'] ?? 0) < $from || isset($lines[ReedcrmPhoneCall::normalizeNumber((string) ($record['callee_raw'] ?? ''))])) {
                    continue;
                }
                $callId = $phoneCall->recordExternalAnswer($record, $isLine);
                if ($callId < 0) {
                    $this->error = $phoneCall->error;
                    return -1;
                }
                if ($callId > 0) {
                    $recorded++;
                    $numbers[] = $phoneCall->getOtherNumber($callId);
                }
            }
        }

        // The callers answered leave the call list of the missed calls. A failure is caught up when the list is displayed
        $numbers = array_filter(array_unique($numbers));
        if (!empty($numbers)) {
            $missedCallList = new ReedcrmMissedCallList($this->db);
            $missedCallList->sync(array_values($numbers));
        }

        dolibarr_set_const($this->db, self::PARAM_LAST_READ, $now, 'integer', 0, '', $conf->entity);

        return $recorded;
    }

    /**
     * Get the switchboards of the account, and the lines it shares with ReedCRM: the other lines are none of our business
     *
     * @param  string[]          $lineNumbers Numbers of the lines known by ReedCRM
     * @return array<string,bool>|null        Identifier mapped to true for a line, false for a switchboard, null on error
     */
    protected function fetchServices(array $lineNumbers): ?array
    {
        $answer = $this->get('/services');
        if ($answer === null) {
            return null;
        }

        $services = [];
        foreach ($this->getItems($answer) as $service) {
            $type = $service['_resource_type'] ?? '';
            $id   = (string) ($service['csi'] ?? basename((string) parse_url((string) ($service['_links']['self']['href'] ?? ''), PHP_URL_PATH)));
            if (!preg_match('/^\w+$/', $id)) {
                continue;
            }
            if ($type === self::SWITCHBOARD_TYPE) {
                $services[$id] = false;
            } elseif ($type === self::LINE_TYPE && in_array(ReedcrmPhoneCall::normalizeNumber($id), $lineNumbers, true)) {
                $services[$id] = true;
            }
        }

        return $services;
    }

    /**
     * Get the calls a switchboard or a line made: to the phones the switchboard rings, to the phone the line forwards to,
     * or simply dialed from the line
     *
     * @param  string     $service Identifier of the switchboard or of the line
     * @param  int        $from    Timestamp of the first call
     * @return array[]|null        Records, null on error
     */
    protected function fetchRecords(string $service, int $from): ?array
    {
        $records = [];
        $seen    = [];

        // Read from the day before: the dates of Keyyo are the ones of its time zone
        $filters = ['date_start' => dol_print_date($from - 86400, '%Y-%m-%d', 'gmt'), 'limit' => self::PAGE_SIZE];
        while (count($records) < self::MAX_RECORDS) {
            $filters['offset'] = count($records);

            $answer = $this->get('/services/' . $service . '/outgoing_call_detail/?' . http_build_query(['filters' => $filters]));
            if ($answer === null) {
                return null;
            }

            $new = 0;
            foreach ($this->getItems($answer) as $record) {
                $key = ($record['call_id'] ?? '') . '|' . ($record['callee_raw'] ?? '') . '|' . ($record['unit'] ?? '');
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $records[]  = $record;
                    $new++;
                }
            }
            // The last page is empty, or the first one again should the offset not be read
            if ($new == 0) {
                break;
            }
        }

        return $records;
    }

    /**
     * Get the items of an answer of the Manager, gathered by type
     *
     * @param  array   $answer Answer
     * @return array[]         Items
     */
    protected function getItems(array $answer): array
    {
        $items = [];
        foreach (is_array($answer['_embedded'] ?? null) ? $answer['_embedded'] : [] as $group) {
            $items = array_merge($items, array_filter(is_array($group) ? array_values($group) : [], 'is_array'));
        }

        return $items;
    }

    /**
     * Read the Manager. There is no other method: nothing is ever written there
     *
     * @param  string     $path Path, with its parameters
     * @return array|null       Answer, null on error
     */
    protected function get(string $path): ?array
    {
        $accessToken = $this->getAccessToken();
        if ($accessToken === '') {
            return null;
        }

        return $this->request(self::API_URL . $path, 'GET', '', ['Accept: application/json', 'Authorization: Bearer ' . $accessToken]);
    }

    /**
     * Get an access token, a new one once the last one is over
     *
     * @return string Token, empty on error
     */
    protected function getAccessToken(): string
    {
        $access = json_decode(getDolGlobalString(self::PARAM_ACCESS_TOKEN), true);
        if (!is_array($access) || empty($access['token']) || ($access['end'] ?? 0) <= dol_now()) {
            if (!$this->requestToken(['grant_type' => 'refresh_token', 'refresh_token' => getDolGlobalString(self::PARAM_REFRESH_TOKEN)])) {
                return '';
            }
            $access = json_decode(getDolGlobalString(self::PARAM_ACCESS_TOKEN), true);
        }

        return (string) ($access['token'] ?? '');
    }

    /**
     * Ask Keyyo for tokens, and keep them
     *
     * @param  array<string,string> $fields Fields of the request
     * @return bool                         False on error
     */
    protected function requestToken(array $fields): bool
    {
        global $conf, $langs;

        $answer = $this->request(self::TOKEN_URL, 'POST', http_build_query($fields + [
            'client_id'     => getDolGlobalString(self::PARAM_CLIENT_ID),
            'client_secret' => getDolGlobalString(self::PARAM_CLIENT_SECRET),
            'redirect_uri'  => self::getRedirectUrl()
        ]), ['Accept: application/json']);
        if ($answer === null) {
            return false;
        }

        // An access able to change the telephony is not kept. Renewing one may not tell its scope, the one it was given with
        $isNew        = $fields['grant_type'] == 'authorization_code';
        $scopes       = preg_split('/[\s,]+/', (string) ($answer['scope'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $accessToken  = (string) ($answer['access_token'] ?? '');
        $refreshToken = (string) ($answer['refresh_token'] ?? '');
        if ($scopes !== [self::SCOPE] && ($isNew || !empty($scopes))) {
            $this->error = $langs->transnoentities('KeyyoManagerScopeRefused', dol_string_nohtmltag(implode(', ', $scopes)), self::SCOPE);
            return false;
        }
        if ($accessToken === '' || ($isNew && $refreshToken === '')) {
            $this->error = $langs->transnoentities('KeyyoManagerBadAnswer', 200);
            return false;
        }

        $access = ['token' => $accessToken, 'end' => dol_now() + max(60, (int) ($answer['expires_in'] ?? 3600)) - 60];
        $saved  = dolibarr_set_const($this->db, self::PARAM_ACCESS_TOKEN, (string) json_encode($access), 'chaine', 0, '', $conf->entity);
        if ($saved > 0 && $refreshToken !== '') {
            $saved = dolibarr_set_const($this->db, self::PARAM_REFRESH_TOKEN, $refreshToken, 'chaine', 0, '', $conf->entity);
        }
        if ($saved <= 0) {
            $this->error = $this->db->lasterror();
            return false;
        }

        return true;
    }

    /**
     * Send a request to Keyyo
     *
     * @param  string     $url     URL, without any secret: it ends up in the log
     * @param  string     $method  GET or POST
     * @param  string     $body    Body of a POST
     * @param  string[]   $headers Headers
     * @return array|null          Answer, null on error
     */
    protected function request(string $url, string $method, string $body, array $headers): ?array
    {
        global $langs;

        // No redirection is followed, and the certificate is always checked: the secret and the tokens are for Keyyo only.
        // Dolibarr logs the headers sent as soon as cURL keeps them, and one of them is the access token
        $options  = [CURLINFO_HEADER_OUT => false];
        $response = getURLContent($url, $method, $body, 0, $headers, ['https'], 0, 1, self::CONNECT_TIMEOUT, self::RESPONSE_TIMEOUT, $options);
        $status   = (int) ($response['http_code'] ?? 0);
        $answer   = json_decode((string) ($response['content'] ?? ''), true);

        if (!empty($response['curl_error_no'])) {
            $this->error = $langs->transnoentities('KeyyoManagerUnreachable', (string) $response['curl_error_msg']);
        } elseif (in_array($status, [400, 401, 403], true) || (is_array($answer) && !empty($answer['error']))) {
            $reason      = is_array($answer) ? (string) ($answer['error_description'] ?? $answer['error'] ?? '') : '';
            $this->error = $langs->transnoentities('KeyyoManagerRefused', dol_trunc(dol_string_nohtmltag($reason !== '' ? $reason : (string) $status), 128));
        } elseif ($status != 200 || !is_array($answer)) {
            $this->error = $langs->transnoentities('KeyyoManagerBadAnswer', $status);
        } else {
            return $answer;
        }
        dol_syslog(__METHOD__ . ' ' . $this->error, LOG_WARNING);

        return null;
    }
}
