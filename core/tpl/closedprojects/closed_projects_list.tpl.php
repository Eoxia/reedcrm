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
 * \file    core/tpl/closedprojects/closed_projects_list.tpl.php
 * \ingroup reedcrm
 * \brief   Closed projects of the bin, one card each: how and when it was closed, the people met on it, and what to do.
 *          Expects $projects (reedcrm_closed_projects_fetch()), $pageUrl, $permissionToWrite, $permissionToDelete,
 *          $permissionToCreateContact, $conf, $langs.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

if (empty($projects)) : ?>
    <div class="closed-projects-empty"><i class="fas fa-trash-alt"></i> <?php echo $langs->trans('ClosedProjectsNone'); ?></div>
    <?php return;
endif; ?>

<div class="closed-projects">
    <?php foreach ($projects as $closedProject) : ?>
        <div class="closed-project" data-project-id="<?php echo $closedProject['id']; ?>">
            <div class="closed-project__head">
                <a class="closed-project__ref" href="<?php echo DOL_URL_ROOT . '/projet/card.php?id=' . $closedProject['id']; ?>"><?php echo img_picto('', 'project', 'class="pictofixedwidth"') . dol_escape_htmltag($closedProject['ref']); ?></a>
                <?php if ($closedProject['title'] !== '') : ?>
                    <span class="closed-project__title"><?php echo dol_escape_htmltag($closedProject['title']); ?></span>
                <?php endif; ?>
                <?php if ($closedProject['state'] !== '') : ?>
                    <span class="closed-project__state closed-project__state--<?php echo $closedProject['state']; ?>">
                        <?php echo $langs->trans($closedProject['state'] === 'won' ? 'ReedCRMBannerWon' : 'ReedCRMBannerLost') . ($closedProject['reason'] !== '' ? ' - ' . dol_escape_htmltag($closedProject['reason']) : ''); ?>
                    </span>
                <?php endif; ?>

                <div class="closed-project__actions">
                    <?php if ($permissionToWrite) : ?>
                        <form method="POST" action="<?php echo dol_escape_htmltag($pageUrl); ?>">
                            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                            <input type="hidden" name="action" value="reopen">
                            <input type="hidden" name="id" value="<?php echo $closedProject['id']; ?>">
                            <button type="submit" class="closed-project__button"><i class="fas fa-undo"></i> <?php echo $langs->trans('ReOpen'); ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($permissionToDelete) : ?>
                        <a class="closed-project__button closed-project__button--delete" href="<?php echo dol_escape_htmltag($pageUrl . '&action=ask_delete&id=' . $closedProject['id'] . '&token=' . newToken()); ?>"><i class="fas fa-trash"></i> <?php echo $langs->trans('ClosedProjectsDelete'); ?></a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="closed-project__meta">
                <?php if ($closedProject['date_close'] > 0) : ?>
                    <span><i class="far fa-calendar-times"></i> <?php echo $langs->trans($closedProject['closer'] !== '' ? 'ClosedProjectsClosedOnBy' : 'ClosedProjectsClosedOn', dol_print_date($closedProject['date_close'], 'day', 'tzuserrel'), dol_escape_htmltag($closedProject['closer'])); ?></span>
                <?php endif; ?>
                <?php if ($closedProject['soc_id'] > 0) : ?>
                    <a href="<?php echo DOL_URL_ROOT . '/societe/card.php?socid=' . $closedProject['soc_id']; ?>"><i class="fas fa-building"></i> <?php echo dol_escape_htmltag($closedProject['soc_name']); ?></a>
                <?php endif; ?>
                <?php if ($closedProject['amount'] > 0) : ?>
                    <span><i class="fas fa-money-check-alt"></i> <?php echo price($closedProject['amount'], 0, $langs, 1, -1, 'MT', $conf->currency); ?></span>
                <?php endif; ?>
            </div>

            <?php // The business card of the opportunity list, one per person ?>
            <div class="closed-project__people">
                <?php foreach ($closedProject['people'] as $person) :
                    $personName = trim($person['firstname'] . ' ' . $person['lastname']) ?: ($person['email'] ?: $person['phone']); ?>
                    <div class="reedcrm-bizcard<?php echo empty($person['contact_id']) ? ' closed-project__person--typed' : ''; ?>">
                        <div class="reedcrm-bizcard-avatar reedcrm-bizcard-avatar-c<?php echo crc32(dol_strtolower($personName)) % 8; ?>" aria-hidden="true"><?php echo dol_escape_htmltag(reedcrm_contact_card_initials($personName)); ?></div>
                        <div class="reedcrm-bizcard-body">
                            <div class="reedcrm-bizcard-name">
                                <?php if (!empty($person['contact_id'])) : ?>
                                    <a href="<?php echo DOL_URL_ROOT . '/contact/card.php?id=' . $person['contact_id']; ?>"><?php echo dol_escape_htmltag($personName); ?></a>
                                <?php else : ?>
                                    <?php echo dol_escape_htmltag($personName); ?>
                                <?php endif; ?>
                                <?php if ($person['job'] !== '') : ?>
                                    <span class="closed-project__job"><?php echo dol_escape_htmltag($person['job']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="reedcrm-bizcard-line">
                                <?php if ($person['phone'] !== '') : ?>
                                    <a class="reedcrm-bizcard-item reedcrm-bizcard-phone" href="tel:<?php echo dol_escape_htmltag(preg_replace('/[^0-9+]/', '', $person['phone'])); ?>"><i class="fas fa-phone-alt"></i><?php echo dol_escape_htmltag(reedcrm_format_phone($person['phone'])); ?></a>
                                <?php endif; ?>
                                <?php if ($person['email'] !== '') : ?>
                                    <a class="reedcrm-bizcard-item reedcrm-bizcard-email" href="mailto:<?php echo dol_escape_htmltag($person['email']); ?>"><i class="fas fa-envelope"></i><span class="reedcrm-bizcard-value"><?php echo dol_escape_htmltag($person['email']); ?></span></a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (empty($person['contact_id']) && $permissionToCreateContact) : ?>
                            <form method="POST" action="<?php echo dol_escape_htmltag($pageUrl); ?>">
                                <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                                <input type="hidden" name="action" value="savecontact">
                                <input type="hidden" name="id" value="<?php echo $closedProject['id']; ?>">
                                <button type="submit" class="closed-project__button closed-project__button--save" title="<?php echo dol_escape_htmltag($langs->trans('ClosedProjectsSaveContactHelp')); ?>"><i class="fas fa-user-plus"></i> <?php echo $langs->trans('ClosedProjectsSaveContact'); ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($closedProject['people'])) : ?>
                    <span class="closed-project__nobody"><i class="fas fa-user-slash"></i> <?php echo $langs->trans('ClosedProjectsNoContact'); ?></span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
