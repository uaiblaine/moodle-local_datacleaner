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

namespace local_datacleaner;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * What the management page says of the recorded production site.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class management_page_test extends advanced_testcase {
    /**
     * Render index.php as the administrator.
     *
     * @return string
     */
    private function page(): string {
        // The page is a script of its own: it reads these as globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $ADMIN;
        $this->setAdminUser();
        $directory = getcwd();
        // Its require of config.php is relative to its own directory.
        chdir($CFG->dirroot . '/local/datacleaner');
        ob_start();
        try {
            require($CFG->dirroot . '/local/datacleaner/index.php');
        } finally {
            $html = ob_get_clean();
            chdir($directory);
        }
        return $html;
    }

    /**
     * Another site is recorded: the page names it, escaped, and offers no button to record this one, which on a copy would
     * replace production's.
     */
    #[RunInSeparateProcess]
    public function test_another_recorded_site_is_named(): void {
        $this->resetAfterTest();
        set_config('original_wwwroot', base64_encode('https://old.example.com/?a=1&b=<u>'));

        $html = $this->page();

        $this->assertStringContainsString('The recorded production site is https://old.example.com/?a=1&amp;b=&lt;u&gt;,', $html);
        $this->assertStringNotContainsString('recordproduction', $html);
    }

    /**
     * This site is the recorded one: the page says nothing of it.
     */
    #[RunInSeparateProcess]
    public function test_this_site_recorded_shows_no_notice(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('original_wwwroot', base64_encode($CFG->wwwroot));

        $html = $this->page();

        $this->assertStringNotContainsString('The recorded production site is', $html);
        $this->assertStringContainsString('cleaner_users', $html);
    }
}
