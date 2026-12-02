<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace cleaner_sitedata;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the sitedata cleaner.
 *
 * @package    cleaner_sitedata
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class clean_test extends \advanced_testcase {
    /**
     * Store a text file in a context.
     *
     * @param \context $context The context.
     * @param string $filename The file name.
     * @return \stored_file
     */
    private function create_text_file(\context $context, string $filename): \stored_file {
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'unittest',
            'filearea' => 'unittest',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
        ], 'Real content of ' . $filename);
    }

    /**
     * Only files at the chosen context levels get the placeholder: the UPDATE applies the same context
     * condition as the selection.
     */
    public function test_replaces_only_files_at_the_chosen_context_levels(): void {
        global $DB;
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $userfile = $this->create_text_file(\context_user::instance($user->id), 'user.txt');
        $coursefile = $this->create_text_file(\context_course::instance($course->id), 'course.txt');

        set_config('allcontextlevels', 0, 'cleaner_sitedata');
        set_config('contextlevels', CONTEXT_USER, 'cleaner_sitedata');
        set_config('allfiletypes', 0, 'cleaner_sitedata');
        set_config('filetypes', 'text/plain', 'cleaner_sitedata');

        new clean(['dryrun' => false, 'verbose' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            ob_end_clean();
        }

        // Control: the user file got the placeholder.
        $this->assertNotSame($userfile->get_contenthash(), $DB->get_field('files', 'contenthash', ['id' => $userfile->get_id()]));
        // The course file, outside the chosen level, kept its content.
        $this->assertSame($coursefile->get_contenthash(), $DB->get_field('files', 'contenthash', ['id' => $coursefile->get_id()]));
    }
}
