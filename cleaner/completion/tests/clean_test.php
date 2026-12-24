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

namespace cleaner_completion;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the completion the cleaner deletes.
 *
 * @package    cleaner_completion
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class clean_test extends \advanced_testcase {
    /** @var \stdClass The student. */
    private \stdClass $student;

    /** @var array Of the cleaned and the kept course: [course, course module id of a page that completes on view]. */
    private array $activities = [];

    /**
     * Two courses with a page each the student opened, one of them in the keep list, and the cleaner set to delete activity
     * completion.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/completionlib.php');
        set_config('enablecompletion', 1);

        $generator = $this->getDataGenerator();
        $this->student = $generator->create_user();
        foreach (['cleaned', 'kept'] as $name) {
            $course = $generator->create_course([
                'shortname' => $name, 'enablecompletion' => 1, 'startdate' => time() - 2 * YEARSECS,
            ]);
            $generator->enrol_user($this->student->id, $course->id, 'student');
            $page = $generator->create_module('page', [
                'course' => $course->id, 'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionview' => 1,
            ]);
            $this->activities[$name] = [$course, (int) $page->cmid];
            $this->view($name);
        }
        set_config('minimumage', 365, 'cleaner_completion');
        set_config('courses', 'kept', 'cleaner_completion');
        set_config('deleteactivitycompletion', 1, 'cleaner_completion');
        set_config('deletecoursecompletion', 1, 'cleaner_completion');
    }

    /**
     * Open the page of a course as the student.
     *
     * @param string $name The course, as in {@see $activities}.
     */
    private function view(string $name): void {
        [$course, $cmid] = $this->activities[$name];
        (new \completion_info($course))->set_module_viewed(get_fast_modinfo($course)->get_cm($cmid), $this->student->id);
    }

    /**
     * The student's completion state of the page of a course, as core answers it.
     *
     * @param string $name The course, as in {@see $activities}.
     * @return int A COMPLETION_ constant.
     */
    private function state(string $name): int {
        [$course, $cmid] = $this->activities[$name];
        $data = (new \completion_info($course))->get_data(get_fast_modinfo($course)->get_cm($cmid), false, $this->student->id);
        return (int) $data->completionstate;
    }

    /**
     * Run the cleaner and return its console output.
     *
     * @param bool $dryrun Whether to run in dry run mode.
     * @return string
     */
    private function run_cleaner(bool $dryrun = false): string {
        new clean(['dryrun' => $dryrun, 'verbose' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * The completion and the record of the view go together: the student is no longer complete, though core had the answer
     * cached, and completes the page again by opening it. The course in the keep list keeps both.
     */
    public function test_activity_completes_again_by_viewing_it(): void {
        global $DB;
        // Core answers from its completion cache for the current user only.
        $this->setUser($this->student);
        $this->assertSame(COMPLETION_COMPLETE, $this->state('cleaned'));
        $this->assertSame(2, $DB->count_records('course_modules_viewed'));

        $output = $this->run_cleaner(true);
        $this->assertStringContainsString('Would delete 1 activity completion records', $output);
        $this->assertStringContainsString('Would delete 1 activity view records', $output);
        $this->assertSame(2, $DB->count_records('course_modules_viewed'));

        $this->run_cleaner();

        $this->assertFalse($DB->record_exists('course_modules_viewed', ['coursemoduleid' => $this->activities['cleaned'][1]]));
        $this->assertTrue($DB->record_exists('course_modules_viewed', ['coursemoduleid' => $this->activities['kept'][1]]));
        $this->assertSame(COMPLETION_INCOMPLETE, $this->state('cleaned'));
        $this->assertSame(COMPLETION_COMPLETE, $this->state('kept'));

        $this->view('cleaned');
        $this->assertSame(COMPLETION_COMPLETE, $this->state('cleaned'));
    }
}
