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
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    core/tpl/view/eventpro/eventpro_mention_config.tpl.php
 * \ingroup reedcrm
 * \brief   Labels of the "@" / "/" typeahead (js/modules/mention_typeahead.js) of the fields carrying the class
 *          reedcrm-mention-field (#851). Shared by the complete event form and the direct reminder form.
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

global $langs;
?>
<div class="reedcrm-mention-config hidden"
     data-users-label="<?php echo dol_escape_htmltag($langs->trans('MentionColleagues')); ?>"
     data-contacts-label="<?php echo dol_escape_htmltag($langs->trans('MentionContacts')); ?>"
     data-types-label="<?php echo dol_escape_htmltag($langs->trans('MentionEventType')); ?>"></div>
