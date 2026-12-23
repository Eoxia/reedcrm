<?php
/* Copyright (C) 2025 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/view/eventpro/eventpro_actions.tpl.php
 * \ingroup reedcrm
 * \brief   eventPro action handlers (create_contact, create_project, add_event, create_ticket, send), shared by the
 *          desktop card (view/procard.php) and the mobile App form (view/frontend/pwa_relaunch.php).
 *          Expects $action, $id, $fromType, $object, $actionComm, $category, $isModal, $currentTab,
 *          $langs, $user and $db to be in scope, exactly as the desktop card sets them up.
 *          Both pages redirect to themselves by default; a caller may override the destination with
 *          $eventProRedirectAfterEvent / $eventProRedirectAfterTicket before including this file.
 *          A page offering the voice note beside the description sets $eventProVoiceContext
 *          (reedcrm_eventpro_voice_context()): the recording is then attached to the new event.
 */

if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

if (empty($eventProRedirectAfterEvent)) {
    $eventProRedirectAfterEvent = $_SERVER['PHP_SELF'] . '?from_id=' . $id . '&from_type=' . $fromType . '&tab=note';
}
if (empty($eventProRedirectAfterTicket)) {
    $eventProRedirectAfterTicket = $_SERVER['PHP_SELF'] . '?from_id=' . $id . '&from_type=' . $fromType . '&tab=ticket';
}

    // Action to create contact
    if ($action == 'create_contact') {
        require_once DOL_DOCUMENT_ROOT . '/core/lib/company.lib.php';
        
        $contact = new Contact($db);
        $contact->socid = GETPOSTINT('socid') ?: (isset($object->thirdparty->id) ? $object->thirdparty->id : 0);
        $contact->lastname = GETPOST('new_contact_lastname', 'alpha');
        $contact->firstname = GETPOST('new_contact_firstname', 'alpha');
        $contact->poste = GETPOST('new_contact_job', 'alphanohtml');
        $contact->phone_pro = GETPOST('new_contact_phone_pro', 'alpha');
        $contact->email = GETPOST('new_contact_email', 'email');
        $contact->statut = 1; // Active
        
        // Return JSON response for AJAX
        header('Content-Type: application/json');
        
        if (empty($contact->lastname)) {
            echo json_encode([
                'success' => false,
                'error' => $langs->trans('ErrorFieldRequired', $langs->transnoentities('Lastname'))
            ]);
            exit;
        }
        
        if (empty($contact->socid)) {
            echo json_encode([
                'success' => false,
                'error' => $langs->trans('ErrorFieldRequired', $langs->transnoentities('ThirdParty'))
            ]);
            exit;
        }
        
        $result = $contact->create($user);
        if ($result > 0) {
            // Fetch the contact to get full data
            $contact->fetch($result);
            
            echo json_encode([
                'success' => true,
                'contact_id' => $result,
                'contact_label' => $contact->getFullName($langs)
            ]);
            exit;
        } else {
            $errorMsg = $contact->error;
            if (empty($errorMsg) && !empty($contact->errors)) {
                $errorMsg = implode(', ', $contact->errors);
            }
            if (empty($errorMsg)) {
                $errorMsg = $langs->trans('Error');
            }
            echo json_encode([
                'success' => false,
                'error' => $errorMsg
            ]);
            exit;
        }
    }

    // Action to create a project from the "+" button of a project select (JSON response for AJAX)
    if ($action == 'create_project') {
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $langs->load('projects');

        header('Content-Type: application/json');

        if (!isModEnabled('project') || !$user->hasRight('projet', 'creer')) {
            echo json_encode(['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')]);
            exit;
        }

        $project        = new Project($db);
        $project->title = GETPOST('new_project_title', 'alphanohtml');
        $project->socid = GETPOSTINT('socid') ?: (isset($object->thirdparty->id) ? $object->thirdparty->id : 0);
        if (empty($project->title)) {
            echo json_encode(['success' => false, 'error' => $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('ProjectLabel'))]);
            exit;
        }

        list($refProjectMod) = saturne_require_objects_mod(['project' => getDolGlobalString('PROJECT_ADDON', 'mod_project_simple')]);

        $thirdparty = new Societe($db);
        if ($project->socid > 0) {
            $thirdparty->fetch($project->socid);
        }

        $project->ref        = $refProjectMod->getNextValue($thirdparty, $project);
        $project->date_c     = dol_now();
        $project->date_start = dol_now();
        $project->status     = Project::STATUS_VALIDATED; // The project select disables draft projects: a draft could not be picked
        $project->usage_task = 1;
        if (getDolGlobalInt('PROJECT_USE_OPPORTUNITIES')) {
            $project->usage_task = 0; // Followed from its first task on, see reedcrm_project_follow_tasks()
            // Same default opportunity status as the quick creation
            $project->usage_opportunity = 1;
            $project->opp_status        = getDolGlobalInt('REEDCRM_PROJECT_OPPORTUNITY_STATUS_VALUE');
            $project->opp_percent       = $project->opp_status > 0 ? (float) dol_getIdFromCode($db, $project->opp_status, 'c_lead_status', 'rowid', 'percent') : 0;
            $project->opp_amount        = price2num(GETPOST('new_project_amount', 'alpha'));
        }

        $result = $project->create($user);
        if ($result > 0) {
            $project->add_contact($user->id, 'PROJECTLEADER', 'internal');

            // Same label as the options of the project select (FormProjets::select_projects_list)
            $projectLabel = dol_trunc($project->ref, 18) . ', ' . dol_trunc($project->title, 64);
            if ($thirdparty->id > 0) {
                $projectLabel .= ' - ' . $thirdparty->name . ($thirdparty->name_alias ? ' (' . $thirdparty->name_alias . ')' : '');
            }

            echo json_encode([
                'success'       => true,
                'project_id'    => $result,
                'project_label' => $projectLabel,
                'message'       => $langs->transnoentities('ProjectCreatedInDolibarr', $project->ref)
            ]);
        } else {
            $errorMsg = $project->error ?: implode(', ', $project->errors);
            echo json_encode(['success' => false, 'error' => $errorMsg ?: $langs->transnoentities('Error')]);
        }
        exit;
    }

    // Action to add commercial relaunch event
    if ($action == 'add_event') {
        $actionComm->socid             = GETPOSTINT('socid');
        // Several contacts may take part in the event (contactid[]): the first one is its main contact, as on the
        // event card of the core. GETPOST also reads a single contactid
        $eventContactIds = array_values(array_unique(array_filter(array_map('intval', GETPOST('contactid', 'array:int')), static function ($contactId) {
            return $contactId > 0;
        })));
        foreach ($eventContactIds as $eventContactId) {
            $actionComm->socpeopleassigned[$eventContactId] = $eventContactId;
        }
        if (!empty($eventContactIds)) {
            $actionComm->contact_id = $eventContactIds[0];
        }
        // "Voicemail" button (eventpro_voicemail.tpl.php): nobody answered, the rest of the form does not have to be filled in
        $isVoicemail                   = GETPOSTINT('voicemail') > 0;
        $actionComm->type_code         = $isVoicemail ? 'AC_TEL' : GETPOST('actioncode', 'aZ09');

        // Done unless another status was chosen: the form mostly logs what has just happened
        $eventPercentage        = GETPOSTISSET('event_percentage') && !$isVoicemail ? GETPOSTINT('event_percentage') : 100;
        $actionComm->percentage = array_key_exists($eventPercentage, reedcrm_get_event_statuses()) ? $eventPercentage : 100;

        $datep = dol_mktime(GETPOSTINT('event_hour'), GETPOSTINT('event_min'), 0, GETPOSTINT('event_month'), GETPOSTINT('event_day'), GETPOSTINT('event_year'), 'tzuserrel');
        if ($datep > 0) {
            $actionComm->datep = $datep;
        } else {
            $actionComm->datep = dol_now();
        }

        // Duration typed beside the date: the event ends that long after it starts
        $eventDuration = $isVoicemail ? reedcrm_get_event_default_durations()['voicemail'] : max(0, GETPOSTINT('event_duration'));
        if ($eventDuration > 0) {
            $actionComm->datef = $actionComm->datep + $eventDuration * 60;
        }

        $actionComm->fk_project   = GETPOST('project_id', 'int');
        // The form of a task names who it is for, the others log an event of the user
        $eventUserId              = GETPOSTINT('event_user_id') ?: $user->id;
        $actionComm->userownerid  = $eventUserId;
        $actionComm->userassigned = [$eventUserId => ['id' => $eventUserId]];

        $actionComm->label        = GETPOST('title');
        $actionComm->note_private = GETPOST('description', 'restricthtml');
        if ($isVoicemail) {
            $actionComm->label = implode(' - ', array_filter([$langs->transnoentities('Voicemail'), trim($actionComm->label)]));
        }

        // "@" mentions of the title and of the description (#851): the people mentioned take part in the event
        require_once __DIR__ . '/../../../../lib/reedcrm_mention.lib.php';
        $mentionUserIds    = GETPOST('mention_user_ids', 'array:int');
        $mentionContactIds = GETPOST('mention_contact_ids', 'array:int');
        $eventMentions     = reedcrm_mention_resolve($db, $user, (int) $actionComm->socid, (int) $actionComm->fk_project, $mentionUserIds, $mentionContactIds, $actionComm->label . "\n" . $actionComm->note_private);
        foreach (array_keys($eventMentions['users']) as $mentionUserId) {
            $actionComm->userassigned[$mentionUserId] = ['id' => $mentionUserId, 'transparency' => 0];
        }
        foreach (array_keys($eventMentions['contacts']) as $mentionContactId) {
            $actionComm->socpeopleassigned[$mentionContactId] = $mentionContactId;
        }

        // Proposals ticked under the note tab (eventpro_proposals.tpl.php): what the relaunch was about
        require_once __DIR__ . '/../../../../lib/reedcrm_relaunch.lib.php';
        $relaunchProposalIds = reedcrm_get_posted_relaunch_proposals($db, $user, $object);

        // Ticket whose card the form was opened from
        $relaunchTicketId = reedcrm_get_posted_relaunch_ticket($db, $user, $object);

        $result = reedcrm_create_relaunch_event($actionComm, $user, $relaunchProposalIds, $relaunchTicketId);

        $category->fetch(getDolGlobalInt('REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG'));
        $category->add_type($actionComm, 'actioncomm');

        // Voice note recorded beside the description, on the pages offering it ($eventProVoiceContext, App)
        if ($result > 0 && !empty($eventProVoiceContext) && reedcrm_eventpro_voice_attach($actionComm, $eventProVoiceContext) < 0) {
            setEventMessages($langs->trans('ErrorEventVoiceNotAttached'), null, 'warnings');
        }

        // Relaunches still to do ticked under the note tab (view_eventpro_actioncomm_note.tpl.php): the exchange this
        // event logs dealt with their subjects, they are closed with it, and their description names it
        $closedEvents = 0;
        $closeEventIds = GETPOST('close_event_ids', 'array:int');
        if ($result > 0 && !empty($closeEventIds)) {
            [$closeProjectId, $closeSocid] = reedcrm_get_relaunch_object_scope($object);
            $closedEvents = reedcrm_close_relaunch_events($db, $user, $closeEventIds, $closeProjectId, $closeSocid, $actionComm);
        }
        $eventCreatedMessage = $langs->trans('EventCreated');
        if ($closedEvents > 0) {
            $eventCreatedMessage .= '. ' . $langs->trans('RelaunchEventsClosed', $closedEvents);
        }

        // Missed calls ticked under the note tab (eventpro_missed_calls.tpl.php): the event answers them
        $linkedCalls = $result > 0 ? reedcrm_eventpro_link_missed_calls($db, $user, GETPOST('phone_call_ids', 'array:int'), $actionComm) : 0;
        if ($linkedCalls > 0) {
            $eventCreatedMessage .= '. ' . $langs->trans('TelephonyCallsLinked', $linkedCalls);
        }

        // The duration of a done event is time spent on its project, logged on the commercial follow-up task.
        // An event still to do has not taken any time yet
        $timeSpentError = '';
        if ($result > 0 && $actionComm->percentage == 100) {
            require_once __DIR__ . '/../../../../lib/reedcrm_timespent.lib.php';

            $timeSpentError = reedcrm_timespent_add_from_event($db, $user, $actionComm, $eventDuration);
        }

        // The ticked box is what asks for the reminder: an empty title used to drop it without a word.
        // A voicemail is always called back: on the date of the reminder when the box is ticked, the next working day otherwise
        $reminderTicked = GETPOSTINT('add_reminder') > 0;
        if ($result > 0 && ($reminderTicked || $isVoicemail)) {
            $dateReminder = $reminderTicked ? dol_mktime(GETPOSTINT('reminder_hour'), GETPOSTINT('reminder_min'), 0, GETPOSTINT('reminder_month'), GETPOSTINT('reminder_day'), GETPOSTINT('reminder_year'), 'tzuserrel') : reedcrm_get_voicemail_callback_date((int) $actionComm->datep);

            $reminderLabel = trim(GETPOST('reminder_title', 'alphanohtml'));
            if ($reminderLabel === '') {
                $reminderLabel = $langs->transnoentities('QuickCreationReminderDefaultLabel', $object->title ?? $object->name ?? $object->ref);
            }

            $reminderType = $reminderTicked ? GETPOST('reminder_actioncode', 'aZ09') : 'AC_TEL';
            if (!array_key_exists($reminderType, reedcrm_get_relaunch_type_options())) {
                $reminderType = 'AC_OTH';
            }

            // A new event, owned by the user to remind: reusing the event created above kept its type.
            // $result is deliberately not overwritten: a failed reminder used to be reported to the user
            // as a failed event, and blocked the opportunity update below.
            $reminderUserId = GETPOSTINT('reminder_user_id') ?: $user->id;
            // "@" mentions of the reminder title: the colleagues are reminded too, the contacts linked to it
            $reminderMentions = reedcrm_mention_resolve($db, $user, (int) $actionComm->socid, (int) $actionComm->fk_project, $mentionUserIds, $mentionContactIds, $reminderLabel);
            reedcrm_create_call_reminder($db, $user, $reminderLabel, $dateReminder > 0 ? $dateReminder : dol_now(), $reminderUserId, (int) $actionComm->fk_project, (int) $actionComm->socid, (int) ($eventContactIds[0] ?? 0), $reminderType, array_keys($reminderMentions['users']), ['duration' => GETPOSTINT('reminder_duration'), 'contact_ids' => array_keys($reminderMentions['contacts']), 'proposal_ids' => $relaunchProposalIds, 'ticket_id' => $relaunchTicketId]);
            if ($isVoicemail) {
                $eventCreatedMessage = $langs->trans('VoicemailLogged', dol_print_date($dateReminder, 'dayhour', 'tzuserrel'));
            }
        }

        $newOpportunityPercent = GETPOST('new_opportunity_percent');
        $newOpportunityStatus  = GETPOST('new_opportunity_status');
        if ($result > 0 && ($object->opp_percent != $newOpportunityPercent || $object->opp_status != $newOpportunityStatus)) {
            $object->opp_percent = $newOpportunityPercent;
            $object->opp_status  = $newOpportunityStatus;
            $result = $object->update($user);
        }

        if ($result > 0) {
            if ($isModal) {
                header('Content-Type: application/json');
                // The Todo shows the cards of the events this changed, the one created first (todo_kanban.js)
                $changedEventIds = array_merge([(int) $actionComm->id], array_map('intval', $closeEventIds));
                echo json_encode(['success' => true, 'message' => $eventCreatedMessage, 'warning' => $timeSpentError, 'event_ids' => $changedEventIds]);
                exit;
            }
            setEventMessages($eventCreatedMessage, null);
            if ($timeSpentError !== '') {
                setEventMessages($timeSpentError, null, 'warnings');
            }
            header('Location: ' . $eventProRedirectAfterEvent);
            exit;
        } else {
            if ($isModal) {
                header('Content-Type: application/json');
                $errorMsg = $actionComm->error;
                if (empty($errorMsg) && !empty($actionComm->errors)) {
                    $errorMsg = implode(', ', $actionComm->errors);
                }
                echo json_encode(['success' => false, 'error' => $errorMsg ?: $langs->trans('Error')]);
                exit;
            }
            setEventMessages($actionComm->error, $actionComm->errors, 'errors');
        }
    }

    // Action to add a direct reminder, without logging a completed event first (#873). This is what
    // the right-hand button of the relaunch widget posts.
    if ($action == 'add_reminder') {
        $reminderDate  = dol_mktime(GETPOSTINT('reminder_hour'), GETPOSTINT('reminder_min'), 0, GETPOSTINT('reminder_month'), GETPOSTINT('reminder_day'), GETPOSTINT('reminder_year'), 'tzuserrel');
        $reminderLabel = trim(GETPOST('reminder_title', 'alphanohtml'));
        $reminderNote  = GETPOST('description', 'restricthtml');

        $reminderId = -1;
        if ($reminderLabel !== '') {
            // "@" mentions of the title and of the note (#851): the colleagues are reminded too, the contacts linked to it
            require_once __DIR__ . '/../../../../lib/reedcrm_mention.lib.php';
            require_once __DIR__ . '/../../../../lib/reedcrm_relaunch.lib.php';
            $reminderProjectId = GETPOSTINT('project_id') ?: ($fromType == 'project' ? (int) $id : 0);
            $reminderMentions  = reedcrm_mention_resolve($db, $user, GETPOSTINT('socid'), $reminderProjectId, GETPOST('mention_user_ids', 'array:int'), GETPOST('mention_contact_ids', 'array:int'), $reminderLabel . "\n" . $reminderNote);

            $reminderId = reedcrm_create_call_reminder(
                $db,
                $user,
                $reminderLabel,
                $reminderDate > 0 ? $reminderDate : dol_now(),
                GETPOSTINT('reminder_user_id') ?: $user->id,
                $reminderProjectId,
                GETPOSTINT('socid'),
                GETPOSTINT('contactid'),
                GETPOST('actioncode', 'aZ09') ?: 'AC_OTH',
                array_keys($reminderMentions['users']),
                ['duration' => GETPOSTINT('reminder_duration'), 'note' => $reminderNote, 'contact_ids' => array_keys($reminderMentions['contacts']), 'proposal_ids' => reedcrm_get_posted_relaunch_proposals($db, $user, $object), 'ticket_id' => reedcrm_get_posted_relaunch_ticket($db, $user, $object)]
            );
        }

        if ($reminderId > 0) {
            // Reminder added from the list of the missed calls: it is planned for that call
            $actionComm->id         = $reminderId;
            $actionComm->socid      = GETPOSTINT('socid');
            $actionComm->contact_id = GETPOSTINT('contactid');
            reedcrm_eventpro_link_missed_calls($db, $user, GETPOST('phone_call_ids', 'array:int'), $actionComm);

            if ($isModal) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'message' => $langs->trans('RelaunchReminderCreated')]);
                exit;
            }
            setEventMessages($langs->trans('RelaunchReminderCreated'), null);
            header('Location: ' . $eventProRedirectAfterEvent);
            exit;
        }

        if ($isModal) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $langs->trans('RelaunchReminderTitleRequired')]);
            exit;
        }
        setEventMessages($langs->trans('RelaunchReminderTitleRequired'), null, 'errors');
    }

    // Action to create ticket
    if ($action == 'create_ticket' && isModEnabled('ticket')) {
        $error = 0;
        $errorMessages = [];

        // Validate required fields
        if (empty(GETPOST('ticket_subject', 'alphanohtml'))) {
            $errorMessages[] = $langs->trans("ErrorFieldRequired", $langs->transnoentities("Subject"));
            $error++;
        }
        if (empty(GETPOST('ticket_type', 'aZ09'))) {
            $errorMessages[] = $langs->trans("ErrorFieldRequired", $langs->transnoentities("Type"));
            $error++;
        }
        if (empty(GETPOST('ticket_category', 'aZ09'))) {
            $errorMessages[] = $langs->trans("ErrorFieldRequired", $langs->transnoentities("Category"));
            $error++;
        }

        if ($error && $isModal) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => implode(', ', $errorMessages)]);
            exit;
        }

        if ($error && !$isModal) {
            foreach ($errorMessages as $msg) {
                setEventMessages($msg, null, 'errors');
            }
        }

        if (!$error) {
        $ticket = new Ticket($db);

        // Get form data
        $ticket->ref = $ticket->getDefaultRef($user);
        $ticket->subject = GETPOST('ticket_subject', 'alphanohtml');
        $ticket->message = GETPOST('ticket_message', 'restricthtml');
        $ticket->fk_project = GETPOST('project_id');
            $ticket->fk_soc = GETPOST('ticket_socid', 'int') ?: (isset($object->thirdparty->id) ? $object->thirdparty->id : 0);
        $ticket->fk_user_assign = GETPOST('ticket_user_assign', 'int');
        $ticket->type_code = GETPOST('ticket_type', 'aZ09');
        $ticket->category_code = GETPOST('ticket_category', 'aZ09');
        $ticket->timing = GETPOST('ticket_timing', 'int');
        $ticket->status = 0; // New ticket

        // Handle date start
        $date_start = GETPOST('ticket_date_start', 'int');
        if ($date_start > 0) {
            $ticket->datec = $date_start;
        } else {
            $ticket->datec = dol_now();
        }

        // Set contact if selected
        $contactid = GETPOST('ticket_contact_id', 'int');
        if ($contactid > 0) {
            $ticket->context['contactid'] = $contactid;
        }

        // Disable email notifications for ticket creation
        $ticket->context['disableticketemail'] = 1;

        // Create the ticket
        $result = $ticket->create($user);

        if ($result > 0) {
                // Link ticket to project if project is set
                $projectid = GETPOST('project_id', 'int');
                if ($projectid > 0) {
                    $ticket->setProject($projectid);
                } elseif ($fromType == 'project' && $id > 0) {
                    // If created from a project, link to that project
                    $ticket->setProject($id);
                }

                // Link ticket to thirdparty (already set via fk_soc, but ensure link is created)
                if ($ticket->fk_soc > 0) {
                    // The fk_soc is already set, but we can also create an object link if needed
                    // This is optional as fk_soc already links the ticket to the thirdparty
                    $ticket->add_object_linked('societe', $ticket->fk_soc, $user);
                }

            if ($isModal) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => $langs->trans('TicketCreated')]);
                    exit;
                }
            setEventMessages($langs->trans("TicketCreated"), null, 'mesgs');
                // Redirect to avoid resubmission - include tab to show ticket tab
                header('Location: ' . $eventProRedirectAfterTicket);
            exit;
        } else {
                if ($isModal) {
                    header('Content-Type: application/json');
                    $errorMsg = $ticket->error;
                    if (empty($errorMsg) && !empty($ticket->errors)) {
                        $errorMsg = implode(', ', $ticket->errors);
                    }
                    echo json_encode(['success' => false, 'error' => $errorMsg ?: $langs->trans('Error')]);
                    exit;
                }
            setEventMessages($ticket->error, $ticket->errors, 'errors');
                // Stay on ticket tab to show errors
                $currentTab = 'ticket';
            }
        } else {
            // Stay on ticket tab to show errors
            $currentTab = 'ticket';
        }
    }

    // Action of the email tab: the core send form posts "send" to apply a template, to attach or remove a file
    // and to send. Nothing handled it, so the card rendered an empty page
    if ($action == 'send' && !empty($permissiontoadd)) {
        if (GETPOST('cancel', 'alpha')) {
            $action     = '';
            $currentTab = 'note';
        } else {
            // Applying a template only shows the form again, filled with it
            if (GETPOST('modelselected', 'alpha')) {
                $action = 'presend';
            }

            $eventProSendTriggers = ['societe' => 'COMPANY_SENTBYMAIL', 'project' => 'PROJECT_SENTBYMAIL'];
            $triggersendname      = $eventProSendTriggers[$object->element] ?? '';
            if ($object->element == 'project') {
                $autocopy = 'MAIN_MAIL_AUTOCOPY_PROJECT_TO';
            }
            // Once sent, the include redirects to PHP_SELF?<paramname>=<id>: the card also needs its type
            $paramname = 'from_type=' . $fromType . '&from_id';
            include DOL_DOCUMENT_ROOT . '/core/actions_sendmails.inc.php';

            // Not sent (template, file, error): the email tab shows the form again
            $action     = '';
            $currentTab = 'email';
        }
    }
