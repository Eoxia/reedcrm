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
 * \file    js/modules/pwa_nav.js
 * \ingroup reedcrm
 * \brief   PWA bottom nav: sideways scroll of the items + red badges
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

window.reedcrm.pwaNav = {};

/**
 * Init
 *
 * @returns {void}
 */
window.reedcrm.pwaNav.init = function () {
  window.reedcrm.pwaNav.event();
  window.reedcrm.pwaNav.showActiveItem();
  window.reedcrm.pwaNav.updateFades();
};

/**
 * Bind events
 *
 * Bound on the bar itself: scroll does not bubble, and browsers make the wheel
 * listeners of the document passive, which forbids preventDefault().
 *
 * @returns {void}
 */
window.reedcrm.pwaNav.event = function () {
  $('.pwa-nav-scroll').on('scroll', window.reedcrm.pwaNav.updateFades);
  $('.pwa-nav-scroll').on('wheel', window.reedcrm.pwaNav.scrollWithWheel);
  $(window).on('load resize', window.reedcrm.pwaNav.updateFades);
};

/**
 * Center the item of the current page, which may be out of sight on a narrow screen.
 *
 * @returns {void}
 */
window.reedcrm.pwaNav.showActiveItem = function () {
  var $bar    = $('.pwa-nav-scroll');
  var $active = $bar.find('.pwa-nav-item.active');
  if (!$active.length) {
    return;
  }

  var offset = $active.offset().left - $bar.offset().left;
  $bar.scrollLeft($bar.scrollLeft() + offset - ($bar.outerWidth() - $active.outerWidth()) / 2);
};

/**
 * Fade the edges of the bar behind which items are still hidden.
 *
 * @returns {void}
 */
window.reedcrm.pwaNav.updateFades = function () {
  var bar = $('.pwa-nav-scroll')[0];
  if (!bar) {
    return;
  }

  // scrollLeft is fractional on zoomed screens, hence the 1px tolerance
  var hiddenRight = bar.scrollWidth - bar.clientWidth - bar.scrollLeft;
  $('.pwa-bottom-nav').toggleClass('has-more-left', bar.scrollLeft > 1).toggleClass('has-more-right', hiddenRight > 1);
};

/**
 * Scroll the bar sideways with the vertical wheel of a mouse.
 *
 * @param  {Event} e Wheel event
 * @returns {void}
 */
window.reedcrm.pwaNav.scrollWithWheel = function (e) {
  var wheel = e.originalEvent;
  if (this.scrollWidth <= this.clientWidth || Math.abs(wheel.deltaX) >= Math.abs(wheel.deltaY)) {
    return;
  }

  e.preventDefault();
  this.scrollLeft += wheel.deltaY;
};

/**
 * Show, update or remove the red badge of a nav item.
 *
 * Mirrors reedcrm_pwa_nav_badge_html() (lib/reedcrm_pwa_nav.lib.php).
 *
 * @param  {string} slug  Nav item slug (data-nav-slug)
 * @param  {number} count Counter value, 0 removes the badge
 * @returns {void}
 */
window.reedcrm.pwaNav.setBadge = function (slug, count) {
  $('.pwa-nav-item[data-nav-slug="' + slug + '"]').each(function () {
    var $badge = $(this).find('.pwa-nav-badge');
    if (count <= 0) {
      $badge.remove();
      return;
    }
    if (!$badge.length) {
      $badge = $('<span>', {'class': 'pwa-nav-badge'}).appendTo(this);
    }
    $badge.text(count > 99 ? '99+' : count);
  });
};
