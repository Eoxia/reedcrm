/* Copyright (C) 2021-2025 EVARISK <technique@evarisk.com>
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
 *
 * Library javascript to enable Browser notifications
 */

/**
 * \file    js/quickcreation.js
 * \ingroup reedcrm
 * \brief   JavaScript quickcreation file for module ReedCRM
 */

'use strict';

/**
 * Init quickcreation JS
 *
 * @since   1.3.0
 * @version 1.3.0
 *
 * @type {Object}
 */
window.reedcrm.quickcreation = {};

/**
 * Init latitude GPS
 *
 * @since   1.3.0
 * @version 22.0.0
 */
window.reedcrm.quickcreation.latitude = null;

/**
 * Init longitude GPS
 *
 * @since   1.3.0
 * @version 22.0.0
 */
window.reedcrm.quickcreation.longitude = null;

/**
 * QuickCreation init
 *
 * @since   1.3.0
 * @version 22.0.0
 *
 * @returns {void}
 */
window.reedcrm.quickcreation.init = function() {
  window.reedcrm.quickcreation.setAddressBlockState('searching', 'Détection de la position en cours...');
  window.reedcrm.quickcreation.initUserSelects();
  window.reedcrm.quickcreation.initSireneSearch();
  window.reedcrm.quickcreation.syncContacts();
  window.reedcrm.quickcreation.event();
};

/**
 * Sales representatives of the desktop form shown with their faces, as the user criteria of the Todo
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @returns {void}
 */
window.reedcrm.quickcreation.initUserSelects = function() {
  var $selects = $('.reedcrm-quickcreation .reedcrm-user-faces');
  if (!$selects.length || typeof $.fn.select2 === 'undefined') {
    return;
  }

  $selects.select2({
    width: '100%',
    language: (typeof select2arrayoflanguage === 'undefined') ? 'en' : select2arrayoflanguage,
    templateResult: window.reedcrm.todoKanban.renderUserChoice,
    templateSelection: window.reedcrm.todoKanban.renderUserChoice
  });
};

/**
 * The buttons of the SIREN search (module Sirene) are submit buttons, the first ones of the form: Enter typed in any field
 * clicked them, folded search included. Its options are laid out for the column
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @returns {void}
 */
window.reedcrm.quickcreation.initSireneSearch = function() {
  var $panel = $('.reedcrm-quickcreation-sirene');
  $panel.find('button').attr('type', 'button');

  // Each checkbox before its label, on a line of its own: the module prints them one after the other in a wide cell
  $panel.find('.tablehead input[type="checkbox"]').each(function() {
    var $cell  = $(this).closest('td');
    var $label = $cell.find('label[for="' + this.id + '"]');
    $('<div class="reedcrm-quickcreation-sirene-option"></div>').append(this, $label).appendTo($cell);
  });
  $panel.find('.tablehead td').first().contents().filter(function() {
    return this.nodeType === Node.TEXT_NODE || this.nodeName === 'BR';
  }).remove();
};

/**
 * QuickCreation event
 *
 * @since   1.3.0
 * @version 22.0.0
 *
 * @returns {void}
 */
window.reedcrm.quickcreation.event = function() {

  // Show the fields of the project contact when it is not the contact of the form
  $(document).on('change', '.reedcrm-other-contact', window.reedcrm.quickcreation.toggleOtherContactFields);
  $(document).on('input', '.reedcrm-quickcreation #address_detail', window.reedcrm.quickcreation.toggleAddressContact);

  // Contacts identical to the third party or to the contact block: the fields taken over follow their source, greyed out
  $(document).on('change', '.reedcrm-contact-mode, .reedcrm-other-contact', window.reedcrm.quickcreation.syncContacts);
  $(document).on('input change', 'form.reedcrm-quickcreation input[type="text"]', window.reedcrm.quickcreation.syncContacts);

  // Existing third parties holding the name typed, one of them used instead of a new third party
  $(document).on('input', '.reedcrm-thirdparty-quickcreation #name', window.reedcrm.quickcreation.searchThirdparties);
  $(document).on('click', '.reedcrm-thirdparty-match-use', window.reedcrm.quickcreation.useThirdparty);
  $(document).on('click', '.reedcrm-thirdparty-existing-reset', window.reedcrm.quickcreation.resetThirdparty);

  // SIREN search of the desktop form, folded under the name of the third party
  $(document).on('click', '.reedcrm-quickcreation-sirene-toggle', window.reedcrm.quickcreation.toggleSireneSearch);
  $(document).on('click', '.reedcrm-thirdparty-match-sirene', window.reedcrm.quickcreation.launchSireneSearch);
  $(document).on('keydown', '.reedcrm-quickcreation #name, .reedcrm-quickcreation-sirene input', window.reedcrm.quickcreation.searchSireneOnEnter);

  // Get current GPS position of navigator user
  window.reedcrm.quickcreation.getCurrentPosition();

  // Third party address filled with the detected position, on demand
  $(document).on('click', '.reedcrm-detected-address-use', window.reedcrm.quickcreation.fillDetectedAddress);

  // Required lists of the App form (third party, sales representative, tags), checked before the submit goes on. In the
  // capture phase of the form: before its other submit listeners (the AJAX submit of quickcreation_form.initFormSubmit),
  // and before the handlers of the document below (vibration, button turned into a loader)
  var form = document.querySelector('.quickcreation-form');
  if (form && !form.dataset.requiredListsChecked) {
    form.dataset.requiredListsChecked = '1';
    form.addEventListener('submit', window.reedcrm.quickcreation.checkRequiredLists, true);
  }
  $(document).on('change', '.quickcreation-required-missing', window.reedcrm.quickcreation.clearRequiredList);

  // Vibrate phone on submit form
  $(document).on('submit', '.quickcreation-form', window.reedcrm.quickcreation.vibratePhone);

  // Show opp percent value on range input
  $(document).on('input', '#opp_percent', window.reedcrm.quickcreation.showOppPercentValue);
  $(document).on('pointerdown', '#opp_percent', window.reedcrm.quickcreation.focusOppPercent);

  // Remind me later
  $(document).on('change', '#add_reminder', window.reedcrm.quickcreation.toggleReminder);
  $(document).on('click', '.quickcreation-reminder__preset', window.reedcrm.quickcreation.applyReminderPreset);
  $(document).on('input', '#reminder_date', window.reedcrm.quickcreation.clearReminderPreset);

  // Photo read by the AI (wand of the media block)
  $(document).on('saturne:media-analysed', window.reedcrm.quickcreation.fillFromPhotoAnalysis);

  // Voice note written up into the description by the AI
  $(document).on('saturne:audio-uploaded', window.reedcrm.quickcreation.describeAudio);

  // Drop-down of the tags and sales representatives fitted to its field on a phone
  $(document).on('select2:open', '.category-select-container select', window.reedcrm.quickcreation.fitSelectDropdown);
};

/**
 * Fit the open drop-down to its field: on a phone the theme sizes every widthcentpercentminusxx span,
 * the drop-down included, which then opened narrower than its field and off to the left
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.quickcreation.fitSelectDropdown = function() {
  $('.select2-container--open .select2-dropdown').removeClass('widthcentpercentminusxx');
};

/**
 * Fill the form with what the AI read on a photo: the contact details it found, and its analysis
 * appended to the description
 *
 * @since   23.3.1
 * @version 23.3.1
 *
 * @param  {Event}  event    saturne:media-analysed event
 * @param  {Object} response Answer of the readFileAI action
 * @return {void}
 */
window.reedcrm.quickcreation.fillFromPhotoAnalysis = function(event, response) {
  if (response.type === 'contact' && response.contact) {
    var contactFields = {
      reedcrm_lastname : response.contact.nom,
      reedcrm_firstname: response.contact.prenom,
      projectphone     : response.contact.telephone,
      reedcrm_email    : response.contact.email
    };

    // A detail the AI did not find leaves what the user typed alone
    $.each(contactFields, function(fieldId, value) {
      value = String(value || '').trim();
      if (value !== '') {
        $('#' + fieldId).val(value);
      }
    });
  }

  var description = $('textarea#description');
  if (description.length && response.text) {
    var currentDescription = description.val();
    description.val(currentDescription !== '' ? currentDescription + '\n' + response.text : response.text);
  }
};

/**
 * Have the voice note just saved written up into the description: the server has it transcribed, then
 * the AI writes the description, appended to what the user already typed
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Event}  event  saturne:audio-uploaded event
 * @param  {Object} upload Module and folder of the block the recording comes from
 * @return {void}
 */
window.reedcrm.quickcreation.describeAudio = function(event, upload) {
  // Only rendered when the option is on
  var $status = $('.quickcreation-voice-description');
  if (!$status.length || !upload || upload.module !== 'project') {
    return;
  }

  var $description   = $('textarea#description');
  var $submit        = $('.quickcreation-form [type="submit"]');
  var token          = window.saturne.toolbox.getToken();
  var querySeparator = window.saturne.toolbox.getQuerySeparator(document.URL);

  var onFailure = function(error) {
    $.jnotify($status.data('error') + (error ? ' : ' + $('<span>').text(error).html() : ''), 'error', true);
  };

  // Saving now would lose the description on its way
  $status.addClass('is-active');
  $submit.prop('disabled', true);

  $.ajax({
    url      : document.URL + querySeparator + 'subaction=describeAudio&token=' + token,
    type     : 'POST',
    dataType : 'json',
    timeout  : 180000,
    success  : function(response) {
      if (!response || !response.success) {
        onFailure(response && response.error);
        return;
      }

      if (!response.description) {
        $.jnotify($status.data('empty'), 'warning', true);
        return;
      }

      var currentDescription = $description.val();
      $description.val(currentDescription !== '' ? currentDescription + '\n' + response.description : response.description);
    },
    error    : function(xhr, status, error) {
      onFailure(error || status);
    },
    complete : function() {
      $status.removeClass('is-active');
      $submit.prop('disabled', false);
    }
  });
};

/**
 * Show or hide the reminder fields: a reminder needs a date, the first preset is picked by default
 *
 * @since   23.3.1
 * @version 23.3.1
 *
 * @return {void}
 */
window.reedcrm.quickcreation.toggleReminder = function() {
  var checked = $(this).is(':checked');
  var $date   = $('#reminder_date');

  $('.quickcreation-reminder__fields').toggleClass('is-open', checked);
  $date.prop('required', checked).attr('min', window.reedcrm.quickcreation.toDateTimeLocal(new Date()));
  if (checked && !$date.val()) {
    $('.quickcreation-reminder__preset').first().trigger('click');
  }
};

/**
 * Fill the reminder date from a preset (in N days or N months, at 9:00)
 *
 * @since   23.3.1
 * @version 23.3.1
 *
 * @return {void}
 */
window.reedcrm.quickcreation.applyReminderPreset = function() {
  var $preset = $(this);
  var date    = new Date();

  date.setDate(date.getDate() + (parseInt($preset.data('days')) || 0));
  date.setMonth(date.getMonth() + (parseInt($preset.data('months')) || 0));
  date.setHours(9, 0, 0, 0);

  $('#reminder_date').val(window.reedcrm.quickcreation.toDateTimeLocal(date));
  $('.quickcreation-reminder__preset').removeClass('is-active');
  $preset.addClass('is-active');
};

/**
 * A date typed by hand no longer matches any preset
 *
 * @since   23.3.1
 * @version 23.3.1
 *
 * @return {void}
 */
window.reedcrm.quickcreation.clearReminderPreset = function() {
  $('.quickcreation-reminder__preset').removeClass('is-active');
};

/**
 * Format a date as a datetime-local value (Y-m-d\TH:i), in the device timezone
 *
 * @since   23.3.1
 * @version 23.3.1
 *
 * @param  {Date}   date Date to format
 * @return {string}      Formatted date
 */
window.reedcrm.quickcreation.toDateTimeLocal = function(date) {
  var pad = function(value) {
    return (value < 10 ? '0' : '') + value;
  };

  return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate()) + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
};


/**
 * Toggle the website of a new project contact when the answer changes
 *
 * @since   22.0.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.toggleOtherContactFields = function() {
  $('.' + $(this).attr('data-target')).toggleClass('hideobject', $(this).val() !== '1');
};

/**
 * Offer to name the person at the address of the project once there is one
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.toggleAddressContact = function() {
  $('.reedcrm-address-contact').toggleClass('hideobject', $.trim($(this).val()) === '');
};

/**
 * Grey out the fields of a contact taken from another block and show the values of that block in them, or give them back
 * with what was typed in them before
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @param {Object}  values Value taken by each field, by ID of the field
 * @param {boolean} same   Contact identical to the one of the other block
 *
 * @return {void}
 */
window.reedcrm.quickcreation.takeOverFields = function(values, same) {
  $.each(values, function(id, value) {
    const $field = $('.reedcrm-quickcreation #' + id);
    if (!$field.length) {
      return;
    }

    if (same) {
      if ($field.data('typed') === undefined) {
        $field.data('typed', $field.val());
      }
      const maxLength = parseInt($field.attr('maxlength'), 10);
      $field.val(maxLength > 0 ? value.slice(0, maxLength) : value);
    } else if ($field.data('typed') !== undefined) {
      $field.val($field.data('typed')).removeData('typed');
    }
    $field.prop('disabled', same);
  });
};

/**
 * Contact identical to the third party, then project contact identical to the contact: what the creation will take
 * (see core/tpl/reedcrm_quickcreation_actions.tpl.php). The third party gives its phone and email; the name of the person
 * is typed, the one of the third party standing for it otherwise (shown as placeholder)
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.syncContacts = function() {
  const $form = $('form.reedcrm-quickcreation');
  if (!$form.length) {
    return;
  }

  const read = function(id) {
    return $.trim($form.find('#' + id).val() || '');
  };

  const $thirdparty = $form.find('.reedcrm-thirdparty-quickcreation');
  const existing    = $thirdparty.hasClass('is-existing');
  const sameContact = $form.find('#contact_mode_same').is(':checked');
  const fromThirdparty = {
    phone_pro:     existing ? ($thirdparty.attr('data-existing-phone') || '') : read('phone'),
    email_contact: existing ? ($thirdparty.attr('data-existing-email') || '') : read('email_thirdparty')
  };
  window.reedcrm.quickcreation.takeOverFields(fromThirdparty, sameContact);

  const defaultName = sameContact ? read('name') : '';
  $form.find('#lastname').attr('placeholder', defaultName);

  // The setup may hide fields of the contact, which it takes from the third party all the same
  const contactValue = function(id) {
    return sameContact ? fromThirdparty[id] : read(id);
  };
  window.reedcrm.quickcreation.takeOverFields({
    lastname_project:  read('lastname') || defaultName,
    firstname_project: read('firstname'),
    phone_pro_project: contactValue('phone_pro'),
    email_project:     contactValue('email_contact')
  }, $form.find('#project_contact_other_0').is(':checked'));
};

/**
 * Timer of the search of the existing third parties, and number of the last search sent: an answer arriving after a
 * later search is dropped
 */
window.reedcrm.quickcreation.thirdpartySearchTimer = null;
window.reedcrm.quickcreation.thirdpartySearchSeq   = 0;

/**
 * Existing third parties whose name or alias holds what is typed in the name of the quick creation, shown under it
 *
 * @return {void}
 */
window.reedcrm.quickcreation.searchThirdparties = function() {
  var $block   = $(this).closest('.reedcrm-thirdparty-quickcreation');
  var $matches = $block.find('.reedcrm-thirdparty-matches');
  var term     = $.trim($(this).val());

  clearTimeout(window.reedcrm.quickcreation.thirdpartySearchTimer);
  if (term.length < 2 || $block.hasClass('is-existing')) {
    $matches.addClass('hideobject').empty();
    return;
  }

  window.reedcrm.quickcreation.thirdpartySearchTimer = setTimeout(function() {
    var seq = ++window.reedcrm.quickcreation.thirdpartySearchSeq;
    $.getJSON($block.attr('data-search-url'), { term: term }).done(function(result) {
      if (seq !== window.reedcrm.quickcreation.thirdpartySearchSeq) {
        return;
      }
      window.reedcrm.quickcreation.renderThirdpartyMatches($block, result || {});
    });
  }, 250);
};

/**
 * List of the existing third parties found: name (to its card), alias and town, and the button using it
 *
 * @param {jQuery} $block Third party block of the quick creation
 * @param {Object} result Answer of ajax/search_thirdparties.php: thirdparties, more
 *
 * @return {void}
 */
window.reedcrm.quickcreation.renderThirdpartyMatches = function($block, result) {
  var $matches     = $block.find('.reedcrm-thirdparty-matches').empty();
  var thirdparties = result.thirdparties || [];

  var sireneLabel  = $block.attr('data-sirene-label');

  if (!thirdparties.length && !sireneLabel) {
    $matches.addClass('hideobject');
    return;
  }

  if (thirdparties.length) {
    $matches.append($('<div class="reedcrm-thirdparty-matches-title"></div>').text($block.attr('data-matches-label')));
  }
  $.each(thirdparties, function(index, thirdparty) {
    var details = [thirdparty.alias, thirdparty.town].filter(function(detail) {
      return detail;
    }).join(' · ');
    var $line = $('<div class="reedcrm-thirdparty-match"></div>');
    $line.append($('<a target="_blank"></a>').attr('href', thirdparty.url).text(thirdparty.name));
    if (details) {
      $line.append($('<span class="reedcrm-thirdparty-match-details"></span>').text(details));
    }
    $line.append($('<button type="button" class="reedcrm-thirdparty-match-use"></button>')
      .attr({ 'data-id': thirdparty.id, 'data-name': thirdparty.name, 'data-url': thirdparty.url, 'data-phone': thirdparty.phone, 'data-email': thirdparty.email })
      .text($block.attr('data-use-label')));
    $matches.append($line);
  });
  if (result.more) {
    $matches.append($('<div class="reedcrm-thirdparty-matches-more"></div>').text($block.attr('data-more-label')));
  }
  if (sireneLabel) {
    $matches.append($('<button type="button" class="reedcrm-thirdparty-match-sirene"></button>')
      .append('<i class="fas fa-search" aria-hidden="true"></i>', document.createTextNode(sireneLabel)));
  }
  $matches.removeClass('hideobject');
};

/**
 * Open or fold the SIREN search, opened on what is typed in the name
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.toggleSireneSearch = function() {
  var opened = $('.reedcrm-quickcreation-sirene').hasClass('hideobject');

  window.reedcrm.quickcreation.openSireneSearch(opened);
  if (opened) {
    $('.reedcrm-thirdparty-matches').addClass('hideobject').empty();
    $('#sirene_company_name:enabled, #sirene_siren_siret').first().get(0)?.focus();
  }
};

/**
 * Show or hide the SIREN search. What is typed in the name goes to its criteria: 9 or 14 digits are a SIREN or a SIRET, the
 * rest is a name. The input event has the module Sirene enable or disable its other criteria
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @param {boolean} opened Search to show
 *
 * @return {void}
 */
window.reedcrm.quickcreation.openSireneSearch = function(opened) {
  $('.reedcrm-quickcreation-sirene').toggleClass('hideobject', !opened);
  $('.reedcrm-quickcreation-sirene-toggle').attr('aria-expanded', opened ? 'true' : 'false');

  var typed = $.trim($('#name').val());
  if (!opened || typed === '') {
    return;
  }

  var number   = typed.replace(/\s/g, '');
  var isNumber = /^(\d{9}|\d{14})$/.test(number);
  $('#sirene_siren_siret').val(isNumber ? number : '').trigger('input');
  $('#sirene_company_name').val(isNumber ? '' : typed);
};

/**
 * Search the name typed in the SIRENE directory: the module Sirene shows the companies found in its own window
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.launchSireneSearch = function() {
  clearTimeout(window.reedcrm.quickcreation.thirdpartySearchTimer);
  window.reedcrm.quickcreation.thirdpartySearchSeq++;
  $('.reedcrm-thirdparty-matches').addClass('hideobject').empty();
  window.reedcrm.quickcreation.openSireneSearch(true);
  $('#sirene_search_btn').trigger('click');
};

/**
 * Enter in the name or in the criteria of the SIREN search launches it, as it always did, rather than creating a third
 * party named after the SIREN just typed
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @param {Event} event Key pressed
 *
 * @return {void}
 */
window.reedcrm.quickcreation.searchSireneOnEnter = function(event) {
  if (event.key !== 'Enter' || !$('#sirene_search_btn').length) {
    return;
  }

  event.preventDefault();
  if (this.id !== 'name') {
    $('#sirene_search_btn').trigger('click');
  } else if ($.trim($(this).val()) !== '') {
    window.reedcrm.quickcreation.launchSireneSearch();
  }
};

/**
 * Use an existing third party: the opportunity and the contact join it, the fields of a new third party give way
 *
 * @return {void}
 */
window.reedcrm.quickcreation.useThirdparty = function() {
  var $button = $(this);
  var $block  = $button.closest('.reedcrm-thirdparty-quickcreation');

  $block.find('#reedcrm_existing_socid').val($button.attr('data-id'));
  // Its name, phone and email, for a contact identical to the third party
  $block.find('#name').val($button.attr('data-name'));
  $block.attr({ 'data-existing-phone': $button.attr('data-phone') || '', 'data-existing-email': $button.attr('data-email') || '' });
  $block.find('.reedcrm-thirdparty-existing-link').attr('href', $button.attr('data-url')).text($button.attr('data-name'));
  $block.find('.reedcrm-thirdparty-matches').addClass('hideobject').empty();
  $block.addClass('is-existing');
  window.reedcrm.quickcreation.syncContacts();
};

/**
 * Back to a new third party, typed from scratch
 *
 * @param {Event} event Click on the link
 *
 * @return {void}
 */
window.reedcrm.quickcreation.resetThirdparty = function(event) {
  event.preventDefault();

  var $block = $(this).closest('.reedcrm-thirdparty-quickcreation');
  $block.removeClass('is-existing');
  $block.find('#reedcrm_existing_socid').val('');
  // Native focus: jQuery's trigger('focus') does not move it
  var name = $block.find('#name').val('').get(0);
  if (name) {
    name.focus();
  }
  window.reedcrm.quickcreation.syncContacts();
};

/**
 * Get current GPS position of navigator user
 *
 * @since   1.3.0
 * @version 1.3.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.getCurrentPosition = function() {
  if (!navigator.geolocation) {
    $('#id-container #geolocation-error').val('Geolocation is not supported by this browser.');
    window.reedcrm.quickcreation.setAddressBlockState('error', 'Géolocalisation non supportée.');
    return;
  }

  // Safety fallback: if browser silently ignores permission (no popup shown),
  // the native timeout may never fire. Force error state after 12s.
  var _geolocResolved = false;
  var _safetyTimer = setTimeout(function() {
    if (!_geolocResolved) {
      _geolocResolved = true;
      $('#id-container #geolocation-error').val('Timeout');
      window.reedcrm.quickcreation.setAddressBlockState('error', 'Délai dépassé. Autorisez la localisation dans votre navigateur.');
    }
  }, 12000);

  navigator.geolocation.getCurrentPosition(
    function (position) {
      _geolocResolved = true;
      clearTimeout(_safetyTimer);
      $('#id-container #geolocation-error').val('');
      window.reedcrm.quickcreation.latitude  = position.coords.latitude;
      window.reedcrm.quickcreation.longitude = position.coords.longitude;
      $('#id-container #latitude').val(window.reedcrm.quickcreation.latitude);
      $('#id-container #longitude').val(window.reedcrm.quickcreation.longitude);
      window.reedcrm.quickcreation.resolveCurrentAddress(
        window.reedcrm.quickcreation.latitude,
        window.reedcrm.quickcreation.longitude
      );
    },
    function (error) {
      if (_geolocResolved) return; // safety timer already fired
      _geolocResolved = true;
      clearTimeout(_safetyTimer);
      var messages = {
        1: 'Accès à la position refusé.',
        2: 'Position indisponible.',
        3: 'Délai de géolocalisation dépassé.'
      };
      $('#id-container #geolocation-error').val(error.message || '');
      window.reedcrm.quickcreation.setAddressBlockState('error', messages[error.code] || 'Erreur de géolocalisation.');
    },
    { timeout: 10000, maximumAge: 300000 }
  );
};

/**
 * Reverse geocode lat/lon via OSM Nominatim and display the resolved address
 *
 * @since   1.4.0
 * @version 1.4.0
 *
 * @param {number} lat Latitude
 * @param {number} lon Longitude
 *
 * @return {void}
 */
window.reedcrm.quickcreation.resolveCurrentAddress = function(lat, lon) {
  $('#current-address-coords').text(lat.toFixed(6) + ' / ' + lon.toFixed(6));
  $('#current-address-block').attr('href', 'https://www.google.com/maps/search/?api=1&query=' + lat + ',' + lon).attr('target', '_blank');

  $.getJSON(
    'https://nominatim.openstreetmap.org/reverse?lat=' + lat + '&lon=' + lon + '&format=json&addressdetails=1',
    function (data) {
      if (!data || !data.address) {
        window.reedcrm.quickcreation.setAddressBlockState('error', 'Adresse introuvable.');
        return;
      }

      var a        = data.address;
      var road     = a.road || a.pedestrian || a.footway || '';
      var house    = a.house_number || '';
      var postcode = a.postcode || '';
      var city     = a.city || a.town || a.village || '';
      var street   = house ? house + ' ' + road : road;
      var parts    = $.grep([street, postcode, city], function(v) { return v !== ''; });
      var label    = parts.length > 0 ? parts.join(', ') : data.display_name;

      window.reedcrm.quickcreation.setAddressBlockState('success', label);
      window.reedcrm.quickcreation.showDetectedAddress({street: street, zip: postcode, town: city, countryCode: (a.country_code || '').toUpperCase()}, label);
    }
  ).fail(function() {
    window.reedcrm.quickcreation.setAddressBlockState('error', 'Impossible de récupérer l\'adresse.');
  });
};

/**
 * Offer the detected address to the third party of the quick creation (desktop form, address shown by the setup)
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param {Object} address Street, zip, town and country code (ISO 3166-1 alpha-2) of the detected position
 * @param {string} label   Address shown to the user
 *
 * @return {void}
 */
window.reedcrm.quickcreation.showDetectedAddress = function(address, label) {
  var $detected = $('.reedcrm-detected-address');
  if (!$detected.length || (!address.street && !address.zip && !address.town)) {
    return;
  }

  window.reedcrm.quickcreation.detectedAddress = address;
  $detected.find('.reedcrm-detected-address-label').text(label);
  $detected.removeClass('hideobject');
};

/**
 * Write the detected address in the address fields of the third party, once the user asks for it
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param {Event} event Click on the link of the detected address
 *
 * @return {void}
 */
window.reedcrm.quickcreation.fillDetectedAddress = function(event) {
  event.preventDefault();

  var address = window.reedcrm.quickcreation.detectedAddress;
  if (!address) {
    return;
  }

  $('#address').val(address.street);
  $('#zipcode').val(address.zip);
  $('#town').val(address.town);

  // The options of the country select of Dolibarr end with the country code: "France (FR)"
  if (/^[A-Z]{2}$/.test(address.countryCode)) {
    var $country = $('#selectcountry_id');
    var $option  = $country.find('option').filter(function() {
      return $(this).text().trim().slice(-4) === '(' + address.countryCode + ')';
    }).first();
    if ($option.length && $country.val() !== $option.val()) {
      $country.val($option.val()).trigger('change');
    }
  }

  $('.reedcrm-detected-address').addClass('hideobject');
};

/**
 * Update the address block visual state
 *
 * @since   1.4.0
 * @version 1.4.0
 *
 * @param {string} state   'loading' | 'success' | 'error'
 * @param {string} message Text to display
 *
 * @return {void}
 */
window.reedcrm.quickcreation.setAddressBlockState = function(state, message) {
  var $icon = $('#current-address-icon');
  var $text = $('#current-address-text');
  var $ko   = $('#current-address-ko');

  $icon.removeClass('fa-circle-notch fa-spin fa-map-marker-alt fa-exclamation-triangle');
  $ko.hide();

  var $block = $('#current-address-block');

  if (state === 'success') {
    $icon.addClass('fa-map-marker-alt').css('color', '#1f8a5f');
    $text.css('color', '#244247');
    $block.addClass('is-visible');
  } else if (state === 'error') {
    $icon.addClass('fa-map-marker-alt').css('color', '#e74c3c');
    $ko.show();
    $text.css('color', '#e74c3c');
    $block.addClass('is-visible');
  } else {
    $icon.addClass('fa-circle-notch fa-spin').css('color', '#014751');
    $text.css('color', '#8aa0a2');
    $block.removeClass('is-visible');
  }

  $text.text(message);
};

/**
 * Stop the submit while a required list of the App form is empty. The browser checks the typed fields (required
 * attribute), not these ones: select2 hides their select, and the third party may be a search field over a hidden input.
 *
 * @param {Event} event Submit of the form
 *
 * @return {void}
 */
window.reedcrm.quickcreation.checkRequiredLists = function(event) {
  var $missing = $(this).find('.quickcreation-required[data-required-message]').filter(function() {
    var value = $(this).find('[name="socid"], select').first().val();

    return Array.isArray(value) ? value.length === 0 : (!value || value === '-1' || value === '0');
  });

  $(this).find('.quickcreation-required-missing').each(window.reedcrm.quickcreation.clearRequiredList);
  if (!$missing.length) {
    return;
  }

  event.preventDefault();
  event.stopImmediatePropagation();

  $missing.each(function() {
    $(this).addClass('quickcreation-required-missing')
      .append($('<div class="quickcreation-required-error"></div>').text($(this).attr('data-required-message')));
  });
  $missing.get(0).scrollIntoView({ block: 'center', behavior: 'smooth' });
};

/**
 * Take the error off a required list once it is filled in
 *
 * @return {void}
 */
window.reedcrm.quickcreation.clearRequiredList = function() {
  $(this).removeClass('quickcreation-required-missing').find('.quickcreation-required-error').remove();
};

/**
 * Do vibrate phone after submit quick creation
 *
 * @since   1.3.0
 * @version 1.3.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.vibratePhone = function() {
  if ('vibrate' in navigator) {
    // Trigger a vibration in the form of a pattern
    // Vibrate for 1 second, pause for 0.5 seconds,
    // Vibrate for 0.2 seconds, pause for 0.2 seconds,
    // Vibrate for 0.5 seconds, pause for 1 second
    navigator.vibrate([1000, 500, 200, 200, 500, 1000]);
  }
  
  var $btn = $('.btn-submit-purple');
  if ($btn.length === 0) {
      $btn = $('.page-footer button');
  }
  
  window.saturne.loader.display($btn);
  
  // Disable button after a tiny delay to ensure form still submits
  setTimeout(function() {
      $btn.prop('disabled', true);
  }, 10);
  
  // Re-enable after 5 seconds just in case the page didn't reload
  setTimeout(function() {
      $btn.prop('disabled', false);
      if (window.saturne && window.saturne.loader) {
          window.saturne.loader.remove($btn);
      }
  }, 5000);
};

/**
 * Show opp percent value on range input
 *
 * @since   1.3.0
 * @version 1.3.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.showOppPercentValue = function() {
  var val = $('#opp_percent').val();
  $('.opp_percent-value').text(val + '%');
  $('#opp_percent').parent().get(0).style.setProperty('--val', val);
};

/**
 * Give the focus to the probability slider when it is touched
 *
 * On a phone, the browser moves the slider without focusing it: the text field typed in just before
 * keeps the focus, and its keyboard stays open over the end of the form
 *
 * @since   23.6.0
 * @version 23.6.0
 *
 * @return {void}
 */
window.reedcrm.quickcreation.focusOppPercent = function() {
  this.focus({preventScroll: true});
};

// Initialisation assurée par reedcrm.load_list_script() dans reedcrm.min.js
// qui itère window.reedcrm et appelle .init() sur chaque module au document.ready.
