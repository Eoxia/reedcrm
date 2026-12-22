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
 * \file    lib/reedcrm_list_tags.lib.php
 * \ingroup reedcrm
 * \brief   "Tags/categories" column of the native lists of third parties, contacts and projects.
 *
 *          The core filters these lists by tag but does not show the tags. One subquery of the
 *          SELECT returns the tag IDs of each row: the core counts the records without the fields
 *          of the SELECT, so it only runs for the rows displayed. The labels and colors are read
 *          once per page.
 */

/**
 * Key of the column in the arrayfields of the lists.
 */
const REEDCRM_LIST_TAGS_KEY = 'reedcrm_tags';

/**
 * Get the tags a native list shows, by alias of their subquery.
 *
 * A third party carries customer tags and supplier tags: the list shows the ones it can filter on,
 * so only one of them when it is restricted to the customers, the prospects or the suppliers.
 *
 * @param  string[]                             $contexts Hook contexts of the page
 * @param  string                               $type     Type of the list of third parties (c, p, f), empty for all
 * @return array<string, array<string, string>>           Link table, its field, row ID, filter of the list and origin of the tags
 */
function reedcrm_list_tags_sources(array $contexts, string $type = ''): array
{
    // The generic Saturne list has its own tag column, the point of sale picks a third party in a popup
    if (!empty(array_intersect($contexts, ['saturnelist', 'poslist']))) {
        return [];
    }

    if (in_array('projectlist', $contexts, true)) {
        return ['reedcrm_tags_project' => ['table' => 'categorie_project', 'field' => 'fk_project', 'rowid' => 'p.rowid', 'filter' => 'search_category_project_list[]', 'origin' => '']];
    }

    if (!empty(array_intersect($contexts, ['contactlist', 'contactprospectlist', 'contactcustomerlist', 'contactsupplierlist', 'contactotherlist']))) {
        return ['reedcrm_tags_contact' => ['table' => 'categorie_contact', 'field' => 'fk_socpeople', 'rowid' => 'p.rowid', 'filter' => 'search_categ', 'origin' => '']];
    }

    $sources = [];
    if (in_array('thirdpartylist', $contexts, true)) {
        if ($type !== 'f') {
            $sources['reedcrm_tags_customer'] = ['table' => 'categorie_societe', 'field' => 'fk_soc', 'rowid' => 's.rowid', 'filter' => 'search_category_customer_list[]', 'origin' => 'Customer'];
        }
        if (!in_array($type, ['c', 'p'], true) && isModEnabled('fournisseur')) {
            $sources['reedcrm_tags_supplier'] = ['table' => 'categorie_fournisseur', 'field' => 'fk_soc', 'rowid' => 's.rowid', 'filter' => 'search_category_supplier_list[]', 'origin' => 'Supplier'];
        }
    }

    return $sources;
}

/**
 * Tell whether the user may see the column, under the same conditions as the tag filters of the core lists.
 *
 * @param  User $user Current user
 * @return bool       True when the column can be offered
 */
function reedcrm_list_tags_allowed(User $user): bool
{
    return isModEnabled('category') && $user->hasRight('categorie', 'lire');
}

/**
 * Build the subqueries of the tag IDs of each row, for the SELECT of the list.
 *
 * @param  DoliDB                               $db      Database handler
 * @param  array<string, array<string, string>> $sources Tags of the list
 * @return string                                        SQL of the fields, with a leading comma
 */
function reedcrm_list_tags_select_sql(DoliDB $db, array $sources): string
{
    $sql = '';
    foreach ($sources as $alias => $source) {
        $sql .= ', (SELECT GROUP_CONCAT(' . $alias . '_link.fk_categorie) FROM ' . $db->prefix() . $source['table'] . ' AS ' . $alias . '_link';
        $sql .= ' WHERE ' . $alias . '_link.' . $source['field'] . ' = ' . $source['rowid'] . ') AS ' . $alias;
    }

    return $sql;
}

/**
 * Get the tags used in a link table, read once per page and sorted by label.
 *
 * @param  DoliDB                                                    $db    Database handler
 * @param  string                                                    $table Link table, without the prefix
 * @return array<int, array{id: int, label: string, color: string}>         Tags by ID
 */
function reedcrm_list_tags_definitions(DoliDB $db, string $table): array
{
    static $definitions = [];

    if (!isset($definitions[$table])) {
        $definitions[$table] = [];

        $sql   = 'SELECT c.rowid, c.label, c.color FROM ' . $db->prefix() . 'categorie AS c';
        $sql  .= ' WHERE c.entity IN (' . getEntity('category') . ')';
        $sql  .= ' AND EXISTS (SELECT 1 FROM ' . $db->prefix() . $table . ' AS link WHERE link.fk_categorie = c.rowid)';
        $sql  .= ' ORDER BY c.label ASC';
        $resql = $db->query($sql);
        if ($resql) {
            while ($obj = $db->fetch_object($resql)) {
                $definitions[$table][(int) $obj->rowid] = ['id' => (int) $obj->rowid, 'label' => (string) $obj->label, 'color' => (string) $obj->color];
            }
            $db->free($resql);
        } else {
            dol_syslog(__FUNCTION__ . ': ' . $db->lasterror(), LOG_ERR);
        }
    }

    return $definitions[$table];
}

/**
 * Print the cell of a row: its tags, each one filtering the list.
 *
 * @param  DoliDB                               $db      Database handler
 * @param  object                               $obj     Row of the list
 * @param  array<string, array<string, string>> $sources Tags of the list
 * @param  string                               $param   Filters of the list, for the links
 * @return string                                        HTML of the cell
 */
function reedcrm_list_tags_value_cell(DoliDB $db, object $obj, array $sources, string $param): string
{
    global $langs;

    require_once __DIR__ . '/reedcrm_fields.lib.php';

    $listUrl = $_SERVER['PHP_SELF'] . '?' . ltrim($param, '&');

    $out = '<td class="minwidth200" data-key="' . REEDCRM_LIST_TAGS_KEY . '">';
    foreach ($sources as $alias => $source) {
        $tagIds = array_flip(array_map('intval', array_filter(explode(',', (string) ($obj->$alias ?? '')))));
        if (empty($tagIds)) {
            continue;
        }

        // The definitions come first: they give the order of the tags and leave out those of the other entities
        foreach (array_intersect_key(reedcrm_list_tags_definitions($db, $source['table']), $tagIds) as $tag) {
            // A customer tag and a supplier tag may have the same label, the tooltip tells them apart
            $title = $tag['label'] . ($source['origin'] !== '' ? ' (' . $langs->transnoentities($source['origin']) . ')' : '');
            $out  .= reedcrm_render_category_pill($tag, $listUrl . '&' . $source['filter'] . '=' . $tag['id'], $title);
        }
    }
    $out .= '</td>';

    return $out;
}
