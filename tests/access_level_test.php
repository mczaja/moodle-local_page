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
 * Tests for the access level a page's viewers are held to.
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
 * Tests for local_page_access_level_allows(), as local_page_user_can_view_page() applies it.
 *
 * Each case is read by four people: an anonymous visitor, a user with no extra capability, a holder of
 * moodle/course:create alone, and a holder of it and moodle/category:manage. Coverage is declared in the
 * docblock because the code checker of Moodle 4.5 does not read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_page_access_level_allows
 * @covers     ::local_page_access_level_entries
 * @covers     ::local_page_user_can_view_page
 */
final class access_level_test extends \advanced_testcase {
    /**
     * Access levels and who each one admits: visitor, plain user, creator, creator and manager.
     *
     * @return array
     */
    public static function access_level_provider(): array {
        return [
            'one capability' => ['moodle/course:create', [false, false, true, true]],
            'a capability without another' => ['moodle/course:create, !moodle/category:manage', [false, false, true, false]],
            'the same, negation first' => ['!moodle/category:manage, moodle/course:create', [false, false, true, false]],
            'a stored negation alone' => ['!moodle/category:manage', [true, true, true, false]],
            'two stored negations' => ['!moodle/course:create, !moodle/category:manage', [true, true, false, false]],
            'empty entries around a capability' => [' , moodle/course:create,, ', [false, false, true, true]],
            'a bare negation mark' => ['!', [true, true, true, true]],
            'empty' => ['', [true, true, true, true]],
        ];
    }

    /**
     * Each access level admits exactly the readers it describes, and never asks about an empty name.
     *
     * Before this rule, entries were alternatives read left to right, so "capA, !capB" admitted every
     * reader without capB, the anonymous visitor included, and the order of the entries changed the answer.
     *
     * @dataProvider access_level_provider
     * @param string $accesslevel The page's access level
     * @param array $expected Whether the visitor, the plain user, the creator and the manager are admitted
     * @return void
     */
    public function test_who_an_access_level_admits(string $accesslevel, array $expected): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $page = $generator->get_plugin_generator('local_page')->create_page(['accesslevel' => $accesslevel]);
        $systemid = \context_system::instance()->id;

        $creatorrole = $generator->create_role();
        assign_capability('moodle/course:create', CAP_ALLOW, $creatorrole, $systemid);
        $creator = $generator->create_user();
        role_assign($creatorrole, $creator->id, $systemid);

        $managerrole = $generator->create_role();
        assign_capability('moodle/course:create', CAP_ALLOW, $managerrole, $systemid);
        assign_capability('moodle/category:manage', CAP_ALLOW, $managerrole, $systemid);
        $manager = $generator->create_user();
        role_assign($managerrole, $manager->id, $systemid);

        $readers = [
            'anonymous visitor' => null,
            'plain user' => $generator->create_user(),
            'course creator' => $creator,
            'creator and category manager' => $manager,
        ];
        foreach (array_keys($readers) as $i => $who) {
            $this->setUser($readers[$who]);
            accesslib_clear_all_caches_for_unit_testing();
            $this->assertSame($expected[$i], local_page_user_can_view_page($page), "'{$accesslevel}', {$who}");
            $this->assertSame(
                $expected[$i],
                local_page_access_level_allows($accesslevel, \context_system::instance()),
                "'{$accesslevel}', {$who}: the predicate alone"
            );
        }
        $this->assertDebuggingNotCalled();

        // Control: a site administrator is admitted whatever the access level says.
        $this->setAdminUser();
        $this->assertTrue(local_page_user_can_view_page($page), "'{$accesslevel}', administrator");
    }

    /**
     * The entries keep the order and spelling they were written in, without the empty ones.
     *
     * @return void
     */
    public function test_entries(): void {
        $this->assertSame(
            [
                ['entry' => 'moodle/course:create', 'capability' => 'moodle/course:create', 'negated' => false],
                ['entry' => '! moodle/category:manage', 'capability' => 'moodle/category:manage', 'negated' => true],
                ['entry' => '!', 'capability' => '', 'negated' => true],
            ],
            local_page_access_level_entries(' moodle/course:create ,, ! moodle/category:manage, !,')
        );
        $this->assertSame([], local_page_access_level_entries(' , '));
    }
}
