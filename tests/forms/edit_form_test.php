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
 * Tests for the server-side validation of the page edit form.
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
 * Tests for pages_edit_product_form::validation().
 *
 * validation() is called directly: it takes the submitted values and returns the errors, so no posted
 * request is needed. Coverage is declared in the docblock because the code checker of Moodle 4.5 does not
 * read attributes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \pages_edit_product_form
 */
final class edit_form_test extends \advanced_testcase {
    /**
     * Run validation() over one set of submitted values, on a form built the way edit.php builds one.
     *
     * @param array $data Submitted values
     * @return array Errors keyed by element name
     */
    private function errors(array $data): array {
        global $PAGE;

        $PAGE->set_context(\context_system::instance());
        if (!$PAGE->has_set_url()) {
            $PAGE->set_url(new \moodle_url('/local/page/edit.php'));
        }

        return (new \pages_edit_product_form(false))->validation($data + ['id' => 0], []);
    }

    /**
     * Put a file in the current user's draft area, the way the file manager leaves an upload.
     *
     * @param string $content The file's bytes
     * @param string $filename The file's name
     * @return int The draft item id, which is what the form posts for the file manager
     */
    private function draft(string $content, string $filename): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ],
            $content
        );

        return $draftitemid;
    }

    /**
     * An Open Graph image whose content is not the picture its name says is refused.
     *
     * @return void
     */
    public function test_an_og_image_that_is_not_the_picture_its_name_says_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="630"><script>alert(1)</script></svg>';
        $refused = [
            'an SVG named cover.png' => [$svg, 'cover.png'],
            'a text file named cover.png' => ['not really a png', 'cover.png'],
            'an SVG named cover.svg' => [$svg, 'cover.svg'],
        ];
        $expected = get_string('edit_ogimage_notimage', 'local_page');
        foreach ($refused as $label => [$content, $filename]) {
            $errors = $this->errors(['ogimage_filemanager' => $this->draft($content, $filename)]);
            $this->assertSame($expected, $errors['ogimage_filemanager'] ?? null, $label);
        }

        // Control: a real PNG under the same name is accepted, and so is an empty field.
        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $draftitemid = $this->draft($png, 'cover.png');
        $this->assertArrayNotHasKey('ogimage_filemanager', $this->errors(['ogimage_filemanager' => $draftitemid]));
        $this->assertArrayNotHasKey('ogimage_filemanager', $this->errors([]));
    }
}
