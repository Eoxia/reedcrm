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
 * \file    lib/reedcrm_quicknote.lib.php
 * \ingroup reedcrm
 * \brief   Quick note of the cards (#638): the Notes tab of a card opens a panel that shows the public and
 *          private notes of the object and adds a line to them, without leaving the card. The line is
 *          dated and signed the way Dolibarr does it with MAIN_AUTO_TIMESTAMP_IN_PUBLIC_NOTES, so that both
 *          kinds of entries read the same.
 */

/**
 * Objects the quick note is offered on, by element: their Notes tab, the access check and the right of that
 * tab (see their note.php), and whether their PDF prints the public note.
 *
 * The objects of the module have no restrictedArea() feature: their Notes tab is a tab of their card (noteparam),
 * read with the right 'read', their files given from the module directory, their notes always in the rich editor.
 *
 * @return array<string, array{class: string, file: string, feature: string, tableandshare: string, write: string[], noteurl: string, pdf: int, read?: string[], noteparam?: string, module?: int}>
 */
function reedcrm_quicknote_elements(): array
{
    return [
        'societe' => [
            'class'         => 'Societe',
            'file'          => '/societe/class/societe.class.php',
            'feature'       => 'societe',
            'tableandshare' => '&societe',
            'write'         => ['societe', 'creer'],
            'noteurl'       => '/societe/note.php',
            'pdf'           => 0,
        ],
        'contact' => [
            'class'         => 'Contact',
            'file'          => '/contact/class/contact.class.php',
            'feature'       => 'contact',
            'tableandshare' => 'socpeople&societe',
            'write'         => ['societe', 'creer'],
            'noteurl'       => '/contact/note.php',
            'pdf'           => 0,
        ],
        'project' => [
            'class'         => 'Project',
            'file'          => '/projet/class/project.class.php',
            'feature'       => 'projet',
            'tableandshare' => 'projet&project',
            'write'         => ['projet', 'creer'],
            'noteurl'       => '/projet/note.php',
            'pdf'           => 0,
        ],
        'propal' => [
            'class'         => 'Propal',
            'file'          => '/comm/propal/class/propal.class.php',
            'feature'       => 'propal',
            'tableandshare' => 'propal',
            'write'         => ['propal', 'creer'],
            'noteurl'       => '/comm/propal/note.php',
            'pdf'           => 1,
        ],
        'commande' => [
            'class'         => 'Commande',
            'file'          => '/commande/class/commande.class.php',
            'feature'       => 'commande',
            'tableandshare' => '',
            'write'         => ['commande', 'creer'],
            'noteurl'       => '/commande/note.php',
            'pdf'           => 1,
        ],
        'facture' => [
            'class'         => 'Facture',
            'file'          => '/compta/facture/class/facture.class.php',
            'feature'       => 'facture',
            'tableandshare' => '',
            'write'         => ['facture', 'creer'],
            'noteurl'       => '/compta/facture/note.php',
            'pdf'           => 1,
        ],
        'contrat' => [
            'class'         => 'Contrat',
            'file'          => '/contrat/class/contrat.class.php',
            'feature'       => 'contrat',
            'tableandshare' => '',
            'write'         => ['contrat', 'creer'],
            'noteurl'       => '/contrat/note.php',
            'pdf'           => 1,
        ],
        'fichinter' => [
            'class'         => 'Fichinter',
            'file'          => '/fichinter/class/fichinter.class.php',
            'feature'       => 'ficheinter',
            'tableandshare' => 'fichinter',
            'write'         => ['ficheinter', 'creer'],
            'noteurl'       => '/fichinter/note.php',
            'pdf'           => 1,
        ],
        'ticket' => [
            'class'         => 'Ticket',
            'file'          => '/ticket/class/ticket.class.php',
            'feature'       => 'ticket',
            'tableandshare' => 'ticket',
            'write'         => ['ticket', 'write'],
            'noteurl'       => '/ticket/note.php',
            'pdf'           => 0,
        ],
        // Read and write rights of view/call_list_card.php, whose Notes tab is its show=notes view
        'call_list' => [
            'class'         => 'CallList',
            'file'          => '/reedcrm/class/calllist.class.php',
            'feature'       => '',
            'tableandshare' => '',
            'read'          => ['reedcrm', 'call_list', 'read'],
            'write'         => ['reedcrm', 'call_list', 'write'],
            'noteurl'       => '/reedcrm/view/call_list_card.php',
            'noteparam'     => '&show=notes',
            'module'        => 1,
            'pdf'           => 0,
        ],
    ];
}

/**
 * URL of the Notes tab of an object the quick note is offered on.
 *
 * @param  string $element Element of the object, listed by reedcrm_quicknote_elements()
 * @param  int    $id      Id of the object
 * @return string          URL, relative to the root of the web server
 */
function reedcrm_quicknote_note_url(string $element, int $id): string
{
    $definition = reedcrm_quicknote_elements()[$element];
    $url        = empty($definition['module']) ? DOL_URL_ROOT . $definition['noteurl'] : dol_buildpath($definition['noteurl'], 1);

    return $url . '?id=' . $id . ($definition['noteparam'] ?? '');
}

/**
 * Load an object the quick note is offered on, once the user may read it.
 *
 * @param  string $element Element of the object (societe, project, propal...)
 * @param  int    $id      Id of the object
 * @return CommonObject|null Object, null when unknown, not found or not readable by the user
 */
function reedcrm_quicknote_fetch_object(string $element, int $id): ?CommonObject
{
    global $db, $user;

    $elements = reedcrm_quicknote_elements();
    if ($id <= 0 || !isset($elements[$element])) {
        return null;
    }

    $definition = $elements[$element];
    if (!empty($definition['module'])) {
        if (!$user->hasRight(...$definition['read'])) {
            return null;
        }
        require_once dol_buildpath($definition['file'], 0);
    } else {
        require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
        if (!restrictedArea($user, $definition['feature'], $id, $definition['tableandshare'], '', 'fk_soc', 'rowid', 0, 1)) {
            return null;
        }
        require_once DOL_DOCUMENT_ROOT . $definition['file'];
    }
    $object = new $definition['class']($db);
    if ($object->fetch($id) <= 0) {
        return null;
    }

    return $object;
}

/**
 * Whether the user may add to the notes of the object: the right of its Notes tab.
 *
 * @param  User         $user   User
 * @param  CommonObject $object Object
 * @return bool
 */
function reedcrm_quicknote_can_write(User $user, CommonObject $object): bool
{
    $elements = reedcrm_quicknote_elements();
    if (!isset($elements[$object->element])) {
        return false;
    }

    return $user->hasRight(...$elements[$object->element]['write']) > 0;
}

/**
 * Kinds of note the user sees on the object: the private one stays hidden to external users, as on the Notes tab.
 *
 * @param  User $user User
 * @return string[]   public, and private for an internal user
 */
function reedcrm_quicknote_kinds(User $user): array
{
    return empty($user->socid) ? ['public', 'private'] : ['public'];
}

/**
 * Whether the note of the object is edited as HTML on its Notes tab: then the entry goes in as HTML too.
 *
 * @param  string $kind    public or private
 * @param  string $current Current content of the note
 * @param  string $element Element of the object: the Notes tab of the objects of the module always takes the rich editor
 * @return bool
 */
function reedcrm_quicknote_is_html(string $kind, string $current, string $element = ''): bool
{
    if (dol_textishtml($current)) {
        return true;
    }
    if (!empty(reedcrm_quicknote_elements()[$element]['module'])) {
        return isModEnabled('fckeditor');
    }

    return isModEnabled('fckeditor') && getDolGlobalString($kind === 'private' ? 'FCKEDITOR_ENABLE_NOTE_PRIVATE' : 'FCKEDITOR_ENABLE_NOTE_PUBLIC');
}

/**
 * Add an entry at the end of a note of the object, under a "-- date name --" line, as the Notes tab
 * does with MAIN_AUTO_TIMESTAMP_IN_PUBLIC_NOTES. The text is taken as plain text, never as HTML.
 *
 * @param  CommonObject $object Object, fetched
 * @param  string       $kind   public or private
 * @param  string       $text   Text typed by the user
 * @param  User         $user   Author of the entry
 * @return int                  >0 if OK, <0 if KO
 */
function reedcrm_quicknote_append(CommonObject $object, string $kind, string $text, User $user): int
{
    global $langs;

    $field   = 'note_' . $kind;
    $current = (string) $object->$field;
    // Hour of the user, as the agenda shows it: the Notes tab stamps with the server one, an hour off on a
    // server kept in UTC
    $stamp   = '-- ' . dol_print_date(dol_now(), 'dayhour', 'tzuserrel') . ' ' . $user->getFullName($langs) . ' --';

    if (reedcrm_quicknote_is_html($kind, $current, $object->element)) {
        $entry = dol_escape_htmltag($stamp) . "<br>\n" . dol_nl2br(dol_escape_htmltag($text, 0, 1));
        // A note typed before the editor was switched on is plain text: dol_concatdesc() converts it
        $note  = dol_concatdesc($current, $entry);
    } else {
        $note = ($current !== '' ? rtrim($current) . "\n" : '') . $stamp . "\n" . $text;
    }

    // Label of the agenda event raised by the update (XXX_MODIFY): left to Dolibarr, a proposal is said "back to draft",
    // wrong for a signed proposal that only got a line in its note. Never the text itself: a private note stays off the agenda.
    $name  = $object->element === 'contact' ? $object->getFullName($langs) : (string) $object->ref;
    $label = $langs->transnoentities($kind === 'private' ? 'QuickNoteEventPrivate' : 'QuickNoteEventPublic', $name);
    $object->context['actionmsg2'] = $label;
    $object->actionmsg2            = $label;
    $object->actionmsg             = $label;

    // update_note() writes the note before it runs the XXX_MODIFY trigger, outside any transaction: a module that
    // refuses the change there (an invoice already transmitted...) would leave the line written anyway, once per try
    $object->db->begin();
    $result = $object->update_note($note, '_' . $kind);
    if ($result > 0) {
        $object->db->commit();
        $object->$field = $note;
    } else {
        $object->db->rollback();
        // update_note() already put the new content in the object
        $object->$field = $current;
    }

    return $result;
}

/**
 * Text of a note, one line of the note per line of text.
 *
 * @param  string $note Content of the note, HTML or not
 * @return string       Plain text
 */
function reedcrm_quicknote_text(string $note): string
{
    $text = dol_string_nohtmltag(str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $note), 0);

    return html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Note printed in the panel: the same safe HTML as the Notes tab, the "-- date name --" lines turned into
 * the small heading of their entry.
 *
 * @param  string $note Content of the note
 * @return string       HTML output, empty for an empty note
 */
function reedcrm_quicknote_render(string $note): string
{
    if (trim(reedcrm_quicknote_text($note)) === '') {
        return '';
    }

    $html = dolPrintHTML($note);

    // Only the lines starting with a date: a "--" typed in the text stays as it is
    return preg_replace('/--\s+(\d[^<\n]{4,120}?)\s+--/u', '<span class="reedcrm-quick-note-stamp">$1</span>', $html);
}

/**
 * Number of entries of a note: the text under each "-- date name --" line, plus what was written before
 * the first one.
 *
 * @param  string $note Content of the note
 * @return int
 */
function reedcrm_quicknote_count(string $note): int
{
    $parts = preg_split('/^\s*--\s+\d.*--\s*$/mu', reedcrm_quicknote_text($note));

    return count(array_filter($parts, function ($part) {
        return trim($part) !== '';
    }));
}

/**
 * Number the Notes tab shows in its badge: one per note filled in, as the head functions of Dolibarr count it.
 *
 * @param  CommonObject $object Object
 * @param  User         $user   User, external ones not counting the private note they do not see
 * @return int
 */
function reedcrm_quicknote_tab_count(CommonObject $object, User $user): int
{
    $count = 0;
    foreach (reedcrm_quicknote_kinds($user) as $kind) {
        $field = 'note_' . $kind;
        if (!empty($object->$field)) {
            $count++;
        }
    }

    return $count;
}

/**
 * Data of one note in the panel, for the template and the answer of the AJAX call.
 *
 * @param  CommonObject $object Object
 * @param  string       $kind   public or private
 * @return array{kind: string, html: string, count: int}
 */
function reedcrm_quicknote_state(CommonObject $object, string $kind): array
{
    $field = 'note_' . $kind;
    $note  = (string) $object->$field;

    return [
        'kind'  => $kind,
        'html'  => reedcrm_quicknote_render($note),
        'count' => reedcrm_quicknote_count($note),
    ];
}
