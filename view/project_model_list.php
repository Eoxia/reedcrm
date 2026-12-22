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
 * \file    view/project_model_list.php
 * \ingroup reedcrm
 * \brief   List of the project templates, the projects carrying the template tag
 */

// Load ReedCRM environment
if (file_exists('../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../reedcrm.main.inc.php';
} elseif (file_exists('../../reedcrm.main.inc.php')) {
    require_once __DIR__ . '/../../reedcrm.main.inc.php';
} else {
    die('Include of reedcrm main fails');
}

// Load ReedCRM libraries
require_once __DIR__ . '/../lib/reedcrm_project_model.lib.php';

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['projects', 'companies']);

// Get parameters
$action     = GETPOSTISSET('action') ? GETPOST('action', 'aZ09') : 'view'; // The action 'add', 'create', 'edit', 'update', 'view', ...
$massaction = '';                                                          // No mass action on the templates, see below

// Get list parameters
$toselect                                   = [];
[$confirm, $contextpage, $optioncss, $mode] = ['', '', '', ''];
$listParameters                             = saturne_load_list_parameters('projectmodel');
foreach ($listParameters as $listParameterKey => $listParameter) {
    $$listParameterKey = $listParameter;
}

// The hooks of the module restrict the list to the templates on this context: it must not be changed from the url
$contextpage = 'projectmodellist';

// Get pagination parameters
[$limit, $page, $offset] = [0, 0, 0];
[$sortfield, $sortorder] = ['', ''];
$paginationParameters    = saturne_load_pagination_parameters();
foreach ($paginationParameters as $paginationParameterKey => $paginationParameter) {
    $$paginationParameterKey = $paginationParameter;
}

// Initialize technical objects
$object      = new Project($db);
$extrafields = new ExtraFields($db);
$categorie   = new Categorie($db);

// Initialize view objects
$form = new Form($db);

$hookmanager->initHooks([$contextpage, 'saturnelist']); // Note that conf->hooks_modules contains array

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);
$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

$searchCategories = GETPOST('search_category_' . $object->element . '_list', 'array');

// Default sort order (if not yet defined by previous GETPOST): the order of the question asked on a win
$sortfield = $paginationParameters['sortfield'] ?: 't.title';
$sortorder = $paginationParameters['sortorder'] ?: 'ASC';

// Definition of the columns. A template is edited on its card, so the list is read only, and shows what a template
// gives: its tasks and its team, not the step nor the amount of an opportunity
foreach ($object->fields as $key => $val) {
    $object->fields[$key]['noedit']  = 1;
    $object->fields[$key]['visible'] = in_array($key, ['ref', 'title', 'fk_statut']) ? 1 : 0;
    unset($object->fields[$key]['isameasure']);
}
$object->fields['title']['csslist']           = 'minwidth200';
$object->fields['fk_statut']['csslist']       = 'center';
$object->fields['fk_statut']['arrayofkeyval'] = [
    Project::STATUS_DRAFT     => 'Draft',
    Project::STATUS_VALIDATED => 'Opened',
    Project::STATUS_CLOSED    => 'Closed',
];

// Both are rendered by the hooks of the module, which select the number of tasks under the name of its column. Their
// type is only there for the shape of $fields
$object->fields['model_tasks'] = ['type' => 'varchar(255)', 'label' => 'Tasks', 'enabled' => 1, 'position' => 20, 'visible' => 1, 'noedit' => 1, 'otheralias' => '', 'disablesearch' => 1, 'csslist' => 'center'];
$object->fields['model_team']  = ['type' => 'varchar(255)', 'label' => 'ProjectModelTeam', 'enabled' => 1, 'position' => 21, 'visible' => 1, 'noedit' => 1, 'disablesort' => 1, 'disablesearch' => 1, 'csslist' => 'minwidth200'];

$excludeFields = ['model_tasks', 'model_team'];

// Initialize array of search criterias
$searchAll = trim(GETPOST('search_all'));
$search    = [];
foreach ($object->fields as $key => $val) {
    if (GETPOST('search_' . $key, 'alpha') !== '') {
        $search[$key] = GETPOST('search_' . $key, 'alpha');
    }
}

// List of fields to search into when doing a "search in all"
$fieldsToSearchAll = [];
foreach ($object->fields as $key => $val) {
    if (!empty($val['searchall'])) {
        $fieldsToSearchAll['t.' . $key] = $val['label'];
    }
}

// Definition of array of fields for columns
$arrayfields = [];
foreach ($object->fields as $key => $val) {
    if (!empty($val['visible'])) {
        $arrayfields['t.' . $key] = [
            'label'    => $val['label'],
            'checked'  => 1,
            'enabled'  => (int) dol_eval((string) $val['enabled']),
            'position' => $val['position'],
            'help'     => $val['help'] ?? '',
        ];
    }
}

// Extra fields, offered in the column picker only
require_once DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_array_fields.tpl.php';
foreach ($arrayfields as $key => $val) {
    if (strpos($key, 'ef.') === 0) {
        $arrayfields[$key]['checked'] = 0;
    }
}

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields    = dol_sort_array($arrayfields, 'position');

// The generic project list keeps its column layout under the element: this one needs its own
$listLayoutId = 'project_model';

// Permissions
$permissiontoread   = $user->hasRight('projet', 'lire');
$permissiontoadd    = $user->hasRight('projet', 'creer');
$permissiontodelete = 0;

// Security check
saturne_check_access($permissiontoread, $object);

// The tag may have been deleted since the module was enabled: without it, the "New" button would make plain projects
$tagID = reedcrm_project_model_get_tag_id($db, $permissiontoadd ? $user : null);

// The "New" button makes a new template: a project carrying the tag, visible by everyone who wins an opportunity,
// and which is no opportunity itself
$createUrl = DOL_URL_ROOT . '/projet/card.php?action=create&usage_opportunity=&usage_task=1&public=1' . ($tagID > 0 ? '&categories[]=' . $tagID : '');

// A template is archived by closing it and deleted from its card: the list offers no mass action
$_GET['nomassaction'] = 1;

/*
 * Actions
 */

$parameters = ['arrayfields' => &$arrayfields];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action); // Note that $action and $object may have been modified by some hooks
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    // Selection of new fields
    require_once DOL_DOCUMENT_ROOT . '/core/actions_changeselectedfields.inc.php';

    // Purge search criteria
    if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) { // All tests are required to be compatible with all browsers
        $search               = [];
        $searchAll            = '';
        $toselect             = [];
        $search_array_options = [];
        $searchCategories     = [];
    }
}

/*
 * View
 */

$title   = $langs->trans('ProjectModelList');
$helpUrl = 'FR:Module_ReedCRM';

saturne_header(0, '', $title, $helpUrl, '', 0, 0, [], [], '', 'mod-' . $object->element . ' page-list bodyforlist');

$tag      = new Categorie($db);
$tagLabel = ($tagID > 0 && $tag->fetch($tagID) > 0) ? $tag->label : $langs->transnoentities('ProjectModelTag');
// trans() encodes the accents of its parameters but keeps some of the tags they hold: only those are escaped here
print '<div class="info">' . $langs->trans('ProjectModelListHelp', dol_escape_htmltag($tagLabel, 0, 0, '', 1)) . '</div>';

require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_build_sql_select.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_header.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_search_input.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_search_title.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_loop_object.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_footer.tpl.php');

// End of page
llxFooter();
$db->close();
