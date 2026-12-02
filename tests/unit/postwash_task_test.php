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

use local_datacleaner\task\postwash;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the postwash scheduled task.
 *
 * @package    local_datacleaner
 * @copyright  2026 Abhinav Gandham <abhinavgandham@catalyst-au.net>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(postwash::class)]
final class postwash_task_test extends advanced_testcase {
    /**
     * Tests that the get_name() task method returns the expected string containing the task name.
     */
    public function test_get_name(): void {
        $task = new postwash();
        $this->assertEquals(get_string('postwashtask', 'local_datacleaner'), $task->get_name());
    }

    /**
     * Run the task and return the task as stored afterwards.
     *
     * @return \core\task\scheduled_task
     */
    private function run_task(): \core\task\scheduled_task {
        $task = \core\task\manager::get_scheduled_task(postwash::class);
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
            // The wash logs through debugging(DEBUG_DEVELOPER).
            $this->resetDebugging();
        }
        return \core\task\manager::get_scheduled_task(postwash::class);
    }

    /**
     * Make the site safe to wash: another production URL stored and the config.php flag set.
     */
    private function make_safe_copy(): void {
        global $CFG;
        set_config('original_wwwroot', base64_encode('https://prod.example.com'));
        $CFG->config_php_settings['local_datacleaner_allowexecution'] = true;
    }

    /**
     * An enabled postwash task disables itself after a run once the enable_postwash setting is off.
     */
    public function test_enable_postwash_off(): void {
        $this->resetAfterTest(true);
        $this->make_safe_copy();

        // The task starts enabled, so only the task's own disable() can turn it off.
        $task = \core\task\manager::get_scheduled_task(postwash::class);
        $task->enable();
        $this->assertEquals(0, \core\task\manager::get_scheduled_task(postwash::class)->get_disabled());

        set_config('enable_postwash', 0, 'local_datacleaner');
        $this->assertEquals(1, $this->run_task()->get_disabled());
    }

    /**
     * Control: with the enable_postwash setting on, the run leaves the task enabled (a post-wash run enables it).
     */
    public function test_enable_postwash_on(): void {
        $this->resetAfterTest(true);
        $this->make_safe_copy();

        set_config('enable_postwash', 1, 'local_datacleaner');
        $this->assertEquals(0, $this->run_task()->get_disabled());
    }

    /**
     * On an unsafe site the task throws before washing, and stays as it was.
     */
    public function test_refuses_on_unsafe_site(): void {
        $this->resetAfterTest(true);
        set_config('enable_postwash', 1, 'local_datacleaner');

        try {
            $this->run_task();
            $this->fail('The task washed an unsafe site.');
        } catch (\moodle_exception $e) {
            $this->assertSame('scheduledtaskpostwasherror', $e->errorcode);
        }
        $this->resetDebugging();
        $this->assertEquals(1, \core\task\manager::get_scheduled_task(postwash::class)->get_disabled());
        $this->assertFalse(get_config('local_datacleaner', 'lastwash'));
    }
}
