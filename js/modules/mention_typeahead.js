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
 * \file    js/modules/mention_typeahead.js
 * \ingroup reedcrm
 * \brief   Inline typeahead of the eventPro forms (#851), in the fields carrying the class reedcrm-mention-field :
 *          "@" lists the colleagues and the contacts of the third party and of the project (ajax/eventpro_mentions.php),
 *          the one picked is written "@Full Name" and its id posted (mention_user_ids[] / mention_contact_ids[]) ;
 *          "/" lists the event types of the form and checks the one picked. The list opens under the caret and is
 *          driven by the keyboard (arrows, Enter or Tab, Escape) or by a click. The fields load with the modal content,
 *          the events are therefore delegated.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init mentionTypeahead JS
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Object}
 */
window.reedcrm.mentionTypeahead = window.reedcrm.mentionTypeahead || {};

/**
 * List being shown : field, trigger ("@" or "/"), range of the typed text, items and the active one. Null when closed
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {?Object}
 */
window.reedcrm.mentionTypeahead.state = null;

/**
 * People already fetched, by third party and project
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {Object}
 */
window.reedcrm.mentionTypeahead.cache = {};

/**
 * Element of the list, created on first use and appended to the body
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @type {?HTMLElement}
 */
window.reedcrm.mentionTypeahead.menu = null;

/**
 * Init
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @returns {void}
 */
window.reedcrm.mentionTypeahead.init = function() {
  var typeahead = window.reedcrm.mentionTypeahead;

  $(document).off('.reedcrmMention')
    .on('input.reedcrmMention click.reedcrmMention', '.reedcrm-mention-field', typeahead.refresh)
    .on('keyup.reedcrmMention', '.reedcrm-mention-field', function(event) {
      if (['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(event.key) !== -1) {
        typeahead.refresh.call(this);
      }
    })
    .on('blur.reedcrmMention', '.reedcrm-mention-field', function() {
      setTimeout(function() {
        if (typeahead.state && document.activeElement !== typeahead.state.field) {
          typeahead.close();
        }
      }, 150);
    });

  // Bound once on the document, in the capture phase : the keys driving the list must not reach the form (Enter posts
  // it) nor the modal (Escape closes it)
  if (!typeahead.listening) {
    typeahead.listening = true;
    document.addEventListener('keydown', typeahead.onKeydown, true);
    document.addEventListener('scroll', typeahead.position, true);
    window.addEventListener('resize', typeahead.position);
  }
};

/**
 * Text being typed after "@" or "/" right before the caret of a field
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {HTMLInputElement|HTMLTextAreaElement} field Field typed in
 * @return {?Object}                                    {trigger, query, start, end}, null when nothing is typed after a trigger
 */
window.reedcrm.mentionTypeahead.getTrigger = function(field) {
  var caret = field.selectionStart;
  if (caret === null || caret !== field.selectionEnd) {
    return null;
  }

  var before = field.value.slice(0, caret);

  // The word being typed first: "@Jean Martin /rdv" is a command typed after a mention. After a space or at the start
  // only: "18/08" or "and/or" are not a command
  var command = before.match(/(?:^|\s)\/([^\s/]{0,20})$/);
  if (command) {
    return {trigger: '/', query: command[1], start: caret - command[1].length - 1, end: caret};
  }

  // A name holds up to three words: "@Jean", "@Jean Pierre Martin"
  var mention = before.match(/(?:^|\s)@([^\n@/]{0,40})$/);
  if (mention && !/^\s/.test(mention[1]) && (mention[1].match(/\s/g) || []).length <= 2) {
    return {trigger: '@', query: mention[1], start: caret - mention[1].length - 1, end: caret};
  }

  return null;
};

/**
 * Text without accents nor case, to compare a query and a label
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} text Text
 * @return {String}      Text normalized
 */
window.reedcrm.mentionTypeahead.normalize = function(text) {
  return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
};

/**
 * Whether every word of the query starts a word of the label: "lau mag" finds "Laurent Magnin"
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} label Label of an item
 * @param  {String} query Text typed after the trigger
 * @return {Boolean}      True when the item matches
 */
window.reedcrm.mentionTypeahead.matches = function(label, query) {
  var normalize = window.reedcrm.mentionTypeahead.normalize;
  var words     = normalize(label).split(/[\s\-']+/);
  var tokens    = normalize(query).split(/\s+/).filter(Boolean);

  return tokens.every(function(token) {
    return words.some(function(word) {
      return word.indexOf(token) === 0;
    });
  });
};

/**
 * Labels of the list, printed by core/tpl/view/eventpro/eventpro_mention_config.tpl.php
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {String} key users, contacts or types
 * @return {String}     Label translated
 */
window.reedcrm.mentionTypeahead.label = function(key) {
  return $('.reedcrm-mention-config').first().data(key + '-label') || '';
};

/**
 * People of a form, fetched once per third party and project
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $form Form of the field
 * @return {Object}       Promise of the people [{type, id, label, detail}]
 */
window.reedcrm.mentionTypeahead.loadPeople = function($form) {
  var cache     = window.reedcrm.mentionTypeahead.cache;
  var socId     = parseInt($form.find('[name="socid"]').val(), 10) || 0;
  var projectId = parseInt($form.find('[name="project_id"]').val(), 10) || 0;
  var key       = socId + '|' + projectId;

  if (!cache[key]) {
    cache[key] = $.getJSON(window.reedcrm.moduleUrl('/ajax/eventpro_mentions.php'), {socid: socId, project_id: projectId})
      .then(function(response) {
        return response && response.success ? response.people : [];
      })
      .fail(function() {
        delete cache[key];
      });
  }

  return cache[key];
};

/**
 * Event types a "/" offers in a field: the type of the reminder in its title when the form has one, otherwise the type
 * chips of the form
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {HTMLElement} field Field typed in
 * @return {Array}             Items {kind: 'type', value, label, detail, icon, input}: the short name of the chip and
 *                             the full name of the type, both found by the query
 */
window.reedcrm.mentionTypeahead.getTypes = function(field) {
  var $form   = $(field).closest('form');
  var $chips  = $form.find('.reedcrm-reminder-type-choice');
  var $select = field.id === 'reminder_title' ? $form.find('select[name="reminder_actioncode"]') : $();
  var types   = [];

  var chipOf = function(value) {
    return $chips.has('input[value="' + value + '"]');
  };
  var add = function(value, label, detail, icon, input) {
    types.push({kind: 'type', value: value, label: label, detail: detail !== label ? detail : '', icon: icon || 'fas fa-tag', input: input});
  };

  if ($select.length) {
    $select.find('option').each(function() {
      if (this.value) {
        var $chip = chipOf(this.value);
        add(this.value, $(this).text().trim(), $chip.find('span').text().trim(), $chip.find('i').attr('class'), $select[0]);
      }
    });
  } else {
    $chips.each(function() {
      var $input = $(this).find('input[name="actioncode"]');
      add($input.val(), $(this).find('span').text().trim(), String($(this).data('keywords') || ''), $(this).find('i').attr('class'), $input[0]);
    });
  }

  return types;
};

/**
 * Open, update or close the list after a change of the field or of its caret
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @this   {HTMLInputElement|HTMLTextAreaElement}
 * @return {void}
 */
window.reedcrm.mentionTypeahead.refresh = function() {
  var typeahead = window.reedcrm.mentionTypeahead;
  var field     = this;
  var trigger   = typeahead.getTrigger(field);

  if (!trigger) {
    typeahead.close();
    return;
  }

  if (trigger.trigger === '/') {
    var types = typeahead.getTypes(field).filter(function(type) {
      return typeahead.matches(type.label + ' ' + type.detail, trigger.query);
    });
    typeahead.open(field, trigger, types.length ? [{kind: 'group', label: typeahead.label('types')}].concat(types) : []);
    return;
  }

  typeahead.loadPeople($(field).closest('form')).then(function(people) {
    // The answer may come after the field changed: the text before the caret is read again
    var current = typeahead.getTrigger(field);
    if (!current || current.trigger !== '@' || document.activeElement !== field) {
      return;
    }

    var query = current.query;
    // A name just picked is followed by a space: the list does not open again on it
    var picked = /\s$/.test(query) && people.some(function(person) {
      return typeahead.normalize(person.label) === typeahead.normalize(query.trim());
    });

    var items = [];
    if (!picked) {
      ['user', 'contact'].forEach(function(type) {
        var found = people.filter(function(person) {
          return person.type === type && typeahead.matches(person.label, query);
        }).slice(0, type === 'user' ? 6 : 5);
        if (found.length) {
          items.push({kind: 'group', label: typeahead.label(type === 'user' ? 'users' : 'contacts')});
          found.forEach(function(person) {
            items.push({kind: 'person', type: person.type, id: person.id, label: person.label, detail: person.detail, icon: type === 'user' ? 'fas fa-user' : 'fas fa-address-book'});
          });
        }
      });
    }
    typeahead.open(field, current, items);
  });
};

/**
 * Show the list of a field, the first item active
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {HTMLElement} field   Field typed in
 * @param  {Object}      trigger Trigger found before the caret
 * @param  {Array}       items   Group titles and items, in order
 * @return {void}
 */
window.reedcrm.mentionTypeahead.open = function(field, trigger, items) {
  var typeahead  = window.reedcrm.mentionTypeahead;
  var selectable = items.filter(function(item) {
    return item.kind !== 'group';
  });

  if (!selectable.length) {
    typeahead.close();
    return;
  }

  typeahead.state = {field: field, trigger: trigger.trigger, start: trigger.start, end: trigger.end, items: selectable, active: 0};

  var menu = typeahead.getMenu();
  var $menu = $(menu).empty();
  var index = 0;
  items.forEach(function(item) {
    if (item.kind === 'group') {
      $menu.append($('<div class="reedcrm-mention-menu__group">').text(item.label));
      return;
    }
    var $item = $('<div class="reedcrm-mention-item" role="option">').attr('data-index', index);
    $item.append($('<i>').attr('class', item.icon));
    $item.append($('<span class="reedcrm-mention-item__label">').text(item.label));
    if (item.detail) {
      $item.append($('<span class="reedcrm-mention-item__detail">').text(item.detail));
    }
    $menu.append($item);
    index++;
  });

  typeahead.highlight();
  menu.classList.add('is-open');
  typeahead.position();
};

/**
 * Element of the list, created once: picking an item on a press keeps the focus in the field
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @return {HTMLElement} Element of the list
 */
window.reedcrm.mentionTypeahead.getMenu = function() {
  var typeahead = window.reedcrm.mentionTypeahead;

  if (!typeahead.menu) {
    var menu = document.createElement('div');
    menu.className = 'reedcrm-mention-menu';
    menu.setAttribute('role', 'listbox');

    var onPress = function(event) {
      event.preventDefault();
      var item = event.target.closest('.reedcrm-mention-item');
      if (item) {
        typeahead.select(parseInt(item.getAttribute('data-index'), 10));
      }
    };
    // On the element itself, not on the document where Chrome makes a touch listener passive
    menu.addEventListener('mousedown', onPress);
    menu.addEventListener('touchstart', onPress, {passive: false});

    document.body.appendChild(menu);
    typeahead.menu = menu;
  }

  return typeahead.menu;
};

/**
 * Mark the active item
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @return {void}
 */
window.reedcrm.mentionTypeahead.highlight = function() {
  var state = window.reedcrm.mentionTypeahead.state;
  $(window.reedcrm.mentionTypeahead.menu).find('.reedcrm-mention-item').each(function() {
    this.classList.toggle('is-active', state !== null && parseInt(this.getAttribute('data-index'), 10) === state.active);
  });
};

/**
 * Place the list under the caret, above it when there is no room below
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @return {void}
 */
window.reedcrm.mentionTypeahead.position = function() {
  var typeahead = window.reedcrm.mentionTypeahead;
  var state     = typeahead.state;
  if (!state || !typeahead.menu) {
    return;
  }

  var caret = typeahead.caretRect(state.field, state.start);
  var menu  = typeahead.menu;
  var left  = Math.max(8, Math.min(caret.left, window.innerWidth - menu.offsetWidth - 8));
  var top   = caret.top + caret.height + 4;
  if (top + menu.offsetHeight > window.innerHeight - 8 && caret.top - menu.offsetHeight - 4 > 8) {
    top = caret.top - menu.offsetHeight - 4;
  }

  menu.style.left = left + 'px';
  menu.style.top  = top + 'px';
};

/**
 * Position of a character of a field in the window, measured on a hidden copy of the field
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {HTMLInputElement|HTMLTextAreaElement} field    Field
 * @param  {Number}                               position Index of the character
 * @return {Object}                                        {left, top, height} in pixels of the window
 */
window.reedcrm.mentionTypeahead.caretRect = function(field, position) {
  var style      = window.getComputedStyle(field);
  var isTextarea = field.nodeName === 'TEXTAREA';
  var mirror     = document.createElement('div');
  var properties = ['boxSizing', 'width', 'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'fontStyle', 'fontVariant', 'fontWeight', 'fontSize', 'lineHeight', 'fontFamily', 'letterSpacing', 'wordSpacing', 'textIndent', 'textTransform', 'tabSize'];

  properties.forEach(function(property) {
    mirror.style[property] = style[property];
  });
  mirror.style.position   = 'absolute';
  mirror.style.visibility = 'hidden';
  mirror.style.top        = '0';
  mirror.style.left       = '-9999px';
  mirror.style.overflow   = 'hidden';
  mirror.style.whiteSpace = isTextarea ? 'pre-wrap' : 'pre';
  mirror.style.wordWrap   = 'break-word';
  mirror.textContent      = field.value.slice(0, position);

  var marker = document.createElement('span');
  marker.textContent = '@';
  mirror.appendChild(marker);
  document.body.appendChild(mirror);

  var rect       = field.getBoundingClientRect();
  var lineHeight = parseFloat(style.lineHeight) || parseFloat(style.fontSize) * 1.2;
  var left       = rect.left + marker.offsetLeft - field.scrollLeft;
  var top        = rect.top + marker.offsetTop - field.scrollTop;
  document.body.removeChild(mirror);

  // A text scrolled out of the field: the list stays along the field
  return {
    left: Math.min(Math.max(left, rect.left), rect.right - 16),
    top: Math.min(Math.max(top, rect.top), rect.bottom - lineHeight),
    height: lineHeight
  };
};

/**
 * Keys driving the open list: arrows move, Enter or Tab picks, Escape closes
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {KeyboardEvent} event Key pressed
 * @return {void}
 */
window.reedcrm.mentionTypeahead.onKeydown = function(event) {
  var typeahead = window.reedcrm.mentionTypeahead;
  var state     = typeahead.state;
  if (!state || event.target !== state.field || event.isComposing) {
    return;
  }

  var count   = state.items.length;
  var handled = true;
  if (event.key === 'ArrowDown') {
    state.active = (state.active + 1) % count;
    typeahead.highlight();
  } else if (event.key === 'ArrowUp') {
    state.active = (state.active - 1 + count) % count;
    typeahead.highlight();
  } else if (event.key === 'Enter' || event.key === 'Tab') {
    typeahead.select(state.active);
  } else if (event.key === 'Escape') {
    typeahead.close();
  } else {
    handled = false;
  }

  if (handled) {
    event.preventDefault();
    event.stopPropagation();
  }
};

/**
 * Pick an item: a person is written "@Full Name " and its id posted with the form, a type is checked and its "/" text
 * removed
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {Number} index Index of the item among the selectable ones
 * @return {void}
 */
window.reedcrm.mentionTypeahead.select = function(index) {
  var typeahead = window.reedcrm.mentionTypeahead;
  var state     = typeahead.state;
  var item      = state ? state.items[index] : null;
  if (!item) {
    return;
  }

  var field  = state.field;
  var value  = field.value;
  var insert = item.kind === 'person' ? '@' + item.label + ' ' : '';

  field.value = value.slice(0, state.start) + insert + value.slice(state.end);
  field.focus();
  field.setSelectionRange(state.start + insert.length, state.start + insert.length);
  typeahead.close();

  if (item.kind === 'person') {
    var $form = $(field).closest('form');
    var name  = item.type === 'user' ? 'mention_user_ids[]' : 'mention_contact_ids[]';
    if (!$form.find('input[name="' + name + '"][value="' + item.id + '"]').length) {
      $form.append($('<input type="hidden">').attr('name', name).val(item.id));
    }
    return;
  }

  var $input = $(item.input);
  if ($input.is('select')) {
    $input.val(item.value).trigger('change');
    typeahead.flash($input.next('.select2').length ? $input.next('.select2') : $input);
  } else {
    $input.prop('checked', true).trigger('change');
    typeahead.flash($input.closest('label'));
  }
};

/**
 * Show briefly the type the "/" just checked
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @param  {jQuery} $element Element to light up
 * @return {void}
 */
window.reedcrm.mentionTypeahead.flash = function($element) {
  $element.removeClass('reedcrm-mention-flash');
  // Reflow, so the animation plays again on a second pick
  $element[0].getBoundingClientRect();
  $element.addClass('reedcrm-mention-flash');
  setTimeout(function() {
    $element.removeClass('reedcrm-mention-flash');
  }, 900);
};

/**
 * Close the list
 *
 * @memberof ReedCRM_MentionTypeahead
 *
 * @since   23.4.0
 * @version 23.4.0
 *
 * @return {void}
 */
window.reedcrm.mentionTypeahead.close = function() {
  window.reedcrm.mentionTypeahead.state = null;
  if (window.reedcrm.mentionTypeahead.menu) {
    window.reedcrm.mentionTypeahead.menu.classList.remove('is-open');
  }
};
