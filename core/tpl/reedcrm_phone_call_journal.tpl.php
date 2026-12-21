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
 * \file    core/tpl/reedcrm_phone_call_journal.tpl.php
 * \ingroup reedcrm
 * \brief   Calls exchanged with a third party, drawn as the journal of the telephony dashboard is.
 *          Expects $langs and $phoneCallJournal, see ReedcrmTelephonyDashboard::getThirdPartyJournal().
 */
if (!defined('DOL_DOCUMENT_ROOT')) {
    exit;
}

// Without a call, the events below stay alone, as on an instance without any line
if (empty($phoneCallJournal['data'])) {
    return;
}

$phoneCallAlign = function (array $cell): string {
    return preg_match('/(?:^|\s)left(?:\s|$)/', $cell['morecss'] ?? '') ? '' : 'center ';
};
$phoneCallFirst = reset($phoneCallJournal['data']);
?>
<div class="dashboard reedcrm-thirdparty-calls">
    <?php print load_fiche_titre($phoneCallJournal['title'], '', $phoneCallJournal['picto']); ?>
    <div class="div-table-responsive-no-min">
        <table class="noborder centpercent">
            <tr class="liste_titre">
                <?php foreach ($phoneCallJournal['labels'] as $phoneCallKey => $phoneCallLabel) : ?>
                    <td class="nowraponall <?php echo $phoneCallKey === 'Ref' ? '' : $phoneCallAlign($phoneCallFirst[$phoneCallKey]); ?>"><?php echo $langs->trans($phoneCallLabel); ?></td>
                <?php endforeach; ?>
            </tr>
            <?php foreach ($phoneCallJournal['data'] as $phoneCallRow) : ?>
                <tr class="oddeven">
                    <?php foreach ($phoneCallRow as $phoneCallKey => $phoneCallCell) : ?>
                        <td class="nowraponall <?php echo $phoneCallKey === 'Ref' ? '' : 'tdoverflowmax200 ' . $phoneCallAlign($phoneCallCell) . ($phoneCallCell['morecss'] ?? ''); ?>"<?php echo $phoneCallCell['moreAttr'] ?? ''; ?>><?php echo $phoneCallCell['value']; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
