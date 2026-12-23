<?php

?>

<form action="<?php echo $_SERVER['PHP_SELF'] . '?from_id=' . $id . '&from_type=' . $fromType . '&tab=' . $currentTab; ?>" method="POST" class="border" id="addeventform">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <input type="hidden" name="action" value="add_event">
    <input type="hidden" name="from_id" value="<?php echo $id; ?>">
    <input type="hidden" name="from_type" value="<?php echo $fromType; ?>">
    <input type="hidden" name="tab" value="<?php echo $currentTab; ?>">
    <?php if (GETPOSTINT('ticket_id') > 0) : ?>
        <input type="hidden" name="ticket_id" value="<?php echo GETPOSTINT('ticket_id'); ?>">
    <?php endif; ?>

    <div id="id-container" class="template-pwa">
        <?php // Title of the side modal (eventpro.js copies it there): the name of the button of the widget, as the reminder form ?>
        <div id="reedcrm-modal-title-data" hidden>
            <?php echo img_picto('', 'action', 'class="pictofixedwidth"'); ?>
            <?php echo dol_escape_htmltag($langs->trans(!empty($eventProTask) ? 'NewTask' : 'RelaunchAddFullEvent')); ?>
            <?php if (!empty($object->ref)) : ?>
                <span class="eventpro-modal-ref"><?php echo dol_escape_htmltag($object->ref); ?></span>
            <?php endif; ?>
        </div>
        <?php require __DIR__ . '/eventpro_opportunity_context.tpl.php'; ?>
        <?php if (!empty($object->usage_opportunity)) { ?>
        <input type="hidden" name="new_opportunity_amount" value="<?= (float)$object->opp_amount ?>">
        <input type="hidden" name="new_opportunity_percent" value="<?= (float)$object->opp_percent ?>">
        <input type="hidden" name="new_opportunity_status" value="<?= (int)$object->opp_status ?>">
        <?php } ?>
        <div class="wpeo-grid grid-3">
            <div>
                <label for="socid">
                    <?php echo img_picto('', 'company'); ?>
                    <div class="select2-container"><?php echo $form->select_company(!empty($object->thirdparty) ? $object->thirdparty->id : 0, 'socid', '', empty($object->id) ? 'ThirdParty' : 1, 0, 0, [], 0, ''); ?></div>
                </label>
            </div>
            <div>
                <div class="reedcrm-contact-field-wrapper">
                    <label for="contactid">
                        <?php echo img_picto('', 'contact'); ?>
                        <?php // Several contacts may take part in the event, as on the event card of the core: posted as contactid[] ?>
                        <div class="select2-container"><?php echo $form->selectcontacts(!empty($object->thirdparty) ? $object->thirdparty->id : 0, GETPOST('contactid', 'array:int'), 'contactid', 1, '', '', 0, '', 0, empty($object->id) ? 1 : 0, 0, [], 'data-placeholder="' . dol_escape_htmltag($langs->trans('Contacts')) . '"', '', true); ?></div>
                    </label>
                    <button type="button" class="reedcrm-add-contact-btn" title="<?php echo $langs->trans('AddContact'); ?>">
                        <i class="fas fa-plus"></i>
                    </button>
                </div>
                <div class="reedcrm-add-contact-form" style="display: none;">
                    <div class="wpeo-grid grid-2">
                        <div>
                            <label for="new_contact_lastname"><?php echo $langs->trans('Lastname'); ?></label>
                            <input type="text" id="new_contact_lastname" name="new_contact_lastname" class="maxwidth200" />
                        </div>
                        <div>
                            <label for="new_contact_firstname"><?php echo $langs->trans('Firstname'); ?></label>
                            <input type="text" id="new_contact_firstname" name="new_contact_firstname" class="maxwidth200" />
                        </div>
                    </div>
                    <div class="wpeo-grid grid-2">
                        <div>
                            <label for="new_contact_job"><?php echo $langs->trans('PostOrFunction'); ?></label>
                            <input type="text" id="new_contact_job" name="new_contact_job" class="maxwidth200" maxlength="255" />
                        </div>
                    </div>
                    <div class="wpeo-grid grid-2">
                        <div>
                            <label for="new_contact_phone_pro"><?php echo $langs->trans('PhonePro'); ?></label>
                            <input type="text" id="new_contact_phone_pro" name="new_contact_phone_pro" class="maxwidth200" />
                        </div>
                        <div>
                            <label for="new_contact_email"><?php echo $langs->trans('Email'); ?></label>
                            <input type="email" id="new_contact_email" name="new_contact_email" class="maxwidth200" />
                        </div>
                    </div>
                    <div class="reedcrm-add-contact-actions">
                        <button type="button" class="reedcrm-add-contact-submit button"><?php echo $langs->trans('Add'); ?></button>
                        <button type="button" class="reedcrm-add-contact-cancel button button-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                    </div>
                </div>
            </div>
            <?php
            // The chips of the direct reminder rather than the select of every type of the agenda. A default type
            // set in the setup outside of those four falls back on "Other"
            $typeChoicesSelected = GETPOSTISSET('actioncode') ? GETPOST('actioncode', 'aZ09') : getDolGlobalString('REEDCRM_EVENT_TYPE_CODE_VALUE', 'AC_TEL');
            if (!in_array($typeChoicesSelected, array_column(reedcrm_get_relaunch_types(), 'actioncode'), true)) {
                $typeChoicesSelected = 'AC_OTH';
            }
            $typeChoicesClass = 'reedcrm-event-type-choices';
            require __DIR__ . '/eventpro_type_choices.tpl.php';
            ?>
        </div>
        <?php require __DIR__ . '/eventpro_voicemail.tpl.php'; ?>
        <?php
        // Opened from a call of the telephony journal, the event is dated as the call was
        $eventDate = GETPOSTINT('event_date') > 0 ? min(GETPOSTINT('event_date'), dol_now()) : dol_now();
        ?>
        <div class="wpeo-grid grid-2">
            <div>
                <label class="reedcrm-event-date-label">
                    <?php // The clock of the "when" of the reminder, so that both forms read the same ?>
                    <span class="far fa-clock"></span>
                    <div class="select2-container reedcrm-event-date" style="display: flex; align-items: center;"><?php echo $form->selectDate($eventDate, 'event_', 1, 1, 0, "addeventform", 1, 0, 0, '', '', '', '', 1, '', '', 'tzuserrel'); ?></div>
                    <?php require __DIR__ . '/eventpro_event_duration.tpl.php'; ?>
                </label>
            </div>
            <div class="reedcrm-project-field-wrapper">
                <label for="project_id">
                    <?php echo img_picto('', 'project'); ?>
                    <div class="select2-container">
                        <?php if (empty($object->id)) : ?>
                            <?php // Tied to nothing yet: any open project, the third party 0 would only list the ones without any ?>
                            <?php echo $formProject->select_projects(-1, 0, 'project_id', 64, 0, $langs->trans('Project'), -1); ?>
                        <?php else : ?>
                            <?php echo $formProject->select_projects(!empty($object->thirdparty) ? $object->thirdparty->id : 0, $object->element === 'project' ? $object->id : GETPOSTINT('project_id'), 'project_id', 64); ?>
                        <?php endif; ?>
                    </div>
                </label>
                <?php
                $eventProProjectFormKey    = 'event';
                $eventProProjectSocidField = 'socid';
                require __DIR__ . '/eventpro_add_project.tpl.php';
                ?>
            </div>
            <?php // A task may be for somebody else, an exchange is logged by the one who had it ?>
            <?php if (!empty($eventProTask)) : ?>
                <div>
                    <label for="event_user_id">
                        <?php echo img_picto($langs->transnoentities('AffectedTo'), 'user'); ?>
                        <div class="select2-container"><?php echo $form->select_dolusers(GETPOSTINT('event_user_id') ?: $user->id, 'event_user_id', 0, null, 0, '', '', 0, 0, 0, '', 0, '', 'minwidth200 maxwidth300'); ?></div>
                    </label>
                </div>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/eventpro_tab_content.tpl.php'; ?>
    </div>
</form>
