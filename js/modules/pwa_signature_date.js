/* Copyright (C) 2026 EVARISK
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
 * \file    js/modules/pwa_signature_date.js
 * \ingroup reedcrm
 * \brief   Expected signature date of an opportunity of the App (reedcrm_pwa_signature_date.tpl.php), saved as soon as it
 *          is picked.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

window.reedcrm.pwaSignatureDate = {};

/**
 * Init
 *
 * @returns {void}
 */
window.reedcrm.pwaSignatureDate.init = function () {
  $('.pwa-signature-date__input').each(function () {
    $(this).data('saved', this.value);
  });
  $(document).on('change', '.pwa-signature-date__input', window.reedcrm.pwaSignatureDate.wait);
  $(document).on('blur', '.pwa-signature-date__input', window.reedcrm.pwaSignatureDate.save);
};

/**
 * Leave the time to type the whole date: with a keyboard, the field changes at each digit of the year.
 *
 * @returns {void}
 */
window.reedcrm.pwaSignatureDate.wait = function () {
  var input = this;
  clearTimeout($(input).data('timer'));
  $(input).data('timer', setTimeout(function () {
    window.reedcrm.pwaSignatureDate.save.call(input);
  }, 700));
};

/**
 * Save the date picked, empty to clear it. The previous one comes back when it is refused.
 *
 * @returns {void}
 */
window.reedcrm.pwaSignatureDate.save = function () {
  var input  = this;
  var $input = $(input);
  var value  = input.value;
  var saved  = $input.data('saved') || '';

  clearTimeout($input.data('timer'));
  // Date half typed: neither a date nor a field emptied
  if (value === saved || input.validity.badInput || (value !== '' && value < '1900-01-01')) {
    return;
  }

  $input.data('saved', value);
  var fail = function (message) {
    input.value = saved;
    $input.data('saved', saved);
    if (message) {
      $.jnotify(message, 'error', true);
    }
  };

  $.ajax({
    url: window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateoppdates'),
    type: 'POST',
    dataType: 'json',
    data: {
      token: $input.data('token'),
      projectid: $input.data('project-id'),
      date_end: value
    },
    success: function (response) {
      if (!response || !response.success) {
        fail(response && response.error);
        return;
      }
      $input.closest('.pwa-signature-date').addClass('is-saved');
      setTimeout(function () {
        $input.closest('.pwa-signature-date').removeClass('is-saved');
      }, 1500);
    },
    error: function () {
      fail($input.attr('data-error'));
    }
  });
};
