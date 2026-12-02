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
 * Admin page to edit the environment matrix: the value of chosen settings for each environment.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('cleaner_environment_matrix');

$PAGE->requires->js_call_amd('cleaner_environment_matrix/matrix', 'init');
$PAGE->add_body_class('cleaner_environment_matrix');

// Check to see if the environment bar exists.
if (!\cleaner_environment_matrix\local\matrix::environmentbar_exists()) {
    echo $OUTPUT->header();
    echo html_writer::tag('h2', get_string('missingenvbar', 'cleaner_environment_matrix'));
    echo $OUTPUT->footer();
    exit;
}

// The data cleaner and Environment bar production URLs must be set and equal.
// Checked before the form is processed, so nothing can be saved either.
$warning = \cleaner_environment_matrix\local\matrix::get_production_config_warning(true);
if ($warning) {
    $links = [
        html_writer::link(
            new moodle_url('/admin/settings.php', ['section' => 'local_datacleaner_generalsettings']),
            get_string('prodconfig_datacleanersettings', 'cleaner_environment_matrix')
        ),
        html_writer::link(
            new moodle_url('/local/envbar/index.php'),
            get_string('prodconfig_envbarsettings', 'cleaner_environment_matrix')
        ),
    ];
    echo $OUTPUT->header();
    echo $OUTPUT->notification($warning . html_writer::empty_tag('br') . implode(' | ', $links), 'warning');
    echo $OUTPUT->footer();
    exit;
}

// Bring the environment rows up to date with local_envbar: a write, so only on a POST with the session key.
if (optional_param('refreshenvironments', 0, PARAM_BOOL)) {
    // Only the button's POST: a GET is refused even with a valid sesskey.
    if (!data_submitted()) {
        throw new \moodle_exception('invalidrequest', 'error');
    }
    require_sesskey();
    \cleaner_environment_matrix\local\matrix::refresh_environments();
    redirect(new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php'));
}

$configitems = \cleaner_environment_matrix\local\matrix::get_matrix_data();
$environments = \cleaner_environment_matrix\local\matrix::get_environments();
$searchitems = [];

// The search box sits in a form group added without its group name, so it posts as 'search' too.
$search = optional_param('search', null, PARAM_TEXT);
if (!empty($search)) {
    $searchitems = \cleaner_environment_matrix\local\matrix::search($search, $configitems);
}

$customdata = [
    'searchitems' => $searchitems,
    'configitems' => $configitems,
    'environments' => $environments,
    'search' => $search,
];

$post = new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
if (!empty($search)) {
    $post->param('search', $search);
}
$matrix = new \cleaner_environment_matrix\form\matrix($post, $customdata);

// This instance only handles the submission; the page displays a form rebuilt below from the saved data.
if ($matrix->is_cancelled()) {
    redirect($post);
} else if ($data = $matrix->get_data()) {
    $select = $DB->sql_compare_text('config') . ' = ' . $DB->sql_compare_text(':config');
    $select .= ' AND ' . $DB->sql_compare_text('plugin') . ' = ' . $DB->sql_compare_text(':plugin');
    $select .= ' AND envid = :envid';

    $selected = !empty($data->selected) ? $data->selected : [];
    $config = !empty($data->config) ? $data->config : [];

    foreach ($selected as $plugin => $configs) {
        foreach ($configs as $name => $ticked) {
            $envs = [];
            if (!empty($config[$plugin])) {
                if (!empty($config[$plugin][$name])) {
                    // This stores the configuration values for posted environments data.
                    $envs = $config[$plugin][$name];
                }
            }

            // The checkbox has been ticked. Update this field for all environments.
            if ($ticked == '1') {
                foreach ($envs as $envid => $value) {
                    // Do not save the production envid data to the system.
                    if ($envid == '-1') {
                        continue;
                    }

                    $entry = [
                        'plugin' => $plugin,
                        'config' => $name,
                        'envid' => $envid,
                        'value' => $value,
                    ];

                    // A row added from the search results records whether the setting uses a textarea.
                    if (array_key_exists($plugin, $searchitems)) {
                        if (array_key_exists($name, $searchitems[$plugin])) {
                            $entry['textarea'] = $searchitems[$plugin][$name]->textarea;
                        }
                    }

                    $record = $DB->get_record_select('cleaner_environment_matrixd', $select, $entry);

                    if (empty($record)) {
                        $DB->insert_record('cleaner_environment_matrixd', $entry);
                    } else {
                        $entry['id'] = $record->id;
                        $DB->update_record('cleaner_environment_matrixd', $entry);
                    }
                }

                // Else we will reset / delete all the unticked groups.
            } else {
                foreach ($envs as $envid => $value) {
                    $entry = [
                        'plugin' => $plugin,
                        'config' => $name,
                        'envid' => $envid,
                        'value' => $value,
                    ];

                    $record = $DB->get_record_select('cleaner_environment_matrixd', $select, $entry);

                    if (!empty($record)) {
                        $DB->delete_records_select('cleaner_environment_matrixd', $select, $entry);
                    }
                }
            }
        }
    }

    // Redirect back to a GET to prevent form resubmission on refresh.
    $redirecturl = new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
    if (!empty($search)) {
        $redirecturl->param('search', $search);
    }
    redirect($redirecturl);
}

// Reached only without a valid submission (a save or cancel redirects): build the form to display.
$configitems = \cleaner_environment_matrix\local\matrix::get_matrix_data();
$environments = \cleaner_environment_matrix\local\matrix::get_environments();
$searchitems = [];

$search = optional_param('search', null, PARAM_TEXT);
if (!empty($search)) {
    $searchitems = \cleaner_environment_matrix\local\matrix::search($search, $configitems);
}

$customdata = [
    'searchitems' => $searchitems,
    'configitems' => $configitems,
    'environments' => $environments,
    'search' => $search,
];

$post = new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
if (!empty($search)) {
    $post->param('search', $search);
}
$matrix = new \cleaner_environment_matrix\form\matrix($post, $customdata);

echo $OUTPUT->header();
if (\cleaner_environment_matrix\local\matrix::environments_need_refresh()) {
    echo $OUTPUT->notification(get_string('refreshenvironments_desc', 'cleaner_environment_matrix'), 'info');
    echo $OUTPUT->single_button(
        new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php', ['refreshenvironments' => 1]),
        get_string('refreshenvironments', 'cleaner_environment_matrix')
    );
}
$matrix->display();
echo $OUTPUT->footer();
