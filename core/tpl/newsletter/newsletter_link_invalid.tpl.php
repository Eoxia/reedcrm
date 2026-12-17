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
 * \file    core/tpl/newsletter/newsletter_link_invalid.tpl.php
 * \ingroup reedcrm
 * \brief   Public page of a link of a newsletter mail that was altered: in the card of the unsubscribe page, it says
 *          so and gives the address of the company, never the address of the link
 *
 * Variables from public/newsletter/click.php:
 * @var Translate $langs Translations
 */

global $mysoc;

$companyMail = !empty($mysoc->email) && isValidEmail($mysoc->email) ? $mysoc->email : '';
?>
<div class="public-card__container reedcrm-newsletter-unsubscribe reedcrm-newsletter-unsubscribe--invalid">
    <?php if (!empty($mysoc->name)) : ?>
        <div class="reedcrm-newsletter-unsubscribe__company"><?php echo dol_escape_htmltag($mysoc->name); ?></div>
    <?php endif; ?>

    <div class="reedcrm-newsletter-unsubscribe__icon"><i class="fas fa-unlink"></i></div>
    <h1 class="reedcrm-newsletter-unsubscribe__title"><?php echo $langs->trans('NewsletterLinkInvalidTitle'); ?></h1>
    <p class="reedcrm-newsletter-unsubscribe__text"><?php echo $langs->trans('NewsletterLinkInvalid'); ?></p>
    <?php if ($companyMail !== '') : ?>
        <p class="reedcrm-newsletter-unsubscribe__text"><?php echo $langs->trans('NewsletterLinkInvalidContact', '<a href="mailto:' . dol_escape_htmltag($companyMail) . '">' . dol_escape_htmltag($companyMail) . '</a>'); ?></p>
    <?php endif; ?>
</div>
