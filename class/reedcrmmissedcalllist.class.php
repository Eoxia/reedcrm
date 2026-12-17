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
 * \file    class/reedcrmmissedcalllist.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmMissedCallList
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

// Load ReedCRM libraries
require_once __DIR__ . '/calllist.class.php';
require_once __DIR__ . '/calllistline.class.php';
require_once __DIR__ . '/reedcrmphonecall.class.php';
require_once __DIR__ . '/reedcrmtelephonydashboard.class.php';

/**
 * Class for ReedcrmMissedCallList
 *
 * Keeps the missed calls in a call list, one line per caller, known or not. A caller is to call by the very rule of the
 * telephony dashboard: the line is added when the call is missed, and reads "called" once the caller was reached or an
 * event answering the call is done.
 *
 * The line is about the call itself (element type phone_call, element id the row of the call), so a bare number has one
 * too. Moved to the list of a colleague, it is still kept up to date there.
 */
class ReedcrmMissedCallList
{
    /**
     * @var string Constant holding the id of the call list: not set, the list is created at the first missed call
     */
    public const PARAM = 'REEDCRM_MISSED_CALL_LIST';

    /**
     * @var int Value of the constant when the missed calls go to no call list
     */
    public const NO_LIST = -1;

    /**
     * @var string Element type of the lines about a missed call
     */
    public const ELEMENT_TYPE = 'phone_call';

    /**
     * @var int Number of days of calls read: the line of an older missed call is left to the users
     */
    public const PERIOD_DAYS = 30;

    /**
     * @var int Number of days a caller reached stays in the list, which would grow forever otherwise
     */
    public const CALLED_DAYS = 7;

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
     * Get the call list the missed calls go to
     *
     * @return int Id of a list still in use, 0 when there is none yet or none anymore
     */
    public function getListId(): int
    {
        global $conf;

        // Read in the database: the list may have been created by a notification processed at the same time
        $listId   = (int) dolibarr_get_const($this->db, self::PARAM, $conf->entity);
        $callList = new CallList($this->db);
        if ($listId <= 0 || $callList->fetch($listId) <= 0 || !in_array((int) $callList->status, [CallList::STATUS_DRAFT, CallList::STATUS_ACTIVE], true)) {
            return 0;
        }

        return $listId;
    }

    /**
     * Bring the line of the caller of a call up to date
     *
     * @param  int $callId Row id of the call
     * @return int         Number of lines written, < 0 on error
     */
    public function syncCall(int $callId): int
    {
        $phoneCall = new ReedcrmPhoneCall($this->db);
        $number    = $phoneCall->getOtherNumber($callId);

        // A hidden number cannot be called back
        return $number === '' ? 0 : $this->sync([$number]);
    }

    /**
     * Bring the lines up to date before a call list is displayed
     *
     * The notifications add the missed calls, but an event closed in the agenda tells nothing to the list.
     *
     * @param  int $callListId Call list about to be displayed
     * @return int             Number of lines written, < 0 on error
     */
    public function syncList(int $callListId): int
    {
        $sql  = 'SELECT COUNT(rowid) AS nb FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line';
        $sql .= ' WHERE fk_call_list = ' . $callListId . " AND element_type = '" . self::ELEMENT_TYPE . "'";
        $sql .= ' AND status <> ' . CallListLine::STATUS_DELETED;

        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;

        return ($obj && $obj->nb > 0) || $callListId === getDolGlobalInt(self::PARAM) ? $this->sync() : 0;
    }

    /**
     * Bring the lines up to date: add the callers to call back, tell the ones reached since
     *
     * @param  string[] $numbers Numbers of the callers, in international format, all of them when empty
     * @return int               Number of lines written, < 0 on error
     */
    public function sync(array $numbers = []): int
    {
        global $conf;

        $this->error = '';
        $this->db->begin();

        // A call rings several lines, each notifies its end at the same second: one at a time, or the caller would get as
        // many lines. Any row does, the first telephone line exists as soon as a call is recorded
        $sql   = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_line WHERE entity = ' . ((int) $conf->entity);
        $sql  .= ' ORDER BY rowid' . $this->db->plimit(1) . ' FOR UPDATE';
        $resql = $this->db->query($sql);
        if (!$resql) {
            return $this->fail($this->db->lasterror());
        }
        if ($this->db->num_rows($resql) == 0) {
            $this->db->commit();
            return 0;
        }

        $from      = (int) dol_time_plus_duree(dol_now(), -self::PERIOD_DAYS, 'd');
        $dashboard = new ReedcrmTelephonyDashboard($this->db);
        $outcome   = $dashboard->getMissedCallsOutcome($from, $numbers);
        $lines     = $this->fetchLines($from, $numbers);
        if ($lines === null) {
            return $this->fail($this->error);
        }

        $written = 0;
        foreach ($outcome['callers'] as $caller) {
            $result = $this->listCaller($caller, $lines[$caller->number] ?? []);
            if ($result < 0) {
                return $this->fail($this->error);
            }
            $written += $result;
        }

        $called = [];
        $taken  = [];
        foreach ($lines as $number => $callerLines) {
            if (isset($outcome['callers'][$number])) {
                continue;
            }
            foreach ($callerLines as $line) {
                // "No answer" and "to call back" were chosen by a user, who knows more than the telephone
                if ($line->status !== CallListLine::STATUS_TO_CALL) {
                    continue;
                }
                $state = $outcome['states'][$line->element_id] ?? '';
                if ($state === 'missed') {
                    $called[] = $line->id;
                } elseif ($state === 'answered') {
                    // The switchboard rings again every twenty seconds: somebody picked up in the end, nothing was missed
                    $taken[] = $line->id;
                }
            }
        }

        $expired  = " AND element_type = '" . self::ELEMENT_TYPE . "' AND status = " . CallListLine::STATUS_CALLED;
        $expired .= " AND tms < '" . $this->db->idate(dol_time_plus_duree(dol_now(), -self::CALLED_DAYS, 'd')) . "'";

        $updates = [$this->setStatus(CallListLine::STATUS_DELETED, $expired)];
        if (!empty($called)) {
            $updates[] = $this->setStatus(CallListLine::STATUS_CALLED, ' AND rowid IN (' . implode(',', $called) . ')');
        }
        if (!empty($taken)) {
            $updates[] = $this->setStatus(CallListLine::STATUS_DELETED, ' AND rowid IN (' . implode(',', $taken) . ')');
        }
        if (min($updates) < 0) {
            return $this->fail($this->error);
        }

        $this->db->commit();

        return $written + array_sum($updates);
    }

    /**
     * Put a caller to call back in the list: its line is kept, however many times it calls
     *
     * @param  stdClass   $caller Caller of ReedcrmTelephonyDashboard::getMissedCallsOutcome()
     * @param  stdClass[] $lines  Lines already about this caller
     * @return int                Number of lines written, < 0 on error
     */
    protected function listCaller(stdClass $caller, array $lines): int
    {
        $written = 0;
        $listed  = false;
        foreach ($lines as $line) {
            if ($line->date_start >= $caller->last) {
                // Already about this call. Taken off the list, it only comes back with the next missed call
                $listed = true;
            } elseif ($line->status !== CallListLine::STATUS_DELETED) {
                $result = $this->setStatus(CallListLine::STATUS_TO_CALL, ' AND rowid = ' . $line->id, $caller->id);
                if ($result < 0) {
                    return -1;
                }
                $written += $result;
                $listed   = true;
            }
        }
        if ($listed) {
            return $written;
        }

        $author = $this->getAuthor();
        $listId = $this->getOrCreateList($author);
        if ($listId <= 0) {
            return $listId;
        }

        $line               = new CallListLine($this->db);
        $line->fk_call_list = $listId;
        $line->element_type = self::ELEMENT_TYPE;
        $line->element_id   = $caller->id;
        $line->fk_contact   = $caller->fk_contact;
        $line->status       = CallListLine::STATUS_TO_CALL;
        if ($line->create($author) <= 0) {
            $this->error = $line->error ?: implode(', ', $line->errors);
            return -1;
        }

        return 1;
    }

    /**
     * Get the call list the missed calls go to, created at the first one
     *
     * @param  User $author User creating the list
     * @return int          Id of the list, 0 when the missed calls go to no list, < 0 on error
     */
    protected function getOrCreateList(User $author): int
    {
        global $conf, $langs, $mysoc, $user;

        if ((int) dolibarr_get_const($this->db, self::PARAM, $conf->entity) !== 0) {
            return $this->getListId();
        }

        // Keyyo tells no language: the one of the author, else of the country of the company
        $listLangs = $langs;
        if ($user->id <= 0) {
            $listLangs = new Translate('', $conf);
            $listLangs->setDefaultLang($author->lang ?: (getLanguageCodeFromCountryCode($mysoc->country_code) ?: 'auto'));
        }
        $listLangs->load('reedcrm@reedcrm');

        // Assigned to nobody: it is the list of everybody who reads all the call lists
        $callList         = new CallList($this->db);
        $callList->label  = $listLangs->transnoentitiesnoconv('MissedCallList');
        $callList->status = CallList::STATUS_DRAFT;
        $callList->entity = $conf->entity;
        if ($callList->create($author) <= 0 || $callList->validate($author) < 0) {
            $this->error = $callList->error ?: implode(', ', $callList->errors);
            return -1;
        }

        if (dolibarr_set_const($this->db, self::PARAM, $callList->id, 'integer', 0, '', $conf->entity) < 0) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        return (int) $callList->id;
    }

    /**
     * Get the user the list and its lines are created by: nobody is logged in when Keyyo notifies a call
     *
     * @return User The user of the page, else the first administrator
     */
    protected function getAuthor(): User
    {
        global $conf, $user;

        if ($user->id > 0) {
            return $user;
        }

        $sql  = 'SELECT MIN(rowid) AS id FROM ' . MAIN_DB_PREFIX . 'user WHERE admin = 1 AND statut = 1';
        $sql .= ' AND entity IN (0, ' . ((int) $conf->entity) . ')';

        $author = new User($this->db);
        $resql  = $this->db->query($sql);
        $obj    = $resql ? $this->db->fetch_object($resql) : null;
        if ($obj && $obj->id > 0) {
            $author->fetch((int) $obj->id);
        }

        return $author;
    }

    /**
     * Get the lines about the calls of these callers, whatever the list they are in now, the ones taken off included
     *
     * @param  int      $from    Timestamp of the first call
     * @param  string[] $numbers Numbers of the callers, all of them when empty
     * @return array<int|string,stdClass[]>|null Lines of each number: id, status, element_id, date_start, null on error
     */
    protected function fetchLines(int $from, array $numbers): ?array
    {
        global $conf;

        $sql  = 'SELECT l.rowid, l.status, l.element_id, c.other_number, c.date_start';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line AS l';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_call_list AS cl ON cl.rowid = l.fk_call_list';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c ON c.rowid = l.element_id';
        $sql .= " WHERE l.element_type = '" . self::ELEMENT_TYPE . "' AND c.entity = " . ((int) $conf->entity);
        // The lines of a list deleted or archived as a whole are out of reach: their callers go to the new one
        $sql .= ' AND cl.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')';
        $sql .= " AND c.date_start >= '" . $this->db->idate($from) . "'";
        if (!empty($numbers)) {
            $sql .= " AND c.other_number IN ('" . implode("', '", array_map([$this->db, 'escape'], $numbers)) . "')";
        }
        $sql .= ' ORDER BY l.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return null;
        }

        $lines = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $lines[$obj->other_number][] = (object) [
                'id'         => (int) $obj->rowid,
                'status'     => (int) $obj->status,
                'element_id' => (int) $obj->element_id,
                'date_start' => (int) $this->db->jdate($obj->date_start)
            ];
        }
        $this->db->free($resql);

        return $lines;
    }

    /**
     * Set the status of lines
     *
     * @param  int    $status Status
     * @param  string $where  Condition on the lines, starting with AND
     * @param  int    $callId Call the lines are now about, 0 to keep theirs
     * @return int            Number of lines written, < 0 on error
     */
    protected function setStatus(int $status, string $where, int $callId = 0): int
    {
        global $conf;

        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line SET status = ' . $status;
        $sql .= $callId > 0 ? ', element_id = ' . $callId : '';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . $where;

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        return (int) $this->db->affected_rows($resql);
    }

    /**
     * Give up: the lines stay as they were, the next call or the next display of the list tries again
     *
     * @param  string $error Error
     * @return int           Always -1
     */
    protected function fail(string $error): int
    {
        $this->db->rollback();
        $this->error = $error;
        dol_syslog(__METHOD__ . ' ' . $error, LOG_ERR);

        return -1;
    }
}
