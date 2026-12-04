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
 * Tests for the edit form's refusal of an access level it cannot enforce.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\forms;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/page/forms/edit.php');

/**
 * Tests for pages_edit_product_form::validation() on the access level.
 *
 * validation() is called directly: it takes the submitted values and returns the errors, so no posted
 * request is needed. Coverage is declared in the docblock because the code checker of Moodle 4.5 does not
 * read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \pages_edit_product_form
 * @covers     ::local_page_access_level_error
 */
final class accesslevel_validation_test extends \advanced_testcase {
    /**
     * The access level's error for one submitted value, from a form built the way edit.php builds one.
     *
     * @param string $accesslevel The submitted access level
     * @return string|null The error, or null when the value is accepted
     */
    private function error(string $accesslevel): ?string {
        global $PAGE;

        $PAGE->set_context(\context_system::instance());
        if (!$PAGE->has_set_url()) {
            $PAGE->set_url(new \moodle_url('/local/page/edit.php'));
        }

        $errors = (new \pages_edit_product_form(false))->validation(['id' => 0, 'accesslevel' => $accesslevel], []);
        return $errors['accesslevel'] ?? null;
    }

    /**
     * A capability the site does not define is refused and named, escaped.
     *
     * @return void
     */
    public function test_an_unknown_capability_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $refused = [
            'a misspelt capability' => ['moodle/course:creat', 'moodle/course:creat'],
            'a misspelt negation' => ['moodle/course:create, !moodle/category:manag', '!moodle/category:manag'],
            'a bare negation mark' => ['moodle/course:create, !', '!'],
            'markup' => ['<b>x</b>', '&lt;b&gt;x&lt;/b&gt;'],
        ];
        foreach ($refused as $label => [$accesslevel, $named]) {
            $this->assertSame(
                get_string('accesslevel_unknowncapability', 'local_page', $named),
                $this->error($accesslevel),
                $label
            );
        }
        $this->assertStringNotContainsString('<b>', (string) $this->error('<b>x</b>'));
    }

    /**
     * A list of negations alone is refused; one beside a positive entry, in either order, is accepted.
     *
     * @return void
     */
    public function test_a_list_of_negations_alone_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $expected = get_string('accesslevel_negationonly', 'local_page');
        $this->assertSame($expected, $this->error('!moodle/site:config'));
        $this->assertSame($expected, $this->error('!moodle/course:create, , !moodle/category:manage'));

        // Controls: what the field is meant to hold is accepted.
        $accepted = [
            '',
            '  ',
            'moodle/course:create',
            'moodle/course:create,',
            'moodle/course:create, !moodle/category:manage',
            '!moodle/category:manage, moodle/course:create',
        ];
        foreach ($accepted as $accesslevel) {
            $this->assertNull($this->error($accesslevel), "'{$accesslevel}'");
        }
    }
}
