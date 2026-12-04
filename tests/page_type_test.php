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
 * Tests for the page type of a page's view.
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
 * Tests for local_page_page_type(), which index.php gives core as the page type and the body's id.
 *
 * Coverage is declared in the docblock because the code checker of Moodle 4.5 does not read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_page_page_type
 */
final class page_type_test extends \advanced_testcase {
    /**
     * A reader gets the page's id; anybody who may not read the page gets the id of a missing page.
     *
     * @return void
     */
    public function test_page_type(): void {
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $pages = $generator->get_plugin_generator('local_page');
        $live = $pages->create_page(['menuname' => 'open-page']);
        $draft = $pages->create_page(['menuname' => 'draft-page', 'status' => 'draft']);
        $restricted = $pages->create_page(['menuname' => 'restricted-page', 'accesslevel' => 'moodle/course:create']);
        $deleted = $pages->create_page(['menuname' => 'deleted-page', 'deleted' => 1]);

        $systemid = \context_system::instance()->id;
        $editorrole = $generator->create_role();
        assign_capability('local/page:addpages', CAP_ALLOW, $editorrole, $systemid);
        $editor = $generator->create_user();
        role_assign($editorrole, $editor->id, $systemid);
        $creatorrole = $generator->create_role();
        assign_capability('moodle/course:create', CAP_ALLOW, $creatorrole, $systemid);
        $creator = $generator->create_user();
        role_assign($creatorrole, $creator->id, $systemid);

        $missing = 'local-page-id-0';

        // An anonymous visitor reads the live page only, whether it is asked for by id or by friendly URL.
        $this->setUser(null);
        $this->assertSame('local-page-id-' . $live->id, local_page_page_type($live));
        $this->assertSame('local-page-id-' . $live->id, local_page_page_type(custompage::load_by_menuname('open-page')));
        $this->assertSame($missing, local_page_page_type($draft));
        $this->assertSame($missing, local_page_page_type(custompage::load_by_menuname('draft-page')));
        $this->assertSame($missing, local_page_page_type(custompage::load($draft->id)));
        $this->assertSame($missing, local_page_page_type($restricted));
        $this->assertSame($missing, local_page_page_type(custompage::load_by_menuname('no-such-page')));

        // A user who is not held to the access level does not see the restricted page's id; one who is does.
        $this->setUser($generator->create_user());
        $this->assertSame($missing, local_page_page_type($restricted));
        $this->setUser($creator);
        $this->assertSame('local-page-id-' . $restricted->id, local_page_page_type($restricted));
        $this->assertSame($missing, local_page_page_type($draft));

        // Somebody who may edit pages previews the draft under its id.
        $this->setUser($editor);
        $this->assertSame('local-page-id-' . $draft->id, local_page_page_type(custompage::load_by_menuname('draft-page')));

        // Not even an administrator reads a deleted or a missing page.
        $this->setAdminUser();
        $this->assertSame('local-page-id-' . $draft->id, local_page_page_type($draft));
        $this->assertSame($missing, local_page_page_type($deleted));
        $this->assertSame($missing, local_page_page_type(custompage::load($deleted->id, true)));
        $this->assertSame($missing, local_page_page_type(custompage::load_by_menuname('no-such-page')));
    }

    /**
     * Core writes the page type as the body's id, which is what a visitor can read.
     *
     * @return void
     */
    public function test_body_id(): void {
        $this->resetAfterTest();

        $draft = $this->getDataGenerator()->get_plugin_generator('local_page')->create_page(['status' => 'draft']);
        $this->setUser(null);

        $page = new \moodle_page();
        $page->set_context(\context_system::instance());
        $page->set_pagetype(local_page_page_type($draft));
        $this->assertSame('page-local-page-id-0', $page->bodyid);
    }
}
