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

"use strict";

/**
 * \file    js/modules/event_quick_close.js
 * \ingroup reedcrm
 * \brief   Turns the status badge of every to-do event, listed by show_actions_done(), dotted in the latest
 *          events of a card or shown in the banner of its own card, into a quick close trigger : the event closed or only moved to a lower
 *          progress, renamed if needed, an optional comment, and an optional reminder: the event cloned,
 *          set with the same fields as the reminder of the event form (subject, type, date, user).
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init eventQuickClose JS
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Object}
 */
window.reedcrm.eventQuickClose = {};

/**
 * ID of the event being closed, set when the modal opens
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Number}
 */
window.reedcrm.eventQuickClose.currentEventId = 0;

/**
 * Whether the last press inside the modal started on its backdrop
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Boolean}
 */
window.reedcrm.eventQuickClose.pressedOnBackdrop = false;

/**
 * Init
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.init = function () {
  if (!$('#reedcrm-quick-close-config').length) {
    return;
  }

  window.reedcrm.eventQuickClose.decorate();
  window.reedcrm.eventQuickClose.event();
};

/**
 * Read a config value injected by the modal template
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {String} name The data attribute name, without the "data-" prefix
 * @return {String}      The value, empty when the config block is missing
 */
window.reedcrm.eventQuickClose.config = function (name) {
  return $('#reedcrm-quick-close-config').attr('data-' + name) || '';
};

/**
 * Turn every closable status badge of the page into a trigger, in a list and on an event card alike
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.decorate = function () {
  window.reedcrm.eventQuickClose.decorateList();
  window.reedcrm.eventQuickClose.decorateCard();
};

/**
 * Flag every event row whose progress is below 100% as closable. The events list is rendered by
 * a core function without any marker, a row is identified by its link to the event card and its
 * progress badge (a "NA" badge is a system event, it has no progress to close).
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.decorateList = function () {
  $('a[href*="/comm/action/card.php?id="]').each(function () {
    var $row = $(this).closest('tr');
    if (!$row.length || $row.hasClass('reedcrm-quick-close-row')) {
      return;
    }

    var eventId = ($(this).attr('href').match(/[?&]id=(\d+)/) || [])[1];
    if (!eventId) {
      return;
    }

    var $badge = $row.find('span[class*="badge-status"]').filter(function () {
      var percent = window.reedcrm.eventQuickClose.getBadgePercentage($(this));
      return percent !== null && percent < 100;
    }).first();

    if (!$badge.length) {
      return;
    }

    $row.addClass('reedcrm-quick-close-row');

    // The latest events of a card (FormActions::showactions()) show a bare dot, too small to take the
    // icon: the trigger wraps the dot and the icon, which takes the place of the dot on hover only. The
    // tooltip of the dot, read by the core on hover, gives its progress and then what a click does.
    if ($badge.hasClass('badge-dot')) {
      var hint = $('<span class="opacitymedium"></span>').text(window.reedcrm.eventQuickClose.config('trans-tooltip')).prop('outerHTML');
      $badge.attr('title', ($badge.attr('title') || '') + '<br>' + hint)
        .wrap('<span class="reedcrm-quick-close-trigger reedcrm-quick-close-trigger-dot"></span>')
        .parent()
        .attr('data-event-id', eventId)
        .append('<i class="fas fa-check-circle reedcrm-quick-close-icon"></i>');
      return;
    }

    $badge.addClass('reedcrm-quick-close-trigger')
      .attr('data-event-id', eventId)
      .attr('title', window.reedcrm.eventQuickClose.config('trans-tooltip'))
      .append('<i class="fas fa-check-circle reedcrm-quick-close-icon"></i>');
  });
};

/**
 * Read the progress of an event from its status badge: the percentage is the text of a badge, and only
 * the accessible label of a dot, "To do (0%)", the long label of the core with the figure between brackets
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Object}      $badge The status badge
 * @return {Number|null}        Percentage, null for a badge without one ("NA", system event)
 */
window.reedcrm.eventQuickClose.getBadgePercentage = function ($badge) {
  var percent = $badge.hasClass('badge-dot')
    ? ($badge.attr('aria-label') || '').match(/\((\d{1,3})\s*%\)/)
    : $badge.text().trim().match(/^(\d{1,3})\s*%$/);

  return percent === null ? null : parseInt(percent[1], 10);
};

/**
 * Flag the status badge of the banner as closable on the card of a to-do event. There is no row to
 * read here, the template hands over the event of the page and an empty id means it is not closable.
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.decorateCard = function () {
  var eventId = parseInt(window.reedcrm.eventQuickClose.config('card-event-id'), 10);
  if (!eventId) {
    return;
  }

  // showrefnav() wraps the status of the banner in its own block, the badge is the only one there
  var $badge = $('.statusref').find('span[class*="badge-status"]').first();
  if (!$badge.length || $badge.hasClass('reedcrm-quick-close-trigger')) {
    return;
  }

  $badge.addClass('reedcrm-quick-close-trigger reedcrm-quick-close-trigger-banner')
    .attr('data-event-id', eventId)
    .attr('data-event-label', window.reedcrm.eventQuickClose.config('card-event-label'))
    .attr('data-event-type', window.reedcrm.eventQuickClose.config('card-event-type'))
    .attr('title', window.reedcrm.eventQuickClose.config('trans-tooltip'))
    .append('<i class="fas fa-check-circle reedcrm-quick-close-icon"></i>');
};

/**
 * Bind the trigger, the modal controls and the confirmation
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.event = function () {
  // The module is both bundled into reedcrm.min.js and loaded by the modal template, the namespace
  // keeps a single set of handlers when a reedcrm page pulls it twice
  $(document).off('.reedcrmQuickClose');

  $(document).on('click.reedcrmQuickClose', '.reedcrm-quick-close-trigger', function (event) {
    event.preventDefault();
    event.stopPropagation();
    window.reedcrm.eventQuickClose.open($(this));
  });

  $(document).on('click.reedcrmQuickClose', '#reedcrm-quick-close-modal .modal-close, .reedcrm-quick-close-cancel', function () {
    window.reedcrm.eventQuickClose.close();
  });

  // The backdrop closes the modal only when the press started on it too: a text selected in a field
  // and released outside the frame also ends with a click on the backdrop
  $(document).on('mousedown.reedcrmQuickClose', '#reedcrm-quick-close-modal', function (event) {
    window.reedcrm.eventQuickClose.pressedOnBackdrop = $(event.target).is('#reedcrm-quick-close-modal');
  });

  $(document).on('click.reedcrmQuickClose', '#reedcrm-quick-close-modal', function (event) {
    if ($(event.target).is('#reedcrm-quick-close-modal') && window.reedcrm.eventQuickClose.pressedOnBackdrop) {
      window.reedcrm.eventQuickClose.close();
    }
    window.reedcrm.eventQuickClose.pressedOnBackdrop = false;
  });

  // The slider and the exact figure move together, and the modal tells whether it closes the event
  $(document).on('input.reedcrmQuickClose', '#reedcrm-quick-close-percentage-range', function () {
    window.reedcrm.eventQuickClose.setPercentage($(this).val());
  });

  $(document).on('input.reedcrmQuickClose', '#reedcrm-quick-close-percentage', function () {
    // A field being typed in is left alone, only the slider and the wording follow it
    window.reedcrm.eventQuickClose.setPercentage($(this).val(), true);
  });

  $(document).on('change.reedcrmQuickClose', '#reedcrm-quick-close-percentage', function () {
    window.reedcrm.eventQuickClose.setPercentage($(this).val());
  });

  $(document).on('change.reedcrmQuickClose', '#reedcrm-quick-close-reschedule', function () {
    window.reedcrm.eventQuickClose.toggleReminder($(this).is(':checked'));
  });

  // The shortcuts of the reminder fields. eventpro.js drives them too, in the form they belong to: there
  // is none here, and the pages showing this modal do not all load it
  $(document).on('click.reedcrmQuickClose', '#reedcrm-quick-close-reminder .reedcrm-reminder-shortcut', function (event) {
    event.preventDefault();

    var date = new Date();
    date.setDate(date.getDate() + (parseInt($(this).data('days'), 10) || 1));
    window.reedcrm.eventQuickClose.setReminderDate(date);

    $(this).addClass('is-active').siblings('.reedcrm-reminder-shortcut').removeClass('is-active');
  });

  // A day picked by hand is no longer the one of a shortcut
  $(document).on('change.reedcrmQuickClose', '#quick_close_', function () {
    $('#reedcrm-quick-close-reminder .reedcrm-reminder-shortcut').removeClass('is-active');
  });

  $(document).on('input.reedcrmQuickClose', '#quick_close_title', function () {
    window.reedcrm.eventQuickClose.refreshNewLabelCount();
  });

  // The duration follows the type of the reminder, as long as it was not typed by hand
  $(document).on('input.reedcrmQuickClose', '#quick_close_duration', function () {
    $(this).attr('data-edited', '1');
  });

  $(document).on('change.reedcrmQuickClose', 'input[name="reedcrm-quick-close-new-type"]', function () {
    if ($('#quick_close_duration').attr('data-edited') !== '1') {
      window.reedcrm.eventQuickClose.setReminderDuration($(this).val());
    }
  });

  $(document).on('click.reedcrmQuickClose', '.reedcrm-quick-close-confirm', function () {
    window.reedcrm.eventQuickClose.confirm($(this));
  });

  $(document).on('click.reedcrmQuickClose', '.reedcrm-quick-close-voicemail', function () {
    window.reedcrm.eventQuickClose.confirm($(this), true);
  });
};

/**
 * Open the modal for one event
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Object} $trigger The clicked status badge
 * @return {void}
 */
window.reedcrm.eventQuickClose.open = function ($trigger) {
  // On a card the name comes from the trigger. In a list getNomUrl() puts it in the title of the
  // reference link of the row, whatever the column order, but without MAIN_ENABLE_AJAX_TOOLTIP that
  // title holds the whole summary of the event : the text of the link is the name in that case.
  var $row  = $trigger.closest('tr');
  var $card = $trigger.closest('.todo-card');
  var $link = $row.find('a[href*="/comm/action/card.php?id="]').first();
  var label = ($trigger.attr('data-event-label') || '').trim();

  // On the to-do board the name is the label of the card, editable in place: read it rather than
  // a copy the inline edition would have left behind
  if (!label && $card.length) {
    label = $card.find('.todo-card-label').first().text().trim();
  }

  if (!label) {
    label = ($link.attr('title') || '').trim();
    if (!label || label.indexOf('<') !== -1) {
      label = $link.text().trim();
    }
  }

  window.reedcrm.eventQuickClose.currentEventId = parseInt($trigger.attr('data-event-id'), 10);

  // The modal is opened to close the event, a lower progress is a deliberate change
  window.reedcrm.eventQuickClose.setPercentage(100);

  $('#reedcrm-quick-close-comment').val('');
  $('#reedcrm-quick-close-reschedule').prop('checked', false);
  window.reedcrm.eventQuickClose.toggleReminder(false, true);
  window.reedcrm.eventQuickClose.initReminderFields();

  // The reminder always reopens on the delay configured for the module, at the current hour
  window.reedcrm.eventQuickClose.setReminderDate(window.reedcrm.eventQuickClose.getDefaultDate(), true);
  $('#reedcrm-quick-close-reminder .reedcrm-reminder-shortcut').removeClass('is-active');
  window.reedcrm.eventQuickClose.setReminderUser(window.reedcrm.eventQuickClose.getDefaultUser($trigger, $card));

  // The reminder starts on the type of the event being closed, so picking one is a deliberate
  // change. A list row cannot tell that type: nothing is checked there, and the reminder keeps it
  var currentType = ($trigger.attr('data-event-type') || '').trim() || ($card.attr('data-event-type') || '').trim();
  $('input[name="reedcrm-quick-close-new-type"]').prop('checked', false);
  if (currentType) {
    $('input[name="reedcrm-quick-close-new-type"][value="' + currentType + '"]').prop('checked', true);
  }
  $('#quick_close_duration').removeAttr('data-edited');
  window.reedcrm.eventQuickClose.setReminderDuration(currentType);

  // An e-mail or a meeting has no voicemail
  $('.reedcrm-quick-close-voicemail').toggle(['AC_EMAIL', 'AC_RDV'].indexOf(currentType) === -1);

  // The rescheduled event repeats the closed one, its name stays editable
  $('#quick_close_title').val(label);
  window.reedcrm.eventQuickClose.refreshNewLabelCount();

  // The closed event is renamed from the same modal, so a name settled during the call is
  // written down where it belongs rather than in the comment
  $('#reedcrm-quick-close-event-label').val(label);
  $('#reedcrm-quick-close-modal').addClass('modal-active');
  $('#reedcrm-quick-close-comment').trigger('focus');
};

/**
 * Set the progress the event is left at. 100% closes it, below the event only records how far it
 * went: the title and the confirm button say which of the two is about to happen.
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Number|String} value      Percentage picked
 * @param  {Boolean}       keepTyping Leave the figure being typed untouched
 * @return {void}
 */
window.reedcrm.eventQuickClose.setPercentage = function (value, keepTyping) {
  var percent = window.reedcrm.eventQuickClose.getPercentage(value);
  var closing = percent === 100;

  $('#reedcrm-quick-close-percentage-range').val(percent);

  // The gauge takes its colour from the step reached, as the one of a project (opp_gauge.js)
  $('#reedcrm-quick-close-modal .reedcrm-quick-close-gauge').attr('data-level', Math.floor(percent / 20) * 20)
    .find('.reedcrm-opp-gauge-fill').css('width', percent + '%');
  if (!keepTyping) {
    $('#reedcrm-quick-close-percentage').val(percent);
  }

  $('#reedcrm-quick-close-modal .modal-title').text(window.reedcrm.eventQuickClose.config(closing ? 'trans-title-close' : 'trans-title-progress'));
  $('#reedcrm-quick-close-modal .reedcrm-quick-close-confirm-label').text(window.reedcrm.eventQuickClose.config(closing ? 'trans-confirm-close' : 'trans-confirm-progress'));
};

/**
 * Read a percentage as a whole number between 0 and 100, an empty or unreadable one meaning a closure
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Number|String} value Percentage to read, the field of the modal when omitted
 * @return {Number}              Percentage
 */
window.reedcrm.eventQuickClose.getPercentage = function (value) {
  var percent = parseInt(value === undefined ? $('#reedcrm-quick-close-percentage').val() : value, 10);

  return isNaN(percent) ? 100 : Math.max(0, Math.min(100, percent));
};

/**
 * Show or hide the fields of the reminder, as the event form does
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Boolean} visible Whether the fields show
 * @param  {Boolean} instant Without the slide
 * @return {void}
 */
window.reedcrm.eventQuickClose.toggleReminder = function (visible, instant) {
  var $fields = $('#reedcrm-quick-close-reminder').stop(true, true);

  if (instant) {
    $fields.toggle(visible);
    return;
  }
  $fields[visible ? 'slideDown' : 'slideUp'](200, function () {
    // The fields open under the fold of a short screen
    if (visible) {
      this.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  });
};

/**
 * Fit the widgets of Dolibarr to the modal, once per page: the calendar button goes before the hour, and
 * the list of users opens inside the modal, whatever the page stacks above it
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.initReminderFields = function () {
  var $fields = $('#reedcrm-quick-close-reminder');
  if ($fields.attr('data-ready')) {
    return;
  }
  $fields.attr('data-ready', '1');

  var $trigger = $('#quick_close_').siblings('.ui-datepicker-trigger');
  var $hours   = $('#quick_close_').closest('.divfordateinput').nextAll('span.nowraponall').first();
  if ($trigger.length && $hours.length) {
    $hours.before($trigger.detach());
  }

  var $user = $('#quick_close_user_id');
  if ($.fn.select2) {
    if ($user.hasClass('select2-hidden-accessible')) {
      $user.select2('destroy');
    }
    $user.select2({ width: '100%', dropdownParent: $('#reedcrm-quick-close-modal') });
  }
};

/**
 * Day the reminder opens on, the delay configured for the module
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {Date} The day, at the current hour
 */
window.reedcrm.eventQuickClose.getDefaultDate = function () {
  var date = new Date();

  if (window.reedcrm.eventQuickClose.config('default-unit') === 'd') {
    date.setDate(date.getDate() + (parseInt(window.reedcrm.eventQuickClose.config('default-days'), 10) || 7));
  } else {
    date.setMonth(date.getMonth() + (parseInt(window.reedcrm.eventQuickClose.config('default-months'), 10) || 1));
  }

  return date;
};

/**
 * User the reminder opens on: the one who sets it when the event is theirs, its owner otherwise, so that the
 * reminder lands on the board of the one it concerns
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Object} $trigger The clicked status badge
 * @param  {Object} $card    Its card on the to-do board, empty elsewhere
 * @return {Number}          ID of the user
 */
window.reedcrm.eventQuickClose.getDefaultUser = function ($trigger, $card) {
  var userId = parseInt(window.reedcrm.eventQuickClose.config('user-id'), 10);

  if ($trigger.hasClass('reedcrm-quick-close-trigger-banner')) {
    return parseInt(window.reedcrm.eventQuickClose.config('card-event-user'), 10) || userId;
  }
  if (!$card.length) {
    return userId;
  }

  var ownerId  = parseInt($card.find('.todo-owner-wrapper').attr('data-current-user'), 10) || 0;
  var assigned = $card.find('.todo-initial-wrapper').map(function () {
    return parseInt($(this).attr('data-user-id'), 10);
  }).get();

  return assigned.indexOf(userId) !== -1 ? userId : (ownerId || userId);
};

/**
 * Pick the user of the reminder, left as it is when the list does not offer that one
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Number} userId ID of the user
 * @return {void}
 */
window.reedcrm.eventQuickClose.setReminderUser = function (userId) {
  var $user = $('#quick_close_user_id');

  if ($user.find('option[value="' + userId + '"]').length) {
    $user.val(String(userId)).trigger('change');
  }
};

/**
 * Write the date of the reminder in the fields of selectDate(): the visible one, and the hidden ones its
 * day, month and year are read from
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Date}    date     Date to write
 * @param  {Boolean} withHour Write its hour too
 * @return {void}
 */
window.reedcrm.eventQuickClose.setReminderDate = function (date, withHour) {
  var two    = function (value) { return ('0' + value).slice(-2); };
  var $input = $('#quick_close_');

  if ($input.hasClass('hasDatepicker')) {
    $input.datepicker('setDate', date);
  } else {
    $input.val(two(date.getDate()) + '/' + two(date.getMonth() + 1) + '/' + date.getFullYear());
  }
  $('#quick_close_day').val(date.getDate());
  $('#quick_close_month').val(date.getMonth() + 1);
  $('#quick_close_year').val(date.getFullYear());

  if (withHour) {
    $('#quick_close_hour').val(two(date.getHours()));
    $('#quick_close_min').val(two(date.getMinutes()));
  }
};

/**
 * Offer the duration set in the module for a type of event
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} type Code of the type, empty when it is not known
 * @return {void}
 */
window.reedcrm.eventQuickClose.setReminderDuration = function (type) {
  var $duration = $('#quick_close_duration');
  var durations = $duration.data('durations') || {};
  var typeKeys  = $duration.data('type-keys') || {};
  var typeKey   = typeKeys[type] || 'other';

  if (durations[typeKey] !== undefined) {
    $duration.val(durations[typeKey]);
  }
};

/**
 * Read the day of the reminder
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {String} Day as YYYY-MM-DD, empty when none is picked
 */
window.reedcrm.eventQuickClose.getReminderDay = function () {
  var day   = parseInt($('#quick_close_day').val(), 10);
  var month = parseInt($('#quick_close_month').val(), 10);
  var year  = parseInt($('#quick_close_year').val(), 10);

  // The hidden fields keep the last day picked once the visible one is emptied
  if (!($('#quick_close_').val() || '').trim() || !day || !month || !year) {
    return '';
  }

  return year + '-' + ('0' + month).slice(-2) + '-' + ('0' + day).slice(-2);
};

/**
 * Most characters the name of the new event may hold, set on the field by the template
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {Number} Maximum length
 */
window.reedcrm.eventQuickClose.getNewLabelMaxLength = function () {
  return parseInt($('#quick_close_title').attr('data-max-length'), 10) || 128;
};

/**
 * Show how many characters the name of the new event holds out of the most it may hold, in red past
 * it: the field opens on the name of the closed event, which can be longer, and Dolibarr would cut
 * the end of the new one without a word
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {Boolean} Whether the name is too long
 */
window.reedcrm.eventQuickClose.refreshNewLabelCount = function () {
  var $label  = $('#quick_close_title');
  var max     = window.reedcrm.eventQuickClose.getNewLabelMaxLength();
  // Counted the way the server does: trimmed, and in characters, an emoji being a single one
  var length  = Array.from(($label.val() || '').trim()).length;
  var tooLong = length > max;

  $label.closest('.reedcrm-reminder-box').toggleClass('reedcrm-reminder-box-invalid', tooLong);
  $('#quick_close_title_counter')
    .toggleClass('reedcrm-reminder-title-counter-invalid', tooLong)
    .text(window.reedcrm.eventQuickClose.config('trans-new-label-count').replace('%s', length));

  return tooLong;
};

/**
 * Close the modal
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventQuickClose.close = function () {
  $('#reedcrm-quick-close-modal').removeClass('modal-active');
  window.reedcrm.eventQuickClose.currentEventId = 0;
};

/**
 * Send the closure, then refresh the badge in place. A rescheduled event adds a row to the list,
 * only that case needs a reload.
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Object}  $button   The confirm button
 * @param  {Boolean} voicemail Whether nobody answered: the server sets the closure and the call back itself
 * @return {void}
 */
window.reedcrm.eventQuickClose.confirm = function ($button, voicemail) {
  var eventId = window.reedcrm.eventQuickClose.currentEventId;
  if (!eventId || $button.hasClass('button-disable')) {
    return;
  }

  var reminding   = !voicemail && $('#reedcrm-quick-close-reschedule').is(':checked');
  var reminderDay = window.reedcrm.eventQuickClose.getReminderDay();

  if (reminding && !reminderDay) {
    window.reedcrm.eventQuickClose.notify(window.reedcrm.eventQuickClose.config('trans-date-required'), 'error');
    $('#quick_close_').trigger('focus');
    return;
  }

  // A name past the limit would reach the new event cut short, the user decides what to drop
  if (reminding && window.reedcrm.eventQuickClose.refreshNewLabelCount()) {
    window.reedcrm.eventQuickClose.notify(window.reedcrm.eventQuickClose.config('trans-new-label-too-long'), 'error');
    $('#quick_close_title').trigger('focus');
    return;
  }

  $button.addClass('button-disable');

  $.ajax({
    url: window.reedcrm.eventQuickClose.config('url'),
    type: 'POST',
    dataType: 'json',
    data: {
      token: window.reedcrm.eventQuickClose.config('token'),
      event_id: eventId,
      voicemail: voicemail ? 1 : 0,
      comment: $('#reedcrm-quick-close-comment').val(),
      event_label: $('#reedcrm-quick-close-event-label').val(),
      percentage: window.reedcrm.eventQuickClose.getPercentage(),
      reschedule: reminding ? 1 : 0,
      delay_unit: 'date',
      delay_date: reminderDay,
      delay_time: $('#quick_close_hour').val() + ':' + $('#quick_close_min').val(),
      new_label: $('#quick_close_title').val(),
      new_type: $('input[name="reedcrm-quick-close-new-type"]:checked').val() || '',
      new_user_id: $('#quick_close_user_id').val() || 0,
      new_duration: $('#quick_close_duration').val() || 0
    },
    success: function (response) {
      $button.removeClass('button-disable');

      if (!response || !response.success) {
        window.reedcrm.eventQuickClose.notify((response && response.error) || window.reedcrm.eventQuickClose.config('trans-error'), 'error');
        return;
      }

      // The event is saved, only the time spent on its project could not be logged
      if (response.warning) {
        window.reedcrm.eventQuickClose.notify(response.warning, 'error');
      }

      var $trigger = $('.reedcrm-quick-close-trigger[data-event-id="' + eventId + '"]');
      var $card    = $trigger.closest('.todo-card');
      var percent  = window.reedcrm.eventQuickClose.getPercentage(response.percentage);

      // On the to-do board the event is repainted at its new percentage and moves to the column it now belongs to
      if ($card.length && window.reedcrm.todoKanban) {
        // A card stays on screen after the closure, a renamed event would keep its former name
        if (response.renamed) {
          $card.find('.todo-card-label').first().text(response.label);
        }
        window.reedcrm.todoKanban.paintCard($card, percent);
        window.reedcrm.todoKanban.moveToColumn($card, percent);
        window.reedcrm.todoKanban.flag($card, 'todo-card-saved', 2000);

        window.reedcrm.eventQuickClose.close();
        window.reedcrm.eventQuickClose.notify(response.message, 'success');

        // The rescheduled event is a card of its own, only a reload brings it into the board
        if (response.new_event && response.new_event.id > 0) {
          setTimeout(function () {
            window.location.reload();
          }, 1500);
        }
        return;
      }

      // On the card the action buttons and the dates follow the status, only a reload renders them
      // again. A trigger sitting in a cell the module draws itself asks for the same treatment: the
      // status HTML below is what a native list row expects, it would wipe that cell.
      if ($trigger.hasClass('reedcrm-quick-close-trigger-banner') || $trigger.hasClass('reedcrm-quick-close-trigger-reload')) {
        window.reedcrm.eventQuickClose.close();
        window.reedcrm.eventQuickClose.notify(response.message, 'success');
        setTimeout(function () {
          window.location.reload();
        }, 1500);
        return;
      }

      // The row is read before its cell is rewritten, the trigger is no longer in the page afterwards.
      // A dot is put back as a dot, the latest events of a card have no room for the badge of a list.
      var $row = $trigger.closest('tr');
      $trigger.each(function () {
        var $cell = $(this).closest('td');
        $cell.html($(this).hasClass('reedcrm-quick-close-trigger-dot') ? response.status_dot_html : response.status_html);
        // The new badge gets the tooltip of the core (Dolibarr 22+), its title holds HTML
        if (typeof window.initTooltips === 'function') {
          window.initTooltips($cell);
        }
      });
      $row.removeClass('reedcrm-quick-close-row').addClass('reedcrm-quick-close-flash');
      // An event left in progress is still to do, its new badge opens the modal again
      if (percent < 100) {
        window.reedcrm.eventQuickClose.decorateList();
      }

      window.reedcrm.eventQuickClose.close();
      window.reedcrm.eventQuickClose.notify(response.message, 'success');

      // A list row is rendered by a core function, the name sits in a column this module does not
      // own: a reload is what puts a renamed event back in agreement with what is on screen
      if (response.renamed || (response.new_event && response.new_event.id > 0)) {
        setTimeout(function () {
          window.location.reload();
        }, 1500);
      }
    },
    error: function () {
      $button.removeClass('button-disable');
      window.reedcrm.eventQuickClose.notify(window.reedcrm.eventQuickClose.config('trans-error'), 'error');
    }
  });
};

/**
 * Display a transient message through the Dolibarr notifier
 *
 * @memberof ReedCRM_EventQuickClose
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {String} message The text to display
 * @param  {String} type    "success" or "error"
 * @return {void}
 */
window.reedcrm.eventQuickClose.notify = function (message, type) {
  if (!message) {
    return;
  }

  // jnotify is loaded by main.inc.php unless it has been disabled
  if (typeof $.jnotify !== 'function') {
    alert(message);
    return;
  }

  if (type === 'error') {
    $.jnotify(message, 'error', true, { remove: function () {} });
  } else {
    $.jnotify(message, 3000, false, { remove: function () {} });
  }
};

// Auto-initialize on document ready
jQuery(document).ready(function () {
  window.reedcrm.eventQuickClose.init();
});
