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
 * Tests for who holds local/page:addpages.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/page/db/upgradelib.php');

/**
 * Tests for the definition of local/page:addpages and the step that withdraws it from course creators.
 *
 * Coverage is declared in the docblock because the code checker of Moodle 4.5 does not read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_page_upgrade_revoke_coursecreator_addpages
 * @covers     ::xmldb_local_page_upgrade
 */
final class addpages_capability_test extends \advanced_testcase {
    /**
     * The capability is a write with both risks, and only the manager archetype gets it.
     *
     * @return void
     */
    public function test_definition(): void {
        global $DB;

        $this->resetAfterTest();

        $info = get_capability_info('local/page:addpages');
        $this->assertSame('write', $info->captype);
        $this->assertSame(RISK_XSS | RISK_DATALOSS, (int) $info->riskbitmask);

        $this->assertSame(CAP_ALLOW, get_default_capabilities('manager')['local/page:addpages'] ?? null);
        $this->assertArrayNotHasKey('local/page:addpages', get_default_capabilities('coursecreator'));

        // A fresh install gives the course creator no row at all, and so no way to author pages.
        $system = \context_system::instance();
        $coursecreator = (int) $DB->get_field('role', 'id', ['shortname' => 'coursecreator'], MUST_EXIST);
        $this->assertNull($this->permission($coursecreator, 'local/page:addpages', $system->id));
        $user = $this->getDataGenerator()->create_user();
        role_assign($coursecreator, $user->id, $system->id);
        $this->assertFalse(has_capability('local/page:addpages', $system, $user));
        $this->assertTrue(has_capability('moodle/course:create', $system, $user), 'the role itself works');
    }

    /**
     * The site-wide allow of local/page:addpages that the course creator archetype used to get is
     * removed from every role of that archetype, and nothing else is.
     *
     * The controls are the rows a careless delete would take with it: the manager's own allow, the
     * course creator's override in a category, its other capabilities at the system context, and a
     * prevent written by the site rather than by the old archetype.
     *
     * @return void
     */
    public function test_the_course_creators_site_wide_addpages_is_revoked(): void {
        $this->resetAfterTest();

        [$system, $category, $roles] = $this->older_site();

        $this->assertSame(2, local_page_upgrade_revoke_coursecreator_addpages());
        $this->assert_revoked($system, $category, $roles);

        $this->assertSame(0, local_page_upgrade_revoke_coursecreator_addpages(), 'a second run removes nothing');
        $this->assertSame(CAP_ALLOW, $this->permission($roles['manager'], 'local/page:addpages', $system->id));
    }

    /**
     * The upgrade step from the version before the change runs the withdrawal and reaches its savepoint.
     *
     * @return void
     */
    public function test_the_upgrade_step(): void {
        global $CFG;

        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/page/db/upgrade.php');

        [$system, $category, $roles] = $this->older_site();
        set_config('version', 2026050805, 'local_page');

        $this->assertTrue(xmldb_local_page_upgrade(2026050805));

        $this->assert_revoked($system, $category, $roles);
        $this->assertSame('2026050806', get_config('local_page', 'version'));
    }

    /**
     * Sets up the roles of a site installed while the course creator archetype granted the capability.
     *
     * @return array The system context, a category context and the role ids by name
     */
    private function older_site(): array {
        global $DB;

        $system = \context_system::instance();
        $category = \context_coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $roles = [
            'coursecreator' => (int) $DB->get_field('role', 'id', ['shortname' => 'coursecreator'], MUST_EXIST),
            'manager' => (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST),
            'copy' => create_role('Course creator copy', 'coursecreatorcopy', '', 'coursecreator'),
            'prevented' => create_role('Course creator prevented', 'coursecreatorprevented', '', 'coursecreator'),
        ];

        assign_capability('local/page:addpages', CAP_ALLOW, $roles['coursecreator'], $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $roles['copy'], $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $roles['manager'], $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $roles['coursecreator'], $category->id, true);
        assign_capability('local/page:addpages', CAP_PREVENT, $roles['prevented'], $system->id, true);

        return [$system, $category, $roles];
    }

    /**
     * Asserts that only the course creators' site-wide allow is gone.
     *
     * @param \context $system The system context
     * @param \context $category The category context holding the course creator's override
     * @param array $roles Role ids by name, as older_site() returns them
     * @return void
     */
    private function assert_revoked(\context $system, \context $category, array $roles): void {
        $this->assertNull($this->permission($roles['coursecreator'], 'local/page:addpages', $system->id));
        $this->assertNull($this->permission($roles['copy'], 'local/page:addpages', $system->id));
        $this->assertSame(CAP_ALLOW, $this->permission($roles['manager'], 'local/page:addpages', $system->id));
        $this->assertSame(CAP_ALLOW, $this->permission($roles['coursecreator'], 'local/page:addpages', $category->id));
        $this->assertSame(CAP_ALLOW, $this->permission($roles['coursecreator'], 'moodle/course:create', $system->id));
        $this->assertSame(CAP_PREVENT, $this->permission($roles['prevented'], 'local/page:addpages', $system->id));

        $user = $this->getDataGenerator()->create_user();
        role_assign($roles['coursecreator'], $user->id, $system->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_capability('local/page:addpages', $system, $user));
    }

    /**
     * The permission a role has for a capability in a context, or null when it has none.
     *
     * @param int $roleid Role id
     * @param string $capability Capability name
     * @param int $contextid Context id
     * @return int|null CAP_ALLOW, CAP_PREVENT or CAP_PROHIBIT, or null
     */
    private function permission(int $roleid, string $capability, int $contextid): ?int {
        global $DB;

        $permission = $DB->get_field(
            'role_capabilities',
            'permission',
            ['roleid' => $roleid, 'capability' => $capability, 'contextid' => $contextid]
        );
        return $permission === false ? null : (int) $permission;
    }
}
