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
 * \file    js/modules/opp_gauge.js
 * \ingroup reedcrm
 * \brief   Probability gauge of the project banner card for module ReedCRM
 */

'use strict';

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * Gauge of the probability line, in the Deal column of the project card (reedcrm_project_banner_columns.tpl.php):
 * - a step, 20 to 80 %, sets the probability, in place;
 * - the last step (100 %) or the happy face closes the opportunity as won, asking before which project template
 *   fills the project when there are some;
 * - the sad face asks why: a reason closes the opportunity as lost, with the details typed before it;
 * - an opportunity won or lost opens again from a step, or is closed the other way from the other face.
 * Closing or opening an opportunity changes the status of the project, its timeline and its events: the page is
 * reloaded. The probability typed in place of the value (contact_inline.js) goes through the gauge too.
 */
window.reedcrm.oppGauge = {

  // The bundle calls init() a second time through load_list_script(): everything is bound once
  initialized: false,

  // Lowest probability of each colour of the fill
  levels: [0, 20, 40, 60, 80, 100],

  init: function() {
    if (window.reedcrm.oppGauge.initialized) {
      return;
    }
    window.reedcrm.oppGauge.initialized = true;

    var self = window.reedcrm.oppGauge;

    document.querySelectorAll('.reedcrm-opp-gauge').forEach(self.render);

    // Only the gauge of the project card: the cards of the Pipeline draw the same one, under their own root
    $(document).on('click', '.reedcrm-opp-gauge .reedcrm-opp-gauge-steps button', function() {
      self.pick(this.closest('.reedcrm-opp-gauge'), parseInt(this.getAttribute('data-percent'), 10));
    });
    $(document).on('click', '.reedcrm-opp-gauge .reedcrm-opp-gauge-won', function() {
      self.markWon(this.closest('.reedcrm-opp-gauge'));
    });
    $(document).on('click', '.reedcrm-opp-gauge .reedcrm-opp-gauge-lost', function() {
      self.ask(this.closest('.reedcrm-opp-gauge'));
    });
    $(document).on('click', '.reedcrm-banner-opp-why-reasons button', function() {
      self.markLost(document.querySelector('.reedcrm-opp-gauge'), this.getAttribute('data-reason'));
    });
    $(document).on('click', '.reedcrm-banner-opp-why-cancel', function() {
      self.cancel(document.querySelector('.reedcrm-opp-gauge'));
    });
    $(document).on('click', '.reedcrm-banner-opp-models [data-model]', function() {
      self.close(document.querySelector('.reedcrm-opp-gauge'), { status: 'WON', model: this.getAttribute('data-model') });
    });
    $(document).on('click', '.reedcrm-banner-opp-models .reedcrm-project-models-none', function() {
      self.close(document.querySelector('.reedcrm-opp-gauge'), { status: 'WON' });
    });
    $(document).on('click', '.reedcrm-banner-opp-models .reedcrm-project-models-cancel', function() {
      self.cancel(document.querySelector('.reedcrm-opp-gauge'));
    });
    $(document).on('keydown', '.reedcrm-banner-opp-why input, .reedcrm-banner-opp-models', function(event) {
      if (event.key === 'Escape') {
        self.cancel(document.querySelector('.reedcrm-opp-gauge'));
      }
    });
  },

  /**
   * Draw the gauge from its state: the fill, its colour, the faces pressed or not.
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  render: function(gauge) {
    var state   = gauge.getAttribute('data-state');
    var asking  = gauge.classList.contains('reedcrm-opp-gauge-asking');
    var picking = gauge.classList.contains('reedcrm-opp-gauge-picking');
    var percent = Math.max(0, Math.min(100, parseInt(gauge.getAttribute('data-percent'), 10) || 0));

    // Won fills the gauge, lost empties it, and so does the question of a loss before its answer
    if (state === 'won') {
      percent = 100;
    } else if (state === 'lost' || asking) {
      percent = 0;
    }

    var level = window.reedcrm.oppGauge.levels.filter(function(step) {
      return step <= percent;
    }).pop();

    gauge.setAttribute('data-level', String(level));
    gauge.querySelector('.reedcrm-opp-gauge-fill').style.width = percent + '%';
    gauge.querySelector('.reedcrm-opp-gauge-lost').setAttribute('aria-pressed', String(state === 'lost' || asking));
    gauge.querySelector('.reedcrm-opp-gauge-won').setAttribute('aria-pressed', String(state === 'won' || picking));
  },

  /**
   * Set the probability: in place on an open opportunity, after opening again one won or lost. 100 % is won.
   *
   * @param  {Element} gauge   Probability line.
   * @param  {number}  percent Probability from 0 to 100.
   * @return {void}
   */
  pick: function(gauge, percent) {
    var self = window.reedcrm.oppGauge;

    if (percent >= 100) {
      self.markWon(gauge);
      return;
    }

    self.cancel(gauge);

    var data = { projectid: gauge.getAttribute('data-project-id'), percent: percent };

    if (gauge.getAttribute('data-state') !== 'open') {
      self.reopen(gauge, function() {
        self.post(gauge, self.percentUrl(), data, function() {
          self.reload(gauge);
        });
      });
      return;
    }

    if (percent === parseInt(gauge.getAttribute('data-percent'), 10)) {
      return;
    }

    self.post(gauge, self.percentUrl(), data, function() {
      var value = $(gauge).find('.inline-edit-proj-percent');

      gauge.setAttribute('data-percent', String(percent));
      self.idle(gauge);
      value.data('val', percent).text(percent + ' %');
      self.render(gauge);

      value.addClass('reedcrm-banner-edit-saved');
      setTimeout(function() {
        value.removeClass('reedcrm-banner-edit-saved');
      }, 1500);
    });
  },

  /**
   * Close the opportunity as won, one lost opening again first. The project template is asked before, under the line,
   * when there are some: the happy face pressed again puts the question away.
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  markWon: function(gauge) {
    var self    = window.reedcrm.oppGauge;
    var models  = document.querySelector('.reedcrm-banner-opp-models');
    var picking = gauge.classList.contains('reedcrm-opp-gauge-picking');

    if (gauge.classList.contains('reedcrm-opp-gauge-busy')) {
      return;
    }

    self.cancel(gauge);
    if (picking || gauge.getAttribute('data-state') === 'won') {
      return;
    }

    if (!models) {
      self.close(gauge, { status: 'WON' });
      return;
    }

    gauge.classList.add('reedcrm-opp-gauge-picking');
    models.hidden = false;
    // On the panel, not on its first template: Enter held on the face would pick it
    models.focus({ preventScroll: true });
    models.scrollIntoView({ block: 'nearest' });
    self.render(gauge);
  },

  /**
   * Ask why the opportunity is lost, under its line. The sad face pressed again puts the question away.
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  ask: function(gauge) {
    var self = window.reedcrm.oppGauge;
    var why  = document.querySelector('.reedcrm-banner-opp-why');

    if (!why || gauge.classList.contains('reedcrm-opp-gauge-busy')) {
      return;
    }
    if (gauge.classList.contains('reedcrm-opp-gauge-asking')) {
      self.cancel(gauge);
      return;
    }

    self.cancel(gauge);
    gauge.classList.add('reedcrm-opp-gauge-asking');
    why.hidden = false;
    why.querySelector('input').focus();
    self.render(gauge);
  },

  /**
   * Put the question of a loss away, the details typed in it with it, or the one of a win.
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  cancel: function(gauge) {
    var why    = document.querySelector('.reedcrm-banner-opp-why');
    var models = document.querySelector('.reedcrm-banner-opp-models');

    if (!gauge.classList.contains('reedcrm-opp-gauge-asking') && !gauge.classList.contains('reedcrm-opp-gauge-picking')) {
      return;
    }

    gauge.classList.remove('reedcrm-opp-gauge-asking', 'reedcrm-opp-gauge-picking');
    if (why) {
      why.hidden = true;
      why.querySelector('input').value = '';
    }
    if (models) {
      models.hidden = true;
    }
    window.reedcrm.oppGauge.render(gauge);
  },

  /**
   * Close the opportunity as lost for this reason, with the details typed. Another reason of one already lost
   * replaces the first one: the opportunity opens again, then closes again.
   *
   * @param  {Element} gauge  Probability line.
   * @param  {string}  reason Row ID of the reason in the dictionary.
   * @return {void}
   */
  markLost: function(gauge, reason) {
    var why = document.querySelector('.reedcrm-banner-opp-why');

    window.reedcrm.oppGauge.close(gauge, {
      status: 'LOST',
      reason: reason,
      comment: why ? why.querySelector('input').value.trim() : ''
    });
  },

  /**
   * Close the opportunity, after opening it again when it is already closed, then show the page again.
   *
   * @param  {Element} gauge Probability line.
   * @param  {Object}  data  Status, and reason of a loss or project template of a win.
   * @return {void}
   */
  close: function(gauge, data) {
    var self = window.reedcrm.oppGauge;

    // Enter pressed twice on a template would fill the project twice: the panel only stops the mouse
    if (gauge.classList.contains('reedcrm-opp-gauge-busy')) {
      return;
    }

    var close = function() {
      self.post(gauge, self.closeUrl(), $.extend({ id: gauge.getAttribute('data-project-id'), type: 'project' }, data), function() {
        self.reload(gauge);
      });
    };

    if (gauge.getAttribute('data-state') !== 'open') {
      self.reopen(gauge, close);
    } else {
      close();
    }
  },

  /**
   * Open again an opportunity won or lost.
   *
   * @param  {Element}  gauge  Probability line.
   * @param  {Function} onDone Next step.
   * @return {void}
   */
  reopen: function(gauge, onDone) {
    var self = window.reedcrm.oppGauge;

    self.post(gauge, self.closeUrl(), { action: 'reopen', id: gauge.getAttribute('data-project-id'), type: 'project' }, onDone);
  },

  /**
   * Send a change of the opportunity. The gauge waits meanwhile, a failure is told and leaves it as it was.
   *
   * @param  {Element}  gauge     Probability line.
   * @param  {string}   url       Page receiving the change.
   * @param  {Object}   data      Values sent.
   * @param  {Function} onSuccess Next step, given the response.
   * @return {void}
   */
  post: function(gauge, url, data, onSuccess) {
    var self = window.reedcrm.oppGauge;
    var fail = function(message) {
      self.idle(gauge);
      if ($.jnotify) {
        $.jnotify(message || gauge.getAttribute('data-error'), 'error', true);
      }
    };

    gauge.classList.add('reedcrm-opp-gauge-busy');
    $('.reedcrm-banner-opp-why, .reedcrm-banner-opp-models').addClass('reedcrm-opp-gauge-busy');

    $.ajax({
      url: url,
      type: 'POST',
      dataType: 'json',
      data: $.extend({ token: $('input[name="token"]').val() || '' }, data),
      success: function(response) {
        if (response && response.success) {
          onSuccess(response);
        } else {
          fail(response && response.error);
        }
      },
      error: function() {
        fail('');
      }
    });
  },

  /**
   * Let the gauge and its questions be pressed again.
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  idle: function(gauge) {
    gauge.classList.remove('reedcrm-opp-gauge-busy');
    $('.reedcrm-banner-opp-why, .reedcrm-banner-opp-models').removeClass('reedcrm-opp-gauge-busy');
  },

  /**
   * Page closing and opening again an opportunity.
   *
   * @return {string} URL.
   */
  closeUrl: function() {
    return window.reedcrm.moduleUrl('/ajax/close_record.php');
  },

  /**
   * Page saving the probability, like the other fields of the card.
   *
   * @return {string} URL.
   */
  percentUrl: function() {
    return window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateopppercent');
  },

  /**
   * Show the page again, its status and its timeline changed. The card of the project is asked by
   * its ID: shown after a form of its own was posted, its address has lost it (#1494).
   *
   * @param  {Element} gauge Probability line.
   * @return {void}
   */
  reload: function(gauge) {
    window.reedcrm.reloadPage(gauge.getAttribute('data-project-id'));
  }

};

$(document).ready(function() {
  window.reedcrm.oppGauge.init();
});
