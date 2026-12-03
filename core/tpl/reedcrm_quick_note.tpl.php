<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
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
 * \file    core/tpl/reedcrm_quick_note.tpl.php
 * \ingroup reedcrm
 * \brief   Quick note of the cards (#638): the panel the Notes tab of the card opens, with the public and
 *          private notes of the object and a text area that adds a dated and signed line to them, without
 *          leaving the card. Nothing else is printed on the card: the JS hooks the tab, a click with Ctrl
 *          or the link of the panel still opens the Notes page.
 *
 * Expects $object (fetched, its element listed by reedcrm_quicknote_elements())
 */

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
    print 'Error, template page can be called as an URL';
    exit;
}

global $langs, $user;

// saturne_asset_full_url() used by the assets printed below: without a version, the browser keeps serving the previous release
require_once __DIR__ . '/../../lib/reedcrm_function.lib.php';
require_once __DIR__ . '/../../lib/reedcrm_quicknote.lib.php';

$quickNoteDef      = reedcrm_quicknote_elements()[$object->element];
$quickNoteUrl      = DOL_URL_ROOT . $quickNoteDef['noteurl'] . '?id=' . ((int) $object->id);
$quickNoteKinds    = reedcrm_quicknote_kinds($user);
$quickNoteCanWrite = reedcrm_quicknote_can_write($user, $object);
$quickNoteLabels   = [
    'public'  => ['label' => 'QuickNotePublic', 'icon' => 'fa-sticky-note'],
    'private' => ['label' => 'QuickNotePrivate', 'icon' => 'fa-user-lock'],
];

// The native Dolibarr cards never load reedcrm.min.css nor the module bundle, both are needed here
?>
<link rel="stylesheet" href="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')); ?>">

<div class="reedcrm-quick-note-panel" id="reedcrm-quick-note" role="dialog" hidden
     aria-label="<?php echo dol_escape_htmltag($langs->trans('Notes')); ?>"
     data-url="<?php echo dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/quick_note.php', 1)); ?>"
     data-token="<?php echo dol_escape_htmltag(newToken()); ?>"
     data-element="<?php echo dol_escape_htmltag($object->element); ?>"
     data-id="<?php echo (int) $object->id; ?>"
     data-note-url="<?php echo dol_escape_htmltag($quickNoteUrl); ?>"
     data-trans-tab-hint="<?php echo dol_escape_htmltag($langs->transnoentities('QuickNoteTabHint')); ?>"
     data-trans-added="<?php echo dol_escape_htmltag($langs->transnoentities('QuickNoteAdded')); ?>"
     data-trans-network-error="<?php echo dol_escape_htmltag($langs->transnoentities('QuickNoteNetworkError')); ?>"
     data-trans-refused="<?php echo dol_escape_htmltag($langs->transnoentities('QuickNoteRefusedByFirewall')); ?>">
    <div class="reedcrm-quick-note-panel-head">
        <?php if (count($quickNoteKinds) > 1) : ?>
            <div class="reedcrm-quick-note-kinds" role="tablist">
                <?php foreach ($quickNoteKinds as $kind) :
                    $state = reedcrm_quicknote_state($object, $kind); ?>
                    <button type="button" class="reedcrm-quick-note-kind" role="tab" data-kind="<?php echo $kind; ?>">
                        <i class="fas <?php echo $quickNoteLabels[$kind]['icon']; ?>"></i>
                        <?php echo dol_escape_htmltag($langs->trans($quickNoteLabels[$kind]['label'])); ?>
                        <span class="reedcrm-quick-note-count"<?php echo $state['count'] ? '' : ' hidden'; ?>><?php echo $state['count']; ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <span class="reedcrm-quick-note-title"><i class="fas <?php echo $quickNoteLabels['public']['icon']; ?>"></i> <?php echo dol_escape_htmltag($langs->trans('NotePublic')); ?></span>
        <?php endif; ?>
        <button type="button" class="reedcrm-quick-note-close" title="<?php echo dol_escape_htmltag($langs->trans('QuickNoteClose')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('QuickNoteClose')); ?>"><i class="fas fa-times"></i></button>
    </div>

    <?php foreach ($quickNoteKinds as $kind) :
        $state = reedcrm_quicknote_state($object, $kind); ?>
        <div class="reedcrm-quick-note-view" data-kind="<?php echo $kind; ?>" hidden>
            <?php if ($kind === 'public' && !empty($quickNoteDef['pdf'])) : ?>
                <div class="reedcrm-quick-note-warning"><i class="fas fa-print"></i> <?php echo dol_escape_htmltag($langs->trans('QuickNotePrintedOnPdf')); ?></div>
            <?php endif; ?>
            <div class="reedcrm-quick-note-content"<?php echo $state['html'] === '' ? ' hidden' : ''; ?>><?php echo $state['html']; ?></div>
            <div class="reedcrm-quick-note-nothing"<?php echo $state['html'] === '' ? '' : ' hidden'; ?>><?php echo dol_escape_htmltag($langs->trans('QuickNoteNothingYet')); ?></div>
        </div>
    <?php endforeach; ?>

    <?php if ($quickNoteCanWrite) : ?>
        <form class="reedcrm-quick-note-form" action="<?php echo dol_escape_htmltag($quickNoteUrl); ?>" method="get">
            <textarea class="reedcrm-quick-note-text noborderfocus" rows="3" placeholder="<?php echo dol_escape_htmltag($langs->trans('QuickNotePlaceholder')); ?>"></textarea>
            <div class="reedcrm-quick-note-error" hidden></div>
            <div class="reedcrm-quick-note-actions">
                <a class="reedcrm-quick-note-all" href="<?php echo dol_escape_htmltag($quickNoteUrl); ?>"><i class="fas fa-pencil-alt"></i> <?php echo dol_escape_htmltag($langs->trans('QuickNoteOpenTab')); ?></a>
                <span class="reedcrm-quick-note-hint"><?php echo dol_escape_htmltag($langs->trans('QuickNoteShortcut')); ?></span>
                <button type="submit" class="reedcrm-quick-note-submit" disabled><?php echo dol_escape_htmltag($langs->trans('QuickNoteAdd')); ?></button>
            </div>
        </form>
    <?php else : ?>
        <div class="reedcrm-quick-note-actions">
            <a class="reedcrm-quick-note-all" href="<?php echo dol_escape_htmltag($quickNoteUrl); ?>"><?php echo dol_escape_htmltag($langs->trans('QuickNoteOpenTab')); ?></a>
        </div>
    <?php endif; ?>
</div>

<script type="text/javascript" src="<?php echo dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/quick_note.js')); ?>"></script>
