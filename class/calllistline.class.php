<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file        class/calllistline.class.php
 * \ingroup     reedcrm
 * \brief       CRUD class for CallListLine
 */

dol_include_once('/saturne/class/saturneobject.class.php');

/**
 * Class for CallListLine
 */
class CallListLine extends SaturneObject
{
    /**
     * @var string Module name.
     */
    public $module = 'reedcrm';

    /**
     * @var string Element type of object.
     */
    public $element = 'call_list_line';

    /**
     * @var string Name of table without prefix where object is stored.
     */
    public $table_element = 'reedcrm_call_list_line';

    /**
     * @var int Does this object support multicompany module?
     */
    public $ismultientitymanaged = 1;

    /**
     * @var int Does object support extrafields?
     */
    public $isextrafieldmanaged = 0;

    /**
     * @var string Picto.
     */
    public string $picto = 'fontawesome_fa-phone_fas_#63ACC9';

    public const STATUS_TO_CALL   = 0;
    public const STATUS_CALLED    = 1;
    public const STATUS_NO_ANSWER = 2;
    public const STATUS_CALLBACK  = 3;

    /**
     * @var array Array with all fields and their property.
     */
    public $fields = [
        'rowid'         => ['type' => 'integer',      'label' => 'TechnicalID',    'enabled' => 1, 'position' => 1,   'notnull' => 1, 'visible' => 0, 'noteditable' => 1, 'index' => 1],
        'entity'        => ['type' => 'integer',      'label' => 'Entity',         'enabled' => 1, 'position' => 10,  'notnull' => 1, 'visible' => 0, 'index' => 1],
        'date_creation' => ['type' => 'datetime',     'label' => 'DateCreation',   'enabled' => 1, 'position' => 20,  'notnull' => 1, 'visible' => 0],
        'tms'           => ['type' => 'timestamp',    'label' => 'DateModification', 'enabled' => 1, 'position' => 30, 'notnull' => 1, 'visible' => 0],
        'fk_call_list'  => ['type' => 'integer',      'label' => 'CallList',       'enabled' => 1, 'position' => 40,  'notnull' => 1, 'visible' => 0, 'index' => 1],
        'element_type'  => ['type' => 'varchar(255)', 'label' => 'ElementType',    'enabled' => 1, 'position' => 50,  'notnull' => 1, 'visible' => 1],
        'element_id'    => ['type' => 'integer',      'label' => 'ElementId',      'enabled' => 1, 'position' => 60,  'notnull' => 1, 'visible' => 0],
        'fk_contact'    => ['type' => 'integer:Contact:contact/class/contact.class.php', 'label' => 'Contact', 'enabled' => 1, 'position' => 70, 'notnull' => 0, 'visible' => 1],
        'position'      => ['type' => 'integer',      'label' => 'Position',       'enabled' => 1, 'position' => 75,  'notnull' => 1, 'visible' => 1, 'default' => 0, 'help' => 'CallListLinePositionHelp'],
        'status'        => ['type' => 'smallint',     'label' => 'Status',         'enabled' => 1, 'position' => 80,  'notnull' => 1, 'visible' => 1, 'default' => 0],
        'note'          => ['type' => 'text',         'label' => 'Note',           'enabled' => 1, 'position' => 90,  'notnull' => 0, 'visible' => 1],
        'fk_user_creat' => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'position' => 500, 'notnull' => 1, 'visible' => 0, 'noteditable' => 1],
        'fk_user_modif' => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif',  'enabled' => 1, 'position' => 510, 'notnull' => 0, 'visible' => 0, 'noteditable' => 1],
    ];

    /**
     * @var int fk_call_list
     */
    public $fk_call_list = 0;

    /**
     * @var string element_type
     */
    public $element_type = '';

    /**
     * @var int element_id
     */
    public $element_id = 0;

    /**
     * @var int fk_contact
     */
    public $fk_contact = 0;

    /**
     * @var int position, the smallest first, see fetchAllByCallList()
     */
    public $position = 0;

    /**
     * @var string note
     */
    public $note = '';

    /**
     * @var int status
     */
    public $status = 0;

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->element);
    }

    /**
     * Return label of status.
     *
     * @param  int    $mode Display mode
     * @return string
     */
    public function getLibStatut(int $mode = 0): string
    {
        return $this->LibStatut($this->status, $mode);
    }

    /**
     * Return label of a given status.
     *
     * @param  int    $status Status value
     * @param  int    $mode   Display mode
     * @return string
     */
    public function LibStatut(int $status, int $mode = 0): string
    {
        if (empty($this->labelStatus) || empty($this->labelStatusShort)) {
            global $langs;
            $this->labelStatus[self::STATUS_TO_CALL]   = $langs->transnoentities('CallListLineStatus0');
            $this->labelStatus[self::STATUS_CALLED]    = $langs->transnoentities('CallListLineStatus1');
            $this->labelStatus[self::STATUS_NO_ANSWER] = $langs->transnoentities('CallListLineStatus2');
            $this->labelStatus[self::STATUS_CALLBACK]  = $langs->transnoentities('CallListLineStatus3');

            $this->labelStatusShort[self::STATUS_TO_CALL]   = $langs->transnoentitiesnoconv('CallListLineStatusShort0');
            $this->labelStatusShort[self::STATUS_CALLED]    = $langs->transnoentitiesnoconv('CallListLineStatusShort1');
            $this->labelStatusShort[self::STATUS_NO_ANSWER] = $langs->transnoentitiesnoconv('CallListLineStatusShort2');
            $this->labelStatusShort[self::STATUS_CALLBACK]  = $langs->transnoentitiesnoconv('CallListLineStatusShort3');
        }

        $statusType = 'status1';
        if ($status == self::STATUS_CALLED) {
            $statusType = 'status4';
        }
        if ($status == self::STATUS_NO_ANSWER) {
            $statusType = 'status8';
        }
        if ($status == self::STATUS_CALLBACK) {
            $statusType = 'status3';
        }

        return dolGetStatus($this->labelStatus[$status] ?? '', $this->labelStatusShort[$status] ?? '', '', $statusType, $mode);
    }

    /**
     * Check whether an element is already in the call list.
     *
     * @param  int    $fkCallList   ID of the parent CallList
     * @param  string $elementType  'propal', 'project', 'facture' or 'societe'
     * @param  int    $elementId    ID of the element
     * @return bool                 true if a line with the same element already exists
     */
    public function existsByElement(int $fkCallList, string $elementType, int $elementId): bool
    {
        return $this->fetchIdByElement($fkCallList, $elementType, $elementId) > 0;
    }

    /**
     * Id of the line of an element in a call list, the lines taken off the list left aside.
     *
     * @param  int    $fkCallList  ID of the parent CallList
     * @param  string $elementType 'propal', 'project', 'facture' or 'societe'
     * @param  int    $elementId   ID of the element
     * @return int                 Id of the line, 0 when the element is not in the list
     */
    public function fetchIdByElement(int $fkCallList, string $elementType, int $elementId): int
    {
        $sql  = 'SELECT rowid FROM ' . $this->db->prefix() . $this->table_element;
        $sql .= ' WHERE fk_call_list = ' . ((int) $fkCallList);
        $sql .= " AND element_type = '" . $this->db->escape($elementType) . "'";
        $sql .= ' AND element_id = ' . ((int) $elementId);
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND status != ' . self::STATUS_DELETED;
        $sql .= ' LIMIT 1';

        $resql = $this->db->query($sql);
        if (!$resql) {
            return 0;
        }

        $obj = $this->db->fetch_object($resql);

        return $obj ? (int) $obj->rowid : 0;
    }

    /**
     * Fetch all lines of a given call list, in the order they are to be called: the position set by the
     * arrows of the card, then the order they were added in, the only order of the calls added before it
     *
     * @param  int   $fkCallList ID of the parent CallList
     * @return array Array of CallListLine objects, or empty array
     */
    public function fetchAllByCallList(int $fkCallList): array
    {
        $sql  = 'SELECT rowid FROM ' . $this->db->prefix() . $this->table_element;
        $sql .= ' WHERE fk_call_list = ' . ((int) $fkCallList);
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND status != ' . self::STATUS_DELETED;
        $sql .= ' ORDER BY position ASC, rowid ASC';

        $lines = [];

        $resql = $this->db->query($sql);
        if (!$resql) {
            return [];
        }

        while ($obj = $this->db->fetch_object($resql)) {
            $line = new self($this->db);
            $line->fetch($obj->rowid);
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Move a line of a call list one step up or down: the lines are numbered 1..n in their current order,
     * the calls of the same position keeping the order they were added in, then the line swaps its
     * position with its neighbour. Nothing happens past the first or the last line.
     *
     * @param  User   $user       User that moves the line
     * @param  int    $fkCallList ID of the parent CallList
     * @param  int    $lineId     ID of the line to move
     * @param  string $direction  'up' or 'down'
     * @return int                -1 if KO, 0 if nothing to move, 1 if OK
     */
    public function moveInCallList(User $user, int $fkCallList, int $lineId, string $direction): int
    {
        $lines = $this->fetchAllByCallList($fkCallList);
        $index = null;
        foreach ($lines as $rank => $line) {
            if ((int) $line->id === $lineId) {
                $index = $rank;
                break;
            }
        }

        if ($index === null) {
            return 0;
        }
        $target = $direction === 'up' ? $index - 1 : $index + 1;
        if (!isset($lines[$target])) {
            return 0;
        }

        $movedLine      = $lines[$index];
        $lines[$index]  = $lines[$target];
        $lines[$target] = $movedLine;

        return $this->savePositions($user, $lines);
    }

    /**
     * Reorder all lines of a call list according to an explicit array of line IDs (drag & drop).
     * Any existing line absent from $orderedLineIds is preserved at the end in its current order.
     *
     * @param  User  $user           User that reorders the lines
     * @param  int   $fkCallList     ID of the parent CallList
     * @param  int[] $orderedLineIds Ordered list of line IDs
     * @return int                   -1 if KO, 0 if empty/unchanged, 1 if OK
     */
    public function reorderInCallList(User $user, int $fkCallList, array $orderedLineIds): int
    {
        $lines = $this->fetchAllByCallList($fkCallList);
        if (empty($lines)) {
            return 0;
        }

        $byId = [];
        foreach ($lines as $line) {
            $byId[(int) $line->id] = $line;
        }

        $reordered = [];
        foreach ($orderedLineIds as $id) {
            $lid = (int) $id;
            if (isset($byId[$lid])) {
                $reordered[] = $byId[$lid];
                unset($byId[$lid]);
            }
        }
        foreach ($byId as $remaining) {
            $reordered[] = $remaining;
        }

        return $this->savePositions($user, $reordered);
    }

    /**
     * Persist sequential 1..n positions for an ordered list of CallListLine objects.
     *
     * @param  User           $user  Acting user
     * @param  CallListLine[] $lines Ordered lines
     * @return int                   -1 if KO, 1 if OK
     */
    private function savePositions(User $user, array $lines): int
    {
        $this->db->begin();
        foreach ($lines as $rank => $line) {
            if ((int) $line->position === $rank + 1) {
                continue;
            }
            $sql  = 'UPDATE ' . $this->db->prefix() . $this->table_element;
            $sql .= ' SET position = ' . ((int) ($rank + 1)) . ', fk_user_modif = ' . ((int) $user->id);
            $sql .= ' WHERE rowid = ' . ((int) $line->id);
            if (!$this->db->query($sql)) {
                $this->error = $this->db->lasterror();
                $this->db->rollback();
                return -1;
            }
        }
        $this->db->commit();

        return 1;
    }

    /**
     * Create object into database
     *
     * @param  User $user      User that creates
     * @param  int  $notrigger 0=launch triggers after, 1=disable triggers
     * @return int             <0 if KO, Id of created object if OK
     */
    public function create(User $user, int $notrigger = 0): int
    {
        global $langs;
        $langs->load('reedcrm@reedcrm');

        $hasPhone = false;

        if ($this->fk_contact > 0) {
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            $contact = new Contact($this->db);
            if ($contact->fetch($this->fk_contact) > 0) {
                if (!empty($contact->phone_pro) || !empty($contact->phone_mobile) || !empty($contact->phone_perso)) {
                    $hasPhone = true;
                }
            }
        }

        if (!$hasPhone && !empty($this->element_type) && $this->element_id > 0) {
            dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');
            $resolved = reedcrm_call_list_resolve_element_contact($this->db, (string) $this->element_type, (int) $this->element_id);
            if (!empty($resolved['found']) && !empty($resolved['phone'])) {
                $hasPhone = true;
                if (empty($this->fk_contact) && !empty($resolved['contact_id'])) {
                    $this->fk_contact = (int) $resolved['contact_id'];
                }
            }
        }

        if (!$hasPhone) {
            if ($this->fk_contact > 0) {
                $this->error = $langs->trans('CallListWidgetNoPhone');
            } else {
                $this->error = $langs->trans('CallListWidgetNoContact');
            }
            return -1;
        }

        // A new call goes to the end of the list, after the ones ordered by hand
        if (empty($this->position) && $this->fk_call_list > 0) {
            dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');
            $this->position = reedcrm_call_list_next_position($this->db, (int) $this->fk_call_list);
        }

        return parent::create($user, $notrigger);
    }

    /**
     * Copy the line to the end of another call list, to be called there: same element, contact and note.
     *
     * The phone is not checked again, unlike create(): the line had one when it was added, and moving the same
     * line to another list checks none either.
     *
     * @param  User $user       User that copies
     * @param  int  $callListId ID of the call list to copy the line to
     * @return int              Id of the copy if OK, negative if KO
     */
    public function copyToCallList(User $user, int $callListId): int
    {
        dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

        $copy               = new self($this->db);
        $copy->fk_call_list = $callListId;
        $copy->element_type = $this->element_type;
        $copy->element_id   = $this->element_id;
        $copy->fk_contact   = $this->fk_contact;
        $copy->note         = $this->note;
        $copy->status       = self::STATUS_TO_CALL;
        $copy->position     = reedcrm_call_list_next_position($this->db, $callListId);

        $result      = $copy->createWithoutPhoneCheck($user);
        $this->error = $copy->error;

        return $result;
    }

    /**
     * Create the line as it is, without the phone check of create().
     *
     * @param  User $user User that creates
     * @return int        Id of created object if OK, negative if KO
     */
    private function createWithoutPhoneCheck(User $user): int
    {
        return parent::create($user);
    }
}
