<?php

require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

?>

<?php
// Status of the event as three chips, like its type above: a choice read at a glance, where the select showed
// "Done" alone
$eventStatusKeys    = [0 => 'todo', 50 => 'running', 100 => 'done'];
$eventStatusChecked = GETPOSTISSET('event_percentage') ? GETPOSTINT('event_percentage') : 100;
?>

<div class="wpeo-grid grid-1">
    <?php // "@" mentions a colleague or a contact, "/" picks the type of the event, in the fields carrying reedcrm-mention-field (#851) ?>
    <?php require __DIR__ . '/eventpro_mention_config.tpl.php'; ?>
    <?php // The titles of the sections are only shown in the App (eventpro-app-only), the desktop boxes carry placeholders ?>
    <div>
        <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-sticky-note reedcrm-reminder-label-picto"></i><?php echo $langs->trans('Note'); ?></span>
        <div<?php echo !empty($eventProVoiceBlock) ? ' class="eventpro-description-with-voice"' : ''; ?>>
            <?php // One card to write in: the title as its first line, the description under it ?>
            <div class="eventpro-note-card">
                <input type="text" id="title" name="title" class="noborderfocus reedcrm-mention-field" maxlength="255" autocomplete="off"<?php echo !empty($eventProTask) ? ' required' : ''; ?> aria-label="<?php echo dol_escape_htmltag($langs->trans('Title')); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('Title')); ?>" value="<?php echo dol_escape_htmltag((GETPOSTISSET('title') ? GETPOST('title') : '')); ?>">
                <textarea name="description" id="description" class="reedcrm-mention-field" rows="5" aria-label="<?php echo dol_escape_htmltag($langs->trans('Description')); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('EventProDescriptionPlaceholder')); ?>"><?php echo dol_escape_htmltag((GETPOSTISSET('description') ? GETPOST('description', 'restricthtml') : '')); ?></textarea>
            </div>
            <?php // Voice note beside the description, on the pages offering it (App, see reedcrm_eventpro_voice_context()) ?>
            <?php echo $eventProVoiceBlock ?? ''; ?>
        </div>
    </div>
    <div class="event-status-row">
        <span class="eventpro-field-title eventpro-app-only"><i class="fas fa-tasks reedcrm-reminder-label-picto"></i><?php echo $langs->trans('Status'); ?></span>
        <div class="reedcrm-reminder-type-choices eventpro-status-choices" role="radiogroup" aria-label="<?php echo dol_escape_htmltag($langs->trans('Status')); ?>">
            <?php foreach (reedcrm_get_event_statuses() as $statusPercent => $statusLabel) : ?>
                <label class="reedcrm-reminder-type-choice eventpro-status-choice eventpro-status-<?php echo $eventStatusKeys[$statusPercent] ?? 'todo'; ?>">
                    <input type="radio" name="event_percentage" value="<?php echo (int) $statusPercent; ?>"<?php echo $eventStatusChecked === (int) $statusPercent ? ' checked' : ''; ?>>
                    <span class="eventpro-status-dot"></span>
                    <span><?php echo $langs->trans($statusLabel); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <?php // Open proposals of the third party, ticked when the exchange was about them ?>
    <?php require __DIR__ . '/eventpro_proposals.tpl.php'; ?>

    <?php // Relaunches still to do of the object, ticked when the exchange dealt with their subject ?>
    <?php require __DIR__ . '/eventpro_close_todo_events.tpl.php'; ?>

    <?php // Missed calls of the third party not dealt with yet, ticked when the event answers them ?>
    <?php require __DIR__ . '/eventpro_missed_calls.tpl.php'; ?>

    <?php // A task is already what is left to do: a reminder would be a second card for the same thing ?>
    <?php if (empty($eventProTask)) : ?>
    <label class="eventpro-reminder-toggle">
        <input type="checkbox" id="toggle_reminder" name="add_reminder" value="1">
        <i class="far fa-bell"></i>
        <?= $langs->trans('ScheduleReminder'); ?>
    </label>

    <?php // The fields of the direct reminder form (view_eventpro_reminder.tpl.php), titled in the App ?>
    <div id="reminder_fields" class="reminder-fields" style="display: none;">
        <?php
        // Tomorrow by default: a reminder set to now is already past, so it would never be listed as upcoming. Its
        // type posts beside the one of the event
        $reminderFormName         = 'addeventform';
        $reminderTypeName         = 'reminder_actioncode';
        $reminderTypeCode         = GETPOSTISSET('reminder_actioncode') ? GETPOST('reminder_actioncode', 'aZ09') : 'AC_OTH';
        $reminderDate             = dol_time_plus_duree(dol_now(), 1, 'd');
        $reminderTitlePlaceholder = $langs->trans('RelaunchReminderTitlePlaceholder');
        $reminderAutofocus        = false;
        $reminderMentionable      = true;
        require __DIR__ . '/eventpro_reminder_fields.tpl.php';
        ?>
    </div>
    <?php endif; ?>
    <script>
    $(function() {
        /*
         * Fix mise en page selectDate dans wpeo-grid (flex).
         * jQuery UI injecte le bouton calendrier à l'intérieur de .divfordateinput (après l'<input>),
         * ce qui le "colle" visuellement au champ date. On le déplace ici entre le champ date
         * et le <span> des heures pour obtenir : [date] [calendrier] [heure:min].
         * Limité aux prefixes de cette page (reminder_, event_) pour ne pas affecter les autres pages.
         */
        ['#reminder_', '#event_'].forEach(function(selector) {
            var $input = $(selector);
            if (!$input.length) return;
            var $trigger = $input.siblings('.ui-datepicker-trigger');
            var $hoursSpan = $input.closest('.divfordateinput').nextAll('span.nowraponall').first();
            if ($trigger.length && $hoursSpan.length) {
                $hoursSpan.before($trigger.detach());
            }
        });
    });
    </script>

    <?php if ($permissiontoadd): ?>
        <div class="center eventpro-submit">
            <button type="submit" class="butAction"><i class="far fa-calendar-check"></i><?php echo $langs->trans(!empty($eventProTask) ? 'AddTask' : 'EventProAddEvent'); ?></button>
        </div>
    <?php endif; ?>

</div>
