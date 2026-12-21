/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    js/modules/todo_kanban.js
 * \ingroup reedcrm
 * \brief   Kanban board of the todo tab: drag & drop between event statuses and
 *          inline edition of the agenda events (label, dates, owner, assigned users,
 *          third party, contact and project).
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

window.reedcrm.todoKanban = {};


/**
 * Init: only the todo board wires this module up.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.init = function () {
  if (!$('.todo-board').length) {
    return;
  }

  window.reedcrm.todoKanban.event();
  window.reedcrm.todoKanban.initScrollbar();
  window.reedcrm.todoKanban.initSortable();
  window.reedcrm.todoKanban.initSettings();
  window.reedcrm.todoKanban.initColumnMenu();
  window.reedcrm.todoKanban.initUserSelect();
};

/**
 * Drive the board sideways from a bar pinned at the bottom of the screen.
 *
 * The board carries its own horizontal scrollbar, but it sits under the longest column, often
 * far below the fold: reaching it means scrolling the page down first, which is why sideways
 * moves end up done with shift + wheel. The bar here is a plain scroller whose content is as
 * wide as the board, kept in step with it both ways.
 *
 * It is shown only while the board really overflows, and re-measured whenever the columns
 * change: their width and the gap are set inline by the settings popover, a column can be
 * hidden from its own menu, and a page of cards can be loaded into a column.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.initScrollbar = function () {
  var board = $('.todo-board').get(0);
  var bar   = $('#todoBoardScrollbar').get(0);

  if (!board || !bar) {
    return;
  }

  var inner = $(bar).find('.todo-board-scrollbar-inner').get(0);

  var measure = function () {
    // The bar is the same width as the board, so an identical scrollLeft means the same column
    $(inner).width(board.scrollWidth);
    $(bar).toggleClass('todo-board-scrollbar-visible', board.scrollWidth > board.clientWidth + 1);
    bar.scrollLeft = board.scrollLeft;
  };

  // Each side moves the other. Writing a value a scroller already holds raises no event, so
  // comparing before writing is what stops the echo: the answering handler finds the two equal
  // and does nothing. A flag would not do, scroll events land too late to be paired up.
  $(bar).on('scroll', function () {
    if (board.scrollLeft !== bar.scrollLeft) {
      board.scrollLeft = bar.scrollLeft;
    }
  });

  $(board).on('scroll', function () {
    if (bar.scrollLeft !== board.scrollLeft) {
      bar.scrollLeft = board.scrollLeft;
    }
  });

  // Measured on the spot rather than on the next frame: reading scrollWidth settles the layout
  // the change just queued, while a deferred read can still answer on the previous one and leave
  // the bar showing the state before last. A handful of columns makes that read cheap.
  $(window).on('resize.reedcrmTodoScrollbar', measure);

  if (typeof window.MutationObserver !== 'undefined') {
    new MutationObserver(measure).observe(board, {
      attributes: true,
      childList: true,
      subtree: true,
      attributeFilter: ['style', 'class']
    });
  }

  measure();
};

/**
 * Turn the user criteria into a searchable list: a board shared by twenty people is picked
 * through by typing a name rather than by scrolling.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.initUserSelect = function () {
  var $select = $('#search_user');

  if (!$select.length || typeof $.fn.select2 === 'undefined') {
    return;
  }

  // Sized on the chosen name, as the other words of the criteria sentence
  $select.select2({
    width: 'auto',
    minimumResultsForSearch: 0,
    dropdownAutoWidth: true,
    templateResult: window.reedcrm.todoKanban.renderUserChoice,
    templateSelection: window.reedcrm.todoKanban.renderUserChoice
  });
};

/**
 * Show a user of the criteria selector with his face: his photo, or his initials when he has none.
 *
 * Built from text nodes: select2 does not escape what a template hands back as an element.
 *
 * @param   {Object} choice Entry of select2, its element being the <option>
 * @returns {jQuery|string}  Face and name, or the bare text of a row that is not an option
 */
window.reedcrm.todoKanban.renderUserChoice = function (choice) {
  if (!choice.element) {
    return choice.text;
  }

  var $option   = $(choice.element);
  var photo     = $option.attr('data-photo');
  var initials  = $option.attr('data-initials');
  var $avatar;

  if (photo) {
    $avatar = $('<img class="tdf-user-avatar" alt="" loading="lazy">').attr('src', photo);
    // A photo whose thumbnail was never generated falls back on the initials
    $avatar.on('error', function () {
      $(this).replaceWith(window.reedcrm.todoKanban.buildUserInitials(initials));
    });
  } else {
    $avatar = window.reedcrm.todoKanban.buildUserInitials(initials);
  }

  return $('<span class="tdf-user"></span>').append(
    $avatar,
    $('<span class="tdf-user-name"></span>').text($.trim(choice.text))
  );
};

/**
 * Round badge with the initials of a user, or a group icon for "everybody".
 *
 * @param   {string} initials Initials of the user, empty for "everybody"
 * @returns {jQuery}           Badge
 */
window.reedcrm.todoKanban.buildUserInitials = function (initials) {
  var $badge = $('<span class="tdf-user-avatar tdf-user-initials"></span>');

  if (initials) {
    $badge.text(initials);
  } else {
    $badge.append('<i class="fas fa-users"></i>');
  }

  return $badge;
};

/**
 * Register the delegated events of the board.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.event = function () {
  $(document).on('click', '.todo-editable-label', window.reedcrm.todoKanban.editLabel);
  $(document).on('click', '.todo-editable-date', window.reedcrm.todoKanban.editDate);
  $(document).on('mousedown', '.todo-progress-bar.todo-editable-progress', window.reedcrm.todoKanban.dragPercent);

  $(document).on('click', '.todo-initial-owner', window.reedcrm.todoKanban.toggleOwnerDropdown);
  $(document).on('click', '.todo-owner-dropdown .todo-user-option', window.reedcrm.todoKanban.selectOwner);
  $(document).on('click', '.todo-add-assigned-btn', window.reedcrm.todoKanban.toggleAssignedDropdown);
  $(document).on('click', '.todo-assigned-dropdown .todo-user-option', window.reedcrm.todoKanban.addAssigned);
  $(document).on('click', '.todo-remove-assigned', window.reedcrm.todoKanban.removeAssigned);

  $(document).on('input', '.todo-owner-search, .todo-assigned-search', window.reedcrm.todoKanban.filterOptions);

  $(document).on('click', '.todo-links-btn', window.reedcrm.todoKanban.toggleLinksPanel);

  $(document).on('click', '.todo-column-sort', window.reedcrm.todoKanban.toggleColumnSort);

  $(document).on('click', '.todo-load-more', function (event) {
    event.preventDefault();
    event.stopPropagation();
    window.reedcrm.todoKanban.loadMore($(this).data('column'));
  });

  // Close every open dropdown when clicking outside of one
  $(document).on('click', function () {
    window.reedcrm.todoKanban.closeDropdowns();
  });
  $(document).on('click', '.todo-owner-dropdown, .todo-assigned-dropdown, .todo-links-panel', function (event) {
    event.stopPropagation();
  });

  // Interacting with a control of the card must never start a drag
  $(document).on('mousedown', '.todo-editable-label, .todo-editable-date, .todo-card-progress, .todo-initial-owner, .todo-owner-dropdown, .todo-assigned-dropdown, .todo-add-assigned-btn, .todo-initial-wrapper, .todo-remove-assigned, .todo-load-more, .todo-card-ref, .todo-link-badge, .todo-links-btn, .todo-links-panel', function (event) {
    event.stopPropagation();
  });
};

/**
 * Run a callback on every click landing outside of a selector.
 *
 * The click is caught on the way down rather than on the way up: several controls of a card
 * stop the propagation of theirs, and jQuery drops the handlers of the outer elements as soon
 * as one does, so a popover listening on the document would simply never be told.
 *
 * @param  {string}   inside   Selector the click may land in without triggering the callback
 * @param  {Function} callback Called when the click landed anywhere else
 * @returns {void}
 */
window.reedcrm.todoKanban.onOutsideClick = function (inside, callback) {
  document.addEventListener('click', function (event) {
    var target = event.target;

    if (!target || typeof target.closest !== 'function' || !target.closest(inside)) {
      callback();
    }
  }, true);
};

/**
 * Close every open owner / assigned users dropdown.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.closeDropdowns = function () {
  $('.todo-owner-dropdown.visible, .todo-assigned-dropdown.visible').each(function () {
    $(this).removeClass('visible');
    $(this).closest('.todo-card').removeClass('todo-card-dropdown-open');
  });

  window.reedcrm.todoKanban.closeLinksPanel();
};

/**
 * Send an update of the board to the page controller. An update refused or lost is told to the user: the red flag of
 * the card alone goes away after a few seconds.
 *
 * @param  {Object}   params    Query parameters, action included
 * @param  {jQuery}   $card     Card to flag while the call runs
 * @param  {Function} onSuccess Called with the JSON payload when the update went through
 * @param  {Function} [onError] Called when it did not
 * @returns {void}
 */
window.reedcrm.todoKanban.request = function (params, $card, onSuccess, onError) {
  var separator = window.saturne.toolbox.getQuerySeparator(document.URL);
  var fail      = function () {
    window.reedcrm.todoKanban.flag($card, 'todo-card-error', 3000);
    window.reedcrm.todoKanban.notify($('.todo-board').data('save-error-label'), 'error');
    if (onError) {
      onError();
    }
  };

  params.token = window.saturne.toolbox.getToken();
  $card.addClass('todo-card-saving');

  $.ajax({
    url: document.URL + separator + $.param(params),
    type: 'POST',
    dataType: 'json',
    success: function (response) {
      $card.removeClass('todo-card-saving');
      if (response && response.success) {
        window.reedcrm.todoKanban.flag($card, 'todo-card-saved', 2000);
        if (onSuccess) {
          onSuccess(response);
        }
      } else {
        fail();
      }
    },
    error: function () {
      $card.removeClass('todo-card-saving');
      fail();
    }
  });
};

/**
 * Show a message to the user.
 *
 * @param  {string} message Message, nothing is shown when it is empty
 * @param  {string} type    warning or error, an error stays until it is closed
 * @returns {void}
 */
window.reedcrm.todoKanban.notify = function (message, type) {
  message = String(message || '');
  if (!message) {
    return;
  }
  // jnotify is loaded by main.inc.php unless it has been disabled
  if (typeof $.jnotify !== 'function') {
    alert(message);
    return;
  }
  $.jnotify(message, type, type === 'error', { remove: function () {} });
};

/**
 * Flag a card for a while (saved / error feedback).
 *
 * @param  {jQuery} $card    Card to flag
 * @param  {string} cssClass Class to add then remove
 * @param  {number} delay    Milliseconds the flag stays on
 * @returns {void}
 */
window.reedcrm.todoKanban.flag = function ($card, cssClass, delay) {
  $card.addClass(cssClass);
  setTimeout(function () {
    $card.removeClass(cssClass);
  }, delay);
};

/**
 * Inline edition of the label of an event.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.editLabel = function (event) {
  event.stopPropagation();

  var $label = $(this);
  if ($label.find('textarea').length) {
    return;
  }

  var originalText = $label.text().trim();
  var $card        = $label.closest('.todo-card');
  var eventId      = $card.data('event-id');
  var $textarea    = $('<textarea class="todo-inline-edit"></textarea>').val(originalText);

  $label.empty().append($textarea);
  $textarea.trigger('focus').select();

  $textarea.on('blur', function () {
    var newLabel = $textarea.val().trim();
    if (newLabel === '' || newLabel === originalText) {
      $label.text(originalText);
      return;
    }

    $label.text(newLabel);
    window.reedcrm.todoKanban.request(
      {action: 'updateEventLabel', event_id: eventId, new_label: newLabel},
      $card,
      null
    );
  });

  $textarea.on('keydown', function (keyEvent) {
    if (keyEvent.key === 'Enter' && !keyEvent.shiftKey) {
      keyEvent.preventDefault();
      $textarea.trigger('blur');
    } else if (keyEvent.key === 'Escape') {
      $textarea.off('blur');
      $label.text(originalText);
    }
  });
};

/**
 * Inline edition of a date of an event, through the native picker of the browser.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.editDate = function (event) {
  event.stopPropagation();

  var $date = $(this);
  if ($date.find('input').length) {
    return;
  }

  var $value       = $date.find('.todo-date-value');
  var $card        = $date.closest('.todo-card');
  var eventId      = $card.data('event-id');
  var field        = $date.data('field');
  var rawValue     = $date.data('raw') || '';
  var originalText = $value.text();
  var $input       = $('<input class="todo-date-input">').attr('type', $date.data('input-type') || 'datetime-local').val(rawValue);

  $value.replaceWith($input);
  $input.trigger('focus');

  // Typing rewrites the field segment by segment and the browser fires a `change` on
  // every intermediate value: hold the save until the user leaves the field or validates.
  var isTyping    = false;
  var typingTimer = null;
  var isDone      = false;

  function restore(text) {
    $input.replaceWith($('<span class="todo-date-value"></span>').text(text));
  }

  function save() {
    if (isDone) {
      return;
    }
    isDone = true;
    clearTimeout(typingTimer);
    $input.off('blur change keydown');

    var value = $input.val();

    // A half typed date reads as an empty value, do not erase what was being edited
    if (!value && $input[0].validity && $input[0].validity.badInput) {
      restore(originalText);
      return;
    }
    if (value === rawValue) {
      restore(originalText);
      return;
    }
    if (field === 'date_start' && !value) {
      restore(originalText);
      return;
    }

    // An end date before the start date is refused before the round trip
    var otherRaw = $date.closest('.todo-dates-row').find('.todo-date').not($date).data('raw') || '';
    if (value && otherRaw && ((field === 'date_end' && value < otherRaw) || (field === 'date_start' && otherRaw && value > otherRaw))) {
      window.reedcrm.todoKanban.flag($card, 'todo-card-error', 3000);
      restore(originalText);
      return;
    }

    restore(originalText);
    window.reedcrm.todoKanban.request(
      {action: 'updateEventDate', event_id: eventId, field: field, value: value},
      $card,
      function (response) {
        $date.data('raw', response.raw);
        $date.find('.todo-date-value').text(response.formatted || '-');
        // The date of the origin object only stood in for a missing one
        if ($date.hasClass('todo-date-origin')) {
          $date.removeClass('todo-date-origin').attr('title', $date.data('title-default'));
        }
      }
    );
  }

  // Picking a date in the native calendar fires `change` without any keystroke
  $input.on('change', function () {
    if (!isTyping) {
      save();
    }
  });
  $input.on('blur', save);
  $input.on('keydown', function (keyEvent) {
    if (keyEvent.key === 'Escape') {
      isDone = true;
      clearTimeout(typingTimer);
      $input.off('blur change');
      restore(originalText);
      return;
    }
    if (keyEvent.key === 'Enter') {
      keyEvent.preventDefault();
      save();
      return;
    }
    isTyping = true;
    clearTimeout(typingTimer);
    typingTimer = setTimeout(function () {
      isTyping = false;
    }, 1500);
  });
};

/**
 * Drag the progress bar of a card to set the percentage of the event.
 *
 * @param  {Event} event Mouse down event
 * @returns {void}
 */
window.reedcrm.todoKanban.dragPercent = function (event) {
  event.preventDefault();
  event.stopPropagation();

  var $bar     = $(this);
  var $card    = $bar.closest('.todo-card');
  var barWidth = $bar.width();
  var previous = parseInt($card.data('percent'), 10);
  var percent  = 0;

  function computePercent(pageX) {
    var value = Math.round(((pageX - $bar.offset().left) / barWidth) * 100);
    return Math.max(0, Math.min(100, value));
  }

  percent = computePercent(event.pageX);
  window.reedcrm.todoKanban.paintCard($card, percent);
  $bar.addClass('todo-bar-dragging');

  $(document).on('mousemove.todoPercent', function (moveEvent) {
    percent = computePercent(moveEvent.pageX);
    window.reedcrm.todoKanban.paintCard($card, percent);
  });

  $(document).on('mouseup.todoPercent', function () {
    $(document).off('mousemove.todoPercent mouseup.todoPercent');
    $bar.removeClass('todo-bar-dragging');
    window.reedcrm.todoKanban.moveToColumn($card, percent);
    window.reedcrm.todoKanban.savePercent($card, percent, previous);
  });
};

/**
 * Repaint a card with the colour and the percentage of the column it belongs to.
 *
 * @param  {jQuery} $card   Card to repaint
 * @param  {number} percent New percentage (-1 for an event carrying none)
 * @returns {void}
 */
window.reedcrm.todoKanban.paintCard = function ($card, percent) {
  var $column = window.reedcrm.todoKanban.findColumn($card, percent);
  var color   = $column ? $column.data('color') : $card.closest('.todo-column').data('color');

  $card.data('percent', percent).attr('data-percent', percent);
  $card.find('.todo-progress-fill').css({width: Math.max(0, percent) + '%', background: color});
  $card.find('.todo-progress-text').text(percent >= 0 ? percent + '%' : String($('.todo-board').data('na-label') || ''));
  $card.find('.todo-initial-owner').css('background', color);
  window.reedcrm.todoKanban.paintQuickClose($card, percent);
};

/**
 * Turn the percentage of a card into the quick close trigger of its event, or back into plain text
 * once that event has nothing left to close. Called on every repaint: paintCard() rewrites the text
 * of the badge, so the icon of the trigger has to be put back with it.
 *
 * @param  {jQuery} $card   Card to decorate
 * @param  {number} percent New percentage (-1 for an event carrying none)
 * @returns {void}
 */
window.reedcrm.todoKanban.paintQuickClose = function ($card, percent) {
  var $text = $card.find('.todo-progress-text');

  $text.find('.reedcrm-quick-close-icon').remove();

  // A reader closes nothing, and a done event or one carrying no percentage has no progress to close
  if (!$card.data('quick-close') || percent < 0 || percent >= 100) {
    $text.removeClass('reedcrm-quick-close-trigger').removeAttr('data-event-id').removeAttr('title');
    return;
  }

  $text.addClass('reedcrm-quick-close-trigger')
    .attr('data-event-id', $card.data('event-id'))
    .attr('title', String($('.todo-board').data('quick-close-label') || ''))
    .append('<i class="fas fa-check-circle reedcrm-quick-close-icon"></i>');
};

/**
 * Return the column a card belongs to, mirroring reedcrmTodoGetColumnForEvent(): a relaunch
 * stays in its own backlog, whatever its date, as long as it is neither done nor dropped.
 *
 * @param  {jQuery} $card   Card to place
 * @param  {number} percent Percentage of the event
 * @returns {jQuery|null}    Matching column
 */
window.reedcrm.todoKanban.findColumn = function ($card, percent) {
  var code   = String($card.data('event-code') || '');
  var $found = null;

  $('.todo-column').each(function () {
    var $column     = $(this);
    var columnCode  = String($column.data('code') || '');

    if (columnCode) {
      if (columnCode === code && percent >= 0 && percent < 100) {
        $found = $column;
        return false;
      }
      return true;
    }

    var minimum = parseInt($column.data('percent-min'), 10);
    var maximum = parseInt($column.data('percent-max'), 10);
    if (!isNaN(minimum) && percent >= minimum && percent <= maximum) {
      $found = $column;
      return false;
    }

    return true;
  });

  return $found;
};

/**
 * Move a card to the column matching a percentage.
 *
 * @param  {jQuery} $card   Card to move
 * @param  {number} percent Percentage of the event
 * @returns {void}
 */
window.reedcrm.todoKanban.moveToColumn = function ($card, percent) {
  var $target = window.reedcrm.todoKanban.findColumn($card, percent);

  if (!$target || $target[0] === $card.closest('.todo-column')[0]) {
    return;
  }

  var $sourceBody = $card.closest('.todo-column-body');
  var $targetBody = $target.find('.todo-column-body');

  $card.detach();
  $targetBody.find('.todo-empty').remove();
  $targetBody.append($card);
  // Keep the "load more" button anchored at the bottom of the column
  $targetBody.append($targetBody.children('.todo-load-more'));

  if (!$sourceBody.children('.todo-card').length) {
    $sourceBody.prepend($('<div class="todo-empty"></div>').text($('.todo-board').data('empty-label') || ''));
  }

  window.reedcrm.todoKanban.updateCounts();
};

/**
 * Show the events the quick event form has just created, and the ones it closed in their new column.
 *
 * They go on top of their column, whatever its order: on its date a new event could sit pages below.
 *
 * @param  {number[]} eventIds Events to show, the one created first
 * @param  {string}   message  What the form answered
 * @returns {void}
 */
window.reedcrm.todoKanban.showEvents = function (eventIds, message) {
  $.ajax({
    url: document.URL + window.saturne.toolbox.getQuerySeparator(document.URL) + $.param({
      action: 'loadCards',
      event_ids: eventIds,
      token: window.saturne.toolbox.getToken()
    }),
    type: 'POST',
    dataType: 'json',
    success: function (response) {
      var created = false;

      // From the last one, so that the event created ends up on top
      response.cards.reverse().forEach(function (card) {
        var $card = $($.parseHTML(card.html)).filter('.todo-card');
        var $body = $('.todo-column-body[data-column="' + card.column + '"]');

        created = created || card.id === eventIds[0];
        $('.todo-card[data-event-id="' + card.id + '"]').remove();
        $body.children('.todo-empty').remove();
        $body.prepend($card);
        window.reedcrm.todoKanban.flag($card, 'todo-card-saved', 2000);
        $card[0].scrollIntoView({behavior: 'smooth', block: 'nearest', inline: 'nearest'});
      });

      $('.todo-sortable').sortable('refresh');
      window.reedcrm.todoKanban.updateCounts();
      if (created) {
        $.jnotify(message, 3000, false, {remove: function () {}});
      } else {
        $.jnotify(String($('.todo-board').data('task-hidden-label')), 'warning', false, {remove: function () {}});
      }
    }
  });
};

/**
 * Save the percentage of an event. When it could not be saved, the card goes back to the column of its previous one:
 * left in the new column, it would read as done until the page is loaded again.
 *
 * @param  {jQuery} $card    Card holding the event
 * @param  {number} percent  New percentage
 * @param  {number} previous Percentage before the move
 * @returns {void}
 */
window.reedcrm.todoKanban.savePercent = function ($card, percent, previous) {
  window.reedcrm.todoKanban.request(
    {action: 'updateEventPercent', event_id: $card.data('event-id'), new_percent: percent},
    $card,
    null,
    function () {
      if (!isNaN(previous)) {
        window.reedcrm.todoKanban.paintCard($card, previous);
        window.reedcrm.todoKanban.moveToColumn($card, previous);
      }
    }
  );
};

/**
 * Open or close the owner selector of a card.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.toggleOwnerDropdown = function (event) {
  var $dropdown = $(this).closest('.todo-owner-wrapper').find('.todo-owner-dropdown');
  if (!$dropdown.length) {
    return;
  }

  event.stopPropagation();
  window.reedcrm.todoKanban.openDropdown($dropdown, '.todo-owner-search');
};

/**
 * Open or close the assigned users selector of a card.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.toggleAssignedDropdown = function (event) {
  event.preventDefault();
  event.stopPropagation();

  window.reedcrm.todoKanban.openDropdown($(this).siblings('.todo-assigned-dropdown'), '.todo-assigned-search');
};

/**
 * Show one dropdown, closing the others and focusing its search field.
 *
 * @param  {jQuery} $dropdown     Dropdown to toggle
 * @param  {string} searchSelector Selector of its search field
 * @returns {void}
 */
window.reedcrm.todoKanban.openDropdown = function ($dropdown, searchSelector) {
  var $card = $dropdown.closest('.todo-card');

  $('.todo-owner-dropdown.visible, .todo-assigned-dropdown.visible').not($dropdown).each(function () {
    $(this).removeClass('visible');
    $(this).closest('.todo-card').removeClass('todo-card-dropdown-open');
  });

  $dropdown.toggleClass('visible');
  if ($dropdown.hasClass('visible')) {
    window.reedcrm.todoKanban.fillDropdown($dropdown);
    $card.addClass('todo-card-dropdown-open');
    $dropdown.find(searchSelector).val('').trigger('input').trigger('focus');
  } else {
    $card.removeClass('todo-card-dropdown-open');
  }
};

/**
 * Fill a dropdown from the list of users rendered once for the whole board, then flag
 * the users already on the event so they are not offered twice.
 *
 * @param  {jQuery} $dropdown Dropdown being opened
 * @returns {void}
 */
window.reedcrm.todoKanban.fillDropdown = function ($dropdown) {
  var $options = $dropdown.children('.todo-user-options');
  var isOwner  = $dropdown.hasClass('todo-owner-dropdown');

  if (!$options.data('filled')) {
    $options.html($('#todoUserOptions').html()).data('filled', 1);
    // Only an owner may be cleared, a user is unassigned from his own chip
    if (!isOwner) {
      $options.children('.todo-user-option-none').remove();
    }
  }

  // The owner is never offered as an assigned user, he already carries his own chip
  var $card    = $dropdown.closest('.todo-card');
  var ownerId  = parseInt($card.find('.todo-owner-wrapper').attr('data-current-user'), 10) || 0;
  var takenIds = [ownerId];

  if (!isOwner) {
    $card.find('.todo-initial-wrapper').each(function () {
      takenIds.push(parseInt($(this).data('user-id'), 10));
    });
  }

  $options.children('.todo-user-option').each(function () {
    var $option = $(this);
    var isTaken = takenIds.indexOf(parseInt($option.data('value'), 10)) !== -1;

    $option.toggleClass('assigned', isTaken);
    $option.children('.todo-option-check').remove();
    if (isTaken) {
      $option.append('<i class="fas fa-check todo-option-check"></i>');
    }
  });
};

/**
 * Filter the options of a dropdown on the typed text.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.filterOptions = function () {
  var query = $(this).val().toLowerCase();

  $(this).siblings('.todo-user-options').children('.todo-user-option').each(function () {
    var search = String($(this).data('search') || '');
    $(this).toggleClass('hidden', query !== '' && search.indexOf(query) === -1);
  });
};

/**
 * Set the owner of an event.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.selectOwner = function (event) {
  event.stopPropagation();

  var $option = $(this);
  if ($option.hasClass('assigned')) {
    return;
  }

  var $dropdown = $option.closest('.todo-owner-dropdown');
  var $wrapper  = $dropdown.closest('.todo-owner-wrapper');
  var $card     = $option.closest('.todo-card');
  var userId    = parseInt($option.data('value'), 10);
  var fullname  = $option.text().trim();
  var initials  = userId > 0 ? String($option.data('initial') || fullname.substring(0, 2).toUpperCase()) : '?';

  $dropdown.children('.todo-user-options').children('.assigned').removeClass('assigned').children('.todo-option-check').remove();
  $option.addClass('assigned').append('<i class="fas fa-check todo-option-check"></i>');

  $dropdown.removeClass('visible');
  $card.removeClass('todo-card-dropdown-open');
  $wrapper.attr('data-current-user', userId);
  $wrapper.find('.todo-initial-owner')
    .text(initials)
    .attr('title', userId > 0 ? fullname : '')
    .toggleClass('todo-initial-empty', userId === 0);

  // The owner is also an assigned user: he keeps a single chip, his own
  $card.find('.todo-initial-wrapper[data-user-id="' + userId + '"]').remove();

  window.reedcrm.todoKanban.request(
    {action: 'updateEventOwner', event_id: $card.data('event-id'), user_id: userId},
    $card,
    null
  );
};

/**
 * Assign a user to an event.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.addAssigned = function (event) {
  event.stopPropagation();

  var $option = $(this);
  if ($option.hasClass('assigned')) {
    return;
  }

  var $dropdown = $option.closest('.todo-assigned-dropdown');
  var $card     = $option.closest('.todo-card');
  var eventId   = $card.data('event-id');
  var userId    = parseInt($option.data('value'), 10);

  $dropdown.removeClass('visible');
  $card.removeClass('todo-card-dropdown-open');

  window.reedcrm.todoKanban.request(
    {action: 'addEventAssigned', event_id: eventId, user_id: userId},
    $card,
    function (response) {
      var user     = response.user || {};
      var $wrapper = $('<span class="todo-initial-wrapper"></span>').attr({'data-event-id': eventId, 'data-user-id': userId});

      $wrapper.append($('<span class="todo-initial todo-initial-assigned"></span>').attr('title', user.fullname || '').text(user.initials || '??'));
      $wrapper.append($('<span class="todo-remove-assigned">&times;</span>'));
      $card.find('.todo-add-assigned-wrapper').before($wrapper);

      $option.addClass('assigned').append('<i class="fas fa-check todo-option-check"></i>');
    }
  );
};

/**
 * Unassign a user from an event.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.removeAssigned = function (event) {
  event.preventDefault();
  event.stopPropagation();

  var $wrapper = $(this).closest('.todo-initial-wrapper');
  var $card    = $wrapper.closest('.todo-card');
  var userId   = $wrapper.data('user-id');

  $wrapper.css('opacity', '0.4');

  window.reedcrm.todoKanban.request(
    {action: 'removeEventAssigned', event_id: $card.data('event-id'), user_id: userId},
    $card,
    function () {
      $wrapper.remove();
      $card.find('.todo-user-option[data-value="' + userId + '"]').removeClass('assigned').find('.todo-option-check').remove();
    }
  );

  // The chip is restored when the call failed
  setTimeout(function () {
    $wrapper.css('opacity', '1');
  }, 1500);
};

/**
 * Open or close the links panel of a card: its third party, contact and project, picked on the fly.
 *
 * The panel is rendered once for the whole board and moved under the links of the card it serves,
 * so a board of hundreds of cards carries a single set of selectors.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.toggleLinksPanel = function (event) {
  event.preventDefault();
  event.stopPropagation();

  var $panel     = $('#todoLinksPanel');
  var $card      = $(this).closest('.todo-card');
  var openedHere = $panel.hasClass('visible') && $panel.closest('.todo-card').is($card);

  window.reedcrm.todoKanban.closeDropdowns();
  if (openedHere || !$panel.length) {
    return;
  }

  window.reedcrm.todoKanban.initLinksPanel($panel);
  $card.find('.todo-card-links').after($panel);
  window.reedcrm.todoKanban.fillLinksPanel($card);
  $panel.addClass('visible');
  $card.addClass('todo-card-dropdown-open');
};

/**
 * Close the links panel and put it back beside the board: left inside a card, it would go along
 * with it when its column is read again.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.closeLinksPanel = function () {
  var $panel = $('#todoLinksPanel');

  if (!$panel.hasClass('visible')) {
    return;
  }

  $panel.find('.todo-links-select').each(function () {
    if ($(this).data('select2')) {
      $(this).select2('close');
    }
  });
  $panel.removeClass('visible');
  $panel.closest('.todo-card').removeClass('todo-card-dropdown-open');
  $('.todo-board').before($panel);
};

/**
 * Turn the selectors of the links panel into searches, on their first opening.
 *
 * Each one is saved as soon as a value is picked or cleared.
 *
 * @param  {jQuery} $panel Links panel
 * @returns {void}
 */
window.reedcrm.todoKanban.initLinksPanel = function ($panel) {
  if ($panel.data('initialized') || typeof $.fn.select2 === 'undefined') {
    return;
  }
  $panel.data('initialized', 1);

  $panel.find('.todo-links-select').each(function () {
    var $select = $(this);
    var field   = $select.data('field');

    $select.select2({
      width: '100%',
      placeholder: $select.data('placeholder'),
      allowClear: true,
      // Inside the panel, a click in the list is not a click outside of it
      dropdownParent: $panel,
      language: typeof select2arrayoflanguage === 'undefined' ? 'en' : select2arrayoflanguage,
      ajax: {
        url: document.URL,
        dataType: 'json',
        delay: 250,
        data: function (params) {
          return {
            action: 'searchLinkTargets',
            type: $select.data('type'),
            search: params.term || '',
            // Contacts and projects are searched among those of the third party of the card
            socid: window.reedcrm.todoKanban.getCardLinks($panel.closest('.todo-card')).socid.id || 0,
            token: window.saturne.toolbox.getToken()
          };
        },
        processResults: function (response) {
          return {results: (response && response.results) || []};
        }
      }
    });

    $select.on('select2:select', function (selectEvent) {
      window.reedcrm.todoKanban.saveLink($panel, field, selectEvent.params.data.id);
    });
    $select.on('select2:clear', function () {
      window.reedcrm.todoKanban.saveLink($panel, field, 0);
    });
  });
};

/**
 * Read the third party, contact and project a card carries.
 *
 * @param  {jQuery} $card Card
 * @returns {Object}      {socid: {id, text}, contactid: {id, text}, projectid: {id, text}}
 */
window.reedcrm.todoKanban.getCardLinks = function ($card) {
  var links = {};

  try {
    links = JSON.parse($card.find('.todo-card-links').attr('data-links') || '{}');
  } catch (error) {
    links = {};
  }

  ['socid', 'contactid', 'projectid'].forEach(function (field) {
    links[field] = links[field] || {id: 0, text: ''};
  });

  return links;
};

/**
 * Show in the selectors of the links panel what the card carries.
 *
 * @param  {jQuery} $card Card the panel serves
 * @returns {void}
 */
window.reedcrm.todoKanban.fillLinksPanel = function ($card) {
  var links = window.reedcrm.todoKanban.getCardLinks($card);

  $('#todoLinksPanel').find('.todo-links-select').each(function () {
    var $select = $(this);
    var link    = links[$select.data('field')];

    $select.empty().append(new Option('', '', false, false));
    if (link.id > 0) {
      $select.append(new Option(link.text, link.id, true, true));
    }
    $select.trigger('change.select2');
  });
};

/**
 * Save the third party, the contact or the project picked in the links panel.
 *
 * The links of the card come back rendered: picking a contact or a project may bring its third
 * party along, and changing the third party drops a contact or a project belonging to another.
 *
 * @param  {jQuery} $panel Links panel
 * @param  {string} field  'socid', 'contactid' or 'projectid'
 * @param  {number} value  ID picked, 0 to clear
 * @returns {void}
 */
window.reedcrm.todoKanban.saveLink = function ($panel, field, value) {
  var $card = $panel.closest('.todo-card');

  if (!$card.length) {
    return;
  }

  window.reedcrm.todoKanban.request(
    {action: 'updateEventLinks', event_id: $card.data('event-id'), field: field, value: value},
    $card,
    function (response) {
      if (response.html) {
        $card.find('.todo-card-links').replaceWith(response.html);
      }
      window.reedcrm.todoKanban.fillLinksPanel($card);
    },
    function () {
      // Back to what the card still carries
      window.reedcrm.todoKanban.fillLinksPanel($card);
    }
  );
};

/**
 * Whether a card dropped in a column would stay there.
 *
 * A relaunch backlog holds cards on their code, no percentage puts a card in it, and a
 * relaunch only leaves its backlog once done or dropped: the same rule as the receive
 * callback, shared with the highlight of the columns while a card is dragged.
 *
 * @param  {jQuery} $card   Dragged card
 * @param  {jQuery} $column Column the card would be dropped in
 * @returns {boolean}       True if the card would stay in the column
 */
window.reedcrm.todoKanban.canLand = function ($card, $column) {
  var minimum = parseInt($column.data('percent-min'), 10);
  var maximum = parseInt($column.data('percent-max'), 10);
  var percent = parseInt($card.data('percent'), 10);

  if (isNaN(minimum)) {
    return false;
  }
  if (isNaN(percent) || percent < minimum || percent > maximum) {
    percent = minimum;
  }

  var $wouldLand = window.reedcrm.todoKanban.findColumn($card, percent);

  return !!$wouldLand && $wouldLand[0] === $column[0];
};

/**
 * Tell why a dropped card went back to where it came from.
 *
 * A refused move used to be silent: on a board made of relaunches, the drag & drop looked
 * broken to the user.
 *
 * @param  {jQuery} $column Column the card was dropped in
 * @returns {void}
 */
window.reedcrm.todoKanban.notifyRefusedMove = function ($column) {
  // A relaunch backlog only takes the relaunches the cron creates; any other refusal is a
  // relaunch leaving its backlog for a column other than done or not applicable
  var key = $column.data('code') ? 'move-refused-backlog-label' : 'move-refused-relaunch-label';

  window.reedcrm.todoKanban.notify($('.todo-board').data(key), 'warning');
};

/**
 * Make the columns of the board sortable and save the status a dropped card lands on.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.initSortable = function () {
  if (!$('.todo-board').data('editable') || !$('.todo-sortable').length) {
    return;
  }

  $('.todo-sortable').sortable({
    connectWith: '.todo-sortable',
    items: '> .todo-card',
    placeholder: 'todo-card-placeholder',
    tolerance: 'pointer',
    cursor: 'grabbing',
    cancel: '.todo-editable-label, .todo-inline-edit, .todo-editable-date, .todo-date-input, .todo-card-progress, .todo-progress-bar, .todo-initial-owner, .todo-owner-dropdown, .todo-owner-search, .todo-assigned-dropdown, .todo-assigned-search, .todo-user-option, .todo-add-assigned-btn, .todo-initial-wrapper, .todo-remove-assigned, .todo-load-more, .todo-card-ref, .todo-link-badge, .todo-links-btn, .todo-links-panel',
    // While a card is dragged, the columns that would keep it stand out and the others fade
    start: function (event, ui) {
      var $card = ui.item;
      var $from = $card.closest('.todo-column');

      $('.todo-column').not($from).each(function () {
        var allowed = window.reedcrm.todoKanban.canLand($card, $(this));
        $(this).toggleClass('todo-column-drop-allowed', allowed).toggleClass('todo-column-drop-refused', !allowed);
      });
    },
    stop: function () {
      $('.todo-column').removeClass('todo-column-drop-allowed todo-column-drop-refused');
    },
    receive: function (event, ui) {
      var $card    = ui.item;
      var $column  = $(this).closest('.todo-column');
      var minimum  = parseInt($column.data('percent-min'), 10);
      var maximum  = parseInt($column.data('percent-max'), 10);
      var previous = parseInt($card.data('percent'), 10);
      var percent  = previous;

      // A percentage already inside the range of the column is kept, otherwise the card
      // takes the lowest value of the column (0 for "to do", 100 for "done", -1 for "n/a")
      if (isNaN(percent) || percent < minimum || percent > maximum) {
        percent = minimum;
      }

      // A move the next reload would undo (see canLand): send the card back where it came
      // from, and say why
      if (!window.reedcrm.todoKanban.canLand($card, $column)) {
        ui.sender.sortable('cancel');
        window.reedcrm.todoKanban.notifyRefusedMove($column);
        return;
      }

      window.reedcrm.todoKanban.paintCard($card, percent);

      $column.find('.todo-empty').remove();
      $(this).append($(this).children('.todo-load-more'));

      var $source = ui.sender;
      if (!$source.children('.todo-card').length) {
        $source.prepend($('<div class="todo-empty"></div>').text($('.todo-board').data('empty-label') || ''));
      }

      window.reedcrm.todoKanban.updateCounts();
      window.reedcrm.todoKanban.savePercent($card, percent, previous);
    }
  });
};

/**
 * Go and get the next page of a column.
 *
 * Nothing but the first page reaches the browser on load: the rest stays on the server, so a
 * board carrying thousands of events costs no more to open than a small one.
 *
 * @param  {string}  columnKey Key of the column
 * @param  {boolean} replace   Empty the column first, for a change of sorting
 * @returns {void}
 */
window.reedcrm.todoKanban.loadMore = function (columnKey, replace) {
  var $column = $('.todo-column[data-column="' + columnKey + '"]');
  var $button = $column.find('.todo-load-more');
  var $body   = $column.find('.todo-column-body');

  if ($button.hasClass('todo-load-more-loading')) {
    return;
  }

  var offset    = replace ? 0 : (parseInt($body.attr('data-offset'), 10) || 0);
  var direction = $column.find('.todo-column-sort').attr('data-direction') === 'desc' ? 'desc' : 'asc';
  var sortKey   = $column.find('.todo-column-sort').attr('data-sort') === 'probability' ? 'probability' : 'date';
  var separator = window.saturne.toolbox.getQuerySeparator(document.URL);

  $button.addClass('todo-load-more-loading');

  $.ajax({
    url: document.URL + separator + $.param({
      action: 'loadColumn',
      column: columnKey,
      offset: offset,
      direction: direction,
      sort: sortKey,
      token: window.saturne.toolbox.getToken()
    }),
    type: 'POST',
    dataType: 'json',
    success: function (response) {
      $button.removeClass('todo-load-more-loading');
      if (!response || !response.success) {
        return;
      }

      if (replace) {
        // The links panel may have been opened on one of these cards meanwhile
        if ($body.find('#todoLinksPanel').length) {
          window.reedcrm.todoKanban.closeLinksPanel();
        }
        $body.children('.todo-card').remove();
      }
      $body.children('.todo-empty').remove();

      // An event just created sits on top of its column, wherever its page stands on the server
      $($.parseHTML(response.html || '')).filter('.todo-card').each(function () {
        $body.children('.todo-card[data-event-id="' + $(this).data('event-id') + '"]').remove();
      });

      if ($button.length) {
        $button.before(response.html);
      } else {
        $body.append(response.html);
      }

      if (!$body.children('.todo-card').length) {
        $body.prepend($('<div class="todo-empty"></div>').text($('.todo-board').data('empty-label') || ''));
      }

      $body.attr('data-offset', offset + (response.loaded || 0));
      window.reedcrm.todoKanban.syncLoadMore($column, response.remaining || 0);
      $column.find('.todo-column-count').text(response.total || 0);

      // Make the freshly injected cards draggable
      if ($('.todo-board').data('editable')) {
        $('.todo-sortable').sortable('refresh');
      }
    },
    error: function () {
      $button.removeClass('todo-load-more-loading');
    }
  });
};

/**
 * Put the "load more" of a column in line with what the column has left on the server: the
 * button is simply absent when there is nothing behind it, rather than hidden by a rule an
 * outdated stylesheet may not carry yet.
 *
 * @param  {jQuery} $column   Column to sync
 * @param  {number} remaining Events the column still has on the server
 * @returns {void}
 */
window.reedcrm.todoKanban.syncLoadMore = function ($column, remaining) {
  var $button = $column.find('.todo-load-more');

  if (!remaining) {
    $button.remove();
    return;
  }

  var label = String($('.todo-board').data('load-more-label') || '+ %s').replace('%s', remaining);

  if (!$button.length) {
    $button = $('<button type="button" class="todo-load-more"><i class="fas fa-chevron-down"></i> <span class="todo-load-more-text"></span></button>')
      .attr('data-column', $column.attr('data-column'));
    $column.find('.todo-column-body').append($button);
  }

  $button.removeClass('todo-load-more-loading').attr('data-remaining', remaining);
  $button.find('.todo-load-more-text').text(label);
};

/**
 * Turn the way a column is sorted, on a click on its title: the column stays sorted on what
 * its menu last picked, its date or the probability of its opportunities.
 *
 * @param  {Event} event Click event
 * @returns {void}
 */
window.reedcrm.todoKanban.toggleColumnSort = function (event) {
  event.preventDefault();
  event.stopPropagation();

  var $button = $(this);

  window.reedcrm.todoKanban.applyColumnSort(
    $button.attr('data-column'),
    $button.attr('data-direction') === 'asc' ? 'desc' : 'asc',
    $button.attr('data-sort')
  );
};

/**
 * Sort a column and put its title button in that state, whichever of the two entry points
 * asked for it: a click on the title or the column menu.
 *
 * @param  {string} columnKey Key of the column
 * @param  {string} direction 'asc' (oldest or least likely first) or 'desc' (newest or most likely first)
 * @param  {string} sortKey   'date' or 'probability'
 * @returns {void}
 */
window.reedcrm.todoKanban.applyColumnSort = function (columnKey, direction, sortKey) {
  var $button = $('.todo-column-sort[data-column="' + columnKey + '"]');

  sortKey = sortKey === 'probability' ? 'probability' : 'date';

  // The cards move under an open selector, close it first
  window.reedcrm.todoKanban.closeDropdowns();

  // The stylesheet reads the way and the key off the button to darken the matching arrow and
  // show the percent sign, its tooltip tells what a click on it sorts on
  $button.attr('data-direction', direction).attr('data-sort', sortKey).attr('title', $button.attr('data-title-' + sortKey) || '');

  window.reedcrm.todoKanban.sortColumn(columnKey);
};

/**
 * Ask the server for a column read the other way round.
 *
 * Only the first page of a column is in the browser, so sorting it here would only order
 * what happens to be loaded: the column is read again from its first page instead.
 *
 * @param  {string} columnKey Key of the column
 * @returns {void}
 */
window.reedcrm.todoKanban.sortColumn = function (columnKey) {
  window.reedcrm.todoKanban.loadMore(columnKey, true);
};

/**
 * Update the counters of the columns: the cards on screen plus the ones the column has left
 * on the server.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.updateCounts = function () {
  $('.todo-column').each(function () {
    var remaining = parseInt($(this).find('.todo-load-more').attr('data-remaining'), 10) || 0;
    $(this).find('.todo-column-count').text($(this).find('.todo-card').length + remaining);
  });
};

/**
 * Width and gap of the columns, kept in the browser of the user.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.initSettings = function () {
  var $button       = $('#todoSettingsBtn');
  var $popover      = $('#todoSettingsPopover');
  var $board        = $('.todo-board');
  var $widthSlider  = $('#todoColWidth');
  var $gapSlider    = $('#todoColGap');
  var $widthValue   = $('#todoColWidthVal');
  var $gapValue     = $('#todoColGapVal');

  if (!$button.length) {
    return;
  }

  var savedWidth = localStorage.getItem('todoColWidth');
  var savedGap   = localStorage.getItem('todoColGap');

  if (savedWidth) {
    $widthSlider.val(savedWidth);
    $widthValue.text(savedWidth + 'px');
    $('.todo-column').css({'min-width': savedWidth + 'px', 'max-width': savedWidth + 'px'});
  }
  if (savedGap) {
    $gapSlider.val(savedGap);
    $gapValue.text(savedGap + 'px');
    $board.css('gap', savedGap + 'px');
  }

  $button.on('click', function (event) {
    event.stopPropagation();
    $popover.toggleClass('open');
  });

  // Listened to on the way down: the cards and the column titles stop the click from
  // bubbling, a handler waiting for it on the way up would never see those
  window.reedcrm.todoKanban.onOutsideClick('.todo-settings-wrapper', function () {
    $popover.removeClass('open');
  });

  $widthSlider.on('input', function () {
    var value = $(this).val();
    $widthValue.text(value + 'px');
    $('.todo-column').css({'min-width': value + 'px', 'max-width': value + 'px'});
    localStorage.setItem('todoColWidth', value);
  });

  $gapSlider.on('input', function () {
    var value = $(this).val();
    $gapValue.text(value + 'px');
    $board.css('gap', value + 'px');
    localStorage.setItem('todoColGap', value);
  });
};

/**
 * Key of the column whose menu is open, empty when no menu is open.
 *
 * @type {string}
 */
window.reedcrm.todoKanban.openMenuColumn = '';

/**
 * Wire the column menu: the caret of a column header opens the popover-body of the saturne
 * lists, sorting and masking the column it was opened from.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.initColumnMenu = function () {
  var $popover = $('#todoColumnPopover');

  if (!$popover.length) {
    return;
  }

  // Positioned on document coordinates: it has to hang off the body, not off a column
  // of the horizontally scrolling board
  $('body').append($popover);

  window.reedcrm.todoKanban.applyColumnVisibility();

  $(document).on('click', '.todo-column-menu', function (event) {
    event.preventDefault();
    event.stopPropagation();
    window.reedcrm.todoKanban.toggleColumnMenu($(this));
  });

  $popover.on('click', '.action-sort-asc, .action-sort-desc, .action-sort-probability-asc, .action-sort-probability-desc', function (event) {
    event.preventDefault();
    event.stopPropagation();

    var columnKey = window.reedcrm.todoKanban.openMenuColumn;
    var $action   = $(this);
    var direction = ($action.hasClass('action-sort-asc') || $action.hasClass('action-sort-probability-asc')) ? 'asc' : 'desc';
    var sortKey   = ($action.hasClass('action-sort-probability-asc') || $action.hasClass('action-sort-probability-desc')) ? 'probability' : 'date';

    window.reedcrm.todoKanban.closeColumnMenu();
    window.reedcrm.todoKanban.applyColumnSort(columnKey, direction, sortKey);
  });

  $popover.on('click', '.action-hide', function (event) {
    event.preventDefault();
    event.stopPropagation();

    var columnKey = window.reedcrm.todoKanban.openMenuColumn;
    window.reedcrm.todoKanban.closeColumnMenu();
    window.reedcrm.todoKanban.setColumnVisible(columnKey, false);
  });

  window.reedcrm.todoKanban.onOutsideClick('#todoColumnPopover, .todo-column-menu', window.reedcrm.todoKanban.closeColumnMenu);

  $(document).on('change', '.todo-column-toggle', function () {
    window.reedcrm.todoKanban.setColumnVisible($(this).val(), $(this).is(':checked'));
  });

  // The menu hangs off the body: scrolling the board would leave it behind its caret
  $('.todo-board').on('scroll', window.reedcrm.todoKanban.closeColumnMenu);
};

/**
 * Open the menu under the caret it was clicked on, or close it when it already belongs to
 * that column.
 *
 * @param  {jQuery} $button Caret of the column header
 * @returns {void}
 */
window.reedcrm.todoKanban.toggleColumnMenu = function ($button) {
  var columnKey = $button.attr('data-column');

  if (window.reedcrm.todoKanban.openMenuColumn === columnKey) {
    window.reedcrm.todoKanban.closeColumnMenu();
    return;
  }

  var $popover = $('#todoColumnPopover');
  var offset   = $button.offset();

  // The caret stops the click from reaching the handler that closes them
  window.reedcrm.todoKanban.closeDropdowns();

  // Shown before it is measured, the menu of the last column would else be laid out past
  // the right edge of the window
  $popover.css({top: 0, left: 0, display: 'block'});

  var maxLeft = $(window).scrollLeft() + $(window).width() - $popover.outerWidth() - 8;

  $popover.css({
    top: (offset.top + $button.outerHeight() + 6) + 'px',
    left: Math.max(0, Math.min(offset.left, maxLeft)) + 'px'
  });

  window.reedcrm.todoKanban.openMenuColumn = columnKey;
};

/**
 * Close the column menu.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.closeColumnMenu = function () {
  $('#todoColumnPopover').hide();
  window.reedcrm.todoKanban.openMenuColumn = '';
};

/**
 * Show or hide a column and remember it, the settings popover being the only way back for
 * a column masked from its own menu.
 *
 * @param  {string}  columnKey Key of the column
 * @param  {boolean} visible   Whether the column stays on the board
 * @returns {void}
 */
window.reedcrm.todoKanban.setColumnVisible = function (columnKey, visible) {
  if (!columnKey) {
    return;
  }

  var hidden = window.reedcrm.todoKanban.getHiddenColumns();
  var index  = hidden.indexOf(columnKey);

  if (visible && index !== -1) {
    hidden.splice(index, 1);
  } else if (!visible && index === -1) {
    hidden.push(columnKey);
  }

  localStorage.setItem('todoHiddenColumns', JSON.stringify(hidden));
  window.reedcrm.todoKanban.applyColumnVisibility();
};

/**
 * Columns the user masked, as stored by setColumnVisible().
 *
 * @returns {Array} Keys of the masked columns
 */
window.reedcrm.todoKanban.getHiddenColumns = function () {
  var stored = [];

  try {
    stored = JSON.parse(localStorage.getItem('todoHiddenColumns')) || [];
  } catch (error) {
    stored = [];
  }

  return Array.isArray(stored) ? stored : [];
};

/**
 * Put the board and the checkboxes of the settings popover back in line with the masked
 * columns.
 *
 * @returns {void}
 */
window.reedcrm.todoKanban.applyColumnVisibility = function () {
  var hidden = window.reedcrm.todoKanban.getHiddenColumns();

  $('.todo-column').each(function () {
    var columnKey = $(this).attr('data-column');
    $(this).toggleClass('todo-column-hidden', hidden.indexOf(columnKey) !== -1);
  });

  $('.todo-column-toggle').each(function () {
    $(this).prop('checked', hidden.indexOf($(this).val()) === -1);
  });
};
