<?php
/* Copyright (C) 2026 EVARISK
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/frontend/reedcrm_pwa_list_actions.tpl.php
 * \ingroup reedcrm
 * \brief   Reusable fragment: call, copy the number and write an e-mail, at the bottom of a card of the App lists.
 *          Expects $row, with its call_phone, its mail_to and, when it is not the number of the card, its call_name
 *          (whose number it is). The copy is handled by js/modules/pwa_call_list.js.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;
?>
<div class="pwa-list-actions">
    <?php if ($row->call_phone !== '') : ?>
        <a class="pwa-list-call" href="tel:<?php echo dol_escape_htmltag(preg_replace('/[^0-9+*#]/', '', $row->call_phone)); ?>" aria-label="<?php echo dol_escape_htmltag(trim($langs->trans('Call') . ' ' . ($row->call_name ?? '')) . ' ' . $row->call_phone); ?>">
            <i class="fas fa-phone"></i>
            <span class="pwa-list-call-text">
                <?php echo dol_escape_htmltag(reedcrm_format_phone($row->call_phone)); ?>
                <?php if (!empty($row->call_name)) : ?>
                    <span class="pwa-list-call-name"><?php echo dol_escape_htmltag($row->call_name); ?></span>
                <?php endif; ?>
            </span>
        </a>
        <button type="button" class="pwa-list-btn" data-action="copy-phone" data-phone="<?php echo dol_escape_htmltag($row->call_phone); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('CopyPhoneNumber')); ?>"><i class="fas fa-copy"></i></button>
    <?php else : ?>
        <span class="pwa-list-no-phone"><i class="fas fa-phone-slash"></i> <?php echo $langs->trans('NoPhoneNumber'); ?></span>
    <?php endif; ?>
    <?php if ($row->mail_to !== '') : ?>
        <a class="pwa-list-btn" href="mailto:<?php echo dol_escape_htmltag($row->mail_to); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Email') . ' ' . $row->mail_to); ?>"><i class="fas fa-envelope"></i></a>
    <?php endif; ?>
</div>
