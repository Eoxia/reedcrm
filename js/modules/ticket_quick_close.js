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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

"use strict";

/**
 * \file    js/modules/ticket_quick_close.js
 * \ingroup reedcrm
 * \brief   Quick closing of tickets from the lists (#1287). The "Close" button of a line, or the closing of the selection,
 *          posts the closing in the background (ajax/ticket_quick_close.php) ; the list is then fetched again and swapped in
 *          place, with its counters and its filters : the page does not change and the ticket card is never opened.
 *          The settings come from the block printed by core/tpl/reedcrm_ticket_quick_close.tpl.php.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init ticketQuickClose JS
 *
 * The object is kept when it already exists : the file is both bundled in reedcrm.min.js and loaded on its own on the
 * native ticket list, which the bundle never reaches, so it can run twice.
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Object}
 */
window.reedcrm.ticketQuickClose = window.reedcrm.ticketQuickClose || {};

/**
 * Init
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.ticketQuickClose.init = function () {
  window.reedcrm.ticketQuickClose.event();
};

/**
 * Event bindings, on the document : the lines are replaced at each refresh. Namespaced and unbound first, the module
 * being initialised twice when both the bundle and the file alone are on the page.
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.ticketQuickClose.event = function () {
  $(document).off('.reedcrmTicketQuickClose');
  $(document).on('click.reedcrmTicketQuickClose', '.reedcrm-ticket-quick-close', window.reedcrm.ticketQuickClose.closeOne);
  $(document).on('click.reedcrmTicketQuickClose', '.reedcrm-ticket-mass-close', window.reedcrm.ticketQuickClose.closeSelection);
  $(document).on('change.reedcrmTicketQuickClose', '.reedcrm-ticket-check-all', window.reedcrm.ticketQuickClose.checkAll);
};

/**
 * Block of settings of the page : URL of the closing, token, part of the page to refresh, translations
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {jQuery} The block, empty when the page offers no quick closing
 */
window.reedcrm.ticketQuickClose.config = function () {
  return $('#reedcrm-ticket-quick-close-config');
};

/**
 * Close the ticket of the line
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Event} event Click
 * @return {void}
 */
window.reedcrm.ticketQuickClose.closeOne = function (event) {
  // Without its settings the script stays out of the way : the link opens the closing of the ticket card
  if (!window.reedcrm.ticketQuickClose.config().length) {
    return;
  }
  event.preventDefault();

  window.reedcrm.ticketQuickClose.close([parseInt($(this).data('ticket-id'), 10)], $(this));
};

/**
 * Close the tickets checked in the list : only the open ones carry data-closable, a closed ticket is checked for billing
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Event} event Click
 * @return {void}
 */
window.reedcrm.ticketQuickClose.closeSelection = function (event) {
  event.preventDefault();

  const $config = window.reedcrm.ticketQuickClose.config();
  const $button = $(this);
  const ids     = $button.closest('form').find('input[name="toselect[]"][data-closable="1"]:checked').map(function () {
    return parseInt(this.value, 10);
  }).get();

  if (!ids.length) {
    window.reedcrm.ticketQuickClose.notify([$config.data('trans-none-selected')], 'warning');
    return;
  }
  if (!window.confirm(String($config.data('trans-confirm-many')).replace('%s', ids.length))) {
    return;
  }

  window.reedcrm.ticketQuickClose.close(ids, $button);
};

/**
 * Check or uncheck every line of the list
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.ticketQuickClose.checkAll = function () {
  $(this).closest('form').find('input[name="toselect[]"]').prop('checked', $(this).prop('checked'));
};

/**
 * Post the closing, then refresh the list
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Number[]} ids      Tickets to close
 * @param  {jQuery}   $trigger Button clicked, busy while the closing runs
 * @return {void}
 */
window.reedcrm.ticketQuickClose.close = function (ids, $trigger) {
  const $config = window.reedcrm.ticketQuickClose.config();
  if ($trigger.hasClass('reedcrm-busy')) {
    return;
  }

  const $icon     = $trigger.find('i.fas').first();
  const iconClass = $icon.attr('class');
  const restore   = function () {
    $trigger.removeClass('reedcrm-busy').removeAttr('aria-busy');
    $icon.attr('class', iconClass);
  };

  $trigger.addClass('reedcrm-busy').attr('aria-busy', 'true');
  $icon.attr('class', 'fas fa-spinner fa-spin paddingright');

  $.ajax({
    url: $config.data('url'),
    method: 'POST',
    dataType: 'json',
    data: {
      token: $config.data('token'),
      ids: ids
    }
  }).done(function (response) {
    response = response || {};
    if (response.errors && response.errors.length) {
      window.reedcrm.ticketQuickClose.notify(response.errors, 'error');
    }
    if (response.success) {
      window.reedcrm.ticketQuickClose.notify([response.message], 'ok');
    }
    // Refreshed even when nothing was closed : a ticket closed meanwhile elsewhere leaves the list too
    window.reedcrm.ticketQuickClose.refresh().always(restore);
  }).fail(function (jqXHR) {
    window.reedcrm.ticketQuickClose.notify([$config.data('trans-error')], 'error');
    // The server answered but its answer cannot be read : the closing may be done, the refreshed list tells
    if (jqXHR.status === 200) {
      window.reedcrm.ticketQuickClose.refresh().always(restore);
    } else {
      restore();
    }
  });
};

/**
 * Fetch the list again and swap it in place : statuses, counters, sections and filters follow the closing.
 * The native list posts its filters, its form is sent again as it stands, without any mass action ; the other lists
 * carry their filters in the URL of the page.
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {Promise} Settled once the list is swapped
 */
window.reedcrm.ticketQuickClose.refresh = function () {
  const $config  = window.reedcrm.ticketQuickClose.config();
  const selector = $config.data('refresh');
  const $current = selector ? $(selector).first() : $();

  if (!$current.length) {
    return $.Deferred().resolve().promise();
  }

  let request;
  if ($config.data('refresh-form') && $current.is('form')) {
    const fields = $current.serializeArray().filter(function (field) {
      return ['massaction', 'confirmmassaction', 'toselect[]'].indexOf(field.name) === -1;
    });
    request = $.post($current.attr('action') || window.location.href, $.param(fields));
  } else {
    request = $.get(window.location.href);
  }

  return request.done(function (html) {
    // Parsed apart from the page : the scripts of the new list only run once it is in the page
    const $page  = $('<div>').append($.parseHTML(html, document, true));
    const $fresh = $page.find(selector).first();
    if (!$fresh.length) {
      window.location.reload();
      return;
    }
    $current.replaceWith($fresh);
    window.reedcrm.ticketQuickClose.afterRefresh($fresh);
  }).fail(function () {
    // The closing is done, only the display is late : the page is loaded again as it stands
    window.location.reload();
  });
};

/**
 * What Dolibarr wires on the page once loaded and that the new list lacks : the tooltips
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $fresh New list
 * @return {void}
 */
window.reedcrm.ticketQuickClose.afterRefresh = function ($fresh) {
  if (typeof $.fn.tooltip !== 'function') {
    return;
  }
  $fresh.find('.classfortooltip').tooltip({
    tooltipClass: 'mytooltip',
    show: { collision: 'flipfit', effect: 'toggle', delay: 50, duration: 20 },
    hide: { delay: 250, duration: 20 },
    content: function () {
      return $(this).prop('title');
    }
  });
};

/**
 * Notification of Dolibarr : the success fades away, a warning or an error stays until closed
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String[]} messages Messages, plain text
 * @param  {String}   type     ok, warning or error
 * @return {void}
 */
window.reedcrm.ticketQuickClose.notify = function (messages, type) {
  const text = messages.filter(Boolean);
  if (!text.length) {
    return;
  }
  if (typeof $.jnotify !== 'function') {
    if (type !== 'ok') {
      window.alert(text.join('\n'));
    }
    return;
  }

  // jnotify writes HTML : each message is escaped, then the lines are joined
  const html = text.map(function (message) {
    return $('<div>').text(message).html();
  }).join('<br>');
  if (type === 'ok') {
    $.jnotify(html, 3000, false);
  } else {
    $.jnotify(html, type, true);
  }
};

// Auto-initialize on document ready, for the native list where the file is loaded alone
jQuery(document).ready(function () {
  window.reedcrm.ticketQuickClose.init();
});
