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
 * \file    class/reedcrmtodocron.class.php
 * \ingroup reedcrm
 * \brief   Cron jobs feeding the relaunch backlogs of the todo board
 */

// dol_time_plus_duree() is not loaded by default, the cron runner would fatal on it
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../lib/reedcrm_todo.lib.php';

/**
 * Class raising the relaunch events of the todo board.
 *
 * A proposal still waiting for its answer, and an invoice still waiting for its payment,
 * both become an event to do once the delay of the configuration has passed. The event is
 * marked done as soon as its object stops waiting, see reedcrmTodoCloseSettledRelaunches(),
 * or as soon as somebody modifies it or sends it by email, see reedcrmTodoCloseModifiedObjectRelaunches().
 */
class ReedcrmTodoCron
{
    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var string Last output from end job execution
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
     * Job: raise an event for every proposal validated for more than the configured delay
     * and still waiting for its answer (neither signed nor refused).
     *
     * @return int 0 if OK, < 0 if KO
     */
    public function createProposalRelaunchEvents(): int
    {
        global $langs, $user;

        $langs->loadLangs(['reedcrm@reedcrm', 'agenda', 'propal']);

        // The trigger closes the relaunch of a proposal as it gets its answer: this catches the
        // ones it could not see, raised before it existed or on a proposal deleted or reopened since
        $closed = reedcrmTodoCloseSettledRelaunches($this->db, $user, 'propal');
        if ($closed < 0) {
            $this->output = $this->db->lasterror();
            return -1;
        }

        if ($this->dateUndatedRelaunchEvents(REEDCRM_TODO_CODE_PROPAL_RELAUNCH) < 0) {
            $this->output = $this->db->lasterror();
            return -1;
        }

        $days      = getDolGlobalInt('REEDCRM_TODO_PROPAL_RELAUNCH_DAYS', 30);
        $threshold = dol_time_plus_duree(dol_now(), -$days, 'd');

        // fk_statut = 1 is the validated proposal: a signed one is 2, a refused one 3
        $sql  = 'SELECT p.rowid, p.ref, p.fk_soc, p.fk_projet, p.total_ttc, p.fk_user_author, p.fk_user_valid,';
        $sql .= ' COALESCE(p.date_valid, p.datep) as date_reference, s.nom as soc_name';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'propal as p';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = p.fk_soc';
        $sql .= ' WHERE p.entity IN (' . getEntity('propal') . ')';
        $sql .= ' AND p.fk_statut = 1';
        $sql .= " AND COALESCE(p.date_valid, p.datep) <= '" . $this->db->idate($threshold) . "'";
        $sql .= ' ORDER BY p.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->output = $this->db->lasterror();
            dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            return -1;
        }

        $created = 0;
        while ($row = $this->db->fetch_object($resql)) {
            if ($this->relaunchExists('propal', (int) $row->rowid, REEDCRM_TODO_CODE_PROPAL_RELAUNCH, $days)) {
                continue;
            }

            $ownerId        = $this->relaunchOwnerId($row);
            [$label, $note] = $this->buildRelaunchTexts('propal', $row, $ownerId);

            if ($this->createRelaunchEvent(REEDCRM_TODO_CODE_PROPAL_RELAUNCH, 'propal', $row, $label, $note, $ownerId)) {
                $created++;
            }
        }
        $this->db->free($resql);

        $this->output = $langs->transnoentities('TodoPropalRelaunchCronResult', $created, $closed);

        return $this->scheduleRelaunchEvents(REEDCRM_TODO_CODE_PROPAL_RELAUNCH) < 0 ? -1 : 0;
    }

    /**
     * Job: raise an event for every validated invoice still unpaid more than the configured
     * delay after its due date (or after its invoice date when it carries no due date).
     *
     * @return int 0 if OK, < 0 if KO
     */
    public function createInvoiceRelaunchEvents(): int
    {
        global $langs, $user;

        $langs->loadLangs(['reedcrm@reedcrm', 'agenda', 'bills']);

        // The trigger closes the relaunch of an invoice as it gets paid: this catches the ones it
        // could not see, raised before it existed or on an invoice deleted or settled without it
        $closed = reedcrmTodoCloseSettledRelaunches($this->db, $user, 'invoice');
        if ($closed < 0) {
            $this->output = $this->db->lasterror();
            return -1;
        }

        if ($this->dateUndatedRelaunchEvents(REEDCRM_TODO_CODE_INVOICE_RELAUNCH) < 0) {
            $this->output = $this->db->lasterror();
            return -1;
        }

        $days      = getDolGlobalInt('REEDCRM_TODO_INVOICE_RELAUNCH_DAYS', 30);
        $threshold = dol_time_plus_duree(dol_now(), -$days, 'd');

        // fk_statut = 1 is the validated invoice, paye = 0 the unpaid one, type 2 a credit note
        $sql  = 'SELECT f.rowid, f.ref, f.fk_soc, f.fk_projet, f.total_ttc, f.fk_user_author, f.fk_user_valid, f.fk_fac_rec_source,';
        $sql .= ' COALESCE(f.date_lim_reglement, f.datef) as date_reference, s.nom as soc_name';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'facture as f';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = f.fk_soc';
        $sql .= ' WHERE f.entity IN (' . getEntity('facture') . ')';
        $sql .= ' AND f.fk_statut = 1 AND f.paye = 0 AND f.type <> 2';
        $sql .= " AND COALESCE(f.date_lim_reglement, f.datef) <= '" . $this->db->idate($threshold) . "'";
        $sql .= ' ORDER BY f.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->output = $this->db->lasterror();
            dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            return -1;
        }

        $relaunchUsers = reedcrm_get_template_relaunch_users($this->db);

        $created = 0;
        while ($row = $this->db->fetch_object($resql)) {
            if ($this->relaunchExists('invoice', (int) $row->rowid, REEDCRM_TODO_CODE_INVOICE_RELAUNCH, $days)) {
                continue;
            }

            // An invoice generated from a template hands its relaunch to the user the template names
            $row->fk_user_relaunch = $relaunchUsers[(int) $row->fk_fac_rec_source] ?? 0;

            $ownerId        = $this->relaunchOwnerId($row);
            [$label, $note] = $this->buildRelaunchTexts('invoice', $row, $ownerId);

            if ($this->createRelaunchEvent(REEDCRM_TODO_CODE_INVOICE_RELAUNCH, 'invoice', $row, $label, $note, $ownerId)) {
                $created++;
            }
        }
        $this->db->free($resql);

        $this->output = $langs->transnoentities('TodoInvoiceRelaunchCronResult', $created, $closed);

        return $this->scheduleRelaunchEvents(REEDCRM_TODO_CODE_INVOICE_RELAUNCH) < 0 ? -1 : 0;
    }

    /**
     * Rebuild the label and the note of the relaunch events stored with an untranslated key.
     *
     * A cron job running in a language whose file lacked the relaunch keys (the "auto" language
     * of the instance resolves to en_US outside of a browser) saved the key itself, and lost the
     * reference, the date and the amount it was given along the way. The linked proposal or
     * invoice still holds them: both texts are written again from it, in the language of the
     * user the event is assigned to.
     *
     * @return int Number of events repaired, < 0 if KO
     */
    public function repairUntranslatedRelaunchEvents(): int
    {
        global $langs;

        $langs->loadLangs(['reedcrm@reedcrm', 'agenda', 'propal', 'bills']);

        $sources = [
            'propal'  => ['code' => REEDCRM_TODO_CODE_PROPAL_RELAUNCH, 'table' => 'propal', 'date' => 'COALESCE(o.date_valid, o.datep)', 'key' => 'TodoPropalRelaunch'],
            'invoice' => ['code' => REEDCRM_TODO_CODE_INVOICE_RELAUNCH, 'table' => 'facture', 'date' => 'COALESCE(o.date_lim_reglement, o.datef)', 'key' => 'TodoInvoiceRelaunch'],
        ];

        $repaired = 0;
        foreach ($sources as $elementType => $source) {
            $sql  = 'SELECT a.id as event_id, a.fk_user_action, o.ref, o.total_ttc, ' . $source['date'] . ' as date_reference, s.nom as soc_name';
            $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
            $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . $source['table'] . ' as o ON o.rowid = a.fk_element';
            $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = o.fk_soc';
            $sql .= " WHERE a.code = '" . $this->db->escape($source['code']) . "'";
            $sql .= " AND a.elementtype = '" . $this->db->escape($elementType) . "'";
            $sql .= ' AND a.entity IN (' . getEntity('agenda') . ')';
            $sql .= " AND (a.label LIKE '" . $this->db->escape($source['key']) . "Label%' OR a.note LIKE '" . $this->db->escape($source['key']) . "Note%')";

            $resql = $this->db->query($sql);
            if (!$resql) {
                dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
                return -1;
            }

            while ($row = $this->db->fetch_object($resql)) {
                [$label, $note] = $this->buildRelaunchTexts($elementType, $row, (int) $row->fk_user_action);

                $sqlUpdate  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm';
                $sqlUpdate .= " SET label = '" . $this->db->escape($label) . "', note = '" . $this->db->escape($note) . "'";
                $sqlUpdate .= ' WHERE id = ' . ((int) $row->event_id);
                if ($this->db->query($sqlUpdate)) {
                    $repaired++;
                } else {
                    dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
                }
            }
            $this->db->free($resql);
        }

        return $repaired;
    }

    /**
     * Build the label and the private note of a relaunch event.
     *
     * Both texts land in database: they are written in the language of the user owning the
     * relaunch, not in the one of the cron runner, which falls back to en_US.
     *
     * @param  string $elementType Element type the event is linked to: propal or invoice
     * @param  object $row         Row of the proposal or the invoice (ref, total_ttc, date_reference, soc_name)
     * @param  int    $ownerId     Row ID of the user owning the relaunch, 0 when there is none
     * @return string[]            [label, note]
     */
    protected function buildRelaunchTexts(string $elementType, $row, int $ownerId): array
    {
        global $conf;

        $outputLangs   = reedcrm_get_output_langs($ownerId, ['reedcrm@reedcrm', 'agenda', $elementType == 'propal' ? 'propal' : 'bills']);
        $key           = $elementType == 'propal' ? 'TodoPropalRelaunch' : 'TodoInvoiceRelaunch';
        $referenceDate = $this->db->jdate($row->date_reference);

        $label = $outputLangs->transnoentities($key . 'Label', $row->ref);
        if (!empty($row->soc_name)) {
            $label .= ' - ' . $row->soc_name;
        }
        $note = $outputLangs->transnoentities(
            $key . 'Note',
            $referenceDate ? dol_print_date($referenceDate, 'day') : '?',
            price($row->total_ttc, 0, $outputLangs, 1, -1, -1, $conf->currency)
        );

        return [$label, $note];
    }

    /**
     * Tell whether an object already carries a relaunch that must not be doubled.
     *
     * A relaunch still to be done blocks any new one, and so does one raised, closed or dropped
     * less than the delay ago: a relaunch closed today, by hand or because its object was
     * modified, comes back on the board a delay later, as long as the object is still waiting.
     * The closing date is the last change of the event (tms): its creation date alone would let
     * a relaunch left a long time on the board come back the night after it is closed.
     *
     * The proposal or the invoice sent by email less than the delay ago was relaunched as well,
     * whether a relaunch was waiting on the board or not: the next one comes a delay after the
     * last email.
     *
     * @param  string $elementType Element type the event is linked to
     * @param  int    $elementId   Row ID of the proposal or the invoice
     * @param  string $code        Code carried by the relaunch events
     * @param  int    $days        Delay of the configuration, in days
     * @return bool                True when no new relaunch is due
     */
    protected function relaunchExists(string $elementType, int $elementId, string $code, int $days): bool
    {
        $since     = $this->db->idate(dol_time_plus_duree(dol_now(), -$days, 'd'));
        $mailCodes = ['propal' => REEDCRM_TODO_CODE_PROPAL_MAIL, 'invoice' => REEDCRM_TODO_CODE_INVOICE_MAIL];

        $sql  = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'actioncomm';
        $sql .= " WHERE elementtype = '" . $this->db->escape($elementType) . "'";
        $sql .= ' AND fk_element = ' . $elementId;
        $sql .= ' AND entity IN (' . getEntity('agenda') . ')';
        $sql .= " AND ((code = '" . $this->db->escape($code) . "'";
        $sql .= " AND ((percent >= 0 AND percent < 100) OR datec >= '" . $since . "' OR tms >= '" . $since . "'))";
        if (!empty($mailCodes[$elementType])) {
            $sql .= " OR (code = '" . $mailCodes[$elementType] . "' AND datep >= '" . $since . "')";
        }
        $sql .= ')';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            // On a failed check, hold the creation back rather than risk a duplicate
            return true;
        }

        $obj = $this->db->fetch_object($resql);
        $this->db->free($resql);

        return $obj && $obj->nb > 0;
    }

    /**
     * Tell which user owns the relaunch of an object.
     *
     * The user named on the recurring invoice template comes first, then the one who validated
     * the object, its author otherwise. The owner also carries the language the label of the
     * relaunch has to be written in.
     *
     * @param  object $row Row of the proposal or the invoice
     * @return int         Row ID of the owner
     */
    protected function relaunchOwnerId($row): int
    {
        global $user;

        $ownerId = (int) ($row->fk_user_relaunch ?? 0);
        if (empty($ownerId)) {
            $ownerId = (int) $row->fk_user_valid;
        }
        if (empty($ownerId)) {
            $ownerId = (int) $row->fk_user_author;
        }
        if (empty($ownerId)) {
            $ownerId = ($user->id > 0 ? $user->id : 1);
        }

        return $ownerId;
    }

    /**
     * Give a date to the relaunch events raised without one.
     *
     * Relaunches used to be raised without any date. An event without a date shows an empty
     * date wherever Dolibarr lists it, never lands in a calendar and sorts apart from all the
     * others: each one now takes, as a whole day, the day it was raised.
     *
     * @param  string $code Code carried by the relaunch events
     * @return int          Number of events dated, < 0 if KO
     */
    public function dateUndatedRelaunchEvents(string $code): int
    {
        $sql  = 'SELECT id, COALESCE(datec, tms) as date_raised FROM ' . MAIN_DB_PREFIX . 'actioncomm';
        $sql .= " WHERE code = '" . $this->db->escape($code) . "'";
        $sql .= ' AND entity IN (' . getEntity('agenda') . ')';
        $sql .= ' AND datep IS NULL';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            return -1;
        }

        $dated = 0;
        while ($row = $this->db->fetch_object($resql)) {
            $raisedAt = $this->db->jdate($row->date_raised);
            if (empty($raisedAt)) {
                $raisedAt = dol_now();
            }

            $sqlUpdate  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm';
            $sqlUpdate .= " SET datep = '" . $this->db->idate(dol_get_first_hour($raisedAt)) . "'";
            $sqlUpdate .= ", datep2 = '" . $this->db->idate(dol_get_last_hour($raisedAt)) . "'";
            $sqlUpdate .= ', fulldayevent = 1';
            // Nobody worked on the relaunch: its last change stays, or relaunchExists() would read a
            // relaunch closed long ago as closed today and hold the next one back for a whole delay
            $sqlUpdate .= ', tms = tms';
            $sqlUpdate .= ' WHERE id = ' . ((int) $row->id) . ' AND datep IS NULL';
            if ($this->db->query($sqlUpdate)) {
                $dated++;
            } else {
                dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            }
        }
        $this->db->free($resql);

        return $dated;
    }

    /**
     * Put the relaunches still on a whole day into the calendar of their owner, with DoliCal and
     * DoliSIRH.
     *
     * Each one takes the next time of the working hours of its owner where his calendar is empty,
     * out of the hours opened to the online booking: a customer never loses a slot to a relaunch.
     * Only the ones nobody started yet, whose day has come: a relaunch postponed by hand to a later
     * day stays there.
     *
     * The backlog left by the first runs may hold hundreds of relaunches of a same user: they are
     * spread over the days to come, the oldest first, so many a day at most. The limit only counts
     * the relaunches put at once: the few ones raised later take the next free time rather than
     * waiting behind the whole backlog.
     *
     * The relaunches of a user without working hours keep their whole day, and the output of the job
     * names this user. They are tried again on the next run.
     *
     * @param  string $code Code carried by the relaunch events
     * @return int          Number of events put into the calendar, < 0 if KO
     */
    public function scheduleRelaunchEvents(string $code): int
    {
        global $langs;

        $duration = getDolGlobalInt('REEDCRM_TODO_RELAUNCH_DURATION', REEDCRM_TODO_RELAUNCH_DEFAULT_DURATION);
        if ($duration <= 0 || !reedcrmTodoCanScheduleRelaunches() || !function_exists('dolical_booking_quiet_times')) {
            return 0;
        }

        $sql  = 'SELECT id, fk_user_action FROM ' . MAIN_DB_PREFIX . 'actioncomm';
        $sql .= " WHERE code = '" . $this->db->escape($code) . "'";
        $sql .= ' AND entity IN (' . getEntity('agenda') . ')';
        $sql .= ' AND percent = 0 AND fulldayevent = 1 AND fk_user_action > 0';
        $sql .= " AND datep <= '" . $this->db->idate(dol_get_last_hour(dol_now())) . "'";
        $sql .= ' ORDER BY datep ASC, id ASC';

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->output = $this->db->lasterror();
            dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
            return -1;
        }

        $eventsByOwner = [];
        while ($row = $this->db->fetch_object($resql)) {
            $eventsByOwner[(int) $row->fk_user_action][] = (int) $row->id;
        }
        $this->db->free($resql);

        $workingHours = reedcrmTodoGetWorkingHours($this->db, array_keys($eventsByOwner));
        $perDay       = getDolGlobalInt('REEDCRM_TODO_RELAUNCH_PER_DAY', REEDCRM_TODO_RELAUNCH_DEFAULT_PER_DAY);
        $scheduled    = 0;
        foreach (array_intersect_key($eventsByOwner, $workingHours) as $ownerId => $eventIds) {
            foreach (dolical_booking_quiet_times($ownerId, $duration, count($eventIds), $workingHours[$ownerId], $perDay) as $index => $start) {
                $sqlUpdate  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm';
                $sqlUpdate .= " SET datep = '" . $this->db->idate($start) . "'";
                $sqlUpdate .= ", datep2 = '" . $this->db->idate($start + $duration * 60) . "'";
                $sqlUpdate .= ', durationp = ' . ($duration * 60) . ', fulldayevent = 0';
                $sqlUpdate .= ' WHERE id = ' . $eventIds[$index];
                if ($this->db->query($sqlUpdate)) {
                    $scheduled++;
                } else {
                    dol_syslog(__METHOD__ . ': ' . $this->db->lasterror(), LOG_ERR);
                }
            }
        }

        if ($scheduled > 0) {
            $this->output .= ' - ' . $langs->transnoentities('TodoRelaunchCronScheduled', $scheduled);
        }
        $withoutHours = array_diff_key($eventsByOwner, $workingHours);
        if (!empty($withoutHours)) {
            $names         = reedcrmTodoGetUserNames($this->db, array_keys($withoutHours));
            $this->output .= ' - ' . $langs->transnoentities('TodoRelaunchCronWithoutHours', array_sum(array_map('count', $withoutHours)), implode(', ', $names));
        }

        return $scheduled;
    }

    /**
     * Create a relaunch event to do, dated the day it is raised.
     *
     * The relaunch takes the whole day rather than the hour the cron runs at: it is something
     * to do that day, not a meeting. scheduleRelaunchEvents() then gives it an hour when it can.
     *
     * @param  string $code        Code carried by the event
     * @param  string $elementType Element type the event is linked to
     * @param  object $row         Row of the proposal or the invoice
     * @param  string $label       Label of the event
     * @param  string $note        Private note of the event
     * @param  int    $ownerId     Row ID of the user owning the relaunch
     * @return bool                True when the event was created
     */
    protected function createRelaunchEvent(string $code, string $elementType, $row, string $label, string $note, int $ownerId): bool
    {
        global $user;

        require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

        $now = dol_now();

        $event               = new ActionComm($this->db);
        $event->type_code    = 'AC_OTH';
        $event->code         = $code;
        $event->label        = $label;
        $event->note_private = $note;
        $event->percentage   = 0;
        $event->datep        = dol_get_first_hour($now);
        $event->datef        = dol_get_last_hour($now);
        $event->fulldayevent = 1;
        $event->userownerid  = $ownerId;
        $event->socid        = (int) $row->fk_soc;
        $event->fk_project   = (int) $row->fk_projet;
        $event->fk_element   = (int) $row->rowid;
        $event->elementtype  = $elementType;

        if ($event->create($user) <= 0) {
            dol_syslog(__METHOD__ . ': ' . $event->error . ' ' . implode(',', $event->errors), LOG_ERR);
            return false;
        }

        return true;
    }
}
