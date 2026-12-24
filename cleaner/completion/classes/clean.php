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

namespace cleaner_completion;

/**
 * Data cleaner class for completion: deletes course and activity completion in the selected courses.
 *
 * @package    cleaner_completion
 * @copyright  2015 Dmitrii Metelkin <dmitriim@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the progress output of the wash.
     */
    const TASK = 'Removing completion';

    /**
     * Ids of the courses to clean, keyed by id, see {@see \local_datacleaner\clean::get_courses()}.
     *
     * @var array
     */
    protected static $courses = [];

    /**
     * Config of cleaner_completion.
     *
     * @var \stdClass|null
     */
    protected static $config;

    /**
     * Constructor; selects the courses from the cleaner's settings.
     *
     * @param array $options Initialization options.
     */
    public function __construct($options) {
        parent::__construct($options);

        self::$config = get_config('cleaner_completion');
        $criteria = self::get_courses_criteria(self::$config);
        self::$courses = self::get_courses($criteria);
    }

    /**
     * Delete course completion (course_completions and course_completion_crit_compl), when the
     * deletecoursecompletion setting is on.
     *
     * @param array $courses Course ids to delete completion for, keyed by id.
     */
    public static function delete_course_completion($courses = []) {
        global $DB;

        if (!empty(self::$config->deletecoursecompletion)) {
            [$sql, $params] = $DB->get_in_or_equal(array_keys($courses));
            if (self::$options['dryrun']) {
                $coursecompletion = $DB->get_records_select('course_completion_crit_compl', 'course ' . $sql, $params, false, 'id');
                echo "\nWould delete " . count($coursecompletion) . " course completion records for "
                        . count($courses) . " courses. \n";
            } else {
                $DB->delete_records_select('course_completions', 'course ' . $sql, $params);
                $DB->delete_records_select('course_completion_crit_compl', 'course ' . $sql, $params);
            }
        }
    }

    /**
     * Delete activity completion and the record of who viewed each activity, when the deleteactivitycompletion
     * setting is on.
     *
     * Both go together, as in {@see \completion_info::delete_all_completion_data()}: with the viewed row left, core takes
     * the activity for already viewed and a student can no longer complete it by opening it.
     *
     * @param array $courses Course ids to delete activity completion for, keyed by id.
     */
    public static function delete_activity_completion($courses = []) {
        global $DB;

        if (!empty(self::$config->deleteactivitycompletion)) {
            [$sql, $params] = $DB->get_in_or_equal(array_keys($courses));

            if (!empty(self::$options['dryrun'])) {
                $coursecompletion = $DB->get_records_select(
                    'course_modules_completion',
                    "coursemoduleid IN (SELECT id FROM {course_modules} WHERE course $sql)",
                    $params,
                    false,
                    'id'
                );
                echo "\nWould delete " . count($coursecompletion) . " activity completion records for " .
                        count($courses) . " courses. \n";
                $viewed = $DB->count_records_select(
                    'course_modules_viewed',
                    "coursemoduleid IN (SELECT id FROM {course_modules} WHERE course $sql)",
                    $params
                );
                echo "Would delete {$viewed} activity view records for " . count($courses) . " courses. \n";
            } else {
                $DB->delete_records_select(
                    'course_modules_completion',
                    "coursemoduleid IN (SELECT id FROM {course_modules} WHERE course $sql)",
                    $params
                );
                $DB->delete_records_select(
                    'course_modules_viewed',
                    "coursemoduleid IN (SELECT id FROM {course_modules} WHERE course $sql)",
                    $params
                );
            }
        }
    }

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        $numcourses = count(self::$courses);

        if (!$numcourses) {
            echo "No courses need completion deletion.\n";
            return;
        }

        echo "Deleting completion for {$numcourses} courses.\n";

        self::new_task(2);
        self::delete_activity_completion(self::$courses);
        self::next_step();
        self::delete_course_completion(self::$courses);
        self::next_step();

        if (empty(self::$options['dryrun'])) {
            // The rows went by SQL: drop the copies core keeps, as its own deletion does.
            \cache::make('core', 'completion')->purge();
            \cache::make('core', 'coursecompletion')->purge();
        }
    }
}
