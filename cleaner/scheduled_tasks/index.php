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
 * Page that selects the scheduled tasks the cleaner disables.
 *
 * @package    cleaner_scheduled_tasks
 * @copyright  2019 Kristian Ringer <kristianringer@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('cleaner_scheduled_tasks_settings');

$PAGE->add_body_class('cleaner_scheduled_tasks');

// Grab the data that we are going to display. This is a list of all scheduled tasks.
$tasks = \core\task\manager::get_all_scheduled_tasks();

// This page: the form's action and the target of a cancel.
$post = new moodle_url('/local/datacleaner/cleaner/scheduled_tasks/index.php');

// Then send this data to the form.
$taskform = new \cleaner_scheduled_tasks\form\task_form($post, $tasks);

if ($taskform->is_cancelled()) {
    // Reload this page, discarding the submitted ticks.
    redirect($post);
} else if ($data = $taskform->get_data()) {
    // Sync cleaner_scheduled_tasks with the ticks: add a row for each newly ticked task,
    // delete the row of each unticked one.
    global $DB;

    $taskdata = isset($data->selected) ? $data->selected : false;
    $taskdata = $taskdata ? $taskdata : (array)$data;

    // Classname => id. Stored classnames start with a backslash; the form's element names do not.
    $scheduledtasks = $DB->get_records_select_menu('task_scheduled', '', [], 'id', 'classname, id');
    $before = cleaner_scheduled_tasks_selected_classnames();

    foreach ($taskdata as $key => $taskenabled) {
        if (!isset($scheduledtasks["\\$key"])) {
            continue;
        }

        $record = $DB->get_record('cleaner_scheduled_tasks', ['taskscheduledid' => $scheduledtasks["\\$key"]]);
        if ($record && $taskenabled == 0) {
            // We have a record in our table but haven't selected it in our form. Should be deleted.
            $DB->delete_records('cleaner_scheduled_tasks', ['taskscheduledid' => $scheduledtasks["\\$key"]]);
        } else if ($record && $taskenabled == 1) {
            // The record already exists in our table with the correct setting, no update needed.
            continue;
        } else if (!$record && $taskenabled == 1) {
            // The record doesn't exist, but it should because we selected it, insert it.
            $taskinsert = new stdClass();
            $taskinsert->taskscheduledid = $scheduledtasks["\\$key"];
            $taskinsert->lastmodified = time();

            $DB->insert_record('cleaner_scheduled_tasks', $taskinsert);
        }
    }

    // The config changes report records which tasks the wash disables, by class name only.
    $after = cleaner_scheduled_tasks_selected_classnames();
    if ($before !== $after) {
        add_to_config_log('tasks', implode(',', $before), implode(',', $after), 'cleaner_scheduled_tasks');
    }

    // Back to a GET, so a reload does not post the form again.
    redirect($post, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
$taskform->display();
echo $OUTPUT->footer();

/**
 * The class names of the scheduled tasks the cleaner disables, sorted.
 *
 * @return string[]
 */
function cleaner_scheduled_tasks_selected_classnames(): array {
    global $DB;
    $names = $DB->get_fieldset_sql(
        'SELECT ts.classname
           FROM {cleaner_scheduled_tasks} ct
           JOIN {task_scheduled} ts ON ts.id = ct.taskscheduledid'
    );
    sort($names);
    return $names;
}
