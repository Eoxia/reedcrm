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

// Load ReedCRM libraries
require_once __DIR__ . '/reedcrmsalesindicators.class.php';
require_once __DIR__ . '/reedcrmphonecall.class.php';

/**
 * Class for ReedcrmTelephonyDashboard
 *
 * The dashboard reads the calls recorded by the Keyyo webhook, per telephone line and per service, never per person.
 * A call is what the correspondent lived: five lines ringing together, or a call forwarded to another line, are one
 * call, answered as soon as one of the lines picked up. The calls between two of our own lines are left out.
 *
 * Keyyo has no notification for a missed call: it is an incoming call that ended and that nobody picked up.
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
            $suffix = ' - ' . dol_escape_htmltag($this->getScopeValues()[$this->scope]);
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
     * @param  int  $from Timestamp of the first call to load
     * @return void
     */
    protected function loadPhoneCalls(int $from): void
    {
        global $conf;

        $sql  = 'SELECT c.group_ref, c.line_number, c.direction, c.other_number, c.fk_soc, s.nom AS soc_name, c.date_start, c.date_connect, c.date_end';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_phone_call AS c';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = c.fk_soc';
        $sql .= ' WHERE c.entity = ' . ((int) $conf->entity);
        $sql .= " AND c.date_start >= '" . $this->db->idate($from) . "'";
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
                    'incoming' => $obj->direction == ReedcrmPhoneCall::DIRECTION_IN,
                    'number'   => (string) $obj->other_number,
                    'fk_soc'   => (int) $obj->fk_soc,
                    'soc_name' => (string) $obj->soc_name,
                    'start'    => $start,
                    'connect'  => 0,
                    'talk_end' => 0,
                    'end'      => 0,
                    'open'     => false,
                    'lines'    => []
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
                $this->reachedAt[$call->number][] = $call->start;
            }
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
     * Get the delay after which a missed caller was reached, called back or answered on a new attempt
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
        if (strlen($number) == 11 && strpos($number, '33') === 0) {
            return '0' . substr($number, 2);
        }

        return (strlen($number) >= ReedcrmPhoneCall::MATCH_DIGITS ? '+' : '') . $number;
    }

    /**
     * Get the label of a line, its number when the setup gives it none
     *
     * @param  string $number Number of the line
     * @return string         Label
     */
    protected function getLineLabel(string $number): string
    {
        $label = $this->lines[$number]->label ?? '';
        if ($label !== '') {
            return $label;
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
        $workingDays = reedcrm_sales_count_working_days($this->periodStart, $this->periodEnd);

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
            foreach ($call->lines as $number => $answeredHere) {
                if ($this->scopeLines !== null && !in_array((string) $number, $this->scopeLines, true)) {
                    continue;
                }

                $row = $figures[$number] ?? $empty;
                // The number of a group answers through the lines it rings
                $answered = $answeredHere || ($this->lines[$number]->ring_group && $call->answered);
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
     * @return array Graph
     */
    protected function getPerService(): array
    {
        $array = $this->getOutcomeGraph('TelephonyPerService', 'building', 'bars');

        $calls = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd) as $call) {
            $services = [];
            foreach (array_keys($call->lines) as $number) {
                if ($this->scopeLines === null || in_array((string) $number, $this->scopeLines, true)) {
                    $services[$this->lines[$number]->service] = true;
                }
            }
            foreach (array_keys($services) as $service) {
                $calls[$service][] = $call;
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
     * @return stdClass[] Numbers: number, fk_soc, soc_name, lines, nb, last, the latest first
     */
    protected function getNumbersToCallBack(): array
    {
        $numbers = [];
        foreach ($this->getCalls($this->periodStart, $this->periodEnd, true) as $call) {
            if (!$call->missed || $call->number === '' || $this->getCallBackDelay($call) >= 0) {
                continue;
            }
            if (!isset($numbers[$call->number])) {
                $numbers[$call->number] = (object) ['number' => $call->number, 'fk_soc' => 0, 'soc_name' => '', 'lines' => [], 'nb' => 0, 'last' => 0];
            }
            $row           = $numbers[$call->number];
            $row->fk_soc   = $call->fk_soc ?: $row->fk_soc;
            $row->soc_name = $call->soc_name ?: $row->soc_name;
            $row->lines   += $call->lines;
            $row->last     = max($row->last, $call->start);
            $row->nb++;
        }

        uasort($numbers, function (stdClass $first, stdClass $second): int {
            return $second->last <=> $first->last;
        });

        return $numbers;
    }

    /**
     * Get the missed callers not reached since
     *
     * @return array List
     */
    protected function getToCallBackList(): array
    {
        global $user;

        $data = [];
        foreach (array_slice($this->getNumbersToCallBack(), 0, self::CALL_BACK_LIMIT, true) as $row) {
            $lines = dol_escape_htmltag(implode(', ', array_map(function ($number): string {
                return $this->getLineLabel((string) $number);
            }, array_keys($row->lines))));

            $data[] = [
                'Ref'        => ['value' => dol_print_phone($this->getDialedNumber($row->number), 'FR', 0, $row->fk_soc, 'AC_TEL')],
                'ThirdParty' => ['value' => $user->hasRight('societe', 'lire') ? $this->getSocietyLink($row->fk_soc, $row->soc_name) : '-', 'morecss' => 'left'],
                'Lines'      => ['value' => $lines, 'morecss' => 'left', 'moreAttr' => ' title="' . $lines . '"'],
                'Attempts'   => ['value' => $row->nb],
                'LastCall'   => ['value' => dol_print_date($row->last, 'dayhour', $this->getTimeZone())],
                'Waiting'    => ['value' => $this->formatWaiting($this->now - $row->last)]
            ];
        }

        return $this->getList('TelephonyToCallBack', 'phone-slash', [
            'Ref'        => 'TelephonyNumber',
            'ThirdParty' => 'ThirdParty',
            'Lines'      => 'TelephonyLineCalled',
            'Attempts'   => 'TelephonyAttempts',
            'LastCall'   => 'TelephonyLastCall',
            'Waiting'    => 'SalesWaitingFor'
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
                'Ref'      => ['value' => $this->getSocietyLink((int) $socId, $socCalls[0]->soc_name)],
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
