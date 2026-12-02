<?php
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
 * along with this program.  If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file    core/tpl/reedcrm_thirdparty_quick_create_modal.tpl.php
 * \ingroup reedcrm
 * \brief   Modal creating the third party of an opportunity from its banner (#634), opened by the "+" next to
 *          "Assign a third party" (js/modules/thirdparty_quick_create.js). The script prefills it with the contact of the
 *          opportunity, then posts it to ajax/project_thirdparty_quick_create.php.
 *          Loaded by the printCommonFooter hook on the card of an opportunity without third party.
 */

/**
 * The following vars must be defined:
 * Global   : $conf, $langs
 * Objects  : $formcompany, $object (the opportunity)
 * Variable : $thirdPartyQuickCreateClient (prospect / customer type preselected)
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

// saturne_asset_full_url() used by the assets printed below: without a version, the browser keeps serving the previous release
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';

// The wpeo framework is not loaded on native Dolibarr pages, the modal needs it to display
?>
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/temp-framework.css')); ?>">

<div id="reedcrm-thirdparty-quick-create-config" hidden
     data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/project_thirdparty_quick_create.php', 1)); ?>"
     data-token="<?php echo dol_escape_htmltag(newToken()); ?>"
     data-project-id="<?php echo (int) $object->id; ?>"
     data-trans-open="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('ThirdPartyQuickCreate')); ?>"
     data-trans-error="<?php echo dol_escape_htmltag($langs->transnoentitiesnoconv('ThirdPartyQuickCreateError')); ?>"></div>

<?php // Saturne closes any modal on a click on its backdrop, a selection released there included: the script closes this one
      // itself, only when the press started on the backdrop ?>
<div class="wpeo-modal modal-reedcrm-quick-close modal-reedcrm-thirdparty-quick-create modal-close-only-with-button" id="reedcrm-thirdparty-quick-create-modal">
    <div class="modal-container">
        <div class="modal-header">
            <h2 class="modal-title"><?php echo dol_escape_htmltag($langs->trans('ThirdPartyQuickCreate')); ?></h2>
            <div class="modal-close"><i class="fas fa-times"></i></div>
        </div>
        <div class="modal-content">
            <p class="reedcrm-thirdparty-quick-create-help"><?php echo dol_escape_htmltag($langs->trans('ThirdPartyQuickCreateHelp')); ?></p>

            <label class="reedcrm-quick-close-label" for="reedcrm-thirdparty-quick-create-name"><?php echo dol_escape_htmltag($langs->trans('ThirdPartyName')); ?></label>
            <input type="text" id="reedcrm-thirdparty-quick-create-name" class="reedcrm-thirdparty-quick-create-field" maxlength="128" autocomplete="off">

            <label class="reedcrm-quick-close-label" for="reedcrm-thirdparty-quick-create-client"><?php echo dol_escape_htmltag($langs->trans('ProspectCustomer')); ?></label>
            <?php echo $formcompany->selectProspectCustomerType($thirdPartyQuickCreateClient, 'reedcrm_thirdparty_quick_create_client', 'reedcrm-thirdparty-quick-create-client', 'form', 'reedcrm-thirdparty-quick-create-field'); ?>

            <label class="reedcrm-quick-close-label" for="reedcrm-thirdparty-quick-create-phone"><?php echo dol_escape_htmltag($langs->trans('Phone')); ?></label>
            <input type="tel" id="reedcrm-thirdparty-quick-create-phone" class="reedcrm-thirdparty-quick-create-field" autocomplete="off">

            <label class="reedcrm-quick-close-label" for="reedcrm-thirdparty-quick-create-email"><?php echo dol_escape_htmltag($langs->trans('Email')); ?></label>
            <input type="email" id="reedcrm-thirdparty-quick-create-email" class="reedcrm-thirdparty-quick-create-field" autocomplete="off">

            <label class="reedcrm-quick-close-label" for="reedcrm-thirdparty-quick-create-url"><?php echo dol_escape_htmltag($langs->trans('Web')); ?></label>
            <input type="url" id="reedcrm-thirdparty-quick-create-url" class="reedcrm-thirdparty-quick-create-field" autocomplete="off">

            <div class="reedcrm-thirdparty-quick-create-error" role="alert" hidden></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="wpeo-button button-grey reedcrm-thirdparty-quick-create-cancel"><?php echo dol_escape_htmltag($langs->trans('Cancel')); ?></button>
            <button type="button" class="wpeo-button button-blue reedcrm-thirdparty-quick-create-confirm"><i class="fas fa-plus"></i>&nbsp;<?php echo dol_escape_htmltag($langs->trans('ThirdPartyQuickCreateConfirm')); ?></button>
        </div>
    </div>
</div>
