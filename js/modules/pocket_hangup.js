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

/**
 * \file    js/modules/pocket_hangup.js
 * \ingroup reedcrm
 * \brief   Place the Pocket hang up chip in the call list or relaunch block of a card for module ReedCRM
 */

'use strict';

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * The chip is printed server side next to the title of the banner, because that is the only slot a
 * card offers. It belongs with the other telephone actions of the card: in the call list block when
 * the card has one (proposal, invoice), else in the relaunch block (thirdparty, project card), and a
 * card with neither keeps it next to its title. The relaunch block is printed hidden at the bottom of
 * the page and teleported into the header by its own script, so the final place can only be settled
 * here, once that block has landed.
 */
window.reedcrm.pocketHangup = {

  // The relaunch block is teleported on a timer, give it room without watching the page forever
  watchDuration: 5000,

  // Blocks the chip may join, in the order they are preferred
  hostSelector: '.reedcrm-add-to-call-list-wrapper, .reedcrm-header-relaunch-master',

  init: function() {
    if (!window.reedcrm.pocketHangup.chip()) {
      return;
    }

    if (window.reedcrm.pocketHangup.place()) {
      return;
    }

    window.reedcrm.pocketHangup.watch();
  },

  /**
   * The chip, as long as it still is where the server printed it.
   *
   * @return {Element|null} Chip to move, null when there is none or it was already moved.
   */
  chip: function() {
    var chip = document.querySelector('a.reedcrm-pocket-hangup-button');

    return chip && !chip.closest(window.reedcrm.pocketHangup.hostSelector) ? chip : null;
  },

  /**
   * The call list block of the card, or its relaunch block once it left the hidden row it is printed in.
   *
   * The call list block of the project card sits in the status column, a soft button beside the badge
   * with no room for a second one: the relaunch block of that card, among the actions of the card,
   * takes the chip there.
   *
   * @return {Element|null} Block the chip joins, null while none has landed.
   */
  host: function() {
    var callList = document.querySelector('.reedcrm-add-to-call-list-wrapper');
    if (callList && !callList.closest('.statusref')) {
      return callList;
    }

    var relaunch = document.querySelector('.reedcrm-header-relaunch-master');

    return relaunch && !relaunch.closest('#reedcrm-relaunch-row-hidden') ? relaunch : null;
  },

  /**
   * Move the chip at the end of its block, behind a separator.
   *
   * @return {boolean} True once the chip was moved, false while the block is not there yet.
   */
  place: function() {
    var host = window.reedcrm.pocketHangup.host();
    var chip = window.reedcrm.pocketHangup.chip();

    if (!host || !chip) {
      return false;
    }

    var separator = document.createElement('span');

    separator.className = 'reedcrm-pocket-hangup-separator';
    // Lets the block send the button to a line of its own on a narrow screen
    host.classList.add('reedcrm-pocket-hangup-host');
    host.appendChild(separator);
    host.appendChild(chip);

    return true;
  },

  /**
   * Wait for the block of the chip to land, then place the chip.
   *
   * @return {void}
   */
  watch: function() {
    var observer = new MutationObserver(function() {
      if (window.reedcrm.pocketHangup.place()) {
        observer.disconnect();
      }
    });

    observer.observe(document.body, {childList: true, subtree: true});

    window.setTimeout(function() {
      observer.disconnect();
    }, window.reedcrm.pocketHangup.watchDuration);
  }

};

$(document).ready(function() {
  window.reedcrm.pocketHangup.init();
});
