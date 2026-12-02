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

namespace cleaner_courses;

/**
 * Data cleaner class for courses: deletes the courses selected by its settings.
 *
 * @package    cleaner_courses
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the progress output of the wash.
     */
    const TASK = 'Removing old courses';

    /**
     * Ids of the courses to delete, keyed by id, see {@see \local_datacleaner\clean::get_courses()}.
     *
     * @var array
     */
    protected static $courses = [];

    /**
     * Constructor; selects the courses from the cleaner's settings, and asks for the cascade deletes
     * only when there is a course to delete.
     *
     * @param array $options Optional initialization options.
     */
    public function __construct($options = []) {
        parent::__construct($options);
        $config = get_config('cleaner_courses');

        $criteria = self::get_courses_criteria($config);
        self::$courses = self::get_courses($criteria);

        $this->needscascadedelete = !empty(self::$courses);
    }

    /**
     * Delete a bunch of courses at once.
     *
     * Deletes the course rows only, which is much faster than delete_course(): the rest goes through the
     * ON DELETE CASCADE foreign keys {@see \local_datacleaner\schema_add_cascade_delete} adds for the wash.
     * No events, plugin callbacks or file deletion run.
     *
     * @param array<int,int> $courses Associative array of course IDs to delete, keyed by course ID.
     * @return void
     */
    public static function delete_courses($courses = []) {
        global $DB;

        if (self::$options['dryrun']) {
            echo "\nWould delete " . count($courses) . " courses (plus cascade deletions).\n";
        } else {
            [$sql, $params] = $DB->get_in_or_equal(array_keys($courses));
            $DB->delete_records_select('course', 'id ' . $sql, $params);
        }
    }

    /**
     * Delete course contexts that are left dangling after deleting courses.
     *
     * The cascade does not reach them: no field of {context} is named after the course table.
     */
    public static function delete_dangling_course_contexts() {
        global $DB;

        if (self::$options['dryrun']) {
            $count = $DB->count_records_sql(
                "SELECT COUNT('x')
                   FROM {context}
              LEFT JOIN {course} ON {context}.instanceid = {course}.id
                  WHERE contextlevel = :contextlevel
                    AND {course}.id IS NULL",
                ['contextlevel' => CONTEXT_COURSE]
            );
            echo "\nWould delete " . $count . " context records that are currently lacking matching courses " .
                    "and those from courses to be deleted.\n";
        } else {
            $DB->delete_records_select(
                'context',
                "contextlevel = :contextlevel
                 AND NOT EXISTS (
                     SELECT 1
                       FROM {course}
                      WHERE {course}.id = {context}.instanceid
                 )",
                ['contextlevel' => CONTEXT_COURSE]
            );
        }
    }

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        $numcourses = count(self::$courses);

        if (!$numcourses) {
            echo "No courses need deletion.\n";
            return;
        }

        echo "Deleting {$numcourses} courses.\n";

        self::new_task(2);

        self::delete_courses(self::$courses);
        self::next_step();

        self::delete_dangling_course_contexts(self::$courses);
        self::next_step();
    }
}
