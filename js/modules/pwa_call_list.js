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
 * \file    js/modules/pwa_call_list.js
 * \ingroup reedcrm
 * \brief   PWA call list view: copy phone number to clipboard with visual feedback, log the call, unlink a line, counters and nav badge sync.
 *          Scrolling goes from one call to the next, see .pwa-call-snap in css/scss/pages/_pwa-call-list.scss.
 */

if (!window.reedcrm) {
  window.reedcrm = {};
}

window.reedcrm.pwaCallList = {};

/**
 * Last move of the wheel, and time until which the next ones are ignored, see onWheel()
 */
window.reedcrm.pwaCallList.wheel = {lastEvent: 0, lastDelta: 0, lockedUntil: 0};

/**
 * Init
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.init = function () {
  window.reedcrm.pwaCallList.event();
  window.reedcrm.pwaCallList.watchToCallCount();
  window.reedcrm.pwaCallList.refreshSnap();
};

/**
 * Make the page scroll call by call as soon as the list holds two of them.
 *
 * The height of the last card is handed to the stylesheet, which leaves below it the room it needs
 * to reach the top of the screen like the others.
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.refreshSnap = function () {
  var $cards = $('.pwa-call-list-container .pwa-call-card');
  $('html').toggleClass('pwa-call-snap', $cards.length > 1);
  if ($cards.length) {
    $('.pwa-call-list-container')[0].style.setProperty('--pwa-call-last-height', $cards.last().outerHeight() + 'px');
  }
};

/**
 * Go to the next or previous call on a notch of the mouse wheel. The snapping of the browser is enough for
 * a finger, but a single notch is too short for it: it would come back to the same call.
 *
 * A call higher than the screen first scrolls normally up to its end.
 *
 * @param  {WheelEvent} e Wheel event
 * @returns {void}
 */
window.reedcrm.pwaCallList.onWheel = function (e) {
  var root = document.documentElement;
  if (e.ctrlKey || !e.deltaY || Math.abs(e.deltaX) > Math.abs(e.deltaY) || !root.classList.contains('pwa-call-snap')) {
    return;
  }

  // The inertia of a touchpad keeps sending shorter and shorter moves: they belong to the same gesture
  var wheel     = window.reedcrm.pwaCallList.wheel;
  var now       = Date.now();
  var delta     = Math.abs(e.deltaY);
  var isInertia = now - wheel.lastEvent < 150 && delta < wheel.lastDelta;
  wheel.lastEvent = now;
  wheel.lastDelta = delta;
  if (now < wheel.lockedUntil || isInertia) {
    e.preventDefault();
    return;
  }

  var isDown    = e.deltaY > 0;
  var rootStyle = window.getComputedStyle(root);
  var top       = parseFloat(rootStyle.scrollPaddingTop);
  var bottom    = window.innerHeight - parseFloat(rootStyle.scrollPaddingBottom);
  var target    = null;
  var isHigher  = false;
  $('.pwa-call-list-container .pwa-call-card').each(function () {
    var rect   = this.getBoundingClientRect();
    var offset = rect.top - parseFloat(window.getComputedStyle(this).scrollMarginTop) - top;
    if (rect.bottom - rect.top > bottom - top && (isDown ? offset < 1 && rect.bottom > bottom + 1 : offset < -1 && rect.bottom > top)) {
      isHigher = true;
    }
    if (isDown ? offset > 1 && !target : offset < -1) {
      target = this;
    }
  });
  if (isHigher || !target) {
    return;
  }

  e.preventDefault();
  wheel.lockedUntil = now + 400;
  target.scrollIntoView({
    block: 'start',
    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'
  });
};

/**
 * Keep the header counters, and the nav badge on the user's default call list, in sync
 * while lines are unlinked.
 *
 * The unlink button removes the card, so watch the container instead of hooking into its AJAX call.
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.watchToCallCount = function () {
  var container = document.querySelector('.pwa-call-list-container');
  if (!container || !window.MutationObserver) {
    return;
  }
  var isDefaultList = container.dataset.defaultList === '1';

  new MutationObserver(function () {
    var toCallCount = container.querySelectorAll('.pwa-call-card[data-status="0"]').length;
    $('.pwa-call-list-to-call-count').text(toCallCount);
    $('.pwa-call-list-total-count').text(container.querySelectorAll('.pwa-call-card').length);
    if (isDefaultList && window.reedcrm.pwaNav) {
      window.reedcrm.pwaNav.setBadge('call_list', toCallCount);
    }
    window.reedcrm.pwaCallList.refreshSnap();
  }).observe(container, {childList: true});
};

/**
 * Bind events
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.event = function () {
  $(document).on('click', '[data-action="copy-phone"]', window.reedcrm.pwaCallList.copyPhone);
  $(document).on('click', '.pwa-call-list-container .pwa-call-btn-call', window.reedcrm.pwaCallList.logCall);
  $(document).on('click', '[data-action="unlink-line"]', window.reedcrm.pwaCallList.unlinkLine);
  $(document).on('click', '[data-action="transfer-line"]', window.reedcrm.pwaCallList.toggleTransfer);
  $(document).on('click', '.pwa-call-transfer-btn', window.reedcrm.pwaCallList.transferLine);
  $(document).on('change', '#pwa-call-list-select', window.reedcrm.pwaCallList.switchList);
  $(window).on('pageshow', window.reedcrm.pwaCallList.resetListSelector);
  $(window).on('resize', window.reedcrm.pwaCallList.refreshSnap);

  // Not with jQuery: the listener has to be declared as not passive to replace the scroll
  var container = document.querySelector('.pwa-call-list-container');
  if (container) {
    container.addEventListener('wheel', window.reedcrm.pwaCallList.onWheel, {passive: false});
  }
};

/**
 * Record the call as an event of the agenda when the number is tapped, if the setup asks for it
 * (REEDCRM_CALL_LIST_CREATE_ACTIONCOMM). The link itself goes on dialling. Once recorded, the
 * card shows it as its last call.
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.logCall = function () {
  var $container = $(this).closest('.pwa-call-list-container');
  if ($container.attr('data-create-actioncomm') !== '1') {
    return;
  }

  var $card = $(this).closest('.pwa-call-card');
  $.ajax({
    url: $container.attr('data-actioncomm-url'),
    type: 'POST',
    dataType: 'json',
    data: {line_id: $card.attr('data-line-id'), token: $container.attr('data-token')},
    success: function (data) {
      if (data && data.success && data.last_call) {
        $card.find('.pwa-call-last-call').removeClass('hideobject').attr('title', data.last_call_label || '');
        $card.find('.pwa-call-last-call-text').text(data.last_call);
      }
    }
  });
};

/**
 * Remove the line of the card from the call list, after confirmation.
 *
 * Once the last card is gone, reload so the page shows its empty state.
 *
 * @param  {Event} e Click event
 * @returns {void}
 */
window.reedcrm.pwaCallList.unlinkLine = function (e) {
  e.preventDefault();

  var $btn       = $(this);
  var $card      = $btn.closest('.pwa-call-card');
  var $container = $btn.closest('.pwa-call-list-container');
  if ($btn.hasClass('loading') || !window.confirm($container.attr('data-unlink-confirm'))) {
    return;
  }

  $btn.addClass('loading');
  $.ajax({
    url: $container.attr('data-unlink-url'),
    type: 'POST',
    data: {line_id: $card.attr('data-line-id'), token: $container.attr('data-token')},
    dataType: 'json',
    success: function (data) {
      if (!data.success) {
        window.reedcrm.pwaCallList.showError($card, data.error || $container.attr('data-unlink-error'));
        return;
      }
      $card.fadeOut(200, function () {
        $card.remove();
        if (!$container.find('.pwa-call-card').length) {
          window.location.reload();
        }
      });
    },
    error: function () {
      window.reedcrm.pwaCallList.showError($card, $container.attr('data-unlink-error'));
    },
    complete: function () {
      $btn.removeClass('loading');
    }
  });
};

/**
 * Open or close, at the bottom of a card, the panel picking the call list to copy or move the call to.
 *
 * @param  {Event} e Click event
 * @returns {void}
 */
window.reedcrm.pwaCallList.toggleTransfer = function (e) {
  e.preventDefault();

  var $btn   = $(this);
  var $card  = $btn.closest('.pwa-call-card');
  var $panel = $card.find('.pwa-call-transfer');
  if ($panel.length) {
    $panel.remove();
    $btn.removeClass('active');
    return;
  }

  var template = document.getElementById('pwa-call-transfer-template');
  if (!template) {
    return;
  }
  $card.find('.pwa-call-error').before(document.importNode(template.content, true));
  $btn.addClass('active');
};

/**
 * Copy or move the call to the call list picked in the panel of its card. A moved call leaves the page,
 * as an unlinked one does.
 *
 * @param  {Event} e Click event
 * @returns {void}
 */
window.reedcrm.pwaCallList.transferLine = function (e) {
  e.preventDefault();

  var $btn       = $(this);
  var $card      = $btn.closest('.pwa-call-card');
  var $panel     = $btn.closest('.pwa-call-transfer');
  var $buttons   = $panel.find('.pwa-call-transfer-btn');
  var $container = $btn.closest('.pwa-call-list-container');
  if ($buttons.hasClass('loading')) {
    return;
  }

  $buttons.addClass('loading');
  $.ajax({
    url: $container.attr('data-transfer-url'),
    type: 'POST',
    data: {
      line_id: $card.attr('data-line-id'),
      target_list_id: $panel.find('.pwa-call-transfer-target').val(),
      mode: $btn.attr('data-transfer-mode'),
      token: $container.attr('data-token')
    },
    dataType: 'json',
    success: function (data) {
      if (!data.success) {
        window.reedcrm.pwaCallList.showError($card, data.error || $container.attr('data-transfer-error'));
        return;
      }
      if (data.moved) {
        $card.fadeOut(200, function () {
          $card.remove();
          if (!$container.find('.pwa-call-card').length) {
            window.location.reload();
          }
        });
        return;
      }
      $panel.remove();
      $card.find('[data-action="transfer-line"]').removeClass('active');
      window.reedcrm.pwaCallList.showSuccess($card, data.message);
    },
    error: function () {
      window.reedcrm.pwaCallList.showError($card, $container.attr('data-transfer-error'));
    },
    complete: function () {
      $buttons.removeClass('loading');
    }
  });
};

/**
 * Show a confirmation at the bottom of a card for a few seconds.
 *
 * @param  {Object} $card   jQuery call card
 * @param  {String} message Confirmation message
 * @returns {void}
 */
window.reedcrm.pwaCallList.showSuccess = function ($card, message) {
  var $success = $('<div class="pwa-call-success"></div>').text(message);
  $card.find('.pwa-call-error').before($success);
  setTimeout(function () {
    $success.fadeOut(200, function () {
      $success.remove();
    });
  }, 3000);
};

/**
 * Show an error at the bottom of a card for a few seconds.
 *
 * @param  {Object} $card   jQuery call card
 * @param  {String} message Error message
 * @returns {void}
 */
window.reedcrm.pwaCallList.showError = function ($card, message) {
  var $error = $card.find('.pwa-call-error');
  $error.text(message).show();
  setTimeout(function () {
    $error.hide();
  }, 3000);
};

/**
 * Navigate to the call list picked in the selector.
 *
 * @returns {void}
 */
window.reedcrm.pwaCallList.switchList = function () {
  var listId = $(this).val();
  if (listId) {
    window.location.href = '?id=' + listId;
  }
};

/**
 * Put the selector back on the call list the page displays when the browser serves the page again from its cache
 * on a back navigation: the page keeps the list picked before leaving it, while it still displays the previous one.
 *
 * @param {Event} event pageshow event
 * @returns {void}
 */
window.reedcrm.pwaCallList.resetListSelector = function (event) {
  if (!event.originalEvent || !event.originalEvent.persisted) {
    return;
  }
  var $select = $('#pwa-call-list-select');
  var $displayedList = $select.find('option').filter(function () {
    return this.defaultSelected;
  });
  if ($displayedList.length) {
    // The namespace refreshes select2 without the change handler, which would leave the page again
    $select.val($displayedList.val()).trigger('change.select2');
  }
};

/**
 * Copy the phone number to the clipboard then show a short visual feedback.
 *
 * @param  {Event} e Click event
 * @returns {void}
 */
window.reedcrm.pwaCallList.copyPhone = function (e) {
  e.preventDefault();

  var $btn  = $(this);
  var phone = ($btn.attr('data-phone') || '').trim();
  if (!phone) {
    return;
  }

  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(phone).then(function () {
      window.reedcrm.pwaCallList.copyFeedback($btn);
    }).catch(function () {
      window.reedcrm.pwaCallList.copyFallback(phone, $btn);
    });
  } else {
    window.reedcrm.pwaCallList.copyFallback(phone, $btn);
  }
};

/**
 * Clipboard fallback for non-secure contexts (textarea + execCommand).
 *
 * @param  {String} phone Phone number to copy
 * @param  {Object} $btn  jQuery copy button
 * @returns {void}
 */
window.reedcrm.pwaCallList.copyFallback = function (phone, $btn) {
  var textarea = document.createElement('textarea');
  textarea.value = phone;
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  document.body.appendChild(textarea);
  textarea.focus();
  textarea.select();
  try {
    if (document.execCommand('copy')) {
      window.reedcrm.pwaCallList.copyFeedback($btn);
    }
  } catch (err) {
    // Clipboard unavailable: nothing else we can do
  }
  document.body.removeChild(textarea);
};

/**
 * Short "copied" feedback on the button (check icon + green state).
 *
 * @param  {Object} $btn jQuery copy button
 * @returns {void}
 */
window.reedcrm.pwaCallList.copyFeedback = function ($btn) {
  $btn.addClass('is-copied');
  $btn.find('i').removeClass('fa-copy').addClass('fa-check');
  setTimeout(function () {
    $btn.removeClass('is-copied');
    $btn.find('i').removeClass('fa-check').addClass('fa-copy');
  }, 1500);
};
