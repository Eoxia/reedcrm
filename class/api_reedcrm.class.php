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
 * \file    class/api_reedcrm.class.php
 * \ingroup reedcrm
 * \brief   File for API management of ReedCRM.
 */

use Luracast\Restler\RestException;

require_once __DIR__ . '/../core/modules/modReedCRM.class.php';

require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

dol_include_once('/saturne/lib/object.lib.php');

/**
 * API class for orders
 *
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class ReedCRM extends DolibarrApi
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * @var modReedCRM $mod {@type modReedCRM}
	 */
	public $mod;

	/**
	 * Constructor
	 */
	public function __construct()
	{
		global $db;
		$this->db  = $db;
		$this->mod = new modReedCRM($this->db);
	}

	/**
	 * Test method to check if the API is working.
	 *
	 * @url GET /test
	 *
	 * @return array
	 *
	 * @throws RestException 401 Not allowed
	 */
	public function test() {
		// This is a test method to check if the API is working.
		return array('status' => 'success', 'message' => 'ReedCRM API is working');
	}

	/**
	 * Create project with ReedCRM form.
	 *
	 * @url POST /createProject
	 *
	 * @return array with project ID and status
	 *
	 * @throws RestException 401 Not allowed if user is not authenticated
	 * @throws RestException 400 Bad Request if required parameters are missing
	 * @throws RestException 500 Internal Server Error if project creation fails
	 */
	public function createProject($request_data = null) {

		global $conf;

        if (!DolibarrApiAccess::$user->hasRight('projet', 'all', 'creer') && !DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
            throw new RestException(403);
        }

		$numberingModules = [
			'project'      => $conf->global->PROJECT_ADDON,
			'project/task' => $conf->global->PROJECT_TASK_ADDON,
		];
		list ($refProjectMod, $refTaskMod) = saturne_require_objects_mod($numberingModules);

		$project = new Project($this->db);

		$project->ref         = $refProjectMod->getNextValue(null, $project);
		$project->title       = $request_data['title'] ?? '';
		$project->description = $request_data['description'] ?? '';
		$project->opp_status = 1;

		$project->date_c            = dol_now();
		$project->date_start        = $request_data['date_start'] ?? dol_now();
		$project->status            = Project::STATUS_VALIDATED;
		$project->usage_opportunity = 1;
		$project->usage_task        = 0; // Followed from its first task on, see reedcrm_project_follow_tasks()

		$project->array_options = [
			'options_reedcrm_lastname'    => $request_data['lastname'] ?? '',
			'options_reedcrm_firstname'   => $request_data['firstname'] ?? '',
			'options_reedcrm_email'       => $request_data['email'] ?? '',
			'options_projectphone'        => $request_data['phone'] ?? '',
			'options_reedcrm_gravityform' => $request_data['gravityform_url'] ?? ''
		];

		$projectID = $project->create(DolibarrApiAccess::$user);
		if ($projectID > 0) {

			$config = getDolGlobalString('REEDCRM_API_QUICK_CREATIONS');
			$config = json_decode($config, true);
			if (!is_array($config)) {
				$config = [];
			}
			$affectedUserId = !empty($config[DolibarrApiAccess::$user->id]) ? $config[DolibarrApiAccess::$user->id]['user_id'] : DolibarrApiAccess::$user->id;

			$project->add_contact($affectedUserId, 'PROJECTLEADER', 'internal');

			$category = new Categorie($this->db);
			$category->fetch($config[DolibarrApiAccess::$user->id]['tag']);
			$category->add_type($project, Categorie::TYPE_PROJECT);
//
//			$task = new Task($this->db);
//
//			$task->fk_project = $projectID;
//			$task->ref        = $refTaskMod->getNextValue(null, $task);
//			$task->label      = (!empty($conf->global->EASYCRM_TASK_LABEL_VALUE) ? $conf->global->EASYCRM_TASK_LABEL_VALUE : $langs->trans('CommercialFollowUp')) . ' - ' . $project->title;
//			$task->date_c     = dol_now();
//
//			$taskID = $task->create(DolibarrApiAccess::$user);
//			if ($taskID > 0) {
//				$task->add_contact($affectedUserId, 'TASKEXECUTIVE', 'internal');
//				$project->array_options['commtask'] = $taskID;
//				$project->updateExtraField('commtask');
//			}

			return array(
				'project_id' => $projectID,
				'status'     => 'success',
			);

		} else {
			throw new RestException(500, 'Failed to create project');
		}

	}

	/**
	 * Test user rights for project creation.
	 *
	 * @url POST /testRights
	 *
	 * @return array with project ID and status
	 *
	 * @throws RestException 403 Not allowed if user does not have write rights on projects
	 */
	public function testRights() {
		if (!DolibarrApiAccess::$user->hasRight('projet', 'all', 'creer') && !DolibarrApiAccess::$user->hasRight('projet', 'creer')) {
			throw new RestException(403);
		}

		return array(
			'status' => 'success',
		);
	}

	/**
	 * Name whom telephone numbers belong to.
	 *
	 * Asked by the telephony page of another Dolibarr, see ReedcrmRemoteCaller. The numbers come in the body, never in the
	 * address: an address ends up in the logs.
	 *
	 * @param array $request_data {"numbers": ["33412345678", ...]}, an empty list to check the key and its rights
	 *
	 * @url POST /callers
	 *
	 * @return array {"callers": [{"number", "type": contact, thirdparty or opportunity, "id", "label"}]}, known ones only
	 *
	 * @throws RestException 400 Too many numbers, or not a list
	 * @throws RestException 403 Not allowed: the user of the key must be internal and read all the third parties
	 */
	public function identifyCallers($request_data = null)
	{
		require_once __DIR__ . '/../lib/reedcrm.lib.php';
		require_once __DIR__ . '/reedcrmremotecaller.class.php';

		$user = DolibarrApiAccess::$user;
		if ($user->socid > 0 || !$user->hasRight('societe', 'lire') || !$user->hasRight('societe', 'client', 'voir')) {
			throw new RestException(403, 'An internal user reading all the third parties is needed');
		}

		$numbers = $request_data['numbers'] ?? null;
		if (!is_array($numbers) || count($numbers) > ReedcrmRemoteCaller::MAX_NUMBERS) {
			throw new RestException(400, 'numbers must be a list of ' . ReedcrmRemoteCaller::MAX_NUMBERS . ' numbers at most');
		}

		$phoneCall = new ReedcrmPhoneCall($this->db);

		return ['callers' => $phoneCall->identifyNumbers(array_unique(array_filter($numbers, 'is_string')), $user)];
	}

	/**
	 * Get the call lists the user calls from
	 *
	 * The lists the selector of the App offers (reedcrm_call_list_get_selectable_lists()): the active ones the user may
	 * read, in their order, with the number of calls left. A client calling from elsewhere than the App, a car for one,
	 * lists them here before opening one with getCallListLines().
	 *
	 * @return array {"default": id of the default call list of the user, 0 when it is not offered, "call_lists": [{"id",
	 *               "ref", "label", "mine": assigned to the user, "assigned_to": name of the person it is assigned to,
	 *               "to_call": number of calls still to make, "no_answer", "callback", "called": number of calls with this
	 *               result, "total": number of calls}]}
	 *
	 * @url GET /calllists
	 *
	 * @throws RestException 403 Not allowed: no right to read call lists
	 */
	public function getCallLists(): array
	{
		$user = DolibarrApiAccess::$user;
		$this->checkCallListReadRight($user);

		$lists   = reedcrm_call_list_get_selectable_lists($this->db, $user);
		$listIds = array_map(static function ($list) {
			return (int) $list->rowid;
		}, $lists);

		// Number of calls of every list, and of calls still to make, in one query
		$counts = [];
		if (!empty($listIds)) {
			$sql  = 'SELECT fk_call_list, status, COUNT(rowid) as nb';
			$sql .= ' FROM ' . $this->db->prefix() . 'reedcrm_call_list_line';
			$sql .= ' WHERE fk_call_list IN (' . $this->db->sanitize(implode(',', $listIds)) . ')';
			$sql .= ' AND entity IN (' . getEntity('call_list_line') . ')';
			$sql .= ' AND status <> ' . CallListLine::STATUS_DELETED;
			$sql .= ' GROUP BY fk_call_list, status';

			$resql = $this->db->query($sql);
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$counts[(int) $obj->fk_call_list][(int) $obj->status] = (int) $obj->nb;
			}
		}

		// Names of the people the lists are assigned to, read once
		$names     = [];
		$assignees = array_filter(array_unique(array_map(static function ($list) {
			return (int) $list->fk_user_assign;
		}, $lists)));
		if (!empty($assignees)) {
			$resql = $this->db->query('SELECT rowid, firstname, lastname FROM ' . $this->db->prefix() . 'user WHERE rowid IN (' . $this->db->sanitize(implode(',', $assignees)) . ')');
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$names[(int) $obj->rowid] = dolGetFirstLastname((string) $obj->firstname, (string) $obj->lastname);
			}
		}

		$callLists = [];
		foreach ($lists as $list) {
			$callLists[] = [
				'id'          => (int) $list->rowid,
				'ref'         => (string) $list->ref,
				'label'       => (string) $list->label,
				'mine'        => (bool) $list->mine,
				'assigned_to' => $names[(int) $list->fk_user_assign] ?? '',
			] + $this->getCallListCounts($counts[(int) $list->rowid] ?? []);
		}

		// The API reads no personal conf: the default list of the user is read here, kept only when it is offered
		$user->loadPersonalConf();
		$defaultId = isset($user->conf->REEDCRM_DEFAULT_CALL_LIST) ? (int) $user->conf->REEDCRM_DEFAULT_CALL_LIST : 0;

		return [
			'default'    => in_array($defaultId, $listIds, true) ? $defaultId : 0,
			'call_lists' => $callLists,
		];
	}

	/**
	 * Get the calls of a call list, in the order they are to be made
	 *
	 * What a card of the App shows (view/frontend/pwa_call_list.php), as data: who to call and at what number, what
	 * about, the last call made and the next event to do. The missed calls are brought up to date first, as the App does.
	 *
	 * @param  int   $id Id of the call list
	 * @return array     {"call_list": {"id", "ref", "label", "to_call", "no_answer", "callback", "called", "total"}, "lines":
	 *                   [{"id", "status", "status_label", "name", "company", "phone": as typed, "phone_display": formatted,
	 *                   "phone_dial": digits and +, "origin": {"type", "id", "ref", "amount": excluding tax, "amount_short":
	 *                   as "1,2 k€", "relaunch_count"}|null, "project": {"id", "title", "percent", "amount"}|null, "note",
	 *                   "added", "last_call": {"date", "label"}|null, "next_event": {"date", "label", "late", "upcoming": after
	 *                   today}|null, "company_stats": {"proposals", "invoices", "opportunities"}|null}]}, dates as
	 *                   timestamps; the amounts of company_stats, excluding tax, are those of the boxes of the customer card,
	 *                   null when the module is off or the user may not read them
	 *
	 * @url GET /calllists/{id}/lines
	 *
	 * @throws RestException 403 Not allowed: the user may not read this call list
	 * @throws RestException 404 Call list not found
	 */
	public function getCallListLines($id): array
	{
		global $langs;

		$user     = DolibarrApiAccess::$user;
		$callList = $this->fetchCallList((int) $id, $user);

		$langs->load('reedcrm@reedcrm');

		$missedCallList = new ReedcrmMissedCallList($this->db);
		$missedCallList->syncList((int) $callList->id);

		$lineObject = new CallListLine($this->db);
		$lines      = $lineObject->fetchAllByCallList((int) $callList->id);
		$indicators = reedcrm_call_list_get_line_indicators($this->db, $lines);
		$projects   = $this->getCallListProjects($indicators);
		$stats      = $this->getCallListCompanyStats($indicators, $user);

		$data   = [];
		$counts = [];
		foreach ($lines as $line) {
			$status          = (int) $line->status;
			$counts[$status] = ($counts[$status] ?? 0) + 1;

			$contact        = reedcrm_call_list_get_line_contact_display($this->db, $line);
			$lineIndicators = $indicators[(int) $line->id] ?? [];
			$origin         = $lineIndicators['origin'] ?? [];
			$phone          = trim((string) $contact['phone']);

			$data[] = [
				'id'            => (int) $line->id,
				'status'        => $status,
				'status_label'  => $langs->transnoentities('CallListLineStatus' . $status),
				'name'          => trim(dolGetFirstLastname((string) $contact['firstname'], (string) $contact['lastname'])),
				'company'       => (string) ($lineIndicators['soc_name'] ?? ''),
				'phone'         => $phone,
				'phone_display' => $phone !== '' ? reedcrm_format_phone($phone) : '',
				'phone_dial'    => (string) preg_replace('/[^0-9+]/', '', $phone),
				'origin'        => !empty($origin) ? [
					'type'           => (string) $origin['type'],
					'id'             => (int) $origin['id'],
					'ref'            => (string) $origin['ref'],
					'amount'         => (float) $origin['amount_ht'],
					'amount_short'   => (string) $origin['amount_ht_short'],
					'relaunch_count' => (int) $origin['relaunch_count'],
				] : null,
				'project'       => $projects[(int) ($origin['project'] ?? 0)] ?? null,
				'note'          => trim(dol_string_nohtmltag((string) $line->note, 2)),
				'added'         => (int) $line->date_creation,
				'last_call'     => !empty($lineIndicators['last_call_date']) ? ['date' => (int) $lineIndicators['last_call_date'], 'label' => (string) $lineIndicators['last_call_label']] : null,
				'next_event'    => !empty($lineIndicators['next_event_date']) ? [
					'date'     => (int) $lineIndicators['next_event_date'],
					'label'    => (string) $lineIndicators['next_event_label'],
					'late'     => !empty($lineIndicators['late']),
					'upcoming' => !empty($lineIndicators['upcoming']),
				] : null,
				'company_stats' => $stats[(int) ($origin['soc_id'] ?? 0)] ?? null,
			];
		}

		return [
			'call_list' => [
				'id'    => (int) $callList->id,
				'ref'   => (string) $callList->ref,
				'label' => (string) $callList->label,
			] + $this->getCallListCounts($counts),
			'lines'     => $data,
		];
	}

	/**
	 * Record the call just made to a line of a call list
	 *
	 * As the App does when a number is tapped (ajax/create_call_actioncomm.php), the setup of the call lists permitting
	 * (REEDCRM_CALL_LIST_CREATE_ACTIONCOMM): a phone event, done now, about the object of the line.
	 *
	 * @param  int   $id Id of the line of the call list
	 * @return array     {"recorded": false when the setup records no call, "last_call": {"date", "label"}|null}
	 *
	 * @url POST /calllists/lines/{id}/call
	 *
	 * @throws RestException 403 Not allowed: the user may not call from this call list
	 * @throws RestException 404 Line not found
	 * @throws RestException 500 The event could not be created
	 */
	public function recordCallListLineCall($id): array
	{
		$user = DolibarrApiAccess::$user;
		$line = $this->fetchCallListLine((int) $id, $user);

		if (!getDolGlobalInt('REEDCRM_CALL_LIST_CREATE_ACTIONCOMM')) {
			return ['recorded' => false, 'last_call' => null];
		}

		$result = reedcrm_call_list_record_call($this->db, $user, $line);
		if (!$result['success']) {
			throw new RestException(500, 'Error when recording the call: ' . $result['error']);
		}

		return [
			'recorded'  => true,
			'last_call' => ['date' => (int) $result['event']->datep, 'label' => (string) $result['event']->label],
		];
	}

	/**
	 * Leave a voice note about a line of a call list, once it is called
	 *
	 * The recording goes where ReedCRM keeps the voice notes of the App, the ones its lists play: among the files of the
	 * deal the line is about, as "<date>_audio.wav". A line about no deal files it with its quote, invoice or third party.
	 *
	 * @param  int    $id          Id of the line of the call list
	 * @param  string $filecontent Recording, a WAV file, encoded in base64 {@from body}
	 * @return array               {"filename", "element": "project", "propal", "facture" or "societe", "ref"}
	 *
	 * @url POST /calllists/lines/{id}/voice
	 *
	 * @throws RestException 400 Not an audio recording, or larger than the setup allows (MAIN_UPLOAD_DOC)
	 * @throws RestException 403 Not allowed: the user may not call from this call list, or not add files to its object
	 * @throws RestException 404 Line not found, or about nothing a file can go with
	 * @throws RestException 500 The file could not be written
	 */
	public function addCallListLineVoiceNote($id, $filecontent): array
	{
		$user = DolibarrApiAccess::$user;
		$line = $this->fetchCallListLine((int) $id, $user);

		$content = base64_decode((string) $filecontent, true);
		if ($content === false || $content === '') {
			throw new RestException(400, 'No recording');
		}
		if (strlen($content) > getDolGlobalInt('MAIN_UPLOAD_DOC') * 1024) {
			throw new RestException(400, 'Recording too large');
		}
		$mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($content);
		if (strpos($mimeType, 'audio/') !== 0) {
			throw new RestException(400, 'Not an audio recording');
		}

		$target = $this->getCallListLineFileTarget($line, $user);

		if (!dol_is_dir($target['dir']) && dol_mkdir($target['dir']) < 0) {
			throw new RestException(500, 'Error when creating the directory of the files');
		}
		// Named as the App names its recordings, so that the lists of ReedCRM play it
		$fileName = dol_print_date(dol_now(), 'dayhourlog') . '_audio.wav';
		if (file_put_contents($target['dir'] . '/' . $fileName, $content) === false) {
			throw new RestException(500, 'Error when writing the recording');
		}
		dolChmod($target['dir'] . '/' . $fileName);

		return ['filename' => $fileName, 'element' => $target['element'], 'ref' => $target['ref']];
	}

	/**
	 * Set the status of a line of a call list
	 *
	 * As the buttons of the call list card do (ajax/update_call_list_line_status.php): the setup of the call lists may
	 * record an event or time spent along, whose failures come back as warnings.
	 *
	 * @param  int   $id           Id of the line of the call list
	 * @param  array $request_data {"status": 0 to call, 1 called, 2 no answer, 3 call back}
	 * @return array               {"id", "status", "status_label", "warnings": []}
	 *
	 * @url PUT /calllists/lines/{id}/status
	 *
	 * @throws RestException 400 Unknown status
	 * @throws RestException 403 Not allowed: the user may not call from this call list
	 * @throws RestException 404 Line not found
	 * @throws RestException 500 The line could not be updated
	 */
	public function setCallListLineStatus($id, $request_data = null): array
	{
		global $langs;

		$user = DolibarrApiAccess::$user;
		$line = $this->fetchCallListLine((int) $id, $user);

		$status = $request_data['status'] ?? null;
		if (!is_numeric($status) || !in_array((int) $status, [CallListLine::STATUS_TO_CALL, CallListLine::STATUS_CALLED, CallListLine::STATUS_NO_ANSWER, CallListLine::STATUS_CALLBACK], true)) {
			throw new RestException(400, 'status must be 0 (to call), 1 (called), 2 (no answer) or 3 (call back)');
		}

		$result = reedcrm_call_list_set_line_status($this->db, $user, $line, (int) $status);
		if (!$result['success']) {
			throw new RestException(500, 'Error when updating the line: ' . $result['error']);
		}

		$langs->load('reedcrm@reedcrm');

		return [
			'id'           => (int) $line->id,
			'status'       => (int) $line->status,
			'status_label' => $langs->transnoentities('CallListLineStatus' . ((int) $line->status)),
			'warnings'     => $result['warnings'],
		];
	}

	/**
	 * Download the latest audio recording of a project.
	 *
	 * @param int $id ID of project
	 * @return array array with file content
	 *
	 * @url GET /project/{id}/audio/download
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 404 Not found
	 */
	public function downloadProjectAudio($id) {
	    global $conf;
		if (!DolibarrApiAccess::$user->hasRight('projet', 'lire') && !DolibarrApiAccess::$user->hasRight('projet', 'all', 'lire')) {
			throw new RestException(403);
		}

		$project = new Project($this->db);
		$res = $project->fetch($id);
		if ($res <= 0) {
			throw new RestException(404, 'Project not found');
		}

		require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
		$projectDir = $conf->project->multidir_output[$conf->entity] . '/' . dol_sanitizeFileName($project->ref);
		$audioFiles = dol_dir_list($projectDir, 'files', 0, '\.(mp3|ogg|wav|m4a|aac|webm|opus)$', null, 'date', SORT_DESC);
		
		if (empty($audioFiles)) {
		    throw new RestException(404, 'No audio file found for this project');
		}
		
		$lastAudio = $audioFiles[0];
		$filePath = $projectDir . '/' . $lastAudio['name'];
		
		if (!file_exists($filePath)) {
		    throw new RestException(404, 'File not found on disk');
		}
		
		$content = file_get_contents($filePath);
		
		return [
		    'filename' => $lastAudio['name'],
		    'content-type' => dol_mimetype($lastAudio['name']),
		    'filecontent' => base64_encode($content),
		    'size' => $lastAudio['size'],
		    'date' => $lastAudio['date']
		];
	}

	/**
	 * Get the ticket dashboard of the instance
	 *
	 * The dashboard is computed here, on the instance owning the tickets, and comes back ready to be displayed: its
	 * labels are translated and its links carry the absolute URL of this instance. A caller watching several
	 * instances has nothing left to compute, and the logged time comes along, which the standard API cannot give:
	 * the time of a ticket lives on a task only this instance knows how to name.
	 *
	 * @param  string $period   Number of days the flow indicators cover, 0 for the whole history
	 * @param  int    $userid   Id of the assignee the dashboard is restricted to, 0 for every assignee
	 * @param  int    $tickets  Number of ticket rows to return alongside the dashboard, 0 for none, -1 for all
	 * @param  int    $openonly 1 to keep only the tickets still open in those rows
	 * @param  string $lang     Language the labels are rendered in, empty for the language of the instance
	 * @return array            Dashboard of the instance: widgets, graphs, lists, filters, summary and tickets
	 *
	 * @url GET /ticketdashboard
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 501 Ticket module not enabled on the instance
	 */
	public function ticketDashboard($period = '365', $userid = 0, $tickets = 0, $openonly = 0, $lang = '', $includeclosed = 1)
	{
		$dashboard = $this->prepareTicketDashboard($period, $userid, $lang, $includeclosed);

		$data = $dashboard->load_dashboard();
		if ((int) $tickets != 0) {
			$data['tickets'] = $dashboard->getTicketRows((int) $openonly, max(0, (int) $tickets));
		}
		$data['instance'] = $this->getInstanceInfo();

		return $this->absolutizeUrls($data, $this->getInstanceUrl());
	}

	/**
	 * Get the counters of the ticket dashboard, without the dashboard itself
	 *
	 * A caller comparing several instances puts their counters side by side and only opens the dashboard of one of
	 * them: the summary answers that first screen without rendering any graph.
	 *
	 * @param  string $period Number of days the flow indicators cover, 0 for the whole history
	 * @param  int    $userid Id of the assignee the counters are restricted to, 0 for every assignee
	 * @return array          Counters of the instance and what identifies it
	 *
	 * @url GET /ticketsummary
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 501 Ticket module not enabled on the instance
	 */
	public function ticketSummary($period = '365', $userid = 0, $lang = '', $includeclosed = 1)
	{
		$dashboard = $this->prepareTicketDashboard($period, $userid, $lang, $includeclosed);

		return [
			'summary'  => $dashboard->load_summary(),
			'instance' => $this->getInstanceInfo()
		];
	}

	/**
	 * Get the tickets the ticket dashboard is built on
	 *
	 * The rows carry the third party, the assignee, the exchanges and the logged time the dashboard already
	 * gathered, so a caller listing the tickets of the instance needs this single call.
	 *
	 * @param  string $period   Number of days the flow indicators cover, 0 for the whole history
	 * @param  int    $userid   Id of the assignee the list is restricted to, 0 for every assignee
	 * @param  int    $openonly 1 to keep only the tickets still open
	 * @param  int    $limit    Maximum number of rows, 0 for every ticket of the period
	 * @param  string $lang     Language the labels are rendered in, empty for the language of the instance
	 * @return array            Tickets of the instance, the most recently created first
	 *
	 * @url GET /tickets
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 501 Ticket module not enabled on the instance
	 */
	public function ticketList($period = '365', $userid = 0, $openonly = 0, $limit = 100, $lang = '', $includeclosed = 1)
	{
		$dashboard = $this->prepareTicketDashboard($period, $userid, $lang, $includeclosed);
		$dashboard->load_dashboard();

		$data = [
			'tickets'  => $dashboard->getTicketRows((int) $openonly, max(0, (int) $limit)),
			'instance' => $this->getInstanceInfo()
		];

		return $this->absolutizeUrls($data, $this->getInstanceUrl());
	}

	/**
	 * Build the ticket dashboard of the instance, with the environment its widgets expect
	 *
	 * @param  string $period        Number of days the flow indicators cover, 0 for the whole history
	 * @param  int    $userid        Id of the assignee the dashboard is restricted to, 0 for every assignee
	 * @param  string $lang          Language the labels are rendered in, empty for the language of the instance
	 * @param  int    $includeclosed 1 to count the closed tickets, 0 to read the tickets still open only
	 * @return ReedcrmTicketDashboard
	 *
	 * @throws RestException 403 Not allowed
	 * @throws RestException 501 Ticket module not enabled on the instance
	 */
	private function prepareTicketDashboard($period, $userid, $lang = '', $includeclosed = 1): ReedcrmTicketDashboard
	{
		global $db, $langs;

		if (!DolibarrApiAccess::$user->hasRight('reedcrm', 'read') || !DolibarrApiAccess::$user->hasRight('ticket', 'read')) {
			throw new RestException(403);
		}
		if (!isModEnabled('ticket')) {
			throw new RestException(501, 'Ticket module not enabled on this instance');
		}

		require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
		require_once __DIR__ . '/reedcrmticketdashboard.class.php';

		// The labels belong to the caller reading them, not to the user whose token was used: the language it
		// asks for wins over the one of the instance
		if (!empty($lang) && preg_match('/^[a-z]{2}_[A-Z]{2}$/', $lang)) {
			$langs->setDefaultLang($lang);
		}

		// The dashboard renders translated labels: an API request loads none of the language files a page loads
		$langs->loadLangs(['reedcrm@reedcrm', 'ticket', 'projects', 'companies', 'users', 'other']);

		// The widgets ask the shared form object for their tooltips, an API request has none of the globals of a page
		if (!isset($GLOBALS['form']) || !is_object($GLOBALS['form'])) {
			$GLOBALS['form'] = new Form($db);
		}

		$dashboard = new ReedcrmTicketDashboard($this->db);
		$dashboard->setFilters((string) $period, (int) $userid, (int) $includeclosed);
		$dashboard->setUrlRoot($this->getInstanceUrl());

		return $dashboard;
	}

	/**
	 * Get what identifies the instance answering the call
	 *
	 * @return array Name, URL, entity and ReedCRM version of the instance
	 */
	private function getInstanceInfo(): array
	{
		global $conf, $mysoc;

		return [
			'name'    => $mysoc->name,
			'url'     => $this->getInstanceUrl(),
			'entity'  => (int) $conf->entity,
			'version' => getDolGlobalString('REEDCRM_VERSION'),
			'date'    => dol_now()
		];
	}

	/**
	 * Get the URL the instance is reached at from the outside
	 *
	 * DOL_MAIN_URL_ROOT is what the instance knows of itself. An instance published behind a reverse proxy answers
	 * on another URL, which REEDCRM_API_PUBLIC_URL overrides.
	 *
	 * @return string Absolute root URL, without its trailing slash
	 */
	private function getInstanceUrl(): string
	{
		return rtrim(getDolGlobalString('REEDCRM_API_PUBLIC_URL', DOL_MAIN_URL_ROOT), '/');
	}

	/**
	 * Rewrite the links of a payload with the absolute URL of the instance
	 *
	 * The dashboard carries rendered HTML, and every link Dolibarr renders is relative to the instance that
	 * rendered it. Displayed on another instance those links would point at pages of the caller, so they are
	 * rewritten once, here, rather than being guessed at the other end. Only the links Dolibarr rendered are
	 * concerned: the dashboard builds its own from the absolute root it was given.
	 *
	 * @param  mixed  $data         Payload to walk through
	 * @param  string $absoluteRoot Absolute root URL of the instance
	 * @return mixed                Payload whose links are absolute
	 */
	private function absolutizeUrls($data, string $absoluteRoot)
	{
		if (is_array($data)) {
			foreach ($data as $key => $value) {
				$data[$key] = $this->absolutizeUrls($value, $absoluteRoot);
			}

			return $data;
		}

		if (!is_string($data) || $data === '') {
			return $data;
		}

		// The URLs the dashboard builds itself are already absolute: matching on the attribute leaves them alone,
		// since what follows it is then the scheme and not the root of the instance
		return preg_replace('#(href|src)="' . preg_quote(DOL_URL_ROOT, '#') . '/#', '$1="' . $absoluteRoot . '/', $data);
	}

	/**
	 * Check that the user reads call lists, his own ones at least, and load what the call lists need
	 *
	 * @param  User $user User of the API key
	 * @return void
	 *
	 * @throws RestException 403 Not allowed
	 */
	private function checkCallListReadRight(User $user): void
	{
		if (!$user->hasRight('reedcrm', 'call_list', 'read') && !$user->hasRight('reedcrm', 'call_list', 'read_subordinates') && !$user->hasRight('reedcrm', 'call_list', 'read_all')) {
			throw new RestException(403, 'No right to read call lists');
		}

		require_once __DIR__ . '/calllist.class.php';
		require_once __DIR__ . '/calllistline.class.php';
		require_once __DIR__ . '/reedcrmmissedcalllist.class.php';
		require_once __DIR__ . '/../lib/reedcrm_call_list.lib.php';
		require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
	}

	/**
	 * Fetch a call list the user may read, of the entities of the API key
	 *
	 * @param  int  $id   Id of the call list
	 * @param  User $user User of the API key
	 * @return CallList
	 *
	 * @throws RestException 403 Not allowed: the user may not read this call list
	 * @throws RestException 404 Call list not found
	 */
	private function fetchCallList(int $id, User $user): CallList
	{
		$this->checkCallListReadRight($user);

		$callList = new CallList($this->db);
		if ($id <= 0 || $callList->fetch($id) <= 0 || (int) $callList->status === CallList::STATUS_DELETED || !in_array((string) $callList->entity, explode(',', getEntity('call_list')), true)) {
			throw new RestException(404, 'Call list not found');
		}
		if (!reedcrm_call_list_user_can_read($user, $callList)) {
			throw new RestException(403, 'Not allowed to read this call list');
		}

		return $callList;
	}

	/**
	 * Fetch a line of a call list the user may call from: he reads the list and writes on call lists, as on the card
	 *
	 * @param  int  $id   Id of the line
	 * @param  User $user User of the API key
	 * @return CallListLine
	 *
	 * @throws RestException 403 Not allowed: the user may not call from this call list
	 * @throws RestException 404 Line, or its call list, not found
	 */
	private function fetchCallListLine(int $id, User $user): CallListLine
	{
		$this->checkCallListReadRight($user);
		if (!$user->hasRight('reedcrm', 'call_list', 'write')) {
			throw new RestException(403, 'No right to write on call lists');
		}

		$line = new CallListLine($this->db);
		if ($id <= 0 || $line->fetch($id) <= 0 || (int) $line->status === CallListLine::STATUS_DELETED) {
			throw new RestException(404, 'Line not found');
		}
		$this->fetchCallList((int) $line->fk_call_list, $user);

		return $line;
	}

	/**
	 * Find where the files about a line go: its deal, else its quote or invoice, else its third party, among those the
	 * user may add files to
	 *
	 * @param  CallListLine $line Line of a call list
	 * @param  User         $user User of the API key
	 * @return array              ['element' => 'project', 'propal', 'facture' or 'societe', 'ref', 'dir']
	 *
	 * @throws RestException 403 Not allowed: the user may not add files to the object of the line
	 * @throws RestException 404 The line is about nothing a file can go with
	 */
	private function getCallListLineFileTarget(CallListLine $line, User $user): array
	{
		global $conf;

		$indicators = reedcrm_call_list_get_line_indicators($this->db, [$line]);
		$origin     = $indicators[(int) $line->id]['origin'] ?? [];

		if (!empty($origin['project']) && isModEnabled('project')) {
			$project = new Project($this->db);
			if ($project->fetch((int) $origin['project']) <= 0) {
				throw new RestException(404, 'Deal not found');
			}
			if (!$user->hasRight('projet', 'creer') || $project->restrictedProjectArea($user, 'write') <= 0) {
				throw new RestException(403, 'Not allowed to add files to this deal');
			}
			return ['element' => 'project', 'ref' => (string) $project->ref, 'dir' => $conf->project->multidir_output[$project->entity ?: $conf->entity] . '/' . dol_sanitizeFileName($project->ref)];
		}

		$type = (string) ($origin['type'] ?? '');
		if ($type === 'propal' || $type === 'facture') {
			$isPropal = $type === 'propal';
			if (!$user->hasRight($isPropal ? 'propal' : 'facture', 'creer')) {
				throw new RestException(403, 'Not allowed to add files to this ' . ($isPropal ? 'quote' : 'invoice'));
			}
			require_once DOL_DOCUMENT_ROOT . ($isPropal ? '/comm/propal/class/propal.class.php' : '/compta/facture/class/facture.class.php');
			$object = $isPropal ? new Propal($this->db) : new Facture($this->db);
			if ($object->fetch((int) $origin['id']) <= 0) {
				throw new RestException(404, 'Object of the line not found');
			}
			$output = $isPropal ? $conf->propal->multidir_output : $conf->facture->multidir_output;
			return ['element' => $type, 'ref' => (string) $object->ref, 'dir' => $output[$object->entity ?: $conf->entity] . '/' . dol_sanitizeFileName($object->ref)];
		}

		if (!empty($origin['soc_id'])) {
			if (!$user->hasRight('societe', 'creer')) {
				throw new RestException(403, 'Not allowed to add files to this third party');
			}
			$company = new Societe($this->db);
			if ($company->fetch((int) $origin['soc_id']) <= 0) {
				throw new RestException(404, 'Third party of the line not found');
			}
			return ['element' => 'societe', 'ref' => (string) $company->name, 'dir' => $conf->societe->multidir_output[$company->entity ?: $conf->entity] . '/' . (int) $company->id];
		}

		throw new RestException(404, 'The line is about nothing a file can go with');
	}

	/**
	 * Get the projects the lines of a call list are about, as the cards of the App show them: title and probability
	 *
	 * @param  array $indicators Indicators of the lines, see reedcrm_call_list_get_line_indicators()
	 * @return array             [project id => ['id', 'title', 'percent' => float|null]]
	 */
	private function getCallListProjects(array $indicators): array
	{
		$projectIds = [];
		foreach ($indicators as $lineIndicators) {
			if (!empty($lineIndicators['origin']['project'])) {
				$projectIds[] = (int) $lineIndicators['origin']['project'];
			}
		}
		if (empty($projectIds) || !isModEnabled('project')) {
			return [];
		}

		$projects = [];
		$resql    = $this->db->query('SELECT rowid, title, opp_percent, opp_amount FROM ' . $this->db->prefix() . 'projet WHERE rowid IN (' . $this->db->sanitize(implode(',', array_unique($projectIds))) . ')');
		while ($resql && ($obj = $this->db->fetch_object($resql))) {
			$projects[(int) $obj->rowid] = [
				'id'      => (int) $obj->rowid,
				'title'   => (string) $obj->title,
				'percent' => $obj->opp_percent !== null ? (float) $obj->opp_percent : null,
				'amount'  => $obj->opp_amount !== null ? (float) $obj->opp_amount : null,
			];
		}

		return $projects;
	}

	/**
	 * Get what the third parties of the lines weigh, as the boxes of the customer card (comm/card.php) and the one ReedCRM
	 * adds there show it: all the proposals, the invoices but the drafts and the replaced ones, the opportunities
	 *
	 * @param  array $indicators Indicators of the lines, see reedcrm_call_list_get_line_indicators()
	 * @param  User  $user       User reading the call list
	 * @return array             [third party id => ['proposals' => float|null, 'invoices' => float|null, 'opportunities' => float|null]]
	 */
	private function getCallListCompanyStats(array $indicators, User $user): array
	{
		$socIds = [];
		foreach ($indicators as $lineIndicators) {
			if (!empty($lineIndicators['origin']['soc_id'])) {
				$socIds[(int) $lineIndicators['origin']['soc_id']] = (int) $lineIndicators['origin']['soc_id'];
			}
		}
		if (empty($socIds)) {
			return [];
		}

		$readProposals     = isModEnabled('propal') && $user->hasRight('propal', 'lire');
		$readInvoices      = isModEnabled('invoice') && $user->hasRight('facture', 'lire');
		$readOpportunities = isModEnabled('project') && $user->hasRight('projet', 'lire');

		// Opportunities of all the projects of the third party, as the box ReedCRM adds to the customer card
		$opportunities = [];
		if ($readOpportunities) {
			$sql  = 'SELECT fk_soc, SUM(opp_amount) as amount FROM ' . $this->db->prefix() . 'projet';
			$sql .= ' WHERE fk_soc IN (' . $this->db->sanitize(implode(',', $socIds)) . ') AND entity IN (' . getEntity('project') . ')';
			$sql .= ' GROUP BY fk_soc';
			$resql = $this->db->query($sql);
			while ($resql && ($obj = $this->db->fetch_object($resql))) {
				$opportunities[(int) $obj->fk_soc] = (float) $obj->amount;
			}
		}

		$stats   = [];
		$company = new Societe($this->db);
		foreach ($socIds as $socId) {
			$company->id = $socId;

			$proposals = $readProposals ? $company->getOutstandingProposals() : null;
			$invoices  = $readInvoices ? $company->getOutstandingBills('customer', 0) : null;

			$stats[$socId] = [
				'proposals'     => is_array($proposals) ? (float) $proposals['total_ht'] : null,
				'invoices'      => is_array($invoices) ? (float) $invoices['total_ht'] : null,
				'opportunities' => $readOpportunities ? ($opportunities[$socId] ?? 0.0) : null,
			];
		}

		return $stats;
	}

	/**
	 * Return the numbers of calls of a call list by result
	 *
	 * @param  array $counts Number of lines by status [status => number], the lines taken off the list left out
	 * @return array         {"to_call", "no_answer", "callback", "called", "total"}
	 */
	private function getCallListCounts(array $counts): array
	{
		return [
			'to_call'   => $counts[CallListLine::STATUS_TO_CALL] ?? 0,
			'no_answer' => $counts[CallListLine::STATUS_NO_ANSWER] ?? 0,
			'callback'  => $counts[CallListLine::STATUS_CALLBACK] ?? 0,
			'called'    => $counts[CallListLine::STATUS_CALLED] ?? 0,
			'total'     => array_sum($counts),
		];
	}

	// END ALL UNIQUE OBJECT API ROUTE

}
