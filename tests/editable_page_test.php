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
 * Tests for the write-path check of the page editor.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/page/lib.php');

/**
 * Tests for local_page_require_editable_page().
 *
 * Coverage is declared in the docblock because the code checker of Moodle 4.5 does not read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_page_require_editable_page
 */
final class editable_page_test extends \advanced_testcase {
    /**
     * The plugin's data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * A new user holding one capability at the system context.
     *
     * @param string $capability Capability name
     * @return \stdClass The user
     */
    private function user_holding(string $capability): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability($capability, CAP_ALLOW, $roleid, \context_system::instance()->id);
        role_assign($roleid, $user->id, \context_system::instance()->id);
        accesslib_clear_all_caches_for_unit_testing();

        return $user;
    }

    /**
     * The write-path check hands back the stored row, and null for a new page.
     *
     * @return void
     */
    public function test_require_editable_page_returns_the_stored_row(): void {
        $this->resetAfterTest();
        $this->setUser($this->user_holding('local/page:addpages'));

        $page = $this->pages()->create_page();

        $row = local_page_require_editable_page($page->id);
        $this->assertSame($page->id, (int) $row->id);
        $this->assertSame($page->pagename, $row->pagename);

        $this->assertNull(local_page_require_editable_page(0));
    }

    /**
     * An id naming no page, or a deleted one, is refused.
     *
     * @return void
     */
    public function test_require_editable_page_refuses_a_missing_or_deleted_page(): void {
        $this->resetAfterTest();
        $this->setUser($this->user_holding('local/page:addpages'));

        $live = $this->pages()->create_page();
        $deleted = $this->pages()->create_page(['deleted' => 1]);

        // Control: the live row is returned to the same user, so the refusals below are the row lookup.
        $this->assertNotNull(local_page_require_editable_page($live->id));

        foreach (['missing' => $live->id + 1000, 'deleted' => $deleted->id] as $label => $id) {
            try {
                local_page_require_editable_page($id);
                $this->fail("{$label}: expected an exception");
            } catch (\moodle_exception $e) {
                $this->assertSame('pagenotfound', $e->errorcode, $label);
            }
        }
    }

    /**
     * The write-path check demands local/page:addpages, for an existing page and a new one alike.
     *
     * @return void
     */
    public function test_require_editable_page_demands_the_editing_capability(): void {
        $this->resetAfterTest();

        $page = $this->pages()->create_page();
        $this->setUser($this->getDataGenerator()->create_user());

        foreach (['existing page' => $page->id, 'new page' => 0] as $label => $id) {
            try {
                local_page_require_editable_page($id);
                $this->fail("{$label}: expected an exception");
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode, $label);
            }
        }

        // Control: the same two calls pass for a holder of the capability.
        $this->setUser($this->user_holding('local/page:addpages'));
        $this->assertNotNull(local_page_require_editable_page($page->id));
        $this->assertNull(local_page_require_editable_page(0));
    }
}
