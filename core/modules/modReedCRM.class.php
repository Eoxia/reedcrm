<?php
/* Copyright (C) 2023-2025 EVARISK <technique@evarisk.com>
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
 * \defgroup reedcrm     Module ReedCRM
 * \brief    ReedCRM module descriptor
 *
 * \file    core/modules/modReedCRM.class.php
 * \ingroup reedcrm
 * \brief   Description and activation file for module ReedCRM
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module ReedCRM
 */
class modReedCRM extends DolibarrModules
{
    /**
     * @var int[] Minimum version of Saturne required by module, same format as need_dolibarr_version: checked by init() and by the Saturne index page
     */
    public $need_saturne_version = [23, 18, 0];

    /**
     * Constructor. Define names, constants, directories, boxes, permissions
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs, $conf;

        parent::__construct($db);

        if (file_exists(dol_buildpath('/saturne/lib/saturne_functions.lib.php'))) {
            dol_include_once('/saturne/lib/saturne_functions.lib.php');
            saturne_load_langs(['reedcrm@reedcrm']);
        } else {
            $this->error++;
            $this->errors[] = $langs->trans('activateModuleDependNotSatisfied', 'ReedCRM', 'Saturne');
        }

        // ID for module (must be unique)
        $this->numero = 436351;

        // Key text used to identify module (for permissions, menus, etc...)
        $this->rights_class = 'reedcrm';

        // Family can be 'base' (core modules),'crm','financial','hr','projects','products','ecm','technic' (transverse modules),'interface' (link with external tools),'other', 'etc.'
        // It is used to group modules by family in module setup page
        $this->family = '';

        // Module position in the family on 2 digits ('01', '10', '20', ...)
        $this->module_position = '';

        // Gives the possibility for the module, to provide his own family info and position of this family (Overwrite $this->family and $this->module_position. Avoid this)
        $this->familyinfo = ['Eoxia' => ['position' => '01', 'label' => 'Eoxia']];
        // Module label (no space allowed), used if translation string 'ModuleReedCRMName' not found (ReedCRM is name of module)
        $this->name = preg_replace('/^mod/i', '', get_class($this));

        // DESCRIPTION_FLAG
        // Module description, used if translation string 'ModuleReedCRMDesc' not found (ReedCRM is name of module)
        $this->description = $langs->transnoentities('ReedCRMDescription');
        // Used only if file README.md and README-LL.md not found
        $this->descriptionlong = $langs->transnoentities('ReedCRMDescription');

        // Author
        $this->editor_name = 'Eoxia';
        $this->editor_url = 'https://www.eoxia.com';
        //$this->editor_squarred_logo = ''; // Must be image filename into the reedcrm/img directory followed with @reedcrm. Example: 'reedcrm.png@reedcrm'

        // Possible values for version are: 'development', 'experimental', 'dolibarr', 'dolibarr_deprecated' or a version string like 'x.y.z'
        $this->version = '23.6.0';

        // Url to the file with your last numberversion of this module
        //$this->url_last_version = 'http://www.example.com/versionmodule.txt';

        // Key used in llx_const table to save module status enabled/disabled (where REEDCRM is value of property name of module in uppercase)
        $this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);

        // Name of image file used for this module
        // If file is in theme/yourtheme/img directory under name object_pictovalue.png, use this->picto='pictovalue'
        // If file is in module/img directory under name object_pictovalue.png, use this->picto='pictovalue@module'
        // To use a supported fa-xxx css style of font awesome, use this->picto='xxx'
        $this->picto = 'reedcrm_color@reedcrm';

        // Define some features supported by module (triggers, login, substitutions, menus, css, etc...)
        $this->module_parts = [
            // Set this to 1 if module has its own trigger directory (core/triggers)
            'triggers' => 1,
            // Set this to 1 if module has its own login method file (core/login)
            'login' => 0,
            // Set this to 1 if module has its own substitution function file (core/substitutions)
            'substitutions' => 0,
            // Set this to 1 if module has its own menus handler directory (core/menus)
            'menus' => 0,
            // Set this to 1 if module overwrite template dir (core/tpl)
            'tpl' => 0,
            // Set this to 1 if module has its own barcode directory (core/modules/barcode)
            'barcode' => 0,
            // Set this to 1 if module has its own models' directory (core/modules/xxx)
            'models' => 0,
            // Set this to 1 if module has its own printing directory (core/modules/printing)
            'printing' => 0,
            // Set this to 1 if module has its own theme directory (theme)
            'theme' => 0,
            // Set this to relative path of css file if module has its own css file
            'css' => ['/reedcrm/css/reedcrm_menu.css'],
            // Set this to relative path of js file if module must load a js on all pages
            'js' => [],
            // Set here all hooks context managed by module. To find available hook context, make a "grep -r '>initHooks(' *" on source code. You can also set hook context to 'all')
            /* BEGIN MODULEBUILDER HOOKSCONTEXTS */
            'hooks' => [
                'all'
            ],
            /* END MODULEBUILDER HOOKSCONTEXTS */
            // Set this to 1 if features of module are opened to external users
            'moduleforexternal' => 0,
            // Set this to 1 if the module provides a website template into doctemplates/websites/website_template-mytemplate
            'websitetemplates' => 0,
            // Set this to 1 if the module provides a captcha driver
            'captcha' => 0
        ];

        // Data directories to create when module is enabled
        $this->dirs = ['/reedcrm/temp', '/reedcrm/import', '/reedcrm/import/project', '/reedcrm/call_list'];

        // Config pages. Put here list of php page, stored into reedcrm/admin directory, to use to set up module
        $this->config_page_url = ['setup.php@reedcrm'];

        // Dependencies
        // A condition to hide module
        $this->hidden = getDolGlobalInt('MODULE_' . strtoupper($this->name) . '_DISABLED'); // A condition to disable module
        // List of module class names as string that must be enabled if this module is enabled. Example: array('always1'=>'modModuleToEnable1','always2'=>'modModuleToEnable2', 'FR1'=>'modModuleToEnableFR'...)
        $this->depends = ['modSaturne', 'modFckeditor', 'modAgenda', 'modSociete', 'modProjet', 'modCategorie', 'modPropale', 'modCron'];
        // List of module class names as string to disable if this one is disabled. Example: array('modModuleToDisable1', ...)
        $this->requiredby = [];
        // List of module class names as string this module is in conflict with. Example: array('modModuleToDisable1', ...)
        $this->conflictwith = [];

        // The language file dedicated to your module
        $this->langfiles = ['reedcrm@reedcrm'];

        // Prerequisites
        $this->phpmin                  = [7, 4];  // Minimum version of PHP required by module
        // $this->phpmax               = [8, 0];  // Maximum version of PHP required by module
        $this->need_dolibarr_version   = [23, 0]; // Minimum version of Dolibarr required by module
        $this->max_dolibarr_version    = [24, 0]; // Maximum version of Dolibarr supported by module
        $this->need_javascript_ajax    = 0;

        // Messages at activation
        $this->warnings_activation     = []; // Warning to show when we activate module. array('always'='text') or array('FR'='textfr','MX'='textmx'...)
        $this->warnings_activation_ext = []; // Warning to show when we activate an external module. array('always'='text') or array('FR'='textfr','MX'='textmx'...)
        //$this->automatic_activation  = ['FR'=>'ReedCRMWasAutomaticallyActivatedBecauseOfYourCountryChoice'];
        //$this->always_enabled        = true; // If true, can't be disabled

        // Constants
        // List of particular constants to add when module is enabled (key, 'chaine', value, desc, visible, 'current' or 'allentities', deleteonunactive)
        $i           = 0;
        $this->const = [
            // CONST CONFIGURATION
            // CONST THIRDPARTY
            $i++ => ['REEDCRM_THIRDPARTY_CLIENT_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_CLIENT_VALUE', 'integer', 2, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_NAME_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_ADDRESS_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_PHONE_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_EMAIL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_WEB_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_COMMERCIAL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_THIRDPARTY_CATEGORIES_VISIBLE', 'integer', 1, '', 0, 'current'],

            // CONST CONTACT
            $i++ => ['REEDCRM_CONTACT_LASTNAME_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_CONTACT_FIRSTNAME_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_CONTACT_JOB_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_CONTACT_PHONEPRO_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_CONTACT_EMAIL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_CONTACT_CATEGORIES_VISIBLE', 'integer', 1, '', 0, 'current'],

            // CONST PROJECT
            $i++ => ['REEDCRM_PROJECT_LABEL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_OPPORTUNITY_STATUS_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_OPPORTUNITY_STATUS_VALUE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_OPPORTUNITY_AMOUNT_VALUE', 'integer', 3000, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_COMMERCIAL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_DATE_START_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_DESCRIPTION_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_EXTRAFIELDS_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_ORIGIN_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_PROJECT_CATEGORIES_VISIBLE', 'integer', 1, '', 0, 'current'],

            // CONST TASK
            $i++ => ['REEDCRM_TASK_LABEL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_TASK_LABEL_VALUE', 'chaine', $langs->trans('CommercialFollowUp'), '', 0, 'current'],
            $i++ => ['REEDCRM_TASK_TIMESPENT_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_TASK_TIMESPENT_VALUE', 'integer', 15, '', 0, 'current'],

            // CONST EVENT
            $i++ => ['REEDCRM_EVENT_TYPE_CODE_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_TYPE_CODE_VALUE', 'chaine', 'AC_TEL', '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_LABEL_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_LABEL_MAX_LENGTH_VALUE', 'integer', 128, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DATE_START_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DATE_END_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DURATION_CALL', 'integer', 15, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DURATION_EMAIL', 'integer', 5, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DURATION_RDV', 'integer', 60, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DURATION_OTHER', 'integer', 15, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_STATUS_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_STATUS_VALUE', 'integer', -1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_DESCRIPTION_VISIBLE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_EVENT_CATEGORIES_VISIBLE', 'integer', 1, '', 0, 'current'],
            // CONST QUICK CLOSE EVENT
            $i++ => ['REEDCRM_QUICK_CLOSE_DELAY_UNIT', 'chaine', 'm', '', 0, 'current'],
            $i++ => ['REEDCRM_QUICK_CLOSE_DELAY_VALUE', 'integer', 7, '', 0, 'current'],
            $i++ => ['REEDCRM_QUICK_CLOSE_DELAY_MONTHS', 'integer', 1, '', 0, 'current'],

            // QUICK CREATION
            $i++ => ['REEDCRM_QUICK_CREATION_REMINDER_OFFSET', 'integer', 30, '', 0, 'current'],
            $i++ => ['REEDCRM_QUICK_CREATION_REMINDER_UNIT', 'chaine', 'i', '', 0, 'current'],

            // CONST App
            $i++ => ['REEDCRM_PWA_CLOSE_PROJECT_WHEN_OPPORTUNITY_ZERO', 'integer', 0, '', 0, 'current'],

            // CONST ADDRESS
            //$i++ => ['REEDCRM_DISPLAY_MAIN_ADDRESS', 'integer', 0, '', 0, 'current'],
            $i++ => ['REEDCRM_ADDRESS_ADDON', 'chaine', 'mod_address_standard', '', 0, 'current'],

            // CONST RECURRING INVOICE FOLLOW-UP
            $i++ => ['REEDCRM_RECURRINGINVOICEFOLLOWUP_ADDON', 'chaine', 'mod_recurringinvoicefollowup_standard', '', 0, 'current'],
            $i++ => ['REEDCRM_DU_ALERT_OFFSET_MONTHS', 'integer', 1, '', 0, 'current'],

            // CONST DU FOLLOW-UP
            // Off by default: the DU audit board is wired to Evarisk's own references (products
            // DU_A%, D1 to D5, digirisk.com projects), so it means nothing on a customer install.
            $i++ => ['REEDCRM_DU_FOLLOWUP_ENABLED', 'integer', 0, '', 0, 'current'],

            // CONST CALL LIST
            $i++ => ['REEDCRM_CALL_LIST_ADDON', 'chaine', 'mod_call_list_standard', '', 0, 'current'],
            $i++ => ['REEDCRM_CALL_LIST_GENERATE_DOCUMENTS_ADDON', 'chaine', 'pdf_calllist_standard', '', 0, 'current'],

            // CONST POCKET
            // The API key and the imported folder of the shared account are deliberately left empty:
            // nothing is fetched from it until an admin fills them in admin/pocket.php. Each user may
            // also set an account of their own on the Pocket tab of their user card.
            $i++ => ['REEDCRM_POCKET_API_KEY', 'chaine', '', '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_FOLDER_ID', 'chaine', '', '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_FOLDER_LABEL', 'chaine', '', '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_THIRDPARTY', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_PROJECT', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_TICKET', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_INVOICE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_PROPAL', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_CONTACT', 'integer', 0, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_ORDER', 'integer', 0, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_CONTRACT', 'integer', 0, '', 0, 'current'],
            $i++ => ['REEDCRM_POCKET_LINK_TASK', 'integer', 0, '', 0, 'current'],

            // CONST NEWSLETTER
            $i++ => ['REEDCRM_NEWSLETTER_ADDON', 'chaine', 'mod_newsletter_standard', '', 0, 'current'],
            $i++ => ['REEDCRM_NEWSLETTER_MAX_PER_RUN', 'integer', 100, '', 0, 'current'],
            $i++ => ['REEDCRM_NEWSLETTER_UNSUBSCRIBE_LINK', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_NEWSLETTER_AGENDA_EVENT', 'integer', 0, '', 0, 'current'],
            $i++ => ['REEDCRM_NEWSLETTER_TRACKING', 'integer', 1, '', 0, 'current'],

            // CONST MODULE
            $i++ => ['REEDCRM_VERSION','chaine', $this->version, '', 0, 'current'],
            $i++ => ['REEDCRM_DB_VERSION', 'chaine', $this->version, '', 0, 'current'],
            $i++ => ['REEDCRM_SHOW_PATCH_NOTE', 'integer', 1, '', 0, 'current'],
            $i++ => ['REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG', 'integer', 0, '', 0, 'current'],
            $i   => ['REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG', 'integer', 0, '', 0, 'current']
        ];

        // Some keys to add into the overwriting translation tables
        $this->overwrite_translation = [
            'fr_FR:ActionAC_EMAIL_IN' => 'Email entrant',
            'fr_FR:ActionAC_EMAIL'    => 'Email sortant',
            'fr_FR:ActionAC_RDV'      => 'Rendez-vous physique ou visioconférence',
            'fr_FR:ReadMyCallLists'   => 'Voir mes listes d\'appel',
            'fr_FR:ReadSubordinatesCallLists' => 'Voir les listes d\'appel de mes subordonnés',
            'fr_FR:ReadAllCallLists'  => 'Voir toutes les listes d\'appel'
        ];

        if (!isModEnabled('reedcrm')) {
            $conf->reedcrm = new stdClass();
            $conf->reedcrm->enabled = 0;
        }

        // Array to add new pages in new tabs
        /* BEGIN MODULEBUILDER TABS */
        $pictoPath    = dol_buildpath('/reedcrm/img/reedcrm_color.png', 1);
        $pictoReedcrm = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule');
        $this->tabs   = [];
        $this->tabs[] = ['data' => 'project' . ':+address:' . $pictoReedcrm . $langs->transnoentities('Addresses') . ':reedcrm@reedcrm:$user->hasRight(\'reedcrm\', \'address\', \'read\'):/reedcrm/view/address_card.php?from_id=__ID__&from_type=project'];
        $this->tabs[] = ['data' => 'project' . ':+map:' . $pictoReedcrm . $langs->transnoentities('Map') . ':reedcrm@reedcrm:$user->hasRight(\'project\', \'read\'):/reedcrm/view/map.php?from_id=__ID__&from_type=project'];
        // CardPro: same right as view/procard.php, which refuses the page without it
        $this->tabs[] = ['data' => 'project' . ':+event:' . $pictoReedcrm . $langs->transnoentities('CardPro') . ':reedcrm@reedcrm:$user->hasRight(\'reedcrm\', \'eventpro\', \'read\'):/reedcrm/view/procard.php?from_id=__ID__&from_type=project'];
        $this->tabs[] = ['data' => 'thirdparty' . ':+event:' . $pictoReedcrm . $langs->transnoentities('CardPro') . ':reedcrm@reedcrm:$user->hasRight(\'reedcrm\', \'eventpro\', \'read\'):/reedcrm/view/procard.php?from_id=__ID__&from_type=societe'];
        $this->tabs[] = ['data' => 'thirdparty:+keyyo:' . $pictoReedcrm . $langs->transnoentities('KeyyoCalls') . ':reedcrm@reedcrm:$user->hasRight(\'societe\', \'lire\'):/reedcrm/view/thirdparty_calls.php?id=__ID__'];
        $this->tabs[] = ['data' => 'user:+pocket:' . $pictoReedcrm . $langs->transnoentities('Pocket') . ':reedcrm@reedcrm:$user->hasRight(\'reedcrm\', \'pocketrecording\', \'write\'):/reedcrm/view/pocketrecording/pocketrecording_user.php?id=__ID__'];

        // Pocket recording tabs, driven by the REEDCRM_POCKET_LINK_* constants set in admin/pocket.php.
        // This loop belongs to the constructor: saturne_refresh_module_registrations() instantiates the
        // descriptor and calls insert_tabs() without going through init(), a loop left in init() would
        // register nothing and wipe the existing tabs.
        dol_include_once('/reedcrm/lib/reedcrm_pocketrecording.lib.php');

        if (function_exists('reedcrm_pocket_get_linkable_objects')) {
            $pocketLinkableObjects = reedcrm_pocket_get_linkable_objects();

            // Objects of Dolibarr whose card completes its tabs under another name than the one Saturne knows (as DigiQuali)
            $dolibarrTabTypes = ['ficheinter' => 'intervention', 'supplier_order' => 'supplier_order'];

            foreach (reedcrm_pocket_get_enabled_linked_object_types() as $objectType) {
                $objectMetadata = $pocketLinkableObjects[$objectType];

                // An object contributed by another module is reached through its own tab type
                $objectModule = explode('_', $objectType)[0];
                if ($objectModule !== $objectType && reedcrm_pocket_is_object_of_module($objectMetadata, $objectModule)) {
                    $tabType = dol_strtolower($objectMetadata['class_name']) . '@' . $objectModule;
                } else {
                    $tabType = $dolibarrTabTypes[$objectType] ?? $objectMetadata['tab_type'];
                }

                $this->tabs[] = ['data' => $tabType . ':+pocketrecording:' . $pictoReedcrm . $langs->transnoentities('PocketRecordings') . ':reedcrm@reedcrm:$user->hasRight(\'reedcrm\', \'pocketrecording\', \'read\'):/reedcrm/view/pocketrecording/pocketrecording_list.php?fromid=__ID__&fromtype=' . $objectMetadata['link_name']];
            }
        }
        /* END MODULEBUILDER TABS */

        // Dictionaries
        /* BEGIN MODULEBUILDER DICTIONARIES */
        $this->dictionaries = [
            'langs' => 'reedcrm@reedcrm',
            // List of tables we want to see into dictionary editor
            'tabname' => [
                MAIN_DB_PREFIX . 'c_commercial_status',
                MAIN_DB_PREFIX . 'c_refusal_reason',
                MAIN_DB_PREFIX . 'c_address_type'
            ],
            // Label of tables
            'tablib' => [
                'CommercialStatus',
                'RefusalReason',
                'AddressType'
            ],
            // Request to select fields
            'tabsql' => [
                'SELECT f.rowid as rowid, f.ref, f.label, f.description, f.element_type, f.active, f.position FROM ' . $this->db->prefix() . 'c_commercial_status as f',
                'SELECT f.rowid as rowid, f.ref, f.label, f.description, f.element_type, f.active, f.position FROM ' . $this->db->prefix() . 'c_refusal_reason as f',
                'SELECT f.rowid as rowid, f.ref, f.label, f.description, f.active, f.position FROM ' . $this->db->prefix() . 'c_address_type as f'
            ],
            // Sort order
            'tabsqlsort' => [
                'position ASC',
                'position ASC',
                'position ASC'
            ],
            // List of fields (result of select to show dictionary)
            'tabfield' => [
                'ref,label,description,element_type,position',
                'ref,label,description,element_type,position',
                'ref,label,description,position'
            ],
            // List of fields (list of fields to edit a record)
            'tabfieldvalue' => [
                'ref,label,description,element_type,position',
                'ref,label,description,element_type,position',
                'ref,label,description,position'
            ],
            // List of fields (list of fields for insert)
            'tabfieldinsert' => [
                'ref,label,description,element_type,position',
                'ref,label,description,element_type,position',
                'ref,label,description,position'
            ],
            // Name of columns with primary key (try to always name it 'rowid')
            'tabrowid' => [
                'rowid',
                'rowid',
                'rowid'
            ],
            // Condition to show each dictionary
            'tabcond' => [
                isModEnabled('reedcrm'),
                isModEnabled('reedcrm'),
                isModEnabled('reedcrm')
            ]
        ];

        // Boxes/Widgets
        // Add here list of php file(s) stored in priseo/core/boxes that contains a class to show a widget
        /* BEGIN MODULEBUILDER WIDGETS */
        $this->boxes = [];
        /* END MODULEBUILDER WIDGETS */

        // Cronjobs (List of cron jobs entries to add when module is enabled)
        // unit_frequency must be 60 for minute, 3600 for hour, 86400 for day, 604800 for week
        // Labels are translation keys ("Key:langfile", translated on display): the core finds a job by its label, a
        // translated one added a copy of the job at each activation in another language (Saturne#2006)
        /* BEGIN MODULEBUILDER CRON */
        $this->cronjobs = [
            0 => [
                'label'         => 'UpdateNotationObjectContactsJobInvoice:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmcron.class.php',
                'objectname'    => 'ReedcrmCron',
                'method'        => 'updateNotationObjectContacts',
                'parameters'    => 'Facture, AND t.fk_statut = 1',
                'comment'       => $langs->transnoentities('UpdateNotationObjectContactsJobComment', $langs->transnoentities('FactureMins')),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',
                'priority'      => 50
            ],
            1 => [
                'label'         => 'UpdateNotationObjectContactsJobInvoiceRec:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmcron.class.php',
                'objectname'    => 'ReedcrmCron',
                'method'        => 'updateNotationObjectContacts',
                'parameters'    => 'FactureRec',
                'comment'       => $langs->transnoentities('UpdateNotationObjectContactsJobComment', $langs->transnoentities('FactureRecMins')),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'societe\')',
                'priority'      => 50
            ],
            2 => [
                'label'         => 'UpdateNotationObjectContactsJobThirdParty:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmcron.class.php',
                'objectname'    => 'ReedcrmCron',
                'method'        => 'updateNotationObjectContacts',
                'parameters'    => 'Societe',
                'comment'       => $langs->transnoentities('UpdateNotationObjectContactsJobComment', $langs->transnoentities('ThirdPartyMins')),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'societe\')',
                'priority'      => 50
            ],
            3 => [
                'label'         => 'FollowupCronGenerateLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/recurringinvoicefollowupcron.class.php',
                'objectname'    => 'RecurringInvoiceFollowupCron',
                'method'        => 'generateMonthlyFollowups',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('FollowupCronGenerateComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',
                'priority'      => 51
            ],
            4 => [
                'label'         => 'FollowupCronSyncLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/recurringinvoicefollowupcron.class.php',
                'objectname'    => 'RecurringInvoiceFollowupCron',
                'method'        => 'syncInvoiceStatus',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('FollowupCronSyncComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',
                'priority'      => 52
            ],
            5 => [
                'label'         => 'FollowupCronRemindersLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/recurringinvoicefollowupcron.class.php',
                'objectname'    => 'RecurringInvoiceFollowupCron',
                'method'        => 'createReminders',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('FollowupCronRemindersComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'agenda\')',
                'priority'      => 53
            ],
            6 => [
                'label'         => 'FollowupCronAuditSyncLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/recurringinvoicefollowupcron.class.php',
                'objectname'    => 'RecurringInvoiceFollowupCron',
                'method'        => 'syncDuAudits',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('FollowupCronAuditSyncComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',
                'priority'      => 54
            ],
            7 => [
                'label'         => 'TodoPropalRelaunchCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmtodocron.class.php',
                'objectname'    => 'ReedcrmTodoCron',
                'method'        => 'createProposalRelaunchEvents',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('TodoPropalRelaunchCronComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'propal\') && isModEnabled(\'agenda\')',
                'priority'      => 55
            ],
            8 => [
                'label'         => 'TodoInvoiceRelaunchCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmtodocron.class.php',
                'objectname'    => 'ReedcrmTodoCron',
                'method'        => 'createInvoiceRelaunchEvents',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('TodoInvoiceRelaunchCronComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\') && isModEnabled(\'agenda\')',
                'priority'      => 56
            ],
            9 => [
                'label'         => 'PocketSyncCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/pocketcron.class.php',
                'objectname'    => 'PocketCron',
                'method'        => 'syncPocketRecordings',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('PocketSyncCronComment'),
                'frequency'     => 1,
                'unitfrequency' => 86400,
                'datenextrun'   => dol_mktime(20, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 0,
                // No key in the test: the accounts may all be personal ones, the job reports what it walked
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\')',
                'priority'      => 57
            ],
            10 => [
                'label'         => 'PropalUnbilledCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmcron.class.php',
                'objectname'    => 'ReedcrmCron',
                'method'        => 'syncPropalUnbilledTag',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('PropalUnbilledCronComment'),
                // Four times a day: 0h, 6h, 12h and 18h
                'frequency'     => 6,
                'unitfrequency' => 3600,
                'datenextrun'   => dol_mktime(6, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'propal\') && isModEnabled(\'categorie\')',
                'priority'      => 58
            ],
            11 => [
                'label'         => 'PocketTidyReminderCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/pocketcron.class.php',
                'objectname'    => 'PocketCron',
                'method'        => 'createTidyReminders',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('PocketTidyReminderCronComment'),
                // Every quarter of an hour from midnight: the job waits for the time of the Pocket setup
                'frequency'     => 15,
                'unitfrequency' => 60,
                'datenextrun'   => dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\') && isModEnabled(\'agenda\')',
                'priority'      => 59
            ],
            12 => [
                'label'         => 'NewsletterCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmnewslettercron.class.php',
                'objectname'    => 'ReedcrmNewsletterCron',
                'method'        => 'sendScheduledNewsletters',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('NewsletterCronComment'),
                // Every quarter of an hour: a scheduled newsletter leaves at most 15 minutes after its date, and
                // one too big for a run goes on at the next ones
                'frequency'     => 15,
                'unitfrequency' => 60,
                'datenextrun'   => dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\')',
                'priority'      => 60
            ],
            13 => [
                'label'         => 'KeyyoManagerCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmkeyyomanager.class.php',
                'objectname'    => 'ReedcrmKeyyoManager',
                'method'        => 'readCallRecords',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('KeyyoManagerCronComment'),
                // A call answered outside Keyyo shows as missed until its record is read. Does nothing without access to Keyyo
                'frequency'     => 10,
                'unitfrequency' => 60,
                'datenextrun'   => dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\')',
                'priority'      => 61
            ],
            14 => [
                'label'         => 'GeolocateAddressesCronLabel:reedcrm@reedcrm',
                'jobtype'       => 'method',
                'class'         => '/reedcrm/class/reedcrmcron.class.php',
                'objectname'    => 'ReedcrmCron',
                'method'        => 'geolocateAddresses',
                'parameters'    => '',
                'comment'       => $langs->transnoentities('GeolocateAddressesCronComment'),
                // Every hour, a few addresses at a time: OpenStreetMap accepts one request per second
                'frequency'     => 1,
                'unitfrequency' => 3600,
                'datenextrun'   => dol_mktime(0, 0, 0, (int) date('m'), (int) date('d'), (int) date('Y'), 'tzserver'),
                'status'        => 1,
                'test'          => 'isModEnabled(\'saturne\') && isModEnabled(\'reedcrm\')',
                'priority'      => 62
            ]
        ];
        /* END MODULEBUILDER CRON */

        // Permissions provided by this module
        $this->rights = [];
        $r = 0;
        /* BEGIN MODULEBUILDER PERMISSIONS */

        /* REEDCRM PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadModule', $this->name);
        $this->rights[$r][4] = 'read';
        $r++;

        /* ADDRESS PERMISSSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects',$langs->transnoentities('Address'));
        $this->rights[$r][4] = 'address';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('Address'));
        $this->rights[$r][4] = 'address';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('Address'));
        $this->rights[$r][4] = 'address';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* EVENT PRO PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects',$langs->transnoentities('EventPro'));
        $this->rights[$r][4] = 'eventpro';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('EventPro'));
        $this->rights[$r][4] = 'eventpro';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('EventPro'));
        $this->rights[$r][4] = 'eventpro';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* CALL LIST PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadMyCallLists');
        $this->rights[$r][4] = 'call_list';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadSubordinatesCallLists');
        $this->rights[$r][4] = 'call_list';
        $this->rights[$r][5] = 'read_subordinates';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadAllCallLists');
        $this->rights[$r][4] = 'call_list';
        $this->rights[$r][5] = 'read_all';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('CallList'));
        $this->rights[$r][4] = 'call_list';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('CallList'));
        $this->rights[$r][4] = 'call_list';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* RECURRING INVOICE FOLLOW-UP PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects', $langs->transnoentities('RecurringInvoiceFollowup'));
        $this->rights[$r][4] = 'followup';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('RecurringInvoiceFollowup'));
        $this->rights[$r][4] = 'followup';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('RecurringInvoiceFollowup'));
        $this->rights[$r][4] = 'followup';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* POCKET RECORDING PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects', $langs->transnoentities('PocketRecording'));
        $this->rights[$r][4] = 'pocketrecording';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('PocketRecording'));
        $this->rights[$r][4] = 'pocketrecording';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('PocketRecording'));
        $this->rights[$r][4] = 'pocketrecording';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* ADMINPAGE PANEL ACCESS PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadAdminPage', $this->name);
        $this->rights[$r][4] = 'adminpage';
        $this->rights[$r][5] = 'read';
        $r++;

        /* STEERING DASHBOARDS PERMISSIONS */
        // The ids are positional: new permissions go after the existing ones, never between them
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadSalesDashboard');
        $this->rights[$r][4] = 'dashboard';
        $this->rights[$r][5] = 'sales';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadSalesDashboardOfTeam');
        $this->rights[$r][4] = 'dashboard';
        $this->rights[$r][5] = 'sales_all';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadDirectionDashboard');
        $this->rights[$r][4] = 'dashboard';
        $this->rights[$r][5] = 'direction';
        $r++;

        /* NEWSLETTER PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('NewsletterRightRead');
        $this->rights[$r][4] = 'newsletter';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('NewsletterRightWrite');
        $this->rights[$r][4] = 'newsletter';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('NewsletterRightDelete');
        $this->rights[$r][4] = 'newsletter';
        $this->rights[$r][5] = 'delete';
        $r++;
        // Preparing is not sending: planning, activating and sending to the whole list need their own right
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('NewsletterRightSend');
        $this->rights[$r][4] = 'newsletter';
        $this->rights[$r][5] = 'send';
        $r++;

        /* TELEPHONY PERMISSION */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadTelephonyDashboard');
        $this->rights[$r][4] = 'dashboard';
        $this->rights[$r][5] = 'telephony';

        /* END MODULEBUILDER PERMISSIONS */

        // Main menu entries to add
        //
        // The left menu is a flat list sorted on 'position', and Saturne appends its own block to every module
        // it serves - module setup, Saturne setup, minimize menu - at 2000 + $r. The entries below therefore
        // have to stay under 2000, or that block, and the Administration section that introduces it at 1999,
        // climb above them. Numbering them from $this->numero (436351) sent them to 436352 and put the whole
        // administration block on top of the menu.
        $this->menu = [];
        $r = 0;

        // Add here entries to declare new menus
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'top',
            'titre'    => 'ReedCRM',
            'prefix'   => '<i class="fas fa-home pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => '',
            'url'      => '/reedcrm/reedcrmindex.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION QUICK ACCESS */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionQuickAccess',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-bolt pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_quickaccess',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('TodoBoard'),
            'prefix'   => '<i class="fas fa-clipboard-check pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmtodo',
            'url'      => '/reedcrm/view/todo_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'agenda\')',
            // The right of the Agenda is checked by the board itself, which names it when it is missing (#1383): left
            // here, it only greyed the entry out, and nothing said which right to give
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('QuickCreation'),
            'prefix'   => '<i class="fas fa-plus-circle pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'quickcreation',
            'url'      => '/reedcrm/view/quickcreation.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        // Thin rule to set the App entry apart : it is the only link that leaves the ReedCRM back office.
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => '',
            'prefix'   => '<span class="reedcrm-menu-separator"></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'separator_quickaccess',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'App',
            'prefix'   => '<i class="fa fa-mobile pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'quickcreationfrontendpwa',
            'url'      => '/reedcrm/view/frontend/quickcreation.php?source=pwa',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0
        ];

        /* SECTION COMMERCE */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionCommerce',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-handshake pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_commerce',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        // Pipeline of the Commerce section: the opportunities on a board, one column per step of the opportunity status
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'OppKanban',
            'prefix'   => '<i class="fas fa-chart-line pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'pipeline',
            'url'      => '/reedcrm/view/opportunity_kanban.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\') && $user->hasRight(\'projet\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('Opportunities'),
            'prefix'   => '<i class="fas fa-project-diagram pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'opportunities',
            'url'      => '/saturne/view/saturne_list.php?object_type=project&search_usage_opportunity=1',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=opportunities',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('CallLists'),
            'prefix'   => '<i class="fas fa-phone pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'call_list',
            'url'      => '/saturne/view/saturne_list.php?object_type=call_list',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'call_list\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=opportunities',
            'type'     => 'left',
            'titre'    => $langs->trans('OpportunitiesImport'),
            'prefix'   => '<i class="fas fa-project-diagram pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'opportunitiesimport',
            'url'      => '/reedcrm/view/reedcrmimport.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'adminpage\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=opportunities',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('OpportunityStatsMenu'),
            'prefix'   => '<i class="fas fa-chart-bar pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'opportunitystats',
            'url'      => '/reedcrm/view/opportunity_stats.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        // Bin of the closed projects: the people met on them are kept as contacts before the project is deleted for good
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=opportunities',
            'type'     => 'left',
            'titre'    => 'ClosedProjectsBin',
            'prefix'   => '<i class="fas fa-trash-alt pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'closedprojects',
            'url'      => '/reedcrm/view/closed_projects.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\') && $user->hasRight(\'projet\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('OpenedPropals'),
            'prefix'   => '<i class="fas fa-file-signature pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'openedpropals',
            'url'      => '/saturne/view/saturne_list.php?object_type=propal&search_fk_statut[]=0&search_fk_statut[]=1',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION SERVICE PORTFOLIO */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionServicePortfolio',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-briefcase pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_serviceportfolio',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && getDolGlobalInt(\'REEDCRM_DU_FOLLOWUP_ENABLED\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'followup\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('DuFollowupMenu'),
            'prefix'   => '<i class="fas fa-shield-alt pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'duaudit',
            'url'      => '/reedcrm/view/duaudit_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && getDolGlobalInt(\'REEDCRM_DU_FOLLOWUP_ENABLED\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'followup\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION SALES ADMINISTRATION / TECHNICAL */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionAdvTechnical',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-headset pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_advtechnical',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && (isModEnabled(\'expedition\') || isModEnabled(\'ticket\'))',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('ShipmentFollowupMenu'),
            'prefix'   => '<i class="fas fa-truck pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'expeditions',
            'url'      => '/reedcrm/expedition_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'expedition\')',
            'perms'    => '$user->hasRight(\'expedition\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('TicketFollowupMenu'),
            'prefix'   => '<i class="fas fa-ticket-alt pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmticketdashboard',
            'url'      => '/reedcrm/view/ticket_dashboard.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'ticket\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\') && $user->hasRight(\'ticket\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION BILLING */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionBilling',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-euro-sign pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_billing',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('BillingGapsMenu'),
            'prefix'   => '<i class="fas fa-file-invoice-dollar pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'billinggaps',
            'url'      => '/reedcrm/view/billinggaps_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'followup\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=billinggaps',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('SignedUnbilledMenu'),
            'prefix'   => '<i class="fas fa-file-signature pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'signedunbilled',
            'url'      => '/reedcrm/view/signedunbilled_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'followup\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('RecurringInvoices'),
            'prefix'   => '<i class="fas fa-file-invoice-dollar pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'recurringinvoices',
            'url'      => '/compta/facture/invoicetemplate_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('RecurringInvoiceFollowupMenu'),
            'prefix'   => '<i class="fas fa-clipboard-list pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'recurringinvoicefollowup',
            'url'      => '/reedcrm/view/recurringinvoicefollowup_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'followup\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        // The page shows bank data: the direct debit module and its read permission are required on top of ReedCRM
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('SepaMandateCheckTitle'),
            'prefix'   => '<i class="fas fa-university pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'sepamandatecheck',
            'url'      => '/reedcrm/view/sepamandate_check.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'prelevement\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\') && $user->hasRight(\'prelevement\', \'bons\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION STEERING */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionSteering',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-tachometer-alt pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_steering',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'dashboard\', \'sales\') || $user->hasRight(\'reedcrm\', \'dashboard\', \'direction\') || $user->hasRight(\'reedcrm\', \'dashboard\', \'telephony\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('SalesDashboard'),
            'prefix'   => '<i class="fas fa-chart-line pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmsalesdashboard',
            'url'      => '/reedcrm/view/sales_dashboard.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'dashboard\', \'sales\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('DirectionDashboard'),
            'prefix'   => '<i class="fas fa-chess-king pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmdirectiondashboard',
            'url'      => '/reedcrm/view/direction_dashboard.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'dashboard\', \'direction\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('TelephonyDashboard'),
            'prefix'   => '<i class="fas fa-phone-volume pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmtelephonydashboard',
            'url'      => '/reedcrm/view/telephony_dashboard.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'dashboard\', \'telephony\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION CROSS-FUNCTIONAL TOOLS */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionTools',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-wrench pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_tools',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('PocketRecordings'),
            'prefix'   => '<i class="fas fa-microphone pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'pocketrecording',
            'url'      => '/reedcrm/view/pocketrecording/pocketrecording_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'pocketrecording\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'NewslettersMenu',
            'prefix'   => '<i class="fas fa-envelope-open-text pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'newsletter',
            'url'      => '/saturne/view/saturne_list.php?object_type=newsletter',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'newsletter\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm,fk_leftmenu=newsletter',
            'type'     => 'left',
            'titre'    => 'NewNewsletter',
            'prefix'   => '<i class="fas fa-plus pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'newsletter_new',
            'url'      => '/reedcrm/view/newsletter/newsletter_card.php?action=create',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'newsletter\', \'write\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('Map'),
            'prefix'   => '<i class="fas fa-map-marked-alt pictofixedwidth"></i>',
            'leftmenu' => 'map',
            'url'      => 'reedcrm/view/map.php?from_type=project',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'address\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('DataManagementMenu'),
            'prefix'   => '<i class="fas fa-cogs pictofixedwidth"></i>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'reedcrmtools',
            'url'      => '/reedcrm/view/reedcrmtools.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'adminpage\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* SECTION ADMINISTRATION : the configuration entries themselves are declared by Saturne at position 2000 and above */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=reedcrm',
            'type'     => 'left',
            'titre'    => 'MenuSectionAdministration',
            'prefix'   => '<span class="reedcrm-menu-section"><i class="fas fa-sliders-h pictofixedwidth"></i></span>',
            'mainmenu' => 'reedcrm',
            'leftmenu' => 'section_administration',
            'url'      => '',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1999,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'adminpage\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        /* ENTRIES ADDED TO OTHER MAIN MENUS */

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=ticket',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('TicketDashboard'),
            'prefix'   => '<i class="fas fa-chart-line pictofixedwidth"></i>',
            'mainmenu' => 'ticket',
            'leftmenu' => 'reedcrmticketdashboard',
            'url'      => '/reedcrm/view/ticket_dashboard.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'ticket\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'read\') && $user->hasRight(\'ticket\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        // The projects filling an opportunity when it is won
        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=project,fk_leftmenu=projects',
            'type'     => 'left',
            'titre'    => 'ProjectModelList',
            'prefix'   => '',
            'mainmenu' => 'project',
            'leftmenu' => 'projects_model',
            'url'      => '/reedcrm/view/project_model_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')',
            'perms'    => '$user->hasRight(\'projet\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=project,fk_leftmenu=projects',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('Map'),
            'prefix'   => '<i class="fas fa-map-marked-alt pictofixedwidth"></i>',
            'leftmenu' => 'map',
            'url'      => 'reedcrm/view/map.php?from_type=project',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'reedcrm\')',
            'perms'    => '$user->hasRight(\'reedcrm\', \'address\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=commercial,fk_leftmenu=propals',
            'type'     => 'left',
            'titre'    => 'Modèle de proposition',
            'prefix'   => '',
            'mainmenu' => 'commercial',
            'leftmenu' => 'propals_model',
            'url'      => '/reedcrm/view/propal_model_list.php',
            'langs'    => 'reedcrm@reedcrm',
            'position' => 11,
            'enabled'  => 'isModEnabled(\'propal\')',
            'perms'    => '$user->hasRight(\'propal\', \'lire\')',
            'target'   => '',
            'user'     => 0,
        ];

        // The entries follow the features turned off in the Modules page, a Saturne older than it leaves them all
        require_once __DIR__ . '/../../lib/reedcrm_features.lib.php';
        reedcrm_load_feature_engine();
        if (function_exists('saturne_feature_add_menu_conditions')) {
            $this->menu = saturne_feature_add_menu_conditions('reedcrm', $this->menu);
        }
    }

    /**
     * Function called when module is enabled
     * The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database
     * It also creates data directories
     *
     * @param  string    $options Options when enabling module ('', 'noboxes')
     * @return int                1 if OK, 0 if KO
     * @throws Exception
     */
    public function init($options = ''): int
    {
        global $conf, $langs, $user;

        // Saturne provides the functions used below : refuse the activation rather than a fatal error when it is missing
        if (!function_exists('saturne_load_langs')) {
            $this->error = $langs->trans('activateModuleDependNotSatisfied', $this->name, 'modSaturne', $this->name);
            return -1;
        }

        // Saturne ships separately: refuse one older than need_saturne_version, it lacks functions this release calls
        require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
        dol_include_once('/saturne/core/modules/modSaturne.class.php');
        $saturneVersion = class_exists('modSaturne') ? (new modSaturne($this->db))->version : '';
        if (versioncompare(explode('.', $saturneVersion), $this->need_saturne_version) < 0) {
            $langs->load('admin'); // activateModuleDependNotSatisfied, not loaded when the Saturne index page runs init()
            $this->error = $langs->trans('activateModuleDependNotSatisfied', $this->name, 'modSaturne >= ' . versiontostring($this->need_saturne_version) . ' (' . ($saturneVersion ?: '-') . ')', $this->name);
            return -1;
        }

        // Dolibarr runs init() before activating $this->depends : activate them first, the Pocket tabs below need isModEnabled() on them
        if (function_exists('saturne_activate_module_dependencies') && saturne_activate_module_dependencies($this) < 0) {
            return -1;
        }

        // Permissions
        $this->remove($options);

        // Load sql sub folders
        $sqlFolder = scandir(__DIR__ . '/../../sql');
        foreach ($sqlFolder as $subFolder) {
            if (!preg_match('/\./', $subFolder)) {
                $this->_load_tables('/reedcrm/sql/' . $subFolder . '/');
            }
        }

        // Create tables of module at module activation
        $result = $this->_load_tables('/reedcrm/sql/');
        if ($result < 0) {
            return -1; // Do not activate module if error 'not allowed' returned when loading module SQL queries (the _load_table run sql with run_sql with the error allowed parameter set to 'default')
        }

        // An entity already using ReedCRM keeps all its features, a new one starts with the essential ones
        if (function_exists('saturne_feature_choose') && saturne_feature_choose('reedcrm', getDolGlobalString('REEDCRM_VERSION') === '') < 0) {
            return -1;
        }

        dolibarr_set_const($this->db, 'REEDCRM_VERSION', $this->version, 'chaine', 0, '', $conf->entity);
        dolibarr_set_const($this->db, 'REEDCRM_DB_VERSION', $this->version, 'chaine', 0, '', $conf->entity);

        $commonExtraFieldsValue = ['entity' => 0, 'langfile' => 'reedcrm@reedcrm'];

        $extraFieldsArrays = [
            'commrelaunch'         => ['feature' => 'relaunch', 'Label' => 'CommercialsRelaunching', 'type' => 'text',   'length' => 2000, 'elementtype' => ['projet'], 'position' => $this->numero . 10, 'list' => 2, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')'],
            'commtask'             => ['feature' => 'opportunity', 'Label' => 'CommercialTask',         'type' => 'sellist',                  'elementtype' => ['projet'], 'position' => $this->numero . 20, 'list' => 4, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1, 'params' => ['projet_task:ref:rowid' => null]],
            'reedcrm_lastname'     => ['feature' => 'opportunity', 'Label' => 'LastName',               'type' => 'varchar', 'length' => 255, 'elementtype' => ['projet'], 'position' => $this->numero . 30, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'reedcrm_firstname'    => ['feature' => 'opportunity', 'Label' => 'FirstName',              'type' => 'varchar', 'length' => 255, 'elementtype' => ['projet'], 'position' => $this->numero . 40, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'reedcrm_website'      => ['feature' => 'opportunity', 'Label' => 'Website',                'type' => 'url',     'length' => 255, 'elementtype' => ['projet'], 'position' => $this->numero . 45, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'projectphone'         => ['feature' => 'opportunity', 'Label' => 'ProjectPhone',           'type' => 'phone',                    'elementtype' => ['projet'], 'position' => $this->numero . 50, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'reedcrm_email'        => ['feature' => 'opportunity', 'Label' => 'Email',                  'type' => 'email',                    'elementtype' => ['projet'], 'position' => $this->numero . 60, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'opporigin'            => ['feature' => 'opportunity', 'Label' => 'OpportunityOrigin',      'type' => 'sellist',                  'elementtype' => ['projet'], 'position' => $this->numero . 70, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1, 'params' => ['c_input_reason:code:rowid' => null]],
            'projectaddress'       => ['feature' => 'map', 'Label' => 'FavoriteAddress',        'type' => 'sellist',                  'elementtype' => ['projet'], 'position' => $this->numero . 80, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1, 'params' => ['reedcrm_address:name:rowid::((element_type:=:\'project\') AND (status:=:1))' => null], 'perms' => '$user->hasRight(\'reedcrm\', \'address\', \'write\')', 'moreparams' => ['css' => 'minwidth100 maxwidth300 widthcentpercentminusx']],
            'opprefusal'           => ['feature' => 'opportunity', 'Label' => 'RefusalReason',          'type' => 'sellist',                  'elementtype' => ['projet'], 'position' => $this->numero . 85, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1, 'params' => ['c_refusal_reason:ref:rowid' => null]],
            // Commercial status of the proposal, read by the lifecycle timeline (#1319: no longer declared since #438)
            'commstatus'           => ['feature' => 'proposal', 'Label' => 'CommercialStatus',       'type' => 'sellist',                  'elementtype' => ['propal'], 'position' => $this->numero . 89, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'propal\')', 'alwayseditable' => 1, 'params' => ['c_commercial_status:label:rowid' => null], 'help' => 'CommercialStatusHelp'],
            'commrefusal'          => ['feature' => 'proposal', 'Label' => 'RefusalReason',          'type' => 'sellist',                  'elementtype' => ['propal'], 'position' => $this->numero . 90, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'propal\')', 'alwayseditable' => 1, 'params' => ['c_refusal_reason:ref:rowid' => null]],

            'reedcrm_propal_label' => ['feature' => 'proposal', 'Label' => 'ReedCRMPropalLabel',     'type' => 'varchar', 'length' => 255, 'elementtype' => ['propal'], 'position' => $this->numero . 95, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'propal\')', 'alwayseditable' => 1],

            // Billing of the time of a ticket (#1242) : empty = the subscription credit first, then billed
            'reedcrm_billing'      => ['feature' => 'ticketfollowup', 'Label' => 'TicketMoneyBillingMode', 'type' => 'select',                  'elementtype' => ['ticket'], 'position' => $this->numero . 10, 'list' => 4, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'ticket\')', 'alwayseditable' => 1, 'params' => ['billable' => 'TicketMoneyBillingBillable', 'free' => 'TicketMoneyBillingFree'], 'help' => 'TicketMoneyBillingModeHelp'],
            'reedcrm_billing_note' => ['feature' => 'ticketfollowup', 'Label' => 'TicketMoneyFreeReason',  'type' => 'varchar', 'length' => 255, 'elementtype' => ['ticket'], 'position' => $this->numero . 20, 'list' => 4, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'ticket\')', 'alwayseditable' => 1],
            // Customer late in paying, ticket handled anyway (#1248) : date it was put under reserve, valid REEDCRM_TICKET_MONEY_RESERVE_DAYS days
            'reedcrm_reserve'      => ['feature' => 'ticketfollowup', 'Label' => 'TicketMoneyReserveSince', 'type' => 'datetime',               'elementtype' => ['ticket'], 'position' => $this->numero . 30, 'list' => 4, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'ticket\')', 'alwayseditable' => 1],

            // Origin of the third party (#1352), same dictionary as the opportunity and the proposal, filled by its first proposal holding one
            'reedcrm_origin'              => ['feature' => 'proposal', 'Label' => 'ThirdPartyOrigin', 'type' => 'sellist', 'elementtype' => ['societe'], 'position' => $this->numero . 20, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'societe\')', 'alwayseditable' => 1, 'help' => 'ThirdPartyOriginHelp', 'params' => ['c_input_reason:code:rowid' => null]],
            'notation_societe_contact'    => ['feature' => 'cardtools', 'Label' => 'NotationObjectContact', 'type' => 'text', 'elementtype' => ['societe'],     'position' => $this->numero . 10, 'list' => 5, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'societe\')',  'help' => 'NotationObjectContactHelp', 'moreparams' => ['csslist' => 'center']],
            'notation_facture_contact'    => ['feature' => 'cardtools', 'Label' => 'NotationObjectContact', 'type' => 'text', 'elementtype' => ['facture'],     'position' => $this->numero . 10, 'list' => 5, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',  'help' => 'NotationObjectContactHelp', 'moreparams' => ['csslist' => 'center']],
            'notation_facturerec_contact' => ['feature' => 'cardtools', 'Label' => 'NotationObjectContact', 'type' => 'text', 'elementtype' => ['facture_rec'], 'position' => $this->numero . 10, 'list' => 5, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')',  'help' => 'NotationObjectContactHelp', 'moreparams' => ['csslist' => 'center']],

            'reedcrm_relaunch_user' => ['feature' => 'recurringinvoice', 'Label' => 'ReedCRMRelaunchUser', 'type' => 'link', 'elementtype' => ['facture_rec'], 'position' => $this->numero . 20, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'invoice\')', 'alwayseditable' => 1, 'help' => 'ReedCRMRelaunchUserHelp', 'params' => ['User:user/class/user.class.php:0:(t.statut:=:1)' => null], 'moreparams' => ['css' => 'minwidth200 maxwidth300 widthcentpercentminusx', 'csslist' => 'tdoverflowmax125']],

            'address_status' => ['feature' => 'map', 'Label' => 'AddressStatus', 'type' => 'select', 'elementtype' => ['contact'], 'position' => $this->numero . 10, 'list' => 5, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'societe\')', 'params' => ['NotFound', 'Geolocated']],

            'reedcrm_gravityform'            => ['feature' => 'opportunity', 'Label' => 'ReedCRMGravityForm', 'type' => 'url',    'length' => 255, 'elementtype' => ['projet'],     'position' => $this->numero . 15, 'list' => 1, 'enabled' => 'isModEnabled(\'reedcrm\') && isModEnabled(\'project\')', 'alwayseditable' => 1],
            'reedcrm_gravityform_actioncomm' => ['feature' => 'opportunity', 'Label' => 'ReedCRMGravityForm', 'type' => 'select',              'elementtype' => ['actioncomm'], 'position' => $this->numero . 15, 'list' => 1, 'enabled' => 1, 'alwayseditable' => 1, 'params' => ['none' => 'None', 'contact_form' => 'ContactForm', 'opportunity_form' => 'OpportunityForm']],

            'reedcrm_status_object' => [
                'feature' => 'relaunch',
                'Label' => 'ReedCRMObjectStatus',
                'type' => 'select',
                'elementtype' => ['actioncomm'],
                'position' => $this->numero . 20,
                'list' => 1,
                'enabled' => 1,
                'alwayseditable' => 1,
                'params' => [
                    'project_draft'    => 'ProjectStatusDraft',
                    'project_valid'    => 'ProjectStatusValidated',
                    'project_closed'   => 'ProjectStatusClosed',
                    'propal_draft'     => 'PropalStatusDraft',
                    'propal_valid'     => 'PropalStatusValidated',
                    'propal_signed'    => 'PropalStatusSigned',
                    'propal_notsigned' => 'PropalStatusNotSigned',
                    'propal_billed'    => 'PropalStatusBilled'
                ]
            ]
        ];

        // A field follows the feature it is made for (ReedCRM > Modules), it keeps its values while it is hidden
        foreach ($extraFieldsArrays as $extraFieldKey => $extraField) {
            $extraFieldsArrays[$extraFieldKey]['enabled'] .= reedcrm_feature_condition($extraField['feature']);
        }

        saturne_manage_extrafields($extraFieldsArrays, $commonExtraFieldsValue);

        $objectsMetadata = saturne_get_objects_metadata();
        if (!empty($objectsMetadata)) {
            require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

            $extrafields = new ExtraFields($this->db);

            // Backward compatibility: remove deprecated extrafields
            if (!getDolGlobalInt('REEDCRM_DEPRECATED_EXTRAFIELDS_REMOVED')) {
                $extrafields->delete('vocal', 'projet');
                $extrafields->delete('contact_informations', 'projet');
                $extrafields->delete('description', 'projet');
                dolibarr_set_const($this->db, 'REEDCRM_DEPRECATED_EXTRAFIELDS_REMOVED', 1, 'integer', 0, '', $conf->entity);
            }

            foreach ($objectsMetadata as $objectType => $objectMetadata) {
                if ($objectType != 'project') {
                    // Backward compatibility
                    if ($objectType == 'entrepot') {
                        $objectType = 'warehouse';
                    }
                    $extrafields->delete($objectType . 'address', $objectMetadata['table_element']);
                }
            }
        }

        if (getDolGlobalInt('REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG') == 0) {
            require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

            $category = new Categorie($this->db);

            $category->label = $langs->transnoentities('CommercialRelaunching');
            $category->type  = 'actioncomm';
            $categoryID      = $category->create($user);

            // Only store a real id: create() returns a negative error code, and storing that would
            // make the "== 0" guard above never retry, leaving the tag permanently broken
            if ($categoryID > 0) {
                dolibarr_set_const($this->db, 'REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG', $categoryID, 'integer', 0, '', $conf->entity);
            }
        }

        if (getDolGlobalInt('REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG') == 0) {
            require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';

            $category = new Categorie($this->db);

            $category->label = $langs->transnoentities('CallReminderCategory');
            $category->type  = 'actioncomm';
            $categoryID      = $category->create($user);

            // Same as above: never store the negative error code create() returns on failure
            if ($categoryID > 0) {
                dolibarr_set_const($this->db, 'REEDCRM_ACTIONCOMM_CALL_REMINDER_TAG', $categoryID, 'integer', 0, '', $conf->entity);
            }
        }

        // Tag of the signed proposals still to bill, put on them from the setup, tab Proposals
        require_once __DIR__ . '/../../lib/reedcrm_propal_unbilled.lib.php';
        reedcrmPropalUnbilledGetTagID($this->db, $user);

        // Tag of the projects offered as templates when an opportunity is won
        require_once __DIR__ . '/../../lib/reedcrm_project_model.lib.php';
        reedcrm_project_model_get_tag_id($this->db, $user);

        if (getDolGlobalInt('REEDCRM_PROJECT_GEOLOC_TO_CONTACT_COMPAT') < 2) {
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
            require_once __DIR__ . '/../../class/geolocation.class.php';

            $geolocation  = new Geolocation($this->db);
            $geolocations = $geolocation->fetchAll('', '', 0, 0, ['customsql' => "element_type = 'project'"]);

            if (is_array($geolocations) && !empty($geolocations)) {
                foreach ($geolocations as $objGeoloc) {
                    $proj = new Project($this->db);
                    if ($proj->fetch($objGeoloc->fk_element) <= 0) {
                        continue;
                    }
                    $proj->fetch_optionals();

                    $firstname = trim($proj->array_options['options_reedcrm_firstname'] ?? '');
                    $lastname  = trim($proj->array_options['options_reedcrm_lastname'] ?? '');

                    if (empty($firstname) && empty($lastname)) {
                        $firstname = 'Address';
                        $lastname  = $proj->ref;
                    }

                    $osmData = $geolocation->getAddressFromLatLon((float)$objGeoloc->latitude, (float)$objGeoloc->longitude);

                    $contact            = new Contact($this->db);
                    $contact->firstname = $firstname;
                    $contact->lastname  = $lastname;
                    $contact->socid     = $proj->socid > 0 ? $proj->socid : 0;
                    $contact->phone_pro = $proj->array_options['options_projectphone'] ?? '';
                    $contact->email     = $proj->array_options['options_reedcrm_email'] ?? '';
                    $contact->url       = $proj->array_options['options_reedcrm_website'] ?? '';
                    $contact->address   = $osmData['display_name'] ?? '';
                    $contact->status    = 1;
                    $contactID = $contact->create($user);

                    if ($contactID > 0) {
                        // Move the geolocation from the project to the new contact
                        $objGeoloc->element_type = 'contact';
                        $objGeoloc->fk_element   = $contactID;
                        $objGeoloc->status     = (!empty($objGeoloc->latitude) && !empty($objGeoloc->longitude)) ? Geolocation::STATUS_GEOLOCATED : Geolocation::STATUS_NOTFOUND;
                        $objGeoloc->update($user);

                        // Once the position is there, the trigger of the link has nothing to search
                        $proj->add_contact($contactID, 'PROJECTADDRESS', 'external');
                    }
                }
            }

            dolibarr_set_const($this->db, 'REEDCRM_PROJECT_GEOLOC_TO_CONTACT_COMPAT', 2, 'integer', 0, '', $conf->entity);
        }

        if (getDolGlobalInt('REEDCRM_ADDRESS_BACKWARD_COMPATIBILITY') == 0) {
            require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
            require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
            require_once __DIR__ . '/../../class/geolocation.class.php';
            require_once __DIR__ . '/../../class/address.class.php';

            $contact     = new Contact($this->db);
            $category    = new Categorie($this->db);
            $address     = new ReedcrmAddress($this->db);
            $geolocation = new Geolocation($this->db);

            // Geolocated addresses: (0, 0) is the default, and west of Greenwich the longitude is negative
            $addresses = $address->fetchAll('', '', 0, 0, ['customsql' => ' status > 0 AND (latitude <> 0 OR longitude <> 0)']);
            // Nothing to migrate is done too: otherwise every init reloads the legacy class
            if (is_array($addresses) && empty($addresses)) {
                dolibarr_set_const($this->db, 'REEDCRM_ADDRESS_BACKWARD_COMPATIBILITY', 1, 'integer', 0, '', $conf->entity);
            }
            if (is_array($addresses) && !empty($addresses)) {
                $categoryId = saturne_create_category($langs->transnoentities('ProjectAddress'), 'contact', 0, '', '', $langs->transnoentities('ProjectAddress'));
                $category->fetch($categoryId);

                foreach ($addresses as $address) {
                    $contact->lastname   = $address->name;
                    $contact->address    = $address->address;
                    $contact->fk_project = $address->element_id;
                    $contact->fk_pays    = $address->fk_country;
                    $contact->zip        = $address->zip;
                    $contact->town       = $address->town;

                    $contactID = $contact->create($user);
                    $category->add_type($contact);

                    $geolocation->element_type = 'contact';
                    $geolocation->latitude     = $address->latitude;
                    $geolocation->longitude    = $address->longitude;
                    $geolocation->fk_element   = $contactID;
                    $geolocation->gis          = 'osm';
                    if ($address->latitude == 0 && $address->longitude == 0) {
                        $geolocation->status = Geolocation::STATUS_NOTFOUND;
                    } else {
                        $geolocation->status = Geolocation::STATUS_GEOLOCATED;
                    }

                    $contact->array_options['options_address_status'] = $geolocation->status;
                    $contact->updateExtraField('address_status');
                    $geolocation->create($user);
                }
                dolibarr_set_const($this->db, 'REEDCRM_ADDRESS_MAIN_CATEGORY', $categoryId, 'integer', 0, '', $conf->entity);
                dolibarr_set_const($this->db, 'REEDCRM_ADDRESS_BACKWARD_COMPATIBILITY', 1, 'integer', 0, '', $conf->entity);
            }
        }

        // The key is stored, not its translation: the documents block translates the label for
        // each viewer, a translated label would stay in the language of whoever enabled the module
        delDocumentModel('pdf_calllist_standard', 'calllist');
        addDocumentModel('pdf_calllist_standard', 'calllist', 'CallListPDF');

        // Backward compatibility: validate all call lists still having a provisional ref (PROV…)
        if (getDolGlobalInt('REEDCRM_CALL_LIST_PROV_REF_MIGRATED') == 0) {
            require_once __DIR__ . '/../../class/calllist.class.php';

            $callList  = new CallList($this->db);
            $callLists = $callList->fetchAll('', '', 0, 0, ['customsql' => "ref LIKE '(PROV%'"]);

            if (is_array($callLists) && !empty($callLists)) {
                foreach ($callLists as $objCallList) {
                    // validate() aborts when status is already validated: lists activated by the legacy
                    // code kept their (PROV…) ref with an active status, reset it in memory first
                    if ($objCallList->status != CallList::STATUS_DRAFT) {
                        $objCallList->status = CallList::STATUS_DRAFT;
                    }
                    $objCallList->validate($user, 1);
                }
            }

            dolibarr_set_const($this->db, 'REEDCRM_CALL_LIST_PROV_REF_MIGRATED', 1, 'integer', 0, '', $conf->entity);
        }

        // Backward compatibility: relaunch events raised by a cron job running in a language whose
        // file lacked the relaunch keys were saved with the raw key, write their texts again
        if (getDolGlobalInt('REEDCRM_TODO_RELAUNCH_LABELS_REPAIRED') == 0) {
            require_once __DIR__ . '/../../class/reedcrmtodocron.class.php';

            $todoCron = new ReedcrmTodoCron($this->db);
            if ($todoCron->repairUntranslatedRelaunchEvents() >= 0) {
                dolibarr_set_const($this->db, 'REEDCRM_TODO_RELAUNCH_LABELS_REPAIRED', 1, 'integer', 0, '', $conf->entity);
            }
        }

        // Backward compatibility: relaunch events used to be raised without any date, each one
        // takes the day it was raised. The cron jobs do the same on their next run
        require_once __DIR__ . '/../../class/reedcrmtodocron.class.php';

        $todoCron = new ReedcrmTodoCron($this->db);
        $todoCron->dateUndatedRelaunchEvents(REEDCRM_TODO_CODE_PROPAL_RELAUNCH);
        $todoCron->dateUndatedRelaunchEvents(REEDCRM_TODO_CODE_INVOICE_RELAUNCH);

        // Backward compatibility: an email sent from the card closes the relaunches of its object (#1651).
        // Those of the proposals and invoices sent by email less than the delay ago are closed now
        reedcrmTodoCloseMailedRelaunches($this->db, $user);

        // Ensure every active employee owns a default call list. External users (client contacts
        // holding a login) are skipped: nobody calls their list and they flood the PWA selector
        require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
        require_once __DIR__ . '/../../lib/reedcrm_call_list.lib.php';

        $userStatic = new User($this->db);
        $userStatic->fetchAll('', '', 0, 0, '(statut:=:1) AND (employee:=:1)', 'AND', true);
        if (!empty($userStatic->users)) {
            foreach ($userStatic->users as $targetUser) {
                reedcrm_get_or_create_user_default_call_list($this->db, $targetUser);
            }
        }

        // Show product/service description inline under each document line (quotes, orders, invoices, purchase orders, shipments; reception is handled by the ReedCRM JS hook).
        // Migration-safe: do not overwrite a deliberate non-default client choice (0 = Dolibarr default = unconfigured).
        if (getDolGlobalInt('PRODUIT_DESC_IN_FORM') <= 0) {
            dolibarr_set_const($this->db, 'PRODUIT_DESC_IN_FORM', '2', 'chaine', 0, '', $conf->entity);
        }

        // Pocket linked objects. Order matters: the constructor read the constants before _init()
        // wrote them, so the backward runs first and the tabs are rebuilt afterwards, from a fresh
        // descriptor that sees the final configuration.
        require_once __DIR__ . '/../../lib/reedcrm_pocketrecording.lib.php';
        reedcrm_pocket_run_linked_object_backward();

        // Jobs stored under a translated label take their key and lose their copies, before insert_cronjobs() looks for
        // them. A Saturne without the helper keeps the translated labels: the key would add a copy of each job
        if (function_exists('saturne_migrate_cronjob_labels')) {
            if (saturne_migrate_cronjob_labels($this) < 0) {
                return -1;
            }
        } else {
            foreach ($this->cronjobs as $key => $cronjob) {
                $this->cronjobs[$key]['label'] = $langs->transnoentities(preg_replace('/:.*$/', '', $cronjob['label']));
            }
        }

        $result = $this->_init([], $options);

        reedcrm_pocket_sync_linked_objects();

        // Files of the objects validated while they stayed under (PROVn) : moved back once the module is enabled, from
        // Home > Modules as well, where nothing else does it (Saturne#1939). A Saturne without the function leaves them
        if ($result > 0 && function_exists('saturne_recover_prov_directories')) {
            saturne_recover_prov_directories($this->name);
        }

        // Groups to put the new users in (#489), once _init() stored the rights of the module: created if missing, then
        // left to the users of the instance. A failure does not refuse the activation, the groups only save some setup
        if ($result > 0 && function_exists('saturne_create_default_user_groups')) {
            if (saturne_create_default_user_groups($this, $this->getDefaultUserGroups()) < 0) {
                dol_syslog(__METHOD__ . ' default user groups not created: ' . $this->error, LOG_ERR);
            }
        }

        return $result;
    }

    /**
     * Default user groups of ReedCRM and their rights, created on activation by saturne_create_default_user_groups()
     *
     * Sales: what a sales representative needs on their own records (third parties, contacts, proposals, opportunities,
     * events, call lists). Sales management: the same, plus the records of the whole team, validating and closing the
     * proposals, the exports and the team dashboards. The rights of the core are given by id, which never changes while
     * their names do (an instance migrated from an older Dolibarr keeps propale/cloturer for right 26); those of
     * ReedCRM by name, written again at each activation. A right of a disabled module does not exist and is skipped
     *
     * @return array Groups as saturne_create_default_user_groups() expects them
     */
    public function getDefaultUserGroups(): array
    {
        $salesRights = [
            // Third parties: read, create/modify; contacts: read, create/modify
            121, 122, 281, 282,
            // Commercial proposals: read, create/modify, send
            21, 22, 25,
            // Projects and opportunities the user is a contact of: read, create/modify
            41, 42,
            // Own events: read, create/modify, delete
            2401, 2402, 2403,
            // Tags: read
            241,
            ['reedcrm', 'read'],
            ['reedcrm', 'address', 'read'],
            ['reedcrm', 'address', 'write'],
            ['reedcrm', 'eventpro', 'read'],
            ['reedcrm', 'eventpro', 'write'],
            ['reedcrm', 'call_list', 'read'],
            ['reedcrm', 'call_list', 'write'],
            ['reedcrm', 'pocketrecording', 'read'],
            ['reedcrm', 'pocketrecording', 'write'],
            ['reedcrm', 'dashboard', 'sales']
        ];

        $salesManagementRights = array_merge($salesRights, [
            // All third parties, not only those of their sales representatives; export third parties and contacts
            262, 126, 286,
            // Commercial proposals: validate, close (signed or not), export
            24, 26, 28,
            // All projects and opportunities: read, create/modify; export
            141, 142, 45,
            // Events of others: read, create/modify; export
            2411, 2412, 2414,
            // Exports module: read, create/modify
            1201, 1202,
            ['reedcrm', 'address', 'delete'],
            ['reedcrm', 'eventpro', 'delete'],
            ['reedcrm', 'call_list', 'read_subordinates'],
            ['reedcrm', 'call_list', 'read_all'],
            ['reedcrm', 'call_list', 'delete'],
            ['reedcrm', 'pocketrecording', 'delete'],
            ['reedcrm', 'followup', 'read'],
            ['reedcrm', 'dashboard', 'sales_all'],
            ['reedcrm', 'dashboard', 'direction'],
            ['reedcrm', 'dashboard', 'telephony'],
            ['reedcrm', 'newsletter', 'read'],
            ['reedcrm', 'newsletter', 'write'],
            ['reedcrm', 'newsletter', 'send']
        ]);

        return [
            [
                'const'  => 'REEDCRM_USERGROUP_SALES',
                'label'  => 'ReedCRMUserGroupSales',
                'note'   => 'ReedCRMUserGroupSalesNote',
                'rights' => $salesRights
            ],
            [
                'const'  => 'REEDCRM_USERGROUP_SALES_MANAGEMENT',
                'label'  => 'ReedCRMUserGroupSalesManagement',
                'note'   => 'ReedCRMUserGroupSalesManagementNote',
                'rights' => $salesManagementRights
            ]
        ];
    }

    /**
     * Function called when module is disabled.
     * Remove from database constants, boxes and permissions from Dolibarr database.
     * Data directories are not deleted.
     *
     * @param  string $options Options when enabling module ('', 'noboxes').
     * @return int             1 if OK, 0 if KO.
     */
    public function remove($options = ''): int
    {
        $sql = [];
        return $this->_remove($sql, $options);
    }
}
