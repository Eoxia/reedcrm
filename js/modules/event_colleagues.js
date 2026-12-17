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
 * \file    js/modules/event_colleagues.js
 * \ingroup reedcrm
 * \brief   Adds the colleagues assigned to each event of the Dolibarr timelines (#851): show_actions_messaging() only
 *          shows the owner and the contacts, a colleague mentioned with "@" looked forgotten. Their names come from
 *          ajax/event_colleagues.php.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Init eventColleagues JS
 * The object is kept when it already exists : the file is both bundled in reedcrm.min.js and loaded on its own by the
 * template on the pages the bundle never reaches, so it can run twice.
 *
 * @memberof ReedCRM_EventColleagues
 *
 * @type {Object}
 */
window.reedcrm.eventColleagues = window.reedcrm.eventColleagues || {started: false};

/**
 * Events asked per request, their ids travel in the URL
 *
 * @memberof ReedCRM_EventColleagues
 *
 * @type {Number}
 */
window.reedcrm.eventColleagues.chunkSize = 200;

/**
 * Init: ask for the colleagues of every event of the timeline, once per page
 *
 * @memberof ReedCRM_EventColleagues
 *
 * @returns {void}
 */
window.reedcrm.eventColleagues.init = function() {
  const items = {};

  $('.timeline > li > .timeline-item').each(function() {
    const href  = $(this).find('.timeline-header-action2 a[href*="/comm/action/card.php"]').attr('href') || '';
    const match = href.match(/[?&]id=(\d+)/);
    if (match) {
      items[match[1]] = $(this);
    }
  });

  // The URL is printed by the template, the bundle alone builds it
  const ids = Object.keys(items);
  const url = $('#reedcrm-event-colleagues-config').attr('data-url') || (window.reedcrm.moduleUrl ? window.reedcrm.moduleUrl('/ajax/event_colleagues.php') : '');
  if (window.reedcrm.eventColleagues.started || !ids.length || !url) {
    return;
  }
  window.reedcrm.eventColleagues.started = true;

  for (let i = 0; i < ids.length; i += window.reedcrm.eventColleagues.chunkSize) {
    const chunk = ids.slice(i, i + window.reedcrm.eventColleagues.chunkSize);
    $.getJSON(url, {ids: chunk.join(',')}, function(response) {
      if (response && response.success) {
        $.each(response.colleagues, function(id, colleagues) {
          window.reedcrm.eventColleagues.render(items[id], response.label, colleagues);
        });
      }
    });
  }
};

/**
 * Write the colleagues in the footer of an event, after its contacts and before its documents
 *
 * @memberof ReedCRM_EventColleagues
 *
 * @param  {jQuery} $item      Event of the timeline
 * @param  {String} label      Label of the line
 * @param  {String} colleagues Links to the colleagues (HTML of User::getNomUrl())
 * @returns {void}
 */
window.reedcrm.eventColleagues.render = function($item, label, colleagues) {
  if (!$item) {
    return;
  }

  let $footer = $item.children('.timeline-footer');
  if (!$footer.length) {
    $footer = $('<div class="timeline-footer"></div>').appendTo($item);
  }

  const $line      = $('<div class="reedcrm-event-colleagues"></div>').text(label + ' : ').append(colleagues);
  const $documents = $footer.children('.timeline-documents-container').first();
  if ($documents.length) {
    $line.insertBefore($documents);
  } else {
    $line.appendTo($footer);
  }
};

jQuery(document).ready(function() {
  window.reedcrm.eventColleagues.init();
});
