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
 * \file    core/tpl/newsletter/newsletter_target_list.tpl.php
 * \ingroup reedcrm
 * \brief   Recipients added to a newsletter, as the list of the recipients of an emailing of Dolibarr: searched,
 *          paged, each one removable, the whole list emptied in one click
 *
 * Variables from view/newsletter/newsletter_targets.php:
 * @var ReedcrmNewsletter $object          Newsletter
 * @var Form              $form            Form helper
 * @var Translate         $langs           Translations
 * @var User              $user            User
 * @var DoliDB            $db              Database handler
 * @var string            $selfUrl         URL of the tab
 * @var string            $cardUrl         URL of the card
 * @var bool              $canEdit         Whether the list may change
 * @var string            $search          Text searched
 * @var string            $param           Search and limit of the links
 * @var int               $page            Page
 * @var int               $limit           Lines per page
 * @var int               $nbVisible       Recipients added the user may see
 * @var int               $nbFound         Recipients matching the search
 * @var int               $hiddenListed    Recipients added of the third parties of the others, not shown
 * @var array             $listedLines     Lines of the page, see ReedcrmNewsletter::fetchListedRecipients()
 * @var array             $unsubscribed    [lowercase email => true] of the page
 * @var array             $callListRefs    [call list id => ref]
 * @var int               $totalRecipients Recipients of the sending, tags and list together
 * @var array             $lineStates      After the creation: [line id => state], see ReedcrmNewsletter::getListedRecipientStates()
 */

$canReadCallList = $user->hasRight('reedcrm', 'call_list', 'read');
$canReadProjects = isModEnabled('project') && $user->hasRight('projet', 'lire');
$isAfterCreation = $object->isAfterCreation();
$nbColumns       = 5 + ($isAfterCreation ? 1 : 0);
$morehtmlright   = '';
if ($canEdit && $nbVisible > 0) {
    $morehtmlright = dolGetButtonTitle($langs->trans('NewsletterTargetsClear'), '', 'fa fa-eraser', $selfUrl . '&action=clear_recipients&token=' . newToken());
}
?>
<form method="POST" action="<?php echo $selfUrl; ?>" class="reedcrm-newsletter-target-list-form">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <?php print_barre_liste($langs->trans('NewsletterTargetsListTitle'), $page, $_SERVER['PHP_SELF'], '&id=' . $object->id . $param, '', '', '', count($listedLines), $nbFound, 'fontawesome_fa-users_fas', 0, $morehtmlright, '', $limit, 0, 0, 1); ?>

    <div class="opacitymedium reedcrm-newsletter-inline-help">
        <?php echo $langs->trans($object->isPerProject() ? 'NewsletterTargetsTotalPerProject' : 'NewsletterTargetsTotal', '<a href="' . $cardUrl . '">' . $totalRecipients . '</a>'); ?>
        <?php if ($hiddenListed > 0) : ?>
            <?php echo $langs->trans('NewsletterTargetsHidden', $hiddenListed); ?>
        <?php endif; ?>
    </div>

    <div class="div-table-responsive">
        <table class="noborder centpercent reedcrm-newsletter-target-list">
            <tr class="liste_titre_filter">
                <td class="liste_titre"><input type="text" class="flat maxwidth250" name="search_recipient" value="<?php echo dol_escape_htmltag($search); ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('Search')); ?>"></td>
                <?php if ($isAfterCreation) : ?>
                    <td class="liste_titre hideonsmartphone"></td>
                <?php endif; ?>
                <td class="liste_titre hideonsmartphone"></td>
                <td class="liste_titre hideonsmartphone"></td>
                <td class="liste_titre hideonsmartphone"></td>
                <td class="liste_titre right"><?php echo $form->showFilterButtons(); ?></td>
            </tr>
            <tr class="liste_titre">
                <th><?php echo $langs->trans('NewsletterRecipient'); ?></th>
                <?php if ($isAfterCreation) : ?>
                    <?php // Next to the name, as on the card. On a phone it goes under the address: a column would push the delete button out of sight ?>
                    <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterRecipientSending'); ?></th>
                <?php endif; ?>
                <th class="hideonsmartphone"><?php echo $langs->trans('ThirdParty'); ?></th>
                <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterTargetsSource'); ?></th>
                <th class="hideonsmartphone"><?php echo $langs->trans('NewsletterTargetAddedOn'); ?></th>
                <th></th>
            </tr>
            <?php if (empty($listedLines)) : ?>
                <tr class="oddeven">
                    <td colspan="<?php echo $nbColumns; ?>"><span class="opacitymedium"><?php echo $langs->trans($search !== '' ? 'NoRecordFound' : ($canEdit ? 'NewsletterTargetsEmpty' : 'NewsletterTargetsEmptyReadOnly')); ?></span></td>
                </tr>
            <?php endif; ?>
            <?php foreach ($listedLines as $line) : ?>
                <?php
                $canOpen = reedcrm_newsletter_user_can_open_thirdparty($user, $db, $line['fk_soc']);
                $name    = dol_escape_htmltag(dolGetFirstLastname($line['firstname'], $line['lastname']));
                $isOut   = isset($unsubscribed[dol_strtolower($line['email'])]);
                // After the creation, when the line gets the mail. Nothing for an address that gets none: the
                // unsubscribed one says it under its address
                $stateHtml = '';
                if ($isAfterCreation && isset($lineStates[$line['rowid']])) {
                    $stateHtml = reedcrm_newsletter_recipient_state_html($object, $lineStates[$line['rowid']], $langs);
                    if (!empty($lineStates[$line['rowid']]['by_tags'])) {
                        // The tags give the address too: its delay counts from the creation, not from "Added on"
                        $stateHtml .= '<div class="opacitymedium small">' . $langs->trans($object->target_type === ReedcrmNewsletter::TARGET_PROJECT ? 'NewsletterTargetDateFromTagsProject' : 'NewsletterTargetDateFromTagsContact') . '</div>';
                    }
                }
                ?>
                <tr class="oddeven">
                    <td class="tdoverflowmax300">
                        <?php if ($line['fk_contact'] > 0 && $canOpen) : ?>
                            <a href="<?php echo DOL_URL_ROOT . '/contact/card.php?id=' . $line['fk_contact']; ?>"><?php echo img_picto('', 'contact', 'class="pictofixedwidth"') . ($name !== '' ? $name : dol_escape_htmltag($line['email'])); ?></a>
                        <?php elseif ($name !== '') : ?>
                            <?php echo img_picto('', 'generic', 'class="pictofixedwidth"') . $name; ?>
                        <?php endif; ?>
                        <div class="small opacitymedium tdoverflowmax300">
                            <?php echo dol_escape_htmltag($line['email']); ?>
                            <?php if ($isOut) : ?>
                                <span class="badge badge-status8 badge-status marginleftonlyshort classfortooltip" title="<?php echo dol_escape_htmltag($langs->trans('NewsletterTargetUnsubscribedHelp')); ?>"><?php echo $langs->trans('NewsletterTargetUnsubscribedBadge'); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ($stateHtml !== '') : ?>
                            <div class="showonsmartphone wrapimp"><?php echo $stateHtml; ?></div>
                        <?php endif; ?>
                    </td>
                    <?php if ($isAfterCreation) : ?>
                        <td class="hideonsmartphone"><?php echo $stateHtml; ?></td>
                    <?php endif; ?>
                    <td class="tdoverflowmax200 hideonsmartphone">
                        <?php if ($line['fk_soc'] > 0 && $line['thirdparty_name'] !== '') : ?>
                            <?php $thirdpartyLabel = img_picto('', 'company', 'class="pictofixedwidth"') . dol_escape_htmltag($line['thirdparty_name']); ?>
                            <?php echo $canOpen ? '<a href="' . DOL_URL_ROOT . '/societe/card.php?socid=' . $line['fk_soc'] . '">' . $thirdpartyLabel . '</a>' : $thirdpartyLabel; ?>
                        <?php endif; ?>
                    </td>
                    <td class="tdoverflowmax200 hideonsmartphone">
                        <?php echo $langs->trans('NewsletterTargetSource_' . $line['source_type']); ?>
                        <?php if ($line['source_type'] === ReedcrmNewsletter::SOURCE_CALLLIST && isset($callListRefs[$line['source_id']])) : ?>
                            <?php if ($canReadCallList) : ?>
                                <a class="paddingleft" href="<?php echo dol_buildpath('/reedcrm/view/call_list_card.php', 1) . '?id=' . $line['source_id']; ?>"><?php echo dol_escape_htmltag($callListRefs[$line['source_id']]); ?></a>
                            <?php else : ?>
                                <span class="paddingleft"><?php echo dol_escape_htmltag($callListRefs[$line['source_id']]); ?></span>
                            <?php endif; ?>
                        <?php elseif ($line['source_type'] === ReedcrmNewsletter::SOURCE_PROJECT && $line['project_ref'] !== '') : ?>
                            <?php // The project the name and the address were read on ?>
                            <?php $projectLabel = img_picto('', 'project', 'class="pictofixedwidth"') . dol_escape_htmltag($line['project_ref']); ?>
                            <span class="paddingleft"><?php echo $canReadProjects && $canOpen ? '<a href="' . DOL_URL_ROOT . '/projet/card.php?id=' . $line['fk_project'] . '">' . $projectLabel . '</a>' : $projectLabel; ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="nowraponall hideonsmartphone"><?php echo dol_print_date($line['date_creation'], 'day'); ?></td>
                    <td class="right nowraponall">
                        <?php if ($canEdit) : ?>
                            <a class="reposition" href="<?php echo $selfUrl . '&action=remove_recipient&token=' . newToken() . '&lineid=' . $line['rowid'] . $param . ($page > 0 ? '&page=' . $page : ''); ?>"><?php echo img_delete($langs->trans('NewsletterTargetRemove')); ?></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</form>
