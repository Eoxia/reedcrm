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
 * \file    js/modules/thirdparty_quick_create.js
 * \ingroup reedcrm
 * \brief   Third party of an opportunity created from its banner (#634) : the "+" next to "Assign a third party" opens a
 *          modal prefilled with the contact of the opportunity, the third party is created and linked in the background
 *          (ajax/project_thirdparty_quick_create.php), then shown in the banner the way a third party picked there is.
 *          The modal and its settings come from core/tpl/reedcrm_thirdparty_quick_create_modal.tpl.php.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init thirdpartyQuickCreate JS
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Object}
 */
window.reedcrm.thirdpartyQuickCreate = window.reedcrm.thirdpartyQuickCreate || {};

/**
 * Whether the last press inside the modal started on its backdrop
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Boolean}
 */
window.reedcrm.thirdpartyQuickCreate.pressedOnBackdrop = false;

/**
 * Init
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.thirdpartyQuickCreate.init = function () {
  window.reedcrm.thirdpartyQuickCreate.event();
};

/**
 * Block of settings printed with the modal : URL of the creation, token, opportunity, translations
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {jQuery} The block, empty on a page without the modal
 */
window.reedcrm.thirdpartyQuickCreate.config = function () {
  return $('#reedcrm-thirdparty-quick-create-config');
};

/**
 * Button opening the modal, put by the banner next to its "Assign a third party" placeholder. None when the modal is
 * missing : the opportunity already has a third party, or the user may not create one
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {jQuery|null} The button, null without the modal
 */
window.reedcrm.thirdpartyQuickCreate.openButton = function () {
  const $config = window.reedcrm.thirdpartyQuickCreate.config();
  if (!$config.length) {
    return null;
  }

  return $('<a href="#" class="reedcrm-thirdparty-quick-create-open"><i class="fas fa-plus-circle"></i></a>')
    .attr('title', $config.attr('data-trans-open'));
};

/**
 * Event bindings, on the document. Namespaced and unbound first, the bundle being loaded twice on the project card
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.thirdpartyQuickCreate.event = function () {
  $(document).off('.reedcrmThirdpartyQuickCreate');

  $(document).on('click.reedcrmThirdpartyQuickCreate', '.reedcrm-thirdparty-quick-create-open', function (event) {
    event.preventDefault();
    event.stopPropagation();
    window.reedcrm.thirdpartyQuickCreate.open();
  });

  $(document).on('click.reedcrmThirdpartyQuickCreate', '#reedcrm-thirdparty-quick-create-modal .modal-close, .reedcrm-thirdparty-quick-create-cancel', function () {
    window.reedcrm.thirdpartyQuickCreate.close();
  });

  // The backdrop closes the modal only when the press started on it too : a text selected in the modal and released
  // outside of it sends its click to the backdrop
  $(document).on('mousedown.reedcrmThirdpartyQuickCreate', '#reedcrm-thirdparty-quick-create-modal', function (event) {
    window.reedcrm.thirdpartyQuickCreate.pressedOnBackdrop = $(event.target).is('#reedcrm-thirdparty-quick-create-modal');
  });

  $(document).on('click.reedcrmThirdpartyQuickCreate', '#reedcrm-thirdparty-quick-create-modal', function (event) {
    if ($(event.target).is('#reedcrm-thirdparty-quick-create-modal') && window.reedcrm.thirdpartyQuickCreate.pressedOnBackdrop) {
      window.reedcrm.thirdpartyQuickCreate.close();
    }
  });

  $(document).on('click.reedcrmThirdpartyQuickCreate', '.reedcrm-thirdparty-quick-create-confirm', function () {
    window.reedcrm.thirdpartyQuickCreate.submit($(this));
  });

  // Enter creates from any field, Escape gives up, as in the other editors of the banner
  $(document).on('keydown.reedcrmThirdpartyQuickCreate', '#reedcrm-thirdparty-quick-create-modal input', function (event) {
    if (event.which === 13) {
      event.preventDefault();
      window.reedcrm.thirdpartyQuickCreate.submit($('.reedcrm-thirdparty-quick-create-confirm'));
    } else if (event.which === 27) {
      event.preventDefault();
      window.reedcrm.thirdpartyQuickCreate.close();
    }
  });

  $(document).on('input.reedcrmThirdpartyQuickCreate', '#reedcrm-thirdparty-quick-create-name', function () {
    $(this).removeClass('reedcrm-thirdparty-quick-create-invalid');
  });
};

/**
 * Value of a contact field of the banner, as it stands : it may have been edited in place since the page was loaded
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} field Field of the contact : lastname, firstname, phone, email or website
 * @return {String}       Its value, empty when none
 */
window.reedcrm.thirdpartyQuickCreate.contactValue = function (field) {
  const value = $('.reedcrm-header-contact-master .inline-edit-contact[data-field="' + field + '"]').data('val');

  return value ? String(value).trim() : '';
};

/**
 * Open the modal, prefilled with the contact of the opportunity : a third party named after the person, which a company
 * name typed over replaces at once
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.thirdpartyQuickCreate.open = function () {
  const contactValue = window.reedcrm.thirdpartyQuickCreate.contactValue;
  const $modal       = $('#reedcrm-thirdparty-quick-create-modal');
  const $name        = $('#reedcrm-thirdparty-quick-create-name');

  $name.val([contactValue('firstname'), contactValue('lastname')].filter(Boolean).join(' '))
    .removeClass('reedcrm-thirdparty-quick-create-invalid');
  $('#reedcrm-thirdparty-quick-create-phone').val(contactValue('phone'));
  $('#reedcrm-thirdparty-quick-create-email').val(contactValue('email'));
  $('#reedcrm-thirdparty-quick-create-url').val(contactValue('website'));
  window.reedcrm.thirdpartyQuickCreate.showError('');

  $modal.addClass('modal-active');
  $name.trigger('focus').trigger('select');
};

/**
 * Close the modal
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.thirdpartyQuickCreate.close = function () {
  $('#reedcrm-thirdparty-quick-create-modal').removeClass('modal-active');
};

/**
 * Show an error in the modal, which stays open for the details to be fixed
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} message Message, empty to hide the previous one
 * @return {void}
 */
window.reedcrm.thirdpartyQuickCreate.showError = function (message) {
  $('.reedcrm-thirdparty-quick-create-error').text(message).prop('hidden', message === '');
};

/**
 * Post the creation, then show the new third party in the banner
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $button Confirmation button, busy while the creation runs
 * @return {void}
 */
window.reedcrm.thirdpartyQuickCreate.submit = function ($button) {
  const $config = window.reedcrm.thirdpartyQuickCreate.config();
  const $name   = $('#reedcrm-thirdparty-quick-create-name');
  if ($button.hasClass('button-disable')) {
    return;
  }

  if ($name.val().trim() === '') {
    $name.addClass('reedcrm-thirdparty-quick-create-invalid').trigger('focus');
    return;
  }

  const restore = function () {
    $button.removeClass('button-disable').removeAttr('aria-busy');
  };
  $button.addClass('button-disable').attr('aria-busy', 'true');
  window.reedcrm.thirdpartyQuickCreate.showError('');

  $.ajax({
    url: $config.attr('data-url'),
    method: 'POST',
    dataType: 'json',
    data: {
      token: $config.attr('data-token'),
      projectid: $config.attr('data-project-id'),
      name: $name.val().trim(),
      client: $('#reedcrm-thirdparty-quick-create-client').val(),
      phone: $('#reedcrm-thirdparty-quick-create-phone').val().trim(),
      email: $('#reedcrm-thirdparty-quick-create-email').val().trim(),
      url: $('#reedcrm-thirdparty-quick-create-url').val().trim()
    }
  }).done(function (response) {
    response = response || {};
    restore();
    if (!response.success) {
      window.reedcrm.thirdpartyQuickCreate.showError(response.error || $config.attr('data-trans-error'));
      return;
    }

    window.reedcrm.thirdpartyQuickCreate.close();
    window.reedcrm.thirdpartyQuickCreate.showInBanner(response);
    if (typeof $.jnotify === 'function' && response.message) {
      $.jnotify(response.message, 'ok');
    }
  }).fail(function () {
    restore();
    window.reedcrm.thirdpartyQuickCreate.showError($config.attr('data-trans-error'));
  });
};

/**
 * Show the new third party in the banner the way a third party picked there is, without the "+" any more
 *
 * @memberof ReedCRM_ThirdpartyQuickCreate
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Object} response Answer of the creation : new_company_url holds the link of the third party
 * @return {void}
 */
window.reedcrm.thirdpartyQuickCreate.showInBanner = function (response) {
  const $badge   = $('.reedcrm-header-company-wrapper .inline-edit-company-badge').first();
  const $nativeA = $('<div>').html(response.new_company_url || '').find('a').first();

  $('.reedcrm-thirdparty-quick-create-open').remove();
  if (!$badge.length || !$nativeA.length || !window.saturne || !window.saturne.contact_inline) {
    window.location.reload();
    return;
  }

  window.saturne.contact_inline.showCompany($badge, $nativeA);
};
