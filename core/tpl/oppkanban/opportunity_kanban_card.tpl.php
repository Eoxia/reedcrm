<?php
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
 * \file    core/tpl/oppkanban/opportunity_kanban_card.tpl.php
 * \ingroup reedcrm
 * \brief   Card of an opportunity on the opportunity board, with the classes of the cards of the todo board: title,
 *          sales representative, dates, amount and probability are changed in place, the probability on the gauge of
 *          the project card too, and the documents of the project are counted
 *
 * Rendered by opportunity_kanban_board.tpl.php or view/opportunity_kanban.php (inherits its scope). Expects:
 * - $card              array     One card of reedcrmOppKanbanGetCards()
 * - $permissionToWrite bool      Whether the user may change an opportunity
 * - $projectModels     array     Project templates offered on a win, from reedcrm_project_model_get_models()
 * - $langs             Translate Translation object
 */

// The probability of an opportunity won or lost is the decision itself: it changes by moving the card
$cardPercentEditable = $permissionToWrite && $card['decided'] === false;
?>
<div class="todo-card opk-card<?php echo $card['late'] ? ' todo-card-late' : ''; ?>" data-project-id="<?php echo $card['id']; ?>"
     data-amount="<?php echo (float) $card['amount']; ?>" data-percent="<?php echo $card['percent'] !== null ? $card['percent'] : ''; ?>"
     data-date-start="<?php echo dol_escape_htmltag($card['date_start_raw']); ?>" data-date-end="<?php echo dol_escape_htmltag($card['date_end_raw']); ?>"
     data-ask-model="<?php echo $card['model'] === '' && !isset($projectModels[$card['id']]) ? 1 : 0; ?>">

    <!-- Reference + late flag + todo board of the project -->
    <div class="todo-card-header">
        <a href="<?php echo $card['url']; ?>" class="todo-card-ref" target="_blank">
            <i class="fas fa-external-link-alt"></i> <?php echo dol_escape_htmltag($card['ref']); ?>
        </a>
        <?php if ($card['late']) : ?>
            <span class="todo-card-late-badge" title="<?php echo dol_escape_htmltag($langs->trans('OppKanbanLateHelp')); ?>">
                <i class="fas fa-exclamation-circle"></i> <?php echo $langs->trans('TodoLateEvent'); ?>
            </span>
        <?php endif; ?>
        <?php if ($card['todo_url'] !== '') : ?>
        <a href="<?php echo dol_escape_htmltag($card['todo_url']); ?>" class="opk-card-todo" target="_blank"
           title="<?php echo dol_escape_htmltag($langs->transnoentities('OppKanbanSeeTodo')); ?>"
           aria-label="<?php echo dol_escape_htmltag($langs->transnoentities('OppKanbanSeeTodo')); ?>">
            <i class="fas fa-clipboard-check"></i>
        </a>
        <?php endif; ?>
    </div>

    <?php // The gauge of the project card (_opp-gauge.scss), drawn by opportunity_kanban.js from the card and its
    // column: a step sets the probability, 100 % and the happy face move the card to won, the sad face to lost ?>
    <div class="opk-gauge reedcrm-opp-gauge-controls">
        <button type="button" class="reedcrm-opp-gauge-face reedcrm-opp-gauge-lost" title="<?php echo dol_escape_htmltag($langs->trans('OppStatusLOST')); ?>"
                aria-label="<?php echo dol_escape_htmltag($langs->trans('OppStatusLOST')); ?>" aria-pressed="false"<?php echo $permissionToWrite ? '' : ' disabled'; ?>>&#x1F622;</button>
        <span class="reedcrm-opp-gauge-bar">
            <span class="reedcrm-opp-gauge-fill"></span>
            <span class="reedcrm-opp-gauge-steps">
                <?php foreach ([20, 40, 60, 80, 100] as $gaugeStep) : ?>
                    <button type="button" data-percent="<?php echo $gaugeStep; ?>" title="<?php echo $gaugeStep; ?> %"
                            aria-label="<?php echo dol_escape_htmltag($langs->trans('ReedCRMBannerProbabilityStep', $gaugeStep . ' %')); ?>"<?php echo $permissionToWrite ? '' : ' disabled'; ?>></button>
                <?php endforeach; ?>
            </span>
        </span>
        <button type="button" class="reedcrm-opp-gauge-face reedcrm-opp-gauge-won" title="<?php echo dol_escape_htmltag($langs->trans('OppStatusWON')); ?>"
                aria-label="<?php echo dol_escape_htmltag($langs->trans('OppStatusWON')); ?>" aria-pressed="false"<?php echo $permissionToWrite ? '' : ' disabled'; ?>>&#x1F60D;</button>
    </div>

    <!-- Title of the opportunity, the reference above opening it -->
    <div class="todo-card-label opk-card-title<?php echo $permissionToWrite ? ' todo-editable-label opk-edit-title' : ''; ?>"><?php echo dol_escape_htmltag($card['title']); ?></div>

    <!-- Third party, then the contact of the opportunity: name, phone to call, e-mail to write to -->
    <?php if ($card['soc_id'] > 0 || $card['contact_name'] !== '' || $card['contact_phone'] !== '' || $card['contact_email'] !== '') : ?>
        <div class="todo-card-links">
            <?php if ($card['soc_id'] > 0) : ?>
                <a class="todo-link-badge" href="<?php echo $card['soc_url']; ?>" target="_blank" title="<?php echo dol_escape_htmltag($card['soc_name']); ?>">
                    <i class="fas fa-building"></i> <?php echo dol_escape_htmltag($card['soc_name']); ?>
                </a>
            <?php endif; ?>
            <?php if ($card['contact_name'] !== '') : ?>
                <span class="todo-link-badge todo-link-contact" title="<?php echo dol_escape_htmltag($langs->trans('Contact')); ?>">
                    <i class="fas fa-user"></i> <?php echo dol_escape_htmltag($card['contact_name']); ?>
                </span>
            <?php endif; ?>
            <?php if ($card['contact_phone'] !== '') : ?>
                <a class="todo-link-badge opk-link-phone" href="tel:<?php echo dol_escape_htmltag(preg_replace('/[^0-9+]/', '', $card['contact_phone'])); ?>" title="<?php echo dol_escape_htmltag($langs->trans('Phone')); ?>">
                    <i class="fas fa-phone"></i> <?php echo dol_escape_htmltag(reedcrm_format_phone($card['contact_phone'])); ?>
                </a>
            <?php endif; ?>
            <?php if ($card['contact_email'] !== '') : ?>
                <a class="todo-link-badge opk-link-email" href="mailto:<?php echo dol_escape_htmltag($card['contact_email']); ?>" title="<?php echo dol_escape_htmltag($card['contact_email']); ?>">
                    <i class="fas fa-envelope"></i>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- On one line as on the cards of the todo board: the sales representative, coloured as the column and picked from
         the users of the board, then the other people. Their photo covers their initials, left when it cannot load -->
    <div class="todo-card-people">
        <div class="todo-owner-wrapper opk-salesrep<?php echo $permissionToWrite ? ' opk-edit-salesrep' : ''; ?>" data-current-user="<?php echo !empty($card['salesrep']) ? $card['salesrep']['id'] : 0; ?>"
             title="<?php echo dol_escape_htmltag($permissionToWrite ? $langs->trans('OppKanbanChangeSalesRep') : ''); ?>">
            <span class="todo-initial opk-initial<?php echo empty($card['salesrep']) ? ' opk-initial-empty' : ''; ?>"><?php echo dol_escape_htmltag(!empty($card['salesrep']) ? $card['salesrep']['initials'] : '?'); ?><?php if (!empty($card['salesrep']['photo'])) : ?><img class="opk-photo" src="<?php echo dol_escape_htmltag($card['salesrep']['photo']); ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="opk-card-salesrep<?php echo empty($card['salesrep']) ? ' opk-card-salesrep-empty' : ''; ?>"><?php echo dol_escape_htmltag(!empty($card['salesrep']) ? $card['salesrep']['fullname'] : $langs->trans('OppKanbanNoSalesRep')); ?></span>
            <?php if ($permissionToWrite) : ?>
                <div class="todo-owner-dropdown">
                    <input type="text" class="todo-owner-search" placeholder="<?php echo dol_escape_htmltag($langs->trans('Search')); ?>..." autocomplete="off">
                    <div class="todo-user-options"></div>
                </div>
            <?php endif; ?>
        </div>
        <?php // The other sales representatives and project leaders, their name and role told on hover ?>
        <?php if (!empty($card['people'])) : ?>
            <span class="todo-separator">|</span>
            <?php foreach ($card['people'] as $person) : ?>
                <span class="todo-initial opk-initial opk-person" data-user-id="<?php echo $person['id']; ?>" title="<?php echo dol_escape_htmltag($person['fullname'] . ' - ' . $person['role']); ?>"><?php echo dol_escape_htmltag($person['initials']); ?><?php if (!empty($person['photo'])) : ?><img class="opk-photo" src="<?php echo dol_escape_htmltag($person['photo']); ?>" alt="" loading="lazy"><?php endif; ?></span>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Start and end dates, on a row of their own as on the cards of the todo board -->
    <?php if ($permissionToWrite || $card['date_start'] !== '' || $card['date_end'] !== '') : ?>
        <div class="todo-dates-row opk-card-dates">
            <?php foreach (['start' => ['DateStart', 'fa-calendar-plus'], 'end' => ['DateEnd', 'fa-calendar-check']] as $bound => $dateDisplay) : ?>
                <span class="todo-date opk-card-date<?php echo $permissionToWrite ? ' todo-editable-date opk-edit-date' : ''; ?>" data-bound="<?php echo $bound; ?>" title="<?php echo dol_escape_htmltag($langs->trans($dateDisplay[0])); ?>">
                    <i class="fas <?php echo $dateDisplay[1]; ?>"></i> <span class="todo-date-value"><?php echo $card['date_' . $bound] !== '' ? dol_escape_htmltag($card['date_' . $bound]) : '-'; ?></span>
                </span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Documents of the project, only the types it holds, on a row of their own -->
    <?php if (!empty($card['elements'])) : ?>
        <div class="opk-card-elements">
            <?php foreach ($card['elements'] as $element) : ?>
                <a class="opk-card-element" href="<?php echo dol_escape_htmltag($card['elements_url']); ?>" target="_blank"
                   title="<?php echo dol_escape_htmltag($langs->transnoentities($element['label'], $element['count'])); ?>">
                    <?php echo img_picto('', $element['picto']); ?><span><?php echo $element['count']; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Amount and probability -->
    <div class="opk-card-footer">
        <span class="opk-card-amount<?php echo $permissionToWrite ? ' opk-editable opk-edit-amount' : ''; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityAmount')); ?>"><?php echo dol_escape_htmltag($card['amount_fmt']); ?></span>
        <span class="opk-card-percent<?php echo $cardPercentEditable ? ' opk-editable opk-edit-percent' : ''; ?>" title="<?php echo dol_escape_htmltag($langs->trans('OpportunityProbability')); ?>"><?php echo $card['percent'] !== null ? $card['percent'] . ' %' : '- %'; ?></span>
    </div>
</div>
