/* Copyright (C) 2025-2026 EVARISK <technique@evarisk.com>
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
 * \file    js/modules/call_notifications.js
 * \ingroup reedcrm
 * \brief   Call window: asks for the incoming calls of the user, and shows them in a Dolibarr notification
 */

// The footer loads this file alone on the pages of the other modules
if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init call notifications JS
 *
 * On a page of ReedCRM the file comes twice, in reedcrm.min.js then alone from the footer: the second copy keeps the
 * object of the first one, and with it the state of the checks already started.
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   1.0.0
 * @version 23.5.0
 *
 * @type {Object}
 */
window.reedcrm.callnotifications = window.reedcrm.callnotifications || { started: false, checking: false };

/**
 * Call notifications init
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   1.0.0
 * @version 23.5.0
 *
 * @returns {void}
 */
window.reedcrm.callnotifications.init = function() {
  // Called by each copy of the file and by load_list_script() of reedcrm.js, but the checks start once
  if (window.reedcrm.callnotifications.started) {
    return;
  }

  // Without its settings the window is disabled. A call shown nowhere would be lost: no check without notifications
  if (!window.reedcrm.callnotifications.config('check-url') || typeof $.jnotify !== 'function') {
    return;
  }

  window.reedcrm.callnotifications.started = true;
  window.reedcrm.callnotifications.event();
  window.reedcrm.callnotifications.check();
  setInterval(window.reedcrm.callnotifications.check, parseInt(window.reedcrm.callnotifications.config('frequency'), 10) * 1000);
};

/**
 * Call notifications event
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   23.5.0
 * @version 23.5.0
 *
 * @returns {void}
 */
window.reedcrm.callnotifications.event = function() {
  $(document).on('visibilitychange', window.reedcrm.callnotifications.check);
};

/**
 * Get a setting of the call window, see reedcrm_call_window.tpl.php
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   1.0.0
 * @version 23.5.0
 *
 * @param   {string} name Name of the setting
 * @returns {string}      Value, empty when the window is disabled
 */
window.reedcrm.callnotifications.config = function(name) {
  return $('#reedcrm-call-config').attr('data-' + name) || '';
};

/**
 * Tell whether the cards are opened in a new tab
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   23.5.0
 * @version 23.5.0
 *
 * @returns {boolean}
 */
window.reedcrm.callnotifications.isNewTab = function() {
  return window.reedcrm.callnotifications.config('open-new-tab') === '1';
};

/**
 * Tell whether the card of a caller is opened without waiting for a click
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   23.5.0
 * @version 23.5.0
 *
 * @returns {boolean}
 */
window.reedcrm.callnotifications.isAutoOpen = function() {
  return window.reedcrm.callnotifications.config('auto-open') === '1';
};

/**
 * Ask for the new calls of the user
 *
 * A call is given once, to the first page asking for it: a tab nobody looks at leaves it to the one in use, unless it
 * opens the card by itself in a new tab, which comes to the front.
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   1.0.0
 * @version 23.5.0
 *
 * @returns {void}
 */
window.reedcrm.callnotifications.check = function() {
  let isSeen = !document.hidden || (window.reedcrm.callnotifications.isAutoOpen() && window.reedcrm.callnotifications.isNewTab());
  if (!isSeen || window.reedcrm.callnotifications.checking) {
    return;
  }

  window.reedcrm.callnotifications.checking = true;

  $.ajax({
    url: window.reedcrm.callnotifications.config('check-url'),
    dataType: 'json',
    global: false,
    success: function(calls) {
      $.each(calls, function(index, call) {
        window.reedcrm.callnotifications.show(call);
      });

      // Back after several calls, only the card of the latest one is opened
      if (calls.length > 0 && window.reedcrm.callnotifications.isAutoOpen()) {
        window.open(calls[0].url, window.reedcrm.callnotifications.isNewTab() ? '_blank' : '_self');
      }
    },
    complete: function() {
      window.reedcrm.callnotifications.checking = false;
    }
  });
};

/**
 * Show a call, until the user closes the notification
 *
 * @memberof ReedCRM_CallNotifications
 *
 * @since   1.0.0
 * @version 23.5.0
 *
 * @param   {Object} call Call given by check_call_events.php
 * @returns {void}
 */
window.reedcrm.callnotifications.show = function(call) {
  let config = window.reedcrm.callnotifications.config;
  let $body  = $('<div>');

  // The values come from the telephone network and from the cards: always written as text, never as HTML
  let addLine = function(label, value) {
    if (value) {
      $body.append($('<div>').text(label + ' : ' + value));
    }
  };

  $body.append($('<div>').append($('<strong>').text(config('trans-incoming-call')), document.createTextNode(' : ' + call.name)));
  addLine(config('trans-caller'), call.caller);
  addLine(config('trans-date'), call.date);
  addLine(config('trans-phone'), call.phone);
  addLine(config('trans-email'), call.email);

  $('<a class="button" rel="noopener">')
    .attr('href', call.url)
    .attr('target', window.reedcrm.callnotifications.isNewTab() ? '_blank' : '_self')
    .text(config(call.isKnown ? 'trans-view' : 'trans-create'))
    .appendTo($body);

  $.jnotify($body.html(), 'success', true);
};

$(document).ready(window.reedcrm.callnotifications.init);
