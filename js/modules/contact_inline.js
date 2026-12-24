window.saturne.contact_inline = {};

window.saturne.contact_inline.init = function() {
    window.saturne.contact_inline.mountCardUi();
    window.saturne.contact_inline.event();
};

window.saturne.contact_inline.event = function() {
    // Liste: copy icons, cancel buttons inside standard contacts (if any left)
    $(document).on('click', '.copy-action-icon', window.saturne.contact_inline.copyToClipboard);
    
    // Inline quick-edit click delegator logic (Handles Title, Contact spans, Percent, Amount, Company)
    $(document).on('click', '.inline-edit-proj-title, .inline-edit-contact', window.saturne.contact_inline.startInlineEdit);
    $(document).on('click', '.inline-edit-proj-percent', window.saturne.contact_inline.editPercent);
    $(document).on('click', '.inline-edit-proj-amount', window.saturne.contact_inline.editAmount);
    $(document).on('click', '.inline-edit-company-badge', window.saturne.contact_inline.startCompanyEdit);
    $(document).on('click', '.inline-edit-origin-badge', window.saturne.contact_inline.startOriginEdit);
    $(document).on('click', '.inline-edit-salesrep-badge', window.saturne.contact_inline.startSalesRepEdit);
};

window.saturne.contact_inline.copyToClipboard = function(e) {
    e.preventDefault();
    e.stopPropagation();
    let textToCopy = $(this).data('copy');
    let icon = $(this);
    let originalClass = icon.attr('class');
    let originalColor = icon.css('color');
    
    if (navigator.clipboard) {
        navigator.clipboard.writeText(textToCopy).then(() => {
            icon.attr('class', 'fas fa-check').css('color', '#1f8a5f');
            setTimeout(() => { icon.attr('class', originalClass).css('color', originalColor); }, 1500);
        }).catch(err => console.error('Erreur Copie:', err));
    }
};

window.saturne.contact_inline.mountCardUi = function() {
    let contextData = $('#reedcrm-inline-data');
    if (contextData.length === 0) return;
    if ($('.reedcrm-card-header-blocks').length > 0) return; // UI already mounted, prevent duplicates
    
    let projId = contextData.data('project-id');
    let rawAmount = parseFloat(contextData.data('amount') || 0);
    let percentStr = contextData.data('percent-str');
    let amountStr = contextData.data('amount-str');
    let logoPath = contextData.data('logo-path');
    let percentVal = contextData.data('percent-val');
    
    // 1. Title Modification
    let refidno = $('div.refidno');
    if (refidno.length > 0) {
        let editval = refidno.find('.editval');
        if (editval.length === 0) {
            let firstNode = refidno.contents().filter(function() {
                return this.nodeType === 3 && $.trim(this.nodeValue) !== ''; 
            }).first();
            
            if (firstNode.length > 0) {
                let originalTitle = $.trim(firstNode.text());
                
                let wrapperHtml = '<div class="reedcrm-header-title-wrapper" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 600; font-size: 0.95em; margin-bottom: 2px;">' +
                    '<img src="' + logoPath + '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" title="Géré par ReedCRM" />' +
                    '</div>';
                
                let wrapper = $(wrapperHtml);
                firstNode.replaceWith(wrapper);
                
                let prefixSpan = $('<span class="dynamic-libelle-prefix" style="color: #335155; cursor: pointer; font-weight: bold; margin-right: 6px; padding-bottom: 1px;" title="Modifier le titre">Libellé :</span>');
                let editableSpan = $('<span class="inline-edit-proj-title" data-project-id="' + projId + '" data-val="" style="color: #012a30; cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; display: inline-flex; min-width: 100px;" title="Modifier le titre"></span>');
                editableSpan.text(originalTitle).attr('data-val', originalTitle);
                
                wrapper.append(prefixSpan).append(editableSpan);
                prefixSpan.on('click', function(e) { e.stopPropagation(); editableSpan.click(); });
            }
        } else {
             let wrapperHtml = '<div class="reedcrm-header-title-wrapper" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 600; font-size: 0.95em; margin-bottom: 2px; margin-right: 6px;">' +
                 '<img src="' + logoPath + '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" title="Géré par ReedCRM" />' +
                 '<span style="color: #335155; font-weight: bold; margin-right: 4px;">Libellé :</span>' +
                 '</div>';
             $(wrapperHtml).insertBefore(editval);
        }
    }
    
    // 2. Probability and Amount
    let statusRef = $('.statusref');
    let titleBlock = $('.arearef > div').first();
    if ($('.reedcrm-header-stats').length === 0) {
        let statsHtml = '<div class="reedcrm-header-stats" style="' + (statusRef.length > 0 ? '' : 'float: right; ') + 'display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; margin-right: 15px; vertical-align: middle; font-weight: 600; font-size: 0.95em;">' +
            '<img src="' + logoPath + '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" title="Géré par ReedCRM" />' +
            '<span class="inline-edit-proj-percent" data-project-id="'+projId+'" data-val="'+percentVal+'" style="color: #012a30; cursor: pointer; border-bottom: 1px dashed #c2d3d0; padding-bottom: 1px; transition: color 0.3s; display: inline-flex; align-items: center; white-space: nowrap; line-height: 1;" title="Modifier la probabilité">' + percentStr + '</span>' +
            '<span style="color: #c2d3d0; margin: 0 6px;">-</span>' +
            '<span class="inline-edit-proj-amount" data-project-id="'+projId+'" data-val="'+rawAmount+'" style="color: #014751; cursor: pointer; border-bottom: 1px dashed #c2d3d0; padding-bottom: 1px; transition: color 0.3s; display: inline-flex; align-items: center; white-space: nowrap; line-height: 1;" title="Modifier le montant">' + amountStr + '</span>' +
            '</div>';
            
        if (statusRef.length > 0) {
            let badge = statusRef.find('.badge, .status, .label');
            if (badge.length > 0) {
                $(statsHtml).insertBefore(badge.first());
            } else {
                statusRef.prepend(statsHtml);
            }
        } else if (titleBlock.length > 0) {
            titleBlock.prepend(statsHtml);
        }
    }

    // 3. Align Title and Contact blocks perfectly on the left, side-by-side if space permits
    let titleWrapper = $('.reedcrm-header-title-wrapper');
    let contactWrapper = $('.contact-inline-wrapper.reedcrm-header-contact-master');
    if (titleWrapper.length > 0 && contactWrapper.length > 0) {
        let alignWrapper = $('<div class="reedcrm-card-header-blocks" style="display: flex; flex-direction: column; gap: 8px; margin-top: 6px; margin-left: 0; padding-left: 0; align-items: flex-start; clear: both;"></div>');
        titleWrapper.wrap(alignWrapper);
        contactWrapper.appendTo(titleWrapper.parent());
        
        // Remove trailing or separating <br> tags within refidno to avoid random gaps
        refidno.children('br').remove();
        
        // In case previously added margins persist, wipe them
        titleWrapper.css({'margin-left': '0', 'margin-right': '0', 'margin-bottom': '0'});
        contactWrapper.css({'margin-left': '0', 'margin-right': '0', 'margin-bottom': '0'});
    }
    
    // 4. Third-Party Badge Styling & Interception
    // Find the standard third-party link (usually an <a> tag that contains "socid=" inside refidno, avoiding tiny C/P/S badges)
    let companyBadge = refidno.find('a[href*="socid="]').not('.customer-back').not('.vendor-back').first();
    if (companyBadge.length > 0) {
        let compHref = companyBadge.attr('href');
        
        // Remove native building icons from the text link
        let buildingIcon = companyBadge.find('.fa-building, .fa-building-o, .fa-industry');
        if (buildingIcon.length > 0) {
            buildingIcon.remove();
            // Also trim leading spaces left after icon removal
            companyBadge.html(companyBadge.html().replace(/&nbsp;/g, '').trim());
        }
        
        // Wrap it with our standard UI badge styling if not already done
        if (!companyBadge.parent().hasClass('reedcrm-header-company-wrapper')) {
            let compWrapperHtml = '<div class="reedcrm-header-company-wrapper" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;"></div>';
            companyBadge.wrap(compWrapperHtml);
            companyBadge.before('<img src="' + logoPath + '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />');
            
            // Inject the dedicated _blank hyperlink using the building icon
            companyBadge.before(window.saturne.contact_inline.companyCardLink(compHref));
        }
        
        // Ensure the text looks like editable fields
        companyBadge.addClass('inline-edit-company-badge').css({
            'cursor': 'pointer',
            'transition': 'color 0.3s',
            'color': '#012a30'
        }).attr('title', 'Modifier l\'entreprise rattachée');
        
        // Force the wrapper into the align flexbox if it exists
        let companyWrapper = companyBadge.closest('.reedcrm-header-company-wrapper');
        let alignWrapper = $('.reedcrm-card-header-blocks');
        if (alignWrapper.length > 0 && companyWrapper.length > 0) {
            companyWrapper.insertAfter($('.reedcrm-header-title-wrapper'));
            companyWrapper.css({'margin-left': '0', 'margin-right': '0', 'margin-bottom': '0'});
        }
    } else {
        // No company linked yet! Provide a UI to assign one.
        let titleWrapper = $('.reedcrm-header-title-wrapper');
        let alignWrapper = $('.reedcrm-card-header-blocks');
        
        if (titleWrapper.length > 0) {
             let placeholderHtml = '<div class="reedcrm-header-company-wrapper" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">' +
                 '<img src="' + logoPath + '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />' +
                 '<a href="#" class="inline-edit-company-badge" style="cursor: pointer; transition: color 0.3s; color: #012a30; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px;" title="Affecter une entreprise"><i class="fas fa-building" style="margin-right:5px; color:#4d6468;"></i>Affecter un tiers</a>' +
                 '</div>';
             
             let newWrapper = $(placeholderHtml);

             // "+" creating the third party in a modal, when the user may (#634)
             if (window.reedcrm && window.reedcrm.thirdpartyQuickCreate && window.reedcrm.thirdpartyQuickCreate.openButton) {
                 let quickCreateButton = window.reedcrm.thirdpartyQuickCreate.openButton();
                 if (quickCreateButton) {
                     newWrapper.append(quickCreateButton);
                 }
             }

             if (alignWrapper.length > 0) {
                 newWrapper.insertAfter(titleWrapper);
                 newWrapper.css({'margin-left': '0', 'margin-right': '0', 'margin-bottom': '0'});
             } else {
                 newWrapper.insertAfter(titleWrapper);
             }
        }
    }
}

// Building picto of the banner, opening the third party card in a new tab next to the name that edits it
window.saturne.contact_inline.companyCardLink = function(href) {
    return $('<a class="reedcrm-header-company-link" target="_blank" style="color: #4d6468; margin-right: 6px; display: inline-flex; align-items: center;" title="Ouvrir la fiche tiers"><i class="fas fa-building"></i></a>').attr('href', href);
};

// Lay the third party just saved out as the banner does on load. The native link carries the building
// picto inside: copied as is, the picto became part of the edit trigger and no longer led to the third
// party until the page was reloaded
window.saturne.contact_inline.showCompany = function(aTag, nativeA) {
    let compHref = nativeA.attr('href');

    nativeA.find('.fa-building, .fa-building-o, .fa-industry').remove();
    aTag.attr({'href': compHref, 'title': 'Modifier l\'entreprise rattachée'})
        .css('border-bottom', '')
        .html(nativeA.html().replace(/&nbsp;/g, '').trim());
    // The tooltip of the name reads its parameters on every hover: left as they were, it showed the previous third party
    if (nativeA.attr('data-params')) {
        aTag.attr('data-params', nativeA.attr('data-params'));
    }

    // A project without third party had no picto yet, only the "Affecter un tiers" placeholder and its "+" (#634)
    aTag.siblings('.reedcrm-thirdparty-quick-create-open').remove();
    let cardLink = aTag.siblings('.reedcrm-header-company-link');
    if (cardLink.length > 0) {
        cardLink.attr('href', compHref);
    } else {
        aTag.before(window.saturne.contact_inline.companyCardLink(compHref));
    }
};

window.saturne.contact_inline.startCompanyEdit = function(e) {
    if ($(e.target).hasClass('select2-selection__choice__remove') || $(e.target).closest('.select2-container').length > 0) return;
    
    e.preventDefault();
    e.stopPropagation();
    
    let aTag = $(this);
    let originalHtml = aTag.html();
    
    // Retrieve the hidden selector we injected in php
    let hiddenSelectorWrap = $('#reedcrm-hidden-company-selector');
    if (hiddenSelectorWrap.length === 0) return;
    
    // Check if we already injected it in place, avoiding duplicates
    if (aTag.parent().find('#reedcrm-hidden-company-selector').length > 0) {
        // Just show it
        aTag.hide();
        hiddenSelectorWrap.show();
        let s2 = hiddenSelectorWrap.find('select');
        if (s2.data('select2')) { s2.select2('open'); }
        return;
    }
    
    aTag.hide();
    hiddenSelectorWrap.insertAfter(aTag).show();
    
    let select2Elem = $('#reedcrm_inline_socid');
    if (select2Elem.data('select2')) {
        select2Elem.select2('open');
    }
    
    // Disable native change events from other listeners if any, then add ours
    select2Elem.off('change.inlineedit').on('change.inlineedit', function() {
        let newSocid = $(this).val();
        let projId = $('#reedcrm-inline-data').data('project-id');
        let token = $('input[name="token"]').val() || '';
        
        // Basic revert if no change or empty selected
        if (!newSocid || newSocid == 0) {
            hiddenSelectorWrap.hide();
            aTag.show();
            return;
        }
        
        
        let ajaxUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateoppsocid&token=') + token;
        
        aTag.html('<i class="fas fa-spinner fa-spin" style="color: #014751;"></i> Enregistrement...');
        hiddenSelectorWrap.hide();
        aTag.show();
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: { projectid: projId, socid: newSocid },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    if (res.new_company_url) {
                        // The res.new_company_url is already the full HTML string for the third party (Dolibarr's native format)
                        // It natively comes out as `<a href="..."> <span class="..."></span> Title </a>`
                        // So we extract its inner HTML and href
                        let tempDiv = $('<div>').html(res.new_company_url);
                        let nativeA = tempDiv.find('a').first();
                        
                        if (nativeA.length > 0) {
                            window.saturne.contact_inline.showCompany(aTag, nativeA);
                        } else {
                            aTag.html(res.new_company_url);
                        }
                    } else {
                        aTag.html(originalHtml);
                    }
                } else {
                    alert("Erreur: " + (res.error || "Inconnue"));
                    aTag.html(originalHtml);
                }
            },
            error: function() {
                alert("Impossible de joindre le serveur");
                aTag.html(originalHtml);
            }
        });
    });
    
    // Try to catch when Select2 is closed without change to revert UI
    select2Elem.on('select2:close', function () {
        setTimeout(function() {
            if (hiddenSelectorWrap.is(':visible')) {
                // Not selecting anything ? just revert
                hiddenSelectorWrap.hide();
                aTag.show();
            }
        }, 100);
    });
};

window.saturne.contact_inline.startOriginEdit = function(e) {
    if ($(e.target).hasClass('select2-selection__choice__remove') || $(e.target).closest('.select2-container').length > 0) return;
    
    e.preventDefault();
    e.stopPropagation();
    
    let aTag = $(this);
    let originalHtml = aTag.html();
    
    let hiddenSelectorWrap = aTag.parent().find('.reedcrm-hidden-origin-selector-wrap');
    if (hiddenSelectorWrap.length === 0) return;
    
    aTag.hide();
    hiddenSelectorWrap.show();
    
    let selectElem = hiddenSelectorWrap.find('select');
    if (selectElem.length === 0) return;
    
    try {
        // Ensure Select2 is instantiated
        if (!selectElem.data('select2') && !selectElem.hasClass('select2-hidden-accessible')) {
            selectElem.select2({ width: '180px' });
        } else {
            // Explicitly fix Select2 width if it was 0 px due to being initialized while display:none
            let sc = selectElem.next('.select2-container');
            if (sc.length > 0) {
                sc.css('width', '180px');
            }
        }
        
        selectElem.select2('open');
    } catch (err) {
        console.error("SELECT2 ERROR: ", err);
        return;
    }
    
    selectElem.off('change.inlineedit').on('change.inlineedit', function() {
        let newOrigin = $(this).val();
        let newOriginText = $(this).find('option:selected').text();
        let projId = $('#reedcrm-inline-data').data('project-id');
        let token = $('input[name="token"]').val() || '';
        
        let ajaxUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateopporigin');
        
        aTag.html('<i class="fas fa-spinner fa-spin" style="color: #014751;"></i> Enregistrement...');
        hiddenSelectorWrap.hide();
        aTag.show();
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: { projectid: projId, origin: newOrigin, token: token },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    aTag.text(newOriginText);
                    aTag.css('color', '#1f8a5f');
                    setTimeout(() => aTag.css('color', ''), 1500);
                } else {
                    alert("Erreur: " + (res.error || "Inconnue"));
                    aTag.html(originalHtml);
                }
            },
            error: function() {
                alert("Impossible de joindre le serveur");
                aTag.html(originalHtml);
            }
        });
    });
    
    // Revert UI on close if no change happened
    selectElem.off('select2:close').on('select2:close', function () {
        setTimeout(function() {
            if (hiddenSelectorWrap.is(':visible')) {
                hiddenSelectorWrap.hide();
                aTag.show();
            }
        }, 100);
    });
};

// Apply the material look (blue base / red invalid) on an inline editor input. Uses inline
// !important so it beats the backend list theme's stronger global input border rule.
window.saturne.contact_inline.applyInputMaterial = function(el, invalid) {
    if (!el) return;
    let border = invalid ? '#e53935' : '#014751';
    let color  = invalid ? '#e53935' : '#012a30';
    let shadow = invalid ? '0 0 0 2px rgba(229, 57, 53, 0.2)' : '0 0 0 2px rgba(1, 71, 81, 0.2)';
    el.style.setProperty('border', '1px solid ' + border, 'important');
    el.style.setProperty('color', color, 'important');
    el.style.setProperty('box-shadow', shadow, 'important');
};

// Email of a contact field: the rule of isValidEmail() on the server, and a domain ending with an extension of two
// letters or more ("a@b" or "jean@exemple" no longer pass)
window.saturne.contact_inline.isValidEmail = function(email) {
    return /^[a-zA-Z0-9!#$%&'*+/=?^_`{|}~-]+(\.[a-zA-Z0-9!#$%&'*+/=?^_`{|}~-]+)*@([a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}$/.test(email);
};

// Phone of a contact field: the rule of the call lists (window.reedcrm.isValidPhone, reedcrm_call_list_is_valid_phone()
// on the server): digits and + . - ( ) and spaces, 10 digits for a French number
window.saturne.contact_inline.isValidPhone = function(phone) {
    return typeof window.reedcrm.isValidPhone === 'function' ? window.reedcrm.isValidPhone(phone) : /^\+?[0-9 .()-]{6,}$/.test(phone);
};

// Drop from a phone input, as they are typed or pasted, the characters a phone number cannot hold (letters...), the
// caret staying where it was
window.saturne.contact_inline.filterPhoneInput = function(el) {
    const notPhone = /[^0-9+. ()-]/g;
    let val = el.value;
    let cleaned = val.replace(notPhone, '');
    if (cleaned === val) {
        return;
    }
    let caret = el.selectionStart === null ? cleaned.length : el.selectionStart - (val.slice(0, el.selectionStart).length - val.slice(0, el.selectionStart).replace(notPhone, '').length);
    el.value = cleaned;
    if (el.setSelectionRange) {
        el.setSelectionRange(caret, caret);
    }
};

// Cancel an inline edit: tear down the phone widget if any and restore the original markup.
window.saturne.contact_inline.cancelInlineEdit = function(span, input, originalHtml) {
    if (input && input[0] && input[0].iti) {
        input[0].iti.destroy();
    }
    span.html(originalHtml);
};

window.saturne.contact_inline.startSalesRepEdit = function(e) {
    if ($(e.target).hasClass('select2-selection__choice__remove') || $(e.target).closest('.select2-container').length > 0) return;
    
    e.preventDefault();
    e.stopPropagation();
    
    let aTag = $(this);
    let originalHtml = aTag.html();
    
    let hiddenSelectorWrap = aTag.parent().find('.reedcrm-hidden-salesrep-selector-wrap');
    if (hiddenSelectorWrap.length === 0) return;
    
    aTag.hide();
    hiddenSelectorWrap.show();
    
    let selectElem = hiddenSelectorWrap.find('select');
    if (selectElem.length === 0) return;
    
    try {
        // Ensure Select2 is instantiated
        if (!selectElem.data('select2') && !selectElem.hasClass('select2-hidden-accessible')) {
            selectElem.select2({ width: '180px' });
        } else {
            let sc = selectElem.next('.select2-container');
            if (sc.length > 0) {
                sc.css('width', '180px');
            }
        }
        
        selectElem.select2('open');
    } catch (err) {
        console.error("SELECT2 ERROR: ", err);
        return;
    }
    
    selectElem.off('change.inlineedit').on('change.inlineedit', function() {
        let newSalesrep = $(this).val();
        let newSalesrepText = $(this).find('option:selected').text();
        let projId = $('#reedcrm-inline-data').data('project-id');
        let token = $('input[name="token"]').val() || '';
        
        let ajaxUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateoppsalesrep');
        
        aTag.html('<i class="fas fa-spinner fa-spin" style="color: #014751;"></i> Enregistrement...');
        hiddenSelectorWrap.hide();
        aTag.show();
        
        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: { projectid: projId, salesrepid: newSalesrep, token: token },
            dataType: 'json',
            success: function(res) {
                if (res.success) {
                    // Once removed, the sales representative gives way to the next one still linked
                    selectElem.val(res.new_salesrep_id || '').trigger('change.select2');
                    if (res.new_salesrep_name) {
                        aTag.text(res.new_salesrep_name);
                    } else {
                        aTag.html('<span style="color:#c2d3d0; font-style:italic;"></span>').find('span').text(aTag.data('empty') || 'Commercial');
                    }
                    aTag.css('color', '#1f8a5f');
                    setTimeout(() => aTag.css('color', ''), 1500);
                } else {
                    alert("Erreur: " + (res.error || "Inconnue"));
                    aTag.html(originalHtml);
                }
            },
            error: function() {
                alert("Impossible de joindre le serveur");
                aTag.html(originalHtml);
            }
        });
    });
    
    selectElem.off('select2:close').on('select2:close', function () {
        setTimeout(function() {
            if (hiddenSelectorWrap.is(':visible')) {
                hiddenSelectorWrap.hide();
                aTag.show();
            }
        }, 100);
    });
};

window.saturne.contact_inline.startInlineEdit = function(e) {
    if ($(this).find('input').length > 0) return;
    e.stopPropagation();

    let span = $(this);
    let isTitle = span.hasClass('inline-edit-proj-title');
    let currentVal = span.data('val') || '';
    let originalHtml = span.html();
    
    let isPhone = span.data('field') === 'phone';
    let isWebsite = span.data('field') === 'website';
    let isEmail = span.data('field') === 'email';
    let isFlexChild = span.data('field') === 'firstname' || span.data('field') === 'lastname' || isEmail;
    let inputType = isPhone ? 'tel' : (isWebsite ? 'url' : (isEmail ? 'email' : 'text'));
    
    let inputWidth = isTitle ? '250px' : (isFlexChild ? '100%' : (isPhone || isWebsite ? '180px' : '140px'));
    
    // Pour le téléphone avec le widget intlTelInput, forcer un padding à gauche pour éviter la superposition du drapeau
    let extraPadding = isPhone ? 'padding-left: 52px !important; ' : '';
    let input = $('<input type="' + inputType + '" style="width: ' + inputWidth + '; border: 1px solid #014751; border-radius: 4px; padding: 2px 6px; ' + extraPadding + 'font-weight: inherit; font-size: inherit; color: #012a30; outline: none; box-sizing: border-box; background: white; margin: 0; display: inline-block; line-height: normal; box-shadow: 0 0 0 2px rgba(1, 71, 81, 0.2);" value="">');
    input.val(currentVal);

    // The name and the first name stand side by side: empty, nothing else tells which one is being edited
    const namePlaceholders = {lastname: 'Nom', firstname: 'Prénom'};
    if (namePlaceholders[span.data('field')]) {
        input.attr('placeholder', namePlaceholders[span.data('field')]);
    }

    if (isWebsite) {
        if (currentVal === '' || currentVal === 'http://') {
            input.val('https://');
        } else if (currentVal.startsWith('http://')) {
            input.val('https://' + currentVal.substring(7));
        }
    }
    
    span.html('').append(input);
    window.saturne.contact_inline.applyInputMaterial(input[0], false);

    if (isWebsite) {
        input.on('input', function() {
            let val = $(this).val().trim();
            if (val.startsWith('www.')) {
                val = 'https://' + val;
                $(this).val(val);
            }
            const materialUrlRegex = /^(https?:\/\/)?([\w\-]+(\.[\w\-]+)+)([\/?#].*)?$/i;
            const invalid = val !== '' && val !== 'https://' && val !== 'http://' && !materialUrlRegex.test(val);
            window.saturne.contact_inline.applyInputMaterial(this, invalid);
        });
    }
    
    if (isEmail) {
        input.on('input', function() {
            let val = $(this).val().trim();
            window.saturne.contact_inline.applyInputMaterial(this, val !== '' && !window.saturne.contact_inline.isValidEmail(val));
        });
    }

    // No letters in a phone number: dropped as typed, the number in red until it is complete
    if (isPhone) {
        input.on('input', function() {
            window.saturne.contact_inline.filterPhoneInput(this);
            let val = this.value.trim();
            window.saturne.contact_inline.applyInputMaterial(this, val !== '' && !window.saturne.contact_inline.isValidPhone(val));
        });
    }

    if (isPhone && typeof window.intlTelInput !== 'undefined') {
        input[0].iti = window.intlTelInput(input[0], {
            utilsScript: window.reedcrm.moduleUrl('/js/intl-tel-input/js/utils.js'),
            initialCountry: "fr",
            preferredCountries: ["fr", "be", "ch", "lu", "ca"],
            nationalMode: false,
            autoPlaceholder: "polite",
            dropdownContainer: document.body
        });
        $('.iti__flag-container').css('z-index', 9999);
        
        input[0].addEventListener("open:countrydropdown", function() {
            input[0].itiDropdownOpen = true;
        });
        input[0].addEventListener("close:countrydropdown", function() {
            input[0].itiDropdownOpen = false;
            setTimeout(() => input.focus(), 50);
        });
        // The flag's mousedown fires before the input's blur; mark the dropdown as open right
        // away so the blur handler doesn't tear the editor down before the open event arrives.
        // Letting focus leave the input also lets intlTelInput's type-ahead country search
        // receive keystrokes (otherwise typed letters would land in the phone number field).
        $(input).closest('.iti').on('mousedown', '.iti__selected-flag, .iti__flag-container', function() {
            input[0].itiDropdownOpen = true;
        });
    }
    
    input.focus();
    input.select();
    
    let submitFunction = isTitle ? window.saturne.contact_inline.submitTitleDetail : window.saturne.contact_inline.submitContactDetail;
    
    input.on('blur', function() {
        if (input[0] && input[0].itiDropdownOpen) return;
        submitFunction(span, input, originalHtml, currentVal, false, 'blur');
    });
    input.on('keydown', function(ev) {
        ev.stopPropagation();
        if (ev.which === 13) { ev.preventDefault(); input.off('blur'); submitFunction(span, input, originalHtml, currentVal, false, 'enter'); }
        else if (ev.which === 9) { ev.preventDefault(); input.off('blur'); submitFunction(span, input, originalHtml, currentVal, true, 'tab'); }
        else if (ev.which === 27) { ev.preventDefault(); input.off('blur'); window.saturne.contact_inline.cancelInlineEdit(span, input, originalHtml); }
    });
    input.on('click', function(ev) { ev.stopPropagation(); });
};

window.saturne.contact_inline.submitTitleDetail = function(span, input, originalHtml, currentVal, isTabbing) {
    let focusNextSpan = function() {
        let firstContactSpan = $('.contact-inline-wrapper .inline-edit-contact').first();
        if (firstContactSpan.length > 0) {
            firstContactSpan.click();
        }
    };

    let newVal = input.val().trim();
    if (newVal === currentVal) {
        span.html(originalHtml);
        if (isTabbing) {
            focusNextSpan();
        }
        return;
    }
    
    span.data('val', newVal);
    var originalWidth = span.width();
    span.html('<i class="fas fa-spinner fa-spin" style="color: #014751;"></i>').css('min-width', originalWidth + 'px');
    let projectId = span.data('project-id');
    let token = $('input[name="token"]').val() || '';
    
    let targetUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateopptitle');
    if (document.URL.indexOf('quickcreation.php') > 0) targetUrl = document.URL.split('?')[0] + '?action=updateopptitle';
    
    $.ajax({
        url: targetUrl,
        type: 'POST',
        data: { token: token, projectid: projectId, title: newVal },
        success: function(res) {
            span.css({color: '#1f8a5f', 'min-width': ''});
            span.html(newVal ? newVal : '<span style="color:#c2d3d0; font-style:italic;">Sans titre</span>');
            setTimeout(function() { span.css({color: ''}); }, 1500);
            if (isTabbing) {
                focusNextSpan();
            }
        },
        error: function(jqXHR) {
            alert("Erreur XHR Titre: " + jqXHR.status + "\n" + (jqXHR.responseText ? jqXHR.responseText.substring(0, 300) : 'Aucune reponse'));
            span.html(originalHtml).css('min-width', '');
            span.data('val', currentVal);
            span.css({color: '#e74c3c'});
            setTimeout(() => span.css({color: ''}), 1500);
        }
    });
};

window.saturne.contact_inline.submitContactDetail = function(span, input, originalHtml, currentVal, isTabbing, trigger) {
    let newVal = input.val().trim();
    if (span.data('field') === 'phone' && input[0].iti && window.intlTelInputUtils) {
        if (input[0].iti.isValidNumber()) {
            newVal = input[0].iti.getNumber();
        }
    }
    let contactWrapper = span.closest('.contact-inline-wrapper');
    
    let focusNextSpan = function() {
        let allSpans = contactWrapper.find('.inline-edit-contact:visible');
        let currentIndex = allSpans.index(span);
        if (currentIndex >= 0 && currentIndex < allSpans.length - 1) {
            allSpans.eq(currentIndex + 1).click();
        }
    };
    
    let field = span.data('field');
    let invalid = false;

    // Email validation
    if (field === 'email' && newVal !== '') {
        invalid = !window.saturne.contact_inline.isValidEmail(newVal);
    }

    // Phone validation
    if (field === 'phone' && newVal !== '') {
        invalid = !window.saturne.contact_inline.isValidPhone(newVal);
    }

    // A value saved before these checks is left as it is while it is not changed
    if (invalid && newVal === currentVal) {
        invalid = false;
    }

    // Website validation (normalize the protocol first)
    if (field === 'website') {
        if (newVal === 'https://' || newVal === 'http://') {
            newVal = '';
            input.val('');
        }
        if (newVal !== '') {
            if (!newVal.startsWith('http://') && !newVal.startsWith('https://')) {
                newVal = 'https://' + newVal;
                input.val(newVal);
            }
            const materialUrlRegex = /^(https?:\/\/)?([\w\-]+(\.[\w\-]+)+)([\/?#].*)?$/i;
            invalid = !materialUrlRegex.test(newVal);
        }
    }

    // No blocking alert (it previously trapped the user, with no way to cancel the edit).
    if (invalid) {
        if (trigger === 'blur') {
            // Clicked away from an invalid value: cancel and restore the original.
            window.saturne.contact_inline.cancelInlineEdit(span, input, originalHtml);
            span.data('val', currentVal);
        } else {
            // Active submit (Enter/Tab): keep editing and flag the field in red.
            window.saturne.contact_inline.applyInputMaterial(input[0], true);
            input.focus();
        }
        return;
    }

    if (newVal === currentVal) {
        span.html(originalHtml);
        if (isTabbing) focusNextSpan();
        return;
    }
    
    span.data('val', newVal);
    var originalWidth = span.width();
    span.html('<i class="fas fa-spinner fa-spin" style="color: #014751;"></i>').css('min-width', originalWidth + 'px');
    
    let contactProjectId = contactWrapper.data('project-id');
    
    let bFirst = contactWrapper.find('.inline-edit-contact[data-field="firstname"]').data('val');
    let bLast = contactWrapper.find('.inline-edit-contact[data-field="lastname"]').data('val');
    let bPhone = contactWrapper.find('.inline-edit-contact[data-field="phone"]').data('val');
    let bEmail = contactWrapper.find('.inline-edit-contact[data-field="email"]').data('val');
    let bWeb = contactWrapper.find('.inline-edit-contact[data-field="website"]').data('val');
    
    let token = $('input[name="token"]').val() || '';
    
    let targetUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateoppcontact');
    if (document.URL.indexOf('quickcreation.php') > 0) targetUrl = document.URL.split('?')[0] + '?action=updateoppcontact';
    
    $.ajax({
        url: targetUrl,
        type: 'POST',
        data: {
            token: token,
            projectid: contactProjectId,
            firstname: bFirst,
            lastname: bLast,
            phone: bPhone,
            email: bEmail,
            website: bWeb
        },
        success: function(res) {
            // Refused by the server (a phone or an email it does not take): the value stays as it was
            if (res && res.success === false) {
                alert(res.error || 'Erreur');
                span.html(originalHtml).css('min-width', '');
                span.data('val', currentVal);
                span.css({color: '#e74c3c'});
                setTimeout(() => span.css({color: ''}), 1500);
                return;
            }
            span.css({color: '#1f8a5f', 'min-width': ''});
            var pText = '';
            if (field === 'firstname') pText = 'Prénom';
            if (field === 'lastname') pText = 'Nom';
            if (field === 'phone') pText = 'Téléphone';
            if (field === 'email') pText = 'Email';
            if (field === 'website') pText = 'Site Web';
            var shown = field === 'phone' ? window.reedcrm.formatPhone(newVal) : newVal;
            span.html(newVal ? shown : '<span style="color:#c2d3d0; font-style:italic;">' + pText + '</span>');
            setTimeout(function() { span.css({color: ''}); }, 1500);
            
            if (isTabbing) {
                focusNextSpan();
            }
        },
        error: function(jqXHR) {
            alert("Erreur XHR Titre: " + jqXHR.status + "\n" + (jqXHR.responseText ? jqXHR.responseText.substring(0, 300) : 'Aucune reponse'));
            span.html(originalHtml).css('min-width', '');
            span.data('val', currentVal);
            span.css({color: '#e74c3c'});
            setTimeout(() => span.css({color: ''}), 1500);
        }
    });
    
    if (span.data('field') === 'phone' && input[0].iti) {
        input[0].iti.destroy();
    }
};

window.saturne.contact_inline.editPercent = function(e) {
    if ($(this).find('input').length > 0) return;
    e.stopPropagation();
    
    let span = $(this);
    let projId = span.data('project-id');
    let currentVal = parseInt(span.data('val'));
    let originalText = span.text();
    
    let input = $('<input type="number" min="0" max="100" class="percent-input" style="width: 35px; text-align: center; border: 1px solid #c3d4d1; border-radius: 4px; padding: 0; font-weight: 600; font-size: 1em; color: #012a30; outline: none; box-sizing: border-box; background: transparent; margin: 0; display: inline-block; vertical-align: middle; line-height: normal; -moz-appearance: textfield;" value="'+currentVal+'">');
    
    if ($('#css-no-spinners').length === 0) {
        $('head').append('<style id="css-no-spinners">input[type="number"].percent-input::-webkit-outer-spin-button, input[type="number"].percent-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }</style>');
    }
    
    span.html('').append(input).append('<span style="font-weight:normal; margin-left: 2px;">%</span>');
    input.focus();
    
    let submitValuePercent = function() {
        let newVal = parseInt(input.val());
        if (isNaN(newVal) || newVal < 0) newVal = 0;
        if (newVal > 100) newVal = 100;
        
        if (newVal === currentVal) {
            span.html(originalText);
            return;
        }

        // On the gauge of the project card, which knows about 100 % being won and about an opportunity closed
        let gauge = span.closest('.reedcrm-opp-gauge');
        if (gauge.length > 0 && window.reedcrm.oppGauge) {
            span.html(originalText);
            window.reedcrm.oppGauge.pick(gauge[0], newVal);
            return;
        }

        span.html('<i class="fas fa-spinner fa-spin" style="color: #014751; line-height: 22px;"></i>');
        let token = $('input[name="token"]').val() || '';

        let targetUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateopppercent');
        if (document.URL.indexOf('quickcreation.php') > 0) targetUrl = document.URL.split('?')[0] + '?action=updateopppercent';
        
        $.ajax({
            url: targetUrl,
            type: 'POST',
            data: { token: token, projectid: projId, percent: newVal },
            success: function(res) {
                if(res && res.success) {
                    span.data('val', newVal);
                    span.html(newVal + ' %');
                    span.css({color: '#1f8a5f'});
                    setTimeout(() => span.css({color: '#012a30'}), 1500);
                } else {
                    span.html(originalText).css({color: '#e74c3c'});
                    setTimeout(() => span.css({color: '#012a30'}), 1500);
                }
            },
            error: function(jqXHR) {
                alert("Erreur XHR Percent: " + jqXHR.status + "\n" + (jqXHR.responseText ? jqXHR.responseText.substring(0, 300) : 'Aucune reponse'));
                span.html(originalText).css({color: '#e74c3c'});
                setTimeout(() => span.css({color: originalColor}), 1500);
            }
        });
    };
    
    input.on('blur', submitValuePercent);
    input.on('keypress', function(ev) { ev.stopPropagation(); if (ev.which === 13) { ev.preventDefault(); input.off('blur'); submitValuePercent(); } });
    input.on('keydown', function(ev) {
        if (ev.which === 9) { // Tab
            ev.preventDefault();
            input.off('blur');
            submitValuePercent();
            // Beside the probability, or on the next line of the Deal column of the project banner card
            let amountSpan = span.parent().find('.inline-edit-proj-amount');
            if (amountSpan.length === 0) {
                amountSpan = span.closest('.reedcrm-banner-col').find('.inline-edit-proj-amount');
            }
            if (amountSpan.length > 0) {
                setTimeout(() => amountSpan.click(), 50);
            }
        }
    });
    input.on('click', function(ev) { ev.stopPropagation(); });
};

window.saturne.contact_inline.editAmount = function(e) {
    if ($(this).find('input').length > 0) return;
    e.stopPropagation();
    
    let span = $(this);
    let projId = span.data('project-id');
    let currentVal = parseFloat(span.data('val')) || 0;
    let originalText = span.text();
    
    let inputWidth = originalText.length > 8 ? '80px' : '65px';
    let input = $('<input type="text" class="amount-input" style="width: '+inputWidth+'; text-align: center; border: 1px solid #c3d4d1; border-radius: 4px; padding: 0 2px; font-weight: 600; font-size: 1em; color: #014751; outline: none; box-sizing: border-box; background: transparent; margin: 0; display: inline-block; vertical-align: middle; line-height: normal; -moz-appearance: textfield;" value="'+currentVal+'">');
    
    span.html('').append(input).append('<span style="font-weight:normal; margin-left: 4px;">€</span>');
    input.focus();
    
    let submitValueAmount = function() {
        // Sent as typed: the server reads the thousands separator and the decimal one, parseFloat() stopped at the first space
        let typed = $.trim(input.val());
        
        if (typed === String(currentVal)) {
            span.html(originalText);
            return;
        }
        
        span.html('<i class="fas fa-spinner fa-spin" style="color: #014751; line-height: 22px;"></i>');
        let token = $('input[name="token"]').val() || '';
        
        let targetUrl = window.reedcrm.moduleUrl('/ajax/opportunity_inline_edit.php?action=updateoppamount');
        if (document.URL.indexOf('quickcreation.php') > 0) targetUrl = document.URL.split('?')[0] + '?action=updateoppamount';
        
        $.ajax({
            url: targetUrl,
            type: 'POST',
            data: { token: token, projectid: projId, amount: typed },
            success: function(res) {
                if(res && res.success) {
                    span.data('val', res.amount);
                    span.html(res.formatted_amount);
                    span.css({color: '#1f8a5f'});
                    setTimeout(() => span.css({color: '#014751'}), 1500);
                } else {
                    if (res && res.error && $.jnotify) {
                        $.jnotify([].concat(res.error).join('<br>'), 'error', true);
                    }
                    span.html(originalText).css({color: '#e74c3c'});
                    setTimeout(() => span.css({color: '#014751'}), 1500);
                }
            },
            error: function(jqXHR) {
                alert("Erreur XHR Percent: " + jqXHR.status + "\n" + (jqXHR.responseText ? jqXHR.responseText.substring(0, 300) : 'Aucune reponse'));
                span.html(originalText).css({color: '#e74c3c'});
                setTimeout(() => span.css({color: '#014751'}), 1500);
            }
        });
    };
    
    input.on('blur', submitValueAmount);
    input.on('keypress', function(ev) { ev.stopPropagation(); if (ev.which === 13) { ev.preventDefault(); input.off('blur'); submitValueAmount(); } });
    input.on('keydown', function(ev) {
        if (ev.which === 9) { // Tab
            ev.preventDefault();
            input.off('blur');
            submitValueAmount();
        }
    });
    input.on('click', function(ev) { ev.stopPropagation(); });
};

// Initialize module on ready
$(document).ready(function() {
    if (typeof window.saturne !== 'undefined' && window.saturne.contact_inline) {
        // Mount the UI elements into the banner (Title, Percentage, Amount)
        window.saturne.contact_inline.mountCardUi();
        
        // Bind all click delegates
        // (Delegates are mostly handled in init -> event(), keeping document bounds clean)
        $(document).on('click', '.reedcrm-copy-text', window.saturne.contact_inline.copyToClipboard);
    }
});
