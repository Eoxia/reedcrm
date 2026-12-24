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
 * \file    js/modules/opportunity_kanban.js
 * \ingroup reedcrm
 * \brief   Opportunity board (view/opportunity_kanban.php): a card dragged to another column changes the step of its
 *          opportunity, the "+" of a column turns all its opportunities into a call list
 */

'use strict';

if (!window.reedcrm) {
  window.reedcrm = {};
}

/**
 * A card is moved the way the probability gauge of the project card moves it (opp_gauge.js), through the same pages:
 * - to an open step, the probability of the step is saved with the step itself;
 * - to won, the project template filling the project is asked first when there are some, then the opportunity is
 *   closed as won;
 * - to lost, a reason is asked first, then the opportunity is closed as lost;
 * - out of won or lost, the opportunity is opened again before.
 */
window.reedcrm.oppKanban = {

  // The bundle calls init() a second time through load_list_script(): everything is bound once
  initialized: false,

  // Card waiting for the reason of its loss or for the project template of its win, with the columns it went between
  pending: null,

  // Opportunities above which the creation of a call list is said to take a while
  slowCount: 300,

  init: function() {
    var self = window.reedcrm.oppKanban;

    if (self.initialized || !document.querySelector('.opk-board')) {
      return;
    }
    self.initialized = true;

    self.initScrollbar();
    self.initSortable();
    self.initCriteriaSelects();
    self.renderGauges($('.opk-card'));

    // A photo whose thumbnail was never generated leaves the initials under it. Errors do not bubble: caught on
    // their way down, and those raised before this script ran looked for
    document.addEventListener('error', function(event) {
      if (event.target.classList && event.target.classList.contains('opk-photo')) {
        event.target.remove();
      }
    }, true);
    document.querySelectorAll('.opk-photo').forEach(function(photo) {
      if (photo.complete && photo.naturalWidth === 0) {
        photo.remove();
      }
    });

    // The gauge of the project card: a step sets the probability, the faces move the card to won or lost
    $(document).on('click', '.opk-gauge .reedcrm-opp-gauge-steps button', self.pickStep);
    $(document).on('click', '.opk-gauge .reedcrm-opp-gauge-won', function() {
      self.moveTo($(this).closest('.opk-card'), 'won');
    });
    $(document).on('click', '.opk-gauge .reedcrm-opp-gauge-lost', function() {
      self.moveTo($(this).closest('.opk-card'), 'lost');
    });

    // Changed in place: title, sales representative, end date, amount and probability
    $(document).on('click', '.opk-board .opk-edit-title', self.editTitle);
    $(document).on('click', '.opk-board .opk-edit-amount', self.editAmount);
    $(document).on('click', '.opk-board .opk-edit-percent', self.editPercent);
    $(document).on('click', '.opk-board .opk-edit-date', self.editDate);
    $(document).on('click', '.opk-edit-salesrep > .opk-initial, .opk-edit-salesrep > .opk-card-salesrep', self.toggleSalesRep);
    $(document).on('click', '.opk-edit-salesrep .todo-user-option', self.pickSalesRep);
    $(document).on('input', '.opk-edit-salesrep .todo-owner-search', self.filterSalesReps);
    $(document).on('click', '.opk-edit-salesrep .todo-owner-dropdown', function(event) {
      event.stopPropagation();
    });

    $(document).on('click', '.opk-load-more', function() {
      self.loadMore($(this).closest('.opk-column'));
    });
    $(document).on('click', '.opk-column-calllist', function(event) {
      event.preventDefault();
      event.stopPropagation();
      self.openCallList($(this));
    });
    $(document).on('submit', '#opkCallListForm', function(event) {
      event.preventDefault();
      self.createCallList();
    });
    $(document).on('click', '#opkLostPopover .opk-reason', function() {
      self.confirmLost(this.getAttribute('data-reason'));
    });
    $(document).on('click', '#opkModelPopover [data-model]', function() {
      self.confirmWon({ model: this.getAttribute('data-model') });
    });
    $(document).on('click', '#opkModelPopover .reedcrm-project-models-none', function() {
      self.confirmWon({});
    });
    $(document).on('click', '.opk-popover-cancel, #opkModelPopover .reedcrm-project-models-cancel', function() {
      self.closePopovers();
    });
    $(document).on('keydown', function(event) {
      if (event.key === 'Escape') {
        self.closePopovers();
        self.closeDropdowns();
      }
    });
    $(document).on('mousedown', function(event) {
      if (!$(event.target).closest('.opk-popover, .opk-column-calllist').length) {
        self.closePopovers();
      }
      if (!$(event.target).closest('.opk-edit-salesrep').length) {
        self.closeDropdowns();
      }
    });
  },

  /**
   * Turn the criteria into select2, as the user criteria of the todo board: the sales representatives, the groups and
   * the origins are picked through by typing, the sales representatives with their face, the tags in their tree. The
   * few states need no search field. Several sales representatives and several tags can be picked.
   *
   * @return {void}
   */
  initCriteriaSelects: function() {
    var self    = window.reedcrm.oppKanban;
    var tagTerm = '';

    if (typeof $.fn.select2 === 'undefined') {
      return;
    }

    // Sized on the chosen value, as the other words of the criteria sentence
    var options = {
      width: 'auto',
      dropdownAutoWidth: true,
      dropdownCssClass: 'opk-dropdown'
    };

    $('#search_state').select2($.extend({}, options, { minimumResultsForSearch: Infinity }));
    self.initMultiCriteria($('#search_user'), $.extend({}, options, {
      // The faces alone take little room
      summaryCount: 6,
      templateResult: window.reedcrm.todoKanban.renderUserChoice,
      templateSelection: window.reedcrm.todoKanban.renderUserChoice
    }));
    $('#search_group').select2($.extend({}, options, { minimumResultsForSearch: 0 }));
    self.initMultiCriteria($('#search_tag'), $.extend({}, options, {
      summaryCount: 2,
      // The tags are drawn right after they are matched: the term read here is the one they are drawn for
      matcher: function(params, choice) {
        tagTerm = self.normalizeText($.trim(params.term || ''));
        return self.matchTag(tagTerm, choice) ? choice : null;
      },
      templateResult: function(choice) {
        return self.renderTagChoice(choice, tagTerm !== '');
      },
      templateSelection: self.renderTagSelection
    }));
    $('#search_origin').select2($.extend({}, options, { minimumResultsForSearch: 0 }));

    // A group is picked to see its whole team: the connected user chosen by default would narrow it down to him
    $('#search_group').on('change', function() {
      if (this.value !== '0') {
        $('#search_user').val('0').trigger('change');
      }
    });
  },

  /**
   * Turn a criteria taking several values into a select2 that looks like the ones taking a single value: the values
   * picked are summed up in the field, the search field stays on top of the list, which stays open.
   *
   * @param  {jQuery} $select Criteria, its option 0 standing for "all"
   * @param  {Object} options Options of select2, with summaryCount: values shown in the field, the others being counted
   * @return {void}
   */
  initMultiCriteria: function($select, options) {
    if (!$select.length) {
      return;
    }

    $select.select2($.extend({}, options, window.reedcrm.oppKanban.getMultiAdapters(), {
      dropdownCssClass: options.dropdownCssClass + ' opk-dropdown-multi'
    }));

    // "All" gives way to the first value picked, and comes back with the last one taken off
    $select.on('select2:select select2:unselect', function(event) {
      var values = event.params.data.id === '0' ? [] : $select.val().filter(function(value) {
        return value !== '0';
      });

      $select.val(values.length ? values : ['0']).trigger('change');
      // The list is still open, with the boxes as they were ticked before
      $select.data('select2').results.setClasses();
    });
  },

  /**
   * Adapters of the select2 of initMultiCriteria(). By default, a select2 taking several values shows them as a row of
   * boxes ending with the search field: too long for the criteria sentence.
   *
   * @return {Object} Selection and dropdown adapters
   */
  getMultiAdapters: function() {
    var amd             = $.fn.select2.amd;
    var utils           = amd.require('select2/utils');
    var SingleSelection = amd.require('select2/selection/single');

    function SummarySelection() {
      SummarySelection.__super__.constructor.apply(this, arguments);
    }
    utils.Extend(SummarySelection, SingleSelection);

    // Built from elements: select2 does not escape what a template hands back as such
    SummarySelection.prototype.update = function(choices) {
      var self      = this;
      var $rendered = this.$selection.find('.select2-selection__rendered');
      var shown     = choices.slice(0, this.options.get('summaryCount'));
      var labels    = choices.map(function(choice) {
        return choice.title || $.trim(choice.text);
      });

      $rendered.empty().toggleClass('opk-several', choices.length > 1).attr('title', labels.join(', '));
      shown.forEach(function(choice, index) {
        $rendered.append($(self.display(choice, $rendered)).attr('title', labels[index]));
      });
      if (choices.length > shown.length) {
        $rendered.append($('<span class="opk-more"></span>')
          .text('+' + (choices.length - shown.length))
          .attr('title', labels.slice(shown.length).join(', ')));
      }
    };

    return {
      selectionAdapter: utils.Decorate(SummarySelection, amd.require('select2/selection/eventRelay')),
      dropdownAdapter: ['dropdown/search', 'compat/dropdownCss', 'dropdown/attachBody'].reduce(function(adapter, name) {
        return utils.Decorate(adapter, amd.require('select2/' + name));
      }, amd.require('select2/dropdown'))
    };
  },

  /**
   * Lower case a text without its accents: "securite" finds "Sécurité".
   *
   * @param  {string} text Text
   * @return {string}      Text to compare
   */
  normalizeText: function(text) {
    return String(text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  },

  /**
   * Tell whether a tag answers the text typed, by its own label or by the one of its parents.
   *
   * @param  {string}  term   Text typed, from normalizeText()
   * @param  {Object}  choice Entry of select2, its element being the <option>
   * @return {boolean}        True when the tag is kept
   */
  matchTag: function(term, choice) {
    var parents = choice.element ? $(choice.element).attr('data-parents') || '' : '';

    return term === '' || window.reedcrm.oppKanban.normalizeText(parents + ' ' + choice.text).indexOf(term) !== -1;
  },

  /**
   * Show a tag of the list in its tree: the lines linking it to its parent, its colour and its label. While typing,
   * the lines would link tags no longer shown: its parents are written before it instead.
   *
   * Built from text nodes: select2 does not escape what a template hands back as an element.
   *
   * @param  {Object}        choice      Entry of select2, its element being the <option>
   * @param  {boolean}       isSearching True when a text is typed
   * @return {jQuery|string}             Tag, or the bare text of a row that is not an option
   */
  renderTagChoice: function(choice, isSearching) {
    var $tag = window.reedcrm.oppKanban.renderTagSelection(choice);

    if (!choice.element) {
      return $tag;
    }

    // attr() and not data(): jQuery would turn a label made of digits into a number
    var $option = $(choice.element);
    var parents = $option.attr('data-parents');
    var branch  = $option.attr('data-branch');

    $tag.toggleClass('opk-tag-root', !branch);
    if (isSearching && parents) {
      $tag.prepend($('<span class="opk-tag-parents"></span>').text(parents + ' ›'));
    } else if (branch) {
      var guides = ($option.attr('data-guides') || '').split(',').filter(Boolean).map(function(guide) {
        return $('<span class="opk-tag-guide"></span>').addClass('opk-tag-guide-' + guide);
      });
      $tag.prepend(guides, $('<span class="opk-tag-branch"></span>').addClass('opk-tag-branch-' + branch));
    }

    return $tag;
  },

  /**
   * Show the tag picked: its colour and its label, its parents being in its tooltip.
   *
   * @param  {Object}        choice Entry of select2, its element being the <option>
   * @return {jQuery|string}        Tag, or the bare text of a row that is not an option
   */
  renderTagSelection: function(choice) {
    if (!choice.element) {
      return choice.text;
    }

    var color = $(choice.element).attr('data-color');
    var $mark = $('<span class="opk-tag-dot"></span>');

    if (choice.id === '0') {
      $mark = $('<i class="fas fa-tags opk-tag-all" aria-hidden="true"></i>');
    } else if (color) {
      $mark.css('background', '#' + color);
    }

    return $('<span class="opk-tag"></span>').append($mark, $('<span class="opk-tag-label"></span>').text($.trim(choice.text)));
  },

  /**
   * Drive the board sideways from a bar pinned at the bottom of the screen, as the todo board does: the bar of the
   * board itself sits under its longest column, far below the fold.
   *
   * @return {void}
   */
  initScrollbar: function() {
    var board = document.querySelector('.opk-board');
    var bar   = document.getElementById('opkBoardScrollbar');

    if (!board || !bar) {
      return;
    }

    var inner   = bar.querySelector('.todo-board-scrollbar-inner');
    var measure = function() {
      inner.style.width = board.scrollWidth + 'px';
      bar.classList.toggle('todo-board-scrollbar-visible', board.scrollWidth > board.clientWidth + 1);
      bar.scrollLeft = board.scrollLeft;
    };

    // Writing a value a scroller already holds raises no event: comparing first stops the echo
    bar.addEventListener('scroll', function() {
      if (board.scrollLeft !== bar.scrollLeft) {
        board.scrollLeft = bar.scrollLeft;
      }
    });
    board.addEventListener('scroll', function() {
      if (bar.scrollLeft !== board.scrollLeft) {
        bar.scrollLeft = board.scrollLeft;
      }
    });

    window.addEventListener('resize', measure);
    if (typeof window.MutationObserver !== 'undefined') {
      new MutationObserver(measure).observe(board, { childList: true, subtree: true });
    }

    measure();
  },

  /**
   * Make the columns sortable, a card landing in another column changing the step of its opportunity.
   *
   * @return {void}
   */
  initSortable: function() {
    var self = window.reedcrm.oppKanban;

    if (!$('.opk-board').data('editable') || typeof $.fn.sortable === 'undefined') {
      return;
    }

    $('.opk-sortable').sortable({
      connectWith: '.opk-sortable',
      items: '> .opk-card',
      placeholder: 'todo-card-placeholder',
      tolerance: 'pointer',
      cursor: 'grabbing',
      // The reference, the title and the third party cover the card: a click on them is not a drag
      distance: 5,
      // Nor is a click on what changes in place
      cancel: '.opk-load-more, input, textarea, button, .opk-editable, .opk-edit-title, .opk-edit-date, .opk-edit-salesrep',
      start: function(event, ui) {
        var $from = ui.item.closest('.opk-column');

        self.closePopovers();
        ui.item.data('opkIndex', ui.item.parent().children('.opk-card').index(ui.item));

        $('.opk-column').not($from).each(function() {
          var allowed = self.canLand($(this));
          $(this).toggleClass('todo-column-drop-allowed', allowed).toggleClass('todo-column-drop-refused', !allowed);
        });
      },
      stop: function() {
        $('.opk-column').removeClass('todo-column-drop-allowed todo-column-drop-refused');
      },
      receive: function(event, ui) {
        var $card = ui.item;
        var $from = ui.sender.closest('.opk-column');
        var $to   = $(this).closest('.opk-column');

        if (!self.canLand($to)) {
          ui.sender.sortable('cancel');
          return;
        }

        self.transfer($card, $from, $to);
        self.settle($card, $from, $to);
      }
    });
  },

  /**
   * Whether a card may land in a column: any step but the column of the opportunities without one.
   *
   * @param  {jQuery}  $column Column.
   * @return {boolean}         True when a card may be dropped there.
   */
  canLand: function($column) {
    return $column.attr('data-kind') !== 'none';
  },

  /**
   * Show a card in its new column: its probability, its colours, the counters and amounts of both columns and of
   * the board.
   *
   * @param  {jQuery} $card Card moved.
   * @param  {jQuery} $from Column it leaves.
   * @param  {jQuery} $to   Column it lands in.
   * @return {void}
   */
  transfer: function($card, $from, $to) {
    var self       = window.reedcrm.oppKanban;
    var oldPercent = parseFloat($card.attr('data-percent')) || 0;

    // Kept until the move is saved, for the card to go back as it was
    $card.attr('data-percent-before', oldPercent);
    self.reprice($card, $from, $to, parseFloat($card.attr('data-amount')) || 0, self.percentOf($to, oldPercent));
    self.syncCard($card, $to);

    self.tidyColumn($from);
    self.tidyColumn($to);
  },

  /**
   * Probability an opportunity takes in a column: the one of the step, 100 for won and 0 for lost.
   *
   * @param  {jQuery} $column Column.
   * @param  {number} current Probability of the opportunity, kept when the column has none.
   * @return {number}         Probability.
   */
  percentOf: function($column, current) {
    var percent = parseFloat($column.attr('data-percent'));

    return isNaN(percent) ? current : percent;
  },

  /**
   * Give a card its amount and its probability, the counters and amounts of its columns and of the board following.
   *
   * @param  {jQuery} $card   Card.
   * @param  {jQuery} $from   Column it was counted in.
   * @param  {jQuery} $to     Column it is counted in from now on, the same one when it stays.
   * @param  {number} amount  Amount of the opportunity.
   * @param  {number} percent Probability of the opportunity.
   * @return {void}
   */
  reprice: function($card, $from, $to, amount, percent) {
    var self        = window.reedcrm.oppKanban;
    var oldAmount   = parseFloat($card.attr('data-amount')) || 0;
    var oldPercent  = parseFloat($card.attr('data-percent')) || 0;
    var oldWeighted = oldAmount * oldPercent / 100;
    var weighted    = amount * percent / 100;

    if ($from.is($to)) {
      self.addToColumn($to, 0, amount - oldAmount, weighted - oldWeighted);
    } else {
      self.addToColumn($from, -1, -oldAmount, -oldWeighted);
      self.addToColumn($to, 1, amount, weighted);
    }
    self.addToSummary(amount - oldAmount, weighted - oldWeighted);

    $card.attr({ 'data-amount': amount, 'data-percent': percent });
    $card.find('.opk-card-amount').text(self.formatAmount(amount));
    $card.find('.opk-card-percent').text(percent + ' %');
  },

  /**
   * Put a card in line with its column: late or not, its probability changeable or not.
   *
   * @param  {jQuery} $card   Card.
   * @param  {jQuery} $column Column it stands in.
   * @return {void}
   */
  syncCard: function($card, $column) {
    var $board  = $('.opk-board');
    var kind    = $column.attr('data-kind');
    var decided = kind === 'won' || kind === 'lost';
    var dateEnd = $card.attr('data-date-end') || '';
    // Won and lost are decided: only an opportunity still open runs late
    var late    = !decided && dateEnd !== '' && dateEnd < ($board.attr('data-today') || '');
    var $badge  = $card.find('.todo-card-late-badge');

    $card.toggleClass('todo-card-late', late);
    if (late && !$badge.length) {
      $card.find('.todo-card-header').append(
        $('<span class="todo-card-late-badge"></span>')
          .attr('title', $board.attr('data-late-help') || '')
          .append('<i class="fas fa-exclamation-circle"></i> ')
          .append(document.createTextNode($board.attr('data-late-label') || ''))
      );
    } else if (!late) {
      $badge.remove();
    }

    // The probability of an opportunity won or lost is the decision itself: it changes by moving the card
    if ($board.data('editable')) {
      $card.find('.opk-card-percent').toggleClass('opk-editable opk-edit-percent', !decided);
    }

    window.reedcrm.oppKanban.renderGauge($card, $column);
  },

  /**
   * Draw the gauges of some cards.
   *
   * @param  {jQuery} $cards Cards.
   * @return {void}
   */
  renderGauges: function($cards) {
    $cards.each(function() {
      window.reedcrm.oppKanban.renderGauge($(this), $(this).closest('.opk-column'));
    });
  },

  /**
   * Draw the gauge of a card from its probability and its column, as the gauge of the project card draws itself
   * (opp_gauge.js): won fills it, lost empties it.
   *
   * @param  {jQuery} $card   Card.
   * @param  {jQuery} $column Column it stands in.
   * @return {void}
   */
  renderGauge: function($card, $column) {
    var gauge = $card.find('.opk-gauge')[0];

    if (!gauge) {
      return;
    }

    var kind    = $column.attr('data-kind');
    var state   = (kind === 'won' || kind === 'lost') ? kind : 'open';
    var percent = Math.max(0, Math.min(100, parseInt($card.attr('data-percent'), 10) || 0));

    if (state === 'won') {
      percent = 100;
    } else if (state === 'lost') {
      percent = 0;
    }

    var level = window.reedcrm.oppGauge.levels.filter(function(step) {
      return step <= percent;
    }).pop();

    gauge.setAttribute('data-state', state);
    gauge.setAttribute('data-level', String(level));
    gauge.querySelector('.reedcrm-opp-gauge-fill').style.width = percent + '%';
    gauge.querySelector('.reedcrm-opp-gauge-lost').setAttribute('aria-pressed', String(state === 'lost'));
    gauge.querySelector('.reedcrm-opp-gauge-won').setAttribute('aria-pressed', String(state === 'won'));
  },

  /**
   * A step of the gauge of a card: the probability is saved, the card going to the column of the step it reaches.
   * 100 % is won. An opportunity won or lost is opened again first, as when its card is dragged out of the column.
   *
   * @return {void}
   */
  pickStep: function() {
    var self     = window.reedcrm.oppKanban;
    var $card    = $(this).closest('.opk-card');
    var percent  = parseInt(this.getAttribute('data-percent'), 10) || 0;
    var kind     = $card.closest('.opk-column').attr('data-kind');
    var reopened = kind === 'won' || kind === 'lost';

    if ($card.hasClass('todo-card-saving')) {
      return;
    }
    if (percent >= 100) {
      self.moveTo($card, 'won');
      return;
    }
    if (!reopened && percent === (parseInt($card.attr('data-percent'), 10) || 0)) {
      return;
    }

    // Opened again but its probability refused: the page shows where the opportunity really stands
    var setPercent = function() {
      self.post('updateopppercent', { percent: percent }, $card, function(response) {
        self.placeByStep($card, percent, response);
      }, reopened ? function() {
        window.location.reload();
      } : null);
    };

    if (!reopened) {
      setPercent();
      return;
    }

    var fail = function(response) {
      $card.removeClass('todo-card-saving');
      self.flag($card, 'todo-card-error');
      self.notify(self.errorOf(response));
    };

    $card.addClass('todo-card-saving');
    $.ajax({
      url: self.closeUrl(),
      type: 'POST',
      dataType: 'json',
      data: { token: window.saturne.toolbox.getToken(), action: 'reopen', id: $card.attr('data-project-id'), type: 'project' },
      success: function(response) {
        if (response && response.success) {
          setPercent();
        } else {
          fail(response);
        }
      },
      error: function() {
        fail(null);
      }
    });
  },

  /**
   * Move a card to the won or the lost column, as when it is dragged there.
   *
   * @param  {jQuery} $card Card.
   * @param  {string} kind  'won' or 'lost'.
   * @return {void}
   */
  moveTo: function($card, kind) {
    var self  = window.reedcrm.oppKanban;
    var $from = $card.closest('.opk-column');
    var $to   = $('.opk-column[data-kind="' + kind + '"]').first();

    if (!$to.length || $to.is($from) || $card.hasClass('todo-card-saving')) {
      return;
    }

    // Where it stood, for it to go back there when the move is given up or refused
    $card.data('opkIndex', $from.find('.opk-sortable').children('.opk-card').index($card));
    $to.find('.opk-sortable').prepend($card);
    self.transfer($card, $from, $to);
    if ($('.opk-board').data('editable')) {
      $('.opk-sortable').sortable('refresh');
    }

    self.settle($card, $from, $to);
  },

  /**
   * Save a card landed in a column, once what the column asks for is answered: why for the lost one, which project
   * template for the won one, when there are some and the project was not filled from one yet.
   *
   * @param  {jQuery} $card Card.
   * @param  {jQuery} $from Column it left.
   * @param  {jQuery} $to   Column it landed in.
   * @return {void}
   */
  settle: function($card, $from, $to) {
    var self = window.reedcrm.oppKanban;
    var kind = $to.attr('data-kind');

    if (kind === 'lost') {
      self.askLost($card, $from, $to);
    } else if (kind === 'won' && $('#opkModelPopover').length && $card.attr('data-ask-model') === '1') {
      self.askModel($card, $from, $to);
    } else {
      self.save($card, $from, $to, {});
    }
  },

  /**
   * Show a card whose probability was saved: in the column of the step the probability led to, its amounts and
   * those of the columns following.
   *
   * @param  {jQuery} $card    Card.
   * @param  {number} percent  Probability saved.
   * @param  {Object} response Answer of updateopppercent, with the step.
   * @return {void}
   */
  placeByStep: function($card, percent, response) {
    var self  = window.reedcrm.oppKanban;
    var $from = $card.closest('.opk-column');
    var $to   = $('.opk-column[data-status-id="' + (parseInt(response.opp_status, 10) || 0) + '"]');

    if (!$to.length || $to.attr('data-kind') !== 'open') {
      $to = $from;
    }
    if (!$to.is($from)) {
      $to.find('.opk-sortable').prepend($card);
    }

    self.reprice($card, $from, $to, parseFloat($card.attr('data-amount')) || 0, percent);
    self.syncCard($card, $to);
    self.tidyColumn($from);
    self.tidyColumn($to);
    if ($('.opk-board').data('editable')) {
      $('.opk-sortable').sortable('refresh');
    }
  },

  /**
   * Change the counter and the amounts of a column.
   *
   * @param  {jQuery} $column  Column.
   * @param  {number} count    Opportunities added (or taken out, negative).
   * @param  {number} amount   Amount added.
   * @param  {number} weighted Weighted amount added.
   * @return {void}
   */
  addToColumn: function($column, count, amount, weighted) {
    var self  = window.reedcrm.oppKanban;
    var total = (parseInt($column.attr('data-count'), 10) || 0) + count;
    var sum   = (parseFloat($column.attr('data-amount')) || 0) + amount;
    var part  = (parseFloat($column.attr('data-weighted')) || 0) + weighted;

    $column.attr({ 'data-count': total, 'data-amount': sum, 'data-weighted': part });
    $column.find('.todo-column-count').text(total);
    $column.find('.opk-column-amount').text(self.formatAmount(sum));
    $column.find('.opk-column-weighted').text(self.formatAmount(part));
    $column.find('.opk-column-calllist').prop('disabled', total <= 0);
  },

  /**
   * Change the amount and the weighted amount of the board.
   *
   * @param  {number} amount   Amount added.
   * @param  {number} weighted Weighted amount added.
   * @return {void}
   */
  addToSummary: function(amount, weighted) {
    var self     = window.reedcrm.oppKanban;
    var $summary = $('.opk-summary');
    var total    = (parseFloat($summary.attr('data-amount')) || 0) + amount;
    var part     = (parseFloat($summary.attr('data-weighted')) || 0) + weighted;

    $summary.attr({ 'data-amount': total, 'data-weighted': part });
    $summary.find('.opk-summary-amount').text(self.formatAmount(total));
    $summary.find('.opk-summary-weighted').text(self.formatAmount(part));
  },

  /**
   * Keep a column tidy: "load more" at its end, the empty notice only when it has no card left.
   *
   * @param  {jQuery} $column Column.
   * @return {void}
   */
  tidyColumn: function($column) {
    var $body = $column.find('.opk-sortable');

    $body.append($body.children('.opk-load-more'));
    if ($body.children('.opk-card').length) {
      $body.children('.todo-empty').remove();
    } else if (!$body.children('.todo-empty').length) {
      $body.prepend($('<div class="todo-empty"></div>').text($('.opk-board').attr('data-empty-label') || ''));
    }
  },

  /**
   * Put a card back where it was taken from, once the move is given up or refused.
   *
   * @param  {jQuery} $card Card.
   * @param  {jQuery} $from Column it came from.
   * @param  {jQuery} $to   Column it was moved to.
   * @return {void}
   */
  putBack: function($card, $from, $to) {
    var self   = window.reedcrm.oppKanban;
    var $body  = $from.find('.opk-sortable');
    var $cards = $body.children('.opk-card');
    var index  = parseInt($card.data('opkIndex'), 10) || 0;
    var back   = parseFloat($card.attr('data-percent-before'));

    if (index < $cards.length) {
      $cards.eq(index).before($card);
    } else {
      $body.append($card);
    }

    // The card takes the probability it had before back
    if (isNaN(back)) {
      back = self.percentOf($from, parseFloat($card.attr('data-percent')) || 0);
    }
    self.reprice($card, $to, $from, parseFloat($card.attr('data-amount')) || 0, back);
    $card.removeAttr('data-percent-before');
    self.syncCard($card, $from);

    self.tidyColumn($from);
    self.tidyColumn($to);
  },

  /**
   * Save the move of a card: open the opportunity again when it was decided, then close it or give it its step.
   *
   * @param  {jQuery} $card     Card moved.
   * @param  {jQuery} $from     Column it left.
   * @param  {jQuery} $to       Column it landed in.
   * @param  {Object} closeData Reason and details of a loss, project template of a win.
   * @return {void}
   */
  save: function($card, $from, $to, closeData) {
    var self      = window.reedcrm.oppKanban;
    var projectId = $card.attr('data-project-id');
    var fromKind  = $from.attr('data-kind');
    var toKind    = $to.attr('data-kind');
    var calls     = [];

    if (fromKind === 'won' || fromKind === 'lost') {
      calls.push({ url: self.closeUrl(), data: { action: 'reopen', id: projectId, type: 'project' } });
    }
    if (toKind === 'won' || toKind === 'lost') {
      calls.push({ url: self.closeUrl(), data: $.extend({ id: projectId, type: 'project', status: toKind.toUpperCase() }, closeData) });
    } else {
      calls.push({ url: self.percentUrl(), data: { projectid: projectId, percent: $to.attr('data-percent'), oppstatus: $to.attr('data-status-id') } });
    }

    $card.addClass('todo-card-saving');

    var fail = function(message, reopened) {
      $card.removeClass('todo-card-saving');
      // Opened again but not moved: the page shows where the opportunity really stands
      if (reopened) {
        window.location.reload();
        return;
      }
      self.putBack($card, $from, $to);
      $card.addClass('todo-card-error');
      setTimeout(function() {
        $card.removeClass('todo-card-error');
      }, 1500);
      if ($.jnotify) {
        $.jnotify(message || $('.opk-board').attr('data-error-label'), 'error', true);
      }
    };

    var next = function(step) {
      if (step >= calls.length) {
        $card.removeClass('todo-card-saving').addClass('todo-card-saved');
        $card.removeAttr('data-percent-before');
        setTimeout(function() {
          $card.removeClass('todo-card-saved');
        }, 1500);
        return;
      }

      $.ajax({
        url: calls[step].url,
        type: 'POST',
        dataType: 'json',
        data: $.extend({ token: window.saturne.toolbox.getToken() }, calls[step].data),
        success: function(response) {
          if (response && response.success) {
            // Filled from a project template: told, and not asked again
            if (response.message) {
              $card.attr('data-ask-model', '0');
              self.notify(response.message, 'mesgs');
            }
            next(step + 1);
          } else {
            fail(self.errorOf(response), step > 0);
          }
        },
        error: function() {
          fail('', step > 0);
        }
      });
    };

    next(0);
  },

  /**
   * Text of an error answered by a page, which may send it as a list.
   *
   * @param  {Object} response Answer.
   * @return {string}          Error, empty when there is none.
   */
  errorOf: function(response) {
    var error = response && response.error;

    if (Array.isArray(error)) {
      return error.join(', ');
    }

    return typeof error === 'string' ? error : '';
  },

  /**
   * Ask why the opportunity of a card dropped on the lost column is lost, beside the card.
   *
   * @param  {jQuery} $card Card dropped.
   * @param  {jQuery} $from Column it left.
   * @param  {jQuery} $to   Lost column.
   * @return {void}
   */
  askLost: function($card, $from, $to) {
    $('#opkLostComment').val('');
    window.reedcrm.oppKanban.askBeside($('#opkLostPopover'), $card, $from, $to);
    $('#opkLostComment').trigger('focus');
  },

  /**
   * Ask which project template fills the project of a card dropped on the won column, beside the card.
   *
   * @param  {jQuery} $card Card dropped.
   * @param  {jQuery} $from Column it left.
   * @param  {jQuery} $to   Won column.
   * @return {void}
   */
  askModel: function($card, $from, $to) {
    window.reedcrm.oppKanban.askBeside($('#opkModelPopover'), $card, $from, $to);
    $('#opkModelPopover').trigger('focus');
  },

  /**
   * Open a question beside a card, which waits for its answer.
   *
   * @param  {jQuery} $popover Question.
   * @param  {jQuery} $card    Card dropped.
   * @param  {jQuery} $from    Column it left.
   * @param  {jQuery} $to      Column it landed in.
   * @return {void}
   */
  askBeside: function($popover, $card, $from, $to) {
    var self = window.reedcrm.oppKanban;

    self.pending = { card: $card, from: $from, to: $to };
    $card.addClass('todo-card-saving');
    // Moved from the gauge, the card may have landed in a column out of sight
    $card[0].scrollIntoView({ block: 'nearest', inline: 'nearest' });
    self.showPopover($popover, $card);
  },

  /**
   * Close as lost the opportunity waiting for its reason, with the details typed.
   *
   * @param  {string} reason Row ID of the reason in the dictionary.
   * @return {void}
   */
  confirmLost: function(reason) {
    window.reedcrm.oppKanban.answer($('#opkLostPopover'), { reason: reason, comment: $('#opkLostComment').val().trim() });
  },

  /**
   * Close as won the opportunity waiting for its project template.
   *
   * @param  {Object} closeData Project template picked, empty for none.
   * @return {void}
   */
  confirmWon: function(closeData) {
    window.reedcrm.oppKanban.answer($('#opkModelPopover'), closeData);
  },

  /**
   * Save the card waiting for the answer of a question.
   *
   * @param  {jQuery} $popover  Question.
   * @param  {Object} closeData Answer.
   * @return {void}
   */
  answer: function($popover, closeData) {
    var self    = window.reedcrm.oppKanban;
    var pending = self.pending;

    if (!pending) {
      return;
    }

    self.pending = null;
    $popover.prop('hidden', true);
    self.save(pending.card, pending.from, pending.to, closeData);
  },

  /**
   * Close the popovers. A card still waiting for the answer of its question goes back where it was.
   *
   * @return {void}
   */
  closePopovers: function() {
    var self    = window.reedcrm.oppKanban;
    var pending = self.pending;

    $('.opk-popover').prop('hidden', true);
    $('.opk-column-calllist').removeClass('opk-column-calllist-open');

    if (pending) {
      self.pending = null;
      pending.card.removeClass('todo-card-saving');
      self.putBack(pending.card, pending.from, pending.to);
    }
  },

  /**
   * Show a popover under an element of the board.
   *
   * @param  {jQuery} $popover Popover.
   * @param  {jQuery} $anchor  Element it opens under.
   * @return {void}
   */
  showPopover: function($popover, $anchor) {
    var offset = $anchor.offset();

    // Moved to the body, so that the overflow of the board never cuts it
    if (!$popover.parent().is('body')) {
      $popover.appendTo('body');
    }
    $popover.prop('hidden', false);

    var left = Math.min(offset.left, $(window).scrollLeft() + $(window).width() - $popover.outerWidth() - 12);
    $popover.css({ top: offset.top + $anchor.outerHeight() + 6, left: Math.max(8, left) });
  },

  /**
   * Open the creation of a call list from the "+" of a column: its label, then how many opportunities go in it.
   *
   * @param  {jQuery} $button "+" of the column.
   * @return {void}
   */
  openCallList: function($button) {
    var self     = window.reedcrm.oppKanban;
    var $popover = $('#opkCallListPopover');
    var $column  = $button.closest('.opk-column');
    var count    = parseInt($column.attr('data-count'), 10) || 0;
    var help     = String($('.opk-board').attr('data-calllist-help') || '');

    if ($button.prop('disabled')) {
      return;
    }
    if (!$popover.prop('hidden') && $popover.data('column') === $column.attr('data-column')) {
      self.closePopovers();
      return;
    }

    self.closePopovers();
    $popover.data('column', $column.attr('data-column'));
    $popover.find('#opkCallListLabel').val($button.attr('data-default-label') || '');
    help = help.replace('%count%', count).replace('%column%', $button.attr('data-column-label') || '');
    // A long column is added line after line: the wait is told before
    if (count > self.slowCount) {
      help += ' ' + ($('.opk-board').attr('data-calllist-slow') || '');
    }
    $popover.find('.opk-popover-help').text(help);
    self.idleCallList();
    $button.addClass('opk-column-calllist-open');

    self.showPopover($popover, $button);
    $popover.find('#opkCallListLabel').trigger('focus').trigger('select');
  },

  /**
   * Create the call list of the column the popover was opened on, then go to it.
   *
   * @return {void}
   */
  createCallList: function() {
    var self     = window.reedcrm.oppKanban;
    var $popover = $('#opkCallListPopover');
    var $submit  = $popover.find('.opk-popover-submit');

    if ($submit.prop('disabled')) {
      return;
    }
    // The label of the button stays on it, to be given back when the creation fails
    if (!$submit.data('label')) {
      $submit.data('label', $submit.text());
    }
    $submit.prop('disabled', true).text($('.opk-board').attr('data-calllist-busy') || $submit.data('label'));
    $submit.prepend('<i class="fas fa-spinner fa-spin"></i> ');
    $popover.addClass('opk-popover-busy');

    $.ajax({
      url: document.URL + window.saturne.toolbox.getQuerySeparator(document.URL) + 'action=createCallList',
      type: 'POST',
      dataType: 'json',
      data: {
        token: window.saturne.toolbox.getToken(),
        column: $popover.data('column'),
        label: $popover.find('#opkCallListLabel').val()
      },
      success: function(response) {
        if (response && response.success && response.url) {
          window.location.href = response.url;
          return;
        }
        self.idleCallList();
        if ($.jnotify) {
          $.jnotify(self.errorOf(response) || $('.opk-board').attr('data-error-label'), 'error', true);
        }
      },
      error: function() {
        self.idleCallList();
        if ($.jnotify) {
          $.jnotify($('.opk-board').attr('data-error-label'), 'error', true);
        }
      }
    });
  },

  /**
   * Let the creation of a call list be asked again.
   *
   * @return {void}
   */
  idleCallList: function() {
    var $popover = $('#opkCallListPopover');
    var $submit  = $popover.find('.opk-popover-submit');

    $popover.removeClass('opk-popover-busy');
    $submit.prop('disabled', false);
    if ($submit.data('label')) {
      $submit.text($submit.data('label'));
    }
  },

  /**
   * Go and get the next page of a column.
   *
   * @param  {jQuery} $column Column.
   * @return {void}
   */
  loadMore: function($column) {
    var self    = window.reedcrm.oppKanban;
    var $body   = $column.find('.opk-sortable');
    var $button = $body.children('.opk-load-more');
    var offset  = parseInt($body.attr('data-offset'), 10) || 0;

    if ($button.hasClass('todo-load-more-loading')) {
      return;
    }
    $button.addClass('todo-load-more-loading');

    $.ajax({
      url: document.URL + window.saturne.toolbox.getQuerySeparator(document.URL) + $.param({ action: 'loadColumn', column: $column.attr('data-column'), offset: offset }),
      type: 'POST',
      dataType: 'json',
      data: { token: window.saturne.toolbox.getToken() },
      success: function(response) {
        $button.removeClass('todo-load-more-loading');
        if (!response || !response.success) {
          return;
        }

        $button.before(response.html);
        $body.attr('data-offset', offset + (response.loaded || 0));
        self.renderGauges($body.children('.opk-card'));

        if (response.remaining > 0) {
          var label = String($('.opk-board').attr('data-load-more-label') || '%s').replace('%s', response.remaining);
          $button.attr('data-remaining', response.remaining).find('.todo-load-more-text').text(label);
        } else {
          $button.remove();
        }

        if ($('.opk-board').data('editable')) {
          $('.opk-sortable').sortable('refresh');
        }
      },
      error: function() {
        $button.removeClass('todo-load-more-loading');
      }
    });
  },

  /**
   * Send a change of an opportunity to the page the project card saves its own with, the card waiting meanwhile.
   *
   * @param  {string}   action    Action of the page (updateopptitle, updateoppamount...).
   * @param  {Object}   data      Values sent, the project being the one of the card.
   * @param  {jQuery}   $card     Card.
   * @param  {Function} onSuccess Called with the answer when the change is saved.
   * @param  {Function} onError   Called when it is not.
   * @return {void}
   */
  post: function(action, data, $card, onSuccess, onError) {
    var self = window.reedcrm.oppKanban;
    var fail = function(response) {
      $card.removeClass('todo-card-saving');
      self.flag($card, 'todo-card-error');
      self.notify(self.errorOf(response));
      if (onError) {
        onError();
      }
    };

    $card.addClass('todo-card-saving');

    $.ajax({
      url: window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=' + action),
      type: 'POST',
      dataType: 'json',
      data: $.extend({ token: window.saturne.toolbox.getToken(), projectid: $card.attr('data-project-id') }, data),
      success: function(response) {
        if (!response || !response.success) {
          fail(response);
          return;
        }
        $card.removeClass('todo-card-saving');
        self.flag($card, 'todo-card-saved');
        if (onSuccess) {
          onSuccess(response);
        }
      },
      error: function() {
        fail(null);
      }
    });
  },

  /**
   * Flag a card for a while, saved or refused.
   *
   * @param  {jQuery} $card    Card.
   * @param  {string} cssClass Class of the flag.
   * @return {void}
   */
  flag: function($card, cssClass) {
    $card.addClass(cssClass);
    setTimeout(function() {
      $card.removeClass(cssClass);
    }, 1500);
  },

  /**
   * Tell an error, or what was done.
   *
   * @param  {string} message Text, the generic error when empty.
   * @param  {string} [style] 'mesgs' for what was done, an error otherwise, which stays until it is closed.
   * @return {void}
   */
  notify: function(message, style) {
    if (!$.jnotify) {
      return;
    }
    if (style === 'mesgs') {
      // The name of a project template comes with it, as text
      $.jnotify($('<div>').text(message).html(), 3000, false, { remove: function() {} });
    } else {
      $.jnotify(message || $('.opk-board').attr('data-error-label'), 'error', true);
    }
  },

  /**
   * Turn a value of a card into a field: saved with Enter or when left, given up with Escape.
   *
   * @param  {jQuery}   $value   Element showing the value, the field taking its content's place.
   * @param  {jQuery}   $field   Field.
   * @param  {string}   original Value the field opens on.
   * @param  {Function} onSave   Called with the value typed, when it changed.
   * @return {void}
   */
  editInPlace: function($value, $field, original, onSave) {
    var content  = $value.contents().detach();
    var done     = false;
    var isTyping = false;
    var timer    = null;
    var finish   = function(keep) {
      if (done) {
        return;
      }
      done = true;
      clearTimeout(timer);

      // A half typed date reads as an empty value: what was there is kept
      var typed = String($field.val() || '').trim();
      var valid = !($field[0].validity && $field[0].validity.badInput);

      $field.remove();
      $value.removeClass('opk-editing').append(content);
      if (keep && valid && typed !== original) {
        onSave(typed);
      }
    };

    $value.addClass('opk-editing').append($field);
    $field.trigger('focus');
    if ($field.is('textarea, input[type="text"]')) {
      $field.trigger('select');
    }

    $field.on('blur', function() {
      finish(true);
    });
    $field.on('keydown', function(event) {
      if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        finish(true);
      } else if (event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        finish(false);
      } else if ($field.is('input[type="date"]')) {
        // Typing a date rewrites it segment by segment, each one raising a change: only a date picked is saved at once
        isTyping = true;
        clearTimeout(timer);
        timer = setTimeout(function() {
          isTyping = false;
        }, 1500);
      }
    });
    $field.on('change', function() {
      if ($field.is('input[type="date"]') && !isTyping) {
        finish(true);
      }
    });
    $field.on('mousedown click', function(event) {
      event.stopPropagation();
    });
  },

  /**
   * Change the title of an opportunity in place.
   *
   * @return {void}
   */
  editTitle: function() {
    var self   = window.reedcrm.oppKanban;
    var $title = $(this);
    var $card  = $title.closest('.opk-card');

    if ($title.hasClass('opk-editing')) {
      return;
    }

    var original = $title.text().trim();

    self.editInPlace($title, $('<textarea class="todo-inline-edit"></textarea>').val(original), original, function(typed) {
      if (typed === '') {
        return;
      }
      $title.text(typed);
      self.post('updateopptitle', { title: typed }, $card, null, function() {
        $title.text(original);
      });
    });
  },

  /**
   * Change the amount of an opportunity in place, the totals of its column and of the board following.
   *
   * @return {void}
   */
  editAmount: function() {
    var self    = window.reedcrm.oppKanban;
    var $amount = $(this);
    var $card   = $amount.closest('.opk-card');

    if ($amount.hasClass('opk-editing')) {
      return;
    }

    // Written the way the user types it, the decimal separator of his language included
    var amount   = parseFloat($card.attr('data-amount')) || 0;
    var original = amount.toLocaleString($('.opk-board').attr('data-locale') || undefined, { useGrouping: false, maximumFractionDigits: 2 });
    var $field   = $('<input type="text" inputmode="decimal" class="todo-inline-edit opk-inline-input">').val(original);

    self.editInPlace($amount, $field, original, function(typed) {
      self.post('updateoppamount', { amount: typed }, $card, function(response) {
        var $column = $card.closest('.opk-column');
        self.reprice($card, $column, $column, parseFloat(response.amount) || 0, parseFloat($card.attr('data-percent')) || 0);
      });
    });
  },

  /**
   * Change the probability of an opportunity in place. The step follows it, as on the project card: the card moves to
   * the column of its new step.
   *
   * @return {void}
   */
  editPercent: function() {
    var self     = window.reedcrm.oppKanban;
    var $percent = $(this);
    var $card    = $percent.closest('.opk-card');

    if ($percent.hasClass('opk-editing')) {
      return;
    }

    var original = String(parseInt($card.attr('data-percent'), 10) || 0);
    var $field   = $('<input type="number" min="0" max="100" step="1" class="todo-inline-edit opk-inline-input opk-inline-percent">').val(original);

    self.editInPlace($percent, $field, original, function(typed) {
      var percent = parseInt(typed, 10);

      if (isNaN(percent) || percent < 0 || percent > 100) {
        self.flag($card, 'todo-card-error');
        return;
      }

      self.post('updateopppercent', { percent: percent }, $card, function(response) {
        self.placeByStep($card, percent, response);
      });
    });
  },

  /**
   * Change the start or the end date of an opportunity in place, the other one going back as it was.
   *
   * @return {void}
   */
  editDate: function() {
    var self   = window.reedcrm.oppKanban;
    var $date  = $(this);
    var $value = $date.find('.todo-date-value');
    var $card  = $date.closest('.opk-card');
    var bound  = $date.attr('data-bound') === 'start' ? 'start' : 'end';

    if ($value.hasClass('opk-editing')) {
      return;
    }

    var original = $card.attr('data-date-' + bound) || '';

    self.editInPlace($value, $('<input type="date" class="todo-date-input">').val(original), original, function(typed) {
      var dates = {
        start: $card.attr('data-date-start') || '',
        end: $card.attr('data-date-end') || ''
      };
      dates[bound] = typed;

      // An end date before the start date is refused before the round trip
      if (dates.start !== '' && dates.end !== '' && dates.end < dates.start) {
        self.flag($card, 'todo-card-error');
        return;
      }

      self.post('updateoppdates', { date_start: dates.start, date_end: dates.end }, $card, function(response) {
        $.each(['start', 'end'], function(index, savedBound) {
          $card.attr('data-date-' + savedBound, response[savedBound] || '');
          $card.find('.opk-card-date[data-bound="' + savedBound + '"] .todo-date-value').text(response[savedBound] ? response[savedBound + '_formatted'] : '-');
        });
        self.syncCard($card, $card.closest('.opk-column'));
      });
    });
  },

  /**
   * Open or close the sales representative selector of a card, filled from the users of the board.
   *
   * @param  {Event} event Click.
   * @return {void}
   */
  toggleSalesRep: function(event) {
    var self      = window.reedcrm.oppKanban;
    var $wrapper  = $(this).closest('.opk-edit-salesrep');
    var $dropdown = $wrapper.children('.todo-owner-dropdown');
    var $options  = $dropdown.children('.todo-user-options');
    var opened    = $dropdown.hasClass('visible');
    var current   = parseInt($wrapper.attr('data-current-user'), 10) || 0;

    event.stopPropagation();
    self.closeDropdowns();
    if (opened) {
      return;
    }

    if (!$options.data('filled')) {
      $options.html($('#opkUserOptions').html()).data('filled', 1);
    }
    $options.children('.todo-user-option').each(function() {
      var isCurrent = (parseInt($(this).attr('data-value'), 10) || 0) === current;

      $(this).toggleClass('assigned', isCurrent).children('.todo-option-check').remove();
      if (isCurrent) {
        $(this).append('<i class="fas fa-check todo-option-check"></i>');
      }
    });

    $dropdown.addClass('visible');
    $wrapper.closest('.opk-card').addClass('todo-card-dropdown-open');
    $dropdown.find('.todo-owner-search').val('').trigger('input').trigger('focus');
  },

  /**
   * Filter the users of an open selector on the text typed.
   *
   * @return {void}
   */
  filterSalesReps: function() {
    var query = String($(this).val() || '').toLowerCase();

    $(this).siblings('.todo-user-options').children('.todo-user-option').each(function() {
      var search = String($(this).attr('data-search') || '');
      $(this).toggleClass('hidden', query !== '' && search.indexOf(query) === -1);
    });
  },

  /**
   * Give the opportunity of a card the sales representative picked.
   *
   * @param  {Event} event Click.
   * @return {void}
   */
  pickSalesRep: function(event) {
    var self     = window.reedcrm.oppKanban;
    var $option  = $(this);
    var $wrapper = $option.closest('.opk-edit-salesrep');
    var $card    = $wrapper.closest('.opk-card');

    event.stopPropagation();
    if ($option.hasClass('assigned')) {
      return;
    }

    var userId = parseInt($option.attr('data-value'), 10) || 0;
    var before = {
      id: parseInt($wrapper.attr('data-current-user'), 10) || 0,
      initials: $wrapper.find('.opk-initial').text(),
      name: $wrapper.find('.opk-card-salesrep').text(),
      photo: $wrapper.find('.opk-photo').attr('src') || ''
    };

    self.closeDropdowns();
    self.paintSalesRep($wrapper, userId, userId > 0 ? String($option.attr('data-initial') || '') : '?', userId > 0 ? $option.text().trim() : '', String($option.attr('data-photo') || ''));
    self.post('updateoppsalesrep', { salesrepid: userId }, $card, function(response) {
      var newId = parseInt(response.new_salesrep_id, 10) || 0;

      // Once removed, the sales representative gives way to the next one, until then among the other people of the card
      if (newId !== userId) {
        var $person = $wrapper.siblings('.opk-person[data-user-id="' + newId + '"]');
        self.paintSalesRep($wrapper, newId, $person.text(), response.new_salesrep_name, $person.find('.opk-photo').attr('src') || '');
      }
    }, function() {
      self.paintSalesRep($wrapper, before.id, before.initials, before.id > 0 ? before.name : '', before.photo);
    });
  },

  /**
   * Show a sales representative on a card.
   *
   * @param  {jQuery} $wrapper Sales representative of the card.
   * @param  {number} userId   User, 0 for none.
   * @param  {string} initials Initials of the user.
   * @param  {string} fullname Name of the user, empty for none.
   * @param  {string} photo    Thumbnail of the user, empty for none.
   * @return {void}
   */
  paintSalesRep: function($wrapper, userId, initials, fullname, photo) {
    var $initial = $wrapper.find('.opk-initial');
    var $others  = $wrapper.siblings('.opk-person');

    // The new sales representative may be one of the other people of the card: he shows once
    $others.each(function() {
      $(this).toggle((parseInt($(this).attr('data-user-id'), 10) || 0) !== userId);
    });
    $wrapper.siblings('.todo-separator').toggle($others.filter(function() {
      return (parseInt($(this).attr('data-user-id'), 10) || 0) !== userId;
    }).length > 0);

    $wrapper.attr('data-current-user', userId);
    $initial.text(userId > 0 ? initials : '?').toggleClass('opk-initial-empty', userId <= 0);
    if (userId > 0 && photo) {
      $initial.append($('<img class="opk-photo" alt="" loading="lazy">').attr('src', photo));
    }
    $wrapper.find('.opk-card-salesrep')
      .text(userId > 0 ? fullname : ($('.opk-board').attr('data-no-salesrep-label') || ''))
      .toggleClass('opk-card-salesrep-empty', userId <= 0);
  },

  /**
   * Close the sales representative selectors.
   *
   * @return {void}
   */
  closeDropdowns: function() {
    $('.opk-board .todo-owner-dropdown.visible').removeClass('visible').closest('.opk-card').removeClass('todo-card-dropdown-open');
  },

  /**
   * Write an amount the way the page does.
   *
   * @param  {number} amount Amount.
   * @return {string}        Formatted amount.
   */
  formatAmount: function(amount) {
    var $board = $('.opk-board');

    try {
      return new Intl.NumberFormat($board.attr('data-locale') || undefined, {
        style: 'currency',
        currency: $board.attr('data-currency') || 'EUR'
      }).format(amount);
    } catch (error) {
      return amount.toFixed(2);
    }
  },

  /**
   * Page closing and opening again an opportunity, the one of the probability gauge.
   *
   * @return {string} URL.
   */
  closeUrl: function() {
    return window.reedcrm.moduleUrl('/ajax/close_record.php');
  },

  /**
   * Page saving the probability and the step, the one of the probability gauge.
   *
   * @return {string} URL.
   */
  percentUrl: function() {
    return window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateopppercent');
  }

};

$(document).ready(function() {
  window.reedcrm.oppKanban.init();
});
