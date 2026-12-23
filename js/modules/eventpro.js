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
 * \file    js/modules/eventpro.js
 * \ingroup reedcrm
 * \brief   JavaScript eventpro modal file for module ReedCRM
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init eventpro JS
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Object}
 */
window.reedcrm.eventpro = {};

/**
 * Eventpro modal ID
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {String}
 */
window.reedcrm.eventpro.modalId = 'eventproCardModal';

/**
 * Track if refresh was already triggered to avoid double refresh
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Boolean}
 */
window.reedcrm.eventpro.refreshTriggered = false;

/**
 * Eventpro init
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.init = function () {
  window.reedcrm.eventpro.event();
  window.reedcrm.eventpro.modalCloseWatcher();
  window.reedcrm.eventpro.initAddContact();
  window.reedcrm.eventpro.initAddProject();
  window.reedcrm.eventpro.initRelaunchTooltips();
  window.reedcrm.eventpro.initRelaunchStatusSelector();
  window.reedcrm.eventpro.fixDatePickerTriggers();
  window.reedcrm.eventpro.initEventDuration();
};

/**
 * Put the datepicker button back on the date line
 *
 * jQuery UI injects its calendar trigger inside .divfordateinput, right after the input, which in a
 * narrow column drops it under the field. Move it between the date and the hours, so the row reads
 * [date] [calendar] [hh:mm].
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Object} [$scope] Optional container to limit the fix to
 * @returns {void}
 */
window.reedcrm.eventpro.fixDatePickerTriggers = function ($scope) {
  var $root = $scope && $scope.length ? $scope : $(document);

  ['#reminder_', '#event_'].forEach(function (selector) {
    var $input = $root.find ? $root.find(selector) : $(selector);
    if (!$input.length) {
      return;
    }

    var $trigger = $input.siblings('.ui-datepicker-trigger');
    var $hours = $input.closest('.divfordateinput').nextAll('span.nowraponall').first();
    if ($trigger.length && $hours.length) {
      $hours.before($trigger.detach());
    }
  });
};

/**
 * Follow the type of event with the duration offered beside its date, as long as it was not typed by hand. The
 * reminder of the form has a duration of its own, which follows its own type
 *
 * The file is both bundled into reedcrm.min.js and loaded alone on the native cards, hence the namespaced handlers
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.initEventDuration = function () {
  $(document).off('input.reedcrmEventDuration').on('input.reedcrmEventDuration', '.reedcrm-event-duration input', function () {
    $(this).attr('data-edited', '1');
  });

  $(document).off('change.reedcrmEventDuration').on('change.reedcrmEventDuration', '.reedcrm-reminder-type-choice input[type="radio"]', function () {
    var $duration = $(this).closest('form').find('.reedcrm-event-duration input[data-type-name="' + this.name + '"]');
    if (!$duration.length || $duration.attr('data-edited') === '1') {
      return;
    }

    var durations = $duration.data('durations') || {};
    var typeKeys  = $duration.data('type-keys') || {};
    var typeKey   = typeKeys[$(this).val()] || 'other';
    if (durations[typeKey] !== undefined) {
      $duration.val(durations[typeKey]);
    }
  });
};

/**
 * Load content into modal via AJAX
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.1.0
 * @version 1.1.0
 *
 * @param {String} url The URL to load
 * @returns {void}
 */
window.reedcrm.eventpro.loadModalContent = function (url) {
  var $content = $('#' + window.reedcrm.eventpro.modalId + '-content');
  var $loader = $('#' + window.reedcrm.eventpro.modalId + '-loader');

  $loader.show().addClass('wpeo-loader');
  if (typeof window.saturne !== 'undefined' && window.saturne.loader) {
    window.saturne.loader.display($loader);
  }
  $content.hide().empty();

  var separator = url.indexOf('?') !== -1 ? '&' : '?';
  var ajaxUrl = url + separator + 'modal=1';

  $.ajax({
    url: ajaxUrl,
    type: 'GET',
    success: function (html) {
      $content.html(html);
      $content.show();

      if (typeof window.saturne !== 'undefined' && window.saturne.loader) {
        window.saturne.loader.remove($loader);
      } else {
        $loader.hide();
      }

      window.reedcrm.eventpro.bindModalContentEvents();
    },
    error: function () {
      if (typeof window.saturne !== 'undefined' && window.saturne.loader) {
        window.saturne.loader.remove($loader);
      } else {
        $loader.hide();
      }
      $content.html('<div class="error" style="padding: 20px;">Erreur lors du chargement</div>');
      $content.show();
    }
  });
};

/**
 * Bind events on AJAX-loaded modal content (form submit, tab clicks)
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.1.0
 * @version 1.1.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.bindModalContentEvents = function () {
  var $content = $('#' + window.reedcrm.eventpro.modalId + '-content');

  // Update modal title with project picto + ref if available
  var $titleData = $content.find('#reedcrm-modal-title-data');
  if ($titleData.length) {
    var $modal = $('#' + window.reedcrm.eventpro.modalId);
    $modal.find('.modal-title').html($titleData.html());
  }

  // Re-initialize Select2 on AJAX-loaded selects (skip date/time selects)
  $content.find('select').each(function () {
    var $sel = $(this);
    var selName = ($sel.attr('name') || '').toLowerCase();
    if ($sel.hasClass('select2-hidden-accessible')) {
      return;
    }
    // On the end of the name only: "reminder" holds "min", and the user of the direct reminder was left out. On the
    // CardPro, its own select2 call goes to the select of the same id in the form of the page
    if (/(hour|min|sec|month|day|year)$/i.test(selName)) {
      return;
    }
    // The CardPro page holds the same form: select2 keys its instance on the id, so with two selects of one id,
    // initializing one destroys the other. The copy of the modal takes an id of its own, its name is kept
    if (this.id && document.querySelectorAll('[id="' + this.id + '"]').length > 1) {
      $content.find('label[for="' + this.id + '"]').attr('for', this.id + '_modal');
      this.id += '_modal';
    }
    if (typeof $.fn.select2 !== 'undefined') {
      $sel.select2({
        width: '100%',
        dropdownParent: $content
      });
    }
  });

  // Re-initialize inline-edit for percent and amount inside modal
  $content.find('.inline-edit-proj-percent, .inline-edit-proj-amount').off('click.reedcrm-modal').on('click.reedcrm-modal', function () {
    var $span = $(this);
    if ($span.find('input').length) {
      return;
    }
    var currentVal = $span.data('val');
    var projectId = $span.data('project-id');
    var isPercent = $span.hasClass('inline-edit-proj-percent');
    var $input = $('<input type="text" style="width:60px; text-align:right; border:1px solid #014751; border-radius:4px; padding:2px 4px; font-size:inherit; font-weight:inherit; outline:none;">');
    $input.val(currentVal);
    var originalHtml = $span.html();
    $span.empty().append($input);
    $input.focus().select();

    var save = function () {
      var newVal = parseFloat($input.val()) || 0;
      $input.off();
      if (newVal === parseFloat(currentVal)) {
        $span.html(originalHtml);
        return;
      }
      var action = isPercent ? 'updateopppercent' : 'updateoppamount';
      var dataKey = isPercent ? 'opp_percent' : 'opp_amount';
      var postData = {
        action: action,
        token: $('meta[name=anti-csrf-currenttoken]').attr('content') || $('input[name=token]').first().val() || '',
        project_id: projectId
      };
      postData[dataKey] = newVal;
      $.ajax({
        url: $('meta[name=reedcrm-quickcreation-url]').attr('content') || window.reedcrm.moduleUrl('/ajax/quickcreation.php'),
        type: 'POST',
        data: postData,
        dataType: 'json',
        success: function (resp) {
          if (resp && resp.success) {
            $span.data('val', newVal);
            if (isPercent) {
              $span.html(newVal + ' %');
            } else {
              $span.html(resp.formatted_amount || (newVal.toLocaleString('fr-FR') + ' €'));
            }
          } else {
            $span.html(originalHtml);
          }
        },
        error: function () {
          $span.html(originalHtml);
        }
      });
    };

    $input.on('blur', save);
    $input.on('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        save();
      }
      if (e.key === 'Escape') {
        $span.html(originalHtml);
      }
    });
  });

  // The send form of the email tab is left to post itself: the card answers it with a page, not JSON
  $content.find('form').not('#mailform').off('submit.reedcrm').on('submit.reedcrm', function (e) {
    e.preventDefault();
    var $form = $(this);
    var formAction = $form.attr('action');
    var separator = formAction.indexOf('?') !== -1 ? '&' : '?';

    $.ajax({
      url: formAction + separator + 'modal=1',
      type: 'POST',
      data: $form.serialize(),
      dataType: 'json',
      success: function (response) {
        if (response && response.success) {
          var projectId = $('#' + window.reedcrm.eventpro.modalId).attr('data-project-id');
          $('#' + window.reedcrm.eventpro.modalId).removeClass('modal-active');
          $('#' + window.reedcrm.eventpro.modalId + '-content').empty();
          // The Todo shows the cards of the events added, any other page its row or itself again
          if ($('.todo-board').length && response.event_ids) {
            window.reedcrm.todoKanban.showEvents(response.event_ids, response.message);
          } else {
            window.reedcrm.eventpro.refreshProjectRow(projectId);
          }

          if (response.message && typeof window.saturne !== 'undefined' && window.saturne.notification) {
            window.saturne.notification.success(response.message);
          }
          // The event is saved, only the time spent on its project could not be logged
          if (response.warning && typeof $.jnotify === 'function') {
            $.jnotify(response.warning, 'warning', true);
          }
        } else {
          $form.find('.eventpro-voicemail-submit').prop('disabled', false).siblings('input[name="voicemail"]').val(0);
          var errorMsg = (response && response.error) ? response.error : 'Erreur';
          if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
            window.saturne.notification.error(errorMsg);
          } else {
            alert(errorMsg);
          }
        }
      },
      error: function () {
        if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
          window.saturne.notification.error('Erreur lors de la soumission');
        } else {
          alert('Erreur lors de la soumission');
        }
      }
    });
  });

  $content.find('a[href*="tab="]').on('click', function (e) {
    e.preventDefault();
    var url = $(this).attr('href');
    window.reedcrm.eventpro.loadModalContent(url);
  });

  // Toggle reminder fields visibility
  $content.find('#toggle_reminder').on('change', function () {
    $content.find('#reminder_fields').slideToggle(200);
  });

  // The datepicker is built after the fragment is inserted, so replace its trigger now
  setTimeout(function () {
    window.reedcrm.eventpro.fixDatePickerTriggers($content);
  }, 100);
};

/**
 * Refresh the project row
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.1.0
 *
 * @param {String|Number} projectId The project ID
 * @returns {void}
 */
window.reedcrm.eventpro.refreshProjectRow = function (projectId) {
  if (!projectId) {
    window.location.reload();
    return;
  }

  var baseUrl = window.location.href.split('&action=')[0].split('#')[0];
  var curTr = $('tr[data-rowid="' + projectId + '"]');

  // No row: the event was added from the card of the project, which a plain reload can lose (#1494)
  if (!curTr.length) {
    window.reedcrm.reloadPage(projectId);
    return;
  }

  curTr.css('opacity', '0.5');

  $.ajax({
    url: baseUrl,
    type: 'GET',
    success: function (resp) {
      var $resp = $(resp);
      var newTr = $resp.find('tr[data-rowid="' + projectId + '"]');
      if (newTr.length && curTr.length) {
        curTr.fadeOut(200, function () {
          curTr.html(newTr.html());
          curTr.css('opacity', '1');
          curTr.fadeIn(200);
        });
      } else {
        curTr.css('opacity', '1');
      }
    },
    error: function () {
      curTr.css('opacity', '1');
    }
  });
};

/**
 * Handle modal close watcher - don't refresh on close, only on form submission
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.modalCloseWatcher = function () {
  var previousModalState = false;
  setInterval(function () {
    var isModalActive = $('#' + window.reedcrm.eventpro.modalId).hasClass('modal-active');
    if (previousModalState && !isModalActive) {
      window.reedcrm.eventpro.refreshTriggered = false;
    }
    previousModalState = isModalActive;
  }, 200);
};

/**
 * Eventpro events
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.1.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.event = function () {
  var modalSelector = '#' + window.reedcrm.eventpro.modalId;

  // eventpro.js is loaded once inside reedcrm.min.js and once raw by every host page, so without
  // this the modal handlers end up bound twice and a single click opens two AJAX requests.
  $(document).off('.reedcrmEventProModal');

  // The reminder box of the CardPro page itself: bindModalContentEvents() only binds the copy loaded in the modal,
  // so on the page the ticked box showed nothing
  $(document).on('change.reedcrmEventProModal', '.reedcrm-cardpro #toggle_reminder', function () {
    $(this).closest('form').find('#reminder_fields').slideToggle(200);
  });

  // "Voicemail" (eventpro_voicemail.tpl.php): the form is sent as it is, the server logs the call and its call back. Once
  // only: the page of the card and the App post the form themselves, the button stays there until they are reloaded
  $(document).on('click.reedcrmEventProModal', '.eventpro-voicemail-submit', function () {
    var $button = $(this).prop('disabled', true);
    $button.siblings('input[name="voicemail"]').val(1);
    $button.closest('form').trigger('submit');
  });

  // Relaunches to close with the event (eventpro_close_todo_events.tpl.php): folded under one line, which unfolds the
  // list. A click on a line ticks its box, as a label would (the theme boxes the labels of the form like fields), a
  // ticked line reads as done, and the box above the list ticks them all
  $(document).on('click.reedcrmEventProModal', '.eventpro-close-todo__toggle', function () {
    var $block = $(this).closest('.eventpro-close-todo');
    var open   = !$block.hasClass('is-open');
    $block.toggleClass('is-open', open);
    $block.find('.eventpro-close-todo__body').prop('hidden', !open);
    $(this).attr('aria-expanded', open ? 'true' : 'false');
  });
  $(document).on('click.reedcrmEventProModal', '.eventpro-close-todo__item, .eventpro-close-todo__all', function (e) {
    if ($(e.target).is('input')) {
      return;
    }
    var $input = $(this).find('input[type="checkbox"]').first();
    $input.prop('checked', !$input.prop('checked')).trigger('change');
  });
  $(document).on('change.reedcrmEventProModal', '.eventpro-close-todo-event', function () {
    $(this).closest('.eventpro-close-todo__item').toggleClass('is-checked', this.checked);
    window.reedcrm.eventpro.refreshCloseTodo($(this).closest('.eventpro-close-todo'));
  });
  $(document).on('change.reedcrmEventProModal', '.eventpro-close-todo-all', function () {
    var checked = this.checked;
    var $block  = $(this).closest('.eventpro-close-todo');
    $block.find('.eventpro-close-todo-event').each(function () {
      this.checked = checked;
      $(this).closest('.eventpro-close-todo__item').toggleClass('is-checked', checked);
    });
    window.reedcrm.eventpro.refreshCloseTodo($block);
  });

  // "+" of the note and ticket blocks of the CardPro, and left "+" of the relaunch widget of its banner: when the form
  // already shows the right tab, go to its first field rather than reload the page
  $(document).on('click.reedcrmEventProModal', '.reedcrm-cardpro .cardpro-block-add[data-focus], .reedcrm-cardpro-page .reedcrm-relaunch-add[data-focus]', function (e) {
    var $field = $($(this).data('focus')).filter(':visible').first();
    if ($field.length) {
      e.preventDefault();
      $field[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
      $field.trigger('focus');
    }
  });

  $(document).on('click.reedcrmEventProModal', modalSelector + ' .modal-close, ' + modalSelector + ' .modal-close i', function (e) {
    e.preventDefault();
    var $modal = $(modalSelector);
    $modal.removeClass('modal-active');
    $modal.find('#' + window.reedcrm.eventpro.modalId + '-content').empty();
  });

  var mousedownOnBackdrop = false;
  $(document).on('mousedown.reedcrmEventProModal', modalSelector, function (e) {
    mousedownOnBackdrop = $(e.target).is(modalSelector);
  });

  $(document).on('click.reedcrmEventProModal', modalSelector, function (e) {
    if ($(e.target).is(modalSelector) && mousedownOnBackdrop) {
      $(this).removeClass('modal-active');
      $(this).find('#' + window.reedcrm.eventpro.modalId + '-content').empty();
    }
  });

  // #873: date shortcuts of the reminder fields (direct reminder, and the reminder of the complete event form).
  // selectDate() drives the POST through its hidden day/month/year inputs, so they are set alongside the visible
  // one. Looked for in the form of the button: the CardPro page holds its own reminder beside the one of the modal
  $(document).on('click.reedcrmEventProModal', '.reedcrm-reminder-shortcut', function (e) {
    e.preventDefault();

    var days = parseInt($(this).data('days'), 10) || 1;
    var target = new Date();
    target.setDate(target.getDate() + days);

    var day = ('0' + target.getDate()).slice(-2);
    var month = ('0' + (target.getMonth() + 1)).slice(-2);
    var year = target.getFullYear();

    var $form = $(this).closest('form');
    $form.find('#reminder_').val(day + '/' + month + '/' + year);
    $form.find('#reminder_day').val(day);
    $form.find('#reminder_month').val(month);
    $form.find('#reminder_year').val(year);

    $(this).closest('.reedcrm-reminder-shortcuts').find('.reedcrm-reminder-shortcut').removeClass('is-active');
    $(this).addClass('is-active');
  });

  $(document).on('click.reedcrmEventProModal', '.reedcrm-modal-open, .reedcrm-card-modal-open', function (e) {
    var $button = $(this);
    var modalUrl = $button.attr('data-modal-url');
    var projectId = $button.attr('data-project-id');

    if (modalUrl) {
      var $modal = $('#' + window.reedcrm.eventpro.modalId);

      $modal.addClass('modal-active');
      $modal.attr('data-project-id', projectId);

      window.reedcrm.eventpro.loadModalContent(modalUrl);
    }
  });
};

/**
 * Counters of the relaunches to close with the event: "N to close" on the line that folds the list, still read once it
 * is folded again, and the box "tick all", ticked when every line is, half ticked when some are
 *
 * @memberof ReedCRM_EventPro
 *
 * @param  {jQuery} $block Block of the relaunches to close (.eventpro-close-todo)
 * @returns {void}
 */
window.reedcrm.eventpro.refreshCloseTodo = function ($block) {
  var total   = $block.find('.eventpro-close-todo-event').length;
  var checked = $block.find('.eventpro-close-todo-event:checked').length;

  $block.find('.eventpro-close-todo__ticked')
    .text(String($block.data('ticked-label') || '%s').replace('%s', checked))
    .prop('hidden', checked === 0);

  $block.find('.eventpro-close-todo-all')
    .prop('checked', checked === total)
    .prop('indeterminate', checked > 0 && checked < total);
};

/**
 * Initialize add contact functionality
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 */
window.reedcrm.eventpro.initAddContact = function () {
  // Namespaced: call_list.js runs init() a second time on the CardPro, and a second binding created the contact twice
  $(document).off('.reedcrmAddContact');

  $(document).on('click.reedcrmAddContact', '.reedcrm-add-contact-btn', function (e) {
    e.preventDefault();
    var $form = $(this).closest('.reedcrm-contact-field-wrapper').parent().find('.reedcrm-add-contact-form');
    $form.slideDown();
  });

  $(document).on('click.reedcrmAddContact', '.reedcrm-add-contact-cancel', function (e) {
    e.preventDefault();
    var $form = $(this).closest('.reedcrm-add-contact-form');
    $form.slideUp();
    $form.find('input').val('');
  });

  $(document).on('click.reedcrmAddContact', '.reedcrm-add-contact-submit', function (e) {
    e.preventDefault();
    window.reedcrm.eventpro.submitAddContact($(this));
  });
};

/**
 * Submit add contact form
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.1.0
 *
 * @param {jQuery} $button The submit button element
 */
window.reedcrm.eventpro.submitAddContact = function ($button) {
  var $form = $button.closest('.reedcrm-add-contact-form');
  var $mainForm = $form.closest('form');
  // contactid[] on the event forms, where several contacts may be picked: the new one is added to the selection
  var $contactSelect = $mainForm.find('select[name="contactid"], select[name="contactid[]"]');
  var socid = $mainForm.find('select[name="socid"]').val();

  var lastname = $form.find('#new_contact_lastname').val().trim();
  if (!lastname) {
    if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
      window.saturne.notification.error('Le nom est obligatoire');
    }
    return;
  }

  if (!socid) {
    if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
      window.saturne.notification.error('Veuillez sélectionner un tiers');
    }
    return;
  }

  var formData = {
    action: 'create_contact',
    token: $mainForm.find('input[name="token"]').val(),
    from_id: $mainForm.find('input[name="from_id"]').val(),
    from_type: $mainForm.find('input[name="from_type"]').val(),
    socid: socid,
    new_contact_lastname: lastname,
    new_contact_firstname: $form.find('#new_contact_firstname').val().trim(),
    new_contact_job: $form.find('#new_contact_job').val().trim(),
    new_contact_phone_pro: $form.find('#new_contact_phone_pro').val().trim(),
    new_contact_email: $form.find('#new_contact_email').val().trim()
  };

  $button.prop('disabled', true);

  var baseUrl = $mainForm.attr('action');
  if (baseUrl) {
    baseUrl = baseUrl.split('?')[0];
  } else {
    baseUrl = window.location.href.split('?')[0];
  }

  $.ajax({
    url: baseUrl,
    type: 'POST',
    data: formData,
    dataType: 'json',
    success: function (response) {
      if (response && response.success) {
        var newOption = new Option(response.contact_label, response.contact_id, true, true);
        $contactSelect.append(newOption).trigger('change');

        $form.slideUp();
        $form.find('input').val('');

        if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
          window.saturne.notification.success('Contact créé avec succès');
        }
      } else {
        var errorMsg = (response && response.error) ? response.error : 'Erreur lors de la création du contact';
        if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
          window.saturne.notification.error(errorMsg);
        }
      }
    },
    error: function (xhr, status, error) {
      console.error('AJAX Error:', xhr, status, error);
      var errorMsg = 'Erreur lors de la création du contact';
      try {
        if (xhr.responseText) {
          var errorResponse = JSON.parse(xhr.responseText);
          if (errorResponse.error) {
            errorMsg = errorResponse.error;
          }
        }
      } catch (e) {
        console.error('Error parsing response:', e);
      }

      if (typeof window.saturne !== 'undefined' && window.saturne.notification) {
        window.saturne.notification.error(errorMsg);
      }
    },
    complete: function () {
      $button.prop('disabled', false);
    }
  });
};

/**
 * Initialize add project functionality ("+" button next to a project select)
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.2.0
 * @version 1.2.0
 */
window.reedcrm.eventpro.initAddProject = function () {
  // Namespaced for the same reason as initAddContact: a second binding created the project twice
  $(document).off('.reedcrmAddProject');

  $(document).on('click.reedcrmAddProject', '.reedcrm-add-project-btn', function (e) {
    e.preventDefault();
    var $form = $(this).closest('.reedcrm-project-field-wrapper').find('.reedcrm-add-project-form');
    $form.slideDown(function () {
      $form.find('.reedcrm-add-project-title').trigger('focus');
    });
  });

  $(document).on('click.reedcrmAddProject', '.reedcrm-add-project-cancel', function (e) {
    e.preventDefault();
    var $form = $(this).closest('.reedcrm-add-project-form');
    $form.slideUp();
    $form.find('input').val('');
  });

  $(document).on('click.reedcrmAddProject', '.reedcrm-add-project-submit', function (e) {
    e.preventDefault();
    window.reedcrm.eventpro.submitAddProject($(this));
  });

  // Enter in the inline form must create the project, not submit the eventPro form around it
  $(document).on('keydown.reedcrmAddProject', '.reedcrm-add-project-form input', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      window.reedcrm.eventpro.submitAddProject($(this).closest('.reedcrm-add-project-form').find('.reedcrm-add-project-submit'));
    }
  });
};

/**
 * Submit add project form
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.2.0
 * @version 1.2.0
 *
 * @param {jQuery} $button The submit button element
 */
window.reedcrm.eventpro.submitAddProject = function ($button) {
  var $form = $button.closest('.reedcrm-add-project-form');
  var $mainForm = $form.closest('form');
  var $projectSelect = $form.closest('.reedcrm-project-field-wrapper').find('select[name="project_id"]');
  var notify = window.reedcrm.eventQuickClose.notify;

  var title = $form.find('.reedcrm-add-project-title').val().trim();
  if (!title) {
    notify($form.data('error-required'), 'error');
    return;
  }

  var baseUrl = $mainForm.attr('action');
  baseUrl = baseUrl ? baseUrl.split('?')[0] : window.location.href.split('?')[0];

  $button.prop('disabled', true);

  $.ajax({
    url: baseUrl,
    type: 'POST',
    data: {
      action: 'create_project',
      token: $mainForm.find('input[name="token"]').val(),
      from_id: $mainForm.find('input[name="from_id"]').val(),
      from_type: $mainForm.find('input[name="from_type"]').val(),
      socid: $mainForm.find('select[name="' + $form.data('socid-field') + '"]').val() || '',
      new_project_title: title,
      new_project_amount: ($form.find('.reedcrm-add-project-amount').val() || '').trim()
    },
    dataType: 'json',
    success: function (response) {
      if (response && response.success) {
        // Offer the new project in every project select of the form, select it in the one of the button
        $mainForm.find('select[name="project_id"]').each(function () {
          var isTarget = $projectSelect.is(this);
          $(this).append(new Option(response.project_label, response.project_id, isTarget, isTarget));
          if (isTarget) {
            $(this).trigger('change');
          }
        });

        $form.slideUp();
        $form.find('input').val('');
        notify(response.message, 'success');
      } else {
        notify(response && response.error ? response.error : 'Error', 'error');
      }
    },
    error: function (xhr) {
      notify(xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error', 'error');
    },
    complete: function () {
      $button.prop('disabled', false);
    }
  });
};

/**
 * Initialize tooltips for relaunch buttons
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 */
window.reedcrm.eventpro.initRelaunchTooltips = function () {
  var tooltipTimeout;
  var $currentTooltip = null;
  var tooltipHovered = false;
  var loadingTooltip = false;
  // Besides the relaunch buttons, any element only showing a number of relaunches (the headset of the
  // todo cards) opens the same list, carrying its own project and third party
  var triggers = '.reedcrm-relaunch-button, .reedcrm-relaunch-tooltip-trigger';

  $(document).off('mouseenter', triggers).on('mouseenter.reedcrmRelaunchBtn', triggers, function () {
    var $button = $(this);
    // Widget rendered without the panel (hoverPanel => false in reedcrm_render_relaunch_widget())
    if ($button.hasClass('is-static')) {
      return;
    }
    var type = $button.data('relaunch-type');
    // #873: the two-button widget asks for a temporal bucket ('past' / 'upcoming') instead of a type
    var scope = $button.data('relaunch-scope') || '';
    var $wrapper = $button.closest('.reedcrm-relaunch-buttons');
    // The button always carries the project id. The "+" span it was read from before only exists
    // for users allowed to create events, so the tooltip stayed empty for read-only ones.
    var projectId = $button.data('project-id') || $wrapper.find('.reedcrm-modal-open').first().data('project-id');
    var socid = $button.data('socid') || $wrapper.data('socid') || '';

    if ((!projectId && !socid) || !type) {
      return;
    }

    clearTimeout(tooltipTimeout);

    if ($currentTooltip) {
      $currentTooltip.remove();
      $currentTooltip = null;
    }
    tooltipHovered = false;
    loadingTooltip = true;

    var actionTypeMap = {
      'call': 'AC_TEL',
      'email': 'AC_EMAIL',
      'rdv': 'AC_RDV',
      'other': 'AC_OTH',
      'all': 'all'
    };
    var actionType = actionTypeMap[type] || 'AC_OTH';

    var tooltipContent = '<div class="reedcrm-relaunch-tooltip">';
    tooltipContent += '<div class="reedcrm-relaunch-tooltip-header">';

    var typeLabels = {
      'call': 'Appels',
      'email': 'Emails',
      'rdv': 'RDV',
      'other': 'Autres',
      'all': 'Relances commerciales'
    };

    // data-dialog-title is emitted server-side and translated; typeLabels is the legacy fallback
    var dialogTitle = $button.data('dialog-title');
    tooltipContent += '<strong>' + (dialogTitle || typeLabels[type] || type) + '</strong>';
    tooltipContent += '</div>';
    tooltipContent += '<div class="reedcrm-relaunch-tooltip-content">';
    tooltipContent += '<div class="reedcrm-relaunch-tooltip-loading">' + (typeof window.saturne !== 'undefined' && window.saturne.loader ? '' : 'Chargement...') + '</div>';
    tooltipContent += '</div>';
    tooltipContent += '</div>';

    $currentTooltip = $(tooltipContent);
    $currentTooltip.css({
      position: 'absolute',
      zIndex: 10000,
      display: 'none'
    });
    $('body').append($currentTooltip);

    $currentTooltip.on('mouseenter', function () {
      tooltipHovered = true;
      clearTimeout(tooltipTimeout);
    });

    $currentTooltip.on('mouseleave', function () {
      tooltipHovered = false;
      if (!loadingTooltip) {
        $currentTooltip.fadeOut(150, function () {
          $(this).remove();
          $currentTooltip = null;
        });
      }
    });

    // Under the button, or above it when the panel would leave the screen. Placed again once the list
    // is loaded: measured while loading, the panel was short and its list ran off the bottom of a phone.
    var $tooltip = $currentTooltip;
    var placeTooltip = function () {
      var hidden = !$tooltip.is(':visible');
      if (hidden) {
        $tooltip.css({ visibility: 'hidden', display: 'block' });
      }
      var tooltipWidth = $tooltip.outerWidth();
      var tooltipHeight = $tooltip.outerHeight();
      if (hidden) {
        $tooltip.css({ visibility: 'visible', display: 'none' });
      }

      var buttonOffset = $button.offset();
      var left = buttonOffset.left;
      var top = buttonOffset.top + $button.outerHeight() + 5;

      var scrollLeft = $(window).scrollLeft();
      var scrollTop = $(window).scrollTop();
      var viewportWidth = $(window).width();
      var viewportHeight = $(window).height();

      if (left + tooltipWidth > scrollLeft + viewportWidth) {
        left = scrollLeft + viewportWidth - tooltipWidth - 10;
      }
      if (left < scrollLeft + 10) {
        left = scrollLeft + 10;
      }
      if (top + tooltipHeight > scrollTop + viewportHeight) {
        top = buttonOffset.top - tooltipHeight - 5;
      }
      if (top < scrollTop + 10) {
        top = scrollTop + 10;
      }

      $tooltip.css({
        left: left + 'px',
        top: top + 'px'
      });
    };
    placeTooltip();

    tooltipTimeout = setTimeout(function () {
      $currentTooltip.fadeIn(200);
      // Take the URL off the button: it is built by dol_buildpath, so it carries DOL_URL_ROOT.
      // The previous value was read from a data attribute that is never rendered, so it always
      // fell back to a root-absolute path, which 404s whenever Dolibarr is served from a
      // subdirectory (e.g. /dolibarr/htdocs).
      const ajaxUrl = $button.data('dialog-url');
      if (!ajaxUrl) {
        loadingTooltip = false;
        $currentTooltip.find('.reedcrm-relaunch-tooltip-content').html('<div class="reedcrm-relaunch-tooltip-empty">Erreur lors du chargement</div>');
        return;
      }

      $.ajax({
        url: ajaxUrl,
        type: 'GET',
        data: {
          project_id: projectId || '',
          socid: socid,
          action_type: actionType,
          scope: scope,
          limit: $button.data('limit') || 0,
          token: $('meta[name=anti-csrf-currenttoken]').attr('content') || ''
        },
        dataType: 'json',
        success: function (response) {
          loadingTooltip = false;
          if (response && response.success && response.html) {
            $currentTooltip.find('.reedcrm-relaunch-tooltip-content').html(response.html);
            window.reedcrm.eventpro.initRelaunchDescriptions($currentTooltip);
            placeTooltip();
          } else {
            var errorMsg = (response && response.error) ? response.error : 'Erreur lors du chargement';
            $currentTooltip.find('.reedcrm-relaunch-tooltip-content').html('<div class="reedcrm-relaunch-tooltip-empty">' + errorMsg + '</div>');
          }
        },
        error: function (xhr, status, error) {
          loadingTooltip = false;
          var errorMsg = 'Erreur lors du chargement';
          if (xhr.responseJSON && xhr.responseJSON.error) {
            errorMsg = xhr.responseJSON.error;
          } else if (xhr.status === 0) {
            errorMsg = 'Erreur de connexion';
          } else if (xhr.status === 404) {
            errorMsg = 'Fichier non trouvé';
          } else if (xhr.status === 500) {
            errorMsg = 'Erreur serveur';
          }
          $currentTooltip.find('.reedcrm-relaunch-tooltip-content').html('<div class="reedcrm-relaunch-tooltip-empty">' + errorMsg + '</div>');
          console.error('AJAX Error:', status, error, xhr);
        }
      });
    }, 300);


  });

  $(document).off('mouseleave', triggers).on('mouseleave.reedcrmRelaunchBtn', triggers, function () {
    clearTimeout(tooltipTimeout);
    tooltipTimeout = setTimeout(function () {
      if ($currentTooltip && !tooltipHovered && !loadingTooltip) {
        $currentTooltip.fadeOut(150, function () {
          $(this).remove();
          $currentTooltip = null;
        });
      }
    }, 150);
  });
};

/**
 * Description of a relaunch, shown while the pointer is over its title in the panel
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @param {jQuery} $panel Panel just filled
 *
 * @returns {void}
 */
window.reedcrm.eventpro.initRelaunchDescriptions = function ($panel) {
  // Without jQuery UI, the browser shows the title itself: it is plain text
  if (!$.fn.tooltip) {
    return;
  }

  $panel.tooltip({
    items: '.reedcrm-relaunch-described',
    tooltipClass: 'mytooltip',
    show: { delay: 50, duration: 20 },
    hide: { duration: 20 },
    content: function () {
      var description = $(this).attr('title');
      // text(), never html(): the description is typed by users. The title is emptied while the tooltip is open
      return description ? $('<div class="reedcrm-relaunch-description"></div>').text(description) : '';
    }
  });
};

/**
 * Status of a relaunch picked from the panel of the widget: the badge opens a selector of the four
 * statuses of the agenda, one choice writes it
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.eventpro.initRelaunchStatusSelector = function () {
  var badges  = '.reedcrm-relaunch-status';
  var options = '.reedcrm-relaunch-status-option';

  // Namespaced and reset first: the module is initialised more than once on some pages
  $(document).off('.reedcrmRelaunchStatus')
    .on('click.reedcrmRelaunchStatus', badges, function (event) {
      event.preventDefault();
      event.stopPropagation();
      window.reedcrm.eventpro.toggleRelaunchStatusMenu($(this));
    })
    .on('keydown.reedcrmRelaunchStatus', badges, function (event) {
      if (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') {
        event.preventDefault();
        window.reedcrm.eventpro.toggleRelaunchStatusMenu($(this));
      }
    })
    .on('click.reedcrmRelaunchStatus', options, function (event) {
      event.preventDefault();
      event.stopPropagation();
      window.reedcrm.eventpro.setRelaunchStatus($(this), false);
    })
    // The selector overflows the panel: closed under a pointer that did not move, it would leave the
    // pointer outside the panel, which closes at once. After a choice made with the mouse it stays
    // open, the check on the new status, until the pointer leaves it
    .on('mouseleave.reedcrmRelaunchStatus', '.reedcrm-relaunch-status-menu', function () {
      window.reedcrm.eventpro.closeRelaunchStatusMenu(false);
    })
    .on('keydown.reedcrmRelaunchStatus', options, function (event) {
      var $option = $(this);
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        window.reedcrm.eventpro.setRelaunchStatus($option, true);
      } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        var $next = event.key === 'ArrowDown' ? $option.next(options) : $option.prev(options);
        if ($next.length) {
          $next.trigger('focus');
        }
      } else if (event.key === 'Escape' || event.key === 'Tab') {
        window.reedcrm.eventpro.closeRelaunchStatusMenu(true);
      }
    })
    // A click anywhere else closes the selector
    .on('click.reedcrmRelaunchStatus', function (event) {
      if (!$(event.target).closest('.reedcrm-relaunch-status-menu').length) {
        window.reedcrm.eventpro.closeRelaunchStatusMenu(false);
      }
    });
};

/**
 * Badge the selector is open for, null when it is closed
 *
 * @type {jQuery|null}
 */
window.reedcrm.eventpro.relaunchStatusBadge = null;

/**
 * Open the selector under a badge, or close it when it is already open for that badge
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param {jQuery} $badge Badge clicked
 *
 * @returns {void}
 */
window.reedcrm.eventpro.toggleRelaunchStatusMenu = function ($badge) {
  var current = window.reedcrm.eventpro.relaunchStatusBadge;
  window.reedcrm.eventpro.closeRelaunchStatusMenu(false);
  if ((current && current.is($badge)) || $badge.hasClass('is-busy')) {
    return;
  }

  var $panel = $badge.closest('.reedcrm-relaunch-panel');
  var $menu  = $panel.find('.reedcrm-relaunch-status-menu');
  if (!$menu.length) {
    return;
  }

  var status = String($badge.attr('data-status'));
  $menu.find('.reedcrm-relaunch-status-option').each(function () {
    $(this).toggleClass('is-current', String($(this).attr('data-status')) === status);
  });

  $menu.addClass('is-open');
  window.reedcrm.eventpro.placeRelaunchStatusMenu($badge, $menu);

  $badge.addClass('is-open').attr('aria-expanded', 'true');
  window.reedcrm.eventpro.relaunchStatusBadge = $badge;

  // A fixed selector would stay behind when the list or the page scrolls: it follows its badge
  var follow = function () {
    window.reedcrm.eventpro.placeRelaunchStatusMenu($badge, $menu);
  };
  $panel.closest('.reedcrm-relaunch-tooltip-content').on('scroll.reedcrmRelaunchStatus', follow);
  $(window).on('scroll.reedcrmRelaunchStatus resize.reedcrmRelaunchStatus', follow);

  // Without preventScroll, the focus scrolls the list towards the place of the selector in the markup
  var $focus = $menu.find('.reedcrm-relaunch-status-option.is-current');
  ($focus.length ? $focus : $menu.find('.reedcrm-relaunch-status-option').first())[0].focus({ preventScroll: true });
};

/**
 * Place the selector under its badge, above it when the window has no room left below
 *
 * Fixed, not absolute: the panel clips what overflows it, the selector of the last lines would be cut.
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param {jQuery} $badge Badge the selector is open for
 * @param {jQuery} $menu  Selector
 *
 * @returns {void}
 */
window.reedcrm.eventpro.placeRelaunchStatusMenu = function ($badge, $menu) {
  var rect = $badge[0].getBoundingClientRect();

  // A badge scrolled out of the list takes its selector away with it
  var $list = $badge.closest('.reedcrm-relaunch-tooltip-content');
  if ($list.length) {
    var listRect = $list[0].getBoundingClientRect();
    if (rect.bottom < listRect.top || rect.top > listRect.bottom) {
      window.reedcrm.eventpro.closeRelaunchStatusMenu(false);
      return;
    }
  }

  var menuWidth  = $menu.outerWidth();
  var menuHeight = $menu.outerHeight();
  var top        = rect.bottom + 4;
  if (top + menuHeight > window.innerHeight - 8) {
    top = rect.top - menuHeight - 4;
  }
  var left = Math.max(8, Math.min(rect.right - menuWidth, window.innerWidth - menuWidth - 8));
  $menu.css({ top: top + 'px', left: left + 'px' });
};

/**
 * Close the selector
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param {Boolean} focusBadge Give the focus back to the badge, after a keyboard close
 *
 * @returns {void}
 */
window.reedcrm.eventpro.closeRelaunchStatusMenu = function (focusBadge) {
  var $badge = window.reedcrm.eventpro.relaunchStatusBadge;
  $('.reedcrm-relaunch-status-menu.is-open').removeClass('is-open');
  $(window).off('scroll.reedcrmRelaunchStatus resize.reedcrmRelaunchStatus');
  $('.reedcrm-relaunch-tooltip-content').off('scroll.reedcrmRelaunchStatus');
  window.reedcrm.eventpro.relaunchStatusBadge = null;

  if ($badge) {
    $badge.removeClass('is-open').attr('aria-expanded', 'false');
    if (focusBadge) {
      $badge.trigger('focus');
    }
  }
};

/**
 * Write the status picked, then repaint the line and the two buttons of every widget of the page
 * showing the same project or third party. A relaunch still to come that is closed moves to now: the
 * dates it carried travel on the badge, so that reopening it from the same panel puts them back.
 *
 * @memberof ReedCRM_EventPro
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param {jQuery}  $option  Status picked in the selector
 * @param {Boolean} keyboard Picked with the keyboard: the selector closes and gives the focus back to the badge
 *
 * @returns {void}
 */
window.reedcrm.eventpro.setRelaunchStatus = function ($option, keyboard) {
  var $badge = window.reedcrm.eventpro.relaunchStatusBadge;
  if (keyboard) {
    window.reedcrm.eventpro.closeRelaunchStatusMenu(true);
  }
  if (!$badge) {
    return;
  }

  var status = parseInt($option.attr('data-status'), 10);
  if (status === parseInt($badge.attr('data-status'), 10) || $badge.hasClass('is-busy')) {
    return;
  }

  var $panel    = $badge.closest('.reedcrm-relaunch-panel');
  var $row      = $badge.closest('tr');
  var url       = $panel.data('status-url');
  var projectId = parseInt($panel.data('project-id'), 10) || 0;
  var socid     = parseInt($panel.data('socid'), 10) || 0;
  if (!url) {
    return;
  }

  var data = {
    event_id: $badge.data('event-id'),
    status: status,
    project_id: projectId,
    socid: socid,
    token: $('meta[name=anti-csrf-currenttoken]').attr('content') || ''
  };

  // Kept as an attribute rather than in the jQuery data cache, which a removal elsewhere can wipe
  var restore = $badge.attr('data-restore');
  if (restore) {
    try {
      restore = JSON.parse(restore);
      data.restore_datep = restore.datep;
      data.restore_datef = restore.datef;
    } catch (e) {
      // A broken value only loses the dates to put back, the status is still written
    }
  }

  var showError = function (message) {
    var $error = $('<span class="reedcrm-relaunch-status-error"></span>').text(message || $panel.data('status-error') || '');
    $badge.after($error);
    setTimeout(function () {
      $error.fadeOut(200, function () {
        $(this).remove();
      });
    }, 4000);
  };

  $row.find('.reedcrm-relaunch-status-error').remove();
  $badge.addClass('is-busy');

  $.ajax({
    url: url,
    type: 'POST',
    data: data,
    dataType: 'json',
    success: function (response) {
      if (!response || !response.success) {
        showError(response && response.error);
        return;
      }

      var open = window.reedcrm.eventpro.relaunchStatusBadge && window.reedcrm.eventpro.relaunchStatusBadge.is($badge);
      $badge.attr('class', 'badge ' + response.badge.css + ' reedcrm-relaunch-status' + (open ? ' is-open' : ''))
        .attr('data-status', response.status);
      $badge.find('.reedcrm-relaunch-status-label').text(response.badge.label);

      // The selector still open for this badge moves its check on the status written
      if (open) {
        $panel.find('.reedcrm-relaunch-status-option').each(function () {
          $(this).toggleClass('is-current', parseInt($(this).attr('data-status'), 10) === response.status);
        });
      }

      // The dates to put back stay on the badge as long as the relaunch is closed
      if (response.restore) {
        $badge.attr('data-restore', JSON.stringify(response.restore));
      } else if (!response.closed) {
        $badge.removeAttr('data-restore');
      }

      if (response.date) {
        $row.find('.reedcrm-relaunch-panel-date').text(response.date);
      }

      $row.toggleClass('reedcrm-relaunch-line-overdue', response.late_days > 0);
      $row.find('.reedcrm-relaunch-late-days').remove();
      if (response.late_label) {
        $row.find('.reedcrm-relaunch-panel-what').append($('<span class="reedcrm-relaunch-late-days"></span>').text(response.late_label));
      }

      if (response.segments) {
        // Same scoping as the counters: the project when there is one, the third party otherwise
        $('.reedcrm-relaunch-buttons').filter(function () {
          var $buttons = $(this);
          if (projectId > 0) {
            return (parseInt($buttons.data('project-id'), 10) || 0) === projectId;
          }
          return (parseInt($buttons.data('project-id'), 10) || 0) === 0 && (parseInt($buttons.data('socid'), 10) || 0) === socid;
        }).each(function () {
          var $buttons = $(this);
          $.each(response.segments, function (scope, segment) {
            var $segment = $buttons.find('.reedcrm-relaunch-seg-' + scope);
            $segment.removeClass('is-late is-overdue is-empty').addClass(segment.classes.join(' '));
            $segment.find('.reedcrm-relaunch-btn-content').html(segment.content);
          });
        });
      }
    },
    error: function (xhr) {
      showError(xhr.responseJSON && xhr.responseJSON.error);
    },
    complete: function () {
      $badge.removeClass('is-busy');
    }
  });
};
