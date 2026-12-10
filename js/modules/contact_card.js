/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    js/modules/contact_card.js
 * \ingroup reedcrm
 * \brief   Business card of the opportunity list (Coordonnées column): Email, Call and SMS actions
 */

'use strict';

window.reedcrm = window.reedcrm || {};
window.reedcrm.contactCard = window.reedcrm.contactCard || {};

/**
 * Bind the actions of the cards. The values are read when clicked: a number typed in place (contact_inline.js) is
 * called at once, without a reload
 *
 * @return {void}
 */
window.reedcrm.contactCard.init = function () {
  $(document)
    .off('.reedcrmContactCard')
    .on('click.reedcrmContactCard', '.reedcrm-bizcard-action', window.reedcrm.contactCard.onAction)
    // contact_inline.js saves the five values of a card together: the states of its actions follow
    .on('ajaxComplete.reedcrmContactCard', function (event, xhr, settings) {
      if (settings && typeof settings.url === 'string' && settings.url.indexOf('updateoppcontact') !== -1) {
        $('.reedcrm-bizcard').each(function () {
          window.reedcrm.contactCard.updateCard($(this));
        });
      }
    });
};

/**
 * Current value of a field of the card (data-val, kept up to date by the inline editor)
 *
 * @param  {jQuery} $card  Card (.reedcrm-bizcard)
 * @param  {String} field  email or phone
 * @return {String}        The value, '' when empty
 */
window.reedcrm.contactCard.value = function ($card, field) {
  var value = $card.find('.reedcrm-bizcard-value[data-field="' + field + '"]').data('val');
  return value ? String(value).trim() : '';
};

/**
 * Address of an action from the value: tel: and sms: take the digits and the + only
 *
 * @param  {jQuery} $action Action (.reedcrm-bizcard-action)
 * @param  {String} value   Email or phone number
 * @return {String}         mailto:, tel: or sms: address
 */
window.reedcrm.contactCard.href = function ($action, value) {
  var target = $action.data('field') === 'phone' ? value.replace(/[^0-9+]/g, '') : value;
  return $action.data('scheme') + target;
};

/**
 * Greys out the actions whose value is missing and updates their links and tooltips; hides an emptied website
 *
 * @param  {jQuery} $card Card (.reedcrm-bizcard)
 * @return {void}
 */
window.reedcrm.contactCard.updateCard = function ($card) {
  $card.find('.reedcrm-bizcard-action').each(function () {
    var $action = $(this);
    var value   = window.reedcrm.contactCard.value($card, $action.data('field'));

    $action.toggleClass('is-empty', value === '');
    $action.attr('href', value === '' ? '#' : window.reedcrm.contactCard.href($action, value));
    $action.attr('title', value === '' ? $action.data('empty-title') : $action.data('title'));
  });
  $card.find('.reedcrm-bizcard-website').toggleClass('is-empty', window.reedcrm.contactCard.value($card, 'website') === '');
};

/**
 * Click on an action. Without its value, it opens the inline editor of the missing field. Email opens the email tab
 * of the CardPro in the side modal, addressed to the contact, when the page carries it; else the link (mailto:,
 * tel:, sms:) goes to the mail software, the softphone or the phone
 *
 * @param  {Event} event Click
 * @return {void}
 */
window.reedcrm.contactCard.onAction = function (event) {
  var $action = $(this);
  var $card   = $action.closest('.reedcrm-bizcard');
  var field   = $action.data('field');
  var value   = window.reedcrm.contactCard.value($card, field);

  event.stopPropagation();

  if (value === '') {
    event.preventDefault();
    $card.find('.inline-edit-contact[data-field="' + field + '"]').trigger('click');
    return;
  }

  var modalUrl = $action.attr('data-modal-url');
  var $modal   = window.reedcrm.eventpro ? $('#' + window.reedcrm.eventpro.modalId) : $();
  if ($action.data('action') === 'email' && modalUrl && $modal.length) {
    event.preventDefault();
    $modal.addClass('modal-active').attr('data-project-id', $action.attr('data-project-id'));
    window.reedcrm.eventpro.loadModalContent(modalUrl + '&sendto=' + encodeURIComponent(value));
    return;
  }

  $action.attr('href', window.reedcrm.contactCard.href($action, value));
};
