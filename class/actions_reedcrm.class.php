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
 * \file    class/actions_reedcrm.class.php
 * \ingroup reedcrm
 * \brief   ReedCRM hook overload.
 */

require_once __DIR__ . '/../lib/reedcrm_features.lib.php';

/**
 * Class ActionsReedcrm
 */
class ActionsReedcrm
{
    /**
     * @var DoliDB|null Database handler (null only when neither the hook manager nor the page has one).
     */
    public ?DoliDB $db = null;

    /**
     * @var string Error code (or message)
     */
    public string $error = '';

    /**
     * @var array Errors
     */
    public array $errors = [];

    /**
     * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
     */
    public array $results = [];

    /**
     * @var string String displayed by executeHook() immediately after return
     */
    public $resprints;

    /**
     * @var bool Module stylesheet already on the page. Static because the hook manager builds one instance per hook context
     */
    private static bool $mainCssLoaded = false;

    /**
     * @var bool Stylesheets of the project and proposal lists already printed in the page header
     */
    private static bool $listCssLoaded = false;

    /**
     * @var array<int,array{ref:string,subject:string}> Open tickets shown by the ticket list, by ID : their status badge opens the
     *                                                  quick close modal (#1287). Static for the same reason as above
     */
    private static array $ticketQuickCloseLines = [];

    /**
     * Constructor
     *
     * ReedCRM hooks the 'all' context, so this class is built in the hook contexts of every module, with the database
     * handler of their hook manager. A module that builds one without database handler must not end the page on a
     * TypeError: the handler of the page is used instead (#1506, same fix as Evarisk/Saturne#2124).
     *
     * @param DoliDB|null $db Database handler of the hook manager
     */
    public function __construct($db = null)
    {
        if (!$db instanceof DoliDB) {
            $db = $GLOBALS['db'] ?? null;
        }
        $this->db = $db instanceof DoliDB ? $db : null;
    }

    /**
     * Check the hook context against exact context names
     *
     * The context is a colon separated list of names, so a substring test on 'invoicelist'
     * or 'invoicereccard' also matches 'supplierinvoicelist' or 'supplierinvoicereccard'
     * and runs the code on a supplier object.
     *
     * The generic Saturne views suffix their own context ('projectlist_saturne'), where the
     * module behaves like on the native page, so the suffix is dropped before matching.
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @param  array $names      Context names to look for
     * @return bool              True when one of the names is one of the current contexts
     */
    protected function isContext(array $parameters, array $names): bool
    {
        $contexts = preg_replace('/_saturne$/', '', explode(':', $parameters['context'] ?? ''));

        return count(array_intersect($contexts, $names)) > 0;
    }

    /**
     * Offer the tag column in the native lists of third parties, contacts and projects (#353)
     *
     * Called by doActions, which runs once the columns are built and before the selection of the user is applied: Dolibarr
     * 23 has no completeArrayFields hook in the lists of contacts and projects
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return void
     */
    protected function addListTagsColumn(array $parameters): void
    {
        global $arrayfields, $langs, $user;

        require_once __DIR__ . '/../lib/reedcrm_list_tags.lib.php';

        $sources = reedcrm_list_tags_sources(explode(':', $parameters['context'] ?? ''), GETPOST('type', 'alpha'));
        if (!empty($sources) && is_array($arrayfields) && reedcrm_list_tags_allowed($user) && reedcrm_feature_enabled('cardtools')) {
            $arrayfields[REEDCRM_LIST_TAGS_KEY] = ['label' => $langs->trans('Categories'), 'checked' => '1', 'enabled' => '1', 'position' => 999];
        }
    }

    /**
     * Get the tags to show in the current native list of third parties, contacts or projects (#353)
     *
     * @param  array                                $parameters Hook metadatas (context, etc...)
     * @return array<string, array<string, string>>             Tags of the list by alias, empty when it has no tag column or the column is hidden
     */
    protected function getShownListTags(array $parameters): array
    {
        // The core passes no column to printFieldListSelect: they are read from the list page, which runs in the global scope
        global $arrayfields;

        require_once __DIR__ . '/../lib/reedcrm_list_tags.lib.php';

        $columns = $parameters['arrayfields'] ?? $arrayfields;
        if (empty($columns[REEDCRM_LIST_TAGS_KEY]['checked'])) {
            return [];
        }

        return reedcrm_list_tags_sources(explode(':', $parameters['context'] ?? ''), GETPOST('type', 'alpha'));
    }

    /**
     * Whether the page is the native ticket list (alone, or the Tickets tab of a third party or of a project), shown as a
     * table to a user allowed to close tickets : the status badge of an open ticket then opens the quick close modal (#1287)
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return bool              True when the open tickets of the list can be closed from it
     */
    protected function isTicketQuickCloseList(array $parameters): bool
    {
        global $user;

        if (!$this->isContext($parameters, ['ticketlist', 'thirdpartyticket', 'projectticket']) || GETPOST('mode', 'alpha') === 'kanban' || !reedcrm_feature_enabled('ticketfollowup')) {
            return false;
        }

        require_once __DIR__ . '/../lib/reedcrm_ticket_quick_close.lib.php';

        return reedcrm_ticket_user_can_close($user);
    }

    /**
     * Whether the page is a list of projects or proposals ReedCRM completes: its own ones, and the Dolibarr ones while a
     * feature adds something to them
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return bool              True when the list needs the scripts and the stylesheets of the module
     */
    protected function isCompletedList(array $parameters): bool
    {
        return $this->isContext($parameters, ['projectlist', 'propallist'])
            && (strpos($parameters['context'], '_saturne') !== false || reedcrm_feature_enabled('opportunity') || reedcrm_feature_enabled('relaunch'));
    }

    /**
     * Overload the menuLeftMenuItems hook to inject our custom menu entries
     *
     * @param array $parameters
     * @param CommonObject $object
     * @param string|null $action
     * @param HookManager $hookmanager
     * @return int
     */
    public function menuLeftMenuItems(array $parameters, &$object, ?string &$action, $hookmanager)
    {
        global $langs, $user;

        // Check if we are building the commercial menu (which includes proposals)
        if (isset($parameters['mainmenu']) && $parameters['mainmenu'] == 'commercial') {
            if (isModEnabled('category') && getDolGlobalString('CATEGORY_EDIT_IN_MENU_NOT_IN_POPUP') && reedcrm_feature_enabled('proposal')) {
                require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
                $tmpcat = new Categorie($this->db);
                $type_id = isset($tmpcat->MAP_ID[Categorie::TYPE_PROPOSAL]) ? $tmpcat->MAP_ID[Categorie::TYPE_PROPOSAL] : 23;
                
                $langs->load('categories');
                
                // $object contains the $menu_array because it is passed as the 3rd argument in executeHooks
                if (is_array($object)) {
                    // Find the position of the last 'propals' menu item to insert after it
                    $insert_idx = -1;
                    $i = 0;
                    foreach ($object as $idx => $m) {
                        if (isset($m['leftmenu']) && $m['leftmenu'] == 'propals') {
                            $insert_idx = $i;
                        }
                        $i++;
                    }
                    
                    $new_item = array(
                        'url' => '/categories/categorie_list.php?mainmenu=commercial&leftmenu=propals_tags&type='.$type_id,
                        'titre' => $langs->trans('Categories'),
                        'level' => 1,
                        'enabled' => $user->hasRight('categorie', 'lire'),
                        'perms' => '1',
                        'target' => '',
                        'mainmenu' => 'commercial',
                        'leftmenu' => 'propals_tags',
                        'position' => 101,
                        'prefix' => ''
                    );
                    
                    if ($insert_idx >= 0) {
                        // Insert after the last propals item
                        array_splice($object, $insert_idx + 1, 0, array($new_item));
                    } else {
                        // Append if not found
                        $object[] = $new_item;
                    }
                    
                    $this->results = $object;
                    return 1; // Return 1 to replace the menu array
                }
            }
        }

        // Tickets menu : "List" and "My tickets" open the money list, the native list stays one click away (#1242)
        if (($parameters['mainmenu'] ?? '') === 'ticket' && is_array($object) && getDolGlobalInt('REEDCRM_TICKET_MONEY_MENU', 1)
            && reedcrm_feature_enabled('ticketfollowup') && $user->hasRight('reedcrm', 'read') && $user->hasRight('ticket', 'read')) {
            $langs->load('reedcrm@reedcrm');

            $items = [];
            foreach ($object as $item) {
                $leftmenu = $item['leftmenu'] ?? '';
                if ($leftmenu === 'ticketlist') {
                    $native = $item;

                    $item['url']   = '/reedcrm/view/ticket_money.php?mainmenu=ticket&leftmenu=ticketlist';
                    $item['titre'] = $langs->trans('TicketMoneyMenuList');
                    $items[]       = $item;

                    $native['leftmenu'] = 'ticketlistfull';
                    $native['titre']    = $langs->trans('TicketMoneyFullList');
                    $native['position'] = ($native['position'] ?? 0) + 1;
                    $items[]            = $native;
                    continue;
                }
                if ($leftmenu === 'ticketmy') {
                    $item['url'] = '/reedcrm/view/ticket_money.php?mode=mine&mainmenu=ticket&leftmenu=ticketmy';
                    $items[]     = $item;

                    // Tech view (#1250) : what to do first, what to bill at the end of the month
                    $tech             = $item;
                    $tech['url']      = '/reedcrm/view/ticket_tech.php?mainmenu=ticket&leftmenu=tickettech';
                    $tech['titre']    = $langs->trans('TicketTechMenu');
                    $tech['leftmenu'] = 'tickettech';
                    $tech['position'] = ($item['position'] ?? 0) + 1;
                    $items[]          = $tech;
                    continue;
                }
                $items[] = $item;
            }

            $this->results = $items;
            return 1;
        }

        // ReedCRM menu : one entry per import tag shown from the import history, right after the import entry (#343)
        if (($parameters['mainmenu'] ?? '') === 'reedcrm' && is_array($object) && getDolGlobalString('REEDCRM_IMPORT_MENU_TAGS')
            && isModEnabled('project') && isModEnabled('category') && $user->hasRight('reedcrm', 'read') && $user->hasRight('projet', 'lire') && reedcrm_feature_enabled('opportunity')) {
            require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

            // Without the right on the import page its entry may be missing, the tags then follow the opportunities
            $anchor   = 0;
            $position = 0;
            $entries  = [];
            foreach ($object as $entry) {
                $entries[] = $entry;
                if (in_array($entry['leftmenu'] ?? '', ['opportunities', 'opportunitiesimport'], true)) {
                    $anchor   = count($entries);
                    $position = $entry['position'] ?? 0;
                }
            }

            $tags  = $anchor > 0 ? reedcrm_get_import_menu_tags() : [];
            $items = [];
            foreach ($tags as $tagId => $tagLabel) {
                $items[] = [
                    'url'      => '/saturne/view/saturne_list.php?object_type=project&search_usage_opportunity=1&search_category_project_list[]=' . $tagId . '&mainmenu=reedcrm&leftmenu=importtag' . $tagId,
                    'titre'    => '<i class="fas fa-tag pictofixedwidth"></i>' . dol_escape_htmltag($tagLabel),
                    'level'    => 1,
                    'enabled'  => 1,
                    'perms'    => '1',
                    'target'   => '',
                    'mainmenu' => 'reedcrm',
                    'leftmenu' => 'importtag' . $tagId,
                    'position' => $position,
                    'prefix'   => ''
                ];
            }

            if (!empty($items)) {
                array_splice($entries, $anchor, 0, $items);
                $this->results = $entries;
                return 1;
            }
        }

        return 0;
    }

    /**
     *  Overloading the addMoreBoxStatsCustomer function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @param  string|null  $action     Current action (if set). Generally create or edit or null
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function addMoreBoxStatsCustomer(array $parameters, CommonObject $object, ?string $action): int
    {
        global $conf, $langs, $user;

        // Do something only for the current context
        if (strpos($parameters['context'], 'thirdpartycomm') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne') && reedcrm_feature_enabled('opportunity')) {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
                dol_include_once('/saturne/lib/object.lib.php');

                $projects    = saturne_fetch_all_object_type('Project', '', '', 0, 0, ['customsql' => 't.fk_soc = ' . $object->id]);
                $projectData = [
                    'total_opp_amount' => 0,
                    'total_opp_weighted_amount' => 0,
                ];
                if (is_array($projects) && !empty($projects)) {
                    foreach ($projects as $project) {
                        $projectData['total_opp_amount'] += $project->opp_amount;
                        $projectData['total_opp_weighted_amount'] += $project->opp_amount * $project->opp_percent / 100;
                    }
                }

                // Project box opportunity amount
                $boxTitle = $langs->transnoentities('OpportunityAmount');
                $link = DOL_URL_ROOT . '/projet/list.php?socid=' . $object->id;
                $boxStat = '<a href="' . $link . '" class="boxstatsindicator thumbstat nobold nounderline">';
                $boxStat .= '<div class="boxstats" title="' . dol_escape_htmltag($boxTitle) . '">';
                $boxStat .= '<span class="boxstatstext">' . img_object('', 'project') . ' <span>' . $boxTitle . '</span></span><br>';
                $boxStat .= '<span class="boxstatsindicator">' . price($projectData['total_opp_amount'], 1, $langs, 1, 0, -1, $conf->currency) . '</span>';
                $boxStat .= '</div>';
                $boxStat .= '</a>';

                // Project box opportunity weighted amount
                $boxTitle = $langs->transnoentities('OpportunityWeightedAmount');
                $boxStat .= '<a href="' . $link . '" class="boxstatsindicator thumbstat nobold nounderline">';
                $boxStat .= '<div class="boxstats" title="' . dol_escape_htmltag($boxTitle) . '">';
                $boxStat .= '<span class="boxstatstext">' . img_object('', 'project') . ' <span>' . $boxTitle . '</span></span><br>';
                $boxStat .= '<span class="boxstatsindicator">' . price($projectData['total_opp_weighted_amount'], 1, $langs, 1, 0, -1, $conf->currency) . '</span>';
                $boxStat .= '</div>';
                $boxStat .= '</a>';

                $this->resprints = $boxStat;
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the tabContentViewThirdparty function : what is going on with the third party, under the banner of its
     * card: open proposals, projects in progress and what was said in the last relaunches
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     Third party
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function tabContentViewThirdparty(array $parameters, CommonObject $object, ?string $action): int
    {
        global $langs, $user;

        // An external user reads his own card, not what is said about him
        if (!$this->isContext($parameters, ['thirdpartycard']) || empty($object->id) || !empty($user->socid) || !$user->hasRight('reedcrm', 'read') || !reedcrm_feature_enabled('cardtools')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/reedcrm_thirdparty_overview.lib.php';
        $langs->loadLangs(['reedcrm@reedcrm', 'propal', 'projects']);

        $overview = reedcrm_get_thirdparty_overview($this->db, $user, (int) $object->id);

        // Nothing at all, on a supplier for instance: no empty block at the top of the card
        if (!empty($overview['proposals']['count']) || !empty($overview['projects']['count']) || !empty($overview['relaunches'])) {
            require __DIR__ . '/../core/tpl/reedcrm_thirdparty_overview.tpl.php';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     *  Overloading the addMoreRecentObjects function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @param  string|null  $action     Current action (if set). Generally create or edit or null
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function addMoreRecentObjects(array $parameters, CommonObject $object, ?string $action): int
    {
        global $conf, $db, $langs, $user;

        // Do something only for the current context
        if (strpos($parameters['context'], 'thirdpartycomm') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne') && reedcrm_feature_enabled('opportunity')) {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
                dol_include_once('/saturne/lib/object.lib.php');

                $projects = saturne_fetch_all_object_type('Project', 'DESC', 'datec', 0, 0, ['customsql' => 't.fk_soc = ' . $object->id]);
                if (is_array($projects) && !empty($projects)) {
                    $countProjects = 0;
                    $nbProjects    = count($projects);
                    $maxList       = $conf->global->MAIN_SIZE_SHORTLIST_LIMIT;

                    $out = '<div class="div-table-responsive-no-min">';
                    $out .= '<table class="noborder centpercent lastrecordtable">';

                    $out .= '<tr class="liste_titre">';
                    $out .= '<td colspan="4"><table class="nobordernopadding centpercent"><tr>';
                    $out .= '<td>' . $langs->trans('LastProjects', ($nbProjects <= $maxList ? '' : $maxList)) . '</td>';
                    $out .= '<td class="right"><a class="notasortlink" href="' . DOL_URL_ROOT . '/projet/list.php?socid=' . $object->id . '">' . $langs->trans('AllProjects') . '<span class="badge marginleftonlyshort">' . $nbProjects .'</span></a></td>';
                    $out .= '<td class="right" style="width: 20px;"><a href="' . DOL_URL_ROOT . '/projet/stats/index.php?socid=' . $object->id . '">' . img_picto($langs->trans('Statistics'), 'stats') . '</a></td>';
                    $out .= '</tr></table></td>';
                    $out .= '</tr>';

                    foreach ($projects as $project) {
                        if ($countProjects == $maxList) {
                            break;
                        } else {
                            $countProjects++;
                        }
                        $out .= '<tr class="oddeven">';
                        $out .= '<td class="nowraponall">';
                        $out .= $project->getNomUrl(1);
                        // Preview
                        $filedir = $conf->projet->multidir_output[$project->entity] . '/' . dol_sanitizeFileName($project->ref);
                        $fileList = null;
                        if (!empty($filedir)) {
                            $fileList = dol_dir_list($filedir, 'files', 0, '', '(\.meta|_preview.*.*\.png)$', 'date', SORT_DESC);
                        }
                        if (is_array($fileList) && !empty($fileList)) {
                            // Defined relative dir to DOL_DATA_ROOT
                            $relativedir = '';
                            if ($filedir) {
                                $relativedir = preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $filedir);
                                $relativedir = preg_replace('/^\//', '', $relativedir);
                            }
                            // Get list of files stored into database for same relative directory
                            if ($relativedir) {
                                completeFileArrayWithDatabaseInfo($fileList, $relativedir);
                                if (!empty($sortfield) && !empty($sortorder)) {	// If $sortfield is for example 'position_name', we will sort on the property 'position_name' (that is concat of position+name)
                                    $fileList = dol_sort_array($fileList, $sortfield, $sortorder);
                                }
                            }
                            require_once DOL_DOCUMENT_ROOT . '/core/class/html.formfile.class.php';

                            $formfile = new FormFile($db);

                            $relativepath = dol_sanitizeFileName($project->ref) . '/' . dol_sanitizeFileName($project->ref) . '.pdf';
                            $out .= $formfile->showPreview($fileList, $project->element, $relativepath);
                        }
                        $out .= '</td><td class="right" style="width: 80px;">' . dol_print_date($project->datec, 'day') . '</td>';
                        $out .= '<td class="right" style="min-width: 60px;">' . price($project->budget_amount) . '</td>';
                        $out .= '<td class="right" style="min-width: 60px;" class="nowrap">' . $project->LibStatut($project->fk_statut, 5) . '</td></tr>';
                    }

                    $out .= '</table>';
                    $out .= '</div>';

                    $this->resprints = $out;
                }
            }

            // Latest newsletters received by the third party, beside its latest objects
            $this->resprints .= $this->getNewsletterReceivedBlock($object);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Block "Latest newsletters" of the commercial card of a third party: its last mails, a link to its "Newsletters"
     * tab. Nothing without the right to read the newsletters or without any mail
     *
     * @param  CommonObject $object Third party
     * @return string               HTML
     */
    protected function getNewsletterReceivedBlock(CommonObject $object): string
    {
        global $langs, $user;

        if (!reedcrm_feature_enabled('newsletter') || !$user->hasRight('reedcrm', 'newsletter', 'read') || empty($object->id)) {
            return '';
        }

        require_once __DIR__ . '/reedcrmnewsletter.class.php';
        require_once __DIR__ . '/../lib/reedcrm_newsletter.lib.php';
        $langs->load('reedcrm@reedcrm');

        $isThirdparty  = true;
        $received      = reedcrm_newsletter_fetch_received($this->db, 'thirdparty', (int) $object->id, 5);
        $receivedCount = reedcrm_newsletter_count_received($this->db, 'thirdparty', (int) $object->id);
        if ($receivedCount === 0) {
            return '';
        }
        $subscription         = null;
        $unsubscribedContacts = [];
        $permissiontoadd      = $user->hasRight('reedcrm', 'newsletter', 'write');
        $pageUrl              = dol_buildpath('/reedcrm/view/newsletter/newsletter_received.php', 1) . '?socid=' . ((int) $object->id);
        $compact              = true;

        ob_start();
        require __DIR__ . '/../core/tpl/newsletter/newsletter_received.tpl.php';

        return (string) ob_get_clean();
    }

    /**
     *  Overloading the addMoreActionsButtons function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     The object to process (an invoice if you are in invoice module, a propale in propale's module, etc...)
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function addMoreActionsButtons(array $parameters, CommonObject $object): int
    {
        // ReedCRM: on the validated Reception card, the core line view renders only the empty line
        // description and exposes no per-line hook, so the product description never shows. We inject it
        // client-side from a data-island computed here. (Shipment already shows it natively via the order line.)
        if (strpos($parameters['context'], 'receptioncard') !== false && reedcrm_feature_enabled('cardtools')) {
            $this->printLineProductDescriptions($object);
        }

        // Project card: proposal made from a template. The core builds its "Create" dropdown with no hook, the
        // entry is printed hidden and the script moves it on top of the dropdown, next to the proposal entry
        if ($this->isContext($parameters, ['projectcard']) && !empty($object->id) && isModEnabled('propal') && $this->isPropalModelCreationOffered()) {
            global $langs;

            $langs->load('reedcrm@reedcrm');

            $url  = DOL_URL_ROOT . '/comm/propal/card.php?action=create&projectid=' . ((int) $object->id) . '&socid=' . ((int) $object->socid) . '&reedcrm_choose_model=1';
            $url .= '&backtopage=' . urlencode($_SERVER['PHP_SELF'] . '?id=' . ((int) $object->id));
            print dolGetButtonAction('', $langs->trans('PropalModelCreateFromProject'), 'default', $url, '', 1, ['attr' => ['class' => 'reedcrm-propal-model-create hidden']]);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Check whether the current user can create a proposal from a template, and there is one to create it from
     *
     * @return bool True when a proposal can be created from a template
     */
    private function isPropalModelCreationOffered(): bool
    {
        global $user;

        if (!$user->hasRight('propal', 'creer') || !reedcrm_feature_enabled('proposal')) {
            return false;
        }

        require_once __DIR__ . '/../lib/reedcrm_propal_model.lib.php';

        return !empty(reedcrm_propal_model_get_select_options($this->db));
    }

    /**
     * Print the opportunity chain bar once at the top of the standard project Overview tab
     * (projet/element.php). The core hook fires once per referent type in a loop, so a static
     * guard emits the bar only once. Returns 0 (we add output, never replace the default rendering).
     *
     * @param  array        $parameters Hook metadata (context, ...)
     * @param  CommonObject $object     The project currently displayed
     * @return int
     */
    public function printOverviewProfit(array $parameters, CommonObject $object): int
    {
        global $conf, $langs;

        static $done = false;
        if ($done || strpos($parameters['context'], 'projectOverview') === false || !reedcrm_feature_enabled('opportunity')) {
            return 0;
        }
        if (empty($object->id)) {
            return 0;
        }
        $done = true;

        require_once __DIR__ . '/../lib/reedcrm.lib.php';
        $reedcrmChainDocs = reedcrm_get_pwa_projects_documents([$object->id]);
        $chainBarDocs     = $reedcrmChainDocs[$object->id] ?? [];

        print reedcrm_chain_bar_assets();
        include __DIR__ . '/../core/tpl/frontend/reedcrm_opportunity_chain_bar.tpl.php';

        return 0;
    }

    /**
     * Emit a JSON data-island { productId: htmlDescription } and load the JS that injects each
     * product/service description under its line, on the validated Reception card. Pure-module
     * workaround: that core view renders only the (empty) line description and exposes no
     * per-line hook, so the DOM is augmented client-side.
     *
     * @param  CommonObject $object Reception currently displayed
     * @return void
     */
    private function printLineProductDescriptions(CommonObject $object): void
    {
        if (empty($object->lines) || !is_array($object->lines)) {
            return;
        }

        // Distinct predefined products on the document
        $productIds = [];
        foreach ($object->lines as $line) {
            if (!empty($line->fk_product) && $line->fk_product > 0) {
                $productIds[(int) $line->fk_product] = (int) $line->fk_product;
            }
        }
        if (empty($productIds)) {
            return;
        }

        // Single query (no N+1) to fetch each product description
        $descriptions = [];
        $sql  = 'SELECT rowid, description FROM ' . MAIN_DB_PREFIX . 'product';
        $sql .= ' WHERE rowid IN (' . implode(',', array_keys($productIds)) . ')';
        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $desc = trim((string) $obj->description);
                if ($desc !== '') {
                    // Render like the native template so the output matches the other document types
                    $descriptions[(int) $obj->rowid] = dol_htmlentitiesbr($desc);
                }
            }
            $this->db->free($resql);
        }
        if (empty($descriptions)) {
            return;
        }

        // Data only (JSON, escaped so it is safe inside a <script> tag) + targeted JS load
        $json = json_encode($descriptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        print "\n" . '<script type="application/json" id="reedcrm-linedesc-data">' . $json . '</script>' . "\n";
        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
        print '<script src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_line_description.js') . '"></script>' . "\n";
    }

    /**
     * Overloading the doActions function : replacing the parent's function with the one below
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     Current object
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function doActions(array $parameters, $object, ?string $action): int
    {
        $this->addListTagsColumn($parameters);

        // "I just hung up" button of the cards linked to Pocket: the last recording is imported and
        // attached here, then the card is reloaded so a refresh never replays the import.
        if ($action == 'add_pocket_hangup' && is_object($object) && !empty($object->id)) {
            global $langs, $user;

            require_once __DIR__ . '/../lib/reedcrm_pocketrecording.lib.php';

            $objectMetadata = reedcrm_pocket_get_object_metadata_from_card_context($parameters['context']);

            if (!empty($objectMetadata['link_name']) && reedcrm_pocket_can_hangup()) {
                $langs->load('reedcrm@reedcrm');

                reedcrm_pocket_process_hangup($object, $objectMetadata['link_name'], $user);

                header('Location: ' . reedcrm_pocket_url_without_action());
                exit;
            }
        }

        // "Empty fields on the cards" preference, saved from the display setup of a user.
        // The page saves its own parameters afterwards, so the hook only adds ours and returns 0.
        // Without its field on the page, the preference would be emptied
        if (strpos($parameters['context'], 'userihm') !== false && $action == 'update' && !GETPOST('cancel') && reedcrm_feature_enabled('cardtools')) {
            global $conf, $user;

            require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

            $editedId     = is_object($object) ? (int) $object->id : 0;
            $caneditfield = (($user->id == $editedId && $user->hasRight('user', 'self', 'write'))
                || ($user->id != $editedId && $user->hasRight('user', 'user', 'write')));

            if ($editedId > 0 && ($caneditfield || !empty($user->admin))) {
                $mode = GETPOST('check_REEDCRM_CARD_FIELDS_DISPLAY') === 'on' ? GETPOST('REEDCRM_CARD_FIELDS_DISPLAY', 'aZ09') : '';

                // Only "filled" is worth storing : an empty value deletes the parameter, and the
                // user falls back on the default of the module, every field shown
                dol_set_user_param($this->db, $conf, $object, ['REEDCRM_CARD_FIELDS_DISPLAY' => ($mode === 'filled' ? 'filled' : '')]);
            }
        }

        // Proposal created from a template picked on the creation form: the template becomes the origin of the
        // proposal, whose lines the core copies after creating it from what was typed in the form. Only a template
        // is copied, the id is posted by the form. The form offers no template to a proposal made from another object
        global $origin, $originid;
        if ($this->isContext($parameters, ['propalcard']) && $action == 'add' && GETPOSTINT('reedcrm_propal_model') > 0 && empty($origin)) {
            global $langs;

            require_once __DIR__ . '/../lib/reedcrm_propal_model.lib.php';

            if (array_key_exists(GETPOSTINT('reedcrm_propal_model'), reedcrm_propal_model_get_select_options($this->db))) {
                $origin   = 'propal';
                $originid = GETPOSTINT('reedcrm_propal_model');
            } else {
                $langs->load('reedcrm@reedcrm');
                setEventMessages($langs->trans('PropalModelNotFound'), [], 'warnings');
            }
        }

        // Creation form of a proposal: its origin is the one of the opportunity, otherwise of the third party (#1352).
        // The core only fills the field from the request, the default is passed to it that way
        if ($this->isContext($parameters, ['propalcard']) && $action == 'create' && !GETPOSTISSET('demand_reason_id') && reedcrm_feature_enabled('proposal')) {
            require_once __DIR__ . '/../lib/reedcrm_origin.lib.php';

            $projectId     = GETPOSTINT('projectid') > 0 ? GETPOSTINT('projectid') : (GETPOST('origin', 'aZ09') == 'project' ? GETPOSTINT('originid') : 0);
            $defaultOrigin = reedcrm_origin_get_default($this->db, $projectId, GETPOSTINT('socid'));
            if ($defaultOrigin > 0) {
                $_GET['demand_reason_id'] = $defaultOrigin;
            }
        }

        // Deleting projects, from their card or in mass from the list. Dolibarr announces that their tasks
        // and time spent go with them, yet refuses, without a message, to delete a task holding time spent:
        // the commercial follow-up task ReedCRM creates and logs time on blocked every project deletion
        global $user;
        $deletedProjectIds = [];
        if (strpos($parameters['context'], 'projectcard') !== false && $action == 'confirm_delete' && GETPOST('confirm', 'alpha') == 'yes' && is_object($object)) {
            $deletedProjectIds = [(int) $object->id];
        } elseif (strpos($parameters['context'], 'projectlist') !== false && (GETPOST('massaction', 'alpha') == 'delete' || ($action == 'delete' && GETPOST('confirm', 'alpha') == 'yes'))) {
            $deletedProjectIds = GETPOST('toselect', 'array');
        }
        if (!empty($deletedProjectIds) && $user->hasRight('projet', 'supprimer')) {
            require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
            reedcrm_delete_projects_time_spent($this->db, $deletedProjectIds);
        }

        // Money banner of the ticket card (#1242) : quick time, billing mode of the ticket
        if ($this->isContext($parameters, ['ticketcard']) && $object instanceof Ticket && !empty($object->id)
            && in_array($action, ['reedcrm_money_time', 'reedcrm_money_billing', 'reedcrm_money_confirm_free', 'reedcrm_money_reserve', 'reedcrm_money_unreserve'], true)) {
            global $langs, $user;

            $langs->load('reedcrm@reedcrm');
            if (GETPOST('token', 'alpha') !== currentToken()) {
                accessforbidden('Bad value for CSRF token');
            }

            $redirect = DOL_URL_ROOT . '/ticket/card.php?id=' . ((int) $object->id) . '#reedcrm-ticket-money';
            if (!$user->hasRight('ticket', 'write')) {
                setEventMessages($langs->trans('NotEnoughPermissions'), [], 'errors');
            } elseif (in_array($action, ['reedcrm_money_reserve', 'reedcrm_money_unreserve'], true)) {
                require_once __DIR__ . '/reedcrmticketmoney.class.php';

                // Customer late in paying (#1248) : handle the ticket anyway for a while, or send it back to the chasing
                $money = new ReedcrmTicketMoney($this->db);
                $on    = $action === 'reedcrm_money_reserve';
                if ($money->setReserve($user, $object, $on) > 0) {
                    setEventMessages($on ? $langs->trans('TicketMoneyReserveSaved', $object->ref, dol_print_date(dol_now() + ReedcrmTicketMoney::getReserveDays() * 86400, 'day')) : $langs->trans('TicketMoneyReserveRemoved', $object->ref), []);
                } else {
                    setEventMessages($money->error, $money->errors, 'errors');
                }
            } elseif ($action === 'reedcrm_money_time') {
                require_once __DIR__ . '/../lib/reedcrm_ticket_time.lib.php';

                $minutes = GETPOSTINT('minutes');
                $error   = reedcrm_ticket_log_time($this->db, $user, $object, $minutes, '');
                if ($error === '') {
                    setEventMessages($langs->trans('TicketMoneyTimeLogged', $minutes), []);
                } else {
                    setEventMessages($error, [], 'errors');
                }
            } elseif ($action !== 'reedcrm_money_confirm_free' || GETPOST('confirm', 'alpha') === 'yes') {
                require_once __DIR__ . '/reedcrmticketmoney.class.php';

                $mode = $action === 'reedcrm_money_confirm_free' ? ReedcrmTicketMoney::BILLING_FREE : GETPOST('mode', 'aZ09');
                $note = trim(GETPOST('reedcrm_billing_note', 'alphanohtml'));
                // A free ticket is money given away : the reason is what makes it a decision and not an oversight
                if ($mode === ReedcrmTicketMoney::BILLING_FREE && $note === '') {
                    setEventMessages($langs->trans('TicketMoneyFreeNeedsReason'), [], 'errors');
                } else {
                    $money = new ReedcrmTicketMoney($this->db);
                    if ($money->setBillingMode($user, $object, $mode, $note) > 0) {
                        setEventMessages($langs->trans('TicketMoneyBillingSaved'), []);
                    } else {
                        setEventMessages($money->error, $money->errors, 'errors');
                    }
                }
            }

            header('Location: ' . $redirect);
            exit;
        }

        // Auto-log time when a ticket message is sent and the checkbox is checked
        if (strpos($parameters['context'], 'ticketcard') !== false && $action == 'add_message' && GETPOSTINT('reedcrm_log_time') == 1 && $object->id > 0 && $object->fk_project > 0) {
            require_once __DIR__ . '/../lib/reedcrm_timespent.lib.php';

            if (reedcrm_timespent_user_can_log($user)) {
                $minutes = GETPOSTINT('reedcrm_log_minutes') ?: getDolGlobalInt('REEDCRM_TICKET_TIME_DEFAULT_MINUTES', 15);
                // The message body is the note of the time spent
                reedcrm_timespent_add($this->db, $user, $object, $minutes, strip_tags(GETPOST('message', 'restricthtml')));
            }
        }

        if ($this->isContext($parameters, ['invoicecard', 'invoicereccard', 'thirdpartycomm', 'thirdpartycard'])) {
            if ($action == 'set_notation_object_contact') {
                require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

                set_notation_object_contact($object);

                header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
                exit;
            }
        } else if (strpos($parameters['context'], 'projectlist') !== false) {
            if ($action == 'reload_opp_percent') {
                dol_include_once('/saturne/lib/object.lib.php');

                $projects = saturne_fetch_all_object_type('Project', '', '', 0, 0, ['customsql' => 't.fk_statut IN (' . Project::STATUS_DRAFT . ',' . Project::STATUS_VALIDATED . ') AND t.fk_opp_status IS NOT NULL AND t.opp_percent IS NULL']);

                if (is_array($projects) && !empty($projects)) {
                    foreach ($projects as $project) {
                        if ($project->fk_opp_status > 0) {
                            $oppPercent = dol_getIdFromCode($this->db, $project->fk_opp_status, 'c_lead_status', 'rowid', 'percent');
                        } else if (isModEnabled('agenda')) {
                            require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

                            $actionComm = new ActionComm($this->db);

                            $actionComms = $actionComm->getActions($project->socid, $project->id, 'project');
                            $oppPercent  = (100 - (count($actionComms) * 20)) < 0 ? 0 : count($actionComms) * 20;
                        } else {
                            continue;
                        }
                        $project->setValueFrom('opp_percent', $oppPercent);
                    }
                }
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the printCommonFooter function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function printCommonFooter(array $parameters): int
    {
        global $conf, $db, $form, $langs, $object, $user;

        // saturne_asset_full_url() for the assets printed below: without a version, the browser keeps serving the previous release
        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

        // Call window: on every page, so that an incoming call is seen whatever the user is doing
        if (!getDolGlobalInt('REEDCRM_CALL_NOTIFICATIONS_DISABLED') && !empty($user->id) && empty($user->socid) && reedcrm_feature_enabled('telephony')) {
            require __DIR__ . '/../core/tpl/reedcrm_call_window.tpl.php';
        }

        // Do something only for the current context
        // A ticket with neither third party nor project has no relaunch to show, and nothing to attach a new one to
        $isTicketCard = $this->isContext($parameters, ['ticketcard']) && $object instanceof Ticket && $object->id > 0 && ($object->fk_soc > 0 || $object->fk_project > 0);
        if ($isTicketCard || preg_match('/thirdpartycomm|thirdpartycard|projectcard|propalcard/', $parameters['context'])) {
            $pictoPath = dol_buildpath('/reedcrm/img/reedcrm_color.png', 1);
            $pictoMod  = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule');

            if (isModEnabled('agenda') && reedcrm_feature_enabled('relaunch')) {
                $isProjectContext = (strpos($parameters['context'], 'projectcard') !== false);

                if (strpos($parameters['context'], 'thirdpartycard') !== false) {
                    $socid = (int) $object->id;
                } else {
                    $socid = (int) (GETPOSTISSET('socid') ? GETPOST('socid') : $object->socid);
                }
                $projectId = $isProjectContext ? (int) $object->id : 0;
                if ($isTicketCard) {
                    // The relaunches of its third party, as on a proposal, those of its project when it has none
                    $socid     = (int) $object->fk_soc;
                    $projectId = $socid > 0 ? 0 : (int) $object->fk_project;
                }

                require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

                // From a proposal, the relaunch is about it and goes to its project
                $relaunchExtraQuery = '';
                if ($object instanceof Propal) {
                    $relaunchExtraQuery = '&propal_id=' . (int) $object->id . ($object->fk_project > 0 ? '&project_id=' . (int) $object->fk_project : '');
                } elseif ($isTicketCard) {
                    // Same from a ticket. Without a third party, the widget already opens its forms on the project
                    $relaunchExtraQuery = '&ticket_id=' . (int) $object->id . ($socid > 0 && $object->fk_project > 0 ? '&project_id=' . (int) $object->fk_project : '');
                }

                $out  = '<tr id="reedcrm-relaunch-row-hidden" style="display:none;"><td colspan="2">';
                $out .= reedcrm_render_relaunch_widget([
                    'projectId'    => $projectId,
                    'socid'        => $socid,
                    'extraQuery'   => $relaunchExtraQuery,
                    'wrapperClass' => 'contact-inline-wrapper reedcrm-header-relaunch-master',
                ]);

                // Teleport the block to the header area
                $out .= '<script>
                    $(document).ready(function() {
                        setTimeout(function() {
                            let flexContainer = document.querySelector(".reedcrm-card-header-blocks");
                            let relaunchBlock = document.querySelector(".reedcrm-header-relaunch-master");
                            if (flexContainer && relaunchBlock) {
                                flexContainer.appendChild(relaunchBlock);
                                relaunchBlock.style.marginLeft = "0";
                                relaunchBlock.style.marginBottom = "0";
                            } else {
                                // At the end of the ref block, under the fields of the card and the call list
                                // block: after it, the block went under the whole banner, below the photo and
                                // below the status column when the card has a lifecycle timeline
                                let refBlock = document.querySelector(".refid");
                                if (refBlock && relaunchBlock) {
                                    let wrapper = document.createElement("div");
                                    wrapper.style.clear = "both";
                                    wrapper.style.marginTop = "6px";
                                    wrapper.appendChild(relaunchBlock);
                                    // Above the time logging block of a ticket, when it landed first
                                    refBlock.insertBefore(wrapper, refBlock.querySelector(":scope > .reedcrm-timespent-line"));
                                }
                            }
                        }, 50); // slight delay to allow contact_inline.js to build the flex container
                    });
                </script>';

                $out .= '</td></tr>';

                ?>
                <script>
                    jQuery('.tableforfield').last().append(<?php echo json_encode($out); ?>)
                </script>
                <?php

                // Inject CSS for the eventpro side modal
                $reedcrmMainCssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                $reedcrmCssPath = saturne_asset_full_url('/reedcrm/css/temp-framework.css');
                print '<link href="' . $reedcrmMainCssPath . '" rel="stylesheet">';
                print '<link href="' . $reedcrmCssPath . '" rel="stylesheet">';

                require __DIR__ . '/../core/tpl/view/eventpro/eventpro_modal.tpl.php';
                ?>
                <script>
                    // Always load eventpro.js module (overrides minified version with latest changes)
                    var script = document.createElement('script');
                    script.src = '<?php echo saturne_asset_full_url('/reedcrm/js/modules/eventpro.js'); ?>';
                    script.onload = function() {
                        if (window.reedcrm && window.reedcrm.eventpro && window.reedcrm.eventpro.init) {
                            window.reedcrm.eventpro.init();
                        }
                    };
                    // The forms also need the bundle ("@" mentions, reload of the page once saved). It comes with the call
                    // list block of the card, which a ticket never has, nor a user without the right on the call lists
                    if (window.reedcrm && window.reedcrm.reloadPage) {
                        document.body.appendChild(script);
                    } else {
                        var bundle = document.createElement('script');
                        bundle.src = '<?php echo saturne_asset_full_url('/reedcrm/js/reedcrm.min.js'); ?>';
                        bundle.onload = function() {
                            document.body.appendChild(script);
                        };
                        document.body.appendChild(bundle);
                    }
                </script>
                <?php
            }

            if (!empty($object->array_options['options_projectaddress']) && reedcrm_feature_enabled('map')) {
                $contact = new Contact($db);
                $result  = $contact->fetch($object->array_options['options_projectaddress']);
                if ($result > 0) {
                    $pictoContact = img_picto('', 'contact', 'class="pictofixedwidth"') . $contact->lastname;
                    $outAddress = '<td>';
                    $outAddress .= dolButtonToOpenUrlInDialogPopup('address' . $result, $langs->transnoentities('FavoriteAddress'), $pictoContact, '/contact/card.php?id='. $contact->id, '', 'classlink button bordertransp', "window.saturne.toolbox.checkIframeCreation();");
                    $outAddress .= '</td></tr>';
                    ?>
                    <script>
                        jQuery('.valuefield.project_extras_projectaddress').replaceWith(<?php echo json_encode($outAddress); ?>)
                    </script>
                    <?php
                }
            }
        }

        // Do something only for the current context
        if (strpos($parameters['context'], 'projectcard') !== false) {
            if (empty(GETPOST('action')) || GETPOST('action') == 'update') {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
                require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';

                $project = new Project($db);
                $task    = new Task($db);

                $project->fetch(GETPOSTINT('id'));
                $project->fetch_optionals();

                if (!empty($project->array_options['options_commtask'])) {
                    $task->fetch($project->array_options['options_commtask']);
                }
                if ($object && $object->element == 'project') {
                    if (empty($object->array_options)) {
                        $object->fetch_optionals();
                    }
                    $opt_lastname  = trim($object->array_options['options_reedcrm_lastname'] ?? '');
                    $opt_firstname = trim($object->array_options['options_reedcrm_firstname'] ?? '');
                    $opt_phone     = trim($object->array_options['options_projectphone'] ?? '');
                    $opt_email     = trim($object->array_options['options_reedcrm_email'] ?? '');
                    $opt_website   = trim($object->array_options['options_reedcrm_website'] ?? '');
                    $opt_contactName = trim($opt_firstname . ' ' . $opt_lastname);
                // Data is now passed to JS via saturneBannerTab 
                // and DOM mutations are handled purely by module contact_inline.js
                }
            }
        }

        if ($this->isCompletedList($parameters) || ($this->isContext($parameters, ['invoicelist', 'invoicereclist', 'thirdpartylist']) && reedcrm_feature_enabled('cardtools'))) {
            // The project and proposal lists already have their stylesheets in the page header, see addHtmlHeader
            if (!self::$listCssLoaded) {
                $cssPath = saturne_asset_full_url('/saturne/css/saturne.min.css');
                print '<link href="' . $cssPath . '" rel="stylesheet">';
            }
            // Load reedcrm modal CSS and JS for projectlist and propallist
            if ($this->isCompletedList($parameters)) {
                global $langs;
                if (!self::$listCssLoaded) {
                    $reedcrmMainCssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                    print '<link href="' . $reedcrmMainCssPath . '" rel="stylesheet">';
                    $reedcrmCssPath = saturne_asset_full_url('/reedcrm/css/temp-framework.css');
                    print '<link href="' . $reedcrmCssPath . '" rel="stylesheet">';
                }
                $jsPath = saturne_asset_full_url('/saturne/js/saturne.min.js');
                print '<script src="' . $jsPath . '"></script>';

                // Single modal for all projects
                require __DIR__ . '/../core/tpl/view/eventpro/eventpro_modal.tpl.php';
                ?>
                <script>
                    jQuery(document).ready(function () {
                        // Load eventpro.js after DOM ready to ensure it overrides reedcrm.min.js definitions
                        var epScript = document.createElement('script');
                        epScript.src = '<?php echo saturne_asset_full_url('/reedcrm/js/modules/eventpro.js'); ?>';
                        epScript.onload = function() {
                            if (window.reedcrm && window.reedcrm.eventpro && window.reedcrm.eventpro.init) {
                                window.reedcrm.eventpro.init();
                            }
                        };
                        document.body.appendChild(epScript);
                    });
                </script>
                <?php
            }

            if (!empty($object) && is_object($object) && reedcrm_feature_enabled('cardtools')) {
                $jQueryElement = 'notation_' . $object->element . '_contact';
                $pictoPath     = dol_buildpath('/reedcrm/img/reedcrm_color.png', 1);
                $picto         = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule'); ?>

            <script>
                var objectElement = <?php echo "'" . $jQueryElement . "'"; ?>;
                var outJS         = <?php echo json_encode($picto); ?>;
                var cell          = $('.liste > tbody > tr.liste_titre').find('th[data-titlekey="' + objectElement + '"]');
                cell.prepend(outJS);
            </script>
            <?php
            }
        }

        if ($this->isContext($parameters, ['invoicecard', 'invoicereccard', 'thirdpartycomm', 'thirdpartycard']) && reedcrm_feature_enabled('cardtools')) {
            $cssPath = saturne_asset_full_url('/saturne/css/saturne.min.css');
            print '<link href="' . $cssPath . '" rel="stylesheet">';

            $jQueryElement = '.' . $object->element . '_extras_notation_' . $object->element . '_contact';
            $pictoPath     = dol_buildpath('/reedcrm/img/reedcrm_color.png', 1);
            $picto         = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule');

            $out  = $picto;
            $notation_value = isset($object->array_options['options_notation_' . $object->element . '_contact']) ? $object->array_options['options_notation_' . $object->element . '_contact'] : 0;
            $out .= '<div class="wpeo-button button-strong ' . (($notation_value >= 80) ? 'button-green' : 'button-red') . '" style="padding: 0; line-height: 1;">';
            $out .= '<span>' . $notation_value . '</span>';
            $out .= '</div>';
            $out .= '<a class="reposition editfielda" href="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=set_notation_object_contact&token=' . newToken() . '">';
            $out .= img_picto($langs->trans('SetNotationObjectContact'), 'fontawesome_fa-redo_fas_#444', 'class="paddingleft"') . '</a>'; ?>

            <script>
                var objectElement = <?php echo "'" . $jQueryElement . "'"; ?>;
                jQuery(objectElement).html(<?php echo json_encode($out); ?>);
            </script>
            <?php
        }

        if (strpos($parameters['context'], 'contactcard') !== false) {
            if (in_array(GETPOST('action'), ['create', 'edit'])) {
                $out = img_picto('', 'fontawesome_fa-id-card-alt_fas', 'class="pictofixedwidth"'); ?>
                <script>
                    jQuery('#roles').before(<?php echo json_encode($out); ?>);
                </script>
                <?php
            }
        } else if (strpos($parameters['context'], 'projectcard') !== false) {

            if (!empty($object->array_options['options_reedcrm_gravityform']) && reedcrm_feature_enabled('opportunity')) {
                ?>
                <script>
                    $('.tabsAction').first().prepend('<a class="butAction" href="<?= $object->array_options['options_reedcrm_gravityform']; ?>" title="" aria-label="" target="_blank"><span class="textbutton"><?=  $langs->trans('GravityFormLink') ?></span></a>')
                </script>
                <?php
            }
        }

        if (strpos($parameters['context'], 'projectlist') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne') && reedcrm_feature_enabled('opportunity')) {
                ?>
                <script>
                    $('table tr.oddeven td').css('padding', 2);

                    // No "Vocal" here: its tdoverflowmax class makes Saturne lay the player of the column out inline
                    var titles = ["Réf.", "Date fin", "Assigné à", "Statut opportunité", "Relances commerciales", "Montant pondéré opp.", "Montant opportunité"];

                    // Récupère les index correspondants
                    var indexes = [];

                    titles.forEach(function(title) {
                        var index = $('th[title="' + title + '"]').index();
                        if (index !== -1) {
                            indexes.push(index);
                        }
                    });

                    // Applique le traitement sur chaque colonne trouvée
                    indexes.forEach(function(index) {
                        var cells = $('table tr').find('td:eq(' + index + ')');
                        cells.removeClass('tdoverflowmax200');
                        cells.removeClass('right');
                        cells.removeClass('tdoverflowmax150');
                        cells.addClass('tdoverflowmax75');
                        cells.find('span.fa-project-diagram').remove();
                    });
                </script>
                <?php
            }
        }

        // Quick time logging block of the project card, the time going on its commercial follow-up task,
        // and the monthly table of the time planned and spent on the project
        if ($this->isContext($parameters, ['projectcard']) && $object instanceof Project && $object->id > 0 && empty(GETPOST('action', 'aZ09')) && isModEnabled('project') && reedcrm_feature_enabled('opportunity')) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_timespent_block.tpl.php';
            require __DIR__ . '/../core/tpl/reedcrm_project_time_table.tpl.php';
        }

        if (strpos($parameters['context'], 'ticketcard') !== false && $object instanceof Ticket && reedcrm_feature_enabled('ticketfollowup')) {
            global $db, $langs, $user;
            $langs->load('reedcrm@reedcrm');

            // Quick time logging block, shared with the project card. Printed before the severity and assignment
            // blocks below, so that it takes the left of the line they share
            if (isModEnabled('project')) {
                require __DIR__ . '/../core/tpl/reedcrm_timespent_block.tpl.php';
            }

            $html = '';

            $sqlSev = "SELECT code, label FROM " . MAIN_DB_PREFIX . "c_ticket_severity WHERE active > 0 ORDER BY pos";
            $resSev = $db->query($sqlSev);
            $severities = [];
            if ($resSev) {
                while ($objSev = $db->fetch_object($resSev)) {
                    $severities[] = $objSev;
                }
            }
            $sevOptions = '';
            $currentSevLabel = '<span style="color:#c2d3d0; font-style:italic;">' . dol_escape_htmltag($langs->trans('Severity')) . '</span>';
            foreach ($severities as $sev) {
                $label = ($langs->trans("TicketSeverityShort" . $sev->code) != "TicketSeverityShort" . $sev->code) ? $langs->trans("TicketSeverityShort" . $sev->code) : $sev->label;
                if ($object->severity_code == $sev->code) {
                    $selected = ' selected';
                    $currentSevLabel = dol_escape_htmltag($label);
                } else {
                    $selected = '';
                }
                $sevOptions .= '<option value="' . dol_escape_htmltag($sev->code) . '"' . $selected . '>' . dol_escape_htmltag($label) . '</option>';
            }

            // Fetch users for assign select
            $sqlUsers = "SELECT rowid, firstname, lastname FROM " . MAIN_DB_PREFIX . "user WHERE statut = 1 ORDER BY lastname, firstname";
            $resqlUsers = $db->query($sqlUsers);
            $assignUsers = [];
            if ($resqlUsers) {
                while ($uObj = $db->fetch_object($resqlUsers)) {
                    $assignUsers[] = [
                        'id' => (int)$uObj->rowid,
                        'name' => trim($uObj->firstname . ' ' . $uObj->lastname)
                    ];
                }
            }

            $assignUserId = (int)$object->fk_user_assign;
            $assignName = '';
            $assignOptions = '<option value="">' . dol_escape_htmltag($langs->trans('None')) . '</option>';
            foreach ($assignUsers as $u) {
                if ($assignUserId == $u['id']) {
                    $assignName = $u['name'];
                    $selected = ' selected';
                } else {
                    $selected = '';
                }
                $assignOptions .= '<option value="' . $u['id'] . '"' . $selected . '>' . dol_escape_htmltag($u['name']) . '</option>';
            }

            if (empty($assignName)) {
                $assignLabel = '<span style="color:#c2d3d0; font-style:italic;">' . dol_escape_htmltag($langs->trans('AssignedTo')) . '</span>';
            } else {
                $assignLabel = dol_escape_htmltag($assignName);
            }

            $logoSrcSev = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);

            // Same rule as core/ajax/ticket_severity.php and ticket_assign.php: the others read the value, without a way to change it
            $canEditTicket = empty($user->socid) && $user->hasRight('ticket', 'write');
            $ticketBadge   = function (string $name, string $label, string $options, int $width) use ($canEditTicket, $langs): string {
                if (!$canEditTicket) {
                    return '<span>' . $label . '</span>';
                }

                return '<a href="#" id="reedcrm-ticket-' . $name . '-badge" class="classlink" style="cursor: pointer; transition: color 0.3s; color: #012a30; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $label . '</a>
                <div id="reedcrm-ticket-' . $name . '-selector-wrap" style="display:none; margin-left:6px;">
                    <select id="reedcrm-ticket-' . $name . '-select" class="reedcrm-select2" style="min-width: ' . $width . 'px;">
                        ' . $options . '
                    </select>
                </div>';
            };

            $html .= '
            <div id="reedcrm-ticket-severity-block" class="contact-inline-wrapper" style="display:none; align-self: flex-end; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">
                <img src="' . dol_escape_htmltag($logoSrcSev) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />
                <i class="far fa-exclamation-triangle" style="color: #4d6468; margin-right: 6px;"></i>
                ' . $ticketBadge('severity', $currentSevLabel, $sevOptions, 120) . '
            </div>
            
            <div id="reedcrm-ticket-assign-block" class="contact-inline-wrapper" style="display:none; align-self: flex-end; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">
                <img src="' . dol_escape_htmltag($logoSrcSev) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />
                <i class="fas fa-user-tie" style="color: #4d6468; margin-right: 6px;"></i>
                ' . $ticketBadge('assign', $assignLabel, $assignOptions, 150) . '
            </div>
            
            <script>
                jQuery(document).ready(function() {
                    var blockSev = jQuery("#reedcrm-ticket-severity-block");
                    var blockAssign = jQuery("#reedcrm-ticket-assign-block");
                    
                    // Hide native assigned user row if found
                    var trHidden = false;
                    var assignInput = document.getElementById("fk_user_assign");
                    if (assignInput) {
                        var assignTr = assignInput.closest("tr");
                        if (assignTr) { assignTr.style.display = "none"; trHidden = true; }
                    }
                    if (!trHidden) {
                        // Search by label text (Dolibarr translates it)
                        jQuery("td.tdtitle, td.titlefield").filter(function() {
                            return jQuery(this).text().trim().indexOf("' . dol_escape_js($langs->trans('AssignedTo')) . '") === 0;
                        }).closest("tr").hide();
                        
                        // Also try the ticket assigned class if it exists
                        jQuery(".ticket_user_assign, .user_assign").closest("tr").hide();
                    }

                    // Create a flex container to group them together
                    var container = jQuery("<div></div>").css({
                        "display": "flex",
                        "flex-direction": "column",
                        "gap": "6px",
                        "align-items": "flex-end",
                        "margin-top": "6px"
                    });
                    
                    blockSev.css("display", "inline-flex");
                    blockAssign.css("display", "inline-flex");
                    container.append(blockAssign).append(blockSev);

                    // Teleport to the right side (near the Assigné button)
                    var flexContainer = document.querySelector(".reedcrm-card-header-blocks");
                    if (flexContainer) {
                        flexContainer.appendChild(container[0]);
                    } else {
                        var arearefonsamedir = jQuery("div.arearefonsamedir > div:first-child");
                        if (arearefonsamedir.length) {
                            arearefonsamedir.append(container);
                        } else {
                            // Under the status of the ticket, beside the fields of its banner
                            var statusRef = jQuery(".statusref").first();
                            if (statusRef.length) {
                                statusRef.after(container.addClass("reedcrm-ticket-side-blocks"));
                            } else {
                                jQuery(".refidno").first().after(container);
                            }
                        }
                    }

                    // Handlers for Severity
                    var badgeSev = jQuery("#reedcrm-ticket-severity-badge");
                    var wrapSev = jQuery("#reedcrm-ticket-severity-selector-wrap");
                    var selectSev = jQuery("#reedcrm-ticket-severity-select");

                    if (jQuery.fn.select2) {
                        selectSev.select2({ width: "resolve" });
                    }

                    badgeSev.on("click", function(e) {
                        e.preventDefault();
                        badgeSev.hide();
                        wrapSev.show();
                        if (jQuery.fn.select2) {
                            selectSev.select2("open");
                        } else {
                            selectSev.focus();
                        }
                    });

                    selectSev.on("select2:close", function() {
                        wrapSev.hide();
                        badgeSev.show();
                    });

                    selectSev.on("change", function() {
                        var severityCode = selectSev.val();
                        selectSev.prop("disabled", true);
                        wrapSev.css("opacity", "0.5");

                        jQuery.ajax({
                            url: "' . dol_buildpath('/reedcrm/core/ajax/ticket_severity.php', 1) . '",
                            method: "POST",
                            data: {
                                action: "save_severity",
                                ticket_id: ' . ((int)$object->id) . ',
                                severity_code: severityCode,
                                token: "' . newToken() . '"
                            },
                            dataType: "json",
                            success: function(response) {
                                selectSev.prop("disabled", false);
                                wrapSev.css("opacity", "1");
                                if (response.success) {
                                    var newText = selectSev.find("option:selected").text();
                                    if(severityCode === "") {
                                        newText = \'<span style="color:#c2d3d0; font-style:italic;">\' + "' . dol_escape_js($langs->trans('Severity')) . '" + \'</span>\';
                                        badgeSev.html(newText);
                                    } else {
                                        badgeSev.text(newText);
                                    }
                                    
                                    wrapSev.hide();
                                    badgeSev.show();
                                    
                                    blockSev.css({"box-shadow": "0 0 0 2px #1f8a5f", "border-color": "#1f8a5f"});
                                    setTimeout(function(){
                                        blockSev.css({"box-shadow": "", "border-color": "#dde8e5"});
                                    }, 1500);
                                } else {
                                    $.jnotify(response.error, "error");
                                    wrapSev.hide();
                                    badgeSev.show();
                                }
                            },
                            error: function() {
                                selectSev.prop("disabled", false);
                                wrapSev.css("opacity", "1");
                                $.jnotify("Erreur réseau", "error");
                                wrapSev.hide();
                                badgeSev.show();
                            }
                        });
                    });
                    
                    // Handlers for Assigned To
                    var badgeAssign = jQuery("#reedcrm-ticket-assign-badge");
                    var wrapAssign = jQuery("#reedcrm-ticket-assign-selector-wrap");
                    var selectAssign = jQuery("#reedcrm-ticket-assign-select");

                    if (jQuery.fn.select2) {
                        selectAssign.select2({ width: "resolve" });
                    }

                    badgeAssign.on("click", function(e) {
                        e.preventDefault();
                        badgeAssign.hide();
                        wrapAssign.show();
                        if (jQuery.fn.select2) {
                            selectAssign.select2("open");
                        } else {
                            selectAssign.focus();
                        }
                    });

                    selectAssign.on("select2:close", function() {
                        wrapAssign.hide();
                        badgeAssign.show();
                    });

                    selectAssign.on("change", function() {
                        var userAssign = selectAssign.val();
                        selectAssign.prop("disabled", true);
                        wrapAssign.css("opacity", "0.5");

                        jQuery.ajax({
                            url: "' . dol_buildpath('/reedcrm/core/ajax/ticket_assign.php', 1) . '",
                            method: "POST",
                            data: {
                                action: "save_assign",
                                ticket_id: ' . ((int)$object->id) . ',
                                user_assign: userAssign,
                                token: "' . newToken() . '"
                            },
                            dataType: "json",
                            success: function(response) {
                                selectAssign.prop("disabled", false);
                                wrapAssign.css("opacity", "1");
                                if (response.success) {
                                    var newText = selectAssign.find("option:selected").text();
                                    if(userAssign === "") {
                                        newText = \'<span style="color:#c2d3d0; font-style:italic;">\' + "' . dol_escape_js($langs->trans('AssignedTo')) . '" + \'</span>\';
                                        badgeAssign.html(newText);
                                    } else {
                                        badgeAssign.text(newText);
                                    }
                                    
                                    wrapAssign.hide();
                                    badgeAssign.show();
                                    
                                    blockAssign.css({"box-shadow": "0 0 0 2px #1f8a5f", "border-color": "#1f8a5f"});
                                    setTimeout(function(){
                                        blockAssign.css({"box-shadow": "", "border-color": "#dde8e5"});
                                    }, 1500);
                                } else {
                                    $.jnotify(response.error, "error");
                                    wrapAssign.hide();
                                    badgeAssign.show();
                                }
                            },
                            error: function() {
                                selectAssign.prop("disabled", false);
                                wrapAssign.css("opacity", "1");
                                $.jnotify("Erreur réseau", "error");
                                wrapAssign.hide();
                                badgeAssign.show();
                            }
                        });
                    });
                });
            </script>
            ';

            $this->resprints .= $html;
        }

        // Quick close of the to-do events listed by show_actions_done(), on every page displaying that list,
        // of the event shown alone on its own card (actioncard), of the cards of the to-do board, of the events
        // answering a missed call on the telephony dashboard and of the events created from the action items of a
        // Pocket recording. The pages of the other features keep it when the relaunches are off
        $quickCloseContexts  = 'call_list_card|thirdpartycalls|pocketrecordingcard|reedcrmtelephonydashboard';
        $quickCloseContexts .= reedcrm_feature_enabled('relaunch') ? '|agenda|actioncard|thirdpartycomm|thirdpartysupplier|projectcardinfo|address|reedcrmtodolist' : '';
        if (isModEnabled('agenda') && preg_match('/' . $quickCloseContexts . '/', $parameters['context'])
            && ($user->hasRight('agenda', 'myactions', 'create') || $user->hasRight('agenda', 'allactions', 'create'))) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_event_quick_close_modal.tpl.php';
        }

        // Hide or show the fields left empty, on every card: the Dolibarr ones, the saturne ones and ours.
        // globalcard is the hook context every card page declares, whatever the object it displays.
        $hasCardTools = reedcrm_feature_enabled('cardtools');
        if ($hasCardTools && strpos($parameters['context'], 'globalcard') !== false && !empty($user->id)) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_card_empty_fields_toggle.tpl.php';
        }

        // Quick note (#638): on the card of a third party, a contact, a project, a proposal, an order, an invoice, a
        // contract, an intervention, a ticket or a call list, its Notes tab opens a panel that reads the notes and adds
        // a dated line to them, without leaving the card. Not on the creation and edition forms.
        if ($hasCardTools && strpos($parameters['context'], 'globalcard') !== false && !empty($user->id) && is_object($object) && !empty($object->id)
            && !in_array(GETPOST('action', 'aZ09'), ['create', 'edit'], true)) {
            require_once __DIR__ . '/../lib/reedcrm_quicknote.lib.php';
            if (isset(reedcrm_quicknote_elements()[$object->element])) {
                $langs->load('reedcrm@reedcrm');
                require __DIR__ . '/../core/tpl/reedcrm_quick_note.tpl.php';
            }
        }

        // Preview of the .msg/.eml files, wherever Dolibarr lists the files of an object: its card and its
        // document tab (most of them carry globalcard, the others a context ending with "document")
        if ($hasCardTools && (strpos($parameters['context'], 'globalcard') !== false || strpos($parameters['context'], 'document') !== false) && !empty($user->id)) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_email_preview.tpl.php';
        }

        // Native ticket list: quick close modal of the open tickets it shows (#1287), opened by their status badge, with its
        // script, which the bundle never brings there
        if ($this->isTicketQuickCloseList($parameters) && !empty(self::$ticketQuickCloseLines)) {
            $langs->load('reedcrm@reedcrm');
            $ticketQuickCloseLines = self::$ticketQuickCloseLines;
            require __DIR__ . '/../core/tpl/reedcrm_ticket_quick_close_modal.tpl.php';
        }

        // Timelines of events (messaging.php tab of a project, a third party, a proposal..., and our calls tab): colleagues
        // assigned to each event, that Dolibarr does not show there (#851)
        if (in_array(basename($_SERVER['PHP_SELF']), $hasCardTools ? ['messaging.php', 'thirdparty_calls.php'] : ['thirdparty_calls.php'], true) && isModEnabled('agenda') && $user->hasRight('reedcrm', 'read')) {
            require __DIR__ . '/../core/tpl/reedcrm_event_colleagues.tpl.php';
        }

        // Opportunity without third party: the "+" next to "Assign a third party" in its banner creates one and links it (#634)
        if (strpos($parameters['context'], 'projectcard') !== false && is_object($object) && $object instanceof Project
            && $object->id > 0 && empty($object->socid) && isModEnabled('societe') && reedcrm_feature_enabled('opportunity')) {
            require_once __DIR__ . '/../lib/reedcrm_project_thirdparty.lib.php';
            if (reedcrm_project_can_quick_create_thirdparty($user, $object)) {
                require_once DOL_DOCUMENT_ROOT . '/core/class/html.formcompany.class.php';

                $langs->loadLangs(['companies', 'reedcrm@reedcrm']);
                $formcompany                 = new FormCompany($db);
                $thirdPartyQuickCreateClient = getDolGlobalInt('REEDCRM_THIRDPARTY_CLIENT_VALUE', 2);
                require __DIR__ . '/../core/tpl/reedcrm_thirdparty_quick_create_modal.tpl.php';
            }
        }

        // Same preference, offered as a setting in the display setup of a user
        if ($hasCardTools && strpos($parameters['context'], 'userihm') !== false && is_object($object) && $object->id > 0) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_user_param_card_fields.tpl.php';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Tell whether the page carries the ReedCRM brand charter: the pages of the module, its App, and the Dolibarr
     * pages opened from its menu. The public pages belong to the recipients of the user, and the charter has no dark
     * mode: both keep their own colours. So does the tab of the module on the card of another object (fromtype and
     * fromid): it looks like the other tabs of this card.
     *
     * @return bool
     */
    protected function isBrandPage(): bool
    {
        if (defined('NOLOGIN') || getDolGlobalInt('THEME_DARKMODEENABLED')) {
            return false;
        }

        if (($_SESSION['mainmenu'] ?? '') === 'reedcrm') {
            return true;
        }

        $isObjectTab = GETPOST('fromtype', 'alpha') !== '' && GETPOSTINT('fromid') > 0;

        return !$isObjectTab && strpos($_SERVER['PHP_SELF'], dol_buildpath('/reedcrm/', 1)) === 0;
    }

    /**
     * Overloading the llxHeader function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function llxHeader(array $parameters): int
    {
        global $object;

        // Pages of an object carrying a lifecycle timeline in its banner, whatever the tab: the stylesheet
        // lays the ref block of the banner beside the timeline, and the banner has no class to be told apart.
        // The parameters hold references, so the class reaches the body tag Dolibarr prints next
        require_once __DIR__ . '/../lib/reedcrm_lifecycle.lib.php';
        if (is_object($object) && !empty($object->id) && in_array($object->element ?? '', REEDCRM_LIFECYCLE_ELEMENTS) && reedcrm_feature_enabled('cardtools')) {
            $parameters['morecssonbody'] = trim($parameters['morecssonbody'] . ' reedcrm-lifecycle-banner');
        }

        // Project pages: the ReedCRM blocks of the banner are laid out as one card (see _project-banner-card.scss)
        if (is_object($object) && !empty($object->id) && ($object->element ?? '') === 'project' && reedcrm_feature_enabled('opportunity')) {
            $parameters['morecssonbody'] = trim($parameters['morecssonbody'] . ' reedcrm-banner-card');
        }

        // Brand charter (css/reedcrm_brand.css): colours and typefaces of the ReedCRM pages
        if ($this->isBrandPage()) {
            $parameters['morecssonbody'] = trim($parameters['morecssonbody'] . ' reedcrm-brand');
        }

        return 0;
    }

    /**
     * Overloading the addHtmlHeader function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addHtmlHeader(array $parameters): int
    {
        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

        $context = $parameters['context'] ?? '';

        // The cards where the Pocket hang up chip is printed next to the title do not load the
        // bundle of the module on their own, and the list of those cards follows the
        // configuration, so it is asked rather than written down here
        $needsHangupScript = false;
        if (strpos($context, 'card') !== false) {
            require_once __DIR__ . '/../lib/reedcrm_pocketrecording.lib.php';

            $needsHangupScript = reedcrm_pocket_can_hangup() && !empty(reedcrm_pocket_get_object_metadata_from_card_context($context));
        }

        // The native cards carrying a lifecycle timeline, the time logging block or the Pocket hang up chip never
        // load the module stylesheet on their own
        if ($needsHangupScript || preg_match('/propalcard|ordercard|invoicecard|projectcard|ticketcard/', $context)) {
            $this->resprints  = '<!-- Includes CSS added by module reedcrm -->';
            $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')) . '">';
            self::$mainCssLoaded = true;
        }

        // Project and proposal lists: printed with the footer, the stylesheets came after the rows, which the browser
        // drew unstyled until the end of the page arrived (relaunch logo at full size, lifecycle steps stacked).
        // Same files in the same order as the footer used to print them, so the cascade does not change
        if ($this->isCompletedList($parameters)) {
            $this->resprints .= '<!-- Includes CSS added by module reedcrm -->';
            foreach (['/saturne/css/saturne.min.css', '/reedcrm/css/reedcrm.min.css', '/reedcrm/css/temp-framework.css'] as $cssFile) {
                $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . dol_escape_htmltag(saturne_asset_full_url($cssFile)) . '">';
            }
            self::$mainCssLoaded = true;
            self::$listCssLoaded = true;
        }

        // The chip has to be moved into the call list block, or into the relaunch block once that block
        // is teleported into the header, which is what the script does
        if ($needsHangupScript) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/pocket_hangup.js')) . '"></script>';
        }

        // Forms of the project card where the opportunity status is chosen (add and update when they
        // display the form again after an error): the probability must follow it
        $isOpportunityCard = strpos($context, 'projectcard') !== false && reedcrm_feature_enabled('opportunity');
        if ($isOpportunityCard && in_array(GETPOST('action', 'aZ09'), ['create', 'add', 'edit', 'update', 'edit_opp_status'])) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_opp_percent.js') . '"></script>';
        }

        // Project creation form: what was typed must survive the creation of a thirdparty from its "+"
        if ($isOpportunityCard && in_array(GETPOST('action', 'aZ09'), ['create', 'add'])) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_project_create_thirdparty.js') . '"></script>';
        }

        // Proposal templates: the entry of the "Create" dropdown of the project card, and the template selector of the
        // proposal creation form
        if (((strpos($context, 'projectcard') !== false && in_array(GETPOST('action', 'aZ09'), ['', 'view'])) || (strpos($context, 'propalcard') !== false && in_array(GETPOST('action', 'aZ09'), ['create', 'add']))) && reedcrm_feature_enabled('proposal')) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_propal_model.js') . '"></script>';
        }

        // Last, as a hook run by the calls above empties what this one has printed
        if ($this->isBrandPage()) {
            $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm_brand.css')) . '">';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the hookSetManifest function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function hookSetManifest(array $parameters): int
    {
        global $conf;

        if (strpos($_SERVER['PHP_SELF'], 'reedcrm') !== false) {
            // Entity: the manifest is read without session, it would give the name and the icon of the first company.
            // Version: the manifest is cached 3 hours, a change of the file or of the App icon would not reach the install dialog
            $version         = md5(filemtime(dirname(__DIR__) . '/manifest.json.php') . getDolGlobalInt('REEDCRM_PWA_COMPANY_LOGO') . getDolGlobalString('MAIN_INFO_SOCIETE_LOGO_SQUARRED'));
            $this->resprints = dol_buildpath('/reedcrm/manifest.json.php', 1) . '?entity=' . ((int) $conf->entity) . '&v=' . substr($version, 0, 8);

            return 1;
        }

        return 0; // or return 1 to replace standard code-->
    }

    /**
     * Overloading the printFieldListTitle function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function printFieldListTitle(array $parameters): int
    {
        global $langs, $user;

        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

        if (strpos($parameters['context'], 'projectlist') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne') && reedcrm_feature_enabled('opportunity')) {
                $out = '';
                if ($user->hasRight('projet', 'creer')) {
                    $out .= '<a title="' . $langs->transnoentities('ReloadOppPercent') . '" class="reposition" href="' . $_SERVER['PHP_SELF'] . '?action=reload_opp_percent&token=' . newToken() . '">';
                    $out .= dolGetBadge(img_picto('', 'refresh'));
                    $out .= '</a>';
                }
                ?>
                <script>
                    var outJS = <?php echo json_encode($out); ?>;

                    var probCell = $('.liste > tbody > tr.liste_titre').find('th.right').has('a[href*="opp_percent"]');

                    probCell.append(outJS);
                    
                    // Inject intlTelInput into list view
                    if (typeof window.intlTelInput === 'undefined') {
                        var cssId = 'intlTelInputCss';
                        if (!document.getElementById(cssId)) {
                            var head  = document.getElementsByTagName('head')[0];
                            var link  = document.createElement('link');
                            link.id   = cssId;
                            link.rel  = 'stylesheet';
                            link.type = 'text/css';
                            link.href = '<?php echo saturne_asset_full_url('/reedcrm/js/intl-tel-input/css/intlTelInput.css'); ?>';
                            link.media = 'all';
                            head.appendChild(link);
                        }
                        
                        var jsId = 'intlTelInputJs';
                        if (!document.getElementById(jsId)) {
                            var script = document.createElement('script');
                            script.id = jsId;
                            script.src = '<?php echo saturne_asset_full_url('/reedcrm/js/intl-tel-input/js/intlTelInput.min.js'); ?>';
                            document.head.appendChild(script);
                        }
                    }
                        
                    var reedJsId = 'reedcrmMainJs';
                    if (!document.getElementById(reedJsId) && (typeof window.saturne === 'undefined' || typeof window.saturne.contact_inline === 'undefined')) {
                        var scriptMain = document.createElement('script');
                        scriptMain.id = reedJsId;
                        scriptMain.src = '<?php echo saturne_asset_full_url('/reedcrm/js/reedcrm.min.js'); ?>';
                        document.head.appendChild(scriptMain);
                    }
                </script>
                <?php
            }
        }

        // Last event of the invoice, sortable on its date
        if ($this->isContext($parameters, ['invoicelist'])) {
            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            if (!empty($parameters['arrayfields'][REEDCRM_INVOICE_LIST_LAST_EVENT_KEY]['checked'])) {
                $field           = $parameters['arrayfields'][REEDCRM_INVOICE_LIST_LAST_EVENT_KEY];
                $this->resprints = getTitleFieldOfList($field['label'], 0, $_SERVER['PHP_SELF'], REEDCRM_INVOICE_LIST_LAST_EVENT_KEY, '', $parameters['param'] ?? '', '', $parameters['sortfield'] ?? '', $parameters['sortorder'] ?? '', '', 0, $field['help'] ?? '');
                if (isset($parameters['totalarray']['nbfield'])) {
                    $parameters['totalarray']['nbfield']++;
                }
            }
        }

        // Tags of the third parties, contacts and projects, not sortable: a row carries several of them
        if (!empty($this->getShownListTags($parameters))) {
            $this->resprints = getTitleFieldOfList($parameters['arrayfields'][REEDCRM_LIST_TAGS_KEY]['label'], 0, $_SERVER['PHP_SELF'], '', '', '', '', '', '', '', 1);
            if (isset($parameters['totalarray']['nbfield'])) {
                $parameters['totalarray']['nbfield']++;
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the printFieldListOption hook : event type to keep in the last event column of the invoice list, empty
     * cell of the tag column (the core has its tag filters above the list)
     *
     * @param  array $parameters Hook metadatas (context, arrayfields, ...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListOption(array $parameters): int
    {
        if ($this->isContext($parameters, ['invoicelist'])) {
            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            if (!empty($parameters['arrayfields'][REEDCRM_INVOICE_LIST_LAST_EVENT_KEY]['checked'])) {
                $this->resprints = reedcrm_invoice_list_last_event_search_cell($this->db);
            }
        }

        if (!empty($this->getShownListTags($parameters))) {
            $this->resprints = '<td class="liste_titre"></td>';
        }

        return 0;
    }

    /**
     * Overloading the printFieldListSearchParam hook : keep the event type of the last event column on sort and paging
     *
     * @param  array $parameters Hook metadatas (context, param, ...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListSearchParam(array $parameters): int
    {
        if ($this->isContext($parameters, ['invoicelist'])) {
            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            $typeCode = reedcrm_invoice_list_last_event_type();
            if ($typeCode !== '') {
                $this->resprints = '&' . REEDCRM_INVOICE_LIST_LAST_EVENT_FILTER . '=' . urlencode($typeCode);
            }
        }

        return 0;
    }

    /**
     * Overloading the completeArrayFields hook : offer the last event column in the invoice list
     *
     * Hidden by default: each user adds it with the column selector of the list
     *
     * @param  array       $parameters Hook metadatas (context, arrayfields, ...)
     * @param  object|null $object     The object to process
     * @param  string|null $action     Current action
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function completeArrayFields(array $parameters, ?object $object, ?string $action): int
    {
        global $langs, $user;

        if ($this->isContext($parameters, ['invoicelist']) && isset($parameters['arrayfields']) && is_array($parameters['arrayfields']) && reedcrm_feature_enabled('cardtools')) {
            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            if (reedcrm_invoice_list_last_event_allowed($user)) {
                // commercial: label of the email type, as the agenda shows it (an instance may have renamed it)
                $langs->loadLangs(['reedcrm@reedcrm', 'commercial']);

                $parameters['arrayfields'][REEDCRM_INVOICE_LIST_LAST_EVENT_KEY] = [
                    'label'    => $langs->trans('LastEvent'),
                    'checked'  => '0',
                    'enabled'  => '1',
                    'position' => 999,
                    'help'     => $langs->trans('LastEventInvoiceListHelp', $langs->transnoentities('ActionAC_EMAIL')),
                ];
            }
        }

        return 0;
    }

    /**
     * Overloading the printFieldListValue function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function printFieldListValue(array $parameters): int
    {
        global $conf, $db, $langs, $object, $user;

        // Native ticket list: an open ticket of the line can be closed from its status badge (#1287). Nothing is printed in
        // the line, the modal printed with the footer gets the list of these tickets
        $ticketLine = $parameters['obj'] ?? null;
        if ($this->isTicketQuickCloseList($parameters) && is_object($ticketLine) && reedcrm_ticket_is_closable_status((int) $ticketLine->fk_statut)) {
            self::$ticketQuickCloseLines[(int) $ticketLine->rowid] = ['ref' => (string) $ticketLine->ref, 'subject' => (string) $ticketLine->subject];
        }

        // Do something only for the current context
        $hasOpportunity = reedcrm_feature_enabled('opportunity');
        $hasRelaunch    = isModEnabled('agenda') && reedcrm_feature_enabled('relaunch');
        if (strpos($parameters['context'], 'projectlist') !== false && ($hasOpportunity || $hasRelaunch)) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
                require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

                $picto  = img_picto($langs->trans('CommercialsRelaunching'), 'fontawesome_fa-headset_fas');
                $filter = ' AND a.id IN (SELECT c.fk_actioncomm FROM ' . MAIN_DB_PREFIX . 'categorie_actioncomm as c WHERE c.fk_categorie = ' . $conf->global->REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG . ')';
                if (is_object($parameters['obj']) && !empty($parameters['obj'])) {
                    $objId = (int) ($parameters['obj']->id ?? $parameters['obj']->rowid ?? 0);
                    $socId = (int) ($parameters['obj']->socid ?? $parameters['obj']->fk_soc ?? $parameters['obj']->fk_societe ?? 0);
                    if (!empty($objId)) {
                        $out = '<td class="tdoverflowmax200">';
                        if ($hasRelaunch) {
                            require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
                            $actionComm = new ActionComm($db);

                            $actionComms = $actionComm->getActions($socId, $objId, 'project', $filter, 'a.datec');

                            $nbActionComms = is_array($actionComms) ? count($actionComms) : 0;

                            // @todo is a backward, should be removed one day when corrupted tools repair is added in saturne
                            if ($parameters['obj']->options_commrelaunch != $nbActionComms) {
                                $project = new Project($db);
                                $project->fetch($objId);
                                $project->array_options['options_commrelaunch'] = $nbActionComms;
                                $project->updateExtrafield('commrelaunch');
                            }

                            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

                            $out .= reedcrm_render_relaunch_widget([
                                'projectId'    => $objId,
                                'socid'        => $socId,
                                'wrapperClass' => 'reedcrm-plist-relaunch-wrapper',
                            ]);

//                            $oppPercent = isset($parameters['obj']->opp_percent) ? (int) $parameters['obj']->opp_percent : 0;
//                            // Adding progress bar right after badges
//                            $out .= '<div class="reedcrm-plist-progress-wrapper">';
//                            $out .= '<div class="reedcrm-plist-progress-bg">';
//                            $out .= '<div class="reedcrm-plist-progress-fill" style="width: ' . $oppPercent . '%;"></div>';
//                            $out .= '</div>';
//                            $out .= '<span class="reedcrm-plist-progress-text"><i class="fas fa-redo"></i> ' . $oppPercent . '%</span>';
//                            $out .= '</div>';
//
//                            $out .= '</div>';
                        }
                        $out .= '</td>';

                        // Extrafield commTask
                        $out2 = '<td class="tdoverflowmax200">';
                        if (!empty($parameters['obj']->options_commtask)) {
                            $task = new Task($this->db);
                            $task->fetch($parameters['obj']->options_commtask);
                            $out2 .= $task->getNomUrl(1, '', 'task', 1);
                        }
                        $out2 .= '</td>';

                        // Workaround: Display project description in the custom extrafield 'description' (or 'descrpitiion' as typoed by user)
                        $out6 = '<td class="tdoverflowmax500">';
                        $tmpProject = new Project($this->db);
                        if ($tmpProject->fetch($objId) > 0) {
                            $desc = $tmpProject->description;
                            $out6 .= !empty($desc) ? (dol_textishtml($desc) ? $desc : dol_nl2br(dol_escape_htmltag($desc))) : '';
                        }
                        $out6 .= '</td>';

                        // projectField opp_percent
                        $out3 = '<td class="center"><span data-project_id="'. $objId . '">';
                        if (isset($parameters['obj']->opp_percent)) {
                            switch ($parameters['obj']->opp_percent) {
                                case $parameters['obj']->opp_percent < 20:
                                    $statusBadge = 8;
                                    break;
                                case $parameters['obj']->opp_percent < 60:
                                    $statusBadge = 1;
                                    break;
                                default:
                                    $statusBadge = 4;
                                    break;
                            }
                            $out3 .= dolGetBadge($parameters['obj']->opp_percent . ' %', '', 'status' . $statusBadge);
                        }
                        $out3 .= '</span></td>';

                        // Extrafield vocal - bouton play violet + badge Agent Digital
                        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
                        $projectDir = $conf->project->multidir_output[$conf->entity] . '/' . dol_sanitizeFileName($parameters['obj']->ref);
                        $audioFiles = dol_dir_list($projectDir, 'files', 0, '\.(mp3|ogg|wav|m4a|aac|webm|opus)$', null, 'date', SORT_DESC);
                        $out4 = '<td class="center valignmiddle">';
                        $out4 .= '<div class="reedcrm-vocal-cell">';
                        if (!empty($audioFiles)) {
                            $lastAudio = $audioFiles[0];
                            $fileUrl = DOL_URL_ROOT . '/document.php?modulepart=projet&file=' . urlencode(dol_sanitizeFileName($parameters['obj']->ref) . '/' . $lastAudio['name']);
                            $out4 .= '<div class="reedcrm-vocal-player reedcrm-vocal-player-purple" data-audio-url="' . dol_escape_htmltag($fileUrl) . '" title="' . dol_escape_htmltag($lastAudio['name']) . '">';
                            $out4 .= '<i class="fas fa-play"></i>';
                            $out4 .= '</div>';
                        } else {
                            // Display disabled/empty state if no audio file instead of nothing to match table layout
                            $out4 .= '<div class="reedcrm-vocal-player reedcrm-vocal-player-purple disabled">';
                            $out4 .= '<i class="fas fa-play"></i>';
                            $out4 .= '</div>';
                        }
                        $out4 .= '</div>';
                        $out4 .= '</td>';

                        // Coordonnées - infos contact (nom tiers, email, tél, icônes)
                        $thirdPartyName = !empty($parameters['obj']->options_reedcrm_lastname) ? dol_escape_htmltag($parameters['obj']->options_reedcrm_lastname) : '';
                        $thirdPartyName2 = !empty($parameters['obj']->options_reedcrm_firstname) ? dol_escape_htmltag($parameters['obj']->options_reedcrm_firstname) : '';
                        $thirdPartyEmail = !empty($parameters['obj']->options_reedcrm_email) ? dol_escape_htmltag($parameters['obj']->options_reedcrm_email) : '';
                        $thirdPartyPhone = !empty($parameters['obj']->options_projectphone) ? dol_escape_htmltag($parameters['obj']->options_projectphone) : '';

                        // We can generate avatar using dolGetFirstLastname tooltip logic or just uncommenting logoHtml if needed
                        $out5 = '<td class="tdoverflowmax300 valignmiddle">';
                        $out5 .= '<div class="reedcrm-plist-coordonnees contact-inline-wrapper" data-project-id="' . $objId . '">';

                        $out5 .= '<div class="reedcrm-plist-coordonnees-avatar" style="width:24px; height:24px; display:inline-flex; align-items:center; justify-content:center; flex-shrink:0;">';
                        $out5 .= '<img src="' . dol_buildpath('/reedcrm/img/reedcrm_color.png', 1) . '" style="width:20px; height:20px; object-fit:contain;" alt="ReedCRM">';
                        $out5 .= '</div>';
                        
                        $out5 .= '<div class="reedcrm-plist-coordonnees-box">';
                        $out5 .= '<div class="reedcrm-plist-coordonnees-name" style="display: flex; align-items: center; border-left: 1px solid #dde8e5; padding-left: 8px;">';
                        $out5 .= '<i class="fas fa-address-book" style="color:#4d6468; margin-right:4px; flex-shrink: 0;"></i>';
                        $out5 .= '<span class="inline-edit-contact" data-field="lastname" data-val="' . dol_escape_htmltag($thirdPartyName) . '" style="cursor:pointer; border-bottom:1px dashed #c2d3d0; padding-bottom:1px; margin-right:4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyName ? $thirdPartyName : 'Nom') . '</span>';
                        $out5 .= '<span class="inline-edit-contact" data-field="firstname" data-val="' . dol_escape_htmltag($thirdPartyName2) . '" style="cursor:pointer; border-bottom:1px dashed #c2d3d0; padding-bottom:1px; flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyName2 ? $thirdPartyName2 : 'Prénom') . '</span>';
                        $out5 .= '</div>';
                        
                        $out5 .= '<div class="reedcrm-plist-coordonnees-email" style="display: flex; align-items: center; padding-left: 8px;">';
                        $out5 .= '<i class="fas fa-envelope" style="color:#4d6468; margin-right:4px; flex-shrink: 0;"></i>';
                        $out5 .= '<span class="inline-edit-contact" data-field="email" data-val="' . dol_escape_htmltag($thirdPartyEmail) . '" style="cursor:pointer; border-bottom:1px dashed #c2d3d0; padding-bottom:1px; flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyEmail ? $thirdPartyEmail : 'Email') . '</span>';
                        $out5 .= '</div>';
                        
                        // Hidden field for website to prevent JS errors
                        $out5 .= '<span class="inline-edit-contact" data-field="website" data-val="" style="display:none;"></span>';
                        $out5 .= '</div>';

                        $out5 .= '<div class="reedcrm-plist-coordonnees-phone-wrapper" style="margin-left: auto; text-align: right;">';
                        $out5 .= '<span class="inline-edit-contact" data-field="phone" data-val="' . dol_escape_htmltag($thirdPartyPhone) . '" style="cursor:pointer; border-bottom:1px dashed #c2d3d0; padding-bottom:1px; font-size: 13px; color: #1b393d; margin-right: 6px;">' . ($thirdPartyPhone ? reedcrm_format_phone($thirdPartyPhone) : 'Téléphone') . '</span>';
                        if ($thirdPartyPhone) {
                            $out5 .= '<a href="tel:' . dol_escape_htmltag(preg_replace('/[^0-9+]/', '', $thirdPartyPhone)) . '" title="Appeler" style="color: #4d6468; text-decoration: none;"><i class="fas fa-phone-alt fa-lg reedcrm-icon-hover" style="transition: color 0.2s;"></i></a>';
                        } else {
                            $out5 .= '<i class="fas fa-phone-alt fa-lg" style="color: #4d6468;"></i>';
                        }
                        $out5 .= '</div>';

                        $out5 .= '</div>';
                        $out5 .= '</td>';

                    }
                    $rowId = (int) $objId; ?>
                    <script>
                        (function () {
                            var rowId = <?php echo $rowId; ?>;
                            var $row = jQuery('tr[data-rowid="' + rowId + '"]');
                            var outJS = <?php echo json_encode($out); ?>;
                            var outJS2 = <?php echo json_encode($out2); ?>;
                            var outJS3 = <?php echo json_encode($out3); ?>;
                            var outJS4 = <?php echo json_encode($out4); ?>;
                            var outJS5 = <?php echo json_encode($out5); ?>;
                            var outJS6 = <?php echo json_encode($out6); ?>;
                            var commRelauchCell = $row.find('td[data-key="projet.commrelaunch"]');
                            var commTaskCell = $row.find('td[data-key="projet.commtask"]');
                            var probCell = $row.find("td.right").filter(function () { return jQuery(this).text().indexOf('%') >= 0; });
                            var vocalCell = $row.find('td[data-key="projet.vocal"]');
                            var coordonneesCell = $row.find('td[data-key="projet.contact_informations"]');
                            var descriptionCell = $row.find('td[data-key="projet.description"], td[data-key="ef.description"], td.projet_extras_description');

                            if (commRelauchCell.length) commRelauchCell.replaceWith(outJS);
                            if (!<?php echo (int) $hasOpportunity; ?>) return;
                            if (commTaskCell.length) commTaskCell.replaceWith(outJS2);
                            if (probCell.length) probCell.replaceWith(outJS3);
                            if (vocalCell.length) vocalCell.replaceWith(outJS4);
                            if (coordonneesCell.length) coordonneesCell.replaceWith(outJS5);
                            if (descriptionCell.length) descriptionCell.replaceWith(outJS6);
                        })();
                    </script>
                    <?php
                }
            }
        }

        if ($this->isContext($parameters, ['invoicelist', 'invoicereclist', 'thirdpartylist']) && reedcrm_feature_enabled('cardtools')) {
            $extrafieldName = 'options_notation_' . $object->element . '_contact';
            $obj            = $parameters['obj'] ?? null;
            if (isModEnabled('facture') && $user->hasRight('facture', 'lire') && is_object($obj) && property_exists($obj, $extrafieldName)) {
                if ($object->element == 'facturerec') {
                    $specialName = 'facture_rec';
                } else {
                    $specialName = $object->element;
                }
                $jQueryElement  = $specialName . '.notation_' . $object->element . '_contact';
                $out            = '<div class="wpeo-button button-strong ' . (($obj->$extrafieldName >= 80) ? 'button-green' : 'button-red') . '" style="padding: 0; line-height: 1;">';
                $out           .= '<span>' . $obj->$extrafieldName . '</span>';
                $out           .= '</div>'; ?>

                <script>
                    var objectElement = <?php echo "'" . $jQueryElement . "'"; ?>;
                    var outJS         = <?php echo json_encode($out); ?>;
                    var cell          = $('.liste > tbody > tr.oddeven').find('td[data-key="' + objectElement + '"]').last();
                    cell.html(outJS);
                </script>
                <?php
            }
        }

        // Last event of the invoice, see printFieldListFrom
        if ($this->isContext($parameters, ['invoicelist']) && is_object($parameters['obj'] ?? null)) {
            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            if (!empty($parameters['arrayfields'][REEDCRM_INVOICE_LIST_LAST_EVENT_KEY]['checked'])) {
                $this->resprints = reedcrm_invoice_list_last_event_value_cell($this->db, $parameters['obj']);
                // Counted once, on the first row, as the core counts its own columns for the total row
                if (empty($parameters['i']) && isset($parameters['totalarray']['nbfield'])) {
                    $parameters['totalarray']['nbfield']++;
                }
            }
        }

        // Tags of the third party, of the contact or of the project, read by printFieldListSelect
        $listTags = $this->getShownListTags($parameters);
        if (!empty($listTags) && is_object($parameters['obj'] ?? null)) {
            global $param;

            $this->resprints = reedcrm_list_tags_value_cell($this->db, $parameters['obj'], $listTags, (string) ($param ?? ''));
            if (empty($parameters['i']) && isset($parameters['totalarray']['nbfield'])) {
                $parameters['totalarray']['nbfield']++;
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the formConfirm hook
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function formConfirm(array $parameters, $object): int
    {
        if (strpos($parameters['context'], 'propalcard') !== false) {
            if (empty($object->thirdparty->id)) {
                $object->fetch_thirdparty();
            }

            // Red banner on top of the card while the proposal carries the "not billed" tag and no invoice bills it yet
            require_once __DIR__ . '/../lib/reedcrm_propal_unbilled.lib.php';
            if (reedcrm_feature_enabled('billinggaps') && reedcrmPropalUnbilledIsTaggedAndUnbilled($this->db, (int) $object->id)) {
                global $conf, $langs;

                $langs->load('reedcrm@reedcrm');
                $unbilledBannerMessage = $langs->trans('PropalUnbilledBanner');
                ob_start();
                require __DIR__ . '/../core/tpl/reedcrm_unbilled_banner.tpl.php';
                $this->resprints = ob_get_clean();
            }
        }

        if (strpos($parameters['context'], 'contractcard') !== false) {
            // Same red banner as the proposals, but Dolibarr has no tag on the contracts: the rule is checked live
            require_once __DIR__ . '/../lib/reedcrm_contract_unbilled.lib.php';
            if (reedcrm_feature_enabled('billinggaps') && reedcrmContractIsUnbilled($this->db, (int) $object->id)) {
                global $conf, $langs;

                $langs->load('reedcrm@reedcrm');
                $unbilledBannerMessage = $langs->trans('ContractUnbilledBanner');
                ob_start();
                require __DIR__ . '/../core/tpl/reedcrm_unbilled_banner.tpl.php';
                $this->resprints = ob_get_clean();
            }
        }

        // Money banner on top of the ticket card (#1242) : who pays, what is covered, what is left to bill
        if ($this->isContext($parameters, ['ticketcard']) && $object instanceof Ticket && !empty($object->id) && getDolGlobalInt('REEDCRM_TICKET_MONEY_BANNER', 1)) {
            global $conf, $langs, $user;

            if ($user->hasRight('reedcrm', 'read') && reedcrm_feature_enabled('ticketfollowup')) {
                require_once __DIR__ . '/reedcrmticketmoney.class.php';

                $langs->load('reedcrm@reedcrm');
                $money = new ReedcrmTicketMoney($this->db);
                if ($money->load(['ticket_ids' => [(int) $object->id]]) > 0 && ($moneyTicket = $money->getTicket((int) $object->id)) !== null) {
                    $moneySociety    = $moneyTicket->fk_soc > 0 ? $money->getSociety($moneyTicket->fk_soc) : null;
                    $moneyCardUrl    = DOL_URL_ROOT . '/ticket/card.php?id=' . ((int) $object->id);
                    $moneyListUrl    = dol_buildpath('/reedcrm/view/ticket_money.php', 1);
                    $moneyCanLogTime = $user->hasRight('ticket', 'write');
                    $moneyCanBill    = $user->hasRight('facture', 'creer');
                    $moneyCanQuote   = $user->hasRight('propal', 'creer');
                    $moneyInReserve  = $money->isInReserve($moneyTicket);

                    $html = '';
                    // Reason asked before a ticket is given away
                    if (GETPOST('action', 'aZ09') === 'reedcrm_money_free' && $moneyCanLogTime) {
                        require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
                        $form     = new Form($this->db);
                        $question = [['type' => 'text', 'name' => 'reedcrm_billing_note', 'label' => $langs->trans('TicketMoneyFreeReason'), 'value' => '', 'morecss' => 'minwidth300']];
                        $html    .= $form->formconfirm($moneyCardUrl, $langs->trans('TicketMoneyActionFree'), $langs->trans('TicketMoneyFreeConfirm', $object->ref), 'reedcrm_money_confirm_free', $question, 'yes', 1);
                    }

                    ob_start();
                    require __DIR__ . '/../core/tpl/reedcrm_ticket_money_banner.tpl.php';
                    $html .= ob_get_clean();

                    $this->resprints = $html;
                }
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the completeTabsHead function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function completeTabsHead(array $parameters): int
    {
        global $langs, $user;

        // "Newsletters" tab of the contacts and of the third parties: the mails received, and whether a contact
        // still receives them. Told by the object, the tabs are printed by several pages of different contexts
        // The prepare_head() functions call the hook twice (core tabs, then the tabs of the modules): added once
        $tabObject = $parameters['object'] ?? null;
        $tabThere  = in_array('reedcrmnewsletter', array_column(array_filter((array) ($parameters['head'] ?? []), 'is_array'), 2), true);
        if (!$tabThere && ($parameters['mode'] ?? '') === 'add' && is_object($tabObject) && in_array($tabObject->element ?? '', ['contact', 'societe'], true) && !empty($tabObject->id)
            && isModEnabled('reedcrm') && $user->hasRight('reedcrm', 'newsletter', 'read')) {
            require_once __DIR__ . '/../lib/reedcrm_newsletter.lib.php';
            $langs->load('reedcrm@reedcrm');

            $isThirdparty = $tabObject->element === 'societe';
            $nbReceived   = reedcrm_newsletter_count_received($this->db, $isThirdparty ? 'thirdparty' : 'contact', (int) $tabObject->id);
            $rank         = count($parameters['head']);
            $parameters['head'][$rank][0] = dol_buildpath('/reedcrm/view/newsletter/newsletter_received.php', 1) . '?' . ($isThirdparty ? 'socid=' : 'contactid=') . ((int) $tabObject->id);
            $parameters['head'][$rank][1] = $langs->trans('Newsletters') . ($nbReceived > 0 ? '<span class="badge marginleftonlyshort">' . $nbReceived . '</span>' : '');
            $parameters['head'][$rank][2] = 'reedcrmnewsletter';
        }

        if ($this->isContext($parameters, ['invoicereccard', 'invoicereccontact']) && ($parameters['mode'] ?? '') === 'add') {
            $nbContact = 0;
            // Enable caching of thirdrparty count Contacts
            require_once DOL_DOCUMENT_ROOT . '/core/lib/memory.lib.php';
            $cacheKey      = 'count_contacts_thirdparty_' . $parameters['object']->id;
            $dataRetrieved = dol_getcache($cacheKey);

            if (!is_null($dataRetrieved)) {
                $nbContact = $dataRetrieved;
            } else {
                $sql  = "SELECT COUNT(p.rowid) as nb";
                $sql .= " FROM " . MAIN_DB_PREFIX . "socpeople as p";
                $sql .= " WHERE p.fk_soc = " . $parameters['object']->socid;
                $resql = $this->db->query($sql);
                if ($resql) {
                    $obj       = $this->db->fetch_object($resql);
                    $nbContact = $obj->nb;
                }

                dol_setcache($cacheKey, $nbContact, 120); // If setting cache fails, this is not a problem, so we do not test result
            }
            // Append the tab instead of overwriting index 1, which is the native "InvoicesGeneratedFromRec" tab on recurring invoices.
            $rank = count($parameters['head']);
            $parameters['head'][$rank][0] = dol_buildpath('/reedcrm/view/contact.php', 1) . '?id=' . $parameters['object']->id;
            $parameters['head'][$rank][1] = $langs->trans('ContactsAddresses');
            if ($nbContact > 0) {
                $parameters['head'][$rank][1] .= '<span class="badge marginleftonlyshort">' . $nbContact . '</span>';
            }
            $parameters['head'][$rank][2] = 'contact';
        }

        if (strpos($parameters['context'], 'main') !== false) {
            if (!empty($parameters['head'])) {
                foreach ($parameters['head'] as $headKey => $headTab) {
                    if (is_array($headTab) && count($headTab) > 0) {
                        if (isset($headTab[2]) && $headTab[2] === 'address' && is_string($headTab[1]) && strpos($headTab[1], $langs->transnoentities('Addresses')) !== false && strpos($headTab[1], 'badge') === false) {
                            $listContact = $parameters['object']->liste_contact();
                            $contactCount = 0;
                            if ($listContact != -1) {
                                $filteredContact = array_filter($listContact, function ($var) {return $var['code'] == 'PROJECTADDRESS';});
                                $contactCount    = count($filteredContact);
                            }
                            $parameters['head'][$headKey][1] .= '<span class="badge marginleftonlyshort">' . $contactCount . '</span>';
                        }
                    }
                }
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the addMoreMassActions function
     *
     * @param   array $parameters Hook metadatas (context, etc...)
     * @return  int               < 0 on error, 0 on success, 1 to replace standard code
     */
    public function addMoreMassActions($parameters)
    {
        global $user, $langs;

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && reedcrm_feature_enabled('opportunity')) {
            $selected = '';
            $ret      = '';

            if (GETPOST('massaction') == 'assignOppStatus') {
                $selected = ' selected="selected" ';
            }
            $ret .= '<option value="assignOppStatus"' . $selected . '>% Statut Opp.</option>';

            $selectedVal = '';
            if (GETPOST('massaction') == 'validateProject') {
                $selectedVal = ' selected="selected" ';
            }
            $iconValide = '<span class="fas fa-check fa-fw paddingright"></span> ';
            $labelValide = $langs->trans('Validate');
            if ($labelValide == 'Validate') $labelValide = 'Validé';
            $ret .= '<option value="validateProject"' . $selectedVal . ' data-html="' . dol_escape_htmltag($iconValide . $labelValide) . '">' . $labelValide . '</option>';

            $langs->load('reedcrm@reedcrm');
            $iconOpportunity  = '<span class="fas fa-project-diagram fa-fw paddingright"></span> ';
            $labelOpportunity = $langs->trans('MassSetOpportunity');
            $ret .= '<option value="setOpportunity" data-html="' . dol_escape_htmltag($iconOpportunity . $labelOpportunity) . '">' . $labelOpportunity . '</option>';

            $this->resprints .= $ret;
        }

        $isTargetContext = strpos($parameters['context'], 'projectlist') !== false
            || strpos($parameters['context'], 'propallist') !== false;

        if ($isTargetContext && $user->hasRight('reedcrm', 'call_list', 'write') && reedcrm_feature_enabled('calllist')) {
            $selected = GETPOST('massaction') == 'addToCallList' ? ' selected="selected"' : '';
            $iconCallList = '<span class="fas fa-headset fa-fw paddingright"></span> ';
            $labelCallList = $langs->trans('AddToCallList');
            $this->resprints .= '<option value="addToCallList"' . $selected . ' data-html="' . dol_escape_htmltag($iconCallList . $labelCallList) . '">' . $labelCallList . '</option>';
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the doPreMassActions function
     *
     * @param   array $parameters Hook metadatas (context, etc...)
     * @return  int               < 0 on error, 0 on success, 1 to replace standard code
     */
    public function doPreMassActions($parameters)
    {
        global $user, $langs;

        $massAction = GETPOST('massaction');

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && $massAction == 'assignOppStatus') {
            require_once DOL_DOCUMENT_ROOT . '/core/class/html.formprojet.class.php';

            $formproject = new FormProjets($this->db);

            $out  = '<div style="padding: 10px 0 20px 0;">';
            $out .= '<fieldset>';
            $out .= '<legend>% Statut Opp.</legend>';
            $out .= '<table>';

            $out .= '<tr>';
            $out .= '<td><label>' . $langs->trans('OpportunityStatus') . '</label></td>';
            $out .= '<td>' . $formproject->selectOpportunityStatus('opp_status', '', 1, 0, 0, 0, '', 0, 1) . '</td>';
            $out .= '</tr>';

            $out .= '</table>';

            $referer    = $_SERVER['HTTP_REFERER'] ?? '';
            $parsed     = parse_url($referer);
            $returnUrl  = ($parsed['path'] ?? $_SERVER['PHP_SELF']) . (isset($parsed['query']) ? '?' . $parsed['query'] : '');

            $out .= '<input type="hidden" name="oppStatus" value="projet" />';
            $out .= '<input type="hidden" name="massaction" value="assignOppStatus" />';
            $out .= '<input type="hidden" name="return_url" value="' . dol_htmlentities($returnUrl) . '" />';

            $out .= '<div style="margin-top: 20px;">';
            $out .= '<button class="button" type="submit" name="massaction_confirm" value="assignOppStatus">' . $langs->trans('Apply') . '</button>';
            $out .= '<button class="button" type="submit" name="massaction" value="">' . $langs->trans('Cancel') . '</button>';
            $out .= '</div>';

            $out .= '</fieldset>';
            $out .= '</div>';

            $this->resprints = $out;
        }

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && $massAction == 'validateProject') {
            $out  = '<div style="padding: 10px 0 20px 0;">';
            $out .= '<fieldset>';
            $out .= '<legend>' . ($langs->trans('Validate') !== 'Validate' ? $langs->trans('Validate') : 'Validé') . '</legend>';
            $out .= '<p>' . ($langs->trans('ConfirmMassValidate') !== 'ConfirmMassValidate' ? $langs->trans('ConfirmMassValidate') : 'Êtes-vous sûr de vouloir valider les projets sélectionnés ?') . '</p>';

            $referer    = $_SERVER['HTTP_REFERER'] ?? '';
            $parsed     = parse_url($referer);
            $returnUrl  = ($parsed['path'] ?? $_SERVER['PHP_SELF']) . (isset($parsed['query']) ? '?' . $parsed['query'] : '');

            $out .= '<input type="hidden" name="massaction" value="validateProject" />';
            $out .= '<input type="hidden" name="return_url" value="' . dol_htmlentities($returnUrl) . '" />';

            $out .= '<div style="margin-top: 20px;">';
            $out .= '<button class="button" type="submit" name="massaction_confirm" value="validateProject">' . $langs->trans('Confirm') . '</button>';
            $out .= '<button class="button" type="submit" name="massaction" value="">' . $langs->trans('Cancel') . '</button>';
            $out .= '</div>';

            $out .= '</fieldset>';
            $out .= '</div>';

            $this->resprints = $out;
        }

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && $massAction == 'setOpportunity' && !empty($parameters['toselect'])) {
            $langs->load('reedcrm@reedcrm');

            // The list is already a form, the confirmation must not open another one
            $form            = new Form($this->db);
            $this->resprints = $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('MassSetOpportunity'), $langs->trans('MassSetOpportunityQuestion', count($parameters['toselect'])), 'setOpportunity', null, 'yes', 0, 200, 500, 1);
        }

        $isTargetContext = strpos($parameters['context'], 'projectlist') !== false
            || strpos($parameters['context'], 'propallist') !== false;

        if ($isTargetContext && $user->hasRight('reedcrm', 'call_list', 'write') && $massAction == 'addToCallList') {
            dol_include_once('/reedcrm/class/calllist.class.php');
            dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

            $callList  = new CallList($this->db);
            $callLists = $callList->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, ['customsql' => 't.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')']);
            if (is_array($callLists)) {
                $callLists = array_filter($callLists, static fn(SaturneObject $list): bool => $list instanceof CallList && reedcrm_call_list_user_can_add($user, $list));
            }

            $out  = '<div style="padding: 10px 0 20px 0;">';
            $out .= '<fieldset>';
            $out .= '<legend>' . $langs->trans('SelectCallList') . '</legend>';
            $out .= '<table>';
            $out .= '<tr>';
            $out .= '<td><label for="fk_call_list">' . $langs->trans('CallList') . '</label></td>';
            $out .= '<td>';
            $out .= '<select id="fk_call_list" name="fk_call_list" class="flat">';
            if (is_array($callLists) && !empty($callLists)) {
                foreach ($callLists as $cl) {
                    $out .= '<option value="' . $cl->id . '">' . dol_htmlentities($cl->ref . ' — ' . $cl->label) . '</option>';
                }
            } else {
                $out .= '<option value="">' . $langs->trans('NoActiveCallList') . '</option>';
            }
            $out .= '</select>';
            $out .= '</td>';
            $out .= '</tr>';
            $out .= '</table>';
            $referer    = $_SERVER['HTTP_REFERER'] ?? '';
            $parsed     = parse_url($referer);
            $returnUrl  = ($parsed['path'] ?? $_SERVER['PHP_SELF']) . (isset($parsed['query']) ? '?' . $parsed['query'] : '');

            $out .= '<input type="hidden" name="massaction" value="addToCallList" />';
            $out .= '<input type="hidden" name="return_url" value="' . dol_htmlentities($returnUrl) . '" />';
            $out .= '<div style="margin-top: 20px;">';
            $out .= '<button class="button" type="submit" name="massaction_confirm" value="addToCallList">' . $langs->trans('Confirm') . '</button>';
            $out .= '<button class="button" type="submit" name="massaction" value="">' . $langs->trans('Cancel') . '</button>';
            $out .= '</div>';
            $out .= '</fieldset>';
            $out .= '</div>';

            $this->resprints = $out;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the doMassActions function
     *
     * @param  array  $parameters Hook metadatas (context, etc...)
     * @param  Object $object
     * @return int                < 0 on error, 0 on success, 1 to replace standard code
     */
    public function doMassActions($parameters, $object)
    {
        global $user, $langs;

        $massActionConfirm = GETPOST('massaction_confirm');
        $oppStatus         = GETPOST('opp_status');

        // MASS ACTION
        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && $massActionConfirm == 'assignOppStatus') {

            $toSelect = $parameters['toselect'];

            if (empty($toSelect)) {
                $this->error = $langs->trans('ErrorSelectAtLeastOne');
                return 0;
            }

            if ($toSelect > 0) {
                $count = 0;
                $res   = 0;

                foreach ($toSelect as $selectedId) {
                    $object->fetch($selectedId);
                    $object->fk_opp_status = $oppStatus;

                    $res = $object->setValueFrom('fk_opp_status', $oppStatus, 'projet');

                    if ($res <= 0) {
                        $this->errors[] = $object->errorsToString();
                        return -1;
                    } else {
                        $count++;
                    }
                }

                if ($res > 0) {
                    setEventMessages($langs->trans('OppStatusAssignedTo', $count), []);
                    $returnUrl = GETPOST('return_url', 'alpha');
                    $redirectUrl = !empty($returnUrl) ? $returnUrl : $_SERVER['PHP_SELF'] . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
                    header('Location: ' . $redirectUrl);
                    exit;
                }
            }
        }

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && $massActionConfirm == 'validateProject') {
            $toSelect = $parameters['toselect'];

            if (empty($toSelect)) {
                $this->error = $langs->trans('ErrorSelectAtLeastOne');
                return 0;
            }

            if ($toSelect > 0) {
                $count = 0;
                $res   = 0;

                foreach ($toSelect as $selectedId) {
                    $resFetch = $object->fetch($selectedId);
                    if ($resFetch > 0 && $object->statut == 0) {
                        $res = $object->setValid($user);
                        if ($res <= 0) {
                            $this->errors[] = $object->errorsToString();
                        } else {
                            $count++;
                        }
                    }
                }

                if (empty($this->errors)) {
                    setEventMessage($langs->trans('RecordSaved'), 'mesgs');
                } else {
                    setEventMessage($this->errors, 'errors');
                }

                $returnUrl = GETPOST('return_url', 'alpha');
                $redirectUrl = !empty($returnUrl) ? $returnUrl : $_SERVER['PHP_SELF'] . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
                header('Location: ' . $redirectUrl);
                exit;
            }
        }

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer') && GETPOST('action', 'aZ09') == 'setOpportunity' && GETPOST('confirm', 'alpha') == 'yes') {
            require_once __DIR__ . '/../lib/reedcrm_function.lib.php';
            $langs->load('reedcrm@reedcrm');

            $countSet      = 0;
            $countAlready  = 0;
            $forbiddenRefs = [];

            $this->db->begin();

            foreach ($parameters['toselect'] as $selectedId) {
                $project = new Project($this->db);
                if ($project->fetch((int) $selectedId) <= 0) {
                    continue;
                }
                if ($project->restrictedProjectArea($user, 'write') <= 0) {
                    $forbiddenRefs[] = $project->ref;
                    continue;
                }
                if (!empty($project->usage_opportunity)) {
                    $countAlready++;
                    continue;
                }

                // An opportunity without status is left out of the open opportunities, the probability already set gives it
                $result = 1;
                $status = reedcrm_get_opp_status_for_percent((int) $project->opp_percent);
                if (empty($project->opp_status) && $status > 0) {
                    $result = $project->setValueFrom('fk_opp_status', $status, '', null, 'int', '', $user);
                }
                if ($result > 0) {
                    $project->context['actionmsgmore'] = $langs->transnoentities('MassSetOpportunity');
                    $result = $project->setValueFrom('usage_opportunity', 1, '', null, 'int', '', $user, 'PROJECT_MODIFY');
                }
                if ($result <= 0) {
                    $this->db->rollback();
                    $this->errors[] = $project->ref . ' : ' . $project->errorsToString();
                    return -1;
                }
                $countSet++;
            }

            $this->db->commit();

            if ($countSet > 0) {
                setEventMessages($langs->trans('MassSetOpportunityDone', $countSet), null, 'mesgs');
            }
            if ($countAlready > 0) {
                setEventMessages($langs->trans('MassSetOpportunityAlready', $countAlready), null, 'warnings');
            }
            if (!empty($forbiddenRefs)) {
                setEventMessages($langs->trans('MassSetOpportunityForbidden', implode(', ', $forbiddenRefs)), null, 'warnings');
            }
        }

        $isTargetContext = strpos($parameters['context'], 'projectlist') !== false
            || strpos($parameters['context'], 'propallist') !== false;

        if ($isTargetContext && $user->hasRight('reedcrm', 'call_list', 'write') && $massActionConfirm == 'addToCallList') {
            dol_include_once('/reedcrm/class/calllist.class.php');
            dol_include_once('/reedcrm/class/calllistline.class.php');

            $fkCallList = GETPOSTINT('fk_call_list');
            $toSelect   = $parameters['toselect'];

            if (empty($toSelect)) {
                $this->errors[] = $langs->trans('ErrorSelectAtLeastOne');
                return -1;
            }

            $callList = new CallList($this->db);
            if ($callList->fetch($fkCallList) <= 0) {
                $this->errors[] = $langs->trans('CallListNotFound');
                return -1;
            }
            if (!in_array($callList->status, [CallList::STATUS_DRAFT, CallList::STATUS_ACTIVE])) {
                $this->errors[] = $langs->trans('CallListCannotAddToArchivedList');
                return -1;
            }

            dol_include_once('/reedcrm/lib/reedcrm_call_list.lib.php');

            $isProjectContext = strpos($parameters['context'], 'projectlist') !== false;
            $elementType      = $isProjectContext ? 'project' : 'propal';
            $countAdded       = 0;

            foreach ($toSelect as $selectedId) {
                $addResult = reedcrm_add_element_to_call_list($this->db, $user, $fkCallList, $elementType, (int) $selectedId);
                if (!empty($addResult['success'])) {
                    $countAdded++;
                } elseif (!empty($addResult['message'])) {
                    $style = ($addResult['message'] === $langs->transnoentitiesnoconv('CallListWidgetDuplicate')) ? 'warnings' : 'errors';
                    setEventMessages($addResult['message'], null, $style);
                }
            }

            if ($countAdded > 0) {
                setEventMessages($langs->trans('CallListAddedCount', $countAdded), null, 'mesgs');
            }

            $returnUrl = GETPOST('return_url');
            if (empty($returnUrl) || strpos($returnUrl, '/') !== 0 || strpos($returnUrl, '//') === 0) {
                $returnUrl = $_SERVER['PHP_SELF'];
            }
            header('Location: ' . $returnUrl);
            exit;
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturneExtendGetObjectsMetadata hook : register ReedCRM objects in the
     * generic saturne object registry so they can use saturne_list.php, the agenda, attendants, etc.
     *
     * @param  array $parameters Hook metadatas (objectsMetadata, objectType)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneExtendGetObjectsMetadata(array $parameters): int
    {
        // Paths relative to DOL_DOCUMENT_ROOT as installed (custom/reedcrm on a standard install): Saturne < 23.3.0 and older
        // readers prepend DOL_DOCUMENT_ROOT, newer ones use dol_buildpath(). Bare name only outside the main document root
        $moduleDir  = dol_buildpath('/reedcrm', 0);
        $modulePath = strpos($moduleDir, DOL_DOCUMENT_ROOT . '/') === 0 ? substr($moduleDir, strlen(DOL_DOCUMENT_ROOT) + 1) : 'reedcrm';

        $this->results['call_list'] = [
            'mainmenu'       => 'reedcrm',
            'leftmenu'       => 'call_list',
            'langs'          => 'CallList',
            'langfile'       => 'reedcrm@reedcrm',
            'picto'          => 'fontawesome_fa-phone_fas_#014751',
            'color'          => '#014751',
            'class_name'     => 'CallList',
            'name_field'     => 'ref',
            'post_name'      => 'fk_call_list',
            'link_name'      => 'call_list',
            'tab_type'       => 'call_list',
            'table_element'  => 'reedcrm_call_list',
            'hook_name_card' => 'call_listcard',
            'hook_name_list' => 'call_list_list',
            'create_url'     => $modulePath . '/view/call_list_card.php',
            'list_url'       => $modulePath . '/view/call_list_list.php',
            // Same order as the selectors of the cards and of the PWA: the position, then the label
            'defaultsort'    => 't.position,t.label',
            'defaultorder'   => 'ASC,ASC',
            // The call lists are ordered by hand (1 - Hot, 2 - Negotiation...): the sort chosen must stay
            'remember_sort'  => 1,
            'class_path'     => $modulePath . '/class/calllist.class.php',
            'lib_path'       => $modulePath . '/lib/reedcrm_call_list.lib.php',
        ];

        $this->results['pocketrecording'] = [
            'mainmenu'       => 'reedcrm',
            'leftmenu'       => 'pocketrecording',
            'langs'          => 'PocketRecording',
            'langfile'       => 'reedcrm@reedcrm',
            'picto'          => 'fontawesome_fa-microphone_fas_#014751',
            'color'          => '#014751',
            'class_name'     => 'PocketRecording',
            'name_field'     => 'ref',
            'post_name'      => 'fk_pocketrecording',
            'link_name'      => 'pocketrecording',
            'tab_type'       => 'pocketrecording',
            'table_element'  => 'reedcrm_pocket_recording',
            'hook_name_card' => 'pocketrecordingcard',
            'hook_name_list' => 'pocketrecordinglist',
            'create_url'     => $modulePath . '/view/pocketrecording/pocketrecording_card.php',
            'list_url'       => $modulePath . '/view/pocketrecording/pocketrecording_list.php',
            'defaultsort'    => 't.recording_date',
            'defaultorder'   => 'DESC',
            'class_path'     => $modulePath . '/class/pocketrecording.class.php',
            'lib_path'       => $modulePath . '/lib/reedcrm_pocketrecording.lib.php',
        ];

        $this->results['newsletter'] = [
            'mainmenu'       => 'reedcrm',
            'leftmenu'       => 'newsletter',
            'langs'          => 'Newsletter',
            'langfile'       => 'reedcrm@reedcrm',
            'picto'          => 'fontawesome_fa-envelope-open-text_fas_#014751',
            'color'          => '#014751',
            'class_name'     => 'ReedcrmNewsletter',
            'name_field'     => 'ref',
            'post_name'      => 'fk_newsletter',
            'link_name'      => 'newsletter',
            'tab_type'       => 'newsletter',
            'table_element'  => 'reedcrm_newsletter',
            'hook_name_card' => 'newslettercard',
            'hook_name_list' => 'newsletterlist',
            'create_url'     => $modulePath . '/view/newsletter/newsletter_card.php',
            'list_url'       => $modulePath . '/view/newsletter/newsletter_list.php',
            'defaultsort'    => 't.rowid',
            'defaultorder'   => 'DESC',
            'class_path'     => $modulePath . '/class/reedcrmnewsletter.class.php',
            'lib_path'       => $modulePath . '/lib/reedcrm_newsletter.lib.php',
        ];

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the emailElementlist hook : a type of email template for the newsletters, so that the
     * administrator can write them in the setup of the email templates and pick them on a newsletter
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function emailElementlist(array $parameters): int
    {
        global $langs;

        if (!$this->isContext($parameters, ['emailtemplates']) || !isModEnabled('reedcrm')) {
            return 0;
        }

        $langs->load('reedcrm@reedcrm');

        $this->results = [
            'reedcrm_newsletter' => img_picto('', 'fontawesome_fa-envelope-open-text_fas_#014751', 'class="pictofixedwidth"') . dol_escape_htmltag($langs->trans('NewsletterTemplateType_reedcrm_newsletter')),
        ];

        return 0;
    }

    /**
     * Overloading the getElementProperties hook : tell the core where the class of a call list lives
     *
     * The generic Saturne list edits its cells in place through saturne_update_field.php, which loads the
     * object with fetchObjectByElement() from its element: the core reads call_list as a module of its own,
     * not enabled, and the position or the label typed in the list of call lists was never saved
     *
     * @param  array $parameters Hook metadata (elementType, elementProperties)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function getElementProperties(array $parameters): int
    {
        if (($parameters['elementType'] ?? '') === 'call_list') {
            $this->results = [
                'module'        => 'reedcrm',
                'element'       => 'call_list',
                'subelement'    => 'call_list',
                'table_element' => 'reedcrm_call_list',
                'classpath'     => 'reedcrm/class',
                'classfile'     => 'calllist',
                'classname'     => 'CallList',
            ];
        }

        // The events of the sendings of the newsletters (see ReedcrmNewsletter::AGENDA_ELEMENT_TYPE), so that an event
        // can be added by hand from the card. Not the bare "newsletter": the inline edit of Saturne would then write any
        // field of a newsletter (status, body, sender) with the write right only, past the checks of its card
        if (($parameters['elementType'] ?? '') === 'reedcrmnewsletter@reedcrm') {
            $this->results = [
                'module'        => 'reedcrm',
                'element'       => 'newsletter',
                'subelement'    => 'newsletter',
                'table_element' => 'reedcrm_newsletter',
                'classpath'     => 'reedcrm/class',
                'classfile'     => 'reedcrmnewsletter',
                'classname'     => 'ReedcrmNewsletter',
            ];
        }

        return 0;
    }

    /**
     * Overloading the saturneListAddCustomFields hook : inject custom fields for the project, propal and call list lists
     *
     * @param  array        $parameters Hook metadatas (objectType, excludeFields)
     * @param  CommonObject $object     The object to process
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneListAddCustomFields(array $parameters, CommonObject $object): int
    {
        // Project list: merge the individual contact extrafields into a single "Coordonnées" column
        if ($parameters['objectType'] === 'project') {
            global $extrafields;

            // Merge the opportunity fields (status, probability, amount) into one column
            $object->fields['opportunity_details'] = ['label' => 'Statut Opp.', 'enabled' => 1, 'position' => 75, 'visible' => 1, 'csslist' => 'minwidth150', 'disablesort' => 1];
            foreach (['fk_opp_status', 'opp_percent', 'opp_amount'] as $oppField) {
                if (isset($object->fields[$oppField])) {
                    $object->fields[$oppField]['visible'] = 0; // hidden as standalone columns, still selected + read by the combined renderer
                }
            }
            if (isset($object->fields['fk_opp_status'])) {
                $object->fields['fk_opp_status']['label'] = 'Statut Opp.';
            }
            if (isset($object->fields['opp_percent'])) {
                $object->fields['opp_percent']['label'] = '% Opp.';
            }
            if (isset($object->fields['opp_amount'])) {
                $object->fields['opp_amount']['label'] = 'Montant opp.';
            }

            // Merge the start/end dates into one "Dates" column, using dateo as the base to get native date filtering
            if (isset($object->fields['dateo'])) {
                $object->fields['dateo']['label'] = 'Dates';
                $object->fields['dateo']['type'] = 'date';
                $object->fields['dateo']['csslist'] = 'nowraponall minwidth150';
                $object->fields['dateo']['disablesort'] = 1;
                $object->fields['dateo']['visible'] = 1;
            }
            if (isset($object->fields['datee'])) {
                $object->fields['datee']['visible'] = 0; // hidden as standalone column
            }

            // Center the status (État) column header + cells
            if (isset($object->fields['fk_statut'])) {
                $object->fields['fk_statut']['csslist'] = 'center';
            }

            // Merge the individual contact extrafields into one "Coordonnées" column. It sorts on the name of the
            // contact, which the printFieldListSelect hook selects under the name of the column (empty otheralias),
            // and filters on the values of the cell (printFieldListSearch)
            $object->fields['contact_details'] = ['type' => 'varchar(255)', 'label' => 'ContactInformations', 'enabled' => 1, 'position' => 161, 'visible' => 1, 'csslist' => 'minwidth200', 'otheralias' => ''];
            foreach (['reedcrm_lastname', 'reedcrm_firstname', 'reedcrm_email', 'projectphone'] as $efName) {
                if (isset($extrafields->attributes[$object->table_element]['list'][$efName])) {
                    $extrafields->attributes[$object->table_element]['list'][$efName] = 0;
                }
            }

            // Declutter the list by hiding redundant (already shown in a merged cell) and technical
            // extrafield columns by default — users can re-enable them via the "Colonnes" picker.
            $hiddenByDefault = [
                'reedcrm_website',      // shown in the Coordonnées cell
                'commrelaunch',         // count shown in the Relances column
                'qc_frequency',         // DigiQuali control frequency, not CRM
                'projecturlgithub1',    // technical
                'easy_url_all_link',    // technical
                'reedcrm_gravityform',  // technical
                'opporigin',            // situational
                'opprefusal',           // situational
                'commtask',             // situational
                'projectaddress',       // rarely needed in the list
            ];
            foreach ($hiddenByDefault as $efName) {
                if (isset($extrafields->attributes[$object->table_element]['list'][$efName])) {
                    $extrafields->attributes[$object->table_element]['list'][$efName] = 0;
                }
            }

            // Commercial relaunch column (call / email / rdv / other counters + quick add). The column filter
            // sorts it on the numbers of its two buttons (sortkeys), selected by printFieldListSelect when in use
            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';
            if (reedcrm_feature_enabled('relaunch')) {
                $object->fields['relauch_commercial'] = ['label' => 'CommercialsRelaunching', 'enabled' => 1, 'position' => 160, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1, 'sortkeys' => reedcrm_get_relaunch_sort_keys()];
            }

            // Photos and voice note taken with the opportunity (quick creation, PWA), read from the
            // project documents directory : neither sortable nor searchable. The type is only there
            // for the shape of $fields, the cell is always rendered by the hook
            $object->fields['photo'] = ['type' => 'varchar(255)', 'label' => 'Photos', 'enabled' => 1, 'position' => 162, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1];
            $object->fields['vocal'] = ['type' => 'varchar(255)', 'label' => 'Vocal',  'enabled' => 1, 'position' => 163, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1];

            // Where the opportunity is: thumbnail of the map centred on its address contact, opening the map of ReedCRM
            $object->fields['map'] = ['type' => 'varchar(255)', 'label' => 'Map', 'enabled' => (int) reedcrm_feature_enabled('map'), 'position' => 164, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1, 'noedit' => 1];

            // The description, next to the label (three lines, the rest in the tooltip). It stays a real column: the
            // generic text filter of the list searches it
            if (isset($object->fields['description'])) {
                $object->fields['description']['visible']  = 1;
                $object->fields['description']['position'] = 17; // after the label (17 too, which comes first in the fields)
                $object->fields['description']['csslist']  = 'minwidth200 maxwidth300';
                $object->fields['description']['noedit']   = 1;
            }

            // Lifecycle timeline of the card, in a compact form. The column sorts on the current step,
            // whose rank the printFieldListSelect hook selects under the name of the column: the empty
            // otheralias makes the title sort on that name rather than on t.lifecycle. It filters on the
            // milestones reached (printFieldListSearch)
            require_once __DIR__ . '/../lib/reedcrm_lifecycle.lib.php';
            $object->fields['lifecycle'] = ['type' => 'integer', 'label' => 'LifecycleStep', 'helplist' => 'LifecycleStepHelp', 'enabled' => 1, 'position' => 76, 'visible' => 1, 'csslist' => 'minwidth200', 'noedit' => 1, 'otheralias' => '', 'searchmulti' => 1, 'arrayofkeyval' => reedcrm_lifecycle_project_step_labels()];

            // Thirdparty of the opportunity, where the core puts it: the project only carries its id (fk_soc,
            // hidden). The printFieldListSelect hook selects what the link to the thirdparty needs, sparing one
            // fetch per row, and its name under the name of the column, on which the column sorts
            global $langs;
            $langs->load('companies');
            $object->fields['thirdparty_name'] = ['type' => 'varchar(255)', 'label' => 'ThirdParty', 'enabled' => 1, 'position' => 20, 'visible' => 1, 'csslist' => 'minwidth150', 'noedit' => 1, 'otheralias' => ''];

            // Tags/categories column, like the ticket list has : a project carries its tags in
            // llx_categorie_project, and the tag filter of the list header does the filtering,
            // so the column is neither sortable nor searchable on its own
            $virtualFields = ['contact_details', 'opportunity_details', 'relauch_commercial', 'photo', 'vocal', 'map', 'lifecycle', 'thirdparty_name'];
            if (isModEnabled('categorie')) {
                $object->fields['categories'] = ['label' => 'Categories', 'enabled' => 1, 'position' => 18, 'visible' => 1, 'csslist' => 'minwidth150', 'disablesort' => 1, 'disablesearch' => 1];
                $virtualFields[]              = 'categories';
            }

            // Call lists the opportunity is on, as pills, with a checklist to add it to a list or take
            // it off one. The lines live in llx_reedcrm_call_list_line, loaded once for the whole page
            global $user;
            if ($user->hasRight('reedcrm', 'call_list', 'read') && reedcrm_feature_enabled('calllist')) {
                $object->fields['call_lists'] = ['type' => 'varchar(255)', 'label' => 'CallLists', 'enabled' => 1, 'position' => 19, 'visible' => 1, 'csslist' => 'minwidth150', 'disablesort' => 1, 'disablesearch' => 1];
                $virtualFields[]              = 'call_lists';
            }

            // Virtual columns (not real DB columns)
            $this->results['excludeFields'] = array_merge($parameters['excludeFields'], $virtualFields);

            return 1;
        }

        // Call list list: how many lines each list holds, who was last called and when. Both are selected by
        // printFieldListSelect under the name of their column, on which the empty otheralias makes them sort
        if ($parameters['objectType'] === 'call_list') {
            $object->fields['nb_lines'] = ['type' => 'integer', 'label' => 'CallListNbLines', 'enabled' => 1, 'position' => 112, 'visible' => 1, 'noedit' => 1, 'otheralias' => '', 'disablesearch' => 1];
            $virtualFields              = ['nb_lines'];
            if (isModEnabled('agenda')) {
                $object->fields['last_call'] = ['type' => 'varchar(255)', 'label' => 'CallListLastCall', 'enabled' => 1, 'position' => 114, 'visible' => 1, 'csslist' => 'minwidth200', 'noedit' => 1, 'otheralias' => '', 'disablesearch' => 1];
                $virtualFields[]             = 'last_call';
            }

            $this->results['excludeFields'] = array_merge($parameters['excludeFields'], $virtualFields);

            return 1;
        }

        if ($parameters['objectType'] !== 'propal') {
            return 0;
        }

        // Override visible for fields we want shown by default in the list
        $visibleFields = ['ref', 'fk_soc', 'datec', 'datep', 'fin_validite', 'fk_statut', 'total_ht', 'total_ttc', 'fk_user_author', 'fk_projet'];
        foreach ($visibleFields as $fieldKey) {
            if (isset($object->fields[$fieldKey])) {
                $object->fields[$fieldKey]['visible'] = 1;
            }
        }

        if (reedcrm_feature_enabled('relaunch')) {
            $object->fields['relauch_commercial'] = ['label' => 'RelauchCommercial', 'enabled' => 1, 'position' => 150, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1];
        }
        $object->fields['contact_details']    = ['label' => 'ContactDetails',    'enabled' => 1, 'position' => 151, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1];
        $object->fields['fk_statut']          = ['type' => 'smallint', 'label' => 'Status', 'enabled' => 1, 'position' => 500, 'notnull' => 1, 'visible' => 1, 'searchmulti' => 1, 'arrayofkeyval' => [0 => 'Draft', 1 => 'Validated', 2 => 'Signed', 3 => 'NotSigned', 4 => 'Billed'], 'csslist' => 'minwidth200', 'disablesort' => 1];
        $object->fields['fk_projet']['label'] = 'Project';

        $this->results['excludeFields'] = array_merge($parameters['excludeFields'], ['relauch_commercial', 'contact_details']);

        return 1;
    }



    /**
     * Overloading the printFieldListWhere hook : add WHERE conditions for propal list
     *
     * The core does not always pass a CommonObject to the list hooks: the REST API of shipments sends
     * a stdClass as soon as sqlfilters is given, a CommonObject type hint ended that call in a fatal error
     *
     * @param  array       $parameters Hook metadatas (context, search, ...)
     * @param  object|null $object     The object to process, a stdClass from some REST APIs
     * @param  string|null $action     Current action
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListWhere(array $parameters, ?object $object, ?string $action): int
    {
        // The value would otherwise be carried over from the previous hook method of this instance
        $this->resprints = '';

        if (strpos($parameters['context'], 'propallist') !== false && strpos($parameters['context'], 'saturnelist') !== false) {
            $this->resprints = ' AND t.fk_statut >= 0';
        }

        // Template list: the proposals carrying the template tag, whatever the filters of the list
        if ($this->isContext($parameters, ['propalmodellist'])) {
            require_once __DIR__ . '/../lib/reedcrm_propal_model.lib.php';

            $this->resprints = ' AND ' . reedcrm_propal_model_sql_condition($this->db, 't');
        }

        // Project template list: the same, among the projects the user may read
        if ($this->isContext($parameters, ['projectmodellist'])) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_project_model.lib.php';

            $this->resprints = ' AND ' . reedcrm_project_model_sql_condition($this->db, $user, 't');
        }

        return 0;
    }

    /**
     * Overloading the printFieldListSelect hook : select the current lifecycle step, the thirdparty and the sort key of
     * the contact details of the opportunity list, the sort criterion of its relaunch column in use, the number of lines
     * and the last call of the call list list, the last event of each invoice of the invoice list, and the tags of the
     * native lists of third parties, contacts and projects
     *
     * @param  array       $parameters Hook metadatas (context, sortfield, sortorder, ...)
     * @param  object|null $object     The object to process, a stdClass from some REST APIs
     * @param  string|null $action     Current action
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListSelect(array $parameters, ?object $object, ?string $action): int
    {
        // The value would otherwise be carried over from the previous hook method of this instance
        $this->resprints = '';

        // Selected under the name of the column, which is what the sort guard of the saturne list accepts
        if ($this->isProjectListColumn($parameters, $object, 'lifecycle')) {
            require_once __DIR__ . '/../lib/reedcrm_lifecycle.lib.php';

            $this->resprints .= ', ' . reedcrm_lifecycle_project_current_step_sql('t') . ' AS lifecycle';
        }

        // Read from the thirdparty joined by printFieldListFrom, the sort key under the name of the column
        if ($this->isProjectListColumn($parameters, $object, 'thirdparty_name')) {
            global $sortorder;

            require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

            foreach (reedcrm_thirdparty_list_columns() as $property => $column) {
                $this->resprints .= ', reedcrm_thirdparty.' . $column . ' AS reedcrm_soc_' . $property;
            }
            $this->resprints .= ', ' . reedcrm_thirdparty_list_sort_sql('reedcrm_thirdparty', (string) $sortorder) . ' AS thirdparty_name';
        }

        // Read from the extrafields the list joins as ef, the sort key under the name of the column
        if ($this->isProjectListColumn($parameters, $object, 'contact_details')) {
            global $extrafields;

            require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

            $contactExtrafields = reedcrm_contact_list_extrafields($extrafields->attributes[$object->table_element]['label'] ?? []);
            $this->resprints   .= ', ' . reedcrm_contact_list_sort_sql('ef', $contactExtrafields, (string) ($parameters['sortorder'] ?? '')) . ' AS contact_details';
        }

        // A subquery per project: only the criterion the list is sorted on, and only while it is
        if (isset($object->element, $object->fields['relauch_commercial']['sortkeys']) && $object->element === 'project' && $this->isContext($parameters, ['saturnelist'])) {
            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

            $criterion = trim(explode(',', (string) ($parameters['sortfield'] ?? ''))[0]);
            $sortOrder = trim(explode(',', (string) ($parameters['sortorder'] ?? ''))[0]);
            $sortSql   = reedcrm_get_relaunch_sort_sql($this->db, $criterion, $sortOrder, 't');
            if ($sortSql !== '') {
                $this->resprints .= ', ' . $sortSql . ' AS ' . $criterion;
            }
        }

        // Number of lines and last call of each call list, under the name of their column
        if (isset($object->element, $object->fields['nb_lines']) && $object->element === 'call_list' && $this->isContext($parameters, ['saturnelist'])) {
            require_once __DIR__ . '/../lib/reedcrm_call_list.lib.php';

            $this->resprints .= ', ' . reedcrm_call_list_get_nb_lines_sql($this->db, 't') . ' AS nb_lines';
            if (isset($object->fields['last_call'])) {
                $this->resprints .= ', ' . reedcrm_call_list_get_last_call_sql($this->db, 't') . ' AS last_call';
            }
        }

        // Number of tasks of each project template, under the name of its column
        if ($this->isContext($parameters, ['projectmodellist'])) {
            $this->resprints .= ', (SELECT COUNT(*) FROM ' . $this->db->prefix() . 'projet_task AS pt WHERE pt.fk_projet = t.rowid) AS model_tasks';
        }

        // Last event of the invoice, a subquery of the SELECT: the core counts the records without it.
        // The core passes no parameter to this hook: the columns and the sort fields are read from the
        // list page, which runs in the global scope
        if ($this->isContext($parameters, ['invoicelist'])) {
            global $arrayfields, $sortfield, $user;

            require_once __DIR__ . '/../lib/reedcrm_invoice_list.lib.php';

            if (reedcrm_invoice_list_last_event_needed(is_array($arrayfields) ? $arrayfields : [], (string) $sortfield)) {
                // Without the agenda rights, a link sorted on the column still needs its alias in the SELECT
                $this->resprints .= reedcrm_invoice_list_last_event_allowed($user) ? reedcrm_invoice_list_last_event_select_sql($this->db, $user, reedcrm_invoice_list_last_event_type()) : ', NULL AS ' . REEDCRM_INVOICE_LIST_LAST_EVENT_KEY;
            }
        }

        // Tags of each third party, contact or project, subqueries of the SELECT for the same reason
        $listTags = $this->getShownListTags($parameters);
        if (!empty($listTags)) {
            $this->resprints .= reedcrm_list_tags_select_sql($this->db, $listTags);
        }

        return 0;
    }

    /**
     * Overloading the printFieldListFrom hook : join the thirdparty of the opportunity list
     *
     * @param  array       $parameters Hook metadatas (context, search, ...)
     * @param  object|null $object     The object to process, a stdClass from some REST APIs
     * @param  string|null $action     Current action
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListFrom(array $parameters, ?object $object, ?string $action): int
    {
        // The value would otherwise be carried over from the previous hook method of this instance
        $this->resprints = '';

        // One thirdparty at most per project: the join adds no row to the list nor to its count
        if ($this->isProjectListColumn($parameters, $object, 'thirdparty_name')) {
            $this->resprints = ' LEFT JOIN ' . $this->db->prefix() . 'societe AS reedcrm_thirdparty ON reedcrm_thirdparty.rowid = t.fk_soc';
        }

        return 0;
    }

    /**
     * Overloading the printFieldListSearch hook : filter the opportunity list on the lifecycle milestones reached, on
     * the name of the thirdparty and on the contact details, and the template list on the label of the templates
     *
     * @param  array       $parameters Hook metadatas (context, key, val, ...)
     * @param  object|null $object     The object to process, a stdClass from some REST APIs
     * @param  string|null $action     Current action
     * @return int                     0 < on error, 0 on success, 1 to replace standard code
     */
    public function printFieldListSearch(array $parameters, ?object $object, ?string $action): int
    {
        $this->resprints = '';

        // The label is an extrafield, read in a subquery: the generic list counts its records without the join of
        // the extrafields, a condition on them would end that count in an SQL error
        if (($parameters['key'] ?? '') === 'options_reedcrm_propal_label' && $this->isContext($parameters, ['propalmodellist'])) {
            $this->resprints = ' AND EXISTS (SELECT 1 FROM ' . $this->db->prefix() . 'propal_extrafields AS pemodel WHERE pemodel.fk_object = t.rowid' . natural_search('pemodel.reedcrm_propal_label', (string) $parameters['val']) . ')';

            return 1;
        }

        // Name or alias of the thirdparty joined by printFieldListFrom, the project table has no column to filter
        if (($parameters['key'] ?? '') === 'thirdparty_name' && $this->isProjectListColumn($parameters, $object, 'thirdparty_name')) {
            if (!is_array($parameters['val']) && (string) $parameters['val'] !== '') {
                $this->resprints = natural_search(['reedcrm_thirdparty.nom', 'reedcrm_thirdparty.name_alias'], (string) $parameters['val']);
            }

            return 1;
        }

        // Name, email, phone or website of the contact, extrafields the generic filter skips as the column is virtual
        if (($parameters['key'] ?? '') === 'contact_details' && $this->isProjectListColumn($parameters, $object, 'contact_details')) {
            global $extrafields;

            if (!is_array($parameters['val']) && (string) $parameters['val'] !== '') {
                require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

                $contactExtrafields = reedcrm_contact_list_extrafields($extrafields->attributes[$object->table_element]['label'] ?? []);
                $this->resprints    = reedcrm_contact_list_search_sql($this->db, 't', $contactExtrafields, (string) $parameters['val']);
            }

            return 1;
        }

        if (($parameters['key'] ?? '') !== 'lifecycle' || !$this->isProjectListColumn($parameters, $object, 'lifecycle')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/reedcrm_lifecycle.lib.php';

        // The milestones reached, not the current one: Proposal keeps the projects whose proposal got signed or ordered since
        $ranks = array_map('intval', array_filter((array) $parameters['val'], 'is_numeric'));
        if (!empty($ranks)) {
            $this->resprints = ' AND ' . reedcrm_lifecycle_project_reached_steps_sql('t', $ranks);
        }

        // The column holds no t.lifecycle the generic filter could read
        return 1;
    }

    /**
     * Check whether the list is the opportunity list carrying the given column
     *
     * The columns are declared by saturneListAddCustomFields on the generic Saturne list only, the
     * native project list has none to fill
     *
     * @param  array       $parameters Hook metadatas (context, ...)
     * @param  object|null $object     Object of the list, a stdClass with no element from some REST APIs
     * @param  string      $key        Key of the column (lifecycle, thirdparty_name, contact_details)
     * @return bool                    True when the column is to be filled
     */
    protected function isProjectListColumn(array $parameters, ?object $object, string $key): bool
    {
        return isset($object->element) && $object->element === 'project' && isset($object->fields[$key]) && $this->isContext($parameters, ['saturnelist']);
    }

    public function saturnePrintFieldListLoopObject(array $parameters, CommonObject $object): int
    {
        if (preg_match('/propallist|projectlist/', $parameters['context'])) {
            require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

            $fieldMap = [
                'ref'                 => 'reedcrm_field_ref_with_actions',
                'opportunity_details' => 'reedcrm_field_opportunity_details',
                'dateo'               => 'reedcrm_field_date_details',
                'relauch_commercial'  => 'reedcrm_field_relaunch_commercial',
                'contact_details'     => 'reedcrm_field_contact_details',
                'photo'              => 'reedcrm_field_photo',
                'vocal'              => 'reedcrm_field_vocal',
                'map'                => 'reedcrm_field_map',
                'description'        => 'reedcrm_field_description',
                'lifecycle'          => 'reedcrm_field_lifecycle',
                'thirdparty_name'    => 'reedcrm_field_thirdparty',
                'fk_opp_status'      => 'reedcrm_field_opp_status',
                'fk_statut'          => 'reedcrm_field_status_badge',
                'opp_percent'        => 'reedcrm_field_opp_percent',
                'categories'         => 'reedcrm_field_categories',
                'call_lists'         => 'reedcrm_field_call_lists',
            ];

            $key = $parameters['key'];

            // The map and the description of the opportunity are columns of the project list only
            if (in_array($key, ['map', 'description'], true) && $object->element !== 'project') {
                return 0;
            }

            if (isset($fieldMap[$key])) {
                $fn                = $fieldMap[$key];
                $this->results     = [$key => $fn($parameters, $object)];
                return 1;
            }
        }

        // Call list: render the ref as a clickable link to the card (generic loop prints it as plain text)
        if (strpos($parameters['context'], 'call_list_list') !== false && $parameters['key'] === 'ref') {
            $this->results = ['ref' => $object->getNomUrl(1)];
            return 1;
        }
        if (strpos($parameters['context'], 'call_list_list') !== false && $parameters['key'] === 'last_call') {
            require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';

            $this->results = ['last_call' => reedcrm_field_call_list_last_call($parameters, $object)];
            return 1;
        }

        // Template list: the status as on the card, and the button cloning the template into a new proposal
        if ($this->isContext($parameters, ['propalmodellist'])) {
            global $langs;

            if ($parameters['key'] === 'fk_statut') {
                $this->results = ['fk_statut' => $object->getLibStatut(5)];
                return 1;
            }
            if ($parameters['key'] === 'create_from_model') {
                $url           = DOL_URL_ROOT . '/comm/propal/card.php?id=' . ((int) $object->id) . '&action=clone&token=' . newToken();
                $this->results = ['create_from_model' => '<a class="butAction" href="' . $url . '">' . $langs->trans('PropalModelCreate') . '</a>'];
                return 1;
            }
        }

        // Project template list: the status as on the card, the tasks leading to where they are changed, and the team
        if ($this->isContext($parameters, ['projectmodellist']) && $object instanceof Project) {
            if ($parameters['key'] === 'fk_statut') {
                $this->results = ['fk_statut' => $object->getLibStatut(5)];
                return 1;
            }
            if ($parameters['key'] === 'model_tasks') {
                $this->results = ['model_tasks' => '<a href="' . DOL_URL_ROOT . '/projet/tasks.php?id=' . ((int) $object->id) . '">' . ((int) $parameters['obj']->model_tasks) . '</a>'];
                return 1;
            }
            if ($parameters['key'] === 'model_team') {
                require_once __DIR__ . '/../lib/reedcrm_project_model.lib.php';

                // Never empty, the list would print the field itself
                $team          = array_map('dol_escape_htmltag', reedcrm_project_model_get_team_names($object));
                $this->results = ['model_team' => '<a href="' . DOL_URL_ROOT . '/projet/contact.php?id=' . ((int) $object->id) . '">' . (empty($team) ? '-' : implode(', ', $team)) . '</a>'];
                return 1;
            }
        }

        return 0; // or return 1 to replace standard code
    }

    public function tabContentCreateThirdparty($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        if (strpos($parameters['context'], 'thirdpartycard') !== false && $action == 'create' && reedcrm_feature_enabled('cardtools')) {

            ?>

            <script>

                $(window).on('load', function() {

                    function updateLink() {
                        let $td = $('input[name="name"]').closest('td');

                        let name = $('input[name="name"]').val();
                        let town = $('input[name="town"]').val();

                        let query = name;

                        if (town && town.trim() !== '') {
                            query += ' ' + town;
                        }

                        query += ' SIRET';

                        let searchUrl = "https://www.google.com/search?q=" + encodeURIComponent(query);

                        let $link = $td.find('a.test');

                        if ($link.length === 0) {
                            $link = $('<a>', {
                                class: 'test',
                                target: '_blank',
                                html: '<i class="fas fa-external-link-alt"></i>'
                            }).appendTo($td);
                        }

                        $link.attr('href', searchUrl);
                    }

                    $('input[name="name"], input[name="town"]').on('input', updateLink);

                });
            </script>

            <?php

        }
    }

    /**
     * Overloading the formObjectOptions function : replacing the parent's function with the one below
     *
     * @param  array     $parameters Hook metadata (context, etc...)
     * @return int                   0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function formObjectOptions(array $parameters, $object, $action): int
    {
        global $extrafields, $langs, $conf;

        if (strpos($parameters['context'], 'projectcard') !== false && $object instanceof Project) {
            $picto            = img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule"');
            $extraFieldsNames = ['opporigin'];
            foreach ($extraFieldsNames as $extraFieldsName) {
                $extrafields->attributes['projet']['label'][$extraFieldsName] = $picto . $langs->transnoentities($extrafields->attributes['projet']['label'][$extraFieldsName]);
            }
        }

        if (strpos($parameters['context'], 'propalcard') !== false && $object instanceof Propal) {
            $picto            = img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule"');
            $extraFieldsNames = ['reedcrm_propal_label', 'commstatus', 'commrefusal'];
            foreach ($extraFieldsNames as $extraFieldsName) {
                if (!empty($extrafields->attributes['propal']['label'][$extraFieldsName])) {
                    $extrafields->attributes['propal']['label'][$extraFieldsName] = $picto . $langs->transnoentities($extrafields->attributes['propal']['label'][$extraFieldsName]);
                }
            }
        }

        // Add time-logging checkbox below the message form on ticket card
        if (strpos($parameters['context'], 'ticketcard') !== false && in_array($action, ['presend', 'presend_addmessage', 'add_message']) && reedcrm_feature_enabled('ticketfollowup')) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_timespent.lib.php';

            $defaultMinutes = getDolGlobalInt('REEDCRM_TICKET_TIME_DEFAULT_MINUTES', 15);
            $hasProject     = !empty($object->fk_project) && $object->fk_project > 0;

            if ($hasProject && reedcrm_timespent_user_can_log($user)) {
                // Construction du logo propre à partir du helper Dolibarr
                $logoHtml = img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule" style="width: 22px; height: auto;"');
                
                print '<div id="reedcrm-ticket-time-inline" style="display: none; align-items: center; gap: 8px; font-size: 0.95em; color: #335155; margin-right: 15px;">';
                print $logoHtml;
                print '<input type="checkbox" name="reedcrm_log_time" id="reedcrm_log_time" value="1" checked style="cursor: pointer; margin:0;">';
                print '<input type="number" name="reedcrm_log_minutes" id="reedcrm_log_minutes" value="' . $defaultMinutes . '" min="1" style="width: 50px; border: 1px solid #c2d3d0; border-radius: 4px; padding: 2px 6px; background: #fff; text-align: center;"> Min';
                print '</div>';

                print '<script>';
                print 'jQuery(document).ready(function() {';
                print '    var timeBlock = jQuery("#reedcrm-ticket-time-inline");';
                // Cherche le bouton submit du formmail (id addmessage ou name btn_add_message)
                print '    var btn = jQuery("#addmessage");';
                print '    if (btn.length === 0) btn = jQuery("input[name=\'btn_add_message\'], button[name=\'btn_add_message\']").first();';
                print '    if (btn.length > 0) {';
                print '        btn.before(timeBlock);'; // Place juste avant le bouton
                print '        timeBlock.css("display", "inline-flex");'; // Affiche une fois placé
                print '    }';
                print '});';
                print '</script>';
            }
        }

        // Contact card: the newsletters received, beside the "Emailings sent" of Dolibarr that counts its own emailings
        // only (0 for a contact who received newsletters)
        if ($this->isContext($parameters, ['contactcard']) && $object instanceof Contact && $object->id > 0 && !in_array($action, ['create', 'edit', 'presend'], true)) {
            global $user;

            if ($user->hasRight('reedcrm', 'newsletter', 'read') && reedcrm_feature_enabled('newsletter')) {
                require_once __DIR__ . '/../lib/reedcrm_newsletter.lib.php';
                require_once __DIR__ . '/../class/reedcrmnewsletter.class.php';
                $langs->load('reedcrm@reedcrm');

                $nbReceived = reedcrm_newsletter_count_received($this->db, 'contact', (int) $object->id);
                print '<tr class="field_reedcrm_newsletters"><td>' . img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule pictofixedwidth"') . $langs->trans('NewsletterReceived') . '</td><td>';
                print '<a class="badge badge-info" href="' . dol_buildpath('/reedcrm/view/newsletter/newsletter_received.php', 1) . '?contactid=' . ((int) $object->id) . '">' . $nbReceived . '</a>';
                print '</td></tr>';
            }
        }

        // A relaunch made for several proposals at once: the core only shows the first one, the linked object of the event
        if ($this->isContext($parameters, ['actioncard']) && $object instanceof ActionComm && $object->id > 0 && !in_array($action, ['create', 'edit'])) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

            $eventProposals = reedcrm_get_events_proposals($this->db, $user, [$object->id])[$object->id] ?? [];
            if ($object->elementtype === 'propal') {
                unset($eventProposals[(int) $object->elementid]);
            }
            if (!empty($eventProposals)) {
                $langs->load('reedcrm@reedcrm');

                $links = [];
                foreach ($eventProposals as $proposalId => $proposalRef) {
                    $links[] = '<a href="' . DOL_URL_ROOT . '/comm/propal/card.php?id=' . $proposalId . '">' . img_picto('', 'propal', 'class="pictofixedwidth"') . dol_escape_htmltag($proposalRef) . '</a>';
                }
                print '<tr class="field_reedcrm_relaunch_proposals"><td>' . $langs->trans('RelaunchOtherProposals') . '</td><td>' . implode(', ', $links) . '</td></tr>';
            }
        }

        // An event added from a ticket (reedcrm_create_relaunch_event()): the core only shows the linked object of the event
        if ($this->isContext($parameters, ['actioncard']) && $object instanceof ActionComm && $object->id > 0 && !in_array($action, ['create', 'edit'])) {
            global $user;

            if (isModEnabled('ticket') && $user->hasRight('ticket', 'read') && $object->fetchObjectLinked(null, 'ticket', $object->id, $object->element) > 0 && !empty($object->linkedObjects['ticket'])) {
                $langs->load('ticket');

                $links = [];
                foreach ($object->linkedObjects['ticket'] as $linkedTicket) {
                    $links[] = $linkedTicket->getNomUrl(1) . ' ' . dol_escape_htmltag((string) $linkedTicket->subject);
                }
                print '<tr class="field_reedcrm_relaunch_ticket"><td>' . $langs->trans('Ticket') . '</td><td>' . implode('<br>', $links) . '</td></tr>';
            }
        }

        // An event that comes from Pocket says so on its card, with the recording it comes from
        if ($this->isContext($parameters, ['actioncard']) && $object instanceof ActionComm && $object->id > 0 && !in_array($action, ['create', 'edit'])) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_pocketrecording.lib.php';

            $recording = reedcrm_feature_enabled('pocket') ? reedcrm_pocket_get_event_recording($object) : null;
            if ($recording !== null) {
                $langs->load('reedcrm@reedcrm');

                $form     = new Form($this->db);
                $duration = reedcrm_pocket_format_duration((int) $recording->duration);
                // The event of the call itself, or the one made from an action said during the call
                $help     = ((int) $recording->fk_actioncomm === (int) $object->id) ? 'PocketRecordingEventHelp' : 'PocketRecordingActionEventHelp';

                print '<tr class="field_reedcrm_pocket_recording"><td>' . $form->textwithpicto($langs->trans('PocketRecording'), $langs->trans($help)) . '</td><td>';
                print $user->hasRight('reedcrm', 'pocketrecording', 'read') ? $recording->getNomUrl(1) : dol_escape_htmltag($recording->ref);
                print !empty($recording->label) ? ' ' . dol_escape_htmltag((string) $recording->label) : '';
                print ' - ' . dol_print_date($recording->recording_date, 'dayhour') . (!empty($duration) ? ' (' . $duration . ')' : '');
                print '</td></tr>';
            }
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the getActionsListWhere function : the latest events of a proposal card include the relaunches made for
     * several proposals at once, those of a ticket card the relaunches added from it
     *
     * @param  array $parameters Hook metadata (context, sql, fk_element, elementtype...), sql is passed by reference
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function getActionsListWhere(array $parameters): int
    {
        if (in_array($parameters['elementtype'], ['propal', 'ticket'], true) && $parameters['fk_element'] > 0) {
            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

            $elementType       = $parameters['elementtype'];
            $objectId          = (int) $parameters['fk_element'];
            $parameters['sql'] = reedcrm_add_linked_relaunches($parameters['sql'], 'a.fk_element = ' . $objectId . " AND a.elementtype = '" . $elementType . "'", $elementType, $objectId);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the showActionsDoneListWhere function : same as getActionsListWhere(), for the events tab of a proposal
     * or of a ticket
     *
     * @param  array $parameters Hook metadata (context, sql, filterobj...), sql is passed by reference
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function showActionsDoneListWhere(array $parameters): int
    {
        $filterObject = $parameters['filterobj'];
        if (($filterObject instanceof Propal || $filterObject instanceof Ticket) && $filterObject->id > 0) {
            require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

            $elementType       = $filterObject->element;
            $objectId          = (int) $filterObject->id;
            $parameters['sql'] = reedcrm_add_linked_relaunches($parameters['sql'], "a.fk_element = o.rowid AND a.elementtype = '" . $elementType . "' AND a.fk_element = " . $objectId, $elementType, $objectId);
        }

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the tabContentCreateProposal hook : template selector on top of the proposal creation form
     *
     * The proposal created takes the lines of the template picked, see doActions and createFrom. The core prints
     * nothing the hook returns here, the selector is printed as it goes
     *
     * @param  array        $parameters Hook metadata (context, etc...)
     * @param  CommonObject $object     The proposal being created
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function tabContentCreateProposal(array $parameters, $object, ?string $action): int
    {
        global $langs, $origin;

        // A proposal made from another object takes the lines of that object
        if (!$this->isContext($parameters, ['propalcard']) || (!empty($origin) && $origin != 'project') || !$this->isPropalModelCreationOffered()) {
            return 0;
        }

        $langs->load('reedcrm@reedcrm');

        $form = new Form($this->db);

        // Opened at once when the user came to make a proposal from a template, see reedcrm_propal_model.js
        $moreParam = GETPOSTINT('reedcrm_choose_model') ? 'data-open-on-load="1"' : '';

        // A table of its own before the one of the form, laid out the same so that it reads as its first row
        print '<table class="border centpercent">';
        print '<tr class="field_reedcrm_propal_model">';
        print '<td class="titlefieldcreate">' . $form->textwithpicto($langs->trans('PropalModel'), $langs->trans('PropalModelHelp')) . '</td>';
        print '<td class="valuefieldcreate">';
        print img_picto('', 'propal', 'class="pictofixedwidth"');
        print $form->selectarray('reedcrm_propal_model', reedcrm_propal_model_get_select_options($this->db), GETPOSTINT('reedcrm_propal_model'), $langs->trans('PropalModelSelect'), 0, 0, $moreParam, 0, 0, 0, '', 'maxwidth500 widthcentpercentminusx', 1);
        print '</td>';
        print '</tr>';
        print '</table>';

        return 0;
    }

    /**
     * Overloading the replaceThirdparty function: the calls follow a third party merged into another one
     *
     * @param  array        $parameters Hook metadatas: soc_origin, the third party about to be deleted, and soc_dest
     * @param  CommonObject $object     Third party kept
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success
     */
    public function replaceThirdparty(array $parameters, $object, ?string $action): int
    {
        require_once __DIR__ . '/reedcrmphonecall.class.php';

        $phoneCall = new ReedcrmPhoneCall($this->db);
        if ($phoneCall->replaceCaller('fk_soc', (int) $parameters['soc_origin'], (int) $parameters['soc_dest']) < 0) {
            $this->errors[] = $phoneCall->error;
            return -1;
        }

        return 0;
    }

    /**
     * Overloading the createFrom hook : proposal created from a template
     *
     * The core links the new proposal to its origin and copies its lines. A template is not the origin of the
     * proposals made from it, its card would list all of them, so the link goes. Its notes come along when the
     * form gave none, as the core does for the other origins of a proposal, and so does its label: the name
     * the template is picked by
     *
     * @param  array        $parameters Hook metadata (context, objFrom)
     * @param  CommonObject $object     The proposal just created
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function createFrom(array $parameters, $object, ?string $action): int
    {
        $objFrom = $parameters['objFrom'] ?? null;
        if (!$this->isContext($parameters, ['propalcard']) || !$objFrom instanceof Propal || (int) $objFrom->id !== GETPOSTINT('reedcrm_propal_model')) {
            return 0;
        }

        $result = $object->deleteObjectLinked($objFrom->id, $objFrom->element, null, '', 0, null, 1);
        foreach (['public', 'private'] as $noteType) {
            $noteField = 'note_' . $noteType;
            if ($result > 0 && dol_strlen(GETPOST($noteField, 'restricthtml')) == 0 && dol_strlen($objFrom->$noteField) > 0) {
                $result = $object->update_note($objFrom->$noteField, '_' . $noteType);
            }
        }

        $templateLabel = (string) ($objFrom->array_options['options_reedcrm_propal_label'] ?? '');
        if ($result > 0 && dol_strlen(GETPOST('options_reedcrm_propal_label', 'alphanohtml')) == 0 && dol_strlen($templateLabel) > 0) {
            $object->array_options['options_reedcrm_propal_label'] = $templateLabel;
            $result = $object->updateExtraField('reedcrm_propal_label');
        }
        if ($result < 0) {
            $this->error  = $object->error;
            $this->errors = $object->errors;
            return -1;
        }

        return 0;
    }

    /**
     * Overloading the getFormMail function : the email typed on the project fills the "To" field of the mails sent from it,
     * and the mass email of the invoices lists the ones without a valid recipient
     *
     * @param  array $parameters Hook metadata (context, trackid, etc...)
     * @param  mixed $object     Mail form (FormMail)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function getFormMail(array $parameters, $object): int
    {
        global $conf, $langs;

        // Mass email of invoices (#344) : with several customers, the core chooses the recipients itself and the "To" field
        // is a read-only text. With a single customer, the user picks the recipient in the form : nothing to check
        if ($this->isContext($parameters, ['invoicelist']) && !empty($object->withtoreadonly) && is_string($object->withto ?? null)) {
            if (!reedcrm_feature_enabled('cardtools')) {
                return 0;
            }

            require_once __DIR__ . '/../lib/reedcrm_invoice_mass_mail.lib.php';

            $missingRecipients = reedcrm_invoice_mass_mail_get_missing_recipients($this->db, GETPOST('toselect', 'array:int'));
            if (!empty($missingRecipients)) {
                $langs->load('reedcrm@reedcrm');

                // An invoice with several contacts to complete is counted once
                $nbMissingInvoices = count(array_replace(...array_values(array_column($missingRecipients, 'invoices'))));

                ob_start();
                require __DIR__ . '/../core/tpl/reedcrm_invoice_mass_mail_warning.tpl.php';
                $object->withto .= ob_get_clean();
            }

            return 0;
        }

        // Track ID of a project : proj<id> on its card, project<id> on the CardPro. Once the form is posted (template
        // applied, file attached...), the field keeps what the user left in it
        if (!$object instanceof FormMail || !preg_match('/^proj(?:ect)?(\d+)$/', (string) ($parameters['trackid'] ?? ''), $matches) || GETPOSTISSET('sendto') || !reedcrm_feature_enabled('opportunity')) {
            return 0;
        }

        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

        $project = new Project($this->db);
        if ($project->fetch((int) $matches[1]) <= 0) {
            return 0;
        }

        $email = trim((string) ($project->array_options['options_reedcrm_email'] ?? ''));
        if (!isValidEmail($email)) {
            return 0;
        }

        // The core preselects the recipient of the list when there is only one : left to it when it is this address,
        // turned off otherwise, or the mail would go to both
        if (is_array($object->withto) && count($object->withto) == 1 && GETPOST('action', 'aZ09') == 'presend' && !getDolGlobalInt('MAIN_MAIL_NO_WITH_TO_SELECTED')) {
            $recipient = reset($object->withto);
            $recipient = dol_html_entity_decode(is_array($recipient) ? $recipient['label'] : $recipient, ENT_QUOTES);
            if (stripos($recipient, '<' . $email . '>') !== false) {
                return 0;
            }
            $conf->global->MAIN_MAIL_NO_WITH_TO_SELECTED = 1;
        }

        $object->withtofree = dol_escape_htmltag($email);

        return 0;
    }

    /**
     * Overloading the getTooltipContent function : intercepting the tooltip content
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     Current object
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     * @throws Exception
     */
    public function getTooltipContent(array $parameters, CommonObject $object, ?string $action): int
    {
        // The contexts of the hook manager pile up over a request: once a project tooltip is built,
        // for instance the one of the project a proposal belongs to, projectdao stays in the context
        // of every later tooltip. Only a project carries the fields this layout reads.
        if (strpos($parameters['context'], 'projectdao') !== false && $object->element == 'project' && reedcrm_feature_enabled('opportunity')) {
            if (isset($parameters['tooltipcontentarray'])) {
                global $langs, $conf;
                $data = &$parameters['tooltipcontentarray'];

                // OpportunityAmount lives in the projects language file, not loaded on every page
                $langs->load('projects');

                // Top row: Picto / Status and Opportunity Amount (flex layout)
                if (isset($data['picto'])) {
                    $oppAmount = price($object->opp_amount, 1, $langs, 1, -1, -1, $conf->currency);
                    $oppAmountStr = '<b>' . $langs->trans('OpportunityAmount') . '</b> &nbsp;' . $oppAmount;
                    $data['picto'] = '<div style="display: flex; justify-content: space-between; align-items: center; gap: 20px;"><div>' . $data['picto'] . '</div><div>' . $oppAmountStr . '</div></div>';
                }

                // Second row: Ref, Date start, Date end
                $refLine = '<div style="margin-top: 5px;">';
                if (isset($data['ref'])) {
                    // trans('Ref') already carries its own dot in French ("Réf."), so no extra one here
                    $refLine .= '<b>' . $langs->trans('Ref') . ':</b> ' . $object->ref;
                }
                if (!empty($object->date_start)) {
                    $refLine .= ' - <b>' . $langs->trans('DateStart') . ':</b> ' . dol_print_date($object->date_start, 'day');
                }
                if (!empty($object->date_end)) {
                    $refLine .= ' &nbsp;&nbsp;&nbsp;<b>' . $langs->trans('DateEnd') . ':</b> ' . dol_print_date($object->date_end, 'day');
                }
                $refLine .= '</div>';
                $data['ref'] = $refLine;

                // Remove the standard datestart and dateend, as they are now on the ref line
                unset($data['datestart']);
                unset($data['dateend']);

                // Third row: Libellé
                if (isset($data['label'])) {
                    $data['label'] = '<div><span style="color: #9b2226; font-weight: bold;">' . $langs->trans('Label') . '</span> &nbsp;&nbsp;' . $object->title . '</div>';
                }

                // Fourth row (or below): Description
                unset($data['description']); // ensure no duplication
                if (!empty($object->description)) {
                    $data['custom_desc'] = '<div style="margin-top: 5px;"><b>' . $langs->trans('Description') . ':</b> ' . dol_string_nohtmltag($object->description) . '</div>';
                }


                // Remove unwanted fields and extra margin wrappings
                unset($data['visibility']);
                unset($data['vocal']);
                unset($data['contact_informations']);
                unset($data['opp_amount']); // In case opp_amount exists as extrafield
                unset($data['more_extrafields']); // Remove the "..." added when there are too many extrafields
                unset($data['opendivextra']); // Remove empty div margins
                unset($data['closedivextra']);
            }
        }

        return 0; // or return 1 to replace standard code
    }
    public function formDolBanner($parameters, &$object, &$action, $hookmanager)
    {
        global $conf, $langs, $user, $db;

        require_once __DIR__ . '/../lib/reedcrm_function.lib.php';

        if (strpos($parameters['context'], 'projectcard') !== false && reedcrm_feature_enabled('opportunity')) {
            if ($object && $object->element == 'project') {
                $object->fetch_optionals();
                
                $opt_lastname  = trim($object->array_options['options_reedcrm_lastname'] ?? '');
                $opt_firstname = trim($object->array_options['options_reedcrm_firstname'] ?? '');
                $opt_phone     = trim($object->array_options['options_projectphone'] ?? '');
                $opt_email     = trim($object->array_options['options_reedcrm_email'] ?? '');
                $opt_website   = trim($object->array_options['options_reedcrm_website'] ?? '');
                
                $hFirstName = $opt_firstname ? dol_escape_htmltag($opt_firstname) : '<span style="color:#c2d3d0; font-style:italic;">Prénom</span>';
                $hLastName = $opt_lastname ? dol_escape_htmltag($opt_lastname) : '<span style="color:#c2d3d0; font-style:italic;">Nom</span>';
                $hPhone = $opt_phone ? dol_escape_htmltag(reedcrm_format_phone($opt_phone)) : '<span style="color:#c2d3d0; font-style:italic;">Téléphone</span>';
                $hEmail = $opt_email ? dol_escape_htmltag($opt_email) : '<span style="color:#c2d3d0; font-style:italic;">Email</span>';
                $hWebClean = $opt_website ? preg_replace('#^https?://#', '', $opt_website) : '';
                $hWeb = $opt_website ? dol_escape_htmltag($hWebClean) : '<span style="color:#c2d3d0; font-style:italic;">Site Web</span>';
                
                $linkPhone = $opt_phone ? '<a href="tel:'.dol_escape_htmltag($opt_phone).'" style="color: inherit; text-decoration: none;" title="Appeler"><i class="fas fa-phone" style="color: #4d6468; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-phone" style="color: #4d6468; margin-right: 6px;"></i>';
                $linkEmail = $opt_email ? '<a href="mailto:'.dol_escape_htmltag($opt_email).'" style="color: inherit; text-decoration: none;" title="Envoyer un email"><i class="fas fa-envelope" style="color: #4d6468; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-envelope" style="color: #4d6468; margin-right: 6px;"></i>';
                $linkWeb = $opt_website ? '<a href="' . (strpos($opt_website, 'http') === 0 ? dol_escape_htmltag($opt_website) : 'https://'.dol_escape_htmltag($opt_website)) . '" target="_blank" style="color: inherit; text-decoration: none;" title="Ouvrir le site web"><i class="fas fa-globe" style="color: #4d6468; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-globe" style="color: #4d6468; margin-right: 6px;"></i>';
                
                $logoPath = dol_buildpath('/reedcrm/img/reedcrm.png', 1);
                
                // Append the Contact Editor natively to the refidno block via the hook.
                $contactHtml = '<div class="contact-inline-wrapper reedcrm-header-contact-master" data-project-id="' . (int)$object->id . '" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">' .
                    '<img src="' . $logoPath . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />' .
                    // Each icon is kept with its value: past the width of the banner, a whole field goes to the next line
                    '<span class="reedcrm-header-contact-item">' .
                    '<i class="fas fa-address-book" style="color: #4d6468; margin-right: 6px;"></i>' .
                    '<span class="inline-edit-contact" data-field="lastname" data-val="'.dol_escape_htmltag($opt_lastname).'" style="cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 4px;" title="Modifier le nom">' . $hLastName . '</span>' .
                    '<span class="inline-edit-contact" data-field="firstname" data-val="'.dol_escape_htmltag($opt_firstname).'" style="cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier le prénom">' . $hFirstName . '</span>' .
                    '</span>' .
                    '<span style="color: #c2d3d0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkPhone .
                    '<span class="inline-edit-contact" data-field="phone" data-val="'.dol_escape_htmltag($opt_phone).'" style="cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier le téléphone">' . $hPhone . '</span>' .
                    '</span>' .
                    '<span style="color: #c2d3d0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkEmail .
                    '<span class="inline-edit-contact" data-field="email" data-val="'.dol_escape_htmltag($opt_email).'" style="cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier l\'email">' . $hEmail . '</span>' .
                    '</span>' .
                    '<span style="color: #c2d3d0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkWeb .
                    '<span class="inline-edit-contact" data-field="website" data-val="'.dol_escape_htmltag($opt_website).'" style="cursor: pointer; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px; transition: color 0.3s;" title="Modifier le site web">' . $hWeb . '</span>' .
                    '</span>' .
                '</div>';
                
                $rawAmount = empty($object->opp_amount) ? '0' : (float)$object->opp_amount;
                $percentStr = $object->opp_percent ? (float)$object->opp_percent . ' %' : '0 %';
                $amountStrRaw = $object->opp_amount ? price($object->opp_amount, 0, $langs, 11, -1, -1, 'auto') : '0 €';
                $amountStr = str_replace([',00', '.00'], '', $amountStrRaw);
                
                $langs->load('companies');
                $newThirdPartyUrl = DOL_URL_ROOT . '/societe/card.php?action=create&projectid=' . $object->id;
                $newThirdPartyLabel = dol_escape_htmltag($langs->trans('CreateThirdparty'));
                $userCanCreate = $user->hasRight('societe', 'creer') ? 1 : 0;
                
                // Mount a data island so `contact_inline.js` can initialize the rest.
                $jsMountDataHtml = '<div id="reedcrm-inline-data" style="display:none;" ' .
                    'data-project-id="' . (int)$object->id . '" ' .
                    'data-amount="' . $rawAmount . '" ' .
                    'data-percent-val="' . (int)$object->opp_percent . '" ' .
                    'data-percent-str="' . dol_escape_htmltag($percentStr) . '" ' .
                    'data-amount-str="' . dol_escape_htmltag($amountStr) . '" ' .
                    'data-btn-create="' . $userCanCreate . '" ' .
                    'data-btn-url="' . $newThirdPartyUrl . '" ' .
                    'data-btn-label="' . $newThirdPartyLabel . '" ' .
                    'data-logo-path="' . $logoPath . '" ' .
                    '></div>';

                // Setup the hidden full ThirdParty combobox that JS will grab
                require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
                if (!isset($form) || !is_object($form)) {
                    $form = new Form($db);
                }
                
                $jsMountDataHtml .= '<div id="reedcrm-hidden-company-selector" style="display:none; width: 100%;">';
                // params: ($selected, $htmlname, $filter, $showempty, $showtype, $forcecombo, $events, $limit, $morecss, $moreparam, $selected_input_value, $hidelabel)
                $jsMountDataHtml .= $form->select_company($object->socid, 'reedcrm_inline_socid', '', 'Rechercher un tiers...', 1, 0, array(), 0, 'minwidth100', '', '', 1);
                $jsMountDataHtml .= '</div>';

                // Contact and Deal columns of the card, put in place by project_banner_card.js
                $bannerPercentStr = $percentStr;
                $bannerAmountStr  = $amountStr;
                ob_start();
                include __DIR__ . '/../core/tpl/reedcrm_project_banner_columns.tpl.php';
                $jsMountDataHtml .= ob_get_clean();

                // Ensure our custom reedcrm assets are injected so the UI logic works
                $cssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                $jsPath  = saturne_asset_full_url('/reedcrm/js/reedcrm.min.js');
                $assetsHtml = '<link href="' . $cssPath . '" rel="stylesheet">';
                $assetsHtml .= '<script src="' . $jsPath . '"></script>';

                // Add intl-tel-input dependencies and mandatory style fixes
                $itiCssPath = saturne_asset_full_url('/reedcrm/js/intl-tel-input/css/intlTelInput.css');
                $itiJsPath  = saturne_asset_full_url('/reedcrm/js/intl-tel-input/js/intlTelInput.min.js');
                $assetsHtml .= '<link href="' . $itiCssPath . '" rel="stylesheet">';
                $assetsHtml .= '<style> @media (max-width: 768px) { .reedcrm-header-contact-master, .reedcrm-header-origin-master, .reedcrm-header-title-wrapper { flex-wrap: wrap !important; height: auto !important; padding-bottom: 6px !important; margin-right: 0 !important; } .rcrm-inline-title-container { max-width: 100vw !important; flex-wrap: wrap !important; } .rcrm-inline-title-container input { width: 100% !important; margin-bottom: 5px !important; } } .iti { width: 100%; display: block; } .iti input[type="tel"] { padding-left: 52px !important; } input.input-invalid-material { border-color: #e53935 !important; border-bottom: 2px solid #e53935 !important; color: #e53935 !important; } </style>';
                $assetsHtml .= '<script src="' . $itiJsPath . '"></script>';

                // Origin (Provenance) Inline Edit UI implementation
                $oppOriginVal = isset($object->array_options['options_opporigin']) ? $object->array_options['options_opporigin'] : '';
                
                require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
                $extrafieldsObj = new ExtraFields($db);
                $extrafieldsObj->fetch_name_optionals_label($object->table_element);
                
                // Natively output the text label of the selected origin and strip native HTML wrappers that trigger native Dolibarr conflicts
                $rawOutput = $extrafieldsObj->showOutputField('opporigin', $oppOriginVal, '', $object->table_element);
                $cleanLabelText = trim(strip_tags($rawOutput));
                
                if (empty($cleanLabelText)) {
                    // The field is named in front of its value: the placeholder only invites to fill it
                    $oppOriginLabel = '<span style="color:#c2d3d0; font-style:italic;">' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '</span>';
                } else {
                    $oppOriginLabel = $cleanLabelText;
                }
                
                // Mount the `<select>` markup locally to guarantee DOM presence
                $hiddenOriginSelect = $extrafieldsObj->showInputField('opporigin', $oppOriginVal, 'id="reedcrm_inline_opporigin"', '', '', '', $object, $object->table_element, 0);
                if (empty($hiddenOriginSelect) || strpos($hiddenOriginSelect, '<select') === false) {
                    // Fallback if dolibarr fails to generate the tag
                    $hiddenOriginSelect = '<select id="reedcrm_inline_opporigin" name="options_opporigin" class="flat"><option value="">' . dol_escape_htmltag($langs->trans('None')) . '</option></select>';
                }

                // Build exactly like contactHtml wrapper
                $originHtml = '<div class="contact-inline-wrapper reedcrm-header-origin-master" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">';
                $originHtml .= '<img src="' . dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />';
                $originHtml .= '<i class="fas fa-bullseye" style="color: #4d6468; margin-right: 6px;"></i>';
                $originHtml .= '<span class="reedcrm-banner-field-label">' . $langs->trans('ReedCRMBannerOrigin') . '</span>';
                $originHtml .= '<a href="#" class="classlink inline-edit-origin-badge" style="cursor: pointer; transition: color 0.3s; color: #012a30; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $oppOriginLabel . '</a>';
                $originHtml .= '<div class="reedcrm-hidden-origin-selector-wrap" style="display:none; margin-left:6px;">' . $hiddenOriginSelect . '</div>';
                $originHtml .= '</div>';

                // Fetch linked SALESREPINTERNAL user (Commercial affecté au projet)
                require_once __DIR__ . '/../lib/reedcrm_project_contact.lib.php';
                $salesReps      = reedcrm_project_get_sales_reps($db, (int) $object->id);
                $salesrepUserId = $salesReps[0]['user_id'] ?? 0;
                $salesrepName   = $salesReps[0]['name'] ?? '';

                if (empty($salesrepName)) {
                    $salesrepLabel = '<span style="color:#c2d3d0; font-style:italic;">' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '</span>';
                } else {
                    $salesrepLabel = dol_escape_htmltag($salesrepName);
                }

                // Query list of active users to build select HTML options
                $salesrepUsers = [];
                $sqlUsers = "SELECT rowid, firstname, lastname FROM " . MAIN_DB_PREFIX . "user WHERE statut = 1 ORDER BY lastname, firstname";
                $resqlUsers = $db->query($sqlUsers);
                if ($resqlUsers) {
                    while ($uObj = $db->fetch_object($resqlUsers)) {
                        $salesrepUsers[] = [
                            'id' => (int)$uObj->rowid,
                            'name' => trim($uObj->firstname . ' ' . $uObj->lastname)
                        ];
                    }
                }

                $hiddenSalesRepSelect = '<select id="reedcrm_inline_salesrep" name="salesrepinternal" class="flat" style="width: 180px;">';
                $hiddenSalesRepSelect .= '<option value="">' . dol_escape_htmltag($langs->trans('None')) . '</option>';
                foreach ($salesrepUsers as $u) {
                    $selected = ($u['id'] == $salesrepUserId) ? ' selected' : '';
                    $hiddenSalesRepSelect .= '<option value="' . $u['id'] . '"' . $selected . '>' . dol_escape_htmltag($u['name']) . '</option>';
                }
                $hiddenSalesRepSelect .= '</select>';

                // Build Salesrep HTML badge
                $salesrepHtml = '<div class="contact-inline-wrapper reedcrm-header-salesrep-master" style="display: inline-flex; align-items: center; background: #f1f9f5; border: 1px solid #dde8e5; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #335155;">';
                $salesrepHtml .= '<img src="' . dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #c2d3d0; padding-right: 8px;" alt="ReedCRM" />';
                $salesrepHtml .= '<i class="fas fa-user-tie" style="color: #4d6468; margin-right: 6px;"></i>';
                $salesrepHtml .= '<span class="reedcrm-banner-field-label">' . $langs->trans('ReedCRMBannerSalesRep') . '</span>';
                $salesrepHtml .= '<a href="#" class="classlink inline-edit-salesrep-badge" data-empty="' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '" style="cursor: pointer; transition: color 0.3s; color: #012a30; border-bottom: 1px dashed #c2d3d0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $salesrepLabel . '</a>';
                $salesrepHtml .= '<div class="reedcrm-hidden-salesrep-selector-wrap" style="display:none; margin-left:6px;">' . $hiddenSalesRepSelect . '</div>';
                $salesrepHtml .= '</div>';

                $assetsHtml .= '<script>
                    (function() {
                        var originHtmlStr = ' . json_encode($originHtml) . ';
                        var salesrepHtmlStr = ' . json_encode($salesrepHtml) . ';
                        
                        function processOriginField() {
                            // 1. Hide the original row
                            var tr = null;
                            var input = document.getElementById("options_opporigin");
                            if (input) {
                                tr = input.closest("tr");
                            } else {
                                var valCell = document.querySelector("td.projet_extras_opporigin, td.project_extras_opporigin");
                                if (valCell) {
                                    tr = valCell.closest("tr");
                                }
                            }
                            if (tr) {
                                tr.style.display = "none";
                            }
                            
                            // 2. Append the new UI teleport block to the header flex container
                            setTimeout(function() {
                                var flexContainer = document.querySelector(".reedcrm-card-header-blocks") || document.querySelector("div.arearefonsamedir > div:first-child");
                                if (flexContainer) {
                                    var tempWrap = document.createElement("div");
                                    tempWrap.innerHTML = originHtmlStr;
                                    var node = tempWrap.firstElementChild;
                                    
                                    var companyWrapper = flexContainer.querySelector(".reedcrm-header-company-wrapper");
                                    if (companyWrapper) {
                                        // Wrap company and origin in a horizontal flex row to display side-by-side
                                        if (companyWrapper.parentElement && !companyWrapper.parentElement.classList.contains("rcrm-co-org-row")) {
                                            var row = document.createElement("div");
                                            row.className = "rcrm-co-org-row";
                                            row.style.display = "flex";
                                            row.style.gap = "8px";
                                            row.style.alignItems = "center";
                                            row.style.flexWrap = "wrap";
                                            companyWrapper.parentNode.insertBefore(row, companyWrapper);
                                            row.appendChild(companyWrapper);
                                        }
                                        companyWrapper.parentElement.appendChild(node);
                                        
                                        // Teleport salesrep node
                                        var tempWrapSales = document.createElement("div");
                                        tempWrapSales.innerHTML = salesrepHtmlStr;
                                        var nodeSales = tempWrapSales.firstElementChild;
                                        companyWrapper.parentElement.appendChild(nodeSales);
                                    } else {
                                        flexContainer.appendChild(node);
                                        
                                        var tempWrapSales = document.createElement("div");
                                        tempWrapSales.innerHTML = salesrepHtmlStr;
                                        var nodeSales = tempWrapSales.firstElementChild;
                                        flexContainer.appendChild(nodeSales);
                                    }
                                }
                            }, 100);
                        }
                        
                        if (document.readyState === "loading") {
                            document.addEventListener("DOMContentLoaded", processOriginField);
                        } else {
                            processOriginField();
                        }
                    })();
                </script>';
                // Inject Refusal Reason stylistic badges natively
                $assetsHtml .= '<script>
                    (function() {
                        var badgesConfig = {
                            "Trop compliqué": { color: "#ffffff", bg: "#a67c00", icon: "fas fa-puzzle-piece" },
                            "Pas assez cher": { color: "#ffffff", bg: "#dfb32f", icon: "fas fa-arrow-down" },
                            "Trop cher": { color: "#ffffff", bg: "#e74c3c", icon: "fas fa-money-bill-wave" },
                            "A signer ailleurs": { color: "#ffffff", bg: "#014751", icon: "fas fa-pen-fancy" },
                            "Ce n\'est plus un projet": { color: "#ffffff", bg: "#5e7477", icon: "fas fa-ban" },
                            "Repart sur Excel": { color: "#ffffff", bg: "#1f8a5f", icon: "fas fa-file-excel" },
                            "Ne veulent pas le dire": { color: "#ffffff", bg: "#7e9496", icon: "fas fa-comment-slash" },
                            "Interface": { color: "#ffffff", bg: "#7864c4", icon: "fas fa-desktop" },
                            "Autre": { color: "#ffffff", bg: "#aec1bf", icon: "fas fa-ellipsis-h" }
                        };

                        function wrapBadge(text) {
                            var c = badgesConfig[text];
                            if(!c) return text;
                            return \'<span style="display:inline-flex; align-items:center; height:24px; padding:0 8px; border-radius:3px; font-size:11.5px; font-weight:normal; background-color:\'+c.bg+\'; color:\'+c.color+\'; box-shadow: 0 1px 1px rgba(0,0,0,0.1);"><i class="\'+c.icon+\'" style="margin-right:5px;"></i>\' + text + \'</span>\';
                        }

                        // Only the refusal reason lists: "Autre" is also an event type, whose lists keep their look
                        function isRefusalSelect2(el) {
                            var owner = el.closest ? el.closest("[id^=\'select2-\']") : null;
                            return !!owner && /refusal|close-reason/.test(owner.id);
                        }

                        // 1. Static viewing (Project & Propal card fields)
                        function styleStaticBadges() {
                            var nodes = document.querySelectorAll("td[class*=\'_extras_opprefusal\'], td[class*=\'_extras_commrefusal\']");
                            nodes.forEach(function(n) {
                                if (n.querySelector("select, input, textarea")) return;
                                var t = n.textContent.trim();
                                if (badgesConfig[t]) {
                                    n.innerHTML = wrapBadge(t);
                                }
                            });
                        }

                        // 2. Dynamic Dropdowns (Select2 Options & Selection)
                        var observer = new MutationObserver(function(mutations) {
                            mutations.forEach(function(mutation) {
                                if (mutation.addedNodes) {
                                    mutation.addedNodes.forEach(function(node) {
                                        if (node.nodeType === 1) {
                                            if (node.classList && node.classList.contains("select2-results__option")) {
                                                var t = node.textContent.trim();
                                                if (badgesConfig[t] && isRefusalSelect2(node)) {
                                                    node.innerHTML = wrapBadge(t);
                                                    node.style.padding = "2px 6px";
                                                }
                                            } else if (node.querySelectorAll) {
                                                var opts = node.querySelectorAll(".select2-results__option");
                                                opts.forEach(function(opt) {
                                                    // Ignore if already styled
                                                    if (opt.querySelector("span[style]")) return; 
                                                    var t = opt.textContent.trim();
                                                    // Ensure we are inside a refusal dropdown context or the generic option string exactly matches
                                                    if (badgesConfig[t] && isRefusalSelect2(opt)) {
                                                        opt.innerHTML = wrapBadge(t);
                                                        opt.style.padding = "2px 6px";
                                                    }
                                                });
                                                
                                                var selOpts = node.querySelectorAll(".select2-selection__rendered");
                                                selOpts.forEach(function(opt) {
                                                    if (opt.querySelector("span[style]")) return;
                                                    var t = opt.textContent.trim();
                                                    if (badgesConfig[t] && isRefusalSelect2(opt)) {
                                                        opt.innerHTML = wrapBadge(t);
                                                    }
                                                });
                                            }
                                            
                                            if (node.classList && node.classList.contains("select2-selection__rendered")) {
                                                var rt = node.textContent.trim();
                                                if (badgesConfig[rt] && isRefusalSelect2(node)) node.innerHTML = wrapBadge(rt);
                                            }
                                        }
                                    });
                                }
                                
                                // Catch text updates inside selections
                                if (mutation.type === "characterData" || mutation.type === "childList") {
                                    var target = mutation.target;
                                    if (target.nodeType === 3) target = target.parentElement; // Get element if text node
                                    if (target && target.classList && target.classList.contains("select2-selection__rendered")) {
                                        if (target.querySelector("span[style]")) return;
                                        var txt = target.textContent.trim();
                                        if (badgesConfig[txt] && isRefusalSelect2(target)) {
                                            target.innerHTML = wrapBadge(txt);
                                        }
                                    }
                                }
                            });
                        });

                        if (document.readyState === "loading") {
                            document.addEventListener("DOMContentLoaded", function() {
                                styleStaticBadges();
                                observer.observe(document.body, { childList: true, subtree: true, characterData: true });
                            });
                        } else {
                            styleStaticBadges();
                            observer.observe(document.body, { childList: true, subtree: true, characterData: true });
                        }
                    })();
                </script>';
                $callListWidgetHtml = $this->renderCallListWidget('project', (int) $object->id);
                if (!empty($callListWidgetHtml)) {
                    $assetsHtml .= '<script>
                        (function() {
                            var clWidget = ' . json_encode($callListWidgetHtml) . ';
                            // Among the actions of the card, with the same delay as the relaunch block (printCommonFooter):
                            // the time for contact_inline.js to build the card
                            jQuery(function() {
                                setTimeout(function() {
                                    if (document.querySelector(".reedcrm-add-to-call-list-wrapper")) return;
                                    var container = document.querySelector(".reedcrm-card-header-blocks") || document.querySelector(".refid");
                                    if (!container) return;
                                    container.insertAdjacentHTML("beforeend", clWidget);
                                    if (window.reedcrm && window.reedcrm.call_list_widget) {
                                        window.reedcrm.call_list_widget.initSelect2();
                                    }
                                }, 50);
                            });
                        })();
                    </script>';
                }
                $this->resprints = $contactHtml . $jsMountDataHtml . $assetsHtml;
            }
        }

        if (strpos($parameters['context'], 'propalcard') !== false) {
            $widgetHtml = $this->renderCallListWidget('propal', (int) $object->id);
            if (!empty($widgetHtml)) {
                $cssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                $jsPath  = saturne_asset_full_url('/reedcrm/js/reedcrm.min.js');
                $this->resprints .= '<link href="' . $cssPath . '" rel="stylesheet">';
                $this->resprints .= '<script src="' . $jsPath . '"></script>';
                $this->resprints .= $widgetHtml;
            }
        }

        if (strpos($parameters['context'], 'invoicecard') !== false) {
            $widgetHtml = $this->renderCallListWidget('facture', (int) $object->id);
            if (!empty($widgetHtml)) {
                $cssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                $jsPath  = saturne_asset_full_url('/reedcrm/js/reedcrm.min.js');
                $this->resprints .= '<link href="' . $cssPath . '" rel="stylesheet">';
                $this->resprints .= '<script src="' . $jsPath . '"></script>';
                $this->resprints .= $widgetHtml;
            }
        }

        // The third party itself, from its card and its customer tab
        if (preg_match('/thirdpartycard|thirdpartycomm/', $parameters['context']) && is_object($object) && $object->element == 'societe') {
            $widgetHtml = $this->renderCallListWidget('societe', (int) $object->id);
            if (!empty($widgetHtml)) {
                $cssPath = saturne_asset_full_url('/reedcrm/css/reedcrm.min.css');
                $jsPath  = saturne_asset_full_url('/reedcrm/js/reedcrm.min.js');
                $this->resprints .= '<link href="' . $cssPath . '" rel="stylesheet">';
                $this->resprints .= '<script src="' . $jsPath . '"></script>';
                $this->resprints .= $widgetHtml;
            }
        }

        // "I just hung up" chip of the objects linked to Pocket, printed beside the title of the
        // banner, from where pocket_hangup.js moves it into the call list or relaunch block of the
        // card. The banner parameters are handed over by reference, so the chip is appended to
        // the ref block rather than to resprints, which the branches above overwrite.
        if (is_object($object) && !empty($object->id) && !empty($parameters['context']) && isset($parameters['morehtmlref'])) {
            require_once __DIR__ . '/../lib/reedcrm_pocketrecording.lib.php';

            if (reedcrm_pocket_can_hangup() && !empty(reedcrm_pocket_get_object_metadata_from_card_context($parameters['context']))) {
                $langs->load('reedcrm@reedcrm');

                $parameters['morehtmlref'] = reedcrm_pocket_insert_hangup_button($parameters['morehtmlref'], $object);
            }
        }

        // Lifecycle timeline of the proposal, order, invoice and project banners. It goes into the right
        // hand block of the banner, above the status badge: that side is empty on a wide screen, where
        // stacking the timeline under the ref would only make the banner taller
        require_once __DIR__ . '/../lib/reedcrm_lifecycle.lib.php';
        if (is_object($object) && !empty($object->id) && in_array($object->element, REEDCRM_LIFECYCLE_ELEMENTS) && reedcrm_feature_enabled('cardtools')) {
            $langs->load('reedcrm@reedcrm');
            $lifecycleElement = $object->element;
            $lifecycleSteps   = reedcrm_get_lifecycle_steps($object);
            if (!empty($lifecycleSteps)) {
                // The other tabs of these objects (overview, contacts, notes, documents...) and the module
                // tabs show the same banner without loading the stylesheet in the page header
                if (!self::$mainCssLoaded) {
                    $parameters['morehtmlstatus'] .= '<link rel="stylesheet" type="text/css" href="' . dol_escape_htmltag(saturne_asset_full_url('/reedcrm/css/reedcrm.min.css')) . '">';
                    self::$mainCssLoaded = true;
                }
                ob_start();
                require __DIR__ . '/../core/tpl/reedcrm_lifecycle_timeline.tpl.php';
                $parameters['morehtmlstatus'] .= ob_get_clean();
            }
        }

        return 0;
    }

    /**
     * Overloading the saturneBannerTab function : replacing the core function with the custom one
     *
     * @param  array      $parameters Hook metadata
     * @param  CommonObject $object   Current object
     * @return int                    0 = no replace, 1 = replace
     */
    public function saturneBannerTab(array $parameters, CommonObject $object): int
    {
        global $langs;

        if (strpos($parameters['context'], 'call_list_card') !== false && reedcrm_feature_enabled('mobileapp')) {
            $mobileUrl        = dol_buildpath('/reedcrm/view/frontend/pwa_call_list.php', 1) . '?id=' . (int) $object->id;
            $this->resprints  = '<div class="refidno">';
            // A Saturne button rather than a plain link: the small link under the ref went unnoticed (#1265)
            $this->resprints .= '<a class="wpeo-button button-blue button-radius-2 call-list-mobile-view-link" href="' . dol_escape_htmltag($mobileUrl) . '" target="_blank">';
            $this->resprints .= '<i class="fas fa-mobile-alt"></i> ' . $langs->transnoentities('MobileView');
            $this->resprints .= '</a>';
            $this->resprints .= '</div>';
        }
        return 0;
    }

    /**
     * Renders the "Add to call list" widget HTML for a card banner.
     *
     * Its select also tells the call lists the element already is on: "On 2 lists" in place of "Select a call list",
     * and those lists first in its dropdown, ticked, a click opening them (call_list_widget.groupOptions()); a click on
     * another list adds the element to it. Whoever may see these lists gets the select, the star and the lists to add
     * to need the write right.
     *
     * A third party also has a group with the lists where it is to be called about one of its projects, proposals or
     * invoices: they open too, rather than take it a second time.
     *
     * @param  string $elementType  'project', 'propal', 'facture' or 'societe'
     * @param  int    $elementId    ID of the element
     * @return string               HTML widget, or '' when there is neither a list to add to nor a list the element is on,
     *                              or when the call lists are turned off
     */
    private function renderCallListWidget(string $elementType, int $elementId): string
    {
        global $user, $langs;

        if (!reedcrm_feature_enabled('calllist')) {
            return '';
        }

        $langs->load('reedcrm@reedcrm');

        dol_include_once('/reedcrm/class/calllist.class.php');
        require_once __DIR__ . '/../lib/reedcrm_fields.lib.php';
        require_once __DIR__ . '/../lib/reedcrm_call_list.lib.php';

        $elementCallLists  = reedcrm_fetch_element_call_lists($elementType, [$elementId])[$elementId] ?? [];
        $documentCallLists = $elementType === 'societe' ? reedcrm_fetch_thirdparty_document_call_lists($elementId) : [];

        $callLists = [];
        if ($user->hasRight('reedcrm', 'call_list', 'write')) {
            $callListObj = new CallList($this->db);
            $callLists   = $callListObj->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, [
                'customsql' => 'status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')'
            ]);
            // Only the lists the user may add to, the others would refuse the element
            $callLists = is_array($callLists) ? array_values(array_filter($callLists, static fn(SaturneObject $list): bool => $list instanceof CallList && reedcrm_call_list_user_can_add($user, $list))) : [];
        }

        if (empty($callLists) && empty($elementCallLists) && empty($documentCallLists)) {
            return '';
        }

        $ajaxUrl = dol_buildpath('/reedcrm/ajax/add_to_call_list.php', 1);

        $defaultAjaxUrl = dol_buildpath('/reedcrm/ajax/add_to_default_call_list.php', 1);

        $logoPath = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);

        $html  = '<div class="reedcrm-add-to-call-list-wrapper' . (empty($callLists) ? ' reedcrm-call-list-widget-readonly' : '') . '"';
        $html .= ' data-element-type="' . dol_escape_htmltag($elementType) . '"';
        $html .= ' data-element-id="' . (int) $elementId . '"';
        $html .= ' data-ajax-url="' . dol_escape_htmltag($ajaxUrl) . '"';
        $html .= ' data-default-ajax-url="' . dol_escape_htmltag($defaultAjaxUrl) . '"';
        $html .= ' data-enter-phone-label="' . dol_escape_htmltag($langs->trans('CallListEnterPhonePlaceholder')) . '"';
        $html .= ' data-enter-phone-generic-label="' . dol_escape_htmltag($langs->trans('CallListEnterPhoneGenericPlaceholder')) . '"';
        $html .= ' data-phone-required-label="' . dol_escape_htmltag($langs->trans('CallListPhoneRequired')) . '"';
        $html .= ' data-phone-invalid-label="' . dol_escape_htmltag($langs->trans('CallListInvalidPhone')) . '"';
        $html .= ' data-save-label="' . dol_escape_htmltag($langs->trans('CallListSaveAndAdd')) . '"';
        $html .= ' data-cancel-label="' . dol_escape_htmltag($langs->trans('Cancel')) . '">';
        $html .= '<img src="' . dol_escape_htmltag($logoPath) . '" class="reedcrm-add-to-call-list-logo" width="18" height="18" alt="ReedCRM" />';
        $html .= '<i class="fas fa-phone" style="color:#4d6468;"></i>';
        if (!empty($callLists)) {
            // Star lit when the element already is in the default call list of the user, as it is right after a click. It
            // keeps the id of the line: a click on the lit star takes the element off the list, through the unlink
            // endpoint of the call list card and of the App, with its right
            $defaultCallListId = (int) ($user->conf->REEDCRM_DEFAULT_CALL_LIST ?? 0);
            $defaultLineId     = 0;
            if ($defaultCallListId > 0) {
                dol_include_once('/reedcrm/class/calllistline.class.php');
                $defaultLineId = (new CallListLine($this->db))->fetchIdByElement($defaultCallListId, $elementType, $elementId);
            }
            $html .= '<i class="fas fa-star reedcrm-call-list-default-btn' . ($defaultLineId > 0 ? ' is-active' : '') . '"';
            $html .= ' data-line-id="' . $defaultLineId . '"';
            // The default list moves in or out of the lists of the element in the select along with the star
            $html .= ' data-call-list-id="' . $defaultCallListId . '"';
            $html .= ' data-unlink-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/unlink_call_list_line.php', 1)) . '"';
            $html .= ' data-add-label="' . dol_escape_htmltag($langs->trans('AddToMyCallList')) . '"';
            $html .= ' data-remove-label="' . dol_escape_htmltag($langs->trans('RemoveFromMyCallList')) . '"';
            $html .= ' data-removed-label="' . dol_escape_htmltag($langs->trans('RemovedFromMyCallList')) . '"';
            $html .= ' data-remove-error="' . dol_escape_htmltag($langs->trans('ErrorCallListLineUnlink')) . '"';
            $html .= ' title="' . dol_escape_htmltag($langs->trans($defaultLineId > 0 ? 'RemoveFromMyCallList' : 'AddToMyCallList')) . '"></i>';
        }

        // Options: the lists of the element (also archived ones, which can only be opened), then the lists to add it to,
        // each with its rank in the order of the call lists. The script groups them and words the first option
        $elementInLabels = ['project' => 'CallListWidgetProjectIn', 'propal' => 'CallListWidgetPropalIn', 'facture' => 'CallListWidgetInvoiceIn', 'societe' => 'CallListWidgetThirdpartyIn'];
        $cardUrl         = dol_buildpath('/reedcrm/view/call_list_card.php', 1);
        $options         = [];
        foreach ($elementCallLists as $rank => $elementCallList) {
            // An archived list is not among the lists to add to: after them
            $options[$elementCallList['id']] = ['label' => $elementCallList['label'], 'title' => $elementCallList['title'], 'rank' => count($callLists) + $rank, 'in' => 1, 'line' => $elementCallList['line_id'], 'addable' => (int) in_array($elementCallList['status'], [CallList::STATUS_DRAFT, CallList::STATUS_ACTIVE])];
        }
        foreach ($callLists as $rank => $cl) {
            if (isset($options[(int) $cl->id])) {
                $options[(int) $cl->id]['rank'] = $rank;
            } else {
                $options[(int) $cl->id] = ['label' => reedcrm_call_list_short_label($cl->label), 'title' => $cl->label, 'rank' => $rank, 'in' => 0, 'line' => 0, 'addable' => 1];
            }
        }
        // Without the write right, they are not among the lists to add to
        foreach ($documentCallLists as $callListId => $documentCallList) {
            if (!isset($options[$callListId])) {
                $options[$callListId] = ['label' => $documentCallList['label'], 'title' => $documentCallList['title'], 'rank' => count($options), 'in' => 0, 'line' => 0, 'addable' => 0];
            }
            $options[$callListId]['documents'] = implode(', ', $documentCallList['refs']);
        }

        $html .= '<select id="reedcrm-call-list-select-' . dol_escape_htmltag($elementType) . '-' . (int) $elementId . '" class="reedcrm-call-list-select"';
        $html .= ' data-card-url="' . dol_escape_htmltag($cardUrl) . '"';
        $html .= ' data-select-label="' . dol_escape_htmltag($langs->trans('SelectCallList')) . '"';
        // The count is put in by the script: the labels keep their %s
        $html .= ' data-in-one-label="' . dol_escape_htmltag($langs->trans('CallListWidgetInOneList', '%s')) . '"';
        $html .= ' data-in-many-label="' . dol_escape_htmltag($langs->trans('CallListWidgetInLists', '%s')) . '"';
        $html .= ' data-group-in-label="' . dol_escape_htmltag($langs->trans($elementInLabels[$elementType] ?? 'CallListWidgetProjectIn')) . '"';
        $html .= ' data-group-documents-label="' . dol_escape_htmltag($langs->trans('CallListWidgetDocumentsIn')) . '"';
        $html .= ' data-group-add-label="' . dol_escape_htmltag($langs->trans('CallListWidgetAddTo')) . '"';
        $html .= ' data-open-label="' . dol_escape_htmltag($langs->trans('CallListWidgetOpenList')) . '"';
        // Taking the element off one of its lists: the unlink of the call list card, with its right
        $html .= ' data-can-unlink="' . ($user->hasRight('reedcrm', 'call_list', 'delete') ? 1 : 0) . '"';
        $html .= ' data-unlink-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/unlink_call_list_line.php', 1)) . '"';
        $html .= ' data-unlink-label="' . dol_escape_htmltag($langs->trans('CallListWidgetUnlink')) . '"';
        $html .= ' data-unlinked-label="' . dol_escape_htmltag($langs->trans('CallListWidgetUnlinked')) . '"';
        $html .= ' data-unlink-error="' . dol_escape_htmltag($langs->trans('ErrorCallListLineUnlink')) . '">';
        $html .= '<option value="">' . dol_escape_htmltag($langs->trans('SelectCallList')) . '</option>';
        foreach ($options as $callListId => $option) {
            $html .= '<option value="' . (int) $callListId . '" title="' . dol_escape_htmltag($option['title']) . '" data-rank="' . (int) $option['rank'] . '"';
            $html .= ' data-in-list="' . $option['in'] . '" data-line-id="' . (int) $option['line'] . '" data-addable="' . $option['addable'] . '"';
            $html .= ' data-documents="' . dol_escape_htmltag($option['documents'] ?? '') . '">' . dol_escape_htmltag($option['label']) . '</option>';
        }
        // No save button: a list chosen in the dropdown takes the element at once (call_list_widget.onSelectOption())
        $html .= '</select>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Overwrites the PDF target company or target contact to inject ReedCRM extrafields
     * (e.g. phone, email) from the project when they are missing.
     *
     * @param array             $parameters Hook parameters
     * @param CommonObject|null $object     Current object
     * @param string|null       $action     Current action
     * @return int                          0 < on error, 0 on success, 1 to replace standard code
     */
    public function pdf_build_address(array $parameters, ?CommonObject $object, ?string &$action): int
    {
        global $db;

        if (!is_object($object) || empty($object->fk_project) || !reedcrm_feature_enabled('opportunity')) {
            return 0;
        }

        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
        $project = new Project($db);
        if ($project->fetch($object->fk_project) > 0) {
            $project->fetch_optionals();

            $projectPhone = $project->array_options['options_projectphone'] ?? '';
            $projectEmail = $project->array_options['options_reedcrm_email'] ?? '';

            if (isset($parameters['targetcompany']) && is_object($parameters['targetcompany'])) {
                if (empty($parameters['targetcompany']->phone) && !empty($projectPhone)) {
                    $parameters['targetcompany']->phone = $projectPhone;
                }
                if (empty($parameters['targetcompany']->email) && !empty($projectEmail)) {
                    $parameters['targetcompany']->email = $projectEmail;
                }
            }

            if (isset($parameters['targetcontact']) && is_object($parameters['targetcontact'])) {
                if (empty($parameters['targetcontact']->phone_pro) && !empty($projectPhone)) {
                    $parameters['targetcontact']->phone_pro = $projectPhone;
                }
                if (empty($parameters['targetcontact']->email) && !empty($projectEmail)) {
                    $parameters['targetcontact']->email = $projectEmail;
                }
            }
        }

        return 0;
    }

    /**
     * Overloading the saturneIndex function : prints the home page of ReedCRM, which replaces the Saturne dashboard
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 on success
     * @throws Exception
     */
    public function saturneIndex(array $parameters): int
    {
        global $conf, $db, $langs, $user;

        if (strpos($parameters['context'], 'reedcrmindex') === false) {
            return 0;
        }
        if (empty($user->rights->reedcrm->read)) {
            return 0;
        }

        require_once __DIR__ . '/reedcrmhomedashboard.class.php';

        // The event types, the customer and the product columns are labelled with the Dolibarr translations
        $langs->loadLangs(['commercial', 'companies', 'products']);

        $homeDashboard = new ReedcrmHomeDashboard($db);
        $homeDashboard->setFilters(GETPOST('period', 'aZ09'), GETPOST('scope', 'aZ09'));
        $home = $homeDashboard->load_dashboard();

        ob_start();
        require __DIR__ . '/../core/tpl/index/reedcrm_home_dashboard.tpl.php';
        $this->resprints = ob_get_clean();

        return 0;
    }
}
