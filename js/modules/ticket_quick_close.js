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
 * \brief   Quick closing of a ticket from the ticket list (#1287), the way a to-do event is closed from its status : the
 *          status badge of an open ticket opens a modal (solved or abandoned, contacts told or not), the closing is posted
 *          in the background (ajax/ticket_quick_close.php), then the list is fetched again and swapped in place. The page
 *          does not change and the ticket card is never opened.
 *          The modal and its settings come from core/tpl/reedcrm_ticket_quick_close_modal.tpl.php.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init ticketQuickClose JS
 *
 * The object is kept when it already exists : the file is both bundled in reedcrm.min.js and loaded on its own by the
 * template on the ticket list, which the bundle never reaches, so it can run twice.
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
 * ID of the ticket being closed, set when the modal opens
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Number}
 */
window.reedcrm.ticketQuickClose.currentTicketId = 0;

/**
 * Whether the last press inside the modal started on its backdrop
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Boolean}
 */
window.reedcrm.ticketQuickClose.pressedOnBackdrop = false;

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
  window.reedcrm.ticketQuickClose.decorate();
  window.reedcrm.ticketQuickClose.event();
};

/**
 * Block of settings printed with the modal : URL of the closing, token, open tickets of the list, translations
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {jQuery} The block, empty on a page without the modal
 */
window.reedcrm.ticketQuickClose.config = function () {
  return $('#reedcrm-ticket-quick-close-config');
};

/**
 * Turn the status badge of every open ticket of the list into a trigger of the modal. The server lists these tickets :
 * a closed ticket, or one the user may not close, keeps a plain badge.
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.ticketQuickClose.decorate = function () {
  const $config = window.reedcrm.ticketQuickClose.config();
  if (!$config.length) {
    return;
  }

  const tickets = $config.data('tickets') || {};
  Object.keys(tickets).forEach(function (ticketId) {
    const $badge = $('#searchFormList tr[data-rowid="' + ticketId + '"]').find('span.badge-status').first();
    if (!$badge.length || $badge.hasClass('reedcrm-ticket-quick-close-trigger')) {
      return;
    }

    $badge.addClass('reedcrm-ticket-quick-close-trigger')
      .attr('data-ticket-id', ticketId)
      .attr('title', $config.data('trans-tooltip'))
      .append('<i class="fas fa-check-circle reedcrm-quick-close-icon"></i>');
  });
};

/**
 * Event bindings, on the document : the list is replaced after each closing. Namespaced and unbound first, the module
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

  $(document).on('click.reedcrmTicketQuickClose', '.reedcrm-ticket-quick-close-trigger', function (event) {
    // The badge sits in a row whose links lead to the card : the click stays on the badge
    event.preventDefault();
    event.stopPropagation();
    window.reedcrm.ticketQuickClose.open(parseInt($(this).attr('data-ticket-id'), 10));
  });

  $(document).on('click.reedcrmTicketQuickClose', '#reedcrm-ticket-quick-close-modal .modal-close, .reedcrm-ticket-quick-close-cancel', function () {
    window.reedcrm.ticketQuickClose.close();
  });

  // The backdrop closes the modal only when the press started on it too : a text selected in the modal and released
  // outside of it sends its click to the backdrop
  $(document).on('mousedown.reedcrmTicketQuickClose', '#reedcrm-ticket-quick-close-modal', function (event) {
    window.reedcrm.ticketQuickClose.pressedOnBackdrop = $(event.target).is('#reedcrm-ticket-quick-close-modal');
  });

  $(document).on('click.reedcrmTicketQuickClose', '#reedcrm-ticket-quick-close-modal', function (event) {
    if ($(event.target).is('#reedcrm-ticket-quick-close-modal') && window.reedcrm.ticketQuickClose.pressedOnBackdrop) {
      window.reedcrm.ticketQuickClose.close();
    }
  });

  $(document).on('click.reedcrmTicketQuickClose', '.reedcrm-ticket-quick-close-confirm', function () {
    window.reedcrm.ticketQuickClose.submit($(this));
  });
};

/**
 * Open the modal for one ticket : solved and the contacts told as the ticket setup proposes it, by default
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Number} ticketId Ticket to close
 * @return {void}
 */
window.reedcrm.ticketQuickClose.open = function (ticketId) {
  const $modal  = $('#reedcrm-ticket-quick-close-modal');
  const tickets = window.reedcrm.ticketQuickClose.config().data('tickets') || {};
  const ticket  = tickets[ticketId] || { ref: '', subject: '' };
  const $notify = $('#reedcrm-ticket-quick-close-notify');

  window.reedcrm.ticketQuickClose.currentTicketId = ticketId;

  $modal.find('.reedcrm-ticket-quick-close-ref').text(ticket.ref);
  $modal.find('.reedcrm-ticket-quick-close-subject').text(ticket.subject);
  $modal.find('input[name="reedcrm-ticket-quick-close-abandon"][value="0"]').prop('checked', true);
  $notify.prop('checked', parseInt($notify.attr('data-default'), 10) === 1);

  $modal.addClass('modal-active');
};

/**
 * Close the modal
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.ticketQuickClose.close = function () {
  $('#reedcrm-ticket-quick-close-modal').removeClass('modal-active');
  window.reedcrm.ticketQuickClose.currentTicketId = 0;
};

/**
 * Post the closing, then refresh the list
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $button Confirmation button, busy while the closing runs
 * @return {void}
 */
window.reedcrm.ticketQuickClose.submit = function ($button) {
  const $config  = window.reedcrm.ticketQuickClose.config();
  const ticketId = window.reedcrm.ticketQuickClose.currentTicketId;
  if (!ticketId || $button.hasClass('button-disable')) {
    return;
  }

  const restore = function () {
    $button.removeClass('button-disable').removeAttr('aria-busy');
  };
  $button.addClass('button-disable').attr('aria-busy', 'true');

  $.ajax({
    url: $config.data('url'),
    method: 'POST',
    dataType: 'json',
    data: {
      token: $config.data('token'),
      id: ticketId,
      abandon: $('input[name="reedcrm-ticket-quick-close-abandon"]:checked').val() === '1' ? 1 : 0,
      notify: $('#reedcrm-ticket-quick-close-notify').prop('checked') ? 1 : 0
    }
  }).done(function (response) {
    response = response || {};
    window.reedcrm.ticketQuickClose.close();
    if (response.success) {
      window.reedcrm.ticketQuickClose.notify(response.message, 'ok');
    } else {
      window.reedcrm.ticketQuickClose.notify(response.error || $config.data('trans-error'), 'error');
    }
    // Refreshed even when nothing was closed : a ticket closed meanwhile elsewhere leaves the list too
    window.reedcrm.ticketQuickClose.refresh().always(restore);
  }).fail(function (jqXHR) {
    window.reedcrm.ticketQuickClose.notify($config.data('trans-error'), 'error');
    // The server answered but its answer cannot be read : the closing may be done, the refreshed list tells
    if (jqXHR.status === 200) {
      window.reedcrm.ticketQuickClose.close();
      window.reedcrm.ticketQuickClose.refresh().always(restore);
    } else {
      restore();
    }
  });
};

/**
 * Fetch the list again and swap it in place : statuses, counter and filters follow the closing. The list posts its
 * filters, so its form is sent again as it stands, without any mass action. The settings of the modal are taken from
 * the new page too, they list the open tickets now shown.
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {Promise} Settled once the list is swapped
 */
window.reedcrm.ticketQuickClose.refresh = function () {
  const $form = $('#searchFormList');
  if (!$form.length) {
    return $.Deferred().resolve().promise();
  }

  const fields = $form.serializeArray().filter(function (field) {
    return ['massaction', 'confirmmassaction', 'toselect[]'].indexOf(field.name) === -1;
  });

  return $.post($form.attr('action') || window.location.href, $.param(fields)).done(function (html) {
    // Parsed apart from the page : the scripts of the new list only run once it is in the page
    const $page  = $('<div>').append($.parseHTML(html, document, true));
    const $fresh = $page.find('#searchFormList').first();
    if (!$fresh.length) {
      window.location.reload();
      return;
    }

    const $freshConfig = $page.find('#reedcrm-ticket-quick-close-config').first();
    const tickets      = $freshConfig.length ? $freshConfig.attr('data-tickets') : '{}';
    window.reedcrm.ticketQuickClose.config().attr('data-tickets', tickets).removeData('tickets');

    $form.replaceWith($fresh);
    window.reedcrm.ticketQuickClose.decorate();
    window.reedcrm.ticketQuickClose.tooltips($fresh);
  }).fail(function () {
    // The closing is done, only the display is late : the page is loaded again as it stands
    window.location.reload();
  });
};

/**
 * Tooltips of the new list, which Dolibarr only wires once the page is loaded
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $fresh New list
 * @return {void}
 */
window.reedcrm.ticketQuickClose.tooltips = function ($fresh) {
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
 * Notification of Dolibarr : the success fades away, an error stays until closed
 *
 * @memberof ReedCRM_TicketQuickClose
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} message Message, plain text
 * @param  {String} type    ok or error
 * @return {void}
 */
window.reedcrm.ticketQuickClose.notify = function (message, type) {
  if (!message) {
    return;
  }
  if (typeof $.jnotify !== 'function') {
    if (type !== 'ok') {
      window.alert(message);
    }
    return;
  }

  // jnotify writes HTML : the message is escaped
  const html = $('<div>').text(message).html();
  if (type === 'ok') {
    $.jnotify(html, 3000, false);
  } else {
    $.jnotify(html, 'error', true);
  }
};

// Auto-initialize on document ready, for the ticket list where the file is loaded alone
jQuery(document).ready(function () {
  window.reedcrm.ticketQuickClose.init();
});
