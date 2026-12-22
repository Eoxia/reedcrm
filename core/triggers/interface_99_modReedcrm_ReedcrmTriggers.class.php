<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \file    core/triggers/interface_99_modReedcrm_ReedcrmTriggers.class.php
 * \ingroup tinyurl
 * \brief   ReedCRM trigger
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/triggers/dolibarrtriggers.class.php';

// Load ReedCRM libraries
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';

/**
 * Class of triggers for ReedCRM module
 */
class InterfaceReedCRMTriggers extends DolibarrTriggers
{
    /**
     * @var DoliDB Database handler
     */
    protected $db;

    /**
     * @var string Trigger version.
     */
    public $version;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;

        $this->name        = preg_replace('/^Interface/i', '', get_class($this));
        $this->family      = 'demo';
        $this->description = 'ReedCRM triggers';
        $this->version     = '23.6.0';
        $this->picto       = 'reedcrm_color@reedcrm';
    }

    /**
     * Trigger name
     *
     * @return string Name of trigger file
     */
    public function getName(): string
    {
        return parent::getName();
    }

    /**
     * Trigger description
     *
     * @return string Description of trigger file
     */
    public function getDesc(): string
    {
        return parent::getDesc();
    }

    /**
     * Origin of a proposal shared with its opportunity and its third party (#1352). A failure is only logged:
     * the proposal itself is saved anyway
     *
     * @param  CommonObject $object     Proposal
     * @param  User         $user       User doing the action
     * @param  bool         $isCreation True when the proposal has just been created
     * @return void
     */
    private function syncPropalOrigin(CommonObject $object, User $user, bool $isCreation): void
    {
        if (!$object instanceof Propal || $object->id <= 0) {
            return;
        }

        require_once __DIR__ . '/../../lib/reedcrm_origin.lib.php';

        if (reedcrm_origin_sync_propal($this->db, $object, $user, $isCreation) < 0) {
            dol_syslog(__METHOD__ . ' origin of the proposal ' . $object->id . ' not shared: ' . $this->db->lasterror(), LOG_WARNING);
        }
    }

    /**
     * Position of the address contact which has just been linked to a project, whoever links it: a screen, the API, a job
     *
     * @param  int  $projectId Project
     * @param  User $user      User doing the action
     * @return void
     */
    private function geolocateAddedContact(int $projectId, User $user): void
    {
        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
        require_once __DIR__ . '/../../class/geolocation.class.php';

        // The trigger does not say which contact is added: it is the last link of the project
        $sql   = 'SELECT ec.fk_socpeople, ct.code FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
        $sql  .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS ct ON ct.rowid = ec.fk_c_type_contact AND ct.element = 'project'";
        $sql  .= ' WHERE ec.element_id = ' . $projectId . ' ORDER BY ec.rowid DESC LIMIT 1';
        $resql = $this->db->query($sql);
        $link  = $resql ? $this->db->fetch_object($resql) : null;
        if (empty($link) || $link->code !== 'PROJECTADDRESS') {
            return;
        }

        $contact     = new Contact($this->db);
        $geolocation = new Geolocation($this->db);
        if ($contact->fetch((int) $link->fk_socpeople) <= 0 || dol_strlen(trim((string) $contact->address)) == 0) {
            return;
        }
        // Already on the map: its position follows its address
        if ($geolocation->fetchFromContact((int) $contact->id) > 0 && $geolocation->isLocated()) {
            return;
        }
        if ($geolocation->geolocateContact($contact, $user) < 0) {
            dol_syslog(__METHOD__ . ' position of the contact ' . $contact->id . ' not saved: ' . implode(', ', $geolocation->errors), LOG_ERR);
        }
    }

    /**
     * Position of an address contact whose address changes
     *
     * @param  CommonObject $object Contact
     * @param  User         $user   User doing the action
     * @return void
     */
    private function geolocateModifiedContact(CommonObject $object, User $user): void
    {
        // The code changing the address searches it itself
        if (!$object instanceof Contact || !empty($object->context['reedcrm_geolocation'])) {
            return;
        }

        $changed = false;
        if (is_object($object->oldcopy)) {
            foreach (['address', 'zip', 'town', 'country_id'] as $field) {
                if (trim((string) ($object->oldcopy->$field ?? '')) !== trim((string) ($object->$field ?? ''))) {
                    $changed = true;
                }
            }
            if (!$changed) {
                return;
            }
        }

        require_once __DIR__ . '/../../class/geolocation.class.php';

        $geolocation = new Geolocation($this->db);
        $hasPosition = $geolocation->fetchFromContact((int) $object->id) > 0;
        // Without the former address nothing says that it changed: only a missing position is searched
        if (!$changed && $geolocation->isLocated()) {
            return;
        }
        if (!$hasPosition) {
            $sql   = 'SELECT ec.rowid FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
            $sql  .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS ct ON ct.rowid = ec.fk_c_type_contact AND ct.code = 'PROJECTADDRESS'";
            $sql  .= ' WHERE ec.fk_socpeople = ' . ((int) $object->id) . ' LIMIT 1';
            $resql = $this->db->query($sql);
            if (!$resql || $this->db->num_rows($resql) == 0) {
                return;
            }
        }

        // The contact is read again: completing its zip or town must not touch the object being saved
        $contact = new Contact($this->db);
        if ($contact->fetch((int) $object->id) > 0 && $geolocation->geolocateContact($contact, $user, $changed) < 0) {
            dol_syslog(__METHOD__ . ' position of the contact ' . $contact->id . ' not saved: ' . implode(', ', $geolocation->errors), LOG_ERR);
        }
    }

    /**
     * Function called when a Dolibarr business event is done
     * All functions "runTrigger" are triggered if file
     * is inside directory core/triggers
     *
     * @param  string       $action Event action code
     * @param  CommonObject $object Object
     * @param  User         $user   Object user
     * @param  Translate    $langs  Object langs
     * @param  Conf         $conf   Object conf
     * @return int                  0 < if KO, 0 if no triggered ran, >0 if OK
     * @throws Exception
     */
    private function tagStateEvent($elementType, $elementId, $statusTag, User $user, $label) 
    {
        require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
        $now = dol_now();
        $sql = "SELECT id FROM " . MAIN_DB_PREFIX . "actioncomm WHERE ";
        if ($elementType === 'project') {
            $sql .= "fk_project = " . (int)$elementId;
        } else {
            $sql .= "fk_element = " . (int)$elementId . " AND elementtype = '" . $this->db->escape($elementType) . "'";
        }
        $sql .= " ORDER BY datep DESC, id DESC LIMIT 1";

        $res = $this->db->query($sql);
        if ($res && $this->db->num_rows($res) > 0) {
            $obj = $this->db->fetch_object($res);
            $actioncomm = new ActionComm($this->db);
            if ($actioncomm->fetch($obj->id) > 0) {
                if ($actioncomm->datep >= ($now - 5)) {
                    $actioncomm->fetch_optionals();
                    $actioncomm->array_options['options_reedcrm_status_object'] = $statusTag;
                    $actioncomm->insertExtraFields('ACTIONCOMM_CUSTOM_OPTIONS'); // Ensure it writes
                    
                    // Direct SQL fallback just in case insertExtraFields has bugs with actioncomm context
                    $sqlExtra = "INSERT INTO " . MAIN_DB_PREFIX . "actioncomm_extrafields (fk_object, reedcrm_status_object) VALUES (" . (int)$actioncomm->id . ", '" . $this->db->escape($statusTag) . "') ON DUPLICATE KEY UPDATE reedcrm_status_object = '" . $this->db->escape($statusTag) . "'";
                    $this->db->query($sqlExtra);
                    return;
                }
            }
        }
        
        // Generate fallback technical actioncomm
        $actioncomm = new ActionComm($this->db);
        $actioncomm->type_code = 'AC_OTH_AUTO';
        $actioncomm->datep = $now;
        if ($elementType === 'project') {
            $actioncomm->fk_project = $elementId;
            $actioncomm->elementtype = 'project';
            $actioncomm->fk_element = $elementId; // Both for safety
        } else {
            $actioncomm->fk_element = $elementId;
            $actioncomm->elementtype = $elementType;
        }
        $actioncomm->userownerid = $user->id;
        $actioncomm->percentage = -1;
        $actioncomm->label = $label;
        $actioncomm->array_options['options_reedcrm_status_object'] = $statusTag;
        $rescreate = $actioncomm->create($user);
        if ($rescreate > 0) {
            $sqlExtra = "INSERT INTO " . MAIN_DB_PREFIX . "actioncomm_extrafields (fk_object, reedcrm_status_object) VALUES (" . (int)$rescreate . ", '" . $this->db->escape($statusTag) . "') ON DUPLICATE KEY UPDATE reedcrm_status_object = '" . $this->db->escape($statusTag) . "'";
            $this->db->query($sqlExtra);
        }
    }

    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf): int
    {
        if (!isModEnabled('reedcrm')) {
            return 0; // If module is not enabled, we do nothing
        }

        // Every event of the instance comes through here, also those another module sends with an object that is not
        // a CommonObject (ExternalAccess passes its Context on externalAccessInitController): none of them concerns
        // ReedCRM, and the event prepared below reads an id that such an object may lack
        if (!($object instanceof CommonObject)) {
            return 0;
        }

        // Data and type of action are stored into $object and $action
        dol_syslog("Trigger '" . $this->name . "' for action '$action' launched by " . __FILE__ . '. id=' . $object->id);

        require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
        $now        = dol_now();
        $actioncomm = new ActionComm($this->db);

        $actioncomm->type_code   = 'AC_OTH_AUTO';
        $actioncomm->datep       = $now;
        $actioncomm->fk_element  = $object->id;
        $actioncomm->userownerid = $user->id;
        $actioncomm->percentage  = -1;

        switch ($action) {
            case 'SHIPPING_CREATE':
                // ReedCRM : si aucune date d'expédition n'a été saisie, l'aligner sur la date de création.
                if (getDolGlobalInt('REEDCRM_EXPEDITION_SHIPPING_DATE_AS_CREATION_DATE') > 0
                    && empty($object->date_shipping) && empty($object->date_expedition)
                    && !empty($object->date_creation) && $object->id > 0) {
                    if ($object->setShippingDate($user, $object->date_creation) < 0) {
                        $this->errors[] = $object->error;
                        return -1;
                    }
                }
                break;

            case 'BILL_CREATE' :
            case 'BILLREC_CREATE' :
                $object->fetch($object->id);
                set_notation_object_contact($object);
                break;

            // An invoice paid, abandoned or back to draft has nothing left to relaunch on the todo board
            case 'BILL_PAYED':
            case 'BILL_CANCEL':
            case 'BILL_UNVALIDATE':
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseSettledRelaunches($this->db, $user, 'invoice', (int) $object->id);
                break;

            // Somebody working on the invoice takes its relaunch out of the todo board. Sending it by email is the
            // relaunch itself: the one waiting on the board is done
            case 'BILL_MODIFY':
            case 'BILL_SENTBYMAIL':
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseModifiedObjectRelaunches($this->db, $user, 'invoice', (int) $object->id);
                break;

            case 'USER_CREATE':
                require_once __DIR__ . '/../../lib/reedcrm_call_list.lib.php';
                // Employees only: an external user (client contact with a login) gets no call list
                if ($object instanceof User && $object->id > 0 && !empty($object->employee)) {
                    reedcrm_get_or_create_user_default_call_list($this->db, $object);
                }
                break;
                
            // A number typed after the call: the calls already received from it follow
            case 'COMPANY_CREATE':
            case 'COMPANY_MODIFY':
            case 'CONTACT_CREATE':
            case 'CONTACT_MODIFY':
                require_once __DIR__ . '/../../class/reedcrmphonecall.class.php';
                $phoneCall = new ReedcrmPhoneCall($this->db);
                $phoneCall->attachNumbers([
                    (string) ($object->phone ?? ''),
                    (string) ($object->phone_pro ?? ''),
                    (string) ($object->phone_perso ?? ''),
                    (string) ($object->phone_mobile ?? '')
                ]);
                if ($action === 'CONTACT_MODIFY') {
                    $this->geolocateModifiedContact($object, $user);
                }
                break;

            // Same for the phone of an opportunity which has a third party. Its creation is too early: the extrafields are
            // written after the trigger, the list of the missed calls reads the opportunity by itself until then
            case 'PROJECT_MODIFY':
                require_once __DIR__ . '/../../class/reedcrmphonecall.class.php';
                $phoneCall = new ReedcrmPhoneCall($this->db);
                $phoneCall->attachNumbers([(string) ($object->array_options['options_projectphone'] ?? '')]);
                break;

            case 'COMPANY_DELETE':
            case 'CONTACT_DELETE':
                require_once __DIR__ . '/../../class/reedcrmphonecall.class.php';
                $phoneCall = new ReedcrmPhoneCall($this->db);
                $phoneCall->replaceCaller($action === 'COMPANY_DELETE' ? 'fk_soc' : 'fk_contact', (int) $object->id);
                break;

            // Event answering a missed call: closed, opened again, or its third party picked afterwards
            case 'ACTION_MODIFY':
                require_once __DIR__ . '/../../class/reedcrmphonecall.class.php';
                $phoneCall = new ReedcrmPhoneCall($this->db);
                $phoneCall->updateEventDone((int) $object->id, (int) $object->percentage >= 100);
                $phoneCall->attachEventCaller((int) $object->id, (int) $object->socid, (int) $object->contact_id);
                break;

            case 'ACTION_DELETE':
                require_once __DIR__ . '/../../class/reedcrmphonecall.class.php';
                $phoneCall = new ReedcrmPhoneCall($this->db);
                $phoneCall->unlinkEvent((int) $object->id);
                break;

            // ReedCRM Object Status Extrafield Tracking
            case 'PROJECT_CREATE':   $this->tagStateEvent('project', $object->id, 'project_draft', $user, 'Projet créé (Brouillon)'); break;
            case 'PROJECT_VALIDATE': $this->tagStateEvent('project', $object->id, 'project_valid', $user, 'Projet validé (Ouvert)'); break;
            case 'PROJECT_CLOSE':    $this->tagStateEvent('project', $object->id, 'project_closed', $user, 'Projet clôturé'); break;
            
            case 'PROPAL_CREATE':
                $this->tagStateEvent('propal', $object->id, 'propal_draft', $user, 'Proposition créée (Brouillon)');
                $this->syncPropalOrigin($object, $user, true);
                break;
            case 'PROPAL_VALIDATE':
                $this->tagStateEvent('propal', $object->id, 'propal_valid', $user, 'Proposition validée (Ouverte)');
                $this->syncPropalOrigin($object, $user, false);
                break;
            // Among others, the origin of the proposal changed on its card
            case 'PROPAL_MODIFY':
                $this->syncPropalOrigin($object, $user, false);
                // Somebody working on the proposal takes its relaunch out of the todo board
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseModifiedObjectRelaunches($this->db, $user, 'propal', (int) $object->id);
                break;
            // Sending the proposal by email is the relaunch itself: the one waiting on the board is done
            case 'PROPAL_SENTBYMAIL':
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseModifiedObjectRelaunches($this->db, $user, 'propal', (int) $object->id);
                break;
            case 'PROPAL_CLASSIFY_BILLED':
                $this->tagStateEvent('propal', $object->id, 'propal_billed', $user, 'Proposition classée facturée');
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseSettledRelaunches($this->db, $user, 'propal', (int) $object->id);
                break;
            case 'PROPAL_CANCEL':
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseSettledRelaunches($this->db, $user, 'propal', (int) $object->id);
                break;

            case 'PROPAL_CLOSE_SIGNED':
                $this->tagStateEvent('propal', $object->id, 'propal_signed', $user, 'Proposition signée');
                // Execute standard hook legacy code below
            case 'PROPAL_CLOSE_REFUSED':
                if ($action === 'PROPAL_CLOSE_REFUSED') {
                    $this->tagStateEvent('propal', $object->id, 'propal_notsigned', $user, 'Proposition refusée');
                }

                // An answered proposal has nothing left to relaunch on the todo board
                require_once __DIR__ . '/../../lib/reedcrm_todo.lib.php';
                reedcrmTodoCloseSettledRelaunches($this->db, $user, 'propal', (int) $object->id);

                if (isset($_SESSION['LAST_ACTION_CREATED'])) {
                    $actioncomm->fetch($_SESSION['LAST_ACTION_CREATED']);
                    if ($actioncomm->id > 0 && $actioncomm->elementtype == 'propal' && !empty(GETPOST('note_private'))) {
                        $actioncomm->setValueFrom('note', GETPOST('note_private', 'alpha'), '', null, '', 'id');
                    }
                }
                break;
            case 'PROJECT_ADD_CONTACT':
                $this->geolocateAddedContact((int) $object->id, $user);
                break;
            case 'FACTURE_ADD_CONTACT' :
                $actioncomm->elementtype = $object->element;
                $actioncomm->code        = 'AC_' . strtoupper($object->element) . '_ADD_CONTACT';
                $actioncomm->label       = $langs->transnoentities('ObjectAddContactTrigger');
                $actioncomm->create($user);
                break;
            case 'USER_UPDATE_OBJECT_CONTACT' :
                $actioncomm->code   = 'AC_USER_UPDATE_OBJECT_CONTACT';
                $actioncomm->label  = $langs->transnoentities('UpdateObjectContactTrigger');
                $actioncomm->create($user);
                break;
            case 'USER_ADD_CONTACT_NOTIFICATION' :
                $actioncomm->code   = 'AC_USER_ADD_CONTACT_NOTIFICATION';
                $actioncomm->label  = $langs->transnoentities('AddContactNotificationTrigger');
                $actioncomm->create($user);
                break;
            case 'LINEPROPAL_INSERT' :
                if (!empty($object->fk_product) && getDolGlobalInt('REEDCRM_PRODUCTKIT_DESC_ADD_LINE_PROPAL') > 0) {
                    $product     = new Product($this->db);
                    $product->id = $object->fk_product;
                    $product->get_sousproduits_arbo();
                    if (!empty($product->sousprods) && is_array($product->sousprods) && count($product->sousprods)) {
                        $labelProductService   = '';
                        $tmpArrayOfSubProducts = reset($product->sousprods);
                        foreach ($tmpArrayOfSubProducts as $subProdVal) {
                            $productChild = new Product($this->db);
                            $productChild->fetch($subProdVal[0]);
                            $concatDesc          = dol_concatdesc('<b>' . $productChild->label . '</b>',$productChild->description);
                            $labelProductService = dol_concatdesc($labelProductService, $concatDesc);
                        }
                        $result = $object->setValueFrom('description', $labelProductService, '', '', '', '', $user, '', '');
                        if ($result < 0) {
                            $this->error   .= $object->error;
                            $this->errors[] = $object->error;
                            $this->errors   = array_merge($this->errors, $object->errors);
                            return -1;
                        }
                    }
                }
                break;
        }
        return 0;
    }
}
