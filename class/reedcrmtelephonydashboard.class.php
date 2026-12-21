<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/reedcrmtelephonydashboard.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmTelephonyDashboard
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm.lib.php';
require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';
require_once __DIR__ . '/reedcrmsalesindicators.class.php';
require_once __DIR__ . '/reedcrmphonecall.class.php';
require_once __DIR__ . '/reedcrmremotecaller.class.php';

/**
 * Class for ReedcrmTelephonyDashboard
 *
 * The dashboard reads the calls recorded by the Keyyo webhook, per telephone line and per service, never per person.
 * A call is what the correspondent lived: five lines ringing together, or a call forwarded to another line, are one
 * call, answered as soon as one of the lines picked up. The calls between two of our own lines are left out.
 *
 * Keyyo has no notification for a missed call: it is an incoming call that ended and that nobody picked up. Answered on a
 * phone which is not a line of Keyyo, it looks the same until ReedcrmKeyyoManager reads the records of the switchboard.
 */
class ReedcrmTelephonyDashboard extends ReedcrmSalesIndicators
{
    /**
     * @var int Seconds after which a call without any end is considered over, its last notification being lost
     */
    public const OPEN_CALL_DELAY = 14400;

    /**
     * @var int[] Limits, in seconds, cutting the conversations into duration buckets
     */
    public const DURATION_LIMITS = [60, 300, 900];

    /**
     * @var int Seconds within which a missed call is handled in time, long enough to span a weekend
     */
    public const CALL_BACK_DELAY = 259200;

    /**
     * @var int Number of numbers to call back listed
     */
    public const CALL_BACK_LIMIT = 25;

    /**
     * @var int Number of calls listed one by one, the latest ones of the period
     */
    public const JOURNAL_LIMIT = 100;

    /**
     * Number of calls listed on the card of a third party, above its events
     */
    public const THIRD_PARTY_LIMIT = 25;

    /**
     * @var int Number of days of missed calls the event form of a third party offers to answer
     */
    public const EVENT_FORM_DAYS = 30;

    /**
     * @var int Number of lines compared on the graph, the table below it lists them all
     */
    public const LINE_GRAPH_LIMIT = 12;

    /**
     * @var string Color of the answered calls, the same on every graph
     */
    public const COLOR_ANSWERED = '#1b9e8a';

    /**
     * @var string Color of the missed calls, the same on every graph
     */
    public const COLOR_MISSED = '#e0702f';

    /**
     * @var string Color of the outgoing calls, the same on every graph
     */
    public const COLOR_OUTGOING = '#5b4fc4';

    /**
     * @var string Prefix of the filters of the dashboard in the user configuration
     */
    protected string $filterPrefix = 'telephony';

    /**
     * @var stdClass[] Telephone lines, keyed by number
     */
    protected array $lines = [];

    /**
     * @var string Line or service the dashboard is restricted to, one of getScopeValues(), '0' for everything
     */
    protected string $scope = '0';

    /**
     * @var string[]|null Numbers of the lines of the selected scope, null when every line is read
     */
    protected ?array $scopeLines = null;

    /**
     * @var int Timestamp of the first call ever recorded
     */
    protected int $firstCallDate = 0;

    /**
     * @var stdClass[] Calls of every line, keyed by group reference, oldest first
     */
    protected array $phoneCalls = [];

    /**
     * @var array<int|string,int[]> Dates each number was reached at, by a call made or answered, oldest first
     */
    protected array $reachedAt = [];

    /**
     * @var array<int|string,array<int,string>> How each number was reached, by the dates of $reachedAt: end of the key telling it
     */
    protected array $reachedBy = [];

    /**
     * @var int|null Number of calls of the period and scope the dashboard last loaded, null until a dashboard is loaded
     */
    public static ?int $periodCallCount = null;

    /**
     * Load dashboard info
     *
     * @return array
     */
    public function load_dashboard(): array
    {
        global $langs;

        $phoneCall   = new ReedcrmPhoneCall($this->db);
        $this->lines = $phoneCall->getLines();

        $this->firstCallDate = $phoneCall->getFirstCallDate();

        $this->loadFilters('month', 0);
        $this->loadScope();

        $months = $this->getMonthBuckets();
        $this->loadPhoneCalls((int) min($this->comparisonStart, reset($months)['start']));

        // Without a call, Saturne hides every graph and list: the page says why nothing is shown below the filters
        self::$periodCallCount = count($this->getCalls($this->periodStart, $this->periodEnd));

        $array = [
            'widgets'        => array_merge(
                $this->getIncomingWidget(),
                $this->getCallBackWidget(),
                $this->getOutgoingWidget(),
                $this->getConversationWidget()
            ),
            'graphs'         => [],
            'lists'          => [],
            'disabledGraphs' => [],
            'graphsFilters'  => [
                'telephonyPeriod' => [
                    'title'        => $langs->transnoentities('SalesPeriodFilter'),
                    'type'         => 'selectarray',
                    'filter'       => 'telephonyPeriod',
                    'values'       => $this->getPeriodValues(),
                    'currentValue' => $this->period
                ],
                'telephonyScope'  => [
                    'title'        => $langs->transnoentities('TelephonyScopeFilter'),
                    'type'         => 'selectarray',
                    'filter'       => 'telephonyScope',
                    'values'       => $this->getScopeValues(),
                    'currentValue' => $this->scope
                ]
            ]
        ];

        // Each entry names the method building it, so a hidden graph costs a lookup instead of its whole computation
        $graphs = [
            'TelephonyVolume'     => 'getVolume',
            'TelephonyPerHour'    => 'getPerHour',
            'TelephonyPerWeekDay' => 'getPerWeekDay',
            'TelephonyDurations'  => 'getDurations',
            'TelephonyPerLine'    => 'getPerLine',
            'TelephonyPerService' => 'getPerService',
            'TelephonyAnswerRate' => 'getAnswerRateEvolution'
        ];

        $lists = [
            'TelephonyToCallBack'      => 'getToCallBackList',
            'TelephonyBusyHours'       => 'getBusyHoursList',
            'TelephonyLineBoard'       => 'getLineBoardList',
            'TelephonyCallJournal'     => 'getCallJournalList',
            'TelephonyTopThirdParties' => 'getTopThirdPartiesList'
        ];

        $dashboardConfig = json_decode(getDolUserString('REEDCRM_DASHBOARD_CONFIG'));

        foreach (['graphs' => $graphs, 'lists' => $lists] as $type => $items) {
            foreach ($items as $name => $method) {
                if (empty($dashboardConfig->graphs->$name->hide)) {
                    $array[$type][] = $this->$method();
                } else {
                    $array['disabledGraphs'][$name] = $langs->transnoentities($name);
                }
            }
        }

        // Every title names the line or the service, a screenshot of a single card stays unambiguous
        if ($this->scope !== '0') {
            // The canvas of a graph is named after its title: the accents and the quotes coded as entities, its script does not
            // find it and the graph stays empty. Nothing but the tags needs to be escaped in a text
            $suffix = ' - ' . htmlspecialchars($this->getScopeValues()[$this->scope], ENT_NOQUOTES, 'UTF-8');
            foreach (['widgets', 'graphs', 'lists'] as $type) {
                foreach (array_keys($array[$type]) as $key) {
                    $array[$type][$key]['title'] .= $suffix;
                }
            }
        }

        return $array;
    }

    /**
     * Get the periods the dashboard can be restricted to, today being the one a switchboard is watched on
     *
     * @return array Period key mapped to its label
     */
    protected function getPeriodValues(): array
    {
        global $langs;

        return ['today' => $langs->transnoentities('Today')] + parent::getPeriodValues();
    }

    /**
     * Set the period and its comparison period
     *
     * Today is compared with the same day of the previous week: a Monday does not ring as a Sunday does.
     *
     * @param  string $period Period key, one of getPeriodValues()
     * @return void
     */
    protected function setPeriod(string $period): void
    {
        if ($period != 'today') {
            parent::setPeriod($period);
            return;
        }

        $this->period          = $period;
        $this->periodStart     = (int) dol_get_first_hour($this->now);
        $this->periodFullEnd   = (int) dol_get_last_hour($this->now);
        $this->periodEnd       = $this->now;
        $this->comparisonStart = (int) dol_time_plus_duree($this->periodStart, -7, 'd');
        $this->comparisonEnd   = (int) dol_time_plus_duree($this->periodEnd, -7, 'd');
    }

    /**
     * Get the change of a figure against the comparison period, as a colored badge
     *
     * Nothing is compared with a period the calls were not recorded over in full: the first months would show a rise
     * by thousands of percents.
     *
     * @param  float  $value         Figure of the period
     * @param  float  $previous      Figure of the comparison period
     * @param  bool   $lowerIsBetter True for a figure to bring down
     * @return string                HTML of the change, empty when there is nothing to compare with
     */
    protected function getEvolution(float $value, float $previous, bool $lowerIsBetter = false): string
    {
        if ($this->comparisonStart < $this->firstCallDate) {
            return '';
        }

        return parent::getEvolution($value, $previous, $lowerIsBetter);
    }

    /**
     * Get the lines and the services the dashboard can be restricted to
     *
     * @return array<int|string,string> Scope key mapped to its label
     */
    protected function getScopeValues(): array
    {
        global $langs;

        $services = [];
        $lines    = [];
        foreach ($this->lines as $line) {
            if (!$line->active) {
                continue;
            }
            if ($line->service !== '') {
                $services['s' . md5($line->service)] = $langs->transnoentities('TelephonyServiceScope', $line->service);
            }
            $lines['l' . $line->number] = $langs->transnoentities('TelephonyLineScope', $this->getLineLabel($line->number));
        }

        return ['0' => $langs->transnoentities('TelephonyAllLines')] + $services + $lines;
    }

    /**
     * Read the line or the service selected in the user configuration
     *
     * @return void
     */
    protected function loadScope(): void
    {
        $dashboardConfig = json_decode(getDolUserString('REEDCRM_DASHBOARD_CONFIG'));

        $scope = (string) ($dashboardConfig->filters->telephonyScope ?? '0');
        // A service renamed or a line left out since the filter was saved is not offered anymore
        if ($scope === '0' || !array_key_exists($scope, $this->getScopeValues())) {
            return;
        }

        $this->scope      = $scope;
        $this->scopeLines = [];
        foreach ($this->lines as $line) {
            if ($line->active && in_array($scope, ['l' . $line->number, 's' . md5($line->service)], true)) {
                $this->scopeLines[] = $line->number;
            }
        }
    }

    /**
     * Load the calls, the rows of the same conversation put together
     *
     * @param  int      $from    Timestamp of the first call to load
     * @param  string[] $numbers Numbers of the correspondents to load, all of them when empty
     * @return void
     */
    protected function loadPhoneCalls(int $from, array $numbers = []): void
    {
        global $conf;

        $sql  = 'SELECT c.rowid, c.group_ref, c.line_number, c.direction, c.other_number, c.fk_soc, s.nom AS soc_name, s.name_alias AS soc_alias, c.date_start, c.date_connect, c.date_end';
        $sql .= ', sp.rowid AS fk_contact, sp.lastname AS contact_lastname, sp.firstname AS contact_firstname';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = c.fk_soc';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'socpeople AS sp ON sp.rowid = c.fk_contact AND ' . ReedcrmPhoneCall::getPersonSql('sp');
        $sql .= ' WHERE c.entity = ' . ((int) $conf->entity);
        $sql .= " AND c.date_start >= '" . $this->db->idate($from) . "'";
        if (!empty($numbers)) {
            $sql .= " AND c.other_number IN ('" . implode("', '", array_map([$this->db, 'escape'], $numbers)) . "')";
        }
        $sql .= ' ORDER BY c.date_start, c.rowid';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return;
        }

        while ($obj = $this->db->fetch_object($resql)) {
            $line = $this->lines[$obj->line_number] ?? null;
            // A call between two of our lines is no contact with the outside
            if (!$line || !$line->active || isset($this->lines[$obj->other_number])) {
                continue;
            }

            $start   = (int) $this->db->jdate($obj->date_start);
            $connect = (int) $this->db->jdate($obj->date_connect);
            $end     = (int) $this->db->jdate($obj->date_end);

            if (!isset($this->phoneCalls[$obj->group_ref])) {
                $this->phoneCalls[$obj->group_ref] = (object) [
                    'id'                => (int) $obj->rowid,
                    'incoming'          => $obj->direction == ReedcrmPhoneCall::DIRECTION_IN,
                    'number'            => (string) $obj->other_number,
                    'fk_soc'            => (int) $obj->fk_soc,
                    'soc_name'          => (string) $obj->soc_name,
                    'soc_alias'         => (string) $obj->soc_alias,
                    'fk_contact'        => (int) $obj->fk_contact,
                    'contact_lastname'  => (string) $obj->contact_lastname,
                    'contact_firstname' => (string) $obj->contact_firstname,
                    'start'             => $start,
                    'connect'           => 0,
                    'talk_end'          => 0,
                    'end'               => 0,
                    'open'              => false,
                    'lines'             => [],
                    'events'            => []
                ];
            }
            $call = $this->phoneCalls[$obj->group_ref];

            // The number of a call group connects to play its message, only the lines it rings tell somebody answered
            $answeredHere = $connect > 0 && !$line->ring_group;
            if ($answeredHere) {
                $call->connect  = $call->connect > 0 ? min($call->connect, $connect) : $connect;
                $call->talk_end = max($call->talk_end, $end);
            }
            $call->end                      = max($call->end, $end);
            $call->open                     = $call->open || ($end == 0 && $start >= $this->now - self::OPEN_CALL_DELAY);
            $call->lines[$obj->line_number] = $answeredHere || !empty($call->lines[$obj->line_number]);
        }
        $this->db->free($resql);

        foreach ($this->phoneCalls as $call) {
            $call->answered = $call->connect > 0;
            $call->missed   = $call->incoming && !$call->answered && !$call->open;
            $call->ring     = max(0, ($call->answered ? $call->connect : $call->end) - $call->start);
            $call->duration = max(0, $call->talk_end - $call->connect);

            if ($call->number !== '' && (!$call->incoming || $call->answered)) {
                $this->reachedAt[$call->number][]             = $call->start;
                $this->reachedBy[$call->number][$call->start] = $call->incoming ? 'CalledAgain' : ($call->answered ? 'CalledBack' : 'NoAnswer');
            }
        }

        $this->loadCallEvents($from);
    }

    /**
     * Load the agenda events answering the calls
     *
     * A done event tells the caller was dealt with, as a call made from a line does: by mobile phone, by e-mail, in
     * person. An event still to do stays with the call, the list of the callers to call back shows it. The core closes some
     * events without any trigger: their last change is then when they were closed.
     *
     * @param  int  $from Timestamp of the first call loaded
     * @return void
     */
    protected function loadCallEvents(int $from): void
    {
        global $conf;

        if (empty($this->phoneCalls) || !isModEnabled('agenda')) {
            return;
        }

        $sql  = 'SELECT c.group_ref, a.id, a.label, a.note, a.code, a.percent, a.datep, a.fk_user_action, a.fk_user_author, COALESCE(pe.date_done, a.tms) AS date_done';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call_event AS pe';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c ON c.rowid = pe.fk_phone_call';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'actioncomm AS a ON a.id = pe.fk_actioncomm';
        $sql .= ' WHERE c.entity = ' . ((int) $conf->entity);
        $sql .= " AND c.date_start >= '" . $this->db->idate($from) . "'";
        $sql .= ' ORDER BY a.datep, a.id';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return;
        }

        while ($obj = $this->db->fetch_object($resql)) {
            $call = $this->phoneCalls[$obj->group_ref] ?? null;
            if (!$call) {
                continue;
            }

            $event = (object) [
                'id'        => (int) $obj->id,
                'label'     => (string) $obj->label,
                'note'      => trim(dol_string_nohtmltag((string) $obj->note)),
                'type_code' => (string) $obj->code,
                'percent'   => (int) $obj->percent,
                'datep'     => (int) $this->db->jdate($obj->datep),
                'owner_id'  => (int) $obj->fk_user_action,
                'author_id' => (int) $obj->fk_user_author
            ];
            $call->events[$event->id] = $event;

            if ($event->percent >= 100 && $call->number !== '') {
                // An event dated before the call it answers was dated by hand: the call is dealt with anyway
                $date = max($call->start + 1, min($this->now, (int) $this->db->jdate($obj->date_done)));

                $this->reachedAt[$call->number][]      = $date;
                $this->reachedBy[$call->number][$date] = $this->reachedBy[$call->number][$date] ?? 'DealtWith';
            }
        }
        $this->db->free($resql);

        // getCallBackDelay() stops at the first date after the call
        foreach (array_keys($this->reachedAt) as $number) {
            sort($this->reachedAt[$number]);
        }
    }

    /**
     * Get the calls of the selected scope between two dates
     *
     * @param  int       $start    Timestamp the first call starts at
     * @param  int       $end      Timestamp the last call starts at
     * @param  bool|null $incoming True for the calls received, false for the calls made, null for both
     * @return stdClass[]          Calls
     */
    protected function getCalls(int $start, int $end, ?bool $incoming = null): array
    {
        return array_filter($this->phoneCalls, function (stdClass $call) use ($start, $end, $incoming): bool {
            if ($call->start < $start || $call->start > $end || ($incoming !== null && $call->incoming !== $incoming)) {
                return false;
            }

            return $this->scopeLines === null || !empty(array_intersect($this->scopeLines, array_map('strval', array_keys($call->lines))));
        });
    }

    /**
     * Count the calls by outcome
     *
     * @param  stdClass[]        $calls Calls
     * @return array<string,int>        Number of calls: incoming, answered, missed, outgoing and reached
     */
    protected function countByOutcome(array $calls): array
    {
        $counts = ['incoming' => 0, 'answered' => 0, 'missed' => 0, 'outgoing' => 0, 'reached' => 0];
        foreach ($calls as $call) {
            if ($call->incoming) {
                $counts['incoming']++;
                $counts['answered'] += $call->answered ? 1 : 0;
                $counts['missed']   += $call->missed ? 1 : 0;
            } else {
                $counts['outgoing']++;
                $counts['reached'] += $call->answered ? 1 : 0;
            }
        }

        return $counts;
    }

    /**
     * Get the delay after which a missed caller was reached, called back, answered on a new attempt or dealt with by a
     * done event
     *
     * The call back counts whatever the line it came from, even out of the selected scope.
     *
     * @param  stdClass $call Missed call
     * @return int            Delay in seconds, -1 when the caller was not reached since
     */
    protected function getCallBackDelay(stdClass $call): int
    {
        foreach ($this->reachedAt[$call->number] ?? [] as $date) {
            if ($date > $call->start) {
                return $date - $call->start;
            }
        }

        return -1;
    }

    /**
     * Get the average of a figure over the calls holding one
     *
     * @param  stdClass[] $calls    Calls
     * @param  string     $property Property to average: ring or duration
     * @return int                  Average in seconds, 0 when no call holds the figure
     */
    protected function getAverage(array $calls, string $property): int
    {
        $values = array_filter(array_column($calls, $property));

        return empty($values) ? 0 : (int) round(array_sum($values) / count($values));
    }

    /**
     * Get the time zone the hours are read in: the one of the user, the one of the server when the login did not give it
     *
     * @return string Time zone parameter of dol_print_date()
     */
    protected function getTimeZone(): string
    {
        return !empty($_SESSION['dol_tz_string']) ? 'tzuserrel' : 'tzserver';
    }

    /**
     * Get a duration in full: 45 s, 3 min 05, 2 h 10
     *
     * @param  int    $seconds Duration in seconds
     * @return string          Duration, the "no data" wording for 0
     */
    protected function formatDuration(int $seconds): string
    {
        global $langs;

        if ($seconds <= 0) {
            return $langs->transnoentities('NoData');
        }
        if ($seconds < 60) {
            return $langs->transnoentities('TelephonyNbSeconds', $seconds);
        }
        if ($seconds < 3600) {
            return $langs->transnoentities('TelephonyNbMinutes', intdiv($seconds, 60), sprintf('%02d', $seconds % 60));
        }

        return $langs->transnoentities('TelephonyNbHours', intdiv($seconds, 3600), sprintf('%02d', intdiv($seconds % 3600, 60)));
    }

    /**
     * Get a number as it is dialed in the country, or in international format
     *
     * @param  string $number Number in international format, digits only
     * @return string         National number for a French one, +32... for a foreign one, a short number as is
     */
    protected function getDialedNumber(string $number): string
    {
        return ReedcrmPhoneCall::getDialedNumber($number);
    }

    /**
     * Get the label of a line, its number when the setup gives it none
     *
     * @param  string $number Number of the line
     * @return string         Label
     */
    protected function getLineLabel(string $number): string
    {
        global $langs;

        $label = $this->lines[$number]->label ?? '';
        if ($label !== '') {
            return $label;
        }
        if ($number === ReedcrmPhoneCall::EXTERNAL_LINE) {
            return $langs->transnoentities('TelephonyExternalLine');
        }

        $dialedNumber = $this->getDialedNumber($number);

        return strlen($dialedNumber) == 10 ? implode(' ', str_split($dialedNumber, 2)) : $dialedNumber;
    }

    /**
     * Get the common parameters of a graph comparing the answered, missed and outgoing calls
     *
     * @param  string $name     Name of the graph, its translation key as well
     * @param  string $picto    Font Awesome picto
     * @param  string $type     Type of graph
     * @param  bool   $outgoing True to show the calls made
     * @return array            Graph without data
     */
    protected function getOutcomeGraph(string $name, string $picto, string $type, bool $outgoing = true): array
    {
        global $langs;

        $labels = [
            ['label' => $langs->transnoentities('TelephonyAnswered'), 'color' => self::COLOR_ANSWERED],
            ['label' => $langs->transnoentities('TelephonyMissed'), 'color' => self::COLOR_MISSED]
        ];
        if ($outgoing) {
            $labels[] = ['label' => $langs->transnoentities('TelephonyOutgoing'), 'color' => self::COLOR_OUTGOING];
        }

        return $this->getGraph($name, $picto, $type, $labels);
    }

    /**
     * Get the common parameters of a graph
     *
     * @param  string                          $name   Name of the graph, its translation key as well
     * @param  string                          $picto  Font Awesome picto
     * @param  string                          $type   Type of graph
     * @param  array<int,array<string,string>> $labels Label and color of each series
     * @return array                                   Graph without data, Saturne leaves it out until it has some
     */
    protected function getGraph(string $name, string $picto, string $type, array $labels): array
    {
        global $langs;

        return [
            'title'      => $langs->transnoentities($name),
            'name'       => $name,
            'picto'      => 'fontawesome_fa-' . $picto . '_fas_#014751',
            'width'      => '100%',
            'height'     => 300,
            'type'       => $type,
            'showlegend' => count($labels) > 1 ? 1 : 0,
            'dataset'    => count($labels) + 1,
            'labels'     => $labels,
            'data'       => []
        ];
    }

    /**
     * Get the parameters of a list
     *
     * @param  string               $name   Name of the list, its translation key as well
     * @param  string               $picto  Font Awesome picto
     * @param  array<string,string> $labels Translation key of each column
     * @param  array                $data   Rows
     * @return array                        List
     */
    protected function getList(string $name, string $picto, array $labels, array $data): array
    {
        global $langs;

        return [
            'title'  => $langs->transnoentities($name),
            'name'   => $name,
            'picto'  => 'fontawesome_fa-' . $picto . '_fas_#014751',
            'type'   => 'list',
            'labels' => $labels,
            'data'   => $data
        ];
    }

    /**
     * Get the incoming calls widget
     *
     * @return array Widget
     */
    protected function getIncomingWidget(): array
    {
        global $form, $langs;

        $calls      = $this->getCalls($this->periodStart, $this->periodEnd, true);
        $counts     = $this->countByOutcome($calls);
        $comparison = $this->countByOutcome($this->getCalls($this->comparisonStart, $this->comparisonEnd, true));
        $answered   = array_filter($calls, function (stdClass $call): bool {
            return $call->answered;
        });
        $missed     = array_filter($calls, function (stdClass $call): bool {
            return $call->missed;
        });

        $title = $langs->transnoentities('TelephonyIncomingOfPeriod', dol_strtolower($this->getPeriodValues()[$this->period]));

        return ['telephonyIncoming' => [
            'title'       => $title,
            'widgetName'  => $title,
            'picto'       => 'fas fa-phone-volume',
            'pictoColor'  => self::COLOR_ANSWERED,
            'label'       => [
                $form->textwithpicto($langs->transnoentities('TelephonyReceived'), $langs->transnoentities('TelephonyReceivedDescription')),
                $langs->transnoentities('TelephonyAnswered'),
                $form->textwithpicto($langs->transnoentities('TelephonyMissed'), $langs->transnoentities('TelephonyMissedDescription')),
                $form->textwithpicto($langs->transnoentities('TelephonyAverageRing'), $langs->transnoentities('TelephonyAverageRingDescription')),
                $form->textwithpicto($langs->transnoentities('TelephonyAverageGiveUp'), $langs->transnoentities('TelephonyAverageGiveUpDescription'))
            ],
            'content'     => [
                $counts['incoming'],
                $this->formatRate($counts['answered'], $counts['answered'] + $counts['missed']),
                $counts['missed'],
                $this->formatDuration($this->getAverage($answered, 'ring')),
                $this->formatDuration($this->getAverage($missed, 'ring'))
            ],
            'moreContent' => [
                $this->getEvolution($counts['incoming'], $comparison['incoming']),
                $counts['incoming'] > 0 ? ' <span class="opacitymedium">(' . $counts['answered'] . ')</span>' : '',
                $this->getEvolution($counts['missed'], $comparison['missed'], true),
                '',
                ''
            ]
        ]];
    }

    /**
     * Get the call back widget
     *
     * @return array Widget
     */
    protected function getCallBackWidget(): array
    {
        global $form, $langs;

        $delays = [];
        $nb     = 0;
        $hidden = 0;
        foreach ($this->getCalls($this->periodStart, $this->periodEnd, true) as $call) {
            if (!$call->missed) {
                continue;
            }
            if ($call->number === '') {
                $hidden++;
                continue;
            }
            $nb++;
            // A talk weeks later is no answer to the missed call
            $delay = $this->getCallBackDelay($call);
            if ($delay >= 0 && $delay <= self::CALL_BACK_DELAY) {
                $delays[] = $delay;
            }
        }
        sort($delays);

        // The median: a few callers reached on the Monday would hide how fast the others are called back
        $medianDelay     = empty($delays) ? 0 : $delays[intdiv(count($delays), 2)];
        $numbersToCall   = count($this->getNumbersToCallBack());
        $callBackListUrl = $numbersToCall > 0 ? ' <a href="#graph-TelephonyToCallBack">' . img_picto($langs->transnoentities('List'), 'fontawesome_list_fas_#3bbfa8_0.8em') . '</a>' : '';

        return ['telephonyCallBack' => [
            'title'       => $langs->transnoentities('TelephonyCallBack'),
            'widgetName'  => $langs->transnoentities('TelephonyCallBack'),
            'picto'       => 'fas fa-phone-slash',
            'pictoColor'  => self::COLOR_MISSED,
            'label'       => [
                $form->textwithpicto($langs->transnoentities('TelephonyNumbersToCallBack'), $langs->transnoentities('TelephonyNumbersToCallBackDescription')),
                $form->textwithpicto($langs->transnoentities('TelephonyCalledBackRate'), $langs->transnoentities('TelephonyCalledBackRateDescription')),
                $form->textwithpicto($langs->transnoentities('TelephonyCallBackDelay'), $langs->transnoentities('TelephonyCallBackDelayDescription')),
                $form->textwithpicto($langs->transnoentities('TelephonyHiddenMissed'), $langs->transnoentities('TelephonyHiddenMissedDescription'))
            ],
            'content'     => [
                $numbersToCall,
                $this->formatRate(count($delays), $nb),
                $this->formatDuration($medianDelay),
                $hidden
            ],
            'moreContent' => [$callBackListUrl, $nb > 0 ? ' <span class="opacitymedium">(' . count($delays) . ' / ' . $nb . ')</span>' : '', '', '']
        ]];
    }

    /**
     * Get the outgoing calls widget
     *
     * @return array Widget
     */
    protected function getOutgoingWidget(): array
    {
        global $form, $langs;

        $counts      = $this->countByOutcome($this->getCalls($this->periodStart, $this->periodEnd, false));
        $comparison  = $this->countByOutcome($this->getCalls($this->comparisonStart, $this->comparisonEnd, false));
        // The days before the first call recorded would dilute the average of the first period
        $workingDays = reedcrm_sales_count_working_days((int) max($this->periodStart, $this->firstCallDate), $this->periodEnd);

        return ['telephonyOutgoing' => [
            'title'       => $langs->transnoentities('TelephonyOutgoing'),
            'widgetName'  => $langs->transnoentities('TelephonyOutgoing'),
            'picto'       => 'fas fa-phone',
            'pictoColor'  => self::COLOR_OUTGOING,
            'label'       => [
                $langs->transnoentities('TelephonyMade'),
                $form->textwithpicto($langs->transnoentities('TelephonyReached'), $langs->transnoentities('TelephonyReachedDescription')),
                $langs->transnoentities('TelephonyMadePerWorkingDay')
            ],
            'content'     => [
                $counts['outgoing'],
                $this->formatRate($counts['reached'], $counts['outgoing']),
                $workingDays > 0 ? $this->formatNumber($counts['outgoing'] / $workingDays) : $langs->transnoentities('NoData')
            ],
            'moreContent' => [
                $this->getEvolution($counts['outgoing'], $comparison['outgoing']),
                $counts['outgoing'] > 0 ? ' <span class="opacitymedium">(' . $counts['reached'] . ')</span>' : '',
                ''
            ]
        ]];
    }

    /**
     * Get the conversations widget
     *
     * @return array Widget
     */
    protected function getConversationWidget(): array
    {
        global $form, $langs;

        $calls      = $this->getCalls($this->periodStart, $this->periodEnd);
        $incoming   = $this->getCalls($this->periodStart, $this->periodEnd, true);
        $outgoing   = $this->getCalls($this->periodStart, $this->periodEnd, false);
        $total      = (int) array_sum(array_column($calls, 'duration'));
        $comparison = (int) array_sum(array_column($this->getCalls($this->comparisonStart, $this->comparisonEnd), 'duration'));
        $numbers    = array_filter(array_unique(array_column($calls, 'number')));
        $attributed = array_filter($calls, function (stdClass $call): bool {
            return $call->fk_soc > 0;
        });

        return ['telephonyConversation' => [
            'title'       => $langs->transnoentities('TelephonyConversations'),
            'widgetName'  => $langs->transnoentities('TelephonyConversations'),
            'picto'       => 'fas fa-comments',
            'pictoColor'  => '#014751',
            'label'       => [
                $langs->transnoentities('TelephonyTotalDuration'),
                $langs->transnoentities('TelephonyAverageIncoming'),
                $langs->transnoentities('TelephonyAverageOutgoing'),
                $langs->transnoentities('TelephonyCorrespondents'),
                $form->textwithpicto($langs->transnoentities('TelephonyAttributed'), $langs->transnoentities('TelephonyAttributedDescription'))
            ],
            'content'     => [
                $this->formatDuration($total),
                $this->formatDuration($this->getAverage($incoming, 'duration')),
                $this->formatDuration($this->getAverage($outgoing, 'duration')),
                count($numbers),
                $this->formatRate(count($attributed), count($calls))
            ],
            'moreContent' => [$this->getEvolution($total, $comparison), '', '', '', '']
        ]];
    }

    /**
     * Get the calls over the period: per hour for a day, per day for a month, per week for a quarter, per month beyond
     *
     * @return array Graph
     */
    protected function getVolume(): array
    {
        global $langs;

        $nbDays   = (int) round(($this->periodFullEnd - $this->periodStart) / 86400);
        $timeZone = $this->getTimeZone();

        // Every step of the period gets its point, a day without any call is a figure as well
        $buckets = [];
        $date    = $this->periodStart;
        while ($date <= $this->periodEnd) {
            if ($nbDays <= 1) {
                $buckets[] = ['start' => $date, 'label' => (int) dol_print_date($date, '%H', $timeZone) . 'h'];
                $date     += 3600;
            } elseif ($nbDays <= 31) {
                $buckets[] = ['start' => $date, 'label' => dol_print_date($date, '%d/%m')];
                $date      = (int) dol_time_plus_duree($date, 1, 'd');
            } elseif ($nbDays <= 93) {
                $buckets[] = ['start' => $date, 'label' => $langs->transnoentities('SalesWeekOf', dol_print_date($date, '%d/%m'))];
                $date      = (int) dol_time_plus_duree($this->getWeekStart($date), 7, 'd');
            } else {
                $buckets[] = ['start' => $date, 'label' => dol_print_date($date, '%m/%Y')];
                $date      = (int) dol_time_plus_duree($date, 1, 'm');
            }
        }

        $array = $this->getOutcomeGraph('TelephonyVolume', 'chart-line', count($buckets) > 1 ? 'lines' : 'bars');
        foreach ($buckets as $index => $bucket) {
            $end = isset($buckets[$index + 1]) ? $buckets[$index + 1]['start'] - 1 : $this->periodEnd;
            // Before the first call recorded, a zero would read as a day nobody called
            if ($end < $this->firstCallDate) {
                continue;
            }
            $counts          = $this->countByOutcome($this->getCalls($bucket['start'], $end));
            $array['data'][] = [$bucket['label'], $counts['answered'], $counts['missed'], $counts['outgoing']];
        }

        return $array;
    }

    /**
     * Get the calls of the period split on a part of their date
     *
     * @param  string                $format Format of dol_print_date() giving an integer: hour or day of the week
     * @return array<int,stdClass[]>         Calls keyed by this part
     */
    protected function splitCalls(string $format): array
    {
        $timeZone = $this->getTimeZone();

        $calls = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd) as $call) {
            $calls[(int) dol_print_date($call->start, $format, $timeZone)][] = $call;
        }

        return $calls;
    }

    /**
     * Get the hours to show: the usual office hours, widened to every call of the period
     *
     * @param  int[] $hours Hours with a call
     * @return int[]        Hours, without any gap
     */
    protected function getHourRange(array $hours): array
    {
        return range(min(array_merge([8], $hours)), max(array_merge([18], $hours)));
    }

    /**
     * Get the incoming calls per hour of the day
     *
     * @return array Graph
     */
    protected function getPerHour(): array
    {
        $array = $this->getOutcomeGraph('TelephonyPerHour', 'clock', 'bars', false);

        $calls = $this->splitCalls('%H');
        foreach ($this->getHourRange(array_keys($calls)) as $hour) {
            $counts          = $this->countByOutcome($calls[$hour] ?? []);
            $array['data'][] = [$hour . 'h', $counts['answered'], $counts['missed']];
        }

        return $array;
    }

    /**
     * Get the days of the week, from the first one of the setup
     *
     * @return array<int,string> Label keyed by day, 0 for Sunday
     */
    protected function getWeekDays(): array
    {
        global $langs;

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day        = (getDolGlobalInt('MAIN_START_WEEK', 1) + $i) % 7;
            $days[$day] = $langs->transnoentities('Day' . $day);
        }

        return $days;
    }

    /**
     * Get the calls per day of the week
     *
     * @return array Graph
     */
    protected function getPerWeekDay(): array
    {
        $array = $this->getOutcomeGraph('TelephonyPerWeekDay', 'calendar-day', 'bars');
        // A single day has no week to compare
        if ($this->period == 'today') {
            return $array;
        }

        $calls = $this->splitCalls('%w');
        foreach ($this->getWeekDays() as $day => $label) {
            // The weekend only shows when it rang
            if (in_array($day, [0, 6]) && empty($calls[$day])) {
                continue;
            }
            $counts          = $this->countByOutcome($calls[$day] ?? []);
            $array['data'][] = [$label, $counts['answered'], $counts['missed'], $counts['outgoing']];
        }

        return $array;
    }

    /**
     * Get the conversations per duration
     *
     * @return array Graph
     */
    protected function getDurations(): array
    {
        global $langs;

        $limits = array_map(function (int $limit): int {
            return intdiv($limit, 60);
        }, self::DURATION_LIMITS);

        $labels = [$langs->transnoentities('TelephonyDurationUnder', $limits[0])];
        for ($i = 1; $i < count($limits); $i++) {
            $labels[] = $langs->transnoentities('TelephonyDurationBetween', $limits[$i - 1], $limits[$i]);
        }
        $labels[] = $langs->transnoentities('TelephonyDurationOver', $limits[count($limits) - 1]);

        $values = array_fill(0, count($labels), 0);
        foreach ($this->getCalls($this->periodStart, $this->periodEnd) as $call) {
            if ($call->duration <= 0) {
                continue;
            }
            $bucket = 0;
            while ($bucket < count(self::DURATION_LIMITS) && $call->duration >= self::DURATION_LIMITS[$bucket]) {
                $bucket++;
            }
            $values[$bucket]++;
        }

        $array = $this->getGraph('TelephonyDurations', 'stopwatch', 'bars', [['label' => $langs->transnoentities('TelephonyConversations'), 'color' => '#014751']]);
        foreach ($labels as $index => $label) {
            $array['data'][] = [$label, $values[$index]];
        }

        return $array;
    }

    /**
     * Tell if a line answered a call
     *
     * @param  stdClass   $call   Call
     * @param  int|string $number Number of the line, one the call rang
     * @return bool
     */
    protected function isAnsweredBy(stdClass $call, $number): bool
    {
        // The number of a group answers through the lines it rings
        return $call->lines[$number] || ($this->lines[$number]->ring_group && $call->answered);
    }

    /**
     * Get the figures of each line of the selected scope over the period
     *
     * A line rung along with others has not missed the call one of them answered: it is counted apart.
     *
     * @return array<int|string,array<string,int>> Figures keyed by number of line, the busiest first
     */
    protected function getLineFigures(): array
    {
        $empty   = ['received' => 0, 'answered' => 0, 'elsewhere' => 0, 'missed' => 0, 'ring' => 0, 'made' => 0, 'reached' => 0, 'duration' => 0];
        $figures = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd) as $call) {
            foreach (array_keys($call->lines) as $number) {
                if ($this->scopeLines !== null && !in_array((string) $number, $this->scopeLines, true)) {
                    continue;
                }

                $row      = $figures[$number] ?? $empty;
                $answered = $this->isAnsweredBy($call, $number);
                if ($call->incoming) {
                    $row['received']++;
                    $row['answered']  += $answered ? 1 : 0;
                    $row['elsewhere'] += !$answered && $call->answered ? 1 : 0;
                    $row['missed']    += $call->missed ? 1 : 0;
                    $row['ring']      += $answered ? $call->ring : 0;
                } else {
                    $row['made']++;
                    $row['reached'] += $call->answered ? 1 : 0;
                }
                $row['duration'] += $answered ? $call->duration : 0;

                $figures[$number] = $row;
            }
        }

        uasort($figures, function (array $first, array $second): int {
            return ($second['received'] + $second['made']) <=> ($first['received'] + $first['made']);
        });

        return $figures;
    }

    /**
     * Get the calls per line
     *
     * @return array Graph
     */
    protected function getPerLine(): array
    {
        $array = $this->getOutcomeGraph('TelephonyPerLine', 'phone-square', 'bars');

        foreach (array_slice($this->getLineFigures(), 0, self::LINE_GRAPH_LIMIT, true) as $number => $figures) {
            $array['data'][] = [$this->getLineLabel((string) $number), $figures['answered'], $figures['missed'], $figures['made']];
        }

        return $array;
    }

    /**
     * Get the calls per service, shown from two services up
     *
     * As for the lines, a service rung along with others neither answered nor missed the call one of them took.
     *
     * @return array Graph
     */
    protected function getPerService(): array
    {
        $array = $this->getOutcomeGraph('TelephonyPerService', 'building', 'bars');

        $calls = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd) as $call) {
            $services = [];
            foreach ($call->lines as $number => $answeredHere) {
                if ($this->scopeLines === null || in_array((string) $number, $this->scopeLines, true)) {
                    $line = $this->lines[$number];
                    // The number of a group answers through the lines it rings
                    $services[$line->service] = !empty($services[$line->service]) || $answeredHere || ($line->ring_group && $call->answered);
                }
            }
            foreach ($services as $service => $answered) {
                $calls[$service] = $calls[$service] ?? [];
                if ($answered || !$call->incoming || !$call->answered) {
                    $calls[$service][] = $call;
                }
            }
        }
        unset($calls['']);

        if (count($calls) < 2) {
            return $array;
        }

        ksort($calls);
        foreach ($calls as $service => $serviceCalls) {
            $counts          = $this->countByOutcome($serviceCalls);
            $array['data'][] = [(string) $service, $counts['answered'], $counts['missed'], $counts['outgoing']];
        }

        return $array;
    }

    /**
     * Get the share of the incoming calls answered, month after month
     *
     * @return array Graph
     */
    protected function getAnswerRateEvolution(): array
    {
        global $langs;

        $array = $this->getGraph('TelephonyAnswerRate', 'percentage', 'lines', [['label' => $langs->transnoentities('TelephonyAnswerRateInPercent'), 'color' => self::COLOR_ANSWERED]]);

        $data = [];
        foreach ($this->getMonthBuckets() as $month) {
            $counts = $this->countByOutcome($this->getCalls((int) $month['start'], (int) $month['end'], true));
            $total  = $counts['answered'] + $counts['missed'];
            // A month without any call has no rate: a 0 % would read as a disaster
            if ($total > 0) {
                $data[] = [$month['label'], (int) round($counts['answered'] / $total * 100)];
            }
        }

        // A single month is no evolution
        if (count($data) > 1) {
            $array['data'] = $data;
        }

        return $array;
    }

    /**
     * Get the numbers not reached since their last missed call of the period
     *
     * @return stdClass[] Numbers: id of the last call, number, fk_soc, soc_name, soc_alias, fk_contact, contact_lastname,
     *                    contact_firstname, lines, nb, last, events, opportunity (see loadCallerOpportunities()), remote (see
     *                    loadRemoteCallers()), the latest first
     */
    protected function getNumbersToCallBack(): array
    {
        $numbers = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd, true) as $call) {
            if (!$call->missed || $call->number === '' || $this->getCallBackDelay($call) >= 0) {
                continue;
            }
            if (!isset($numbers[$call->number])) {
                $numbers[$call->number] = (object) [
                    'id'                => 0,
                    'number'            => $call->number,
                    'fk_soc'            => 0,
                    'soc_name'          => '',
                    'soc_alias'         => '',
                    'fk_contact'        => 0,
                    'contact_lastname'  => '',
                    'contact_firstname' => '',
                    'lines'             => [],
                    'nb'                => 0,
                    'last'              => 0,
                    'events'            => [],
                    'opportunity'       => null,
                    'remote'            => null
                ];
            }
            $row = $numbers[$call->number];
            // The calls come oldest first: the third party and the contact are the ones the latest call was given to
            if ($call->fk_soc > 0) {
                $row->fk_soc    = $call->fk_soc;
                $row->soc_name  = $call->soc_name;
                $row->soc_alias = $call->soc_alias;
            }
            if ($call->fk_contact > 0) {
                $row->fk_contact        = $call->fk_contact;
                $row->contact_lastname  = $call->contact_lastname;
                $row->contact_firstname = $call->contact_firstname;
            }
            $row->id      = $call->id;
            $row->lines  += $call->lines;
            $row->events += $call->events;
            $row->last    = max($row->last, $call->start);
            $row->nb++;
        }

        uasort($numbers, function (stdClass $first, stdClass $second): int {
            return $second->last <=> $first->last;
        });

        return $numbers;
    }

    /**
     * Load the opportunity of the callers who are not a contact: it tells who calls, alone or under the third party
     *
     * @param  stdClass[] $rows Numbers of getNumbersToCallBack()
     * @return void
     */
    protected function loadCallerOpportunities(array $rows): void
    {
        global $user;

        $unknown = array_filter($rows, function (stdClass $row): bool {
            return $row->fk_contact <= 0;
        });
        if (empty($unknown) || !isModEnabled('project') || !$user->hasRight('projet', 'lire')) {
            return;
        }

        $phoneCall     = new ReedcrmPhoneCall($this->db);
        $opportunities = $phoneCall->findOpportunities(array_column($unknown, 'number'), reedcrm_get_readable_projects_sql($user));
        foreach ($unknown as $row) {
            $opportunity = $opportunities[$row->number] ?? null;
            // The opportunity of another third party would contradict the one the number belongs to
            if ($opportunity !== null && ($row->fk_soc <= 0 || in_array($opportunity->fk_soc, [0, $row->fk_soc]))) {
                $row->opportunity = $opportunity;
            }
        }
    }

    /**
     * Ask another Dolibarr for the callers nothing is known of here
     *
     * @param  stdClass[] $rows Numbers of getNumbersToCallBack(), their opportunities loaded
     * @return void
     */
    protected function loadRemoteCallers(array $rows): void
    {
        global $user;

        $remoteCaller = new ReedcrmRemoteCaller();
        if (!$remoteCaller->isEnabled() || !$user->hasRight('societe', 'lire') || !$user->hasRight('societe', 'client', 'voir')) {
            return;
        }

        $unknown = array_filter($rows, function (stdClass $row): bool {
            return $row->fk_soc <= 0 && $row->fk_contact <= 0 && $row->opportunity === null;
        });
        $callers = $remoteCaller->find(array_column($unknown, 'number'));
        foreach ($unknown as $row) {
            if (isset($callers[$row->number])) {
                $row->remote       = $callers[$row->number];
                $row->remote->name = $remoteCaller->getName();
            }
        }
    }

    /**
     * Get the callers an event of a third party or of an opportunity may answer, for the event form
     *
     * @param  int        $socId  Third party the event belongs to, 0 for none
     * @param  int        $callId Call the form was opened from, 0 for none
     * @param  string     $phone  Phone typed on the opportunity the event belongs to
     * @return stdClass[]         Callers: id of the last call, requested (the form was opened from one of its calls),
     *                            number, marketing (see ReedcrmPhoneCall::isMarketingNumber()), contact, lines, nb,
     *                            last, the latest first
     */
    public function getMissedCallersOf(int $socId, int $callId = 0, string $phone = ''): array
    {
        global $conf;

        $this->periodStart = (int) dol_time_plus_duree($this->now, -self::EVENT_FORM_DAYS, 'd');
        $this->periodEnd   = $this->now;

        $scope = [];
        if ($socId > 0) {
            $scope[] = '(fk_soc = ' . $socId . " AND date_start >= '" . $this->db->idate($this->periodStart) . "')";
        }
        $number = ReedcrmPhoneCall::normalizeNumber($phone);
        if (strlen($number) >= ReedcrmPhoneCall::MATCH_DIGITS) {
            $scope[] = "(other_number = '" . $this->db->escape($number) . "' AND date_start >= '" . $this->db->idate($this->periodStart) . "')";
        }
        if ($callId > 0) {
            $scope[] = 'rowid = ' . $callId;
        }
        if (empty($scope)) {
            return [];
        }

        $sql  = 'SELECT other_number, MIN(date_start) AS first_call, MAX(rowid = ' . $callId . ') AS requested FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . " AND direction = '" . $this->db->escape(ReedcrmPhoneCall::DIRECTION_IN) . "'";
        $sql .= " AND other_number <> '' AND (" . implode(' OR ', $scope) . ')';
        $sql .= ' GROUP BY other_number';

        $numbers = [];
        $resql   = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $numbers[(string) $obj->other_number] = !empty($obj->requested);
            // The list the form was opened from may go further back
            $this->periodStart = min($this->periodStart, (int) $this->db->jdate($obj->first_call));
        }
        if (empty($numbers)) {
            return [];
        }

        $phoneCall   = new ReedcrmPhoneCall($this->db);
        $this->lines = $phoneCall->getLines();
        // The numbers made of digits only became integers as keys
        $this->loadPhoneCalls($this->periodStart, array_map('strval', array_keys($numbers)));

        // Opened from a call somebody answered, the form is about that conversation, not about the missed calls of its number
        $isMissed = true;
        foreach ($this->phoneCalls as $call) {
            $isMissed = $isMissed && ($call->id !== $callId || $call->missed);
        }

        return array_values(array_map(function (stdClass $row) use ($numbers, $isMissed): stdClass {
            return (object) [
                'id'        => $row->id,
                'requested' => $isMissed && $numbers[$row->number],
                'number'    => $this->getReadableNumber($row->number),
                'marketing' => ReedcrmPhoneCall::isMarketingNumber($row->number),
                'contact'   => trim($row->contact_firstname . ' ' . $row->contact_lastname),
                'lines'     => $this->getLineLabels($row),
                'nb'        => $row->nb,
                'last'      => $row->last
            ];
        }, $this->getNumbersToCallBack()));
    }

    /**
     * Get what the incoming calls became, for the call list of the missed calls: the lines never disagree with this page
     *
     * @param  int      $from    Timestamp of the first call read
     * @param  string[] $numbers Numbers of the callers, all of them when empty
     * @return array{callers: stdClass[], states: string[]} Callers to call back, see getNumbersToCallBack(), and state of
     *                                                      each call by id: open, missed or answered
     */
    public function getMissedCallsOutcome(int $from, array $numbers = []): array
    {
        $phoneCall         = new ReedcrmPhoneCall($this->db);
        $this->lines       = $phoneCall->getLines();
        $this->periodStart = $from;
        $this->periodEnd   = $this->now;
        $this->loadPhoneCalls($from, $numbers);

        $states = [];
        foreach ($this->phoneCalls as $call) {
            $states[$call->id] = $call->open ? 'open' : ($call->missed ? 'missed' : 'answered');
        }

        return ['callers' => $this->getNumbersToCallBack(), 'states' => $states];
    }

    /**
     * Get who made these calls, named as the callers to call back are, for the lines of a call list
     *
     * @param  int[]      $callIds Row ids of the calls
     * @return stdClass[]          Callers keyed by call id: number, start, fk_soc, soc_name, fk_contact, contact_lastname,
     *                             contact_firstname, opportunity (see loadCallerOpportunities()), remote (see loadRemoteCallers())
     */
    public function getCallersOf(array $callIds): array
    {
        global $conf;

        $callIds = array_filter(array_map('intval', $callIds));
        if (empty($callIds)) {
            return [];
        }

        $sql  = 'SELECT c.rowid, c.other_number, c.date_start, c.fk_soc, s.nom AS soc_name';
        $sql .= ', sp.rowid AS fk_contact, sp.lastname AS contact_lastname, sp.firstname AS contact_firstname';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = c.fk_soc';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'socpeople AS sp ON sp.rowid = c.fk_contact AND ' . ReedcrmPhoneCall::getPersonSql('sp');
        $sql .= ' WHERE c.entity = ' . ((int) $conf->entity) . ' AND c.rowid IN (' . implode(',', $callIds) . ')';

        $resql = $this->db->query($sql);
        if (!$resql) {
            dol_syslog(__METHOD__ . ' ' . $this->db->lasterror(), LOG_ERR);
            return [];
        }

        $callers = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $callers[(int) $obj->rowid] = (object) [
                'number'            => (string) $obj->other_number,
                'start'             => (int) $this->db->jdate($obj->date_start),
                'fk_soc'            => (int) $obj->fk_soc,
                'soc_name'          => (string) $obj->soc_name,
                'fk_contact'        => (int) $obj->fk_contact,
                'contact_lastname'  => (string) $obj->contact_lastname,
                'contact_firstname' => (string) $obj->contact_firstname,
                'opportunity'       => null,
                'remote'            => null
            ];
        }
        $this->db->free($resql);

        $this->loadCallerOpportunities($callers);
        $this->loadRemoteCallers($callers);

        return $callers;
    }

    /**
     * Get a number as it is read, its digits in pairs, for a plain text
     *
     * @param  string $number Number as recorded
     * @return string         Number, without any markup
     */
    protected function getReadableNumber(string $number): string
    {
        return dol_string_nohtmltag(dol_print_phone($this->getDialedNumber($number), 'FR', 0, 0, '', ' '));
    }

    /**
     * Get the labels of the lines a caller rang
     *
     * @param  stdClass $row Number of getNumbersToCallBack()
     * @return string        Labels
     */
    protected function getLineLabels(stdClass $row): string
    {
        return implode(', ', array_map(function ($number): string {
            return $this->getLineLabel((string) $number);
        }, array_keys($row->lines)));
    }

    /**
     * Tell whether the user may read an event linked to a call
     *
     * @param  stdClass $event Event of loadCallEvents()
     * @return bool            True when the event is the user's own, or with the right on every event
     */
    protected function canReadEvent(stdClass $event): bool
    {
        global $user;

        return $user->hasRight('agenda', 'allactions', 'read') || in_array((int) $user->id, [$event->owner_id, $event->author_id], true);
    }

    /**
     * Get the event planned to call a missed caller back: the first one still to do
     *
     * @param  stdClass $row Number of getNumbersToCallBack()
     * @return string        HTML, its badge closing the event, empty when nothing is planned
     */
    protected function getPlannedEvent(stdClass $row): string
    {
        global $langs, $user;

        $planned = array_filter($row->events, function (stdClass $event): bool {
            return $event->percent >= 0 && $event->percent < 100;
        });
        if (empty($planned)) {
            return '';
        }
        uasort($planned, function (stdClass $first, stdClass $second): int {
            return $first->datep <=> $second->datep;
        });
        $event = reset($planned);

        $state = reedcrm_get_relaunch_row_state(['percent' => $event->percent, 'datep' => $event->datep], $this->now);
        $badge = $langs->transnoentities($state['key']);
        if (reedcrm_user_can_edit_relaunch($user, $event->author_id, $event->owner_id)) {
            // Closed from here, the call leaves the list: the page is loaded again (event_quick_close.js)
            $badge = '<span class="badge ' . $state['css'] . ' reedcrm-quick-close-trigger reedcrm-quick-close-trigger-reload" data-event-id="' . $event->id . '"'
                . ' data-event-label="' . dol_escape_htmltag($event->label) . '" data-event-type="' . dol_escape_htmltag($event->type_code) . '"'
                . ' title="' . dol_escape_htmltag($langs->transnoentities('QuickCloseEventTooltip')) . '">' . $badge . '<i class="fas fa-check-circle reedcrm-quick-close-icon"></i></span>';
        } else {
            $badge = '<span class="badge ' . $state['css'] . '">' . $badge . '</span>';
        }

        $date = dol_print_date($event->datep, 'dayhour', $this->getTimeZone());
        // The subject of an event is for those who may read it, the others only see that somebody is on it
        if ($this->canReadEvent($event)) {
            $date = '<a href="' . DOL_URL_ROOT . '/comm/action/card.php?id=' . $event->id . '" title="' . dol_escape_htmltag($event->label) . '">' . $date . '</a>';
        }

        $html  = '<div class="reedcrm-callback-event">' . $badge . ' <span>' . $date . '</span>';
        $html .= $event->owner_id > 0 ? $this->getUser($event->owner_id)->getNomUrl(-2) : '';
        $html .= count($planned) > 1 ? '<span class="opacitymedium">+' . (count($planned) - 1) . '</span>' : '';

        return $html . '</div>';
    }

    /**
     * Get the number of a correspondent, a click dials it
     *
     * @param  string $number Number in international format, digits only
     * @param  int    $socId  Third party the number belongs to, 0 for none
     * @return string         HTML, with the badge of a number selling by phone
     */
    protected function getNumberLink(string $number, int $socId): string
    {
        // AC_TEL dials the number. The shortcut the core may add beside it creates an event the call knows nothing of
        $link  = dol_print_phone($this->getDialedNumber($number), 'FR', 0, $socId, 'AC_TEL');
        $link  = preg_replace('#\s*<a href="[^"]*/comm/action/card\.php\?action=create[^"]*">.*?</a>#s', '', $link);
        $badge = ReedcrmPhoneCall::getMarketingBadge($number);

        return $link . ($badge !== '' ? '<br>' . $badge : '');
    }

    /**
     * Get the third party and the contact a number belongs to, or the opportunity it was typed on, or who another Dolibarr
     * says it is
     *
     * @param  stdClass $row Number of getNumbersToCallBack()
     * @return string        HTML, '-' for an unknown number
     */
    protected function getCallerLinks(stdClass $row): string
    {
        global $langs, $user;

        $links = [];
        if ($row->fk_soc > 0 && $user->hasRight('societe', 'lire')) {
            $links[] = $this->getNamedSocietyLink($row->fk_soc, $row->soc_name, $row->soc_alias);
        }
        $contactLink = $this->getContactLink($row);
        if ($contactLink !== '') {
            $links[] = $contactLink;
        }
        if ($row->opportunity !== null) {
            if ($row->fk_soc <= 0 && $row->opportunity->fk_soc > 0 && $user->hasRight('societe', 'lire')) {
                $links[] = $this->getNamedSocietyLink($row->opportunity->fk_soc, $row->opportunity->soc_name, $row->opportunity->soc_alias);
            }
            $links = array_merge($links, $this->getOpportunityLinks($row->opportunity));
        }
        if ($row->remote !== null) {
            $links[] = '<a href="' . dol_escape_htmltag($row->remote->url) . '" target="_blank" rel="noopener noreferrer" title="' . dol_escape_htmltag($row->remote->label) . '">' . img_picto('', 'fa-external-link-alt', 'class="paddingright"') . dol_escape_htmltag(dol_trunc($row->remote->label, 28)) . '</a>';
            $links[] = '<span class="opacitymedium">' . $langs->trans('RemoteCallerKnownBy', $row->remote->name) . '</span>';
        }

        if (empty($links)) {
            // Callers often say who they are: saved here, they get their calls, those received and those to come
            $createLink = ReedcrmPhoneCall::getUnknownCallerLinks($row->number, dol_buildpath('/reedcrm/view/telephony_dashboard.php', 1));

            return $createLink !== '' ? $createLink : '-';
        }

        return implode('<br>', $links);
    }

    /**
     * Get the link of the contact a number belongs to
     *
     * @param  stdClass $row Call, or number of getNumbersToCallBack()
     * @return string        HTML, empty without a contact or without the right to read it
     */
    protected function getContactLink(stdClass $row): string
    {
        global $user;

        if ($row->fk_contact <= 0 || !$user->hasRight('societe', 'contact', 'lire')) {
            return '';
        }

        $contact            = new Contact($this->db);
        $contact->id        = $row->fk_contact;
        $contact->lastname  = $row->contact_lastname;
        $contact->firstname = $row->contact_firstname;

        return $contact->getNomUrl(1, '', 0, '', -1, 24);
    }

    /**
     * Get the link of a third party followed by its alternative name, often the one it is known by on the phone
     *
     * @param  int    $socId Id of the third party
     * @param  string $name  Name of the third party
     * @param  string $alias Alternative name, left out when the name already holds it
     * @return string        HTML
     */
    protected function getNamedSocietyLink(int $socId, string $name, string $alias): string
    {
        $link  = $this->getSocietyLink($socId, $name);
        $alias = trim($alias);
        if ($socId <= 0 || $alias === '' || stripos(dol_string_unaccent($name), dol_string_unaccent($alias)) !== false) {
            return $link;
        }

        return '<span class="reedcrm-soc-named">' . $link . ' <span class="opacitymedium reedcrm-soc-alias" title="' . dol_escape_htmltag($alias) . '">(' . dol_escape_htmltag($alias) . ')</span></span>';
    }

    /**
     * Get the links of the opportunity a number was typed on, with who it is about
     *
     * @param  stdClass $opportunity Opportunity of ReedcrmPhoneCall::findOpportunities()
     * @return string[]              HTML of each line
     */
    protected function getOpportunityLinks(stdClass $opportunity): array
    {
        global $langs;

        $project         = new Project($this->db);
        $project->id     = $opportunity->id;
        $project->ref    = $opportunity->ref;
        $project->title  = $opportunity->title;
        $project->public = $opportunity->public;
        $project->status = $opportunity->status;
        $project->statut = $opportunity->status;

        $others = $opportunity->nb > 1 ? ' <span class="opacitymedium" title="' . dol_escape_htmltag($langs->transnoentities('TelephonyOtherOpportunities', $opportunity->nb - 1)) . '">+' . ($opportunity->nb - 1) . '</span>' : '';

        if ($opportunity->contact === '') {
            return [$project->getNomUrl(1) . ' <span title="' . dol_escape_htmltag($opportunity->title) . '">' . dol_escape_htmltag(dol_trunc($opportunity->title, 20)) . '</span>' . $others];
        }

        return [
            img_picto('', 'fa-user', 'class="paddingright"') . '<span title="' . dol_escape_htmltag($opportunity->contact) . '">' . dol_escape_htmltag(dol_trunc($opportunity->contact, 28)) . '</span>',
            $project->getNomUrl(1) . $others
        ];
    }

    /**
     * Get what was done and what is planned for a missed caller, with the buttons adding an event
     *
     * A known third party or opportunity gets the relaunch widget of the lists and of the cards, an unknown number the
     * button of the todo board: a task to do, tied to nothing yet. Both open the quick event form in the side modal of
     * the page.
     *
     * @param  stdClass $row Number of getNumbersToCallBack()
     * @return string        HTML, empty without the rights
     */
    protected function getCallerEvents(stdClass $row): string
    {
        global $langs, $user;

        if (!isModEnabled('agenda')) {
            return '';
        }

        $planned  = $this->getPlannedEvent($row);
        $lastCall = dol_print_date($row->last, 'dayhour', $this->getTimeZone());
        // The form links its event to the call: done, the event takes the caller out of the list
        $query    = ['phone_call_id' => $row->id, 'actioncode' => 'AC_TEL'];
        if ($row->fk_contact > 0 && $user->hasRight('societe', 'contact', 'lire')) {
            $query['contactid'] = [$row->fk_contact];
        }

        $target = [];
        if ($row->fk_soc > 0 && $user->hasRight('societe', 'lire')) {
            $target = ['socid' => $row->fk_soc];
        } elseif ($row->opportunity !== null) {
            $target = ['projectId' => $row->opportunity->id];
        }
        if (!empty($target)) {
            $subject = $langs->transnoentities('TelephonyCallBackSubject', $lastCall);

            return $planned . reedcrm_render_relaunch_widget($target + [
                'extraQuery' => '&' . http_build_query($query + ['title' => $subject, 'reminder_title' => $subject])
            ]);
        }

        if (!$user->hasRight('agenda', 'myactions', 'create') || !$user->hasRight('reedcrm', 'eventpro', 'read') || !$user->hasRight('reedcrm', 'eventpro', 'write')) {
            return $planned;
        }

        $url = dol_buildpath('/reedcrm/view/procard.php', 1) . '?' . http_build_query($query + [
            'from_type'        => 'project',
            'from_id'          => 0,
            'task'             => 1,
            'event_percentage' => 0,
            'event_user_id'    => (int) $user->id,
            'title'            => $langs->transnoentities('TelephonyCallBackNumberSubject', $this->getReadableNumber($row->number), $lastCall)
        ]);
        $label = dol_escape_htmltag($langs->transnoentities('NewTask'));

        return $planned . '<button type="button" class="reedcrm-callback-add reedcrm-card-modal-open" data-modal-url="' . dol_escape_htmltag($url) . '" title="' . $label . '" aria-label="' . $label . '"><i class="fas fa-plus"></i></button>';
    }

    /**
     * Get the missed callers not reached since
     *
     * @return array List
     */
    protected function getToCallBackList(): array
    {
        $rows = array_slice($this->getNumbersToCallBack(), 0, self::CALL_BACK_LIMIT, true);
        $this->loadCallerOpportunities($rows);
        $this->loadRemoteCallers($rows);

        $data = [];
        foreach ($rows as $row) {
            $lines = dol_escape_htmltag($this->getLineLabels($row));

            $data[] = [
                'Ref'        => ['value' => $this->getNumberLink($row->number, $row->fk_soc)],
                'ThirdParty' => ['value' => $this->getCallerLinks($row), 'morecss' => 'left reedcrm-caller'],
                'Lines'      => ['value' => $lines, 'morecss' => 'left', 'moreAttr' => ' title="' . $lines . '"'],
                'Attempts'   => ['value' => $row->nb],
                'LastCall'   => ['value' => dol_print_date($row->last, 'dayhour', $this->getTimeZone())],
                'Waiting'    => ['value' => $this->formatWaiting($this->now - $row->last)],
                'Events'     => ['value' => $this->getCallerEvents($row), 'morecss' => 'reedcrm-callback-events']
            ];
        }

        return $this->getList('TelephonyToCallBack', 'phone-slash', [
            'Ref'        => 'TelephonyNumber',
            'ThirdParty' => 'TelephonyKnownCaller',
            'Lines'      => 'TelephonyLineCalled',
            'Attempts'   => 'TelephonyAttempts',
            'LastCall'   => 'TelephonyLastCall',
            'Waiting'    => 'SalesWaitingFor',
            'Events'     => 'Events'
        ], $data);
    }

    /**
     * Get the time a caller has been waiting for, in days beyond one day
     *
     * @param  int    $seconds Time elapsed
     * @return string          HTML of the delay
     */
    protected function formatWaiting(int $seconds): string
    {
        global $langs;

        if ($seconds < 86400) {
            return $this->formatDuration(max(1, $seconds));
        }

        return '<span class="badge badge-status8">' . $langs->transnoentities('SalesNbDays', intdiv($seconds, 86400)) . '</span>';
    }

    /**
     * Get the incoming calls per day of the week and per hour, the darker the busier
     *
     * @return array List
     */
    protected function getBusyHoursList(): array
    {
        global $langs;

        $timeZone = $this->getTimeZone();

        $calls = [];
        $hours = [];
        $max   = 0;
        foreach ($this->getCalls($this->periodStart, $this->periodEnd, true) as $call) {
            $day                  = (int) dol_print_date($call->start, '%w', $timeZone);
            $hour                 = (int) dol_print_date($call->start, '%H', $timeZone);
            $hours[$hour]         = $hour;
            $calls[$day][$hour][] = $call;
            $max                  = max($max, count($calls[$day][$hour]));
        }

        $labels = ['Ref' => 'TelephonyWeekDay'];
        $data   = [];
        foreach ($this->getWeekDays() as $day => $label) {
            // The hours of a single day are on the graph already
            if ($max == 0 || $this->period == 'today' || (in_array($day, [0, 6]) && empty($calls[$day]))) {
                continue;
            }

            $row = ['Ref' => ['value' => $label]];
            foreach ($this->getHourRange($hours) as $hour) {
                $labels['Hour' . $hour] = $hour . 'h';

                $counts = $this->countByOutcome($calls[$day][$hour] ?? []);
                $title  = $langs->transnoentities('TelephonyBusyHoursCell', $label, $hour, $counts['incoming'], $counts['missed']);

                $row['Hour' . $hour] = [
                    'value'    => $counts['incoming'] ?: '',
                    'morecss'  => 'reedcrm-heat reedcrm-heat--' . (int) ceil($counts['incoming'] / $max * 5),
                    'moreAttr' => ' title="' . dol_escape_htmltag($title) . '"'
                ];
            }
            $data[] = $row;
        }

        return $this->getList('TelephonyBusyHours', 'th', $labels, $data);
    }

    /**
     * Get the figures of each line
     *
     * @return array List
     */
    protected function getLineBoardList(): array
    {
        $data = [];
        foreach ($this->getLineFigures() as $number => $figures) {
            $answered = $figures['answered'] + $figures['elsewhere'];

            $data[] = [
                'Ref'       => ['value' => dol_escape_htmltag($this->getLineLabel((string) $number))],
                'Service'   => ['value' => dol_escape_htmltag($this->lines[$number]->service) ?: '-', 'morecss' => 'left'],
                'Received'  => ['value' => $figures['received']],
                'Answered'  => ['value' => $figures['answered']],
                'Elsewhere' => ['value' => $figures['elsewhere']],
                'Missed'    => ['value' => $figures['missed']],
                'Rate'      => ['value' => $this->formatRate($answered, $answered + $figures['missed'])],
                'Ring'      => ['value' => $this->formatDuration($figures['answered'] > 0 ? (int) round($figures['ring'] / $figures['answered']) : 0)],
                'Made'      => ['value' => $figures['made']],
                'Reached'   => ['value' => $this->formatRate($figures['reached'], $figures['made'])],
                'Duration'  => ['value' => $this->formatDuration($figures['duration'])]
            ];
        }

        return $this->getList('TelephonyLineBoard', 'list', [
            'Ref'       => 'TelephonyLine',
            'Service'   => 'TelephonyService',
            'Received'  => 'TelephonyReceived',
            'Answered'  => 'TelephonyAnsweredByLine',
            'Elsewhere' => 'TelephonyAnsweredElsewhere',
            'Missed'    => 'TelephonyMissed',
            'Rate'      => 'TelephonyAnswerRateShort',
            'Ring'      => 'TelephonyRing',
            'Made'      => 'TelephonyMade',
            'Reached'   => 'TelephonyReached',
            'Duration'  => 'TelephonyTotalDuration'
        ], $data);
    }

    /**
     * Get how a call ended, seen from the lines of the selected scope
     *
     * @param  stdClass $call Call
     * @return string[]       Translation key of the outcome, css class of its badge
     */
    protected function getCallOutcome(stdClass $call): array
    {
        if ($call->open && $call->talk_end == 0) {
            return ['TelephonyOutcomeOngoing', 'badge-status1'];
        }
        if (!$call->incoming) {
            return $call->answered ? ['TelephonyOutcomeReached', 'badge-status4'] : ['TelephonyOutcomeNotReached', 'badge-status5'];
        }
        if (!$call->answered) {
            return ['TelephonyOutcomeMissed', 'badge-status8'];
        }

        foreach (array_keys($call->lines) as $number) {
            if (($this->scopeLines === null || in_array((string) $number, $this->scopeLines, true)) && $this->isAnsweredBy($call, $number)) {
                return ['TelephonyOutcomeAnswered', 'badge-status4'];
            }
        }

        return ['TelephonyOutcomeElsewhere', 'badge-status5'];
    }

    /**
     * Get what followed a call: how its missed caller was reached, or that nobody did yet, then the events telling about it
     *
     * @param  stdClass $call Call, its opportunity loaded
     * @return string         HTML, the button adding an event first
     */
    protected function getCallFollowUp(stdClass $call): string
    {
        global $langs;

        $lines   = [];
        $planned = $this->getPlannedEvent($call);
        if ($call->missed && $call->number !== '') {
            $delay = $this->getCallBackDelay($call);
            if ($delay >= 0) {
                $elapsed = $delay < 86400 ? $this->formatDuration(max(1, $delay)) : $langs->transnoentities('SalesNbDays', intdiv($delay, 86400));
                $lines[] = '<span>' . dol_escape_htmltag($langs->transnoentities('TelephonyFollowUp' . $this->getCallBackWay($call, $delay), $elapsed)) . '</span>';
            } elseif ($planned === '') {
                $lines[] = '<span class="badge badge-status1">' . $langs->trans('TelephonyFollowUpToCallBack') . '</span>';
            }
        }
        if ($planned !== '') {
            $lines[] = $planned;
        }

        foreach ($call->events as $event) {
            // The one planned is told above. What an event says is for those who may read it
            if (($event->percent >= 0 && $event->percent < 100) || !$this->canReadEvent($event)) {
                continue;
            }
            // The title the form suggested only repeats the date of the call: what was written under it tells more
            $texts   = array_filter([$event->label === $this->getCallNoteTitle($call) && $event->note !== '' ? '' : $event->label, $event->note]);
            $text    = !empty($texts) ? reset($texts) : $langs->transnoentities('Event');
            $lines[] = '<a class="reedcrm-call-event" href="' . DOL_URL_ROOT . '/comm/action/card.php?id=' . $event->id . '" title="' . dol_escape_htmltag(dol_trunc(implode(' - ', $texts), 300)) . '">'
                . '<i class="far fa-comment-dots" aria-hidden="true"></i>' . dol_escape_htmltag(dol_trunc($text, 80)) . '</a>';
        }

        return '<div class="reedcrm-call-followed">' . $this->getCallNoteButton($call) . '<div>' . implode('<br>', $lines) . '</div></div>';
    }

    /**
     * Get the time a call took: the conversation, or how long it rang when there was none
     *
     * @param  stdClass $call Call
     * @return string         HTML, the ring of an answered call being in the tooltip
     */
    protected function getCallTime(stdClass $call): string
    {
        global $langs;

        $ring = $call->ring > 0 ? $langs->transnoentities('TelephonyRingFor', $this->formatDuration($call->ring)) : '';
        if ($call->duration > 0) {
            return '<span title="' . dol_escape_htmltag($ring) . '">' . $this->formatDuration($call->duration) . '</span>';
        }

        return $ring !== '' ? '<span class="opacitymedium">' . dol_escape_htmltag($ring) . '</span>' : '-';
    }

    /**
     * Get how a missed caller was reached
     *
     * @param  stdClass $call  Missed call
     * @param  int      $delay Delay of getCallBackDelay()
     * @return string          CalledBack, NoAnswer (called back in vain, and not reached since), CalledAgain or DealtWith
     */
    protected function getCallBackWay(stdClass $call, int $delay): string
    {
        $ways = $this->reachedBy[$call->number] ?? [];
        $way  = $ways[$call->start + $delay] ?? 'DealtWith';
        if ($way !== 'NoAnswer') {
            return $way;
        }

        foreach ($ways as $date => $nextWay) {
            if ($date > $call->start && $nextWay !== 'NoAnswer') {
                return 'CalledBack';
            }
        }

        return $way;
    }

    /**
     * Get the title suggested for the event written down from a call
     *
     * @param  stdClass $call Call
     * @return string         Title
     */
    protected function getCallNoteTitle(stdClass $call): string
    {
        global $langs;

        $title = $call->incoming ? 'TelephonyNoteReceived' : 'TelephonyNoteMade';

        return $langs->transnoentities($call->missed ? 'TelephonyCallBackSubject' : $title, dol_print_date($call->start, 'dayhour', $this->getTimeZone()));
    }

    /**
     * Get the button writing down what was said on a call: its event carries the date and the duration of the call
     *
     * @param  stdClass $call Call, its opportunity loaded
     * @return string         HTML, empty without the rights
     */
    protected function getCallNoteButton(stdClass $call): string
    {
        global $langs, $user;

        if (!isModEnabled('agenda') || !$user->hasRight('agenda', 'myactions', 'create') || !$user->hasRight('reedcrm', 'eventpro', 'read') || !$user->hasRight('reedcrm', 'eventpro', 'write')) {
            return '';
        }

        $query = ['phone_call_id' => $call->id, 'actioncode' => 'AC_TEL', 'title' => $this->getCallNoteTitle($call)];
        if ($call->fk_contact > 0 && $user->hasRight('societe', 'contact', 'lire')) {
            $query['contactid'] = [$call->fk_contact];
        }

        // What is written down for a missed call is its call back, which happens now
        if (!$call->missed) {
            $query['event_date']     = $call->start;
            $query['event_duration'] = (int) ceil($call->duration / 60);
        }

        if ($call->fk_soc > 0 && $user->hasRight('societe', 'lire')) {
            $query += ['from_type' => 'societe', 'from_id' => $call->fk_soc];
        } elseif ($call->opportunity !== null) {
            $query += ['from_type' => 'project', 'from_id' => $call->opportunity->id, 'project_id' => $call->opportunity->id];
        } else {
            $query += ['from_type' => 'project', 'from_id' => 0];
        }

        $label = dol_escape_htmltag($langs->transnoentities('TelephonyNoteCall'));

        return '<button type="button" class="reedcrm-callback-add reedcrm-card-modal-open" data-modal-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/view/procard.php', 1) . '?' . http_build_query($query)) . '"'
            . ' title="' . $label . '" aria-label="' . $label . '"><i class="fas fa-plus"></i></button>';
    }

    /**
     * Get a call in one line, for the event form opened from it
     *
     * @param  int    $callId Row id of the call
     * @return string         Text, empty for an unknown call
     */
    public function getCallSummary(int $callId): string
    {
        global $conf, $langs;

        $sql  = 'SELECT other_number, date_start FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . ' AND rowid = ' . $callId;

        $resql = $this->db->query($sql);
        $obj   = $resql ? $this->db->fetch_object($resql) : null;
        if (!$obj) {
            return '';
        }

        $phoneCall        = new ReedcrmPhoneCall($this->db);
        $this->lines      = $phoneCall->getLines();
        $this->phoneCalls = [];
        $this->loadPhoneCalls((int) $this->db->jdate($obj->date_start), [(string) $obj->other_number]);
        foreach ($this->phoneCalls as $call) {
            if ($call->id === $callId) {
                return implode(' - ', array_filter([
                    $langs->transnoentities($call->incoming ? 'TelephonyNoteReceived' : 'TelephonyNoteMade', dol_print_date($call->start, 'dayhour', $this->getTimeZone())),
                    $call->number !== '' ? $this->getReadableNumber($call->number) : $langs->transnoentities('CallerHidden'),
                    $call->duration > 0 ? $this->formatDuration($call->duration) : ''
                ]));
            }
        }

        return '';
    }

    /**
     * Get the rows of a journal of calls, the latest first
     *
     * A call is told by its lines, as every figure of the dashboard is: who was on the phone is not recorded.
     *
     * @param  stdClass[] $calls          Calls, the oldest first
     * @param  bool       $withThirdParty False on the card of a third party, which only needs to know who of its people called
     * @return array                      Rows of a list
     */
    protected function getJournalRows(array $calls, bool $withThirdParty = true): array
    {
        global $langs;

        $rows = array_map(function (stdClass $call): stdClass {
            $row              = clone $call;
            $row->opportunity = null;
            $row->remote      = null;

            return $row;
        }, array_reverse($calls));
        $this->loadCallerOpportunities($rows);
        if ($withThirdParty) {
            $this->loadRemoteCallers($rows);
        }

        $data = [];
        foreach ($rows as $row) {
            [$outcome, $badgeCss] = $this->getCallOutcome($row);

            // The lines which answered, or all those the call rang: the tooltip always has them all
            $rungLines  = $this->getLineLabels($row);
            $row->lines = array_filter($row->lines) ?: $row->lines;
            $linesTitle = $row->incoming ? $langs->transnoentities('TelephonyLinesRung', $rungLines) : $rungLines;

            if ($withThirdParty) {
                $caller = $this->getCallerLinks($row);
            } else {
                $caller = implode('<br>', array_filter(array_merge([$this->getContactLink($row)], $row->opportunity !== null ? $this->getOpportunityLinks($row->opportunity) : []))) ?: '-';
            }

            $data[] = [
                'Ref'        => ['value' => dol_print_date($row->start, 'dayhour', $this->getTimeZone())],
                'Direction'  => ['value' => $langs->trans($row->incoming ? 'TelephonyCallReceived' : 'TelephonyCallMade'), 'morecss' => 'left'],
                'Lines'      => ['value' => dol_escape_htmltag($this->getLineLabels($row)), 'morecss' => 'left reedcrm-call-lines', 'moreAttr' => ' title="' . dol_escape_htmltag($linesTitle) . '"'],
                'Number'     => ['value' => $row->number !== '' ? $this->getNumberLink($row->number, $row->fk_soc) : $langs->trans('CallerHidden'), 'morecss' => 'left'],
                'ThirdParty' => ['value' => $caller, 'morecss' => 'left reedcrm-caller'],
                'Outcome'    => ['value' => '<span class="badge ' . $badgeCss . '">' . $langs->trans($outcome) . '</span>'],
                'FollowUp'   => ['value' => $this->getCallFollowUp($row), 'morecss' => 'left reedcrm-call-follow-up'],
                'Duration'   => ['value' => $this->getCallTime($row), 'morecss' => 'left']
            ];
        }

        return $data;
    }

    /**
     * Get the columns of a journal of calls
     *
     * @param  string   $caller Title of the column telling who called
     * @return string[]         Translation keys
     */
    protected function getJournalLabels(string $caller): array
    {
        return [
            'Ref'        => 'Date',
            'Direction'  => 'TelephonyDirection',
            'Lines'      => 'TelephonyLine',
            'Number'     => 'TelephonyNumber',
            'ThirdParty' => $caller,
            'Outcome'    => 'TelephonyOutcome',
            'FollowUp'   => 'TelephonyFollowUp',
            'Duration'   => 'Duration'
        ];
    }

    /**
     * Get the calls exchanged with a third party, for its card
     *
     * @param  int   $socId Id of the third party
     * @return array        List, its data empty without a call
     */
    public function getThirdPartyJournal(int $socId): array
    {
        global $conf, $langs;

        $list = $this->getList('TelephonyThirdPartyCalls', 'phone-volume', $this->getJournalLabels('TelephonyCaller'), []);
        if ($socId <= 0) {
            return $list;
        }

        // Every call of these numbers is read: one given to nobody may be the call back of another
        $sql  = 'SELECT DISTINCT other_number FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call';
        $sql .= ' WHERE entity = ' . ((int) $conf->entity) . ' AND fk_soc = ' . $socId;

        $numbers = [];
        $resql   = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $numbers[] = (string) $obj->other_number;
        }
        if (empty($numbers)) {
            return $list;
        }

        $phoneCall        = new ReedcrmPhoneCall($this->db);
        $this->lines      = $phoneCall->getLines();
        $this->phoneCalls = [];
        $this->loadPhoneCalls($phoneCall->getFirstCallDate(), $numbers);

        // A number may be shared by several third parties
        $calls = array_filter($this->phoneCalls, function (stdClass $call) use ($socId): bool {
            return $call->fk_soc === $socId;
        });

        $list['data'] = $this->getJournalRows(array_slice($calls, -self::THIRD_PARTY_LIMIT), false);
        if (count($calls) > count($list['data'])) {
            $list['title'] = $langs->transnoentities('TelephonyThirdPartyCallsLatest', count($list['data']), count($calls));
        }

        return $list;
    }

    /**
     * Get the calls of the period one by one, the latest first
     *
     * @return array List
     */
    protected function getCallJournalList(): array
    {
        global $langs;

        $calls = $this->getCalls($this->periodStart, $this->periodEnd);
        $data  = $this->getJournalRows(array_slice($calls, -self::JOURNAL_LIMIT));
        $list  = $this->getList('TelephonyCallJournal', 'clipboard-list', $this->getJournalLabels('TelephonyKnownCaller'), $data);
        if (count($calls) > count($data)) {
            $list['title'] = $langs->transnoentities('TelephonyCallJournalLatest', count($data), count($calls));
        }

        return $list;
    }

    /**
     * Get the third parties exchanging the most calls
     *
     * @return array List
     */
    protected function getTopThirdPartiesList(): array
    {
        global $user;

        // Without the right on the third parties, the list would only hold names the user may not read
        $calls = $user->hasRight('societe', 'lire') ? $this->getCalls($this->periodStart, $this->periodEnd) : [];

        $thirdParties = [];
        foreach ($calls as $call) {
            if ($call->fk_soc > 0) {
                $thirdParties[$call->fk_soc][] = $call;
            }
        }
        uasort($thirdParties, function (array $first, array $second): int {
            return count($second) <=> count($first);
        });

        $data = [];
        foreach (array_slice($thirdParties, 0, self::LIST_LIMIT, true) as $socId => $socCalls) {
            $counts = $this->countByOutcome($socCalls);
            $data[] = [
                'Ref'      => ['value' => $this->getNamedSocietyLink((int) $socId, $socCalls[0]->soc_name, $socCalls[0]->soc_alias)],
                'Received' => ['value' => $counts['incoming']],
                'Missed'   => ['value' => $counts['missed']],
                'Made'     => ['value' => $counts['outgoing']],
                'Duration' => ['value' => $this->formatDuration((int) array_sum(array_column($socCalls, 'duration')))],
                'LastCall' => ['value' => dol_print_date((int) max(array_column($socCalls, 'start')), 'dayhour', $this->getTimeZone())]
            ];
        }

        return $this->getList('TelephonyTopThirdParties', 'building', [
            'Ref'      => 'ThirdParty',
            'Received' => 'TelephonyReceived',
            'Missed'   => 'TelephonyMissed',
            'Made'     => 'TelephonyMade',
            'Duration' => 'TelephonyTotalDuration',
            'LastCall' => 'TelephonyLastCall'
        ], $data);
    }
}
