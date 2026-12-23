<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    class/reedcrmcron.class.php
 * \ingroup reedcrm
 * \brief   Class file for manage ReedcrmCron
 */

require_once __DIR__ . '/../lib/reedcrm_features.lib.php';

/**
 * Class for ReedcrmCron
 */
class ReedcrmCron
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
     * @var string Error read by the cron manager when a job fails
     */
    public string $error = '';

    /**
     * @var string[] Errors read by the cron manager when a job fails
     */
    public array $errors = [];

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
     * Update all notation object contacts (Cronjob)
     *
     * @param  string    $className Object className
     * @param  string    $filter    Filter
     * @return int                  0 if OK, -1 if at least one object could not be updated (listed in $this->errors)
     * @throws Exception
     */
    public function updateNotationObjectContacts(string $className, string $filter = ''): int
    {
        global $conf, $langs;

        // Load Dolibarr libraries
        require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
        require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture-rec.class.php';

        // Load Saturne libraries
        dol_include_once('/saturne/lib/object.lib.php');

        // Load ReedCRM libraries
        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

        $objects = saturne_fetch_all_object_type($className, '', '', 0, 0, ['customsql' => 't.entity = ' . $conf->entity . ' ' . $filter]);

        if (is_array($objects) && !empty($objects)) {
            $nbUpdated = 0;
            foreach ($objects as $object) {
                $result = set_notation_object_contact($object);
                if ($result < 0) {
                    // Keep going: one refused object (ex. empty required extrafield) must not block the others
                    $objectErrors   = array_filter(array_merge([$object->error], $object->errors));
                    $objectErrors   = $objectErrors ?: [$langs->transnoentities('ErrorUnknown')];
                    $this->errors[] = ($object->ref ?: $object->id) . ' : ' . implode(', ', array_unique($objectErrors));
                } else {
                    $nbUpdated++;
                }
            }
            $this->output = $langs->transnoentities('NotationObjectContactsUpdated', $nbUpdated, $langs->transnoentities($className . 'Mins'));
        } else {
            $this->output = $langs->transnoentities('NoObject', $langs->transnoentities($className . 'Min'));
        }
        return empty($this->errors) ? 0 : -1;
    }

    /**
     * Tag the signed proposals not billed yet and untag the billed ones (Cronjob)
     *
     * Same synchronisation as the button of the proposals setup page, so the tag follows the invoices
     * made since the last run without anybody clicking it.
     *
     * @return int 0 if OK, < 0 if KO
     */
    public function syncPropalUnbilledTag(): int
    {
        global $langs, $user;

        $this->output = reedcrm_feature_job_skipped('billinggaps');
        if ($this->output !== '') {
            return 0;
        }

        require_once __DIR__ . '/../lib/reedcrm_propal_unbilled.lib.php';

        $langs->load('reedcrm@reedcrm');

        $result = reedcrmPropalUnbilledSync($this->db, reedcrmPropalUnbilledGetTagID($this->db, $user));
        if (!is_array($result)) {
            $this->error = $langs->transnoentities('PropalUnbilledSyncError');
            return -1;
        }

        $this->output = $langs->transnoentities('PropalUnbilledSyncDone', (string) $result['tagged'], (string) $result['untagged']);
        return 0;
    }

    /**
     * Search the position of the project addresses missing on the map, a few at a time (Cronjob)
     *
     * Addresses never searched come first; those not found are searched again after 30 days, OpenStreetMap may know
     * them since
     *
     * @return int 0 if OK, < 0 if KO
     */
    public function geolocateAddresses(): int
    {
        global $langs, $user;

        $this->output = reedcrm_feature_job_skipped('map');
        if ($this->output !== '') {
            return 0;
        }

        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
        require_once __DIR__ . '/geolocation.class.php';

        $langs->load('reedcrm@reedcrm');

        $positions = 'SELECT g.rowid FROM ' . MAIN_DB_PREFIX . "element_geolocation AS g WHERE g.element_type = 'contact' AND g.fk_element = s.rowid";
        $retryDate = $this->db->idate(dol_time_plus_duree(dol_now(), -30, 'd'));

        $sql  = 'SELECT s.rowid FROM ' . MAIN_DB_PREFIX . 'socpeople AS s';
        $sql .= ' WHERE s.entity IN (' . getEntity('contact') . ") AND TRIM(COALESCE(s.address, '')) <> ''";
        $sql .= ' AND EXISTS (SELECT ec.rowid FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS ct ON ct.rowid = ec.fk_c_type_contact AND ct.code = 'PROJECTADDRESS'";
        $sql .= ' WHERE ec.fk_socpeople = s.rowid)';
        $sql .= ' AND NOT EXISTS (' . $positions . " AND (g.latitude <> 0 OR g.longitude <> 0 OR g.tms > '" . $retryDate . "'))";
        $sql .= ' ORDER BY EXISTS (' . $positions . ') ASC, s.rowid DESC';
        $sql .= $this->db->plimit(20);

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return -1;
        }
        $contactIds = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $contactIds[] = (int) $obj->rowid;
        }
        $this->db->free($resql);

        $nbDone  = 0;
        $nbFound = 0;
        foreach ($contactIds as $contactId) {
            $contact     = new Contact($this->db);
            $geolocation = new Geolocation($this->db);
            if ($contact->fetch($contactId) <= 0) {
                continue;
            }
            $result = $geolocation->geolocateContact($contact, $user);
            // OpenStreetMap does not answer: the next run goes on from here
            if ($result < 0 || $geolocation->searchFailed) {
                $this->error = implode(', ', $geolocation->errors);
                return -1;
            }
            $nbDone++;
            $nbFound += $result > 0 ? 1 : 0;
        }

        $this->output = $langs->transnoentities('GeolocateAddressesCronDone', (string) $nbFound, (string) $nbDone);
        return 0;
    }
}
