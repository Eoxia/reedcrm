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
 * \file    core/tpl/newsletter/newsletter_target_sources.tpl.php
 * \ingroup reedcrm
 * \brief   Sources of the tab "Recipients", laid out as the selectors of the emailings of Dolibarr: one line per
 *          source, its number of emails, its criteria and its button "Add"
 *
 * Variables from view/newsletter/newsletter_targets.php:
 * @var ReedcrmNewsletter $object       Newsletter
 * @var Form              $form         Form helper
 * @var Translate         $langs        Translations
 * @var string            $selfUrl      URL of the tab
 * @var string            $countUrl     AJAX endpoint counting the emails of the criteria
 * @var array             $sources              [source => [picto, count]]
 * @var array             $contactChoices       Choices of the contact filters, see reedcrm_newsletter_target_contact_filter_choices()
 * @var array             $thirdpartyTagChoices Customer and supplier tags, see reedcrm_newsletter_target_thirdparty_tag_choices()
 * @var string            $langSelect           Select of the language of the contacts, '' when Dolibarr has one language
 * @var array             $projectChoices       Choices of the project filters, see reedcrm_newsletter_target_project_filter_choices()
 * @var array             $invoiceChoices       [source => choices of its filters], see reedcrm_newsletter_target_invoice_filter_choices()
 * @var array             $callLists            Call lists, see reedcrm_newsletter_target_call_lists()
 */

$maxFileText = ReedcrmNewsletter::MAX_FILE_MB . ' ' . $langs->trans('Mb');

/**
 * A select of a filter as the selectors of the emailings of Dolibarr print it: its name as first choice (-1, no
 * filter), each choice with its number of emails, made a combo
 *
 * @param  string $id      Id of the select, unique on the page
 * @param  string $name    Field
 * @param  string $title   First choice: the name of the filter
 * @param  array  $options [value => [label, nb (null = no number), html (label of the combo, optional)]]
 * @param  string $empty   Choice shown disabled when there is no other, '' for none
 * @param  string $morecss Classes
 * @return string          HTML
 */
$filterSelect = function (string $id, string $name, string $title, array $options, string $empty = '', string $morecss = 'maxwidth200'): string {
    $out  = '<select id="' . $id . '" name="' . $name . '" class="flat ' . $morecss . '">';
    $out .= '<option value="-1">' . dol_escape_htmltag($title) . '</option>';
    foreach ($options as $value => $option) {
        $label = dol_escape_htmltag($option['label']) . ($option['nb'] !== null ? ' (' . ((int) $option['nb']) . ')' : '');
        $out  .= '<option value="' . dol_escape_htmltag((string) $value) . '"' . (!empty($option['html']) ? ' data-html="' . dol_escape_htmltag($option['html']) . '"' : '') . '>' . (!empty($option['html']) ? $option['html'] : $label) . '</option>';
    }
    if (empty($options) && $empty !== '') {
        $out .= '<option value="-1" disabled>' . dol_escape_htmltag($empty) . '</option>';
    }
    $out .= '</select>';

    return $out . ajax_combobox($id);
};
$tagOptions = function (array $tags): array {
    return array_map(function ($tag) {
        return ['label' => $tag['label'], 'nb' => $tag['nb']];
    }, $tags);
};
?>
<div class="info reedcrm-newsletter-notice"><?php echo $langs->trans('NewsletterTargetsAddHelp'); ?></div>

<div class="div-table-responsive">
    <div class="tagtable centpercentwithout1imp liste_titre_bydiv borderbottom reedcrm-newsletter-sources" data-count-url="<?php echo dol_escape_htmltag($countUrl); ?>">
        <div class="tagtr liste_titre">
            <div class="tagtd"></div>
            <div class="tagtd"><?php echo $langs->trans('RecipientSelectionModules'); ?></div>
            <div class="tagtd center maxwidth150"><?php echo $langs->trans('NbOfUniqueEMails'); ?></div>
            <div class="tagtd left"><?php echo $langs->trans('Filters'); ?></div>
            <div class="tagtd">&nbsp;</div>
        </div>

        <?php foreach ($sources as $source => $sourceData) : ?>
            <form class="oddeven trforbreakperms trforbreaknobg tagtr reedcrm-newsletter-source" action="<?php echo $selfUrl; ?>" method="POST" enctype="multipart/form-data" data-source="<?php echo $source; ?>"<?php echo in_array($source, ReedcrmNewsletter::FILTERED_SOURCES, true) ? ' data-live-count="1"' : ''; ?>>
                <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                <input type="hidden" name="action" value="add_recipients">
                <input type="hidden" name="id" value="<?php echo $object->id; ?>">
                <input type="hidden" name="source" value="<?php echo $source; ?>">

                <div class="tagtd paddingleftlarge marginleftonly paddingrightlarge marginrightonly valignmiddle center reedcrm-newsletter-source-picto">
                    <?php echo img_picto('', $sourceData['picto'], 'class="valignmiddle size15x"'); ?>
                </div>
                <div class="tagtd valignmiddle reedcrm-newsletter-source-label">
                    <div class="bold"><?php echo $langs->trans('NewsletterTargetSource_' . $source); ?></div>
                    <div class="opacitymedium small"><?php echo $langs->trans('NewsletterTargetSourceDesc_' . $source); ?></div>
                </div>
                <div class="tagtd center valignmiddle reedcrm-newsletter-source-total">
                    <?php if ($sourceData['count'] !== '') : ?>
                        <?php // Counted again with the filters chosen ?>
                        <span class="badge badge-info reedcrm-newsletter-source-badge"><?php echo (int) $sourceData['count']; ?></span>
                    <?php endif; ?>
                </div>
                <div class="tagtd left valignmiddle reedcrm-newsletter-source-criteria">
                    <?php if ($source === ReedcrmNewsletter::SOURCE_CONTACT) : ?>
                        <?php
                        // The filters of the selector "Contacts" of the emailings of Dolibarr, in its order
                        $natures = ['prospects' => ['label' => $langs->trans('ThirdPartyProspects'), 'nb' => null]];
                        foreach ($contactChoices['prospect_levels'] as $levelCode => $levelLabel) {
                            $levelHtml = dol_escape_htmltag($langs->trans('ThirdPartyProspects')) . ' <span class="opacitymedium">(' . dol_escape_htmltag($langs->trans('ProspectLevelShort')) . '=' . dol_escape_htmltag($levelLabel) . ')</span>';
                            $natures['prospectslevel' . $levelCode] = ['label' => '', 'nb' => null, 'html' => $levelHtml];
                        }
                        $natures['customers'] = ['label' => $langs->trans('ThirdPartyCustomers'), 'nb' => null];
                        $natures['suppliers'] = ['label' => $langs->trans('ThirdPartySuppliers'), 'nb' => null];
                        $jobPositions         = [];
                        foreach ($contactChoices['jobpositions'] as $position => $nb) {
                            $jobPositions[$position] = ['label' => $position, 'nb' => $nb];
                        }
                        echo $filterSelect('filter_jobposition_contact', 'filter_jobposition', $langs->trans('PostOrFunction'), $jobPositions, $langs->trans('None')) . ' ';
                        echo $filterSelect('filter_category_contact', 'filter_category', $langs->trans('ContactCategoriesShort'), $tagOptions($contactChoices['contact_tags']), $langs->trans('NoContactWithCategoryFound'));
                        echo '<br>';
                        echo $filterSelect('filter_contact', 'filter', $langs->trans('NatureOfThirdParty'), $natures) . ' ';
                        echo $filterSelect('filter_category_customer_contact', 'filter_category_customer', $langs->trans('CustomersProspectsCategoriesShort'), $tagOptions($contactChoices['customer_tags']), $langs->trans('NoContactLinkedToThirdpartieWithCategoryFound')) . ' ';
                        echo $filterSelect('filter_category_supplier_contact', 'filter_category_supplier', $langs->trans('SuppliersCategoriesShort'), $tagOptions($contactChoices['supplier_tags']), $langs->trans('NoContactLinkedToThirdpartieWithCategoryFound'));
                        if ($langSelect !== '') {
                            echo ' <span class="nowraponall">' . img_picto($langs->trans('DefaultLang'), 'language', 'class="pictofixedwidth"') . $langSelect . '</span>';
                        }
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_THIRDPARTY) : ?>
                        <?php
                        // The filters of the selector "Third parties" of the emailings of Dolibarr
                        $thirdpartyTags = [];
                        foreach ($thirdpartyTagChoices as $tagId => $tag) {
                            $tagHtml                 = dol_escape_htmltag($tag['label']) . ' <span class="opacitymedium">(' . dol_escape_htmltag($langs->trans($tag['supplier'] ? 'Supplier' : 'Customer')) . ')</span>';
                            $thirdpartyTags[$tagId] = ['label' => '', 'nb' => null, 'html' => $tagHtml];
                        }
                        $clientTypes = [];
                        if (!getDolGlobalString('SOCIETE_DISABLE_PROSPECTS')) {
                            $clientTypes[2] = ['label' => $langs->trans('Prospect'), 'nb' => null];
                        }
                        if (!getDolGlobalString('SOCIETE_DISABLE_PROSPECTS') && !getDolGlobalString('SOCIETE_DISABLE_CUSTOMERS') && !getDolGlobalString('SOCIETE_DISABLE_PROSPECTSCUSTOMERS')) {
                            $clientTypes[3] = ['label' => $langs->trans('ProspectCustomer'), 'nb' => null];
                        }
                        if (!getDolGlobalString('SOCIETE_DISABLE_CUSTOMERS')) {
                            $clientTypes[1] = ['label' => $langs->trans('Customer'), 'nb' => null];
                        }
                        $clientTypes[0] = ['label' => $langs->trans('NorProspectNorCustomer'), 'nb' => null];
                        echo $filterSelect('filter_thirdparties', 'filter_thirdparties', $langs->trans('Categories'), $thirdpartyTags) . ' ';
                        echo $filterSelect('filter_client_thirdparties', 'filter_client_thirdparties', $langs->trans('ProspectCustomer'), $clientTypes, '', 'minwidth100') . ' ';
                        echo $filterSelect('filter_supplier_thirdparties', 'filter_supplier_thirdparties', $langs->trans('Supplier'), [1 => ['label' => $langs->trans('Yes'), 'nb' => null], 0 => ['label' => $langs->trans('No'), 'nb' => null]], '', 'minwidth100') . ' ';
                        echo $filterSelect('filter_status_thirdparties', 'filter_status', $langs->trans('Status'), [1 => ['label' => $langs->trans('Enabled'), 'nb' => null], 0 => ['label' => $langs->trans('Disabled'), 'nb' => null]], '', '');
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_PROJECT) : ?>
                        <?php
                        // Tag of the project, status of the opportunity, status of the project, each with its number of emails
                        echo $filterSelect('filter_category_project', 'filter_category_project', $langs->trans('ProjectCategories'), $tagOptions($projectChoices['project_tags'])) . ' ';
                        echo $filterSelect('filter_opp_status', 'filter_opp_status', $langs->trans('OpportunityStatusShort'), $tagOptions($projectChoices['opp_statuses'])) . ' ';
                        echo $filterSelect('filter_status_project', 'filter_status_project', $langs->trans('ProjectStatus'), $tagOptions($projectChoices['statuses']), '', 'minwidth100');
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_INVOICE) : ?>
                        <?php
                        // Each choice with its number of clients
                        echo $filterSelect('filter_product_invoice', 'filter_product_invoice', $langs->trans('ProductOrService'), $invoiceChoices[$source]['products'], $langs->trans('None')) . ' ';
                        echo $filterSelect('filter_status_invoice', 'filter_status_invoice', $langs->trans('Status'), $invoiceChoices[$source]['statuses'], '', 'minwidth100') . ' ';
                        echo $filterSelect('filter_year_invoice', 'filter_year_invoice', $langs->trans('Year'), $invoiceChoices[$source]['years'], '', 'minwidth100');
                        echo $form->textwithpicto('', $langs->trans('NewsletterTargetInvoiceHelp'));
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_INVOICEREC) : ?>
                        <?php // The title of a template is unique, often with the name of its client: searched, not chosen ?>
                        <input type="text" name="filter_title_invoicerec" class="flat maxwidth150" placeholder="<?php echo dol_escape_htmltag($langs->trans('NewsletterTargetInvoiceRecTitle')); ?>">
                        <?php
                        echo $filterSelect('filter_product_invoicerec', 'filter_product_invoicerec', $langs->trans('ProductOrService'), $invoiceChoices[$source]['products'], $langs->trans('None')) . ' ';
                        echo $filterSelect('filter_frequency_invoicerec', 'filter_frequency_invoicerec', $langs->trans('NewsletterFrequency'), $invoiceChoices[$source]['frequencies'], '', 'minwidth100') . ' ';
                        echo $filterSelect('filter_state_invoicerec', 'filter_state_invoicerec', $langs->trans('Status'), $invoiceChoices[$source]['states'], '', 'minwidth100');
                        echo $form->textwithpicto('', $langs->trans('NewsletterTargetInvoiceRecHelp'));
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_CALLLIST) : ?>
                        <?php
                        // Each list with its number of lines, as the choices of the other filters
                        $callListOptions = [];
                        foreach ($callLists as $callListId => $callList) {
                            $callListOptions[$callListId] = ['label' => $callList['ref'] . ' - ' . $callList['label'] . ($callList['status'] === 2 ? ' - ' . $langs->transnoentitiesnoconv('NewsletterTargetCallListArchived') : ''), 'nb' => $callList['nb_lines']];
                        }
                        echo $filterSelect('newsletter_target_call_list', 'fk_call_list', $langs->trans('NewsletterTargetSource_calllist'), $callListOptions, $langs->trans('NewsletterTargetNoCallList'), 'minwidth300 maxwidth500');
                        ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_MANUAL) : ?>
                        <?php // The format in a tooltip, as the description of the free input of the emailings of Dolibarr ?>
                        <textarea name="recipients_text" class="flat reedcrm-newsletter-source-text" rows="2" spellcheck="false" placeholder="<?php echo dol_escape_htmltag(str_replace(' | ', "\n", $langs->transnoentitiesnoconv('NewsletterTargetManualPlaceholder')), 0, 1); ?>"></textarea>
                        <?php echo $form->textwithpicto('', $langs->trans('NewsletterTargetManualHelp')); ?>
                    <?php elseif ($source === ReedcrmNewsletter::SOURCE_FILE) : ?>
                        <input type="file" name="recipients_file" class="flat" accept=".csv,.txt,text/csv,text/plain">
                        <?php echo $form->textwithpicto('', $langs->trans('NewsletterTargetFileHelp', $maxFileText)); ?>
                    <?php endif; ?>
                </div>
                <div class="tagtd right valignmiddle reedcrm-newsletter-source-button">
                    <input type="submit" class="button button-add small reposition" value="<?php echo dol_escape_htmltag($langs->trans('Add')); ?>">
                </div>
            </form>
        <?php endforeach; ?>
    </div>
</div>
<br>
