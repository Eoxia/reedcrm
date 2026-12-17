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
 * \file    class/reedcrmremotecaller.class.php
 * \ingroup reedcrm
 * \brief   Ask another Dolibarr whom a telephone number belongs to
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';

// Load ReedCRM libraries
require_once __DIR__ . '/reedcrmphonecall.class.php';

/**
 * Class to name the callers known by another Dolibarr only
 *
 * The other Dolibarr answers through the API of ReedCRM, with the rights of the user of the key. The names are shown and
 * kept for a few minutes in the session, never written in the database.
 */
class ReedcrmRemoteCaller
{
    /**
     * @var string Constant: address of the other Dolibarr
     */
    public const PARAM_URL = 'REEDCRM_REMOTE_CALLER_URL';

    /**
     * @var string Constant: API key of a user of the other Dolibarr, its name makes Dolibarr encrypt it
     */
    public const PARAM_API_KEY = 'REEDCRM_REMOTE_CALLER_API_KEY';

    /**
     * @var string Route of the API of ReedCRM, see ReedCRM::identifyCallers()
     */
    public const ROUTE = '/api/index.php/reedcrm/callers';

    /**
     * @var int Numbers of one request at most
     */
    public const MAX_NUMBERS = 50;

    /**
     * @var int Seconds to connect, then to get the whole answer: the page waits for it
     */
    public const CONNECT_TIMEOUT  = 2;
    public const RESPONSE_TIMEOUT = 5;

    /**
     * @var int Seconds an answer is kept, then seconds without asking again after a failure
     */
    public const ANSWER_LIFETIME  = 600;
    public const FAILURE_LIFETIME = 300;

    /**
     * @var string Key of the answers in the session
     */
    protected const SESSION_KEY = 'reedcrm_remote_callers';

    /**
     * @var string Address of the other Dolibarr, without final slash
     */
    protected string $url;

    /**
     * @var string API key
     */
    protected string $apiKey;

    /**
     * @var string Why the last request failed, translated
     */
    public string $error = '';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->url    = self::cleanUrl(getDolGlobalString(self::PARAM_URL));
        $this->apiKey = getDolGlobalString(self::PARAM_API_KEY);
    }

    /**
     * Get the address of a Dolibarr as it is stored
     *
     * @param  string $url Address typed by hand
     * @return string      Address without final slash, empty if it cannot be used: the key is never sent in clear text in production
     */
    public static function cleanUrl(string $url): string
    {
        global $dolibarr_main_prod;

        $url     = rtrim(trim($url), '/');
        $parts   = parse_url($url);
        $schemes = empty($dolibarr_main_prod) ? ['https', 'http'] : ['https'];
        if (empty($parts['host']) || !in_array($parts['scheme'] ?? '', $schemes) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return '';
        }

        return $url;
    }

    /**
     * Tell if another Dolibarr can be asked
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->url !== '' && $this->apiKey !== '';
    }

    /**
     * Get the name of the other Dolibarr, for the user
     *
     * @return string Host
     */
    public function getName(): string
    {
        return (string) preg_replace('/^www\./', '', (string) parse_url($this->url, PHP_URL_HOST));
    }

    /**
     * Forget the answers kept in the session, and the pause following a failure
     *
     * @return void
     */
    public static function forgetAnswers(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }

    /**
     * Find whom these numbers belong to in the other Dolibarr
     *
     * The answers are kept in the session: the page is opened all day long. After a failure nothing is asked for a while,
     * the page must not wait each time for a Dolibarr which is down.
     *
     * @param  string[]                   $numbers Numbers in international format
     * @return array<int|string,stdClass>          Known ones only, keyed by number: label, url
     */
    public function find(array $numbers): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        // Another address or another key: the answers kept are no longer the right ones
        $source = dol_hash($this->url . ' ' . $this->apiKey, 'sha256');
        $cache  = $_SESSION[self::SESSION_KEY] ?? [];
        if (!is_array($cache) || ($cache['source'] ?? '') !== $source) {
            $cache = ['source' => $source, 'failure' => 0, 'answers' => []];
        }

        $now              = dol_now();
        $cache['answers'] = array_filter($cache['answers'], function (array $answer) use ($now): bool {
            return $answer['date'] > $now - self::ANSWER_LIFETIME;
        });

        $unknown = [];
        foreach ($numbers as $number) {
            if (strlen($number) >= ReedcrmPhoneCall::MATCH_DIGITS && !isset($cache['answers'][$number])) {
                $unknown[$number] = (string) $number;
            }
        }
        if (!empty($unknown) && $cache['failure'] <= $now - self::FAILURE_LIFETIME) {
            foreach (array_chunk(array_values($unknown), self::MAX_NUMBERS) as $chunk) {
                $callers = $this->ask($chunk);
                if ($callers === null) {
                    $cache['failure'] = $now;
                    break;
                }
                foreach ($chunk as $number) {
                    $cache['answers'][$number] = ['date' => $now, 'caller' => $callers[$number] ?? null];
                }
            }
        }

        $_SESSION[self::SESSION_KEY] = $cache;

        $found = [];
        foreach ($numbers as $number) {
            if (!empty($cache['answers'][$number]['caller'])) {
                $found[$number] = (object) $cache['answers'][$number]['caller'];
            }
        }

        return $found;
    }

    /**
     * Ask the other Dolibarr, without any number kept
     *
     * @param  string[]                                          $numbers Numbers in international format, none to test the settings
     * @return array<int|string,array{label:string,url:string}>|null      Known callers keyed by number, null on failure (see $error)
     */
    public function ask(array $numbers): ?array
    {
        global $dolibarr_main_prod, $langs;

        $this->error = '';
        if (!$this->isEnabled()) {
            $this->error = $langs->transnoentities('RemoteCallerNotConfigured');
            return null;
        }

        // The numbers are in the body and the key in a header: an address ends up in the logs. No redirection is followed,
        // the key is for this address only. A Dolibarr of the same network is allowed: an administrator typed the address
        $headers  = ['Content-Type: application/json', 'Accept: application/json', 'DOLAPIKEY: ' . $this->apiKey];
        $schemes  = empty($dolibarr_main_prod) ? ['https', 'http'] : ['https'];
        $response = getURLContent($this->url . self::ROUTE, 'POSTALREADYFORMATED', (string) json_encode(['numbers' => array_values($numbers)]), 0, $headers, $schemes, 2, -1, self::CONNECT_TIMEOUT, self::RESPONSE_TIMEOUT);

        $status = (int) ($response['http_code'] ?? 0);
        $answer = json_decode((string) ($response['content'] ?? ''), true);
        if (!empty($response['curl_error_no']) || $status != 200 || !is_array($answer) || !isset($answer['callers']) || !is_array($answer['callers'])) {
            if (!empty($response['curl_error_no'])) {
                $this->error = $langs->transnoentities('RemoteCallerUnreachable', (string) $response['curl_error_msg']);
            } elseif ($status == 401) {
                $this->error = $langs->transnoentities('RemoteCallerKeyRefused', $this->getName());
            } elseif ($status == 403) {
                $this->error = $langs->transnoentities('RemoteCallerRightMissing', $this->getName());
            } else {
                $this->error = $langs->transnoentities('RemoteCallerBadAnswer', $status);
            }
            dol_syslog(__METHOD__ . ' ' . $this->error, LOG_WARNING);
            return null;
        }

        $callers = [];
        foreach ($answer['callers'] as $caller) {
            $number = is_array($caller) ? (string) ($caller['number'] ?? '') : '';
            if (in_array($number, $numbers, true)) {
                $card = $this->getCard($caller);
                if ($card !== null) {
                    $callers[$number] = $card;
                }
            }
        }

        return $callers;
    }

    /**
     * Get what is shown of a caller
     *
     * The link is built here from the id: an address given by the other Dolibarr is never followed.
     *
     * @param  array<string,mixed>                $caller Caller answered by the other Dolibarr
     * @return array{label:string,url:string}|null        Null if nothing can be shown
     */
    protected function getCard(array $caller): ?array
    {
        $pages = ['thirdparty' => '/societe/card.php?socid=', 'contact' => '/contact/card.php?id=', 'opportunity' => '/projet/card.php?id='];
        $type  = (string) ($caller['type'] ?? '');
        $id    = (int) ($caller['id'] ?? 0);
        $label = dol_trunc(dol_string_nohtmltag((string) ($caller['label'] ?? '')), 128);
        if (!isset($pages[$type]) || $id <= 0 || $label === '') {
            return null;
        }

        return ['label' => $label, 'url' => $this->url . $pages[$type] . $id];
    }
}
