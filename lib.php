<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Local pages plugin - Core library functions
 *
 * This file contains the core functions used by the local_page plugin
 * for handling file serving, navigation menu building, and metadata generation.
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalNotNeeded -- function-only lib, no class definitions
defined('MOODLE_INTERNAL') || die();

/**
 * Whether theme_xy Simple Content Builder (overlay, snippets incl. hero) can be wired on local page edit.
 *
 * Requires theme_xy installed and all builder assets present, and the {@see moodle_page} theme to actually be xy
 * (default / user theme chain resolved for this page). If xy is installed but another theme such as a child theme
 * is active, returns false — the overlay is omitted.
 *
 * @return bool
 */
function local_page_xy_simple_content_builder_is_available(): bool {
    global $PAGE;

    if (($PAGE->theme->name ?? '') !== 'xy') {
        return false;
    }

    $dir = core_component::get_component_directory('theme_xy');
    if (!$dir) {
        return false;
    }
    if (!is_readable($dir . '/lib.php')) {
        return false;
    }
    return is_readable($dir . '/templates/contentbuilder/builder.mustache');
}

/**
 * Checks the caller may edit pages and loads the page a write is about.
 *
 * The page id of the edit form travels in a hidden field, so the write path cannot take it on trust.
 * For a positive id the row is read with deleted = 0, and a missing or deleted row raises pagenotfound:
 * a page deleted after the form was rendered is not written to, and an id that names no page does not
 * reach the save (nor the Open Graph image, which is stored under the page id). For an id of 0 or less,
 * a new page, there is no row to read and only the capability is checked.
 *
 * @param int $pageid Page id as posted, or 0 for a new page
 * @return stdClass|null The stored row, or null for a new page
 * @throws required_capability_exception When the caller may not edit pages
 * @throws moodle_exception When the id names no page, or a deleted one
 */
function local_page_require_editable_page(int $pageid): ?stdClass {
    global $DB;

    require_capability('local/page:addpages', context_system::instance());

    if ($pageid <= 0) {
        return null;
    }

    $page = $DB->get_record('local_page', ['id' => $pageid, 'deleted' => 0]);
    if (!$page) {
        throw new moodle_exception('pagenotfound', 'local_page');
    }

    return $page;
}

/**
 * Shared options for the Open Graph image file manager (form definition, set_data, save).
 * SVG is excluded because ogimage URLs are anonymous-readable and image/svg+xml can execute script.
 *
 * @return array
 */
function local_page_ogimage_filemanager_options(): array {
    return [
        'subdirs' => 0,
        'maxbytes' => 204800,
        'maxfiles' => 1,
        'accepted_types' => ['jpg', 'jpeg', 'png', 'webp'],
    ];
}

/**
 * Whether a stored file is an Open Graph image this plugin advertises and serves.
 *
 * The file manager applies accepted_types to the file name only, and the file store types a file by its
 * extension, so an SVG (markup, able to carry a script) or any other file saved as cover.png was stored,
 * typed image/png and served inline. Both checks below are needed: the name must carry one of the
 * accepted extensions, which keeps out a genuine SVG (a web image to core), and
 * stored_file::is_valid_image() must pass, which requires the type read from the content to be the type
 * the name gives.
 *
 * @param stored_file $file The file, in the ogimage area or in a user's draft area
 * @return bool
 */
function local_page_ogimage_is_image(stored_file $file): bool {
    if ($file->is_directory()) {
        return false;
    }

    $types = new \core_form\filetypes_util();
    $accepted = $types->normalize_file_types(local_page_ogimage_filemanager_options()['accepted_types']);
    if (!$types->is_allowed_file_type($file->get_filename(), $accepted)) {
        return false;
    }

    return $file->is_valid_image();
}

/**
 * Whether a timestamp falls inside a page's publish window.
 *
 * A bound of 0 (or a missing one) means no bound. local_page_user_can_view_page() and
 * local_page_ogimage_is_servable() both read the window through this function, so a page and its
 * Open Graph image cannot disagree about when the page is published.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
 * @param int $now Unix timestamp to test the window against
 * @return bool
 */
function local_page_publish_window_is_open(object $page, int $now): bool {
    $start = (int) ($page->pagedate ?? 0);
    $end = (int) ($page->enddate ?? 0);

    if ($start > 0 && $start > $now) {
        return false;
    }
    if ($end > 0 && $end < $now) {
        return false;
    }

    return true;
}

/**
 * Whether a page is in a state in which its Open Graph image may be served.
 *
 * True only for a saved page that is not deleted, has status 'live' and is inside its publish window.
 *
 * This is the state half of the gate and reads no capability: the file route also asks
 * local_page_user_can_view_page(), so the image goes only to somebody who may read its page. A page that
 * anonymous visitors may read keeps its link preview, since a preview service fetches the image as one.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
 * @return bool
 */
function local_page_ogimage_is_servable(object $page): bool {
    if ((int) ($page->id ?? 0) <= 0) {
        return false;
    }
    if ((int) ($page->deleted ?? 0) !== 0) {
        return false;
    }
    if (($page->status ?? '') !== 'live') {
        return false;
    }

    return local_page_publish_window_is_open($page, time());
}

/**
 * Whether the current user may view a local page under the same rules as the public renderer.
 *
 * Mirrors local_page_renderer::showpage() access checks (status, dates, onlyloggedin, accesslevel,
 * site configuration capability override). Pages without a positive database id or with soft-delete
 * set are never viewable.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage} with the same fields
 * @return bool
 */
function local_page_user_can_view_page(object $page): bool {
    global $CFG;

    require_once($CFG->libdir . '/accesslib.php');

    $context = context_system::instance();

    // Not a persisted row (e.g. missing id lookup) — never treat as publicly viewable.
    if (empty((int) ($page->id ?? 0))) {
        return false;
    }

    // Soft-deleted rows must not be viewable on the front (including via pluginfile checks).
    if ((int) ($page->deleted ?? 0) !== 0) {
        return false;
    }

    if (has_capability('moodle/site:config', $context)) {
        return true;
    }

    $canaccess = true;
    if (!empty($page->accesslevel)) {
        $canaccess = local_page_access_level_allows((string) $page->accesslevel, $context);
    }

    $permissions = true;
    if ((int) $page->onlyloggedin === 1) {
        $permissions = isloggedin() && !isguestuser();
    }

    // Same people who can edit custom pages may preview draft/archived/scheduled content
    // (status and publish window still apply to everyone else).
    if (has_capability('local/page:addpages', $context)) {
        return $canaccess && $permissions;
    }

    $istimevalid = local_page_publish_window_is_open($page, time()) && $page->status === 'live' && $permissions;

    return $canaccess && $istimevalid;
}

/**
 * Whether $hay contains $needle as a whole reference (not as a strict prefix of a longer filename/path).
 *
 * The match must end at end-of-string or before a URL/HTML boundary character (?, #, quotes, whitespace,
 * `<`, `)`, `]`, `&`, or the NUL used to join page fields in the search buffer).
 *
 * @param string $hay Content to search
 * @param string $needle Path fragment to find (non-empty)
 * @return bool
 */
function local_page_haystack_contains_pluginfile_needle(string $hay, string $needle): bool {
    if ($needle === '') {
        return false;
    }
    $len = strlen($needle);
    $offset = 0;
    while (($pos = strpos($hay, $needle, $offset)) !== false) {
        $next = substr($hay, $pos + $len, 1);
        if ($next === '' || strpos("\0?#\"' \t\r\n<)&]&", $next) !== false) {
            return true;
        }
        $offset = $pos + 1;
    }
    return false;
}

/**
 * Returns local_page rows whose HTML references a stored file in the pagecontent filearea (itemid 0).
 *
 * Candidate rows are still found with SQL LIKE on the filename; references are then confirmed with
 * anchored matching so one filename cannot satisfy a request for a strict prefix of another.
 *
 * @param int $contextid System context id
 * @param string $filepath File path with leading/trailing slashes (e.g. /sub/)
 * @param string $filename File name
 * @return stdClass[] List of page records (values only)
 */
function local_page_pages_referencing_pagecontent_file(int $contextid, string $filepath, string $filename): array {
    global $DB;

    $rel = trim($filepath, '/');
    $suffix = $rel === '' ? $filename : $rel . '/' . $filename;
    $parts = array_filter(explode('/', $suffix), static function (string $part): bool {
        return $part !== '';
    });
    $encodedparts = array_map('rawurlencode', array_values($parts));
    $encodedsuffix = implode('/', $encodedparts);

    $needles = [
        '@@PLUGINFILE@@/' . $suffix,
        '@@PLUGINFILE@@/' . $encodedsuffix,
        '/pluginfile.php/' . $contextid . '/local_page/pagecontent/0/' . $suffix,
        '/pluginfile.php/' . $contextid . '/local_page/pagecontent/0/' . $encodedsuffix,
        'pluginfile.php/' . $contextid . '/local_page/pagecontent/0/' . $suffix,
        'pluginfile.php/' . $contextid . '/local_page/pagecontent/0/' . $encodedsuffix,
        $contextid . '/local_page/pagecontent/0/' . $suffix,
        $contextid . '/local_page/pagecontent/0/' . $encodedsuffix,
        '/local_page/pagecontent/0/' . $suffix,
        '/local_page/pagecontent/0/' . $encodedsuffix,
        'local_page/pagecontent/0/' . $suffix,
        'local_page/pagecontent/0/' . $encodedsuffix,
    ];
    $encsuffix = rawurlencode($suffix);
    if ($encsuffix !== '') {
        $needles[] = 'local_page%2Fpagecontent%2F0%2F' . $encsuffix;
    }

    $fnesc = $DB->sql_like_escape($filename);
    $encodedfilename = rawurlencode($filename);
    $likesql = [
        $DB->sql_like('pagecontent', ':pc', false),
        $DB->sql_like('contenthtml', ':ch', false),
    ];
    $params = [
        'pc' => '%' . $fnesc . '%',
        'ch' => '%' . $fnesc . '%',
    ];
    if ($encodedfilename !== $filename) {
        $fnencesc = $DB->sql_like_escape($encodedfilename);
        $likesql[] = $DB->sql_like('pagecontent', ':pce', false);
        $likesql[] = $DB->sql_like('contenthtml', ':che', false);
        $params['pce'] = '%' . $fnencesc . '%';
        $params['che'] = '%' . $fnencesc . '%';
    }
    $sql = "SELECT * FROM {local_page} WHERE deleted = 0 AND (" . implode(' OR ', $likesql) . ")";

    $candidates = $DB->get_recordset_sql($sql, $params);
    $matches = [];
    foreach ($candidates as $page) {
        $hay = ($page->pagecontent ?? '') . "\0" . ($page->contenthtml ?? '');
        foreach ($needles as $needle) {
            if (local_page_haystack_contains_pluginfile_needle($hay, $needle)) {
                $matches[$page->id] = $page;
                break;
            }
        }
    }
    $candidates->close();

    return array_values($matches);
}

/**
 * Whether the current user may fetch a pagecontent area file via pluginfile.php.
 *
 * @param int $contextid System context id
 * @param string $filepath Stored file path (with slashes)
 * @param string $filename File name
 * @return bool
 */
function local_page_user_can_serve_pagecontent_file(int $contextid, string $filepath, string $filename): bool {
    $pages = local_page_pages_referencing_pagecontent_file($contextid, $filepath, $filename);
    if ($pages === []) {
        return false;
    }
    foreach ($pages as $page) {
        if (local_page_user_can_view_page($page)) {
            return true;
        }
    }
    return false;
}

/**
 * Retrieves and serves saved files associated with a specific page.
 *
 * This function handles file requests for different file areas, such as
 * page content, Open Graph images. It checks the requested file area
 * and retrieves the corresponding file from the file storage.
 *
 * @param stdClass $course Course object, representing the course context.
 * @param stdClass $birecordorcm Course module object, used for module-specific operations.
 * @param stdClass $context Context object, providing context for file access.
 * @param string $filearea String indicating the area of the file (e.g., 'pagecontent' or 'ogimage').
 * @param array $args Array of arguments used to locate the file within the specified file area.
 * @param bool $forcedownload Flag indicating whether to force the file download.
 * @param array $options Additional options for file serving, such as caching settings.
 * @return bool false if the file not found, just send the file otherwise and do not return anything
 */
function local_page_pluginfile($course, $birecordorcm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    // Check the contextlevel is as expected for local plugins.
    if ($context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }

    // Make sure the filearea is one of those used by the plugin.
    if ($filearea !== 'pagecontent' && $filearea !== 'ogimage') {
        return false;
    }

    // Get the file storage instance.
    $fs = get_file_storage();

    // Extract the filename from the arguments.
    $filename = array_pop($args);

    // Handle different file areas.
    $file = false;

    if ($filearea === 'pagecontent') {
        $itemid = (int) array_shift($args);

        // Construct the file path from the remaining arguments.
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

        // Attempt to retrieve the file from the pagecontent area.
        $file = $fs->get_file($context->id, 'local_page', 'pagecontent', $itemid, $filepath, $filename);

        if ($file && !$file->is_directory()) {
            if (!local_page_user_can_serve_pagecontent_file((int) $context->id, $filepath, $filename)) {
                return false;
            }
        }

        // Special handling for H5P files - integrate with Moodle's H5P system
        // This allows H5P content uploaded to pages to be properly displayed
        // through Moodle's core H5P embed functionality.
        if ($file && !$file->is_directory() && pathinfo($filename, PATHINFO_EXTENSION) === 'h5p') {
            // Close the session to prevent locking issues.
            \core\session\manager::write_close();

            // Redirect to Moodle's H5P embed system.
            $embedurl = new moodle_url('/h5p/embed.php', [
                'url' => moodle_url::make_pluginfile_url(
                    $context->id,
                    'local_page',
                    'pagecontent',
                    0,
                    $filepath,
                    $filename
                )->out(false),
            ]);

            redirect($embedurl);
            return true;
        }
    } else if ($filearea === 'ogimage') {
        // For ogimage, we expect the itemid to be in the args.
        $itemid = array_shift($args); // Get the item ID for the Open Graph image.

        // A page id is digits only: the cast below would read "12abc" as page 12.
        if (!ctype_digit((string) $itemid)) {
            return false;
        }
        $itemid = (int) $itemid;

        // The item id is the page id: serve the image only while that page is published, and only to
        // somebody who may read the page, since the address is made of a page number and a file name.
        $ogimagepage = $DB->get_record('local_page', ['id' => $itemid]);
        if (!$ogimagepage || !local_page_ogimage_is_servable($ogimagepage)) {
            return false;
        }
        if (!local_page_user_can_view_page($ogimagepage)) {
            return false;
        }

        // Construct the file path (ogimages are typically stored in root path).
        $filepath = '/';

        // Retrieve the Open Graph image file from storage.
        $file = $fs->get_file($context->id, 'local_page', 'ogimage', $itemid, $filepath, $filename);

        // Serve only a picture of the type its name says, however the file reached the area.
        if ($file && !local_page_ogimage_is_image($file)) {
            return false;
        }
    }

    // Check if file was found and is not a directory.
    if (!$file || $file->is_directory()) {
        return false;
    }

    // Close the session to prevent locking issues.
    \core\session\manager::write_close();

    // Serve the requested file to the user.
    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * The entries of a page's access level, in the order they were written.
 *
 * The access level is a comma-separated list of capability names, each optionally prefixed with "!".
 * An entry that is empty once trimmed (a trailing comma) is left out. A bare "!" is kept, with an
 * empty capability, so that the edit form can refuse it.
 *
 * @param string $accesslevel The access level, as stored or as typed
 * @return array One array per entry, with keys 'entry' (as written, trimmed), 'capability' and 'negated'
 */
function local_page_access_level_entries(string $accesslevel): array {
    $entries = [];
    foreach (explode(',', $accesslevel) as $entry) {
        $entry = trim($entry);
        if ($entry === '') {
            continue;
        }
        $negated = substr($entry, 0, 1) === '!';
        $entries[] = [
            'entry' => $entry,
            'capability' => trim($negated ? substr($entry, 1) : $entry),
            'negated' => $negated,
        ];
    }
    return $entries;
}

/**
 * Whether the current user satisfies a page's access level.
 *
 * The positive entries are alternatives: when the list names at least one, the user must hold one
 * of them. The negated entries are exclusions: holding any one of them refuses the user, whatever
 * positive entry they also hold. Order carries no meaning. A list of negations alone admits
 * everybody who holds none of them, anonymous visitors included; the edit form refuses to store
 * one ({@see local_page_access_level_error()}), and this reads the rows stored before it did. An
 * entry with no capability name is skipped, so it never reaches has_capability(), which would answer
 * it with a debugging notice and a refusal.
 *
 * @param string $accesslevel The stored access level
 * @param \core\context $context The context the capabilities are read at
 * @return bool
 */
function local_page_access_level_allows(string $accesslevel, \core\context $context): bool {
    $positives = 0;
    $holdspositive = false;

    foreach (local_page_access_level_entries($accesslevel) as $entry) {
        if ($entry['capability'] === '') {
            continue;
        }
        if ($entry['negated']) {
            if (has_capability($entry['capability'], $context)) {
                return false;
            }
            continue;
        }
        $positives++;
        if (!$holdspositive && has_capability($entry['capability'], $context)) {
            $holdspositive = true;
        }
    }

    return $positives === 0 || $holdspositive;
}

/**
 * Why an access level cannot be stored, or null when it can.
 *
 * Refused: an entry naming a capability the site does not define (has_capability() answers false
 * for it, so a misspelt entry locks every reader out and a misspelt negation lets every reader in),
 * and a list with no positive entry ({@see local_page_access_level_allows()} would admit everybody
 * who holds none of the negated capabilities).
 *
 * @param string $accesslevel The access level as typed in the edit form
 * @return string|null The error message, the offending entry escaped in it
 */
function local_page_access_level_error(string $accesslevel): ?string {
    $entries = local_page_access_level_entries($accesslevel);
    $positives = 0;

    foreach ($entries as $entry) {
        // A bare "!" asks about the empty name, which no capability has.
        if (get_capability_info($entry['capability']) === null) {
            return get_string('accesslevel_unknowncapability', 'local_page', s($entry['entry']));
        }
        if (!$entry['negated']) {
            $positives++;
        }
    }

    if ($entries && $positives === 0) {
        return get_string('accesslevel_negationonly', 'local_page');
    }
    return null;
}
