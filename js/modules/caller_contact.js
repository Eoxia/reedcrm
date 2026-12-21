/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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

'use strict';

/**
 * \file    js/modules/caller_contact.js
 * \ingroup reedcrm
 * \brief   Page adding the number of a caller to a contact (view/caller_contact.php): the contacts are found while the
 *          user types the name of the person or of the company, without reloading the page
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init callerContact JS
 *
 * @memberof ReedCRM_CallerContact
 *
 * @type {Object}
 */
window.reedcrm.callerContact = {};

/**
 * Timer of the search, and number of the last one asked: the answer to an older one is dropped
 */
window.reedcrm.callerContact.timer = null;
window.reedcrm.callerContact.seq   = 0;

/**
 * CallerContact init
 *
 * @memberof ReedCRM_CallerContact
 *
 * @return {void}
 */
window.reedcrm.callerContact.init = function() {
  $(document).on('input', '.reedcrm-caller-contact-search input[name="term"]', window.reedcrm.callerContact.search);
};

/**
 * Show the contacts found for the words typed
 *
 * @memberof ReedCRM_CallerContact
 *
 * @return {void}
 */
window.reedcrm.callerContact.search = function() {
  const $form    = $(this).closest('form');
  const $matches = $('.reedcrm-caller-contact-matches');
  const term     = $.trim($(this).val());
  const seq      = ++window.reedcrm.callerContact.seq;

  clearTimeout(window.reedcrm.callerContact.timer);
  if (term.length < 2) {
    $matches.empty();
    return;
  }

  window.reedcrm.callerContact.timer = setTimeout(function() {
    $matches.addClass('opacitymedium');
    const query = $form.serialize();
    $.get($form.attr('data-search-url'), query).done(function(html) {
      if (seq === window.reedcrm.callerContact.seq) {
        $matches.html(html);
        // Back from the card of a contact or of a third party, the page shows the same search again
        window.history.replaceState(null, '', $form.attr('action') + '?' + query);
      }
    }).always(function() {
      if (seq === window.reedcrm.callerContact.seq) {
        $matches.removeClass('opacitymedium');
      }
    });
  }, 250);
};
