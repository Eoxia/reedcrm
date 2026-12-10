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
 * \file    core/tpl/reedcrm_event_colleagues.tpl.php
 * \ingroup reedcrm
 * \brief   Colleagues assigned to the events of the Dolibarr timelines (#851). Loaded by the printCommonFooter hook:
 *          these pages do not all load the reedcrm.min.js bundle, so the module script is loaded alone, with the URL of
 *          its endpoint.
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

// saturne_asset_full_url() used by the script printed below: without a version, the browser keeps serving the previous release
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';
?>
<div id="reedcrm-event-colleagues-config" hidden data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/event_colleagues.php', 1)); ?>"></div>
<script type="text/javascript" src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/event_colleagues.js')); ?>"></script>
