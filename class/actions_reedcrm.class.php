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

/**
 * Class ActionsReedcrm
 */
class ActionsReedcrm
{
    /**
     * @var DoliDB Database handler.
     */
    public DoliDB $db;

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
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;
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
     * Whether the page is the native ticket list (alone, or the Tickets tab of a third party or of a project), shown as a
     * table to a user allowed to close tickets : the status badge of an open ticket then opens the quick close modal (#1287)
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return bool              True when the open tickets of the list can be closed from it
     */
    protected function isTicketQuickCloseList(array $parameters): bool
    {
        global $user;

        if (!$this->isContext($parameters, ['ticketlist', 'thirdpartyticket', 'projectticket']) || GETPOST('mode', 'alpha') === 'kanban') {
            return false;
        }

        require_once __DIR__ . '/../lib/reedcrm_ticket_quick_close.lib.php';

        return reedcrm_ticket_user_can_close($user);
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
            if (isModEnabled('category') && getDolGlobalString('CATEGORY_EDIT_IN_MENU_NOT_IN_POPUP')) {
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
            && isModEnabled('ticket') && $user->hasRight('reedcrm', 'read') && $user->hasRight('ticket', 'read')) {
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
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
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
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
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

        if (!isModEnabled('reedcrm') || !$user->hasRight('reedcrm', 'newsletter', 'read') || empty($object->id)) {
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
        if (strpos($parameters['context'], 'receptioncard') !== false) {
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

        if (!$user->hasRight('propal', 'creer')) {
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
        if ($done || strpos($parameters['context'], 'projectOverview') === false) {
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
        if (strpos($parameters['context'], 'userihm') !== false && $action == 'update' && !GETPOST('cancel')) {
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
        if ($this->isContext($parameters, ['propalcard']) && $action == 'create' && !GETPOSTISSET('demand_reason_id')) {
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

        if (empty($conf->global->REEDCRM_CALL_NOTIFICATIONS_DISABLED) && !empty($user->id)) {
            // Inject call notifications config
            $checkUrl = dol_buildpath('/reedcrm/ajax/check_call_events.php', 1);
            $frequency = getDolGlobalInt('REEDCRM_CALL_CHECK_FREQUENCY');
            $autoOpen = getDolGlobalInt('REEDCRM_AUTO_OPEN_CONTACT', 0);
            $openNewTab = getDolGlobalInt('REEDCRM_OPEN_IN_NEW_TAB', 1);

            $langs->load('reedcrm@reedcrm');
            ?>
            <div id="reedcrm-call-config" style="display:none;"
                 data-check-url="<?= dol_escape_htmltag($checkUrl) ?>"
                 data-frequency="<?= (int)$frequency ?>"
                 data-auto-open="<?= (int)$autoOpen ?>"
                 data-open-new-tab="<?= (int)$openNewTab ?>"
                 data-trans-incoming-call="<?= dol_escape_htmltag($langs->trans('IncomingCall')) ?>"
                 data-trans-from="<?= dol_escape_htmltag($langs->trans('From')) ?>"
                 data-trans-phone="<?= dol_escape_htmltag($langs->trans('Phone')) ?>"
                 data-trans-email="<?= dol_escape_htmltag($langs->trans('Email')) ?>"
                 data-trans-view-contact="<?= dol_escape_htmltag($langs->trans('ViewContact')) ?>">
            </div>
            <?php
            // Load call notifications module (dev mode - load directly until gulp build)
            $callNotifJs = saturne_asset_full_url('/reedcrm/js/modules/call_notifications.js');
            if (!empty($callNotifJs)) { ?>
                <script type="text/javascript" src="<?= dol_escape_htmltag($callNotifJs) ?>"></script>
            <?php }
        }

        // Do something only for the current context
        if (preg_match('/thirdpartycomm|thirdpartycard|projectcard|propalcard/', $parameters['context'])) {
            $pictoPath = dol_buildpath('/reedcrm/img/reedcrm_color.png', 1);
            $pictoMod  = img_picto('', $pictoPath, '', 1, 0, 0, '', 'pictoModule');

            if (isModEnabled('agenda')) {
                $isProjectContext = (strpos($parameters['context'], 'projectcard') !== false);

                if (strpos($parameters['context'], 'thirdpartycard') !== false) {
                    $socid = (int) $object->id;
                } else {
                    $socid = (int) (GETPOSTISSET('socid') ? GETPOST('socid') : $object->socid);
                }
                $projectId = $isProjectContext ? (int) $object->id : 0;

                require_once __DIR__ . '/../lib/reedcrm_relaunch.lib.php';

                $out  = '<tr id="reedcrm-relaunch-row-hidden" style="display:none;"><td colspan="2">';
                $out .= reedcrm_render_relaunch_widget([
                    'projectId'    => $projectId,
                    'socid'        => $socid,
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
                                let refBlock = document.querySelector(".refid");
                                if (refBlock && relaunchBlock) {
                                    let wrapper = document.createElement("div");
                                    wrapper.style.clear = "both";
                                    wrapper.style.marginTop = "6px";
                                    wrapper.appendChild(relaunchBlock);
                                    refBlock.insertAdjacentElement("afterend", wrapper);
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
                    document.body.appendChild(script);
                </script>
                <?php
            }

            if (!empty($object->array_options['options_projectaddress'])) {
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

        if ($this->isContext($parameters, ['invoicelist', 'invoicereclist', 'thirdpartylist', 'projectlist', 'propallist'])) {
            // The project and proposal lists already have their stylesheets in the page header, see addHtmlHeader
            if (!self::$listCssLoaded) {
                $cssPath = saturne_asset_full_url('/saturne/css/saturne.min.css');
                print '<link href="' . $cssPath . '" rel="stylesheet">';
            }
            // Load reedcrm modal CSS and JS for projectlist and propallist
            if ($this->isContext($parameters, ['projectlist', 'propallist'])) {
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

            if (!empty($object) && is_object($object)) {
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

        if ($this->isContext($parameters, ['invoicecard', 'invoicereccard', 'thirdpartycomm', 'thirdpartycard'])) {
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

            if (!empty($object->array_options['options_reedcrm_gravityform'])) {
                ?>
                <script>
                    $('.tabsAction').first().prepend('<a class="butAction" href="<?= $object->array_options['options_reedcrm_gravityform']; ?>" title="" aria-label="" target="_blank"><span class="textbutton"><?=  $langs->trans('GravityFormLink') ?></span></a>')
                </script>
                <?php
            }
        }

        if (strpos($parameters['context'], 'projectlist') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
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
        if ($this->isContext($parameters, ['projectcard']) && $object instanceof Project && $object->id > 0 && empty(GETPOST('action', 'aZ09')) && isModEnabled('project')) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_timespent_block.tpl.php';
            require __DIR__ . '/../core/tpl/reedcrm_project_time_table.tpl.php';
        }

        if (strpos($parameters['context'], 'ticketcard') !== false && $object instanceof Ticket) {
            global $db, $langs;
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
            $currentSevLabel = '<span style="color:#cbd5e0; font-style:italic;">' . dol_escape_htmltag($langs->trans('Severity')) . '</span>';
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
                $assignLabel = '<span style="color:#cbd5e0; font-style:italic;">' . dol_escape_htmltag($langs->trans('AssignedTo')) . '</span>';
            } else {
                $assignLabel = dol_escape_htmltag($assignName);
            }

            $logoSrcSev = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);

            $html .= '
            <div id="reedcrm-ticket-severity-block" class="contact-inline-wrapper" style="display:none; align-self: center; align-items: center; background: #f8fbff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #4a5568;">
                <img src="' . dol_escape_htmltag($logoSrcSev) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #cbd5e0; padding-right: 8px;" alt="ReedCRM" />
                <i class="far fa-exclamation-triangle" style="color: #64748b; margin-right: 6px;"></i>
                <a href="#" id="reedcrm-ticket-severity-badge" class="classlink" style="cursor: pointer; transition: color 0.3s; color: #0f172a; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $currentSevLabel . '</a>
                <div id="reedcrm-ticket-severity-selector-wrap" style="display:none; margin-left:6px;">
                    <select id="reedcrm-ticket-severity-select" class="reedcrm-select2" style="min-width: 120px;">
                        ' . $sevOptions . '
                    </select>
                </div>
            </div>
            
            <div id="reedcrm-ticket-assign-block" class="contact-inline-wrapper" style="display:none; align-self: center; align-items: center; background: #f8fbff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #4a5568;">
                <img src="' . dol_escape_htmltag($logoSrcSev) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #cbd5e0; padding-right: 8px;" alt="ReedCRM" />
                <i class="fas fa-user-tie" style="color: #64748b; margin-right: 6px;"></i>
                <a href="#" id="reedcrm-ticket-assign-badge" class="classlink" style="cursor: pointer; transition: color 0.3s; color: #0f172a; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $assignLabel . '</a>
                <div id="reedcrm-ticket-assign-selector-wrap" style="display:none; margin-left:6px;">
                    <select id="reedcrm-ticket-assign-select" class="reedcrm-select2" style="min-width: 150px;">
                        ' . $assignOptions . '
                    </select>
                </div>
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
                            var arearef = jQuery("div.arearef").first();
                            if (arearef.length) {
                                var wrap = jQuery("#reedcrm-ticket-blocks-wrap");
                                if (!wrap.length) {
                                    wrap = jQuery("<div id=\'reedcrm-ticket-blocks-wrap\'></div>").css({
                                        "display": "flex",
                                        "justify-content": "space-between",
                                        "width": "100%",
                                        "clear": "both",
                                        "margin-top": "8px",
                                        "gap": "10px",
                                        "flex-wrap": "wrap"
                                    });
                                    arearef.append(wrap);
                                }
                                wrap.append(container);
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
                                        newText = \'<span style="color:#cbd5e0; font-style:italic;">\' + "' . dol_escape_js($langs->trans('Severity')) . '" + \'</span>\';
                                        badgeSev.html(newText);
                                    } else {
                                        badgeSev.text(newText);
                                    }
                                    
                                    wrapSev.hide();
                                    badgeSev.show();
                                    
                                    blockSev.css({"box-shadow": "0 0 0 2px #48bb78", "border-color": "#48bb78"});
                                    setTimeout(function(){
                                        blockSev.css({"box-shadow": "", "border-color": "#e2e8f0"});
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
                                        newText = \'<span style="color:#cbd5e0; font-style:italic;">\' + "' . dol_escape_js($langs->trans('AssignedTo')) . '" + \'</span>\';
                                        badgeAssign.html(newText);
                                    } else {
                                        badgeAssign.text(newText);
                                    }
                                    
                                    wrapAssign.hide();
                                    badgeAssign.show();
                                    
                                    blockAssign.css({"box-shadow": "0 0 0 2px #48bb78", "border-color": "#48bb78"});
                                    setTimeout(function(){
                                        blockAssign.css({"box-shadow": "", "border-color": "#e2e8f0"});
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
        // of the event shown alone on its own card (actioncard), of the cards of the to-do board and
        // of the events created from the action items of a Pocket recording
        $quickCloseContexts = 'agenda|actioncard|thirdpartycomm|thirdpartysupplier|projectcardinfo|call_list_card|thirdpartycalls|address|reedcrmtodolist|pocketrecordingcard';
        if (isModEnabled('agenda') && preg_match('/' . $quickCloseContexts . '/', $parameters['context'])
            && ($user->hasRight('agenda', 'myactions', 'create') || $user->hasRight('agenda', 'allactions', 'create'))) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_event_quick_close_modal.tpl.php';
        }

        // Intervention dates of the service lines, planned from the proposal card
        require_once __DIR__ . '/../lib/reedcrm_interventiondate.lib.php';
        if (strpos($parameters['context'], 'propalcard') !== false && reedcrmInterventionIsEnabled()
            && $user->hasRight('propal', 'lire') && is_object($object) && $object->id > 0) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_intervention_date_modal.tpl.php';
        }

        // Hide or show the fields left empty, on every card: the Dolibarr ones, the saturne ones and ours.
        // globalcard is the hook context every card page declares, whatever the object it displays.
        if (strpos($parameters['context'], 'globalcard') !== false && !empty($user->id)) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_card_empty_fields_toggle.tpl.php';
        }

        // Quick note (#638): on the card of a third party, a contact, a project, a proposal, an order, an invoice, a
        // contract, an intervention or a ticket, its Notes tab opens a panel that reads the notes and adds a dated
        // line to them, without leaving the card. Not on the creation and edition forms.
        if (strpos($parameters['context'], 'globalcard') !== false && !empty($user->id) && is_object($object) && !empty($object->id)
            && !in_array(GETPOST('action', 'aZ09'), ['create', 'edit'], true)) {
            require_once __DIR__ . '/../lib/reedcrm_quicknote.lib.php';
            if (isset(reedcrm_quicknote_elements()[$object->element])) {
                $langs->load('reedcrm@reedcrm');
                require __DIR__ . '/../core/tpl/reedcrm_quick_note.tpl.php';
            }
        }

        // Preview of the .msg/.eml files, wherever Dolibarr lists the files of an object: its card and its
        // document tab (most of them carry globalcard, the others a context ending with "document")
        if ((strpos($parameters['context'], 'globalcard') !== false || strpos($parameters['context'], 'document') !== false) && !empty($user->id)) {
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

        // Opportunity without third party: the "+" next to "Assign a third party" in its banner creates one and links it (#634)
        if (strpos($parameters['context'], 'projectcard') !== false && is_object($object) && $object instanceof Project
            && $object->id > 0 && empty($object->socid) && isModEnabled('societe')) {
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
        if (strpos($parameters['context'], 'userihm') !== false && is_object($object) && $object->id > 0) {
            $langs->load('reedcrm@reedcrm');
            require __DIR__ . '/../core/tpl/reedcrm_user_param_card_fields.tpl.php';
        }

        return 0; // or return 1 to replace standard code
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
        if (is_object($object) && !empty($object->id) && in_array($object->element ?? '', REEDCRM_LIFECYCLE_ELEMENTS)) {
            $parameters['morecssonbody'] = trim($parameters['morecssonbody'] . ' reedcrm-lifecycle-banner');
        }

        // Project pages: the ReedCRM blocks of the banner are laid out as one card (see _project-banner-card.scss)
        if (is_object($object) && !empty($object->id) && ($object->element ?? '') === 'project') {
            $parameters['morecssonbody'] = trim($parameters['morecssonbody'] . ' reedcrm-banner-card');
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
        if ($this->isContext($parameters, ['projectlist', 'propallist'])) {
            $this->resprints .= '<!-- Includes CSS added by module reedcrm -->';
            foreach (['/saturne/css/saturne.min.css', '/reedcrm/css/reedcrm.min.css', '/reedcrm/css/temp-framework.css'] as $cssFile) {
                $this->resprints .= '<link rel="stylesheet" type="text/css" href="' . dol_escape_htmltag(saturne_asset_full_url($cssFile)) . '">';
            }
            self::$mainCssLoaded = true;
            self::$listCssLoaded = true;
        }

        // The chip has to be moved under the relaunch block once that block is teleported into
        // the header, which is what the script does
        if ($needsHangupScript) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . dol_escape_htmltag(saturne_asset_full_url('/reedcrm/js/modules/pocket_hangup.js')) . '"></script>';
        }

        // Forms of the project card where the opportunity status is chosen (add and update when they
        // display the form again after an error): the probability must follow it
        if (strpos($parameters['context'] ?? '', 'projectcard') !== false && in_array(GETPOST('action', 'aZ09'), ['create', 'add', 'edit', 'update', 'edit_opp_status'])) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_opp_percent.js') . '"></script>';
        }

        // Project creation form: what was typed must survive the creation of a thirdparty from its "+"
        if (strpos($parameters['context'] ?? '', 'projectcard') !== false && in_array(GETPOST('action', 'aZ09'), ['create', 'add'])) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_project_create_thirdparty.js') . '"></script>';
        }

        // Proposal templates: the entry of the "Create" dropdown of the project card, and the template selector of the
        // proposal creation form
        if ((strpos($context, 'projectcard') !== false && in_array(GETPOST('action', 'aZ09'), ['', 'view'])) || (strpos($context, 'propalcard') !== false && in_array(GETPOST('action', 'aZ09'), ['create', 'add']))) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . saturne_asset_full_url('/reedcrm/js/reedcrm_propal_model.js') . '"></script>';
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
        if (strpos($_SERVER['PHP_SELF'], 'reedcrm') !== false) {
            $this->resprints = dol_buildpath('/reedcrm/manifest.json.php', 1);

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
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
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

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the printFieldListOption hook : event type to keep in the last event column of the invoice list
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

        if ($this->isContext($parameters, ['invoicelist']) && isset($parameters['arrayfields']) && is_array($parameters['arrayfields'])) {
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
        if (strpos($parameters['context'], 'projectlist') !== false) {
            if (isModEnabled('project') && $user->hasRight('projet', 'lire') && isModEnabled('saturne')) {
                require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

                $picto  = img_picto($langs->trans('CommercialsRelaunching'), 'fontawesome_fa-headset_fas');
                $filter = ' AND a.id IN (SELECT c.fk_actioncomm FROM ' . MAIN_DB_PREFIX . 'categorie_actioncomm as c WHERE c.fk_categorie = ' . $conf->global->REEDCRM_ACTIONCOMM_COMMERCIAL_RELAUNCH_TAG . ')';
                if (is_object($parameters['obj']) && !empty($parameters['obj'])) {
                    $objId = (int) ($parameters['obj']->id ?? $parameters['obj']->rowid ?? 0);
                    $socId = (int) ($parameters['obj']->socid ?? $parameters['obj']->fk_soc ?? $parameters['obj']->fk_societe ?? 0);
                    if (!empty($objId)) {
                        $out = '<td class="tdoverflowmax200">';
                        if (isModEnabled('agenda')) {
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
                        $out5 .= '<div class="reedcrm-plist-coordonnees-name" style="display: flex; align-items: center; border-left: 1px solid #e2e8f0; padding-left: 8px;">';
                        $out5 .= '<i class="fas fa-address-book" style="color:#64748b; margin-right:4px; flex-shrink: 0;"></i>';
                        $out5 .= '<span class="inline-edit-contact" data-field="lastname" data-val="' . dol_escape_htmltag($thirdPartyName) . '" style="cursor:pointer; border-bottom:1px dashed #cbd5e0; padding-bottom:1px; margin-right:4px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyName ? $thirdPartyName : 'Nom') . '</span>';
                        $out5 .= '<span class="inline-edit-contact" data-field="firstname" data-val="' . dol_escape_htmltag($thirdPartyName2) . '" style="cursor:pointer; border-bottom:1px dashed #cbd5e0; padding-bottom:1px; flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyName2 ? $thirdPartyName2 : 'Prénom') . '</span>';
                        $out5 .= '</div>';
                        
                        $out5 .= '<div class="reedcrm-plist-coordonnees-email" style="display: flex; align-items: center; padding-left: 8px;">';
                        $out5 .= '<i class="fas fa-envelope" style="color:#64748b; margin-right:4px; flex-shrink: 0;"></i>';
                        $out5 .= '<span class="inline-edit-contact" data-field="email" data-val="' . dol_escape_htmltag($thirdPartyEmail) . '" style="cursor:pointer; border-bottom:1px dashed #cbd5e0; padding-bottom:1px; flex-grow: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">' . ($thirdPartyEmail ? $thirdPartyEmail : 'Email') . '</span>';
                        $out5 .= '</div>';
                        
                        // Hidden field for website to prevent JS errors
                        $out5 .= '<span class="inline-edit-contact" data-field="website" data-val="" style="display:none;"></span>';
                        $out5 .= '</div>';

                        $out5 .= '<div class="reedcrm-plist-coordonnees-phone-wrapper" style="margin-left: auto; text-align: right;">';
                        $out5 .= '<span class="inline-edit-contact" data-field="phone" data-val="' . dol_escape_htmltag($thirdPartyPhone) . '" style="cursor:pointer; border-bottom:1px dashed #cbd5e0; padding-bottom:1px; font-size: 13px; color: #2c3e50; margin-right: 6px;">' . ($thirdPartyPhone ? $thirdPartyPhone : 'Téléphone') . '</span>';
                        if ($thirdPartyPhone) {
                            $out5 .= '<a href="tel:' . dol_escape_htmltag(preg_replace('/[^0-9+]/', '', $thirdPartyPhone)) . '" title="Appeler" style="color: #64748b; text-decoration: none;"><i class="fas fa-phone-alt fa-lg reedcrm-icon-hover" style="transition: color 0.2s;"></i></a>';
                        } else {
                            $out5 .= '<i class="fas fa-phone-alt fa-lg" style="color: #64748b;"></i>';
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

        if ($this->isContext($parameters, ['invoicelist', 'invoicereclist', 'thirdpartylist'])) {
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
            if (reedcrmPropalUnbilledIsTaggedAndUnbilled($this->db, (int) $object->id)) {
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
            if (reedcrmContractIsUnbilled($this->db, (int) $object->id)) {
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

            if ($user->hasRight('reedcrm', 'read')) {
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

        if (strpos($parameters['context'], 'projectlist') !== false && $user->hasRight('projet', 'creer')) {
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

            $this->resprints .= $ret;
        }

        $isTargetContext = strpos($parameters['context'], 'projectlist') !== false
            || strpos($parameters['context'], 'propallist') !== false;

        if ($isTargetContext && $user->hasRight('reedcrm', 'call_list', 'write')) {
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

        $isTargetContext = strpos($parameters['context'], 'projectlist') !== false
            || strpos($parameters['context'], 'propallist') !== false;

        if ($isTargetContext && $user->hasRight('reedcrm', 'call_list', 'write') && $massAction == 'addToCallList') {
            dol_include_once('/reedcrm/class/calllist.class.php');

            $callList  = new CallList($this->db);
            $callLists = $callList->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, ['customsql' => 't.status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')']);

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
            'picto'          => 'fontawesome_fa-phone_fas_#63ACC9',
            'color'          => '#63ACC9',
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
            'picto'          => 'fontawesome_fa-microphone_fas_#63ACC9',
            'color'          => '#63ACC9',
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
            'picto'          => 'fontawesome_fa-envelope-open-text_fas_#63ACC9',
            'color'          => '#63ACC9',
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
            'reedcrm_newsletter' => img_picto('', 'fontawesome_fa-envelope-open-text_fas_#63ACC9', 'class="pictofixedwidth"') . dol_escape_htmltag($langs->trans('NewsletterTemplateType_reedcrm_newsletter')),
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
     * Overloading the saturneListAddCustomFields hook : inject custom fields for propal list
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
            $object->fields['relauch_commercial'] = ['label' => 'CommercialsRelaunching', 'enabled' => 1, 'position' => 160, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1, 'sortkeys' => reedcrm_get_relaunch_sort_keys()];

            // Photos and voice note taken with the opportunity (quick creation, PWA), read from the
            // project documents directory : neither sortable nor searchable. The type is only there
            // for the shape of $fields, the cell is always rendered by the hook
            $object->fields['photo'] = ['type' => 'varchar(255)', 'label' => 'Photos', 'enabled' => 1, 'position' => 162, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1];
            $object->fields['vocal'] = ['type' => 'varchar(255)', 'label' => 'Vocal',  'enabled' => 1, 'position' => 163, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1];

            // Where the opportunity is: thumbnail of the map centred on its address contact, opening the map of ReedCRM
            $object->fields['map'] = ['type' => 'varchar(255)', 'label' => 'Map', 'enabled' => 1, 'position' => 164, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1, 'disablesearch' => 1, 'noedit' => 1];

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
            if ($user->hasRight('reedcrm', 'call_list', 'read')) {
                $object->fields['call_lists'] = ['type' => 'varchar(255)', 'label' => 'CallLists', 'enabled' => 1, 'position' => 19, 'visible' => 1, 'csslist' => 'minwidth150', 'disablesort' => 1, 'disablesearch' => 1];
                $virtualFields[]              = 'call_lists';
            }

            // Virtual columns (not real DB columns)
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

        $object->fields['relauch_commercial'] = ['label' => 'RelauchCommercial', 'enabled' => 1, 'position' => 150, 'visible' => 1, 'csslist' => 'center', 'disablesort' => 1];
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

        return 0;
    }

    /**
     * Overloading the printFieldListSelect hook : select the current lifecycle step, the thirdparty and the sort key of
     * the contact details of the opportunity list, the sort criterion of its relaunch column in use, and the last event
     * of each invoice of the invoice list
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

        return 0; // or return 1 to replace standard code
    }

    /**
     * Overloading the saturneAdminPWAAdditionalConfig function : replacing the parent's function with the one below
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturneAdminPWAAdditionalConfig(array $parameters): int
    {
        global $langs;

        if (GETPOST('module_name') == 'ReedCRM' && strpos($parameters['context'], 'pwaadmin') !== false) {
            // App configuration
            $out = load_fiche_titre($langs->trans('Config'), '', '');

            $out .= '<table class="noborder centpercent">';
            $out .= '<tr class="liste_titre">';
            $out .= '<td>' . $langs->trans('Parameters') . '</td>';
            $out .= '<td>' . $langs->trans('Description') . '</td>';
            $out .= '<td class="center">' . $langs->trans('Status') . '</td>';
            $out .= '</tr>';

            // App close project when probability zero
            $out .= '<tr class="oddeven"><td>';
            $out .= $langs->trans('AppCloseProjectOpportunityZero');
            $out .= '</td><td>';
            $out .= $langs->trans('AppCloseProjectOpportunityZeroDescription');
            $out .= '</td><td class="center">';
            $out .= ajax_constantonoff('REEDCRM_PWA_CLOSE_PROJECT_WHEN_OPPORTUNITY_ZERO');
            $out .= '</td></tr>';

            // Create ActionComm on call list call button
            $out .= '<tr class="oddeven"><td>';
            $out .= $langs->transnoentities('CallListCreateActioncomm');
            $out .= '</td><td>';
            $out .= $langs->transnoentities('CallListCreateActioncommDesc');
            $out .= '</td><td class="center">';
            $out .= ajax_constantonoff('REEDCRM_CALL_LIST_CREATE_ACTIONCOMM');
            $out .= '</td></tr>';

            $out .= '</table>';

            $this->resprints = $out;
        }

        return 0; // or return 1 to replace standard code
    }

    public function tabContentCreateThirdparty($parameters, &$object, &$action, $hookmanager)
    {
        global $langs;

        if (strpos($parameters['context'], 'thirdpartycard') !== false && $action == 'create') {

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
        if (strpos($parameters['context'], 'ticketcard') !== false && in_array($action, ['presend', 'presend_addmessage', 'add_message'])) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_timespent.lib.php';

            $defaultMinutes = getDolGlobalInt('REEDCRM_TICKET_TIME_DEFAULT_MINUTES', 15);
            $hasProject     = !empty($object->fk_project) && $object->fk_project > 0;

            if ($hasProject && reedcrm_timespent_user_can_log($user)) {
                // Construction du logo propre à partir du helper Dolibarr
                $logoHtml = img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule" style="width: 22px; height: auto;"');
                
                print '<div id="reedcrm-ticket-time-inline" style="display: none; align-items: center; gap: 8px; font-size: 0.95em; color: #4a5568; margin-right: 15px;">';
                print $logoHtml;
                print '<input type="checkbox" name="reedcrm_log_time" id="reedcrm_log_time" value="1" checked style="cursor: pointer; margin:0;">';
                print '<input type="number" name="reedcrm_log_minutes" id="reedcrm_log_minutes" value="' . $defaultMinutes . '" min="1" style="width: 50px; border: 1px solid #cbd5e0; border-radius: 4px; padding: 2px 6px; background: #fff; text-align: center;"> Min';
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

            if ($user->hasRight('reedcrm', 'newsletter', 'read')) {
                require_once __DIR__ . '/../lib/reedcrm_newsletter.lib.php';
                require_once __DIR__ . '/../class/reedcrmnewsletter.class.php';
                $langs->load('reedcrm@reedcrm');

                $nbReceived = reedcrm_newsletter_count_received($this->db, 'contact', (int) $object->id);
                print '<tr class="field_reedcrm_newsletters"><td>' . img_picto('', 'reedcrm_color@reedcrm', 'class="pictoModule pictofixedwidth"') . $langs->trans('NewsletterReceived') . '</td><td>';
                print '<a class="badge badge-info" href="' . dol_buildpath('/reedcrm/view/newsletter/newsletter_received.php', 1) . '?contactid=' . ((int) $object->id) . '">' . $nbReceived . '</a>';
                print '</td></tr>';
            }
        }

        // An event that comes from Pocket says so on its card, with the recording it comes from
        if ($this->isContext($parameters, ['actioncard']) && $object instanceof ActionComm && $object->id > 0 && !in_array($action, ['create', 'edit'])) {
            global $user;

            require_once __DIR__ . '/../lib/reedcrm_pocketrecording.lib.php';

            $recording = reedcrm_pocket_get_event_recording($object);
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
     * Overloading the createFrom hook : proposal created from a template
     *
     * The core links the new proposal to its origin and copies its lines. A template is not the origin of the
     * proposals made from it, its card would list all of them, so the link goes. Its notes come along when the
     * form gave none, as the core does for the other origins of a proposal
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
        if ($result < 0) {
            $this->error  = $object->error;
            $this->errors = $object->errors;
            return -1;
        }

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
        if (strpos($parameters['context'], 'projectdao') !== false && $object->element == 'project') {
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

        if (strpos($parameters['context'], 'projectcard') !== false) {
            if ($object && $object->element == 'project') {
                $object->fetch_optionals();
                
                $opt_lastname  = trim($object->array_options['options_reedcrm_lastname'] ?? '');
                $opt_firstname = trim($object->array_options['options_reedcrm_firstname'] ?? '');
                $opt_phone     = trim($object->array_options['options_projectphone'] ?? '');
                $opt_email     = trim($object->array_options['options_reedcrm_email'] ?? '');
                $opt_website   = trim($object->array_options['options_reedcrm_website'] ?? '');
                
                $hFirstName = $opt_firstname ? dol_escape_htmltag($opt_firstname) : '<span style="color:#cbd5e0; font-style:italic;">Prénom</span>';
                $hLastName = $opt_lastname ? dol_escape_htmltag($opt_lastname) : '<span style="color:#cbd5e0; font-style:italic;">Nom</span>';
                $hPhone = $opt_phone ? dol_escape_htmltag($opt_phone) : '<span style="color:#cbd5e0; font-style:italic;">Téléphone</span>';
                $hEmail = $opt_email ? dol_escape_htmltag($opt_email) : '<span style="color:#cbd5e0; font-style:italic;">Email</span>';
                $hWebClean = $opt_website ? preg_replace('#^https?://#', '', $opt_website) : '';
                $hWeb = $opt_website ? dol_escape_htmltag($hWebClean) : '<span style="color:#cbd5e0; font-style:italic;">Site Web</span>';
                
                $linkPhone = $opt_phone ? '<a href="tel:'.dol_escape_htmltag($opt_phone).'" style="color: inherit; text-decoration: none;" title="Appeler"><i class="fas fa-phone" style="color: #64748b; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-phone" style="color: #64748b; margin-right: 6px;"></i>';
                $linkEmail = $opt_email ? '<a href="mailto:'.dol_escape_htmltag($opt_email).'" style="color: inherit; text-decoration: none;" title="Envoyer un email"><i class="fas fa-envelope" style="color: #64748b; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-envelope" style="color: #64748b; margin-right: 6px;"></i>';
                $linkWeb = $opt_website ? '<a href="' . (strpos($opt_website, 'http') === 0 ? dol_escape_htmltag($opt_website) : 'https://'.dol_escape_htmltag($opt_website)) . '" target="_blank" style="color: inherit; text-decoration: none;" title="Ouvrir le site web"><i class="fas fa-globe" style="color: #64748b; margin-right: 6px; cursor: pointer;"></i></a>' : '<i class="fas fa-globe" style="color: #64748b; margin-right: 6px;"></i>';
                
                $logoPath = dol_buildpath('/reedcrm/img/reedcrm.png', 1);
                
                // Append the Contact Editor natively to the refidno block via the hook.
                $contactHtml = '<div class="contact-inline-wrapper reedcrm-header-contact-master" data-project-id="' . (int)$object->id . '" style="display: inline-flex; align-items: center; background: #f8fbff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #4a5568;">' .
                    '<img src="' . $logoPath . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #cbd5e0; padding-right: 8px;" alt="ReedCRM" />' .
                    // Each icon is kept with its value: past the width of the banner, a whole field goes to the next line
                    '<span class="reedcrm-header-contact-item">' .
                    '<i class="fas fa-address-book" style="color: #64748b; margin-right: 6px;"></i>' .
                    '<span class="inline-edit-contact" data-field="lastname" data-val="'.dol_escape_htmltag($opt_lastname).'" style="cursor: pointer; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 4px;" title="Modifier le nom">' . $hLastName . '</span>' .
                    '<span class="inline-edit-contact" data-field="firstname" data-val="'.dol_escape_htmltag($opt_firstname).'" style="cursor: pointer; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier le prénom">' . $hFirstName . '</span>' .
                    '</span>' .
                    '<span style="color: #cbd5e0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkPhone .
                    '<span class="inline-edit-contact" data-field="phone" data-val="'.dol_escape_htmltag($opt_phone).'" style="cursor: pointer; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier le téléphone">' . $hPhone . '</span>' .
                    '</span>' .
                    '<span style="color: #cbd5e0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkEmail .
                    '<span class="inline-edit-contact" data-field="email" data-val="'.dol_escape_htmltag($opt_email).'" style="cursor: pointer; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px; transition: color 0.3s; margin-right: 8px;" title="Modifier l\'email">' . $hEmail . '</span>' .
                    '</span>' .
                    '<span style="color: #cbd5e0; margin-right: 8px;">&bull;</span>' .
                    '<span class="reedcrm-header-contact-item">' .
                    $linkWeb .
                    '<span class="inline-edit-contact" data-field="website" data-val="'.dol_escape_htmltag($opt_website).'" style="cursor: pointer; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px; transition: color 0.3s;" title="Modifier le site web">' . $hWeb . '</span>' .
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
                    $oppOriginLabel = '<span style="color:#cbd5e0; font-style:italic;">' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '</span>';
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
                $originHtml = '<div class="contact-inline-wrapper reedcrm-header-origin-master" style="display: inline-flex; align-items: center; background: #f8fbff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #4a5568;">';
                $originHtml .= '<img src="' . dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #cbd5e0; padding-right: 8px;" alt="ReedCRM" />';
                $originHtml .= '<i class="fas fa-bullseye" style="color: #64748b; margin-right: 6px;"></i>';
                $originHtml .= '<span class="reedcrm-banner-field-label">' . $langs->trans('ReedCRMBannerOrigin') . '</span>';
                $originHtml .= '<a href="#" class="classlink inline-edit-origin-badge" style="cursor: pointer; transition: color 0.3s; color: #0f172a; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $oppOriginLabel . '</a>';
                $originHtml .= '<div class="reedcrm-hidden-origin-selector-wrap" style="display:none; margin-left:6px;">' . $hiddenOriginSelect . '</div>';
                $originHtml .= '</div>';

                // Fetch linked SALESREPINTERNAL user (Commercial affecté au projet)
                $salesrepUserId = 0;
                $salesrepName = '';
                $sqlSalesRep = "SELECT u.rowid, u.firstname, u.lastname
                                FROM " . MAIN_DB_PREFIX . "element_contact ec
                                JOIN " . MAIN_DB_PREFIX . "c_type_contact ctc ON ctc.rowid = ec.fk_c_type_contact
                                JOIN " . MAIN_DB_PREFIX . "user u ON u.rowid = ec.fk_socpeople
                                WHERE ec.element_id = " . (int)$object->id . "
                                  AND ctc.element = 'project'
                                  AND ctc.code = 'SALESREPINTERNAL'
                                  AND ctc.source = 'internal'
                                LIMIT 1";
                $resqlSalesRep = $db->query($sqlSalesRep);
                if ($resqlSalesRep && $db->num_rows($resqlSalesRep) > 0) {
                    $objSalesRep = $db->fetch_object($resqlSalesRep);
                    $salesrepUserId = (int)$objSalesRep->rowid;
                    $salesrepName = trim($objSalesRep->firstname . ' ' . $objSalesRep->lastname);
                }
                
                if (empty($salesrepName)) {
                    $salesrepLabel = '<span style="color:#cbd5e0; font-style:italic;">' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '</span>';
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
                $salesrepHtml = '<div class="contact-inline-wrapper reedcrm-header-salesrep-master" style="display: inline-flex; align-items: center; background: #f8fbff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 4px 8px 4px 6px; vertical-align: middle; font-weight: 500; font-size: 0.9em; margin-bottom: 2px; color: #4a5568;">';
                $salesrepHtml .= '<img src="' . dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1) . '" style="height: 18px; width: 18px; object-fit: contain; margin-right: 8px; border-right: 1px solid #cbd5e0; padding-right: 8px;" alt="ReedCRM" />';
                $salesrepHtml .= '<i class="fas fa-user-tie" style="color: #64748b; margin-right: 6px;"></i>';
                $salesrepHtml .= '<span class="reedcrm-banner-field-label">' . $langs->trans('ReedCRMBannerSalesRep') . '</span>';
                $salesrepHtml .= '<a href="#" class="classlink inline-edit-salesrep-badge" data-empty="' . dol_escape_htmltag($langs->transnoentities('ReedCRMBannerSet')) . '" style="cursor: pointer; transition: color 0.3s; color: #0f172a; border-bottom: 1px dashed #cbd5e0; line-height: 1; padding-bottom: 1px;" title="' . dol_escape_htmltag($langs->trans('Edit')) . '">' . $salesrepLabel . '</a>';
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
                            "Trop compliqué": { color: "#ffffff", bg: "#e67e22", icon: "fas fa-puzzle-piece" },
                            "Pas assez cher": { color: "#ffffff", bg: "#f39c12", icon: "fas fa-arrow-down" },
                            "Trop cher": { color: "#ffffff", bg: "#e74c3c", icon: "fas fa-money-bill-wave" },
                            "A signer ailleurs": { color: "#ffffff", bg: "#3498db", icon: "fas fa-pen-fancy" },
                            "Ce n\'est plus un projet": { color: "#ffffff", bg: "#7f8c8d", icon: "fas fa-ban" },
                            "Repart sur Excel": { color: "#ffffff", bg: "#2ecc71", icon: "fas fa-file-excel" },
                            "Ne veulent pas le dire": { color: "#ffffff", bg: "#95a5a6", icon: "fas fa-comment-slash" },
                            "Interface": { color: "#ffffff", bg: "#9b59b6", icon: "fas fa-desktop" },
                            "Autre": { color: "#ffffff", bg: "#bdc3c7", icon: "fas fa-ellipsis-h" }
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
                // Quick closure UI Widget injected under the Action Tabs
                $closureWidgetHtml = '';
                // Only displays if the project is open and still tracked as an opportunity
                if ((int)$object->statut < 2 && (!isset($object->usage_opportunity) || $object->usage_opportunity == 1)) {
                    $sqlReasons = "SELECT rowid, ref, label FROM " . MAIN_DB_PREFIX . "c_refusal_reason WHERE active = 1 ORDER BY position ASC, rowid ASC";
                    $resReasons = $db->query($sqlReasons);
                    $reasonOptions = '';
                    if ($resReasons) {
                        $langs->load('reedcrm@reedcrm');
                        while ($obj = $db->fetch_object($resReasons)) {
                            $translated = $langs->trans($obj->ref);
                            if ($translated == $obj->ref) $translated = $obj->label;
                            $reasonOptions .= '<option value="' . (int)$obj->rowid . '">' . dol_escape_htmltag($translated) . '</option>';
                        }
                    }

                    $closureWidgetHtml = '
                    <script>
                        $(document).ready(function() {
                            var $statusRef = $(".statusref").first();
                            var $fallback = $(".arearef, .titre").first();
                            
                            if (($statusRef.length > 0 || $fallback.length > 0) && !$("#reedcrm-closure-widget").length) {
                                var widgetHtml = `
                                    <div id="reedcrm-closure-widget" style="background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:6px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <img src="' . dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1) . '" style="height:24px; width:auto;" alt="ReedCRM" />
                                            <select id="rcrm-close-reason" style="border:1px solid #ced4da; border-radius:4px; padding:3px; outline:none; font-size:12px; min-width:130px;" class="flat">
                                                <option value="" disabled selected>-- Sélectionnez une raison --</option>
                                                ' . str_replace(["\r", "\n", "'"], ["", "", "\\'"], $reasonOptions) . '
                                            </select>
                                            <input type="date" id="rcrm-won-date" style="display:none; border:1px solid #ced4da; border-radius:4px; padding:3px; outline:none; font-size:13px; width:115px;" value="' . date("Y-m-d") . '" />
                                            <input type="number" id="rcrm-won-budget" step="0.01" style="display:none; border:1px solid #ced4da; border-radius:4px; padding:3px; outline:none; font-size:13px; width:70px; text-align:right;" value="' . (float)$object->opp_amount . '" />
                                            <span id="rcrm-won-currency" style="display:none; font-size:13px; font-weight:600; color:#495057;">€</span>
                                            <button type="button" id="rcrm-btn-lost" style="background:none; border:2px solid transparent; border-radius:4px; padding:2px; font-size:20px; cursor:pointer; opacity:1; transition:all 0.2s; line-height:1;" title="Perdu">😭</button>
                                            <button type="button" id="rcrm-btn-won" style="background:none; border:2px solid transparent; border-radius:4px; padding:2px; font-size:20px; cursor:pointer; opacity:1; transition:all 0.2s; line-height:1;" title="Gagné">🤩</button>
                                        </div>
                                        <div id="rcrm-comment-row" style="display:flex; align-items:center; gap:8px; margin-top:6px;">
                                            <input type="text" id="rcrm-close-comment" placeholder="Précision manuscrite (optionnel)..." style="flex-grow:1; border:1px solid #ced4da; border-radius:4px; font-size:12px; padding:4px; outline:none;" />
                                            <button type="button" id="rcrm-btn-save" disabled title="Enregistrer et clôturer" style="background:#f8f9fa; border:2px solid #ced4da; color:#adb5bd; border-radius:4px; padding:2px 6px; cursor:not-allowed; font-size:14px; transition:all 0.2s;"><i class="fas fa-save"></i></button>
                                        </div>
                                    </div>
                                `;
                                
                                // In the flow under the status and the timeline, the banner grows to hold it
                                ($statusRef.length > 0 ? $statusRef : $fallback).append(widgetHtml);

                                var selectedStatus = null;

                                function checkSaveEnabled() {
                                    var reason = $("#rcrm-close-reason").val();
                                    var comment = $("#rcrm-close-comment").val().trim();
                                    var btn = $("#rcrm-btn-save");
                                    var isValid = false;
                                    
                                    if (selectedStatus === "WON") {
                                        isValid = true;
                                    } else if (selectedStatus === "LOST" && reason) {
                                        isValid = true;
                                    }
                                    
                                    if (isValid) {
                                        btn.prop("disabled", false).css({"background": "#fff", "border-color": "#28a745", "color": "#28a745", "cursor": "pointer"});
                                    } else {
                                        btn.prop("disabled", true).css({"background": "#f8f9fa", "border-color": "#ced4da", "color": "#adb5bd", "cursor": "not-allowed"});
                                    }
                                }

                                $("#rcrm-close-reason").on("change", checkSaveEnabled);
                                $("#rcrm-close-comment").on("input", checkSaveEnabled);

                                $("#rcrm-btn-lost").on("click", function(e) {
                                    e.preventDefault();
                                    selectedStatus = "LOST";
                                    $(this).css("border-color", "#dc3545");
                                    $("#rcrm-btn-won").css("border-color", "transparent");
                                    $("#rcrm-close-reason").show();
                                    $("#rcrm-won-date, #rcrm-won-budget, #rcrm-won-currency").hide();
                                    $("#rcrm-close-comment").attr("placeholder", "Précision manuscrite (optionnel)...");
                                    checkSaveEnabled();
                                });
                                $("#rcrm-btn-won").on("click", function(e) {
                                    e.preventDefault();
                                    selectedStatus = "WON";
                                    $(this).css("border-color", "#28a745");
                                    $("#rcrm-btn-lost").css("border-color", "transparent");
                                    $("#rcrm-close-reason").hide().val("");
                                    $("#rcrm-won-date, #rcrm-won-budget, #rcrm-won-currency").show();
                                    $("#rcrm-close-comment").attr("placeholder", "Félicitations ! Commentaire optionnel...");
                                    checkSaveEnabled();
                                });

                                $("#rcrm-btn-save").on("click", function(e) {
                                    e.preventDefault();
                                    var reason = $("#rcrm-close-reason").val();
                                    var comment = $("#rcrm-close-comment").val();
                                    var endDate = $("#rcrm-won-date").val();
                                    var budget = $("#rcrm-won-budget").val();
                                    var objId = ' . (int)$object->id . ';
                                    var type = "' . dol_escape_js($object->element) . '";
                                    
                                    $(this).html("<i class=\'fas fa-spinner fa-spin\'></i>");
                                    
                                    $.ajax({
                                        url: "' . dol_buildpath('/reedcrm/ajax/close_record.php', 1) . '",
                                        method: "POST",
                                        data: {
                                            id: objId,
                                            type: type,
                                            status: selectedStatus,
                                            reason: reason,
                                            comment: comment,
                                            end_date: endDate,
                                            budget: budget,
                                            token: "' . newToken() . '"
                                        },
                                        dataType: "json",
                                        success: function(res) {
                                            if (res.success) {
                                                window.location.reload();
                                            } else {
                                                alert("Erreur: " + (res.error || "Inconnue"));
                                                $("#rcrm-btn-save").html("<i class=\'fas fa-save\'></i>");
                                            }
                                        },
                                        error: function(xhr) {
                                            alert("Erreur de connexion.");
                                            $("#rcrm-btn-save").html("<i class=\'fas fa-save\'></i>");
                                        }
                                    });
                                });
                            }
                        });
                    </script>';
                } else if ((int)$object->statut >= 2 || (isset($object->usage_opportunity) && $object->usage_opportunity == 0 && $object->opp_status > 0)) {
                    $sqlEvent  = "SELECT a.id, a.datep, a.fk_user_author as authorid, a.label FROM " . MAIN_DB_PREFIX . "actioncomm as a";
                    $sqlEvent .= " INNER JOIN " . MAIN_DB_PREFIX . "actioncomm_extrafields as ae ON a.id = ae.fk_object";
                    $sqlEvent .= " WHERE a.fk_project = " . ((int)$object->id) . " AND ae.reedcrm_status_object = 'project_closed'";
                    $sqlEvent .= " ORDER BY a.id DESC LIMIT 1";
                    
                    $resEvent = $db->query($sqlEvent);
                    
                    if ($resEvent && $db->num_rows($resEvent) > 0) {
                        $objEvent = $db->fetch_object($resEvent);
                        
                        // Load User and Avatar
                        require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
                        $author = new User($db);
                        $author->fetch($objEvent->authorid);
                        $avatarHtml = $author->getNomUrl(-1);
                        $avatarHtmlSafe = str_replace('`', '\\`', $avatarHtml);
                        
                        // Manual URL construction to keep it compact and add target="_blank"
                        $eventUrl = dol_buildpath('/comm/action/card.php', 1) . '?id=' . ((int)$objEvent->id);
                        $eventNomUrlSafe = '<a href="' . $eventUrl . '" target="_blank" style="color:#000; text-decoration:none;" title="Ouvrir l\'événement complet"><strong>' . ((int)$objEvent->id) . '</strong></a>';
                        
                        
                        // Action Date
                        $dateFormatted = dol_print_date($db->jdate($objEvent->datep), 'dayhour');
                        
                        // Truncate Label
                        $rawLabel = str_replace(["\r", "\n"], [" ", " "], $objEvent->label);
                        $truncatedLabel = dol_trunc($rawLabel, 60);
                        
                        // Status Emoji borders
                        $sqlStatus = "SELECT code FROM " . MAIN_DB_PREFIX . "c_lead_status WHERE rowid = " . ((int)$object->opp_status);
                        $resStatus = $db->query($sqlStatus);
                        $statusCode = '';
                        if ($resStatus && $db->num_rows($resStatus) > 0) {
                            $objSt = $db->fetch_object($resStatus);
                            $statusCode = $objSt->code;
                        }
                        
                        $isWon = ($statusCode === 'WON');
                        $lostBorder = ($statusCode === 'LOST') ? 'border:2px solid #dc3545;' : 'border:2px solid transparent; opacity:0.6;';
                        $wonBorder = $isWon ? 'border:2px solid #28a745;' : 'border:2px solid transparent; opacity:0.6;';
                        
                        $btnIcon = 'fa-undo';
                        $btnTitle = $isWon ? 'Annuler la signature et repasser en opportunité' : 'Annuler la clôture et repasser en opportunité';
                        
                        $btnTitleSafe = dol_escape_js($btnTitle);
                        $btnIconSafe  = dol_escape_js($btnIcon);
                        $objElementSafe = dol_escape_js($object->element);
                        $objIdSecure = (int)$object->id;
                        $closeAjaxUrl = dol_buildpath('/reedcrm/ajax/close_record.php', 1);
                        $imgLogo = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);
                        $newTokenStr = newToken();
                        $labelSafe = htmlspecialchars($rawLabel, ENT_QUOTES);
                        $labelTruncSafe = htmlspecialchars($truncatedLabel, ENT_QUOTES);
                        
                        $closureWidgetHtml = <<<EOT
                        <script>
                            $(document).ready(function() {
                                var \$statusRef = $(".statusref").first();
                                var \$fallback = $(".arearef, .titre").first();
                                if ((\$statusRef.length > 0 || \$fallback.length > 0) && !$("#reedcrm-closure-widget").length) {
                                    var widgetHtml = `
                                        <div id="reedcrm-closure-widget" style="background:#fff; border:1px solid #ced4da; border-radius:6px; padding:6px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <img src="{$imgLogo}" style="height:24px; width:auto;" alt="ReedCRM" />
                                                <i class="far fa-calendar-alt" style="color:#6c757d;"></i>
                                                <span style="font-size:13px; font-weight:normal; color:#000;">{$eventNomUrlSafe}</span>
                                                <span style="font-size:13px; color:#495057;">{$dateFormatted}</span>
                                                <div style="margin-left:4px; height:24px; display:inline-flex; align-items:center;">{$avatarHtmlSafe}</div>
                                                <div style="margin-left:8px; display:flex; gap:8px;">
                                                    <span style="{$lostBorder} border-radius:4px; padding:2px; font-size:20px; line-height:1; display:inline-block;" title="Perdu">😭</span>
                                                    <span style="{$wonBorder} border-radius:4px; padding:2px; font-size:20px; line-height:1; display:inline-block;" title="Gagné">🤩</span>
                                                </div>
                                            </div>
                                            <div style="display:flex; align-items:center; gap:8px; margin-top:6px;">
                                                <div style="flex-grow:1; border:1px solid #ced4da; background:#f8f9fa; border-radius:4px; font-size:12px; padding:4px 8px; color:#495057; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:300px;" title="{$labelSafe}">
                                                    {$labelTruncSafe}
                                                </div>
                                                <button type="button" id="rcrm-btn-reopen" title="{$btnTitleSafe}" style="margin-left:auto; background:#fff; border:2px solid #28a745; color:#28a745; border-radius:4px; padding:2px 6px; cursor:pointer; font-size:14px; transition:all 0.2s;"><i class="fas {$btnIconSafe}"></i></button>
                                            </div>
                                        </div>
                                    `;

                                    // In the flow under the status and the timeline, the banner grows to hold it
                                    (\$statusRef.length > 0 ? \$statusRef : \$fallback).append(widgetHtml);

                                    $("#rcrm-btn-reopen").on("click", function(e) {
                                        e.preventDefault();
                                        $(this).html("<i class='fas fa-spinner fa-spin'></i>");

                                        $.ajax({
                                            url: "{$closeAjaxUrl}",
                                            method: "POST",
                                            data: { action: "reopen", id: {$objIdSecure}, type: "{$objElementSafe}", token: "{$newTokenStr}" },
                                            dataType: "json",
                                            success: function(res) { if (res.success) window.location.reload(); else { alert("Erreur: " + res.error); $("#rcrm-btn-reopen").html("<i class='fas {$btnIconSafe}'></i>"); } },
                                            error: function() { alert("Erreur de connexion."); $("#rcrm-btn-reopen").html("<i class='fas {$btnIconSafe}'></i>"); }
                                        });
                                    });
                                }
                            });
                        </script>
EOT;
                    } else {
                        // Fallback: No actioncomm found for this project
                        $btnTitleSafe = dol_escape_js('Rouvrir le projet');
                        $btnIconSafe  = dol_escape_js('fa-undo');
                        $objElementSafe = dol_escape_js($object->element);
                        $objIdSecure = (int)$object->id;
                        $closeAjaxUrl = dol_buildpath('/reedcrm/ajax/close_record.php', 1);
                        $imgLogo = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);
                        $newTokenStr = newToken();
                        
                        $closureWidgetHtml = <<<EOT
                        <script>
                            $(document).ready(function() {
                                var \$statusRef = $(".statusref").first();
                                var \$fallback = $(".arearef, .titre").first();
                                if ((\$statusRef.length > 0 || \$fallback.length > 0) && !$("#reedcrm-closure-widget").length) {
                                    var widgetHtml = `
                                        <div id="reedcrm-closure-widget" style="background:#fff; border:1px solid #ced4da; border-radius:6px; padding:6px; box-shadow:0 4px 12px rgba(0,0,0,0.08);">
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <img src="{$imgLogo}" style="height:24px; width:auto;" alt="ReedCRM" />
                                                <i class="far fa-calendar-alt" style="color:#6c757d;"></i>
                                                <span style="font-size:13px; font-weight:bold; color:#000;">N/A</span>
                                                <span style="font-size:13px; color:#495057;">--/--/-- --:--</span>
                                            </div>
                                            <div style="display:flex; align-items:center; gap:8px; margin-top:6px;">
                                                <div style="flex-grow:1; border:1px solid #ced4da; background:#f8f9fa; border-radius:4px; font-size:12px; padding:4px 8px; color:#495057;">
                                                    Projet clôturé (aucun événement historique trouvé)
                                                </div>
                                                <button type="button" id="rcrm-btn-reopen" title="{$btnTitleSafe}" style="margin-left:auto; background:#fff; border:2px solid #28a745; color:#28a745; border-radius:4px; padding:2px 6px; cursor:pointer; font-size:14px; transition:all 0.2s;"><i class="fas {$btnIconSafe}"></i></button>
                                            </div>
                                        </div>
                                    `;
                                    // In the flow under the status and the timeline, the banner grows to hold it
                                    (\$statusRef.length > 0 ? \$statusRef : \$fallback).append(widgetHtml);
                                    
                                    $("#rcrm-btn-reopen").on("click", function(e) {
                                        e.preventDefault();
                                        $(this).html("<i class='fas fa-spinner fa-spin'></i>");
                                        $.ajax({
                                            url: "{$closeAjaxUrl}",
                                            method: "POST",
                                            data: { action: "reopen", id: {$objIdSecure}, type: "{$objElementSafe}", token: "{$newTokenStr}" },
                                            dataType: "json",
                                            success: function(res) { if (res.success) window.location.reload(); },
                                            error: function() { alert("Erreur de connexion."); $("#rcrm-btn-reopen").html("<i class='fas {$btnIconSafe}'></i>"); }
                                        });
                                    });
                                }
                            });
                        </script>
EOT;
                    }
                }

                $callListWidgetHtml = $this->renderCallListWidget('project', (int) $object->id);
                if (!empty($callListWidgetHtml)) {
                    $assetsHtml .= '<script>
                        (function() {
                            var clWidget = ' . json_encode($callListWidgetHtml) . ';
                            function mountClWidget() {
                                setTimeout(function() {
                                    if (document.querySelector(".reedcrm-add-to-call-list-wrapper")) return;
                                    var t = document.createElement("div");
                                    t.innerHTML = clWidget;
                                    var node = t.firstElementChild;
                                    var closureWidget = document.getElementById("reedcrm-closure-widget");
                                    if (closureWidget) {
                                        closureWidget.insertAdjacentElement("afterend", node);
                                    } else {
                                        var statsBlock = document.querySelector(".reedcrm-header-stats");
                                        if (statsBlock) {
                                            statsBlock.insertAdjacentElement("afterend", node);
                                        } else {
                                            var row = document.querySelector(".rcrm-co-org-row");
                                            var container = row || document.querySelector(".reedcrm-card-header-blocks") || document.querySelector("div.arearefonsamedir > div:first-child");
                                            if (!container) return;
                                            container.appendChild(node);
                                        }
                                    }
                                    if (window.reedcrm && window.reedcrm.call_list_widget) {
                                        window.reedcrm.call_list_widget.initSelect2();
                                    }
                                }, 300);
                            }
                            if (document.readyState === "loading") {
                                document.addEventListener("DOMContentLoaded", mountClWidget);
                            } else {
                                mountClWidget();
                            }
                        })();
                    </script>';
                }
                $this->resprints = $contactHtml . $jsMountDataHtml . $assetsHtml . $closureWidgetHtml;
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

        // "I just hung up" chip of the objects linked to Pocket, printed beside the title of the
        // banner. The banner parameters are handed over by reference, so the chip is appended to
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
        if (is_object($object) && !empty($object->id) && in_array($object->element, REEDCRM_LIFECYCLE_ELEMENTS)) {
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

        if (strpos($parameters['context'], 'call_list_card') !== false) {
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
     * @param  string $elementType  'project', 'propal', or 'facture'
     * @param  int    $elementId    ID of the element
     * @return string               HTML widget, or '' if no permission / no active lists
     */
    private function renderCallListWidget(string $elementType, int $elementId): string
    {
        global $user, $langs;

        if (!$user->hasRight('reedcrm', 'call_list', 'write')) {
            return '';
        }

        $langs->load('reedcrm@reedcrm');

        dol_include_once('/reedcrm/class/calllist.class.php');

        $callListObj = new CallList($this->db);
        $callLists   = $callListObj->fetchAll('ASC', CallList::SORT_FIELDS, 0, 0, [
            'customsql' => 'status IN (' . CallList::STATUS_DRAFT . ', ' . CallList::STATUS_ACTIVE . ')'
        ]);

        if (empty($callLists) || !is_array($callLists)) {
            return '';
        }

        $ajaxUrl = dol_buildpath('/reedcrm/ajax/add_to_call_list.php', 1);

        $defaultAjaxUrl = dol_buildpath('/reedcrm/ajax/add_to_default_call_list.php', 1);

        $logoPath = dol_buildpath('/reedcrm/img/object_reedcrm_color.png', 1);

        $html  = '<div class="reedcrm-add-to-call-list-wrapper"';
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
        $html .= '<i class="fas fa-phone" style="color:#64748b;"></i>';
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
        $html .= ' data-unlink-url="' . dol_escape_htmltag(dol_buildpath('/reedcrm/ajax/unlink_call_list_line.php', 1)) . '"';
        $html .= ' data-add-label="' . dol_escape_htmltag($langs->trans('AddToMyCallList')) . '"';
        $html .= ' data-remove-label="' . dol_escape_htmltag($langs->trans('RemoveFromMyCallList')) . '"';
        $html .= ' data-removed-label="' . dol_escape_htmltag($langs->trans('RemovedFromMyCallList')) . '"';
        $html .= ' data-remove-error="' . dol_escape_htmltag($langs->trans('ErrorCallListLineUnlink')) . '"';
        $html .= ' title="' . dol_escape_htmltag($langs->trans($defaultLineId > 0 ? 'RemoveFromMyCallList' : 'AddToMyCallList')) . '"></i>';
        $html .= '<select class="reedcrm-call-list-select">';
        $html .= '<option value="">' . dol_escape_htmltag($langs->trans('SelectCallList')) . '</option>';
        foreach ($callLists as $cl) {
            $html .= '<option value="' . (int) $cl->id . '">' . dol_escape_htmltag($cl->label) . '</option>';
        }
        $html .= '</select>';
        $html .= '<button type="button" class="reedcrm-call-list-add-btn" disabled><i class="fas fa-save"></i></button>';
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

        if (!is_object($object) || empty($object->fk_project)) {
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

    /**
     * Overloading the objectLineView_ProductSupplier function : hangs the intervention date trigger
     * under every service line of a proposal. It is the last hook of the description cell, and the
     * return value stays 0 so the native supplier block is still displayed.
     *
     * @param  array       $parameters Hook metadata (context, etc...)
     * @param  object      $object     Object the displayed line belongs to
     * @param  string|null $action     Current action
     * @return int                     0 on success
     */
    public function objectLineView_ProductSupplier(array $parameters, $object, ?string $action): int
    {
        global $db, $langs, $user;

        require_once __DIR__ . '/../lib/reedcrm_interventiondate.lib.php';

        if (!is_object($object) || $object->element !== 'propal' || !reedcrmInterventionIsEnabled()) {
            return 0;
        }
        if (!$user->hasRight('propal', 'lire') || empty($parameters['line'])) {
            return 0;
        }

        // A proposal older than the go-live date of the feature carries no intervention
        $minPropalDate = reedcrmInterventionMinPropalDate();
        $propalDate    = !empty($object->date) ? $object->date : ($object->datep ?? 0);
        if ($minPropalDate > 0 && !empty($propalDate) && $propalDate < $minPropalDate) {
            return 0;
        }

        require_once DOL_DOCUMENT_ROOT . '/product/class/product.class.php';

        $line = $parameters['line'];
        if ((int) $line->product_type !== Product::TYPE_SERVICE) {
            return 0;
        }
        if (!reedcrmInterventionProductHasTag((int) $line->fk_product)) {
            return 0;
        }

        require_once __DIR__ . '/interventiondate.class.php';

        $expected = InterventionDate::getExpectedCount((float) $line->qty);
        if ($expected <= 0) {
            return 0;
        }

        // Every line of the card asks for the same counters, they are read once for the whole proposal
        static $plannedByLine = [];
        if (!isset($plannedByLine[$object->id])) {
            $interventionDate               = new InterventionDate($db);
            $plannedByLine[$object->id]     = $interventionDate->countPlannedByElement('propal', (int) $object->id);
        }
        $planned = $plannedByLine[$object->id][(int) $line->id] ?? 0;

        $langs->load('reedcrm@reedcrm');

        $html  = '<div class="reedcrm-intervention-line">';
        $html .= '<div class="reedcrm-intervention-trigger' . ($planned >= $expected ? ' reedcrm-intervention-trigger-complete' : '') . '"';
        $html .= ' data-line-id="' . (int) $line->id . '" title="' . dol_escape_htmltag($langs->trans('InterventionDatePlanTooltip')) . '">';
        $html .= '<i class="fas fa-calendar-alt"></i>';
        $html .= '<span class="reedcrm-intervention-count">' . $planned . '/' . $expected . '</span>';
        $html .= '<span class="reedcrm-intervention-trigger-label">' . dol_escape_htmltag($langs->trans('InterventionDates')) . '</span>';
        $html .= '</div></div>';

        $this->resprints = $html;

        return 0;
    }
}
