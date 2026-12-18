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
 * \file    lib/reedcrm_pwa_icon.lib.php
 * \ingroup reedcrm
 * \brief   Icon of the App: home screen (manifest, iOS) and browser tab, ReedCRM logo or square logo of the company.
 */

/**
 * Return the square logo of the company as App icon, when the App is set to use it and the logo can serve as one
 *
 * Chrome only installs an App whose icon is a square PNG or WebP of at least 144 px, and a home screen asks for
 * 192 px: any other logo would make the App impossible to install, so the ReedCRM logo stays
 *
 * @return array{src:string,sizes:string,type:string}|array{} Icon, empty when the ReedCRM logo stays
 */
function reedcrm_pwa_get_company_icon(): array
{
    global $conf;

    $logo = getDolGlobalString('MAIN_INFO_SOCIETE_LOGO_SQUARRED');
    if (!getDolGlobalInt('REEDCRM_PWA_COMPANY_LOGO') || empty($logo)) {
        return [];
    }

    $logoPath = $conf->mycompany->dir_output . '/logos/' . $logo;
    $logoSize = is_readable($logoPath) ? getimagesize($logoPath) : false;
    if (empty($logoSize) || $logoSize[0] != $logoSize[1] || $logoSize[0] < 192 || !in_array($logoSize[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP])) {
        return [];
    }

    // The entity is given because the manifest and the home screen read the icon without session
    return [
        'src'   => DOL_URL_ROOT . '/viewimage.php?cache=1&modulepart=mycompany&entity=' . ((int) $conf->entity) . '&file=' . urlencode('logos/' . $logo),
        'sizes' => $logoSize[0] . 'x' . $logoSize[1],
        'type'  => $logoSize['mime']
    ];
}

/**
 * Return the icons of the App manifest
 *
 * @return array<array{src:string,sizes:string,type:string}> Icons
 */
function reedcrm_pwa_get_icons(): array
{
    $companyIcon = reedcrm_pwa_get_company_icon();
    if (!empty($companyIcon)) {
        return [$companyIcon];
    }

    return [
        ['src' => dol_buildpath('/reedcrm/img/reedcrm_color_192.png', 1), 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1), 'sizes' => '512x512', 'type' => 'image/png']
    ];
}

/**
 * Point the tab icon of an App page at the App icon and return the home screen icon of iOS
 *
 * Safari takes the home screen icon from the apple-touch-icon links of the page, not from the manifest, and the core
 * always prints the Dolibarr one without size: Safari keeps the largest declared icon, so a sized link wins.
 * The ReedCRM one is a square with a background, iOS turns the transparent corners of the round logo black
 *
 * @return string Link to print in the head of the page, first parameter of llxHeader()
 */
function reedcrm_pwa_icon_head(): string
{
    global $conf;

    $companyIcon = reedcrm_pwa_get_company_icon();
    if (!empty($companyIcon)) {
        $conf->global->MAIN_FAVICON_URL = $companyIcon['src'];
        $touchIcon                      = $companyIcon;
    } else {
        $conf->global->MAIN_FAVICON_URL = dol_buildpath('/reedcrm/img/reedcrm_color_512.png', 1);
        $touchIcon                      = ['src' => dol_buildpath('/reedcrm/img/reedcrm_touch_icon_180.png', 1), 'sizes' => '180x180'];
    }

    return '<link rel="apple-touch-icon" sizes="' . $touchIcon['sizes'] . '" href="' . dol_escape_htmltag($touchIcon['src']) . '">';
}
