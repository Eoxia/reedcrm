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
 * \file    lib/reedcrm_fields.lib.php
 * \ingroup reedcrm
 * \brief   Library files with common functions for fields of custom list
 */

require_once __DIR__ . '/reedcrm_function.lib.php';

/**
 * Render the relaunch commercial field: the two-button widget (past / upcoming).
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_relaunch_commercial(array $parameters, CommonObject $object): string
{
    if (!isModEnabled('agenda')) {
        return '';
    }

    // In the saturne list loop the record id is $object->id (rowid is 0); the raw row, carrying
    // the real project id, is passed through the hook param 'obj'.
    $row       = !empty($parameters['obj']) ? $parameters['obj'] : $object;
    $projectId = (int) (!empty($row->id) ? $row->id : $object->id);

    require_once __DIR__ . '/reedcrm_relaunch.lib.php';

    return reedcrm_render_relaunch_widget([
        'projectId'    => $projectId,
        'wrapperClass' => 'reedcrm-plist-relaunch-wrapper',
    ]);
}

/**
 * Render the contact details field as a business card: avatar (logo of the thirdparty or initials),
 * name, email, phone and website, and the Email / Call / SMS actions.
 *
 * The values stay editable in place: the card keeps the .contact-inline-wrapper markup that
 * contact_inline.js binds to (save via quickcreation.php?action=updateoppcontact, which posts the
 * five values together: every span must stay in the card, even an empty one). The actions read the
 * values when clicked (contact_card.js), so a number typed in place is called without a reload.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_contact_details(array $parameters, CommonObject $object): string
{
    global $langs, $user;

    // Extrafield values live on the raw fetched row (setVarsFromFetchObj only fills $object->fields)
    $row = !empty($parameters['obj']) ? $parameters['obj'] : $object;

    $lastname  = !empty($row->options_reedcrm_lastname)  ? (string) $row->options_reedcrm_lastname  : '';
    $firstname = !empty($row->options_reedcrm_firstname) ? (string) $row->options_reedcrm_firstname : '';
    $email     = !empty($row->options_reedcrm_email)     ? (string) $row->options_reedcrm_email     : '';
    $phone     = !empty($row->options_projectphone)      ? (string) $row->options_projectphone      : '';
    $website   = !empty($row->options_reedcrm_website)   ? (string) $row->options_reedcrm_website   : '';

    $canEdit = $user->hasRight('projet', 'creer');
    $id      = (int) $object->id;

    $langs->load('companies');

    // A read-only user gets the same spans, without the class the editor binds to: the actions still read data-val.
    // The value shown may differ from the one edited (phone number grouped by pairs)
    $span = function (string $field, string $value, string $placeholder, string $shown = '') use ($canEdit) {
        $display = $value !== '' ? dol_escape_htmltag($shown !== '' ? $shown : $value) : '<span class="reedcrm-bizcard-placeholder">' . dol_escape_htmltag($placeholder) . '</span>';
        $class   = 'reedcrm-bizcard-value' . ($canEdit ? ' inline-edit-contact' : '');
        return '<span class="' . $class . '" data-field="' . $field . '" data-val="' . dol_escape_htmltag($value) . '">' . $display . '</span>';
    };

    $thirdparty = reedcrm_load_list_thirdparties()[$id] ?? [];
    $fullName   = trim($firstname . ' ' . $lastname);
    $avatarName = $fullName !== '' ? $fullName : ($thirdparty['name'] ?? (string) $object->title);

    // Same frame as the relaunch widget of the next column: the two read as one family
    $out  = '<div class="reedcrm-bizcard contact-inline-wrapper"' . ($canEdit ? ' data-project-id="' . $id . '"' : '') . '>';

    // Avatar: the logo of the thirdparty, else the initials on a colour picked from the name
    if (!empty($thirdparty['logo'])) {
        $out .= '<div class="reedcrm-bizcard-avatar reedcrm-bizcard-avatar-logo" title="' . dol_escape_htmltag($thirdparty['name']) . '">';
        $out .= '<img src="' . dol_escape_htmltag($thirdparty['logo']) . '" alt="" loading="lazy">';
        $out .= '</div>';
    } else {
        $out .= '<div class="reedcrm-bizcard-avatar reedcrm-bizcard-avatar-c' . (crc32(dol_strtolower($avatarName)) % 8) . '" aria-hidden="true">';
        $out .= dol_escape_htmltag(reedcrm_contact_card_initials($avatarName));
        $out .= '</div>';
    }

    $out .= '<div class="reedcrm-bizcard-body">';
    $out .= '<div class="reedcrm-bizcard-name">' . $span('firstname', $firstname, $langs->transnoentities('Firstname')) . ' ' . $span('lastname', $lastname, $langs->transnoentities('Lastname')) . '</div>';
    $out .= '<div class="reedcrm-bizcard-line"><span class="reedcrm-bizcard-item reedcrm-bizcard-email"><i class="fas fa-envelope"></i>' . $span('email', $email, $langs->transnoentities('Email')) . '</span></div>';
    $out .= '<div class="reedcrm-bizcard-line">';
    $out .= '<span class="reedcrm-bizcard-item reedcrm-bizcard-phone"><i class="fas fa-phone-alt"></i>' . $span('phone', $phone, $langs->transnoentities('Phone'), reedcrm_format_phone($phone)) . '</span>';
    // An empty website is not shown, its span stays: the inline editor saves the five values together
    $out .= '<span class="reedcrm-bizcard-item reedcrm-bizcard-website' . ($website === '' ? ' is-empty' : '') . '"><i class="fas fa-globe"></i>' . $span('website', $website, $langs->transnoentities('ContactCardWebsite'), preg_replace('#^https?://(www\.)?#i', '', rtrim($website, '/'))) . '</span>';
    $out .= '</div>';
    $out .= '</div>';

    // Email opens the email tab of the CardPro in the side modal (the mail is kept in the agenda of the opportunity),
    // or a plain mailto for a user without the rights of the CardPro. The links are completed when clicked, from the
    // values of the card
    $mailModalUrl = '';
    if ($user->hasRight('agenda', 'myactions', 'create') && $user->hasRight('reedcrm', 'eventpro', 'write')) {
        $mailModalUrl = dol_buildpath('/reedcrm/view/procard.php', 1) . '?from_id=' . $id . '&from_type=project&modal=1&tab=email';
    }
    $actions = [
        'email' => ['field' => 'email', 'icon' => 'fa-envelope',  'title' => 'ContactCardSendEmail', 'scheme' => 'mailto:'],
        'call'  => ['field' => 'phone', 'icon' => 'fa-phone-alt', 'title' => 'ContactCardCall',      'scheme' => 'tel:'],
        'sms'   => ['field' => 'phone', 'icon' => 'fa-comment-dots', 'title' => 'ContactCardSendSms', 'scheme' => 'sms:'],
    ];
    $values = ['email' => $email, 'phone' => $phone];

    $out .= '<div class="reedcrm-bizcard-actions">';
    foreach ($actions as $actionKey => $action) {
        $value  = $values[$action['field']];
        $target = $action['field'] === 'phone' ? preg_replace('/[^0-9+]/', '', $value) : $value;
        $out   .= '<a class="reedcrm-bizcard-action reedcrm-bizcard-action-' . $actionKey . ($value === '' ? ' is-empty' : '') . '"';
        $out   .= ' href="' . ($value !== '' ? dol_escape_htmltag($action['scheme'] . $target) : '#') . '"';
        $out   .= ' data-action="' . $actionKey . '" data-field="' . $action['field'] . '" data-scheme="' . $action['scheme'] . '"';
        if ($actionKey === 'email' && $mailModalUrl !== '') {
            $out .= ' data-project-id="' . $id . '" data-modal-url="' . dol_escape_htmltag($mailModalUrl) . '"';
        }
        $title      = $langs->transnoentities($action['title']);
        $emptyTitle = $langs->transnoentities($action['field'] === 'email' ? 'ContactCardNoEmail' : 'ContactCardNoPhone');
        $out .= ' title="' . dol_escape_htmltag($value === '' ? $emptyTitle : $title) . '"';
        $out .= ' data-title="' . dol_escape_htmltag($title) . '" data-empty-title="' . dol_escape_htmltag($emptyTitle) . '">';
        $out .= '<i class="fas ' . $action['icon'] . '"></i>';
        $out .= '</a>';
    }
    $out .= '</div>';

    $out .= '</div>';

    return $out;
}

/**
 * Initials of a name for the avatar of the business card: the first letter of its first two words.
 *
 * @param  string $name Name of the contact, of the thirdparty or title of the opportunity
 * @return string       One or two capital letters, "?" for an empty name
 */
function reedcrm_contact_card_initials(string $name): string
{
    $words    = preg_split('/[\s\-\']+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    $initials = '';
    foreach (array_slice($words ?: [], 0, 2) as $word) {
        $initials .= dol_strtoupper(dol_substr($word, 0, 1));
    }

    return $initials !== '' ? $initials : '?';
}

/**
 * Load, for a whole page of the opportunity list, the thirdparty of each project: its name and the url of its logo.
 *
 * @return array Thirdparty (name, logo url or '') indexed by project id
 */
function reedcrm_load_list_thirdparties(): array
{
    global $conf, $db;

    if (isset($conf->cache['reedcrmListThirdparties'])) {
        return $conf->cache['reedcrmListThirdparties'];
    }

    $thirdparties = [];
    $projectIds   = reedcrm_load_list_page_ids();
    if (!empty($projectIds)) {
        require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';

        $sql  = 'SELECT p.rowid AS project_id, s.rowid AS socid, s.nom, s.logo, s.entity';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet AS p';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe AS s ON s.rowid = p.fk_soc';
        $sql .= ' WHERE p.rowid IN (' . $db->sanitize(implode(',', $projectIds)) . ')';
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $logoUrl = '';
                if (!empty($obj->logo)) {
                    $logoDir = ($conf->societe->multidir_output[(int) $obj->entity] ?? $conf->societe->dir_output) . '/' . ((int) $obj->socid) . '/logos/';
                    // The small thumbnail when the upload made it, else the logo itself
                    foreach (['thumbs/' . getImageFileNameForSize($obj->logo, '_small'), $obj->logo] as $logoFile) {
                        if (is_file($logoDir . $logoFile)) {
                            $logoUrl = DOL_URL_ROOT . '/viewimage.php?modulepart=societe&entity=' . ((int) $obj->entity) . '&file=' . urlencode(((int) $obj->socid) . '/logos/' . $logoFile);
                            break;
                        }
                    }
                }
                $thirdparties[(int) $obj->project_id] = ['name' => (string) $obj->nom, 'logo' => $logoUrl];
            }
            $db->free($resql);
        }
    }

    $conf->cache['reedcrmListThirdparties'] = $thirdparties;

    return $thirdparties;
}

/**
 * Render the map field: where the opportunity is, as a thumbnail of the map centred on it, which opens
 * the map of ReedCRM on the project.
 *
 * The place is the geolocation of the address contact (PROJECTADDRESS) of the project, the one the map
 * page shows. The thumbnail is made of the OpenStreetMap tiles the map page already loads: no library.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_map(array $parameters, CommonObject $object): string
{
    global $langs;

    $place  = reedcrm_load_list_geolocations()[(int) $object->id] ?? [];
    $town   = trim(($place['zip'] ?? '') . ' ' . ($place['town'] ?? ''));
    $mapUrl = dol_buildpath('/reedcrm/view/map.php', 1) . '?from_id=' . ((int) $object->id) . '&from_type=project';

    if (empty($place['geolocated'])) {
        // Never an empty string: the list would fall back on its generic rendering of a field that does not exist
        $label = $town !== '' ? $langs->transnoentities('MapNotGeolocated') : $langs->transnoentities('MapNoAddress');
        $out   = '<div class="reedcrm-plist-map reedcrm-plist-map-empty" title="' . dol_escape_htmltag($label) . '">';
        $out  .= '<i class="fas fa-map-marker-alt"></i>';
        $out  .= '<span class="reedcrm-plist-map-label">' . dol_escape_htmltag($town !== '' ? $town : $label) . '</span>';
        $out  .= '</div>';
        return $out;
    }

    $thumbnail = reedcrm_map_thumbnail_tiles((float) $place['latitude'], (float) $place['longitude']);
    $title     = ($town !== '' ? $town . ' - ' : '') . $langs->transnoentities('MapShowOnMap') . ' (© OpenStreetMap)';
    $out       = '<a class="reedcrm-plist-map reedcrm-plist-map-sx' . $thumbnail['stepX'] . ' reedcrm-plist-map-sy' . $thumbnail['stepY'] . '" href="' . dol_escape_htmltag($mapUrl) . '" title="' . dol_escape_htmltag($title) . '">';
    foreach ($thumbnail['tiles'] as $tile) {
        $out .= '<img class="reedcrm-plist-map-tile reedcrm-plist-map-tile-' . $tile['slot'] . '" src="' . dol_escape_htmltag($tile['url']) . '" alt="" loading="lazy" referrerpolicy="strict-origin-when-cross-origin">';
    }
    $out .= '<i class="fas fa-map-marker-alt reedcrm-plist-map-pin"></i>';
    if ($town !== '') {
        $out .= '<span class="reedcrm-plist-map-label">' . dol_escape_htmltag($place['town'] ?? $town) . '</span>';
    }
    $out .= '</a>';

    return $out;
}

/**
 * Tiles of the map thumbnail: the tile that holds the point, shifted so that the point falls in the middle of the
 * thumbnail, and the neighbours that fill the rest. The thumbnail is 96 x 66 px (the height of the Coordonnées
 * block): with the point at most 48 px from a side, it spans at most 2 x 2 tiles. Each tile goes in one of the
 * 9 slots of a 3 x 3 grid, and the whole grid is shifted by the position of the point in its tile, rounded to
 * 16 px: both are CSS classes (no inline style), the slot on the tile and the shift on the thumbnail.
 *
 * @param  float $latitude  Latitude (WGS 84)
 * @param  float $longitude Longitude (WGS 84)
 * @return array            stepX and stepY (0 to 15, the shift), tiles (url, slot "c<column>r<row>")
 */
function reedcrm_map_thumbnail_tiles(float $latitude, float $longitude): array
{
    $zoom  = 14;
    $count = 2 ** $zoom;
    $x     = ($longitude + 180) / 360 * $count;
    $latitudeRad = deg2rad(max(-85.0511, min(85.0511, $latitude)));
    $y     = (1 - log(tan($latitudeRad) + 1 / cos($latitudeRad)) / M_PI) / 2 * $count;

    $tileX = (int) floor($x);
    $tileY = (int) floor($y);
    // Position of the point in its tile, in steps of 16 px (0 to 15)
    $stepX = min(15, (int) floor(($x - $tileX) * 16));
    $stepY = min(15, (int) floor(($y - $tileY) * 16));
    $pointX = $stepX * 16 + 8;
    $pointY = $stepY * 16 + 8;

    $tiles = [];
    foreach ([-1, 0, 1] as $dx) {
        foreach ([-1, 0, 1] as $dy) {
            // Left and top of the tile in the thumbnail, whose middle is the point
            $left = 48 - $pointX + $dx * 256;
            $top  = 33 - $pointY + $dy * 256;
            if ($left >= 96 || $left + 256 <= 0 || $top >= 66 || $top + 256 <= 0) {
                continue;
            }
            $tiles[] = [
                'url'  => 'https://tile.openstreetmap.org/' . $zoom . '/' . (($tileX + $dx + $count) % $count) . '/' . ($tileY + $dy) . '.png',
                'slot' => 'c' . ($dx + 1) . 'r' . ($dy + 1),
            ];
        }
    }

    return ['stepX' => $stepX, 'stepY' => $stepY, 'tiles' => $tiles];
}

/**
 * Load, for a whole page of the opportunity list, the address contact (PROJECTADDRESS) of each project and its
 * geolocation. A project with several addresses shows the last one added.
 *
 * @return array Place (zip, town, latitude, longitude, geolocated) indexed by project id
 */
function reedcrm_load_list_geolocations(): array
{
    global $conf, $db;

    if (isset($conf->cache['reedcrmListGeolocations'])) {
        return $conf->cache['reedcrmListGeolocations'];
    }

    $places     = [];
    $projectIds = reedcrm_load_list_page_ids();
    if (!empty($projectIds)) {
        $sql  = 'SELECT ec.element_id AS project_id, sp.zip, sp.town, g.latitude, g.longitude';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . 'element_contact AS ec';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "c_type_contact AS ct ON ct.rowid = ec.fk_c_type_contact AND ct.element = 'project' AND ct.code = 'PROJECTADDRESS'";
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'socpeople AS sp ON sp.rowid = ec.fk_socpeople';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "element_geolocation AS g ON g.fk_element = sp.rowid AND g.element_type = 'contact'";
        $sql .= ' WHERE ec.element_id IN (' . $db->sanitize(implode(',', $projectIds)) . ')';
        $sql .= ' ORDER BY ec.rowid ASC, g.rowid ASC';
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                // (0, 0) is an address not geolocated; west of Greenwich the longitude is negative
                $geolocated = $obj->latitude !== null && ((float) $obj->latitude != 0 || (float) $obj->longitude != 0);
                $place      = ['zip' => (string) $obj->zip, 'town' => (string) $obj->town, 'latitude' => (float) $obj->latitude, 'longitude' => (float) $obj->longitude, 'geolocated' => $geolocated];
                // The last address added wins, unless it is not geolocated and an earlier one is
                if (!isset($places[(int) $obj->project_id]) || $geolocated || empty($places[(int) $obj->project_id]['geolocated'])) {
                    $places[(int) $obj->project_id] = $place;
                }
            }
            $db->free($resql);
        }
    }

    $conf->cache['reedcrmListGeolocations'] = $places;

    return $places;
}

/**
 * Render the description field: the description of the opportunity, cut after three lines, the whole of it in
 * the tooltip.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_description(array $parameters, CommonObject $object): string
{
    $row         = !empty($parameters['obj']) ? $parameters['obj'] : $object;
    $description = trim(dol_string_nohtmltag((string) ($row->description ?? $object->description ?? ''), 1));

    // Never an empty string: the list would fall back on its generic rendering
    return '<div class="reedcrm-plist-description" title="' . dol_escape_htmltag($description) . '">' . dol_nl2br(dol_escape_htmltag($description)) . '</div>';
}

/**
 * Render the opportunity status field (avoids core calling getNomUrl() on CLeadStatus).
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_opp_status(array $parameters, CommonObject $object): string
{
    global $db, $langs, $user;

    $statusId = (int) $object->fk_opp_status;

    // Lead statuses are loaded once per page request (avoids an N+1 query per row). The dictionary has no entity
    // column, and inactive statuses are kept: a project may still carry one
    static $leadStatuses = null;
    if ($leadStatuses === null) {
        $leadStatuses = [];
        $langs->load('projects');
        $sql  = 'SELECT rowid, code, label, percent, active FROM ' . MAIN_DB_PREFIX . 'c_lead_status';
        $sql .= ' ORDER BY position ASC, rowid ASC';
        $resql = $db->query($sql);
        if ($resql) {
            while ($row = $db->fetch_object($resql)) {
                // Same label as the screens of Dolibarr: the translation of OppStatus<code> when there is one. Saturne
                // gives that key the label of the dictionary when the status was renamed there
                $transKey  = 'OppStatus' . $row->code;
                $transText = $langs->transnoentitiesnoconv($transKey);
                $leadStatuses[(int) $row->rowid] = [
                    'code'    => $row->code,
                    'label'   => $transText !== $transKey ? $transText : (string) $row->label,
                    'percent' => $row->percent !== null ? (float) $row->percent : null,
                    'active'  => (int) $row->active,
                ];
            }
            $db->free($resql);
        }
    }

    $currentCode = $statusId && isset($leadStatuses[$statusId]) ? $leadStatuses[$statusId]['code'] : '';

    // Read-only badge when the user cannot edit projects
    if (!$user->hasRight('projet', 'creer')) {
        if (empty($statusId) || !isset($leadStatuses[$statusId])) {
            return '';
        }
        return '<span class="reedcrm-opp-status reedcrm-opp-status-' . dol_escape_htmltag($currentCode) . '">' . dol_escape_htmltag($leadStatuses[$statusId]['label']) . '</span>';
    }

    // Inline editable select (saved through the generic saturne_update_field endpoint)
    $out  = '<select class="saturne-inline-select reedcrm-opp-status-select reedcrm-opp-status-' . dol_escape_htmltag($currentCode) . '"';
    $out .= ' data-field="fk_opp_status" data-element="' . dol_escape_htmltag($object->element) . '" data-id="' . (int) $object->id . '">';
    // A status of 0 counts as an open opportunity in the project list of Dolibarr, only an empty one does not. A Saturne
    // older than this function saves the empty entry as text, which MySQL refuses in strict mode: it keeps the 0
    $emptyValue = function_exists('saturne_get_inline_select_options') ? '' : '0';
    $out       .= '<option value="' . $emptyValue . '" data-code="" data-percent=""' . (empty($statusId) ? ' selected' : '') . '>&nbsp;</option>';
    foreach ($leadStatuses as $rowid => $leadStatus) {
        // An inactive status is offered only to the project that still carries it
        if (empty($leadStatus['active']) && $rowid !== $statusId) {
            continue;
        }
        $selected   = ($rowid === $statusId) ? ' selected' : '';
        $defaultPct = isset($leadStatus['percent']) ? rtrim(rtrim(sprintf('%.2f', $leadStatus['percent']), '0'), '.') : '';
        $out       .= '<option value="' . $rowid . '" data-code="' . dol_escape_htmltag($leadStatus['code']) . '" data-percent="' . dol_escape_htmltag($defaultPct) . '"' . $selected . '>' . dol_escape_htmltag($leadStatus['label']) . '</option>';
    }
    $out .= '</select>';

    return $out;
}

/**
 * Render the photo field (project thumbnail).
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_photo(array $parameters, CommonObject $object): string
{
    global $conf;

    $projectDir = $conf->project->multidir_output[$conf->entity] . '/' . dol_sanitizeFileName($object->ref) . '/';

    // A project has no favorite media : 'ref' names no file of its directory, and an empty field name
    // would be read as a property for each file found. No placeholder either, most rows have no photo.
    // 66px is the height of the Coordonnées block of the same row
    $out  = '<div class="reedcrm-list-photo">';
    $out .= saturne_show_medias_linked('projet', $projectDir, 'small', 1, -1, 0, 0, 66, 66, 0, 1, 0, dol_sanitizeFileName($object->ref), $object, 'ref', 0, 0, 0, 0, '', 1, ['useAi' => 0, 'filter' => '\.(png|jpe?g|gif|webp)$', 'hideNoPhoto' => 1]);
    $out .= '</div>';

    return $out;
}

/**
 * Render the vocal field: a play button on the last voice note of the project.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_vocal(array $parameters, CommonObject $object): string
{
    global $conf;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

    $projectRef = dol_sanitizeFileName($object->ref);
    $audioFiles = dol_dir_list($conf->project->multidir_output[$conf->entity] . '/' . $projectRef, 'files', 0, '\.(mp3|ogg|wav|m4a|aac|webm|opus)$', null, 'date', SORT_DESC);

    // Never an empty string: the list would fall back on its generic rendering of a field that does not exist
    $out = '<div class="reedcrm-vocal-cell">';
    if (!empty($audioFiles)) {
        $lastAudio = $audioFiles[0];
        $fileUrl   = DOL_URL_ROOT . '/document.php?modulepart=projet&file=' . urlencode($projectRef . '/' . $lastAudio['name']);
        $out .= '<div class="reedcrm-vocal-player reedcrm-vocal-player-purple" data-audio-url="' . dol_escape_htmltag($fileUrl) . '" title="' . dol_escape_htmltag($lastAudio['name']) . '">';
        $out .= '<i class="fas fa-play"></i><span class="reedcrm-vocal-time"></span>';
        $out .= '</div>';
    }
    $out .= '</div>';

    return $out;
}
/**
 * Render the status field as a colored badge (pastille).
 *
 * For projects, getLibStatut() reads $object->statut which is not populated in the list loop
 * (only $object->fk_statut is), so build the badge explicitly from fk_statut. Other objects
 * keep their native getLibStatut(5) rendering.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_status_badge(array $parameters, CommonObject $object): string
{
    global $langs, $user;

    if ($object->element === 'project') {
        $status  = (int) ($object->fk_statut ?? $object->statut ?? 0);
        $labels  = [0 => 'Draft', 1 => 'Validated', 2 => 'Closed'];
        $classes = [0 => 'status0', 1 => 'status4', 2 => 'status6'];
        $label   = $langs->trans($labels[$status] ?? 'Unknown');

        // Per-user display preference: colored dot with a small custom CSS tooltip
        if (isset($user->conf->REEDCRM_STATUS_DISPLAY) && $user->conf->REEDCRM_STATUS_DISPLAY === 'dot') {
            return '<span class="reedcrm-status-dot reedcrm-status-dot-' . $status . '" data-tooltip="' . dol_escape_htmltag($label) . '"></span>';
        }

        return dolGetStatus($label, $label, '', $classes[$status] ?? 'status0', 5);
    }

    return $object->getLibStatut(5);
}

/**
 * Render the opp_percent field as a colored badge and inject row background color.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_opp_percent(array $parameters, CommonObject $object): string
{
    global $langs, $user;

    $oppPercent = $object->opp_percent;
    $canEdit    = $user->hasRight('projet', 'creer');
    $rowId      = (int) $object->id;

    if (!isset($oppPercent) && !$canEdit) {
        return '';
    }

    $out = '';
    if (isset($oppPercent)) {
        if ($oppPercent < 20) {
            $statusBadge = 8;
            $rowColor    = 'rgba(107, 114, 128, 0.08)';
        } elseif ($oppPercent < 60) {
            $statusBadge = 1;
            $rowColor    = 'rgba(239, 68, 68, 0.08)';
        } else {
            $statusBadge = 4;
            $rowColor    = 'rgba(34, 197, 94, 0.08)';
        }

        $out .= '<style data-opp-row-style="' . $rowId . '">tr[data-rowid="' . $rowId . '"]{background-color:' . $rowColor . '!important}</style>';
    }

    // Inline editable percentage when the user can edit projects, otherwise the read-only badge
    if ($canEdit) {
        // Format with 2 decimals first, then trim only the trailing decimal zeros (so 60 stays "60", not "6")
        $displayValue = isset($oppPercent) ? rtrim(rtrim(sprintf('%.2f', (float) $oppPercent), '0'), '.') : '';
        $errorLabel   = $langs->transnoentities('OppPercentRangeError');
        if ($errorLabel === 'OppPercentRangeError') {
            $errorLabel = '0 à 100 %';
        }
        $out .= '<span class="saturne-inline-percent">';
        $out .= '<span class="contenteditable" contenteditable="true" role="textbox" aria-label="' . dol_escape_htmltag($langs->trans('OpportunityProbabilityShort')) . '" data-field="opp_percent" data-id="' . $rowId . '" data-element="' . dol_escape_htmltag($object->element) . '" data-table="' . dol_escape_htmltag($object->table_element) . '" data-type="number" data-validate-pattern="^(?:100(?:[.,]0{1,2})?|[0-9]{1,2}(?:[.,][0-9]{1,2})?)$" data-success="Enregistré" data-error="' . dol_escape_htmltag($errorLabel) . '">' . dol_escape_htmltag($displayValue) . '</span>';
        $out .= '<span class="saturne-inline-percent-suffix">%</span>';
        $out .= '</span>';
    } else {
        $out .= dolGetBadge($oppPercent . ' %', '', 'status' . $statusBadge);
    }

    return $out;
}

/**
 * Render the project ref cell with quick-access actions (call / email / preview).
 *
 * Only on the project list; returns '' on other lists so the default ref rendering applies.
 * Reuses the standard ref output, then appends a compact action group:
 * tel: (project phone), mailto: (contact email) and an eye opening the detail in the eventpro side panel.
 *
 * @param  array        $parameters Hook parameters (key, val, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output ('' to fall back to default rendering)
 */
function reedcrm_field_ref_with_actions(array $parameters, CommonObject $object): string
{
    global $langs;

    if (strpos($parameters['context'] ?? '', 'projectlist') === false) {
        return '';
    }

    $refHtml = $object->showOutputField($parameters['val'], $parameters['key'], $object->ref);

    return '<div class="reedcrm-ref-cell">' . $refHtml . '</div>';
}

/**
 * Render the opportunity amount cell (inline-editable when the user can edit projects).
 *
 * @param  CommonObject $object The project object
 * @return string               HTML output
 */
function reedcrm_field_opp_amount(CommonObject $object): string
{
    global $conf, $langs, $user;

    $hasAmount = isset($object->opp_amount) && $object->opp_amount !== '' && $object->opp_amount !== null;
    if ($user->hasRight('projet', 'creer')) {
        $amountNum = $hasAmount ? rtrim(rtrim(number_format((float) $object->opp_amount, 2, '.', ''), '0'), '.') : '';

        return '<span class="contenteditable reedcrm-ce-inline" contenteditable="true" role="textbox" aria-label="' . dol_escape_htmltag($langs->trans('OpportunityAmount')) . '" data-field="opp_amount" data-id="' . (int) $object->id . '" data-element="' . dol_escape_htmltag($object->element) . '" data-type="number" data-success="Enregistré" data-error="Valeur invalide">' . dol_escape_htmltag($amountNum) . '</span> ' . dol_escape_htmltag($conf->currency);
    }

    return $hasAmount ? price((float) $object->opp_amount, 0, $langs, 1, -1, -1, $conf->currency) : '';
}

/**
 * Render the merged "Opportunité" cell: status + probability (both inline-editable) + amount.
 *
 * Reuses reedcrm_field_opp_status, reedcrm_field_opp_percent and reedcrm_field_opp_amount so inline
 * editing keeps working. All values come from standard project fields on $object.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_opportunity_details(array $parameters, CommonObject $object): string
{
    $statusHtml  = reedcrm_field_opp_status($parameters, $object);
    $percentHtml = reedcrm_field_opp_percent($parameters, $object);
    $amountHtml  = reedcrm_field_opp_amount($object);

    $out  = '<div class="reedcrm-opp-cell">';
    $out .= '<div class="reedcrm-opp-cell-row">' . $statusHtml . '</div>';
    $out .= '<div class="reedcrm-opp-cell-row">' . $percentHtml . '</div>';
    if ($amountHtml !== '') {
        $out .= '<div class="reedcrm-opp-cell-row reedcrm-opp-cell-amount"><i class="fas fa-coins"></i> ' . $amountHtml . '</div>';
    }
    $out .= '</div>';

    return $out;
}

/**
 * Render the merged dates field (start + end) for the project list.
 *
 * @param  array        $parameters Hook parameters (key, context, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_date_details(array $parameters, CommonObject $object): string
{
    global $db, $langs, $user;

    // Date columns hold the raw SQL value on the fetched row; convert with jdate()
    $row   = !empty($parameters['obj']) ? $parameters['obj'] : $object;
    $start = !empty($row->dateo) ? $db->jdate($row->dateo) : 0;
    $end   = !empty($row->datee) ? $db->jdate($row->datee) : 0;

    $canEdit = $user->hasRight('projet', 'creer');
    $id      = (int) $object->id;
    $element = $object->element ?? 'project';
    $table   = $object->table_element ?? 'projet';

    // Same datepicker editor markup as the generic saturne list loop (flatpickr + calendar button)
    $calBtn = '<button class="contenteditable-cal-btn" type="button" title="Ouvrir le calendrier" aria-label="Ouvrir le calendrier"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg></button>';

    // Inline-editable datepicker when the user can write (even when empty), otherwise plain date
    $field = function (string $key, int $ts, string $icon, string $labelKey) use ($canEdit, $id, $element, $table, $calBtn, $langs) {
        $label    = dol_escape_htmltag($langs->trans($labelKey));
        $text     = !empty($ts) ? dol_print_date($ts, 'day') : '';
        $iconHtml = '<i class="far ' . $icon . '" title="' . $label . '"></i> ';
        if ($canEdit) {
            return '<div class="reedcrm-dates-row">' . $iconHtml
                . '<div class="contenteditable-wrap"><div class="contenteditable reedcrm-ce-inline" contenteditable="true" role="textbox" aria-label="' . $label . '" data-field="' . $key . '" data-id="' . $id . '" data-element="' . dol_escape_htmltag($element) . '" data-table="' . dol_escape_htmltag($table) . '" data-type="datepicker" data-success="Enregistré" data-error="Format invalide">' . $text . '</div>' . $calBtn . '</div></div>';
        }
        if ($text === '') {
            return '';
        }
        return '<div class="reedcrm-dates-row">' . $iconHtml . $text . '</div>';
    };

    $startHtml = $field('dateo', $start, 'fa-calendar-plus', 'DateStart');
    $endHtml   = $field('datee', $end, 'fa-calendar-check', 'DateEnd');

    if ($startHtml === '' && $endHtml === '') {
        return '';
    }

    return '<div class="reedcrm-dates-cell">' . $startHtml . $endHtml . '</div>';
}

/**
 * Ids of the objects shown on the current page of a saturne list.
 *
 * The loop renders the rows one by one: a column reading data stored elsewhere loads it for the
 * whole page on the first row instead. The page is read back from the list query ($sqlForList,
 * exposed by the saturne list TPL) with the sort and the pagination of the list.
 *
 * @return int[] Ids of the objects of the page, empty outside a saturne list
 */
function reedcrm_load_list_page_ids(): array
{
    global $db, $limit, $offset, $sortfield, $sortorder, $sqlForList;

    if (empty($sqlForList)) {
        return [];
    }

    $sql   = 'SELECT listpage.rowid FROM (' . $sqlForList;
    $sql  .= $db->order($sortfield, $sortorder);
    $sql  .= (!empty($limit) ? $db->plimit($limit + 1, $offset) : '');
    $sql  .= ') AS listpage';
    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }

    $objectIds = [];
    while ($obj = $db->fetch_object($resql)) {
        $objectIds[] = (int) $obj->rowid;
    }
    $db->free($resql);

    return $objectIds;
}

/**
 * Load, for a whole page of listed objects, the categories carried by each of them.
 *
 * The categories live in llx_categorie_<element>, so rendering them row by row would cost one
 * query per line. Every tag of the page is loaded in a single query instead.
 *
 * @param  CommonObject $object The listed object (gives the element, hence the link table)
 * @return array                Categories (id, label, color) indexed by object id
 */
function reedcrm_load_list_categories(CommonObject $object): array
{
    global $db;

    $element   = $object->element;
    $linkTable = MAIN_DB_PREFIX . 'categorie_' . $element;
    $linkField = 'fk_' . $element;

    $objectIds = reedcrm_load_list_page_ids();
    if (empty($objectIds)) {
        return [];
    }

    $sql   = 'SELECT link.' . $linkField . ' AS fk_object, categorie.rowid, categorie.label, categorie.color';
    $sql  .= ' FROM ' . $linkTable . ' AS link';
    $sql  .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'categorie AS categorie ON categorie.rowid = link.fk_categorie';
    $sql  .= ' WHERE link.' . $linkField . ' IN (' . implode(',', $objectIds) . ')';
    $sql  .= ' AND categorie.entity IN (' . getEntity('category') . ')';
    $sql  .= ' ORDER BY categorie.label ASC';
    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }

    $categories = [];
    while ($obj = $db->fetch_object($resql)) {
        $categories[(int) $obj->fk_object][] = ['id' => (int) $obj->rowid, 'label' => $obj->label, 'color' => $obj->color];
    }
    $db->free($resql);

    return $categories;
}

/**
 * Render the tags/categories cell, like the ticket list does.
 *
 * The column is virtual : a project carries its tags in llx_categorie_project, not in its own
 * table, so it is declared in $excludeFields and filled here. Each tag links back to the list
 * with the category added to the tag filter of the list header.
 *
 * @param  array        $parameters Hook parameters (key, context, obj, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_categories(array $parameters, CommonObject $object): string
{
    global $conf, $param;

    $objectId = (int) (!empty($object->id) ? $object->id : ($parameters['obj']->rowid ?? 0));
    if ($objectId <= 0) {
        return '';
    }

    $element = $object->element;
    if (!isset($conf->cache['reedcrmListCategories'][$element])) {
        $conf->cache['reedcrmListCategories'][$element] = reedcrm_load_list_categories($object);
    }

    $categories = $conf->cache['reedcrmListCategories'][$element][$objectId] ?? [];
    if (empty($categories)) {
        return '';
    }

    $listUrl = $_SERVER['PHP_SELF'] . '?' . ltrim($param ?? '', '&');

    $out = '';
    foreach ($categories as $category) {
        $out .= reedcrm_render_category_pill($category, $listUrl . '&search_categories_filter[]=' . $category['id'], (string) $category['label']);
    }

    return $out;
}

/**
 * Render a tag of a list as the core does : colored pill, text forced to keep a readable contrast.
 *
 * @param  array{id: int, label: string|null, color: string|null} $category Tag
 * @param  string                                                 $url      Link of the tag
 * @param  string                                                 $title    Tooltip of the tag
 * @return string                                                           HTML output
 */
function reedcrm_render_category_pill(array $category, string $url, string $title): string
{
    $color     = ltrim((string) $category['color'], '#');
    $color     = preg_match('/^[0-9a-f]{6}$/i', $color) ? $color : 'bbbbbb';
    $textColor = colorIsLight($color) == 1 ? 'categtextblack' : 'categtextwhite';

    $out  = '<span class="noborderoncategories" style="background: #' . $color . ';">';
    $out .= '<a class="' . $textColor . '" href="' . dol_escape_htmltag($url) . '" title="' . dol_escape_htmltag($title) . '">';
    $out .= '<span class="fas fa-tag paddingright"></span>' . dol_escape_htmltag((string) $category['label']);
    $out .= '</a></span>';

    return $out;
}

/**
 * Label of a call list without the prefix of the default lists: "Liste d'appel — Jean Dupont" gives
 * "Jean Dupont". The headset of the pill already says it is a call list. The prefix depends on the
 * language the list was created in (DefaultCallListLabel), both are removed.
 *
 * @param  string $label Label of the call list
 * @return string        Label without the prefix
 */
function reedcrm_call_list_short_label(string $label): string
{
    global $langs;

    foreach (array_unique([$langs->transnoentitiesnoconv('CallList'), 'Call list', "Liste d'appel"]) as $prefix) {
        if (preg_match('/^' . preg_quote($prefix, '/') . '\s*[—–-]\s*(.+)$/u', $label, $matches)) {
            return $matches[1];
        }
    }

    return $label;
}

/**
 * Load, for a whole page of listed opportunities, the call lists each of them is on.
 *
 * One query for the page instead of one per row, like the tags.
 *
 * @return array Call lists by project id: [projectId => [['id', 'line_id', 'label', 'title', 'status'], ...]]
 */
function reedcrm_load_list_call_lists(): array
{
    return reedcrm_fetch_element_call_lists('project', reedcrm_load_list_page_ids());
}

/**
 * Call lists some elements are on: a page of the opportunity list, or the object of a card.
 *
 * Only the lists the user may see are kept (all of them, their subordinates' ones or their own, by right).
 *
 * @param  string $elementType Type of the elements on the call list lines (project, propal, facture, societe)
 * @param  int[]  $elementIds  IDs of the elements
 * @return array               Call lists by element id: [elementId => [['id', 'line_id', 'label', 'title', 'status'], ...]]
 */
function reedcrm_fetch_element_call_lists(string $elementType, array $elementIds): array
{
    global $db, $user;

    dol_include_once('/reedcrm/class/calllist.class.php');
    dol_include_once('/reedcrm/class/calllistline.class.php');
    dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

    $elementIds = array_filter(array_map('intval', $elementIds));
    if (empty($elementType) || empty($elementIds)) {
        return [];
    }

    $sql   = 'SELECT line.rowid AS line_id, line.element_id, cl.rowid, cl.label, cl.status, cl.fk_user_assign';
    $sql  .= ' FROM ' . MAIN_DB_PREFIX . 'reedcrm_call_list_line AS line';
    $sql  .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_call_list AS cl ON cl.rowid = line.fk_call_list';
    $sql  .= " WHERE line.element_type = '" . $db->escape($elementType) . "'";
    $sql  .= ' AND line.element_id IN (' . implode(',', $elementIds) . ')';
    // An unlinked line stays in the table with the deleted status
    $sql  .= ' AND line.status != ' . CallListLine::STATUS_DELETED;
    $sql  .= ' AND cl.entity IN (' . getEntity('call_list') . ')';
    $sql  .= ' ORDER BY cl.position ASC, cl.label ASC, line.rowid ASC';
    $resql = $db->query($sql);
    if (!$resql) {
        return [];
    }

    $callList  = new CallList($db);
    $callLists = [];
    while ($obj = $db->fetch_object($resql)) {
        $callList->fk_user_assign = (int) $obj->fk_user_assign;
        // Once per list: an element may have been put twice on the same list, its first line is kept
        if (isset($callLists[(int) $obj->element_id][(int) $obj->rowid]) || !reedcrm_call_list_user_can_read($user, $callList)) {
            continue;
        }
        $callLists[(int) $obj->element_id][(int) $obj->rowid] = ['id' => (int) $obj->rowid, 'line_id' => (int) $obj->line_id, 'label' => reedcrm_call_list_short_label($obj->label), 'title' => $obj->label, 'status' => (int) $obj->status];
    }
    $db->free($resql);

    return array_map('array_values', $callLists);
}

/**
 * Call lists where a third party still is to be called about one of its projects, proposals or invoices.
 *
 * The lines already called and the archived lists are left out: nobody is about to call it through them. Only the
 * lists the user may see are kept, as in reedcrm_fetch_element_call_lists().
 *
 * @param  int   $socId ID of the third party
 * @return array        Call lists by id, in their order: [callListId => ['label', 'title', 'refs' => string[]]]
 */
function reedcrm_fetch_thirdparty_document_call_lists(int $socId): array
{
    global $db, $user;

    dol_include_once('/reedcrm/class/calllist.class.php');
    dol_include_once('/reedcrm/class/calllistline.class.php');
    dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

    if ($socId <= 0) {
        return [];
    }

    $queries = [];
    foreach (reedcrm_call_list_get_line_sources() as $elementType => $source) {
        if ($elementType === 'societe') {
            continue;
        }
        $sql  = 'SELECT cl.rowid, cl.label, cl.position, cl.fk_user_assign, o.' . $source['ref'] . ' AS ref';
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $source['table'] . ' AS o';
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "reedcrm_call_list_line AS line ON line.element_id = o.rowid AND line.element_type = '" . $db->escape($elementType) . "'";
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'reedcrm_call_list AS cl ON cl.rowid = line.fk_call_list';
        $sql .= ' WHERE o.' . $source['fk_soc'] . ' = ' . $socId;
        $sql .= ' AND line.status NOT IN (' . CallListLine::STATUS_DELETED . ', ' . CallListLine::STATUS_CALLED . ')';
        $sql .= ' AND cl.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')';
        $sql .= ' AND cl.entity IN (' . getEntity('call_list') . ')';

        $queries[] = $sql;
    }
    if (empty($queries)) {
        return [];
    }

    $resql = $db->query(implode(' UNION ', $queries) . ' ORDER BY position ASC, label ASC, ref ASC');
    if (!$resql) {
        return [];
    }

    $callList  = new CallList($db);
    $callLists = [];
    while ($obj = $db->fetch_object($resql)) {
        $callList->fk_user_assign = (int) $obj->fk_user_assign;
        if (!reedcrm_call_list_user_can_read($user, $callList)) {
            continue;
        }
        $callLists[(int) $obj->rowid]['label']  = reedcrm_call_list_short_label($obj->label);
        $callLists[(int) $obj->rowid]['title']  = $obj->label;
        $callLists[(int) $obj->rowid]['refs'][] = $obj->ref;
    }
    $db->free($resql);

    return $callLists;
}

/**
 * Settings of the call lists column, printed once on the page and read by call_lists_column.js.
 *
 * The lists an opportunity can be added to are the draft and active ones the user may see, like
 * the widget of the cards. The phone labels are those the widget prompt reads.
 *
 * @return string HTML output
 */
function reedcrm_call_lists_column_settings(): string
{
    global $db, $langs, $user;

    $callList  = new CallList($db);
    $available = $callList->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, ['customsql' => 't.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')']);

    $lists = [];
    if (is_array($available)) {
        foreach ($available as $availableList) {
            if ($availableList instanceof CallList && reedcrm_call_list_user_can_read($user, $availableList)) {
                $lists[] = ['id' => (int) $availableList->id, 'label' => reedcrm_call_list_short_label($availableList->label), 'title' => $availableList->label];
            }
        }
    }

    $out  = '<div id="reedcrm-call-lists-settings" class="hidden"';
    $out .= ' data-lists="' . dol_escape_htmltag(json_encode($lists)) . '"';
    $out .= ' data-add-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/add_to_call_list.php', 1)) . '"';
    $out .= ' data-unlink-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/unlink_call_list_line.php', 1)) . '"';
    $out .= ' data-card-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/view/call_list_card.php', 1)) . '"';
    $out .= ' data-can-unlink="' . ($user->hasRight('reedcrm', 'call_list', 'delete') ? 1 : 0) . '"';
    $out .= ' data-title-label="' . dol_escape_htmltag($langs->trans('CallLists')) . '"';
    $out .= ' data-empty-label="' . dol_escape_htmltag($langs->trans('NoActiveCallList')) . '"';
    $out .= ' data-unlink-forbidden-label="' . dol_escape_htmltag($langs->trans('NotEnoughPermissions')) . '"';
    $out .= ' data-enter-phone-label="' . dol_escape_htmltag($langs->trans('CallListEnterPhonePlaceholder')) . '"';
    $out .= ' data-enter-phone-generic-label="' . dol_escape_htmltag($langs->trans('CallListEnterPhoneGenericPlaceholder')) . '"';
    $out .= ' data-phone-required-label="' . dol_escape_htmltag($langs->trans('CallListPhoneRequired')) . '"';
    $out .= ' data-phone-invalid-label="' . dol_escape_htmltag($langs->trans('CallListInvalidPhone')) . '"';
    $out .= ' data-save-label="' . dol_escape_htmltag($langs->trans('CallListSaveAndAdd')) . '"';
    $out .= ' data-cancel-label="' . dol_escape_htmltag($langs->trans('Cancel')) . '"></div>';

    return $out;
}

/**
 * Render the call lists cell of the opportunity list: one pill per list, linking to its card, and
 * the pen opening the checklist that adds the opportunity to a list or takes it off one.
 *
 * @param  array        $parameters Hook parameters (key, context, obj, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_call_lists(array $parameters, CommonObject $object): string
{
    global $conf, $langs, $user;

    $objectId = (int) (!empty($object->id) ? $object->id : ($parameters['obj']->rowid ?? 0));
    if ($objectId <= 0) {
        return '';
    }

    if (!isset($conf->cache['reedcrmListCallLists'])) {
        $conf->cache['reedcrmListCallLists'] = reedcrm_load_list_call_lists();
    }

    $out = '';
    $canWrite = $user->hasRight('reedcrm', 'call_list', 'write');
    if ($canWrite && empty($conf->cache['reedcrmListCallListsSettings'])) {
        $conf->cache['reedcrmListCallListsSettings'] = 1;
        $out .= reedcrm_call_lists_column_settings();
    }

    $cardUrl = dol_buildpath('/reedcrm/view/call_list_card.php', 1);

    $out .= '<div class="reedcrm-call-lists-cell" data-element-type="project" data-element-id="' . $objectId . '">';
    $out .= '<span class="reedcrm-call-lists-pills">';
    foreach ($conf->cache['reedcrmListCallLists'][$objectId] ?? [] as $callList) {
        $archived = !in_array($callList['status'], [CallList::STATUS_DRAFT, CallList::STATUS_ACTIVE]);
        $out .= '<a class="reedcrm-call-list-pill' . ($archived ? ' reedcrm-call-list-pill-archived' : '') . '" href="' . dol_escape_htmltag($cardUrl . '?id=' . $callList['id']) . '"';
        $out .= ' data-call-list-id="' . $callList['id'] . '" data-line-id="' . $callList['line_id'] . '" title="' . dol_escape_htmltag($callList['title']) . '">';
        $out .= '<span class="fas fa-headset"></span>' . dol_escape_htmltag($callList['label']) . '</a>';
    }
    $out .= '</span>';
    if ($canWrite) {
        $out .= '<button type="button" class="reedcrm-call-lists-edit" title="' . dol_escape_htmltag($langs->trans('AddToCallList')) . '"><span class="fas fa-pen"></span></button>';
    }
    $out .= '</div>';

    return $out;
}

/**
 * Columns of the thirdparty selected with the rows of the opportunity list.
 *
 * getNomUrl() and its tooltip read these properties: the thirdparty of each row is rebuilt from
 * them, as the native project list does, instead of being fetched line by line. Each column is
 * selected as reedcrm_soc_<property>.
 *
 * @return array<string,string> Columns of llx_societe indexed by property of Societe
 */
function reedcrm_thirdparty_list_columns(): array
{
    return [
        'name'             => 'nom',
        'name_alias'       => 'name_alias',
        'client'           => 'client',
        'fournisseur'      => 'fournisseur',
        'code_client'      => 'code_client',
        'code_fournisseur' => 'code_fournisseur',
        'email'            => 'email',
        'phone'            => 'phone',
        'address'          => 'address',
        'zip'              => 'zip',
        'town'             => 'town',
        'status'           => 'status',
    ];
}

/**
 * Sort key of the thirdparty column of the opportunity list: the name of the thirdparty.
 *
 * Many opportunities have no thirdparty (quick creation, PWA): they come last whatever the order,
 * rather than filling the first pages of an ascending sort. A flag ahead of the name does it, the
 * database putting the empty values first in an ascending order.
 *
 * @param  string $alias     Alias of the joined thirdparty table
 * @param  string $sortOrder Order of the list (asc or desc, first one of several)
 * @return string            SQL expression
 */
function reedcrm_thirdparty_list_sort_sql(string $alias, string $sortOrder): string
{
    $isDescending = strtolower(trim(explode(',', $sortOrder)[0])) === 'desc';

    return "CONCAT(IF(" . $alias . ".nom IS NULL, '" . ($isDescending ? '0' : '1') . "', '" . ($isDescending ? '1' : '0') . "'), COALESCE(" . $alias . ".nom, ''))";
}

/**
 * Extrafields of the project shown in the contact details cell of the opportunity list.
 *
 * Only those defined on the instance are kept: one deleted by an administrator would end the
 * query of the list in an SQL error.
 *
 * @param  array    $extrafieldLabels Labels of the extrafields of the project, indexed by name
 * @return string[]                   Names of the extrafields, last name and first name first
 */
function reedcrm_contact_list_extrafields(array $extrafieldLabels): array
{
    return array_values(array_intersect(['reedcrm_lastname', 'reedcrm_firstname', 'reedcrm_email', 'projectphone', 'reedcrm_website'], array_keys($extrafieldLabels)));
}

/**
 * Sort key of the contact details column of the opportunity list: the name of the contact, last name then first name.
 *
 * The projects without a contact name come last whatever the order, as in the thirdparty column.
 *
 * @param  string   $alias           Alias of the joined table of the project extrafields
 * @param  string[] $extrafieldNames Extrafields of the cell (reedcrm_contact_list_extrafields)
 * @param  string   $sortOrder       Order of the list (asc or desc, first one of several)
 * @return string                    SQL expression
 */
function reedcrm_contact_list_sort_sql(string $alias, array $extrafieldNames, string $sortOrder): string
{
    $nameColumns = [];
    foreach (array_intersect(['reedcrm_lastname', 'reedcrm_firstname'], $extrafieldNames) as $extrafieldName) {
        $nameColumns[] = $alias . '.' . $extrafieldName;
    }
    if (empty($nameColumns)) {
        return "''";
    }

    $isDescending = strtolower(trim(explode(',', $sortOrder)[0])) === 'desc';
    $name         = "TRIM(CONCAT_WS(' ', " . implode(', ', $nameColumns) . "))";

    return "CONCAT(CASE WHEN " . $name . " = '' THEN '" . ($isDescending ? '0' : '1') . "' ELSE '" . ($isDescending ? '1' : '0') . "' END, " . $name . ")";
}

/**
 * Filter of the contact details column of the opportunity list: each word typed is looked for in the
 * name, the email, the phone or the website of the contact.
 *
 * In a subquery: the list counts its records without the join of the extrafields, a condition on
 * that join would end the count in an SQL error.
 *
 * @param  DoliDB   $db              Database handler
 * @param  string   $alias           Alias of the project table
 * @param  string[] $extrafieldNames Extrafields of the cell (reedcrm_contact_list_extrafields)
 * @param  string   $search          Text typed in the filter
 * @return string                    SQL condition, starting with AND, empty when there is nothing to filter
 */
function reedcrm_contact_list_search_sql(DoliDB $db, string $alias, array $extrafieldNames, string $search): string
{
    if (empty($extrafieldNames) || trim($search) === '') {
        return '';
    }

    $columns = [];
    foreach ($extrafieldNames as $extrafieldName) {
        $columns[] = 'reedcrm_contact.' . $extrafieldName;
    }

    return ' AND EXISTS (SELECT 1 FROM ' . $db->prefix() . 'projet_extrafields AS reedcrm_contact WHERE reedcrm_contact.fk_object = ' . $alias . '.rowid' . natural_search($columns, $search) . ')';
}

/**
 * Render the thirdparty cell of the opportunity list: the link to the thirdparty card.
 *
 * @param  array        $parameters Hook parameters (key, context, obj, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_thirdparty(array $parameters, CommonObject $object): string
{
    global $db;

    // Never an empty string: the list would fall back on its generic rendering, which prints the sort key
    $row          = $parameters['obj'] ?? null;
    $thirdpartyId = (int) ($row->fk_soc ?? 0);
    if ($thirdpartyId <= 0 || !isset($row->reedcrm_soc_name)) {
        return '<span></span>';
    }

    require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

    $thirdparty     = new Societe($db);
    $thirdparty->id = $thirdpartyId;
    foreach (array_keys(reedcrm_thirdparty_list_columns()) as $property) {
        $thirdparty->$property = $row->{'reedcrm_soc_' . $property};
    }

    return '<div class="tdoverflowmax200">' . $thirdparty->getNomUrl(1) . '</div>';
}

/**
 * Render the lifecycle cell: the timeline of the project card, in its compact form.
 *
 * The timeline is built from the documents the project carries: they are read for the projects of
 * the whole page on the first row. The column is sorted on the current step by the printFieldListSelect
 * hook, and filtered on the milestones reached by the printFieldListSearch hook.
 *
 * @param  array        $parameters Hook parameters (key, context, obj, ...)
 * @param  CommonObject $object     The object
 * @return string                   HTML output
 */
function reedcrm_field_lifecycle(array $parameters, CommonObject $object): string
{
    global $conf;

    require_once __DIR__ . '/reedcrm_lifecycle.lib.php';

    if (!isset($conf->cache['reedcrmListLifecycle'])) {
        $conf->cache['reedcrmListLifecycle'] = reedcrm_lifecycle_fetch_projects(reedcrm_load_list_page_ids());
    }

    $project          = $conf->cache['reedcrmListLifecycle'][(int) $object->id] ?? [];
    $lifecycleSteps   = !empty($project) ? reedcrm_lifecycle_mark_current(reedcrm_build_project_lifecycle_steps($project)) : [];
    $lifecycleElement = $object->element;
    $lifecycleCompact = true;

    // Never an empty string: the list would fall back on its generic rendering of a field that does not exist
    ob_start();
    print '<div class="reedcrm-lifecycle-cell">';
    require __DIR__ . '/../core/tpl/reedcrm_lifecycle_timeline.tpl.php';
    print '</div>';

    return ob_get_clean();
}

/**
 * Last call cell of the list of the call lists: who was called, then when.
 *
 * @param  array        $parameters Hook parameters (key, context, obj, ...)
 * @param  CommonObject $object     The call list
 * @return string                   HTML output
 */
function reedcrm_field_call_list_last_call(array $parameters, CommonObject $object): string
{
    global $db;

    require_once __DIR__ . '/reedcrm_call_list.lib.php';

    // Never an empty string: the list would fall back on its generic rendering, which prints the sort key
    $lastCall = reedcrm_call_list_get_last_call_details($db, (string) ($parameters['obj']->last_call ?? ''));
    if (empty($lastCall)) {
        return '<span></span>';
    }

    $out = '';
    if ($lastCall['name'] !== '') {
        $name = dol_escape_htmltag($lastCall['name']);
        $out .= '<div class="tdoverflowmax300">';
        $out .= $lastCall['url'] !== '' ? '<a class="classfortooltip bold" href="' . dol_escape_htmltag($lastCall['url']) . '" title="' . dol_escape_htmltag($lastCall['label']) . '">' . $name . '</a>' : '<span class="bold">' . $name . '</span>';
        $out .= $lastCall['company'] !== '' ? ' <span class="opacitymedium">' . dol_escape_htmltag($lastCall['company']) . '</span>' : '';
        $out .= '</div>';
    }
    $out .= '<div class="small nowraponall">' . dol_print_date($lastCall['date'], 'dayhour', 'tzuserrel') . '</div>';

    return $out;
}
