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
 * Tests for the metadata a page writes into the head.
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
 * Tests for local_page_og_title(), local_page_name_meta_tags() and local_page_head_text().
 *
 * Coverage is declared in the docblock because the code checker of Moodle 4.5 does not read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::local_page_og_title
 * @covers     ::local_page_name_meta_tags
 * @covers     ::local_page_head_text
 */
final class head_meta_test extends \advanced_testcase {
    /**
     * A value in English and in French, as core's multilang filter reads it.
     *
     * @param string $english The English text
     * @param string $french The French text
     * @return string
     */
    private static function multilang(string $english, string $french): string {
        return '<span lang="en" class="multilang">' . $english . '</span>'
            . '<span lang="fr" class="multilang">' . $french . '</span>';
    }

    /**
     * The og:title is the meta title when there is one, the page name otherwise, on a row and on a loaded page.
     *
     * @return void
     */
    public function test_og_title(): void {
        $this->resetAfterTest();

        $context = \context_system::instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_page');
        $cases = [
            'a meta title' => [['pagename' => 'Admissions', 'metatitle' => 'Apply for 2027'], 'Apply for 2027'],
            'no meta title' => [['pagename' => 'Admissions', 'metatitle' => ''], 'Admissions'],
            'a blank meta title' => [['pagename' => 'Admissions', 'metatitle' => "  \t"], 'Admissions'],
        ];
        foreach ($cases as $label => [$fields, $expected]) {
            $row = $generator->create_page($fields);
            $this->assertSame($expected, local_page_og_title($row, $context), "{$label}: the row");
            $this->assertSame($expected, local_page_og_title(custompage::load($row->id), $context), "{$label}: the loaded page");
        }
    }

    /**
     * The name= tags carry the set fields and never og:title.
     *
     * @return void
     */
    public function test_name_meta_tags(): void {
        $this->resetAfterTest();

        $page = $this->getDataGenerator()->get_plugin_generator('local_page')->create_page([
            'metatitle' => 'Apply for 2027',
            'metadescription' => 'How to apply',
            'metakeywords' => '',
            'metaauthor' => 'Admissions office',
            'metarobots' => 'noindex',
        ]);

        $html = local_page_name_meta_tags(custompage::load($page->id), \context_system::instance());

        $this->assertStringContainsString('<meta name="description" content="How to apply" />', $html);
        $this->assertStringContainsString('<meta name="author" content="Admissions office" />', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex" />', $html);
        $this->assertStringNotContainsString('keywords', $html, 'an empty field is left out');
        $this->assertStringNotContainsString('og:title', $html);
        $this->assertStringNotContainsString('Apply for 2027', $html);
    }

    /**
     * Each field is filtered in the reader's language, and escaped exactly once.
     *
     * @return void
     */
    public function test_metadata_is_filtered_and_escaped_once(): void {
        global $SESSION;

        $this->resetAfterTest();
        // Multilang on for "Content and headings", and "Filter all strings" on: how a multilingual site runs.
        set_config('filterall', 1);
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);

        $page = $this->getDataGenerator()->get_plugin_generator('local_page')->create_page([
            'pagename' => self::multilang('Admissions', 'Admissions FR'),
            'metatitle' => '',
            'metadescription' => self::multilang('How to apply', 'Comment postuler'),
            'metakeywords' => self::multilang('apply', 'postuler'),
            'metaauthor' => 'Tom & "Jerry"',
        ]);
        $context = \context_system::instance();

        $expected = [
            'en' => ['How to apply', 'apply', 'Admissions'],
            'fr' => ['Comment postuler', 'postuler', 'Admissions FR'],
        ];
        foreach ($expected as $lang => [$description, $keywords, $title]) {
            $SESSION->forcelang = $lang;
            $html = local_page_name_meta_tags($page, $context);

            $this->assertStringContainsString("<meta name=\"description\" content=\"{$description}\" />", $html, $lang);
            $this->assertStringContainsString("<meta name=\"keywords\" content=\"{$keywords}\" />", $html, $lang);
            $this->assertStringNotContainsString('multilang', $html, $lang);
            $this->assertSame($title, local_page_og_title($page, $context), $lang);
        }

        $this->assertStringContainsString('<meta name="author" content="Tom &amp; &quot;Jerry&quot;" />', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }
}
