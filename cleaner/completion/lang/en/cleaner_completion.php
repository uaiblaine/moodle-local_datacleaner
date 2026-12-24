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
 * Language strings
 *
 * @package    cleaner_completion
 * @copyright  2015 Dmitrii Metelkin <dmitriim@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['categories'] = 'Categories';
$string['categories_desc'] = 'The course categories whose courses have their completion data deleted.

- With categories selected, the courses in those categories are cleaned, except the courses listed in "Courses to skip".
- With no category selected and "Courses to skip" filled in, every course except those listed is cleaned.
- With no category selected and "Courses to skip" empty, nothing is cleaned.

**Example**: select "Archive 2024" to delete the completion data of that category\'s courses only.';
$string['category'] = 'Category';
$string['coursename'] = 'Full name of course to keep completion';
$string['courses'] = 'Courses to skip';
$string['courses_desc'] = 'Shortname of courses that should never be cleaned, separated by a new line.';
$string['deleteactivitycompletion'] = 'Delete activity completion';
$string['deleteactivitycompletion_desc'] = 'Delete activity completion and the record of who viewed each activity.';
$string['deletecoursecompletion'] = 'Delete course completion';
$string['deletecoursecompletion_desc'] = 'Delete course completion.';
$string['pluginname'] = 'Clean completion';
$string['privacy:metadata'] = 'The cleaner completion plugin does not store any personal data.';
