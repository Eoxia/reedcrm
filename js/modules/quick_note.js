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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

"use strict";

/**
 * \file    js/modules/quick_note.js
 * \ingroup reedcrm
 * \brief   Quick note of the cards (#638): a plain click on the Notes tab of the card opens, under the tab,
 *          the panel printed by reedcrm_quick_note.tpl.php instead of the Notes page; the line typed there
 *          is added to the note without leaving the card. A click with Ctrl, Cmd, Shift or the middle
 *          button, and the link of the panel, still open the Notes page.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init quickNote JS
 *
 * The object is kept when it already exists : the file is both bundled in reedcrm.min.js and
 * loaded on its own by the template on the cards the bundle never reaches, so it can run twice.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Object}
 */
window.reedcrm.quickNote = window.reedcrm.quickNote || {};

/**
 * Whether the tab has already been hooked on this page
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {Boolean}
 */
window.reedcrm.quickNote.mounted = window.reedcrm.quickNote.mounted || false;

/**
 * Key of the note opened last, kept by the browser for the next card
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @type {String}
 */
window.reedcrm.quickNote.storageKey = 'reedcrm.quickNote.kind';

/**
 * Init
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @returns {void}
 */
window.reedcrm.quickNote.init = function () {
  var panel = document.getElementById('reedcrm-quick-note');
  if (!panel || window.reedcrm.quickNote.mounted) {
    return;
  }

  // Already on the Notes page, the one a call list shows with show=notes: its editor is right there
  if (window.reedcrm.quickNote.isNoteUrl(panel, window.location.href)) {
    return;
  }

  var tab = window.reedcrm.quickNote.findTab(panel);
  if (!tab) {
    // No Notes tab on this card (MAIN_DISABLE_NOTES_TAB): nothing opens the panel
    return;
  }
  window.reedcrm.quickNote.mounted = true;

  // Out of the flow of the footer, so that the panel can sit under the tab
  document.body.appendChild(panel);
  tab.setAttribute('aria-haspopup', 'dialog');
  tab.setAttribute('aria-expanded', 'false');
  tab.setAttribute('title', panel.dataset.transTabHint);

  window.reedcrm.quickNote.select(panel, window.reedcrm.quickNote.storedKind(panel));
  window.reedcrm.quickNote.event(panel, tab);
};

/**
 * Whether an URL leads to the Notes page of the object: same page, and every parameter of the Notes URL with the
 * same value. The id alone tells nothing on a card whose Notes tab is a view of the card itself (show=notes).
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {String}  href  URL to check
 * @return {Boolean}
 */
window.reedcrm.quickNote.isNoteUrl = function (panel, href) {
  var target = new URL(panel.dataset.noteUrl, window.location.href);
  var url    = new URL(href, window.location.href);

  var same   = url.pathname === target.pathname;

  target.searchParams.forEach(function (value, key) {
    same = same && url.searchParams.get(key) === value;
  });

  return same;
};

/**
 * The Notes tab of the card: the tab whose link goes to the Notes page of the object.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @return {Element|null}  Link of the tab
 */
window.reedcrm.quickNote.findTab = function (panel) {
  var links = document.querySelectorAll('.tabs a.tab, a.tab');

  for (var i = 0; i < links.length; i++) {
    if (window.reedcrm.quickNote.isNoteUrl(panel, links[i].href)) {
      return links[i];
    }
  }

  return null;
};

/**
 * Note to show when the panel opens: the one used last, when this card has it.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @return {String}        public or private
 */
window.reedcrm.quickNote.storedKind = function (panel) {
  var kind = 'public';
  try {
    kind = window.localStorage.getItem(window.reedcrm.quickNote.storageKey) || 'public';
  } catch (e) {
    // Storage refused by the browser: the public note, as on the Notes tab
  }

  return panel.querySelector('.reedcrm-quick-note-view[data-kind="' + kind + '"]') ? kind : 'public';
};

/**
 * Wire the tab, the switch between the notes and the form.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @return {void}
 */
window.reedcrm.quickNote.event = function (panel, tab) {
  var $panel = $(panel);

  tab.addEventListener('click', function (event) {
    // Ctrl, Cmd, Shift or the middle button: the Notes page, in a new tab or not, as before
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
      return;
    }
    event.preventDefault();
    window.reedcrm.quickNote.toggle(panel, tab);
  });

  $panel.on('click', '.reedcrm-quick-note-kind', function () {
    window.reedcrm.quickNote.select(panel, this.dataset.kind);
    try {
      window.localStorage.setItem(window.reedcrm.quickNote.storageKey, this.dataset.kind);
    } catch (e) {
      // Not remembered, nothing else changes
    }
    $panel.find('.reedcrm-quick-note-text').trigger('focus');
  });

  $panel.on('click', '.reedcrm-quick-note-close', function () {
    window.reedcrm.quickNote.close(panel, tab);
  });

  $panel.on('input', '.reedcrm-quick-note-text', function () {
    $panel.find('.reedcrm-quick-note-submit').prop('disabled', this.value.trim() === '');
    $panel.find('.reedcrm-quick-note-error').prop('hidden', true);
  });

  // Ctrl+Enter (Cmd+Enter on a Mac) adds the line, Enter alone goes to the next line of the note
  $panel.on('keydown', '.reedcrm-quick-note-text', function (event) {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
      event.preventDefault();
      $(this).closest('form').trigger('submit');
    }
  });

  $panel.on('submit', '.reedcrm-quick-note-form', function (event) {
    event.preventDefault();
    window.reedcrm.quickNote.save(panel, tab);
  });

  // Escape or a click elsewhere closes the panel; a line being typed is kept for the next opening
  $(document).on('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) {
      window.reedcrm.quickNote.close(panel, tab);
      tab.focus();
    }
  });

  $(document).on('mousedown', function (event) {
    if (!panel.hidden && !panel.contains(event.target) && !tab.contains(event.target)) {
      window.reedcrm.quickNote.close(panel, tab);
    }
  });

  // Placed in pixels under the tab: a resized window would leave it elsewhere
  $(window).on('resize', function () {
    if (!panel.hidden) {
      window.reedcrm.quickNote.position(panel, tab);
    }
  });
};

/**
 * Show one of the notes in the panel.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {String}  kind  public or private
 * @return {void}
 */
window.reedcrm.quickNote.select = function (panel, kind) {
  var $panel = $(panel);

  $panel.attr('data-kind', kind);
  $panel.find('.reedcrm-quick-note-kind').each(function () {
    var on = this.dataset.kind === kind;
    $(this).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
  });
  $panel.find('.reedcrm-quick-note-view').each(function () {
    this.hidden = this.dataset.kind !== kind;
  });

  window.reedcrm.quickNote.scrollToEnd(panel);
};

/**
 * Open the panel under the tab, or close it when it is open.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @return {void}
 */
window.reedcrm.quickNote.toggle = function (panel, tab) {
  if (!panel.hidden) {
    window.reedcrm.quickNote.close(panel, tab);
    return;
  }

  panel.hidden = false;
  window.reedcrm.quickNote.position(panel, tab);
  $(tab).closest('div.tab').addClass('reedcrm-quick-note-tab-open');
  tab.setAttribute('aria-expanded', 'true');
  window.reedcrm.quickNote.scrollToEnd(panel);

  $(panel).find('.reedcrm-quick-note-text').trigger('focus');
};

/**
 * Put the panel right under the tab, kept inside the window.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @return {void}
 */
window.reedcrm.quickNote.position = function (panel, tab) {
  var anchor = tab.closest('div.tab') || tab;
  var rect   = anchor.getBoundingClientRect();
  var width  = panel.offsetWidth;
  var left   = Math.min(rect.left, document.documentElement.clientWidth - width - 8);

  panel.style.top  = (rect.bottom + window.scrollY + 2) + 'px';
  panel.style.left = (Math.max(8, left) + window.scrollX) + 'px';
};

/**
 * Close the panel.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @return {void}
 */
window.reedcrm.quickNote.close = function (panel, tab) {
  panel.hidden = true;
  $(tab).closest('div.tab').removeClass('reedcrm-quick-note-tab-open');
  tab.setAttribute('aria-expanded', 'false');
};

/**
 * Scroll the note shown to its end: the last lines are the ones that matter.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @return {void}
 */
window.reedcrm.quickNote.scrollToEnd = function (panel) {
  var content = panel.querySelector('.reedcrm-quick-note-view:not([hidden]) .reedcrm-quick-note-content');
  if (content) {
    content.scrollTop = content.scrollHeight;
  }
};

/**
 * Add the typed line to the note shown, then show the note as saved.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @return {void}
 */
window.reedcrm.quickNote.save = function (panel, tab) {
  var $panel  = $(panel);
  var $text   = $panel.find('.reedcrm-quick-note-text');
  var $submit = $panel.find('.reedcrm-quick-note-submit');
  var $error  = $panel.find('.reedcrm-quick-note-error');
  var text    = $text.val().trim();

  if (text === '' || $submit.hasClass('is-saving')) {
    return;
  }

  $submit.addClass('is-saving').prop('disabled', true);
  $error.prop('hidden', true);

  $.ajax({
    url: panel.dataset.url,
    method: 'POST',
    dataType: 'json',
    data: {
      action: 'addnote',
      token: panel.dataset.token,
      element: panel.dataset.element,
      id: panel.dataset.id,
      kind: panel.getAttribute('data-kind'),
      text: text
    }
  }).done(function (response) {
    if (!response || !response.success) {
      $error.text(response && response.error ? response.error : panel.dataset.transNetworkError).prop('hidden', false);
      $submit.prop('disabled', false);
      return;
    }

    $text.val('');
    window.reedcrm.quickNote.render(panel, tab, response);

    // A short confirmation in place of the shortcut hint
    var $hint = $panel.find('.reedcrm-quick-note-hint');
    var hint  = $hint.data('hint') || $hint.text();
    $hint.data('hint', hint).text(panel.dataset.transAdded).addClass('is-done');
    setTimeout(function () {
      $hint.text(hint).removeClass('is-done');
    }, 2000);
  }).fail(function (xhr) {
    // 403: the injection protection of main.inc.php refused the text (<script>, <style>...), sending it again changes nothing
    $error.text(xhr.status === 403 ? panel.dataset.transRefused : panel.dataset.transNetworkError).prop('hidden', false);
    $submit.prop('disabled', false);
  }).always(function () {
    $submit.removeClass('is-saving');
    $text.trigger('focus');
  });
};

/**
 * Show a note as the server sent it back, with its count, and the badge of the Notes tab.
 *
 * @memberof ReedCRM_QuickNote
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {Element} panel The quick note panel
 * @param  {Element} tab   Link of the Notes tab
 * @param  {Object}  state kind, html, count and tabcount, as ajax/quick_note.php sends them
 * @return {void}
 */
window.reedcrm.quickNote.render = function (panel, tab, state) {
  var $view    = $(panel).find('.reedcrm-quick-note-view[data-kind="' + state.kind + '"]');
  var $content = $view.find('.reedcrm-quick-note-content');

  // Safe HTML built by the server with dolPrintHTML(), the same as the Notes tab prints
  $content.html(state.html).prop('hidden', state.html === '');
  $view.find('.reedcrm-quick-note-nothing').prop('hidden', state.html !== '');
  window.reedcrm.quickNote.scrollToEnd(panel);

  $(panel).find('.reedcrm-quick-note-kind[data-kind="' + state.kind + '"] .reedcrm-quick-note-count')
    .text(state.count).prop('hidden', !state.count);

  // Badge of the tab, as the head of the card prints it
  var $badge = $(tab).find('.badge');
  if (state.tabcount > 0 && !$badge.length) {
    $badge = $('<span class="badge marginleftonlyshort"></span>').appendTo(tab);
  }
  $badge.text(state.tabcount);
};

// Auto-initialize on document ready
jQuery(document).ready(function () {
  window.reedcrm.quickNote.init();
});
