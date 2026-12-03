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

/**
 * \file    js/modules/project_banner_card.js
 * \ingroup reedcrm
 * \brief   One card banner of the project pages for module ReedCRM
 */

'use strict';

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * The card itself is CSS (_project-banner-card.scss). Two things are left to this script:
 * - a contact left empty is folded: its five placeholders (name, first name, phone, email, website) give
 *   way to one "+ Contact" link, which unfolds them and opens the edit of the name;
 * - a field being edited keeps its width. Its editor (an input, or a select in place of the value) is
 *   wider than the value: in the card, where the fields share their lines, the field grew and the fields
 *   after it went to the next line. The editor lies over the field instead (see the stylesheet), and the
 *   field holds the width it had at rest, whatever opened the editor: a click, the Tab key of the previous
 *   field, the "+ Contact" link.
 */
window.reedcrm.projectBannerCard = {

  // The bundle calls init() a second time through load_list_script(): everything is bound once
  initialized: false,

  // Fields whose editor opens in place
  fieldSelector: '.inline-edit-contact, .reedcrm-header-company-wrapper, .reedcrm-header-origin-master, .reedcrm-header-salesrep-master',

  // Width of each field at rest, the last time it was seen without its editor
  widths: new WeakMap(),

  init: function() {
    if (window.reedcrm.projectBannerCard.initialized || !document.body.classList.contains('reedcrm-banner-card')) {
      return;
    }
    window.reedcrm.projectBannerCard.initialized = true;

    window.reedcrm.projectBannerCard.foldContact();

    $(document).on('click', '.reedcrm-header-contact-master a.reedcrm-banner-contact-add', window.reedcrm.projectBannerCard.unfoldContact);

    // The blocks are moved into the card by their own scripts, after this one: the whole page is watched.
    // The callback runs before the next paint, so a field never shows at the width of its editor
    new MutationObserver(window.reedcrm.projectBannerCard.holdFields).observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['style']
    });

    // Measured again right before a click, in case the layout changed since the last mutation (fonts...)
    document.addEventListener('mousedown', window.reedcrm.projectBannerCard.holdFields, true);

    window.reedcrm.projectBannerCard.holdFields();
  },

  /**
   * Freeze the width of the fields whose editor just opened, let go of those whose editor closed, and
   * remember the width of the others.
   *
   * @return {void}
   */
  holdFields: function() {
    var card = document.querySelector('.reedcrm-card-header-blocks');
    if (!card) {
      return;
    }

    var self = window.reedcrm.projectBannerCard;

    card.querySelectorAll(self.fieldSelector).forEach(function(field) {
      var held = field.hasAttribute('data-reedcrm-held');

      if (self.isEditing(field)) {
        if (!held && self.widths.has(field)) {
          field.style.minWidth = self.widths.get(field) + 'px';
          field.setAttribute('data-reedcrm-held', '1');
        }
        return;
      }

      if (held) {
        field.style.minWidth = '';
        field.removeAttribute('data-reedcrm-held');
      }

      // A field hidden with its folded contact has no width worth keeping
      if (field.offsetWidth > 0) {
        self.widths.set(field, field.getBoundingClientRect().width);
      }
    });
  },

  /**
   * Whether the editor of a field is open, or still saving (the spinner shown in place of the value).
   *
   * @param  {Element} field Field of the card.
   * @return {boolean}       True while its input, its select or its spinner is shown.
   */
  isEditing: function(field) {
    if (field.querySelector('input:not([type="hidden"]), .fa-spinner')) {
      return true;
    }

    var selector = field.querySelector('.reedcrm-hidden-origin-selector-wrap, .reedcrm-hidden-salesrep-selector-wrap, #reedcrm-hidden-company-selector');

    return !!selector && selector.style.display !== 'none';
  },

  /**
   * Add the "+ Contact" link to the contact block, and fold the block when none of its fields is filled.
   *
   * @return {void}
   */
  foldContact: function() {
    var master = document.querySelector('.reedcrm-header-contact-master');

    if (!master || master.querySelector('.reedcrm-banner-contact-add')) {
      return;
    }

    var fields = master.querySelectorAll('.inline-edit-contact');
    var empty  = Array.prototype.every.call(fields, function(field) {
      return !field.getAttribute('data-val');
    });

    var link       = document.createElement('a');
    link.href      = '#';
    link.className = 'reedcrm-banner-contact-add';
    link.innerHTML = '<i class="fas fa-user"></i><span>Contact</span>';
    master.appendChild(link);

    if (empty) {
      master.classList.add('reedcrm-banner-contact-empty');
    }
  },

  /**
   * Unfold the contact block and start the edit of its first field.
   *
   * @param  {Event} event Click on the "+ Contact" link.
   * @return {void}
   */
  unfoldContact: function(event) {
    event.preventDefault();

    var master = this.closest('.reedcrm-header-contact-master');
    master.classList.remove('reedcrm-banner-contact-empty');

    // The fields just showed up: their width at rest is read before the name turns into an input
    window.reedcrm.projectBannerCard.holdFields();

    var first = master.querySelector('.inline-edit-contact[data-field="lastname"]');
    if (first) {
      $(first).trigger('click');
    }
  }

};

$(document).ready(function() {
  window.reedcrm.projectBannerCard.init();
});
