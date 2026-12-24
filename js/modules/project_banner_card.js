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
 * The card itself is CSS (_project-banner-card.scss). What is left to this script:
 * - the fields go in two columns, Contact (company, contact person) and Deal (origin, sales rep, probability and
 *   amount, dates). The columns come hidden from reedcrm_project_banner_columns.tpl.php, the blocks they
 *   take are mounted by their own scripts, some of them later than this one: each block is moved in as it shows up;
 * - the fields of the body already shown in the card are hidden;
 * - a contact left empty is folded: its five placeholders (name, first name, phone, email, website) give
 *   way to one "+ Contact" link. It offers the existing contacts of the project and of its third party, one of
 *   which fills the fields, or "New contact", which unfolds them and opens the edit of the name;
 * - a field being edited keeps its width. Its editor (an input, or a select in place of the value) is
 *   wider than the value: the field holds the width it had at rest, whatever opened the editor: a click,
 *   the Tab key of the previous field, the "+ Contact" link;
 * - the dates are edited on click, like the other fields of the card.
 */
window.reedcrm.projectBannerCard = {

  // The bundle calls init() a second time through load_list_script(): everything is bound once
  initialized: false,

  // Fields whose editor opens in place
  fieldSelector: '.inline-edit-contact, .reedcrm-header-company-wrapper, .reedcrm-header-origin-master, .reedcrm-header-salesrep-master',

  // Blocks of each column, in their order
  columns: {
    '.reedcrm-banner-col-contact': ['.reedcrm-header-company-wrapper', '.reedcrm-header-contact-master'],
    '.reedcrm-banner-col-deal': ['.reedcrm-header-origin-master', '.reedcrm-header-salesrep-master', '.reedcrm-banner-percent', '.reedcrm-banner-opp-why', '.reedcrm-banner-opp-models', '.reedcrm-banner-opp-closed', '.reedcrm-banner-amount', '.reedcrm-banner-dates']
  },

  // Width of each field at rest, the last time it was seen without its editor
  widths: new WeakMap(),

  // Panel of the existing contacts opened by the "+ Contact" link, and the link: {panel, link}, null when closed
  picker: null,

  init: function() {
    if (window.reedcrm.projectBannerCard.initialized || !document.body.classList.contains('reedcrm-banner-card')) {
      return;
    }
    window.reedcrm.projectBannerCard.initialized = true;

    window.reedcrm.projectBannerCard.foldContact();
    window.reedcrm.projectBannerCard.hideBodyFields();

    $(document).on('click', '.reedcrm-header-contact-master a.reedcrm-banner-contact-add', window.reedcrm.projectBannerCard.toggleContactPicker);
    $(document).on('click', '.reedcrm-banner-card-columns .inline-edit-proj-dates', window.reedcrm.projectBannerCard.editDates);

    // The blocks are moved into the card by their own scripts, after this one: the whole page is watched.
    // The callback runs before the next paint, so a field never shows at the width of its editor
    new MutationObserver(window.reedcrm.projectBannerCard.onMutation).observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['style']
    });

    // Measured again right before a click, in case the layout changed since the last mutation (fonts...)
    document.addEventListener('mousedown', window.reedcrm.projectBannerCard.holdFields, true);

    window.reedcrm.projectBannerCard.onMutation();
  },

  /**
   * Put the blocks that just showed up in their column, then hold the fields being edited.
   *
   * @return {void}
   */
  onMutation: function() {
    window.reedcrm.projectBannerCard.placeColumns();
    window.reedcrm.projectBannerCard.holdFields();
  },

  /**
   * Put the columns in the card under its title, and each block in its column, in order. Nothing moves when every
   * block is already in place: the mutations this makes call it once more, for nothing.
   *
   * @return {void}
   */
  placeColumns: function() {
    var card    = document.querySelector('.reedcrm-card-header-blocks');
    var columns = document.querySelector('.reedcrm-banner-columns');
    if (!card || !columns) {
      return;
    }

    if (columns.parentElement !== card) {
      card.appendChild(columns);
      columns.hidden = false;
      // The other rules of the stylesheet read the fields one after the other, these ones in two columns
      card.classList.add('reedcrm-banner-card-columns');
    }

    var self = window.reedcrm.projectBannerCard;
    Object.keys(self.columns).forEach(function(columnSelector) {
      var column = columns.querySelector(columnSelector);
      var blocks = self.columns[columnSelector].map(function(selector) {
        return card.querySelector(selector) || columns.querySelector(selector);
      }).filter(Boolean);

      // In place when the blocks are the last children of the column, in their order
      var children = Array.prototype.slice.call(column.children, -blocks.length);
      var inPlace  = blocks.every(function(block, index) {
        return children[index] === block;
      });

      if (!inPlace) {
        blocks.forEach(function(block) {
          column.appendChild(block);
        });
      }
    });
  },

  /**
   * Hide the rows of the body showing a field the card already shows: an extrafield by its key, a native row
   * (dates), which has no id, by its label.
   *
   * @return {void}
   */
  hideBodyFields: function() {
    var columns = document.querySelector('.reedcrm-banner-columns');
    if (!columns) {
      return;
    }

    var keys   = JSON.parse(columns.getAttribute('data-body-fields') || '[]');
    var labels = JSON.parse(columns.getAttribute('data-body-labels') || '[]');

    // The fields of the project, as read: once edited, every field shows in its form again
    document.querySelectorAll('div.fichehalfleft table.tableforfield > tbody > tr').forEach(function(row) {
      var cells = row.children;
      if (cells.length < 2) {
        return;
      }

      var byKey = keys.some(function(key) {
        return !!row.querySelector(':scope > td[id^="project_extras_' + key + '_"]');
      });
      var byLabel = labels.indexOf(cells[0].textContent.trim()) !== -1;

      if (byKey || byLabel) {
        row.classList.add('reedcrm-banner-shown-row');
      }
    });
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
    link.setAttribute('aria-haspopup', 'dialog');
    link.setAttribute('aria-expanded', 'false');
    master.appendChild(link);

    if (empty) {
      master.classList.add('reedcrm-banner-contact-empty');
    }
  },

  /**
   * Open, or close, the panel of the "+ Contact" link: the existing contacts of the project then those of its third
   * party, read when clicked (the third party may have been changed in the card since the page loaded), and "New
   * contact" to type one. Without any existing contact, the fields unfold at once, as before.
   *
   * @param  {Event} event Click on the "+ Contact" link.
   * @return {void}
   */
  toggleContactPicker: function(event) {
    event.preventDefault();

    var self = window.reedcrm.projectBannerCard;
    var link = this;
    if (self.closeContactPicker() || link.classList.contains('is-busy')) {
      return;
    }
    link.classList.add('is-busy');

    $.ajax({
      url: window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=getoppcontacts'),
      type: 'POST',
      dataType: 'json',
      data: { token: $('input[name="token"]').val() || '', projectid: $('#reedcrm-inline-data').data('project-id') }
    }).done(function(response) {
      var column = link.closest('.reedcrm-banner-col-contact');
      if (!column || !response || !response.success || response.project.length + response.company.length === 0) {
        self.unfoldContact(link);
        return;
      }
      self.openContactPicker(link, column, response);
    }).fail(function() {
      self.unfoldContact(link);
    }).always(function() {
      link.classList.remove('is-busy');
    });
  },

  /**
   * Show the panel of the existing contacts under the "+ Contact" link, laid over what follows. Past a few contacts, a
   * search field on top filters them. The arrow keys go from one line to the next, Escape closes.
   *
   * @param  {Element} link     The "+ Contact" link.
   * @param  {Element} column   Contact column of the card, the panel is positioned in it.
   * @param  {Object}  contacts Answer of getoppcontacts: project and company (lists of id, name, detail), company_name.
   * @return {void}
   */
  openContactPicker: function(link, column, contacts) {
    var self   = window.reedcrm.projectBannerCard;
    var trans  = column.dataset;
    var panel  = $('<div class="reedcrm-banner-contact-picker" role="dialog"></div>').attr('aria-label', trans.transPick);
    var list   = $('<div class="reedcrm-banner-contact-picker-list"></div>');
    var groups = [[trans.transProject, contacts.project], [trans.transCompany.replace('%s', contacts.company_name), contacts.company]];

    groups.forEach(function(group) {
      if (group[1].length === 0) {
        return;
      }
      var section = $('<div class="reedcrm-banner-contact-picker-group"></div>');
      section.append($('<span class="reedcrm-banner-contact-picker-title"></span>').text(group[0]));
      group[1].forEach(function(contact) {
        var choice = $('<button type="button" class="reedcrm-banner-contact-choice"></button>').attr('data-contact-id', contact.id);
        choice.append($('<span class="reedcrm-banner-contact-choice-name"></span>').text(contact.name));
        if (contact.detail) {
          choice.append($('<span class="reedcrm-banner-contact-choice-detail"></span>').text(contact.detail));
        }
        section.append(choice);
      });
      list.append(section);
    });
    list.append($('<span class="reedcrm-banner-contact-picker-none" hidden></span>').text(trans.transNone));

    if (contacts.project.length + contacts.company.length > 6) {
      var search = $('<input type="search" class="reedcrm-banner-input reedcrm-banner-contact-picker-search" autocomplete="off">');
      search.attr({ placeholder: trans.transSearch, 'aria-label': trans.transSearch });
      search.on('input', function() {
        self.filterContactPicker(panel, this.value);
      });
      panel.append(search);
    }
    panel.append(list);
    panel.append($('<button type="button" class="reedcrm-banner-contact-new"><i class="fas fa-pen"></i></button>').append($('<span></span>').text(trans.transNew)));

    panel.css({ top: link.offsetTop + link.offsetHeight + 4, left: link.offsetLeft });
    column.appendChild(panel[0]);
    link.setAttribute('aria-expanded', 'true');
    self.picker = { panel: panel, link: link };

    panel.on('click', '.reedcrm-banner-contact-choice', function() {
      self.pickContact(this, link);
    });
    panel.on('click', '.reedcrm-banner-contact-new', function() {
      self.closeContactPicker();
      self.unfoldContact(link);
    });
    panel.on('keydown', function(e) {
      self.onContactPickerKey(e, panel, link);
    });
    // A click anywhere else closes it, the link itself toggles it
    $(document).on('mousedown.reedcrmContactPicker', function(e) {
      if (!panel[0].contains(e.target) && !link.contains(e.target)) {
        self.closeContactPicker();
      }
    });

    panel.find('input, button').first().trigger('focus');
  },

  /**
   * Keep the contacts whose name or detail holds the text typed, accents and case left aside.
   *
   * @param  {jQuery} panel Panel of the existing contacts.
   * @param  {string} text  Text typed in its search field.
   * @return {void}
   */
  filterContactPicker: function(panel, text) {
    var fold = function(value) {
      return value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    };
    var words = fold(text).split(/\s+/).filter(Boolean);

    panel.find('.reedcrm-banner-contact-picker-group').each(function() {
      var shown = 0;
      $(this).find('.reedcrm-banner-contact-choice').each(function() {
        var haystack = fold(this.textContent);
        var match    = words.every(function(word) {
          return haystack.indexOf(word) !== -1;
        });
        this.hidden = !match;
        shown += match ? 1 : 0;
      });
      this.hidden = shown === 0;
    });
    panel.find('.reedcrm-banner-contact-picker-none')[0].hidden = panel.find('.reedcrm-banner-contact-choice:not([hidden])').length > 0;
  },

  /**
   * Up and down go from a line of the panel to the next (search field, contacts shown, "New contact"), Escape closes it
   * and gives the focus back to the link.
   *
   * @param  {Event}   e     Key pressed in the panel.
   * @param  {jQuery}  panel Panel of the existing contacts.
   * @param  {Element} link  The "+ Contact" link.
   * @return {void}
   */
  onContactPickerKey: function(e, panel, link) {
    if (e.key === 'Escape') {
      e.preventDefault();
      window.reedcrm.projectBannerCard.closeContactPicker();
      link.focus();
      return;
    }
    if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') {
      return;
    }
    e.preventDefault();

    var lines = panel.find('.reedcrm-banner-contact-picker-search, .reedcrm-banner-contact-choice:not([hidden]), .reedcrm-banner-contact-new').toArray();
    var index = lines.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1);
    if (lines[index]) {
      lines[index].focus();
    }
  },

  /**
   * Close the panel of the existing contacts, when open.
   *
   * @return {boolean} True when a panel was open.
   */
  closeContactPicker: function() {
    var picker = window.reedcrm.projectBannerCard.picker;
    if (!picker) {
      return false;
    }
    picker.panel.remove();
    picker.link.setAttribute('aria-expanded', 'false');
    $(document).off('mousedown.reedcrmContactPicker');
    window.reedcrm.projectBannerCard.picker = null;

    return true;
  },

  /**
   * Take a contact of the panel as the contact of the opportunity: its name, phone and email fill the fields of the
   * card, which unfold (a contact of the third party gets linked to the project on the way).
   *
   * @param  {Element} choice Line of the contact in the panel.
   * @param  {Element} link   The "+ Contact" link.
   * @return {void}
   */
  pickContact: function(choice, link) {
    var self  = window.reedcrm.projectBannerCard;
    var panel = $(choice).closest('.reedcrm-banner-contact-picker');
    if (panel.hasClass('is-busy')) {
      return;
    }
    panel.addClass('is-busy');
    $(choice).addClass('is-saving').append('<i class="fas fa-spinner fa-spin"></i>');

    var fail = function(message) {
      panel.removeClass('is-busy');
      $(choice).removeClass('is-saving').find('.fa-spinner').remove();
      if ($.jnotify) {
        $.jnotify(message || 'Error', 'error', true);
      }
    };

    $.ajax({
      url: window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=pickoppcontact'),
      type: 'POST',
      dataType: 'json',
      data: {
        token: $('input[name="token"]').val() || '',
        projectid: $('#reedcrm-inline-data').data('project-id'),
        contactid: choice.getAttribute('data-contact-id')
      }
    }).done(function(response) {
      if (!response || !response.success) {
        fail(response && response.error);
        return;
      }
      self.closeContactPicker();

      var master = link.closest('.reedcrm-header-contact-master');
      Object.keys(response.values).forEach(function(field) {
        var value = response.values[field] || '';
        var span  = $(master).find('.inline-edit-contact[data-field="' + field + '"]');
        // The inline editor reads the values of the other fields with data(): both are kept in step
        span.attr('data-val', value).data('val', value);
        if (value !== '') {
          if (field === 'website') {
            value = value.replace(/^https?:\/\//, '');
          } else if (field === 'phone') {
            value = window.reedcrm.formatPhone(value);
          }
          span.text(value);
        }
      });
      master.classList.remove('reedcrm-banner-contact-empty');
    }).fail(function() {
      fail('');
    });
  },

  /**
   * Unfold the contact block and start the edit of its first field.
   *
   * @param  {Element} link The "+ Contact" link.
   * @return {void}
   */
  unfoldContact: function(link) {
    var master = link.closest('.reedcrm-header-contact-master');
    master.classList.remove('reedcrm-banner-contact-empty');

    // The fields just showed up: their width at rest is read before the name turns into an input
    window.reedcrm.projectBannerCard.holdFields();

    var first = master.querySelector('.inline-edit-contact[data-field="lastname"]');
    if (first) {
      $(first).trigger('click');
    }
  },

  /**
   * Edit the start and end dates in a small panel under them, one date a line: the two inputs side by side are wider
   * than the column. Enter or leaving both saves, Escape cancels.
   *
   * @param  {Event} event Click on the dates.
   * @return {void}
   */
  editDates: function(event) {
    var span = $(this);
    if (span.find('input').length) {
      return;
    }
    event.preventDefault();
    event.stopPropagation();

    var previous = span.html();
    var start    = $('<input type="date" class="reedcrm-banner-input reedcrm-banner-input-date">').val(span.attr('data-start'));
    var end      = $('<input type="date" class="reedcrm-banner-input reedcrm-banner-input-date">').val(span.attr('data-end'));
    var arrow    = function() {
      return $('<span class="reedcrm-banner-dates-sep">&rarr;</span>');
    };
    var done = false;

    span.append($('<span class="reedcrm-banner-dates-editor"></span>').append(
      $('<span></span>').text(span.attr('data-trans-start')), start,
      $('<span></span>').text(span.attr('data-trans-end')), end
    ));
    start.trigger('focus');

    var finish = function(save) {
      if (done) {
        return;
      }
      done = true;
      span.off('.reedcrmDates');

      var values = { date_start: start.val(), date_end: end.val() };
      if (!save || (values.date_start === span.attr('data-start') && values.date_end === span.attr('data-end'))) {
        span.html(previous);
        return;
      }

      window.reedcrm.projectBannerCard.save(span, 'updateoppdates', values, previous, function(response) {
        span.attr('data-start', response.start).attr('data-end', response.end);
        span.empty().append(document.createTextNode(response.start_formatted + ' '), arrow(), document.createTextNode(' ' + response.end_formatted));
      });
    };

    span.on('keydown.reedcrmDates', 'input', function(e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        finish(true);
      } else if (e.key === 'Escape') {
        finish(false);
      }
    });
    // Going from one date to the other keeps the edit open: only leaving both saves
    span.on('focusout.reedcrmDates', function(e) {
      if (e.relatedTarget && span[0].contains(e.relatedTarget)) {
        return;
      }
      finish(true);
    });
    span.on('click.reedcrmDates', 'input', function(e) {
      e.stopPropagation();
    });
  },

  /**
   * Save a field of the project edited in the card, through the same page as the other fields of the card.
   *
   * @param  {jQuery}   span      Value being edited.
   * @param  {string}   action    Action of the page.
   * @param  {Object}   data      Values sent.
   * @param  {string}   previous  Markup of the value before the edit, put back on failure.
   * @param  {Function} onSuccess Shows the saved value, given the response.
   * @return {void}
   */
  save: function(span, action, data, previous, onSuccess) {
    var flash = function(className) {
      span.addClass(className);
      setTimeout(function() {
        span.removeClass(className);
      }, 1500);
    };
    var fail = function(message) {
      span.html(previous);
      flash('reedcrm-banner-edit-failed');
      if (message && $.jnotify) {
        $.jnotify(message, 'error', true);
      }
    };

    span.html('<i class="fas fa-spinner fa-spin"></i>');

    $.ajax({
      url: window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=' + action),
      type: 'POST',
      dataType: 'json',
      data: $.extend({ token: $('input[name="token"]').val() || '', projectid: $('#reedcrm-inline-data').data('project-id') }, data),
      success: function(response) {
        if (response && response.success) {
          onSuccess(response);
          flash('reedcrm-banner-edit-saved');
        } else {
          fail(response && response.error);
        }
      },
      error: function() {
        fail('');
      }
    });
  }

};

$(document).ready(function() {
  window.reedcrm.projectBannerCard.init();
});
