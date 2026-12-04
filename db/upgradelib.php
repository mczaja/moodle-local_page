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
 * Helpers for the upgrade steps of local_page.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Withdraws the site-wide local/page:addpages the course creator archetype used to grant.
 *
 * Until 2026050806 db/access.php gave that archetype CAP_ALLOW, and an archetype reaches new
 * installs only, so every role of that archetype on an older site still holds the right to put
 * arbitrary markup in front of every visitor. Only that row goes: the allow at the system context
 * of a role whose archetype is coursecreator. A prevent or prohibit the site wrote, an override in
 * another context and the role's other capabilities stay, as does every other role's. A second run
 * finds nothing to remove.
 *
 * @return int Number of roles whose allow was removed
 */
function local_page_upgrade_revoke_coursecreator_addpages(): int {
    global $DB;

    $systemid = (int) \context_system::instance()->id;
    $roleids = $DB->get_fieldset_select('role', 'id', 'archetype = ?', ['coursecreator']);

    $removed = 0;
    foreach ($roleids as $roleid) {
        $allowed = $DB->record_exists('role_capabilities', [
            'roleid' => (int) $roleid,
            'contextid' => $systemid,
            'capability' => 'local/page:addpages',
            'permission' => CAP_ALLOW,
        ]);
        if (!$allowed) {
            continue;
        }
        unassign_capability('local/page:addpages', (int) $roleid, $systemid);
        $removed++;
    }

    return $removed;
}
