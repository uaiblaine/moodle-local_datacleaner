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

namespace cleaner_scheduled_tasks\form;

use html_writer;
use moodleform;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once("{$CFG->libdir}/formslib.php");

/**
 * Form for cleaner scheduled tasks settings.
 *
 * @package     cleaner_scheduled_tasks
 * @copyright   2019 Kristian Ringer <kristianringer@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class task_form extends moodleform {
    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $tasks = $this->_customdata;

        if (!$tasks) {
            throw new \coding_exception(get_string('noscheduledtasks', 'cleaner_scheduled_tasks'));
        }
        // Display a header on the page.
        $header = html_writer::tag('h2', get_string('title', 'cleaner_scheduled_tasks'), ['class' => 'scheduled_task_header']);
        $headersubtitle = html_writer::tag(
            'p',
            get_string('subtitle', 'cleaner_scheduled_tasks'),
            ['class' => 'scheduled_task_header_subtitle']
        );

        $headerarray = [];
        $headerarray[] = &$mform->createElement('static', 'stitle', 'stitle', "$header $headersubtitle");
        $mform->addGroup($headerarray, 'header_array', '', ' ', false);

        // Header for each column.
        $mform->addElement(
            'static',
            'description',
            get_string('columncomponent', 'cleaner_scheduled_tasks'),
            get_string('columntaskname', 'cleaner_scheduled_tasks')
        );

        global $DB;
        $cleanertasks = $DB->get_records_sql("SELECT *
                                                    FROM {cleaner_scheduled_tasks} cs
                                                    JOIN {task_scheduled} ts ON ts.id = cs.taskscheduledid");

        $addcomponent = [];
        $rendertasks = [];

        // Now create an element for each task.
        foreach ($tasks as $key => $task) {
            // Group everything by component here.
            $class = get_class($task);
            $component = $task->get_component();
            $addcomponent[] = $component;
            $name = $task->get_name();

            $status = ($task->get_disabled() == 0)
                ? get_string('enabled', 'cleaner_scheduled_tasks')
                : get_string('disabled', 'cleaner_scheduled_tasks');
            $label = get_string('taskstatus', 'cleaner_scheduled_tasks', (object) ['name' => s($name), 'status' => $status]);

            // The task class without the leading backslash that task_scheduled.classname has; index.php adds it back.
            $cbkey = "$class";
            $rendertasks[] = &$mform->createElement(
                'advcheckbox',
                $cbkey,
                '',
                $label . html_writer::empty_tag('br') . html_writer::tag('small', s('\\' . $class), ['class' => 'text-dim ml-4']),
                ['group' => 1]
            );

            // Tick the tasks already stored in cleaner_scheduled_tasks.
            $default = 0;

            foreach ($cleanertasks as $cleanertask) {
                if ($cleanertask->component == $component && $cleanertask->classname == "\\$class") {
                    $default = 1;
                }
            }
            $mform->setDefault($cbkey, "$default");

            $nexttaskcomponent = (isset($tasks[$key + 1])) ? $tasks[$key + 1]->get_component() : null;

            if (isset($addcomponent[0]) && $component != $nexttaskcomponent) {
                // The task manager returns tasks sorted by component, so close the group before the next component's tasks.
                // Core writes the name of a group in a script as it is, where the backslash of a class name is an escape.
                $mform->addGroup($rendertasks, "tasks{$key}", $component, '<br>', false);
                $rendertasks = [];
            }
        }

        // Creates a select all/none button at the bottom of the page.
        $this->add_checkbox_controller(1, null, null, 0);

        // Display save and cancel buttons at bottom of the form.
        $buttonarray = [];
        $buttonarray[] = &$mform->createElement('submit', 'submitbutton', get_string('savechanges'), ['class' => 'cb_header']);
        $buttonarray[] = &$mform->createElement('cancel');
        $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }
}
