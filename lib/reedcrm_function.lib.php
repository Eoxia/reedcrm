<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
* \file    lib/reedcrm_function.lib.php
* \ingroup reedcrm
* \brief   Library files with common functions for ReedCRM
*/

// For saturne_asset_full_url(): the hooks also print their assets on core pages, where the Saturne bootstrap does not run
dol_include_once('/saturne/lib/asset.lib.php');

/**
 * Phone number to show on a screen, grouped to be read at a glance: by pairs for a French number
 * (06 12 34 56 78, +33 6 12 34 56 78), unchanged otherwise. The links (tel:) and
 * the values edited in place keep the number as typed.
 *
 * @param  string $phone Phone number as typed
 * @return string        Phone number to show
 */
function reedcrm_format_phone(string $phone): string
{
    $digits = preg_replace('/[^0-9+]/', '', $phone);
    if (preg_match('/^0[1-9][0-9]{8}$/', $digits)) {
        return trim(chunk_split($digits, 2, ' '));
    }
    if (preg_match('/^\+33([1-9])([0-9]{8})$/', $digits, $matches)) {
        return '+33 ' . $matches[1] . ' ' . trim(chunk_split($matches[2], 2, ' '));
    }

    return $phone;
}

/**
 * Set notation object contact
 *
 * @param  CommonObject $object Object
 * @return int                  -1 = error, O = did nothing, 1 = OK
 * @throws Exception
 */
function set_notation_object_contact(CommonObject $object): int
{
    $notationObjectContacts = get_notation_object_contacts($object);
    $notationObjectContact  = array_shift($notationObjectContacts);
    $object->fetch_optionals();
    $percentage = is_array($notationObjectContact) && isset($notationObjectContact['percentage']) ? $notationObjectContact['percentage'] : 0;
    $object->array_options['options_notation_' . $object->element . '_contact'] = ($percentage ?: 0) . ' %';
    return $object->updateExtraField('notation_' . $object->element . '_contact');
}

/**
 * Get notation object contacts
 *
 * @param  CommonObject $object                 Object
 * @param  string       $haveRole               Object contacts presence role
 * @return array        $notationObjectContacts Multidimensional associative array
 * @throws Exception
 */
function get_notation_object_contacts(CommonObject $object, string $haveRole = ''): array
{
    require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
    dol_include_once('/saturne/lib/object.lib.php');

    $notationObjectContacts = [];
    $contacts               = saturne_fetch_all_object_type('Contact', '', '', 0, 0, ['customsql' => 't.fk_soc = ' . ($object->element == 'societe' ? $object->id : ($object->fk_soc > 0 ? $object->fk_soc : $object->socid))]);
    if (is_array($contacts) && !empty($contacts)) {
        foreach ($contacts as $contact) {
            $contact->fetchRoles();
            $notationObjectContacts[$contact->id]['lastname']     = dol_strlen($contact->lastname) > 0 ? 5 : 0;
            $notationObjectContacts[$contact->id]['firstname']    = dol_strlen($contact->firstname) > 0 ? 5 : 0;
            $notationObjectContacts[$contact->id]['phone']        = dol_strlen($contact->phone) > 0 ? 5 : 0;
            $notationObjectContacts[$contact->id]['phone_mobile'] = dol_strlen($contact->phone_mobile) > 0 ? 5 : 0;
            $notationObjectContacts[$contact->id]['email']        = dol_strlen($contact->email) > 0 ? 40 : 0;

            $checkRolesArray  = in_array('facture', array_column($contact->roles, 'element'));
            $checkRolesArray += in_array('external', array_column($contact->roles, 'source'));
            $checkRolesArray += in_array('BILLING', array_column($contact->roles, 'code'));
            $notationObjectContacts[$contact->id]['role'] = $checkRolesArray == 3 ? 40 : 0;

            $percentage = 0;
            foreach ($notationObjectContacts[$contact->id] as $notationObjectContactsField) {
                $percentage += $notationObjectContactsField;
            }

            $notationObjectContacts[$contact->id]['percentage'] = price2num($percentage, 'MT', 1);
            if ($haveRole == 'facture_external_BILLINGS' && $checkRolesArray != 3) {
                unset($notationObjectContacts[$contact->id]);
            }
        }
        uasort($notationObjectContacts, 'compareByPercentage');
    }
    return $notationObjectContacts;
}

/**
 * The function compares two elements using the value of the 'percentage' key
 * It is designed to be used with sort functions such as usort() or uasort()
 *
 * @param  array $first  First element
 * @param  array $second Second element
 *
 * @return int           Returns an integer indicating the comparison relationship between the two elements
 */
function compareByPercentage(array $first, array $second): int
{
    if ($first['percentage'] === $second['percentage']) {
        return 0;
    }
    return ($first['percentage'] > $second['percentage']) ? -1 : 1;
}

/**
 * Load dictionary from database
 *
 * @param  string    $tableName SQL table name
 * @param  string    $moreWhere More SQl filter
 * @return int|array            0 < if KO, array of records if OK
 */
function reedcrm_fetch_dictionary(string $tableName, string $moreWhere = '')
{
    global $db;

    $sql  = 'SELECT *';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . $tableName . ' as t';
    $sql .= ' WHERE 1 = 1';
    if ($moreWhere) {
        $sql .= $moreWhere;
    }

    $resql = $db->query($sql);
    if ($resql) {
        $num     = $db->num_rows($resql);
        $i       = 0;
        $records = [];
        while ($i < $num) {
            $obj = $db->fetch_object($resql);

            $records[$obj->rowid] = $obj;

            $i++;
        }

        $db->free($resql);

        return $records;
    } else {
        return -1;
    }
}

/**
 * Build the Translate object a text saved in database has to be written with.
 *
 * A cron job and a webhook both run without any Accept-Language header: with
 * MAIN_LANG_DEFAULT left on 'auto', Dolibarr falls back to en_US and the label written on
 * the record ends up in English on a French instance. The user the record belongs to carries
 * the language it has to be written in, the language of the entity takes over when the user
 * has none of their own.
 *
 * @param  int      $userId    Row ID of the user the text is written for, 0 when there is none
 * @param  string[] $langFiles Lang files to load on the returned object
 * @return Translate           Translate object set on the resolved language
 */
function reedcrm_get_output_langs(int $userId = 0, array $langFiles = ['reedcrm@reedcrm']): Translate
{
    global $conf, $db, $langs;

    $langCode = '';

    if ($userId > 0) {
        $resql = $db->query('SELECT lang FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid = ' . $userId);
        if ($resql) {
            $obj = $db->fetch_object($resql);
            if ($obj && !empty($obj->lang)) {
                $langCode = $obj->lang;
            }
            $db->free($resql);
        }
    }

    if (empty($langCode) || $langCode == 'auto') {
        $langCode = getDolGlobalString('MAIN_LANG_DEFAULT');
    }

    // Nothing sets the language: keep the one of the running request rather than force a locale
    if (empty($langCode) || $langCode == 'auto') {
        $langCode = $langs->getDefaultLang();
    }

    // A cron job asks once per row: the lang files are read once per language
    static $cache = [];
    $cacheKey     = $langCode . '|' . implode(',', $langFiles);
    if (!isset($cache[$cacheKey])) {
        $outputLangs = new Translate('', $conf);
        $outputLangs->setDefaultLang($langCode);
        $outputLangs->loadLangs($langFiles);
        $cache[$cacheKey] = $outputLangs;
    }

    return $cache[$cacheKey];
}

/**
 * Archive an imported CSV file in the history directory structure
 *
 * @param string $sourceFile Full path to the source CSV file
 * @param string $tagLabel Category label (for reference, not used in folder name anymore)
 * @param string $historyBaseDir Base directory for import history (e.g., DOL_DATA_ROOT/reedcrm/{entity}/import/project)
 * @param int $categoryId Category ID (used as folder name)
 * @return void
 */
function reedcrm_archive_import_file(string $sourceFile, string $tagLabel, string $historyBaseDir, int $categoryId): void
{
    if (empty($sourceFile) || !is_readable($sourceFile)) {
        return;
    }

    // Use category ID as folder name
    $tagDir = (string) max(0, $categoryId);
    $finalDir = $historyBaseDir . '/' . $tagDir;
    dol_mkdir($finalDir);

    $finalName = dol_sanitizeFileName(basename($sourceFile));
    if (empty($finalName)) {
        $finalName = 'import_' . dol_print_date(dol_now(), '%Y%m%d%H%M%S') . '.csv';
    }

    $destFile = $finalDir . '/' . $finalName;
    dol_move($sourceFile, $destFile, 1);
    @touch($destFile, dol_now());
}

/**
 * Find the last import of the very same file, whatever its name
 *
 * The archived files are compared by hash, so the imports made before this check are found too.
 *
 * @param  string     $sourceFile     Full path of the CSV file to check
 * @param  string     $historyBaseDir Base directory of the import history
 * @return array|null                 File information from dol_dir_list(), null when the file was never imported
 */
function reedcrm_find_imported_file(string $sourceFile, string $historyBaseDir): ?array
{
    if (!is_readable($sourceFile) || !is_dir($historyBaseDir)) {
        return null;
    }

    $sourceSize = filesize($sourceFile);
    $sourceHash = hash_file('sha256', $sourceFile);
    foreach (dol_dir_list($historyBaseDir, 'files', 1, '', '', 'date', SORT_DESC) as $fileInfo) {
        // Only the files of the same size are read
        if (is_readable($fileInfo['fullname']) && filesize($fileInfo['fullname']) === $sourceSize && hash_file('sha256', $fileInfo['fullname']) === $sourceHash) {
            return $fileInfo;
        }
    }

    return null;
}

/**
 * Get the ids of the import tags shown in the left menu
 *
 * @return int[] Category ids
 */
function reedcrm_get_import_menu_tag_ids(): array
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', getDolGlobalString('REEDCRM_IMPORT_MENU_TAGS'))))));
}

/**
 * Get the import tags shown in the left menu, sorted by label
 *
 * @return array<int, string> Labels by category id, without the tags deleted since
 */
function reedcrm_get_import_menu_tags(): array
{
    global $db;

    $tagIds = reedcrm_get_import_menu_tag_ids();
    if (empty($tagIds)) {
        return [];
    }

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category = new Categorie($db);
    $tags     = [];

    $sql  = 'SELECT c.rowid, c.label FROM ' . $db->prefix() . 'categorie AS c';
    $sql .= ' WHERE c.rowid IN (' . $db->sanitize(implode(',', $tagIds)) . ')';
    $sql .= ' AND c.type = ' . ((int) $category->MAP_ID[Categorie::TYPE_PROJECT]);
    $sql .= ' AND c.entity IN (' . getEntity('category') . ')';
    $sql .= ' ORDER BY c.label ASC';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $tags[(int) $obj->rowid] = (string) $obj->label;
        }
        $db->free($resql);
    }

    return $tags;
}

/**
 * Show an import tag in the left menu, or hide it
 *
 * @param  int  $categoryId Category id
 * @param  bool $visible    True to show the tag
 * @return int              Negative if KO, positive if OK
 */
function reedcrm_set_import_menu_tag(int $categoryId, bool $visible): int
{
    global $conf, $db;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

    $tagIds = array_diff(reedcrm_get_import_menu_tag_ids(), [$categoryId]);
    if ($visible) {
        $tagIds[] = $categoryId;
    }

    return dolibarr_set_const($db, 'REEDCRM_IMPORT_MENU_TAGS', implode(',', $tagIds), 'chaine', 0, '', $conf->entity);
}

/**
 * Count meaningful CSV lines (excluding header) for history display
 *
 * @param string $filePath Full path to CSV file
 * @return int|null Number of lines or null on error
 */
function reedcrm_count_csv_lines(string $filePath): ?int
{
    if (!is_readable($filePath)) {
        return null;
    }

    $handle = fopen($filePath, 'r');
    if (!$handle) {
        return null;
    }

    $count = 0;
    $isFirstLine = true;
    while (($line = fgetcsv($handle)) !== false) {
        if ($isFirstLine) {
            $isFirstLine = false;
            continue;
        }
        if (count($line) === 1 && trim($line[0]) === '') {
            continue;
        }
        $count++;
    }
    fclose($handle);

    return $count;
}

/**
 * Convert the cells of an imported CSV row to UTF-8, spreadsheets often save CSV files in Windows-1252
 *
 * @param  string[] $row CSV row
 * @return string[]      Same row in UTF-8
 */
function reedcrm_import_csv_row_to_utf8(array $row): array
{
    foreach ($row as $key => $cell) {
        if (is_string($cell) && !utf8_check($cell)) {
            $row[$key] = mb_convert_encoding($cell, 'UTF-8', 'Windows-1252');
        }
    }

    return $row;
}

/**
 * Read the header line of an imported CSV file
 *
 * @param  resource $handle Handle of the CSV file, at its beginning
 * @return array{0: string, 1: string[]} Delimiter, then the column labels
 */
function reedcrm_read_import_csv_header($handle): array
{
    $firstLine = str_replace("\xEF\xBB\xBF", '', (string) fgets($handle));
    $delimiter = (substr_count($firstLine, ';') > substr_count($firstLine, ',')) ? ';' : ',';
    $headers   = reedcrm_import_csv_row_to_utf8(array_map('trim', str_getcsv($firstLine, $delimiter)));

    return [$delimiter, $headers];
}

/**
 * Normalize a CSV header or a user reference so that it matches whatever its case and accents
 *
 * @param  string $value Raw value
 * @return string        Lowercase value without accents nor repeated spaces
 */
function reedcrm_normalize_import_key(string $value): string
{
    return strtolower(trim(preg_replace('/\s+/', ' ', dol_string_unaccent($value))));
}

/**
 * Index the active internal users that can be assigned to an imported opportunity
 *
 * ID, login, email and full name identify a user ('strong' keys). First name alone, last name alone and first
 * name followed by the initial of the last name ('weak' keys) are only used when no strong key matches.
 *
 * @return array{strong: array<string, int[]>, weak: array<string, int[]>} Normalized key => user IDs, several IDs for homonyms
 */
function reedcrm_get_import_users_index(): array
{
    global $db;

    // Superadmins (entity 0) reach every entity, the other users are those of the current entity
    $sql = 'SELECT u.rowid, u.login, u.email, u.firstname, u.lastname FROM ' . MAIN_DB_PREFIX . 'user as u WHERE (u.entity = 0 OR ';
    if (isModEnabled('multicompany') && getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')) {
        $sql .= 'u.rowid IN (SELECT ug.fk_user FROM ' . MAIN_DB_PREFIX . 'usergroup_user as ug WHERE ug.entity IN (' . getEntity('usergroup') . ')))';
    } else {
        $sql .= 'u.entity IN (' . getEntity('user') . '))';
    }
    $sql .= ' AND u.statut = 1 AND (u.fk_soc IS NULL OR u.fk_soc = 0)';

    $usersIndex = ['strong' => [], 'weak' => []];
    $resql      = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $firstname = reedcrm_normalize_import_key((string) $obj->firstname);
            $lastname  = reedcrm_normalize_import_key((string) $obj->lastname);
            $keys      = [
                'strong' => [(string) $obj->rowid, reedcrm_normalize_import_key((string) $obj->login), reedcrm_normalize_import_key((string) $obj->email)],
                'weak'   => [$firstname, $lastname]
            ];
            if ($firstname !== '' && $lastname !== '') {
                array_push($keys['strong'], $firstname . ' ' . $lastname, $lastname . ' ' . $firstname);
                array_push($keys['weak'], $firstname . ' ' . $lastname[0], $firstname . $lastname[0]);
            }
            foreach ($keys as $level => $levelKeys) {
                foreach (array_unique($levelKeys) as $key) {
                    if ($key !== '') {
                        $usersIndex[$level][$key][] = (int) $obj->rowid;
                    }
                }
            }
        }
        $db->free($resql);
    }

    return $usersIndex;
}

/**
 * Resolve the users listed in the assignees cell of an imported CSV row
 *
 * @param  string $cell       Logins, emails or names, separated by a comma, a semicolon, |, /, &, +, "et" or "and"
 * @param  array  $usersIndex Index built by reedcrm_get_import_users_index()
 * @return array{0: int[], 1: string[]} IDs of the users found, then the values matching no user or several users
 */
function reedcrm_resolve_import_users(string $cell, array $usersIndex): array
{
    $userIds    = [];
    $unresolved = [];
    foreach (preg_split('/\s*[|,;\/&+\r\n]\s*|\s+(?:et|and)\s+/i', $cell) as $value) {
        $value = trim($value);
        if ($value === '') {
            continue;
        }

        $key             = reedcrm_normalize_import_key($value);
        $matchingUserIds = $usersIndex['strong'][$key] ?? ($usersIndex['weak'][$key] ?? []);
        if (count($matchingUserIds) == 1) {
            $userIds[] = $matchingUserIds[0];
        } else {
            $unresolved[] = $value;
        }
    }

    return [array_values(array_unique($userIds)), $unresolved];
}

/**
 * Read the date of an imported CSV cell, as a spreadsheet writes it
 *
 * Day first (25/10/2026, 25-10-26, 25.10.2026) or ISO (2026-10-25), then an optional time (14:30, 14h30, 14h).
 * A date without time is set at 9:00, in the timezone of the user importing the file.
 *
 * @param  string $value Raw cell
 * @return int           Timestamp, 0 when the cell holds no valid date
 */
function reedcrm_parse_import_date(string $value): int
{
    $value = trim($value);
    $time  = '(?:[ T]+(\d{1,2})(?:[:hH](\d{2})?)?(?::(\d{2}))?)?';
    if (preg_match('/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4}|\d{2})' . $time . '$/', $value, $matches)) {
        list(, $day, $month, $year) = $matches;
    } elseif (preg_match('/^(\d{4})[\/.-](\d{1,2})[\/.-](\d{1,2})' . $time . '$/', $value, $matches)) {
        list(, $year, $month, $day) = $matches;
    } else {
        return 0;
    }

    $year   = (int) $year < 100 ? 2000 + (int) $year : (int) $year;
    $hour   = (isset($matches[4]) && $matches[4] !== '') ? (int) $matches[4] : 9;
    $minute = (int) ($matches[5] ?? 0);
    $second = (int) ($matches[6] ?? 0);
    if (!checkdate((int) $month, (int) $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
        return 0;
    }

    return (int) dol_mktime($hour, $minute, $second, (int) $month, (int) $day, $year, 'tzuserrel');
}

/**
 * Turn the note of an imported CSV cell into an opportunity probability, ten percent per point
 *
 * @param  string   $value Raw cell, a note from 0 to 10 (2,5 and 2.5 are accepted)
 * @return int|null        Probability from 0 to 100, null when the cell holds no valid note
 */
function reedcrm_parse_import_note(string $value): ?int
{
    $value = str_replace(',', '.', trim($value));
    if (!preg_match('/^\d{1,2}(?:\.\d+)?$/', $value) || (float) $value > 10) {
        return null;
    }

    return (int) round((float) $value * 10);
}

/**
 * Tell whether an imported CSV cell says there is nothing, "Aucune" in an action column for instance
 *
 * @param  string $value Raw cell
 * @return bool          True for an empty cell or a value meaning none or unknown
 */
function reedcrm_is_import_empty_value(string $value): bool
{
    return (bool) preg_match('/^(|-+|\?+|aucun|aucune|rien|non|none|n\/?a|inconnu|inconnue|unknown|nsp|je ne sais pas|ne sais pas|i don\'?t know)$/', reedcrm_normalize_import_key($value));
}

/**
 * Opportunity status matching a probability: the active status of the highest probability not above it,
 * the lowest one when all of them are above it
 *
 * Won and lost close an opportunity, a probability alone never leads to them.
 *
 * @param  int $percent Probability from 0 to 100
 * @return int          Row ID of the status in c_lead_status, 0 when the dictionary has none
 */
function reedcrm_get_opp_status_for_percent(int $percent): int
{
    global $db;

    // Read once per request, an import asks for it on every row
    static $statuses = null;
    if ($statuses === null) {
        $statuses = [];
        $sql      = 'SELECT rowid, percent FROM ' . MAIN_DB_PREFIX . "c_lead_status WHERE active = 1 AND code NOT IN ('WON', 'LOST') ORDER BY percent ASC, position ASC";
        $resql    = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $statuses[] = ['id' => (int) $obj->rowid, 'percent' => (float) $obj->percent];
            }
            $db->free($resql);
        }
    }

    $statusId = $statuses[0]['id'] ?? 0;
    foreach ($statuses as $status) {
        if ($status['percent'] > $percent) {
            break;
        }
        $statusId = $status['id'];
    }

    return $statusId;
}

/**
 * Decision taken on an opportunity, for the probability gauge of the project banner: won or lost, on which day,
 * and why when it was lost
 *
 * @param  Project $project Project, its extrafields fetched
 * @return array{state: string, date: int, reason: string} State open, won or lost, day of the decision (0 when
 *                                                         unknown), reason of a loss ('' when none)
 */
function reedcrm_get_project_opp_decision(Project $project): array
{
    global $db, $langs;

    $decision   = ['state' => 'open', 'date' => 0, 'reason' => ''];
    $statusCode = $project->opp_status > 0 ? (string) getDictionaryValue('c_lead_status', 'code', (int) $project->opp_status) : '';
    if ($statusCode !== 'WON' && $statusCode !== 'LOST') {
        return $decision;
    }
    $decision['state'] = ($statusCode === 'WON' ? 'won' : 'lost');

    // The event the module tags when it closes the opportunity, the closing date of the project otherwise
    $sql  = 'SELECT MAX(a.datep) as datep FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'actioncomm_extrafields as ae ON ae.fk_object = a.id';
    $sql .= ' WHERE a.fk_project = ' . ((int) $project->id) . " AND ae.reedcrm_status_object = 'project_closed'";
    $resql = $db->query($sql);
    if ($resql && ($obj = $db->fetch_object($resql)) && !empty($obj->datep)) {
        $decision['date'] = (int) $db->jdate($obj->datep);
    } elseif (!empty($project->date_close)) {
        $decision['date'] = (int) $project->date_close;
    }

    $reasonId = (int) ($project->array_options['options_opprefusal'] ?? 0);
    if ($decision['state'] === 'lost' && $reasonId > 0) {
        $reasonRef          = (string) getDictionaryValue('c_refusal_reason', 'ref', $reasonId);
        $decision['reason'] = $langs->trans($reasonRef);
        if ($reasonRef === '' || $decision['reason'] === $reasonRef) {
            $decision['reason'] = (string) getDictionaryValue('c_refusal_reason', 'label', $reasonId);
        }
    }

    return $decision;
}

/**
 * Actions editing an existing opportunity in place (Pipeline, banner of the project card, lists of the App), each one
 * checking that the user may edit that project
 *
 * @return string[] Actions of core/tpl/frontend/reedcrm_quickcreation_actions_frontend.tpl.php
 */
function reedcrm_get_project_edit_actions(): array
{
    return [
        'updateopppercent', 'updateopporigin', 'updateoppsalesrep', 'updateopptitle', 'addoppcontact',
        'removeoppcontact', 'updateoppsocid', 'updateoppamount', 'updateoppcontact', 'updateoppdates',
        'getoppcontacts', 'pickoppcontact',
    ];
}

/**
 * Active reasons of a lost opportunity, translated, in the order of the dictionary
 *
 * @return array<int, string> Label of each reason by its row ID in c_refusal_reason
 */
function reedcrm_get_refusal_reasons(): array
{
    global $db, $langs;

    $reasons = [];
    // The dictionary is shared by every entity (entity 0)
    $sql     = 'SELECT rowid, ref, label FROM ' . MAIN_DB_PREFIX . 'c_refusal_reason';
    $sql    .= ' WHERE active = 1 ORDER BY position ASC, rowid ASC';
    $resql   = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $label = $langs->trans($obj->ref);
            $reasons[(int) $obj->rowid] = ($label === $obj->ref ? $obj->label : $label);
        }
        $db->free($resql);
    }

    return $reasons;
}

/**
 * Get (and lazily create) the actioncomm category used to tag automatic call reminders.
 *
 * The reminder events created from the ProCard/EventPro checkbox must NOT reuse the commercial
 * relaunch tag, otherwise they would inflate relaunch counts. They get their own dedicated tag,
 * stored in the REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG constant and created on demand if missing.
 *
 * @param  DoliDB $db   Database handler
 * @param  User   $user User creating the category when it does not exist yet
 * @return int          Category id (> 0), or 0 on failure
 */
function reedcrm_get_call_reminder_category_id(DoliDB $db, User $user): int
{
    global $conf, $langs;

    $categoryID = getDolGlobalInt('REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG');
    if ($categoryID > 0) {
        return $categoryID;
    }

    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

    $category        = new Categorie($db);
    $category->label = $langs->transnoentities('CallReminderCategory');
    $category->type  = 'actioncomm';

    $categoryID = $category->create($user);
    if ($categoryID > 0) {
        dolibarr_set_const($db, 'REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG', $categoryID, 'integer', 0, '', $conf->entity);
        return $categoryID;
    }

    return 0;
}

/**
 * Make a to-do event a call reminder: the category the dashboard and the relaunch widget look for, and a browser
 * notification for each user, REEDCRM_QUICK_CREATION_REMINDER_OFFSET / _UNIT before its date.
 *
 * @param  DoliDB     $db         Database handler
 * @param  User       $user       User setting the reminder
 * @param  ActionComm $actionComm Event, already created
 * @param  int[]      $userIds    Users to notify, none for no notification
 * @param  int        $date       Date to be notified before (timestamp)
 * @return int                    1 if OK, -1 on error
 */
function reedcrm_flag_call_reminder(DoliDB $db, User $user, ActionComm $actionComm, array $userIds, int $date): int
{
    require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncommreminder.class.php';
    require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

    $categoryID = reedcrm_get_call_reminder_category_id($db, $user);
    if ($categoryID > 0) {
        $category = new Categorie($db);
        // The clone of a reminder already carries it
        if ($category->fetch($categoryID) > 0 && $category->containsObject('actioncomm', (int) $actionComm->id) <= 0) {
            $category->add_type($actionComm, 'actioncomm');
        }
    }

    $offsetValue = getDolGlobalInt('REEDCRM_QUICK_CREATION_REMINDER_OFFSET', 30);
    $offsetUnit  = getDolGlobalString('REEDCRM_QUICK_CREATION_REMINDER_UNIT', 'i');

    foreach ($userIds as $userId) {
        $actionCommReminder                = new ActionCommReminder($db);
        $actionCommReminder->dateremind    = dol_time_plus_duree($date, -1 * $offsetValue, $offsetUnit);
        $actionCommReminder->typeremind    = 'browser';
        $actionCommReminder->offsetvalue   = $offsetValue;
        $actionCommReminder->offsetunit    = $offsetUnit;
        $actionCommReminder->fk_actioncomm = (int) $actionComm->id;
        $actionCommReminder->fk_user       = (int) $userId;
        $actionCommReminder->status        = ActionCommReminder::STATUS_TODO;

        if ($actionCommReminder->create($user) <= 0) {
            dol_syslog(__FUNCTION__ . ' ' . $actionCommReminder->error . ' ' . implode(', ', $actionCommReminder->errors), LOG_ERR);
            return -1;
        }
    }

    return 1;
}

/**
 * Create an agenda event about proposals, or added from a ticket. An event only has one linked object: the first
 * proposal is that one, the others are linked to it through the related objects of Dolibarr. So is the ticket, always:
 * the public page of a ticket shows its customer every event having it as linked object.
 *
 * @param  ActionComm $actionComm  Event to create
 * @param  User       $user        User creating it
 * @param  int[]      $proposalIds Ids of the proposals, empty for an event about none
 * @param  int        $ticketId    Ticket the event was added from, 0 for none
 * @return int                     Id of the event (> 0), result of ActionComm::create() on error
 */
function reedcrm_create_relaunch_event(ActionComm $actionComm, User $user, array $proposalIds, int $ticketId = 0): int
{
    $firstProposalId = (int) array_shift($proposalIds);
    if ($firstProposalId > 0) {
        $actionComm->fk_element  = $firstProposalId;
        $actionComm->elementtype = 'propal';
    }

    $result = $actionComm->create($user);
    if ($result > 0) {
        foreach ($proposalIds as $proposalId) {
            $actionComm->add_object_linked('propal', (int) $proposalId, $user);
        }
        if ($ticketId > 0) {
            $actionComm->add_object_linked('ticket', $ticketId, $user);
        }
    }

    return $result;
}

/**
 * Create an automatic call reminder: a future to-do event and its browser notification.
 *
 * Same reminder as the ProCard/EventPro "AddReminder" checkbox: tagged with the dedicated call
 * reminder category so the dashboard lists it in its upcoming reminders, and notified
 * REEDCRM_QUICK_CREATION_REMINDER_OFFSET / _UNIT before its date.
 *
 * @param  DoliDB $db        Database handler
 * @param  User   $user      User creating the reminder
 * @param  string $label     Label of the reminder event
 * @param  int    $date      Date of the reminder (timestamp)
 * @param  int    $userId    User to remind
 * @param  int    $projectId Linked project id (0 = none)
 * @param  int    $socId     Linked thirdparty id (0 = none)
 * @param  int    $contactId Linked contact id (0 = none)
 * @param  string $typeCode  Type of the reminder event, one of reedcrm_get_relaunch_types()
 * @param  int[]  $otherUserIds Other users to remind, assigned to the same event and notified too
 * @param  array{due_date?: int, duration?: int, note?: string, notify?: bool, contact_ids?: int[], proposal_ids?: int[], ticket_id?: int} $options 'due_date':
 *                           deadline of the event (its end date), notified before it rather than before $date;
 *                           'duration': minutes it takes, setting its end date when it has no deadline; 'note':
 *                           private note of the event; 'notify': false to create no browser notification;
 *                           'contact_ids': other contacts linked to the event; 'proposal_ids': proposals to relaunch;
 *                           'ticket_id': ticket the reminder was added from
 * @return int               Id of the reminder event (> 0), or -1 on error
 */
function reedcrm_create_call_reminder(DoliDB $db, User $user, string $label, int $date, int $userId, int $projectId = 0, int $socId = 0, int $contactId = 0, string $typeCode = 'AC_OTH', array $otherUserIds = [], array $options = []): int
{
    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

    $dueDate  = (int) ($options['due_date'] ?? 0);
    $duration = (int) ($options['duration'] ?? 0);

    $db->begin();

    $actionComm               = new ActionComm($db);
    $actionComm->type_code    = $typeCode;
    $actionComm->percentage   = 0; // A reminder is a future "to do"
    $actionComm->datep        = $date;
    if ($dueDate > 0) {
        $actionComm->datef = $dueDate;
    } elseif ($duration > 0) {
        $actionComm->datef = $date + $duration * 60;
    }
    if (!empty($options['note'])) {
        $actionComm->note_private = $options['note'];
    }
    $actionComm->label        = $label;
    $actionComm->fk_project   = $projectId;
    $actionComm->socid        = $socId;
    $actionComm->userownerid  = $userId; // create() assigns the event to its owner
    // A single event for every user to remind: whoever calls back marks it done for all of them
    $remindedUserIds = array_values(array_unique(array_merge([$userId], array_map('intval', $otherUserIds))));
    if (count($remindedUserIds) > 1) {
        foreach ($remindedUserIds as $remindedUserId) {
            $actionComm->userassigned[$remindedUserId] = ['id' => $remindedUserId, 'transparency' => 0];
        }
    }
    if ($contactId > 0) {
        $actionComm->socpeopleassigned = [$contactId => $contactId];
    }
    foreach ($options['contact_ids'] ?? [] as $otherContactId) {
        if ((int) $otherContactId > 0) {
            $actionComm->socpeopleassigned[(int) $otherContactId] = (int) $otherContactId;
        }
    }

    $actionCommID = reedcrm_create_relaunch_event($actionComm, $user, $options['proposal_ids'] ?? [], (int) ($options['ticket_id'] ?? 0));
    if ($actionCommID <= 0) {
        dol_syslog(__FUNCTION__ . ' ' . $actionComm->error . ' ' . implode(', ', $actionComm->errors), LOG_ERR);
        $db->rollback();
        return -1;
    }

    if (reedcrm_flag_call_reminder($db, $user, $actionComm, ($options['notify'] ?? true) ? $remindedUserIds : [], $dueDate > 0 ? $dueDate : $date) < 0) {
        $db->rollback();
        return -1;
    }

    $db->commit();

    return $actionCommID;
}

/**
 * Resolve the person to call for an opportunity.
 *
 * A project carries its caller in three mutually exclusive ways, in decreasing priority:
 * a real contact referenced by the projectaddress extrafield, the free-text ReedCRM
 * extrafields (lastname/firstname/phone/email) or, as a last resort, the linked thirdparty.
 * The call list, its mobile view and the opportunity App pages all need the same resolution,
 * hence this shared helper.
 *
 * @param  Project $project Project to resolve the contact of (optionals are fetched on demand)
 * @return array            ['contact_id', 'lastname', 'firstname', 'phone', 'email'] — raw values, NOT escaped
 */
function reedcrm_get_project_contact_details(Project $project): array
{
    $details = ['contact_id' => 0, 'lastname' => '', 'firstname' => '', 'phone' => '', 'email' => ''];

    if (empty($project->id)) {
        return $details;
    }

    if (!is_array($project->array_options) || empty($project->array_options)) {
        $project->fetch_optionals();
    }

    if (!empty($project->array_options['options_projectaddress'])) {
        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

        $contact = new Contact($project->db);
        if ($contact->fetch($project->array_options['options_projectaddress']) > 0) {
            $details['contact_id'] = $contact->id;
            $details['lastname']   = $contact->lastname;
            $details['firstname']  = $contact->firstname;
            $details['phone']      = $contact->phone_pro ?: $contact->phone_mobile ?: '';
            $details['email']      = $contact->email;

            return $details;
        }
    }

    if (!empty($project->array_options['options_reedcrm_lastname']) || !empty($project->array_options['options_projectphone'])) {
        $details['lastname']  = (string) ($project->array_options['options_reedcrm_lastname'] ?? '');
        $details['firstname'] = (string) ($project->array_options['options_reedcrm_firstname'] ?? '');
        $details['phone']     = (string) ($project->array_options['options_projectphone'] ?? '');
        $details['email']     = (string) ($project->array_options['options_reedcrm_email'] ?? '');

        return $details;
    }

    if ($project->socid > 0) {
        require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';

        $thirdparty = new Societe($project->db);
        if ($thirdparty->fetch($project->socid) > 0) {
            $details['lastname'] = $thirdparty->name;
            $details['phone']    = $thirdparty->phone;
            $details['email']    = $thirdparty->email;
        }
    }

    return $details;
}

/**
 * Existing third parties whose name or alias holds every word typed, for the quick creation (view/quickcreation.php):
 * the user picks one instead of creating a duplicate. "AMARYS" finds "BEST WESTERN AMARYS", which the name check of
 * the module Sirene misses, looking only for the names starting with what is typed. Active third parties the user may
 * see only: without the right to see them all, those they are a sales representative of.
 *
 * @param  DoliDB $db    Database handler
 * @param  User   $user  Current user
 * @param  string $term  Name typed
 * @param  int    $limit Number of third parties at most
 * @return array{thirdparties: array<int, array{id: int, name: string, alias: string, town: string, phone: string, email: string, url: string}>, more: bool}
 */
function reedcrm_quickcreation_find_thirdparties(DoliDB $db, User $user, string $term, int $limit = 6): array
{
    $found = ['thirdparties' => [], 'more' => false];
    if (dol_strlen(trim($term)) < 2 || !$user->hasRight('societe', 'lire')) {
        return $found;
    }

    $sql  = 'SELECT s.rowid, s.nom, s.name_alias, s.town, s.phone, s.email';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'societe AS s';
    if (!$user->hasRight('societe', 'client', 'voir')) {
        $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe_commerciaux AS sc ON sc.fk_soc = s.rowid AND sc.fk_user = ' . (int) $user->id;
    }
    $sql .= ' WHERE s.entity IN (' . getEntity('societe') . ')';
    $sql .= ' AND s.status = 1';
    if ($user->socid > 0) {
        $sql .= ' AND s.rowid = ' . (int) $user->socid;
    }
    $sql .= natural_search(['s.nom', 's.name_alias'], trim($term));
    $sql .= ' ORDER BY s.nom ASC';
    // One more than shown: tells there are others, to be narrowed down by typing more
    $sql .= $db->plimit($limit + 1);

    $resql = $db->query($sql);
    if (!$resql) {
        return $found;
    }

    while ($obj = $db->fetch_object($resql)) {
        if (count($found['thirdparties']) >= $limit) {
            $found['more'] = true;
            break;
        }
        $found['thirdparties'][] = [
            'id'    => (int) $obj->rowid,
            'name'  => (string) $obj->nom,
            'alias' => (string) $obj->name_alias,
            'town'  => (string) $obj->town,
            'phone' => (string) $obj->phone,
            // Never the placeholder a third party without email is given (nomail@...)
            'email' => strpos((string) $obj->email, 'nomail@') === 0 ? '' : (string) $obj->email,
            'url'   => dol_buildpath('/societe/card.php', 1) . '?socid=' . (int) $obj->rowid,
        ];
    }
    $db->free($resql);

    return $found;
}

/**
 * Relaunch types shown on the commercial relaunch widgets (project list, opportunity App page).
 *
 * The keys drive the CSS modifiers (reedcrm-plist-relaunch-btn-<key>) and every event whose
 * type_code is not explicitly mapped falls into 'other'.
 *
 * @return array<string, array{picto: string, actioncode: string}>
 */
function reedcrm_get_relaunch_types(): array
{
    return [
        'call'  => ['picto' => 'headset',      'actioncode' => 'AC_TEL'],
        'email' => ['picto' => 'envelope',     'actioncode' => 'AC_EMAIL'],
        'rdv'   => ['picto' => 'calendar',     'actioncode' => 'AC_RDV'],
        'other' => ['picto' => 'comment-dots', 'actioncode' => 'AC_OTH'],
    ];
}

/**
 * Relaunch types as select options, the type code as key and its translated label as value.
 *
 * @return array<string, string> Translated labels indexed by type code (AC_TEL, AC_EMAIL, ...)
 */
function reedcrm_get_relaunch_type_options(): array
{
    global $langs;

    $langs->load('commercial');

    $options = [];
    foreach (reedcrm_get_relaunch_types() as $type) {
        $options[$type['actioncode']] = $langs->trans('Action' . $type['actioncode']);
    }

    return $options;
}

/**
 * Statuses offered when an event is created, the event percentage as key and its label key as value.
 *
 * @return array<int, string> Translation keys indexed by percentage
 */
function reedcrm_get_event_statuses(): array
{
    return [
        0   => 'ActionsToDoShort',
        50  => 'ActionRunningShort',
        100 => 'ActionDoneShort',
    ];
}

/**
 * Map an event type_code to its relaunch bucket.
 *
 * @param  string $typeCode ActionComm type code (AC_TEL, AC_EMAIL, ...)
 * @return string           Bucket key of reedcrm_get_relaunch_types()
 */
function reedcrm_get_relaunch_type_key(string $typeCode): string
{
    foreach (reedcrm_get_relaunch_types() as $key => $type) {
        if ($type['actioncode'] === $typeCode) {
            return $key;
        }
    }

    return 'other';
}

/**
 * Duration offered beside the date of the quick event form, set in the module setup for each relaunch bucket, and the one
 * counted for a call nobody answered.
 *
 * @return array<string, int> Minutes indexed by bucket key of reedcrm_get_relaunch_types(), plus 'voicemail'
 */
function reedcrm_get_event_default_durations(): array
{
    // Same values as the constants of the module descriptor, for an instance that has not been reactivated since
    $defaults = ['call' => 15, 'email' => 5, 'rdv' => 60, 'other' => 15, 'voicemail' => 5];

    $durations = [];
    foreach ($defaults as $key => $minutes) {
        $constName       = 'REEDCRM_EVENT_DURATION_' . strtoupper($key);
        $durations[$key] = getDolGlobalString($constName) !== '' ? getDolGlobalInt($constName) : $minutes;
    }

    return $durations;
}

/**
 * Moment a call nobody answered is put back to: the next working day (weekends and public holidays of the dictionary
 * skipped), at the hour of the call.
 *
 * @param  int $timestamp Date giving the hour of the call, now when empty
 * @return int            Timestamp
 */
function reedcrm_get_voicemail_callback_date(int $timestamp = 0): int
{
    require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

    $day = new DateTime(dol_print_date(dol_now(), '%Y-%m-%d'), new DateTimeZone('UTC'));
    // Bounded: a setup making every day of the week a day off would never end
    for ($i = 0; $i < 15; $i++) {
        $day->modify('+1 day');
        if ((int) num_public_holiday($day->getTimestamp(), $day->getTimestamp(), '', 1) === 0) {
            break;
        }
    }

    return (int) strtotime($day->format('Y-m-d') . ' ' . dol_print_date($timestamp ?: dol_now(), '%H:%M:%S'));
}

/**
 * Button logging a call nobody answered in one click: the call is recorded as done, its minutes are counted and it is put
 * back to the next working day. Shared by the event form and by the quick close modal.
 *
 * @param  string $class Classes of the button, the JS of each form binds its own
 * @return string        HTML output
 */
function reedcrm_get_voicemail_button(string $class): string
{
    global $langs;

    require_once __DIR__ . '/reedcrm_relaunch.lib.php';

    $callbackDate = reedcrm_get_voicemail_callback_date();
    $help         = $langs->trans('VoicemailHelp', reedcrm_get_event_default_durations()['voicemail'], dol_print_date($callbackDate, 'day'));

    $out  = '<button type="button" class="reedcrm-voicemail ' . $class . '" title="' . dol_escape_htmltag($help) . '">';
    $out .= '<i class="fas fa-voicemail"></i><span>' . $langs->trans('Voicemail') . '</span>';
    $out .= '<span class="reedcrm-voicemail__day"><i class="fas fa-arrow-right"></i>' . $langs->trans('VoicemailCallBack', dol_strtolower(reedcrm_get_relaunch_day_label($callbackDate))) . '</span>';
    $out .= '</button>';

    return $out;
}

/**
 * Build the criteria filtering a Dolibarr list on a date range
 *
 * A Dolibarr list expects one day, month and year parameter per bound, so a range is spelled out field by field.
 *
 * @param  string $prefix Prefix of the search parameters of the list, without its bound suffix
 * @param  int    $start  Timestamp the range starts at, 0 for an open lower bound
 * @param  int    $end    Timestamp the range ends at, 0 for an open upper bound
 * @return string         Criteria, url encoded and ready to be appended to a list URL
 */
function reedcrm_get_date_range_filter(string $prefix, int $start = 0, int $end = 0): string
{
    $filter = [];
    foreach (['start' => $start, 'end' => $end] as $bound => $timestamp) {
        if (empty($timestamp)) {
            continue;
        }

        $date     = dol_getdate($timestamp);
        $filter[] = $prefix . '_' . $bound . 'day=' . $date['mday'];
        $filter[] = $prefix . '_' . $bound . 'month=' . $date['mon'];
        $filter[] = $prefix . '_' . $bound . 'year=' . $date['year'];
    }

    return implode('&', $filter);
}

/**
 * Read the user each recurring invoice template hands its relaunches to
 *
 * The template carries it in the 'reedcrm_relaunch_user' extrafield. A user since disabled is
 * left out, so his templates fall back on the owner the relaunch would have had without the
 * feature rather than filling the board of someone gone.
 *
 * @param  DoliDB         $db Database handler
 * @return array<int,int>     Row ID of the template => row ID of the user
 */
function reedcrm_get_template_relaunch_users(DoliDB $db): array
{
    $relaunchUsers = [];

    $sql  = 'SELECT ef.fk_object, ef.reedcrm_relaunch_user';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'facture_rec_extrafields as ef';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = ef.reedcrm_relaunch_user AND u.statut = 1';
    $sql .= ' WHERE ef.reedcrm_relaunch_user > 0';

    // The column only exists once the module has been activated: without it, the relaunches keep
    // the owner they had before the feature
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_WARNING);
        return $relaunchUsers;
    }

    while ($obj = $db->fetch_object($resql)) {
        $relaunchUsers[(int) $obj->fk_object] = (int) $obj->reedcrm_relaunch_user;
    }
    $db->free($resql);

    return $relaunchUsers;
}

/**
 * Read an amount the way it is typed or shown: "21 400,00", "21400.5" or "21 400 €"
 *
 * price2num() alone drops the letters, "12k" would be read as 12.
 *
 * @param  string      $typed Amount typed by the user
 * @return string|null        Amount as a number, '' when nothing was typed, null when it is not a positive amount
 */
function reedcrm_read_typed_amount(string $typed): ?string
{
    global $conf;

    $typed = trim(str_ireplace((string) $conf->currency, '', $typed));
    if ($typed === '') {
        return '';
    }

    $amount = preg_match('/[a-z]/i', $typed) ? '' : (string) price2num($typed);

    return is_numeric($amount) && $amount >= 0 ? $amount : null;
}

/**
 * Render the media block of the quick creation form
 *
 * The block is rendered again after each photo upload: going through here keeps its options, the
 * photo wand included.
 *
 * @param  string $subDir Upload folder of the user, under the project directory
 * @return string         HTML of the block
 */
function reedcrm_quickcreation_media_block(string $subDir): string
{
    dol_include_once('/saturne/lib/medias.lib.php');

    // The readFileAI action of the quick creation only knows how to query ChatGPT
    $showAi = getDolGlobalString('AI_API_SERVICE') == 'chatgpt';

    return saturne_render_media_block('project', $subDir, 'quickcreation_', '', ['show_photo' => true, 'show_audio' => true, 'show_ai' => $showAi]);
}

/**
 * Whether a folder of the documents of the projects is the one of a project the user may edit
 *
 * The folder carries the reference of the project cleaned as a file name: "AF/26-001" is stored under "AF_26-001",
 * so the project is not read from the name of its folder alone.
 *
 * @param  User   $user   User
 * @param  string $folder Folder, under the project directory
 * @return bool
 */
function reedcrm_user_can_edit_project_folder(User $user, string $folder): bool
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

    // Any character may stand behind a "_" or a space of the folder: the exact name is compared below
    $sql  = 'SELECT p.rowid, p.ref FROM ' . MAIN_DB_PREFIX . 'projet AS p';
    $sql .= ' WHERE p.entity IN (' . getEntity('project') . ')';
    $sql .= " AND p.ref LIKE '" . $db->escape(str_replace(['_', ' '], '%', $folder)) . "'";

    $resql = $db->query($sql);
    if (!$resql) {
        return false;
    }

    $canEdit = false;
    while (!$canEdit && ($obj = $db->fetch_object($resql))) {
        if (dol_sanitizeFileName($obj->ref) === $folder) {
            $project = new Project($db);
            $canEdit = $project->fetch((int) $obj->rowid) > 0 && $project->restrictedProjectArea($user, 'write') > 0;
        }
    }
    $db->free($resql);

    return $canEdit;
}

/**
 * Delete the time spent on the tasks of projects about to be deleted, as Dolibarr announces it will.
 *
 * Task::delete() refuses a task holding time spent, so the deletion of its project fails without a
 * message. The time already invoiced is kept: those projects still cannot be deleted.
 *
 * @param  DoliDB            $db         Database handler
 * @param  array<int|string> $projectIds Ids of the projects about to be deleted
 * @return int                           Number of time spent lines deleted, -1 on error
 */
function reedcrm_delete_projects_time_spent(DoliDB $db, array $projectIds): int
{
    $projectIds = array_filter(array_map('intval', $projectIds));
    if (empty($projectIds)) {
        return 0;
    }

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . "element_time WHERE elementtype = 'task'";
    $sql .= ' AND (invoice_id IS NULL OR invoice_id = 0)';
    $sql .= ' AND fk_element IN (SELECT pt.rowid FROM ' . MAIN_DB_PREFIX . 'projet_task AS pt';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet AS p ON p.rowid = pt.fk_projet';
    $sql .= ' WHERE p.rowid IN (' . $db->sanitize(implode(',', $projectIds)) . ') AND p.entity IN (' . getEntity('project') . '))';

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return -1;
    }

    return $db->affected_rows($resql);
}
