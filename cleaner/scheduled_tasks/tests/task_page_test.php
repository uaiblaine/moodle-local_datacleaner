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

namespace cleaner_scheduled_tasks;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * The page that selects the scheduled tasks the wash disables, through its own script.
 *
 * @package    cleaner_scheduled_tasks
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(form\task_form::class)]
final class task_page_test extends \advanced_testcase {
    /**
     * Run index.php as the current user.
     *
     * @return string What it printed.
     */
    private function page(): string {
        // The page is a script of its own: it reads these as globals.
        global $CFG, $DB, $OUTPUT, $PAGE, $SITE, $USER, $ADMIN;
        $directory = getcwd();
        // Its require of config.php is relative to its own directory.
        chdir($CFG->dirroot . '/local/datacleaner/cleaner/scheduled_tasks');
        ob_start();
        try {
            require($CFG->dirroot . '/local/datacleaner/cleaner/scheduled_tasks/index.php');
        } finally {
            $html = ob_get_clean();
            chdir($directory);
        }
        return $html;
    }

    /**
     * No name of a task reaches the scripts of the page: core writes the name of a group in one as it is, and the \t or \u of
     * a class name is an escape there, an invalid \u stopping every script of the page.
     */
    #[RunInSeparateProcess]
    public function test_no_task_name_is_written_in_a_script(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $html = $this->page();

        // The tasks are on the page, and core wrote a script for each of their groups. PHPUnit prints no footer to read it in.
        $this->assertStringContainsString('tool_langimport\task\update_langpacks_task', $html);
        $scripts = implode("\n", (new \ReflectionProperty($PAGE->requires, 'amdjscode'))->getValue($PAGE->requires));
        $this->assertGreaterThan(20, preg_match_all('~\[data-groupname="([^"]*)"\]~', $scripts, $groups));
        $this->assertSame([], preg_grep('~^\w+$~', $groups[1], PREG_GREP_INVERT));
        $this->assertSame(array_unique($groups[1]), $groups[1]);
        $this->assertStringNotContainsString('\task\\', $scripts);
    }

    /**
     * The form posts and saves the tasks by class name, whatever its groups are called: a ticked one gets its row and an
     * unticked one loses it.
     */
    #[RunInSeparateProcess]
    public function test_ticked_tasks_are_saved(): void {
        global $DB;
        $this->resetAfterTest();
        $id = fn(string $name): int => (int) $DB->get_field('task_scheduled', 'id', ['classname' => $name], MUST_EXIST);
        $ticked = $id('\tool_langimport\task\update_langpacks_task');
        $unticked = $id('\core\task\session_cleanup_task');
        $DB->insert_record('cleaner_scheduled_tasks', (object) ['taskscheduledid' => $unticked, 'lastmodified' => 1]);
        $this->setAdminUser();
        form\task_form::mock_submit([
            'tool_langimport\task\update_langpacks_task' => 1,
            'core\task\session_cleanup_task' => 0,
        ]);

        try {
            $this->page();
            $this->fail('The page did not redirect.');
        } catch (\moodle_exception $e) {
            $this->assertSame('redirecterrordetected', $e->errorcode);
        }

        $this->assertEquals([$ticked], $DB->get_fieldset('cleaner_scheduled_tasks', 'taskscheduledid'));
    }
}
