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

namespace cleaner_environment_matrix\form;

use html_writer;
use moodleform;
use stdClass;
use cleaner_environment_matrix\local\matrix as matrix_local;
use core\hook\admin_setting_notification;
use core\output\notification;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * A form to edit the environment matrix.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix extends moodleform {
    /**
     * {@inheritDoc}
     * @see moodleform::definition()
     */
    public function definition() {

        $attrs = $this->_form->getAttributes();
        $this->_form->setAttributes(['class' => 'mform no-overflow'] + $attrs);

        $this->render_search_field();

        // The environment header row is shown above both lists below.
        $environmentheader = $this->render_environment_list();

        // Search results that do not have any saved configuration will be displayed here.
        $this->render_search_results($environmentheader);

        // Saved configuration items will be displayed here.
        $this->render_saved_results($environmentheader);

        $this->render_submit_buttons();
    }

    /**
     * Validate the parts of the request form for this module
     *
     * @param array $data An array of form data
     * @param array $files An array of form files
     * @return array of error messages
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        return $errors;
    }

    /**
     * Build the environment header row: a disabled field per environment showing its name and URL.
     *
     * @return array Form elements for a group, used above both the search results and the saved items.
     */
    private function render_environment_list() {
        $mform = $this->_form;

        $environments = $this->_customdata['environments'];

        // The hidden checkbox lines the header up with the rows below, which start with a checkbox.
        $environmentheader = [];
        $environmentheader[] = &$mform->createElement('advcheckbox', '', '', '', ['class' => 'hiddencb'], [0, 1]);

        foreach ($environments as $eid => $env) {
            $site = $env->environment;
            // The header shows the address without the user and password a matchpattern may carry.
            $root = \local_datacleaner\lib::redact_url((string) $env->wwwroot);

            $key = "environments[$eid]";
            $environmentheader[] = &$mform->createElement('text', $key, '', ['disabled']);
            $mform->setType($key, PARAM_TEXT);
            $mform->setDefault($key, "$site ($root)");
        }

        return $environmentheader;
    }

    /**
     * Add the search box, its Search button and a Clear link back to the unfiltered page.
     */
    private function render_search_field() {
        $mform = $this->_form;

        $params = [
            'class' => 'cb_header search_input',
            'placeholder' => get_string('search_placeholder', 'cleaner_environment_matrix'),
            'size' => 30,
        ];

        // Add the search element group.
        $searchstring = get_string('button_search', 'cleaner_environment_matrix');
        $clearstring = get_string('button_clear', 'cleaner_environment_matrix');
        $clearurl = new \moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
        $clearlink = \html_writer::link($clearurl, $clearstring, ['class' => 'btn btn-secondary']);
        $searchgroup = [];
        $searchgroup[] = &$mform->createElement('text', 'search', '', $params);
        $searchgroup[] = &$mform->createElement('submit', 'searchbutton', $searchstring, null);
        $searchgroup[] = &$mform->createElement('static', 'clearbtn', '', $clearlink);
        $mform->setType('search', PARAM_TEXT);
        $mform->setDefault('search', $this->_customdata['search'] ?? '');
        $mform->addGroup($searchgroup, 'searchgroup', '', ' ', false);
    }

    /**
     * Display only results from the search that do not have saved configuration.
     *
     * @param array $environmentheader
     */
    private function render_search_results($environmentheader) {
        global $CFG;

        $mform = $this->_form;

        $searchitems = $this->_customdata['searchitems'];
        $environments = $this->_customdata['environments'];

        if (!empty($searchitems)) {
            $header = html_writer::tag('h2', get_string('search_results', 'cleaner_environment_matrix'), ['class' => 'cb_header']);

            $searchtitle = [];
            $searchtitle[] = &$mform->createElement('static', 'stitle', 'stitle', $header);
            $mform->addGroup($searchtitle, 'searchtitle', '', ' ', false);

            // Add an environment header group.
            $mform->addGroup($environmentheader, 'group_header1', '', ' ', false);
        }

        // One row per search result: a selection checkbox, then a field per environment.
        foreach ($searchitems as $plugin => $items) {
            foreach ($items as $configname => $item) {
                // This item exists in the saved config items array, do not display it here.
                if (!$item->display) {
                    continue;
                }

                $configname = $item->name;
                $plugin = $item->plugin;

                $group = [];
                $cbkey = "selected[$plugin][$configname]";
                $group[] = &$mform->createElement('advcheckbox', $cbkey, '', '', '', [0, 1]);
                $mform->setDefault($cbkey, 0);

                foreach ($environments as $eid => $env) {
                    $key = "config[$plugin][$configname][$eid]";

                    $value = empty($item->value) ? '' : $item->value;

                    $params = [];

                    if ($item->textarea == true) {
                        $elementtype = 'textarea';
                        $params = ['rows' => 6];
                    } else {
                        // Default element type.
                        $elementtype = 'text';
                    }

                    // Environment ID -1 is the production system obtained from envbar.
                    if ($eid == '-1') {
                        $mform->setDefault($key, $value);
                        $params = $params + ['disabled' => 1];
                    }

                    // For the current environment, populate the contents for searched items.
                    if (\local_datacleaner\lib::same_site($env->wwwroot, $CFG->wwwroot)) {
                        $mform->setDefault($key, $value);
                    }

                    $group[] = &$mform->createElement($elementtype, $key, '', $params);
                    $mform->setType($key, PARAM_RAW);
                }

                // Core's form templates print a group label unescaped, so the names are escaped here.
                $groupname = self::group_name($plugin, $configname);
                $mform->addGroup($group, $groupname, s($plugin . ' | ' . $configname), ' ', false);
                $notifications = $this->get_admin_setting_notifications($configname, $plugin);

                if (!empty($notifications)) {
                    $mform->addHelpButton(
                        $groupname,
                        'configuration',
                        'cleaner_environment_matrix',
                        a: implode('<br>', $notifications)
                    );
                }
            }
        }
    }

    /**
     * Display only results that have saved configuration.
     *
     * @param array $environmentheader
     */
    private function render_saved_results($environmentheader) {
        $mform = $this->_form;

        $configitems = $this->_customdata['configitems'];
        $environments = $this->_customdata['environments'];

        if (!empty($configitems)) {
            $existheader = html_writer::tag(
                'h2',
                get_string('existing_configuration', 'cleaner_environment_matrix'),
                ['class' => 'cb_header']
            );

            $existingtitle = [];
            $existingtitle[] = &$mform->createElement('static', 'etitle', 'etitle', $existheader);
            $mform->addGroup($existingtitle, 'existingtitle', '', ' ', false);

            // Add an environment header group.
            $mform->addGroup($environmentheader, 'group_header2', '', ' ', false);
        }

        // One row per saved setting: a ticked checkbox (unticking it deletes the saved values), then a field
        // per environment.
        foreach ($configitems as $plugin => $confignames) {
            foreach ($confignames as $configname => $items) {
                $plugin = array_values($items)[0]->plugin;
                $group = [];
                $cbkey = "selected[$plugin][$configname]";
                $group[] = &$mform->createElement('advcheckbox', $cbkey, '', '', '', [0, 1]);
                $mform->setDefault($cbkey, 1);

                foreach ($environments as $eid => $env) {
                    // Check to see if the item exists in the list of environments.
                    if (array_key_exists($eid, $items)) {
                        $item = $items[$eid];
                    } else {
                        // The list of environments may have changed, create a default empty item.
                        $item = new stdClass();
                    }

                    $key = "config[$plugin][$configname][$eid]";

                    $value = empty($item->value) ? '' : $item->value;

                    $params = [];

                    if (!empty($item->textarea) && $item->textarea == true) {
                        $elementtype = 'textarea';
                        $params = ['rows' => 6];
                    } else {
                        // Default element type.
                        $elementtype = 'text';
                    }

                    // For the production environment, disable the field.
                    if ($eid == '-1') {
                        $params = $params + ['disabled' => 1];
                    }

                    $group[] = &$mform->createElement($elementtype, $key, '', $params);
                    $mform->setDefault($key, $value);
                    $mform->setType($key, PARAM_RAW);
                }

                // Core's form templates print a group label unescaped, so the names are escaped here.
                $grouplabel = s($plugin . ' | ' . $configname);
                $groupname = self::group_name($plugin, $configname);
                $mform->addGroup($group, $groupname, $grouplabel, ' ', false);

                $notifications = $this->get_admin_setting_notifications($configname, $plugin);

                if (!empty($notifications)) {
                    $mform->addHelpButton(
                        $groupname,
                        'configuration',
                        'cleaner_environment_matrix',
                        a: implode('<br>', $notifications)
                    );
                }
            }
        }
    }

    /**
     * The name of a setting's row group, unique per plugin and setting.
     *
     * Two plugins may have settings of the same name: rows named after the setting alone would share a group
     * name, and the second row's help button would attach to the first. The hash keeps the name a plain
     * identifier whatever characters the plugin or the setting name hold.
     *
     * @param string $plugin
     * @param string $configname
     * @return string
     */
    private static function group_name(string $plugin, string $configname): string {
        return 'group_' . sha1(json_encode([$plugin, $configname]));
    }

    /**
     * Get the notifications to show as help beside a setting's row.
     *
     * Messages come from the core\hook\admin_setting_notification hook when the site has it (core Moodle
     * up to 5.3 does not); without any, a value forced in config.php gets core's 'configoverride' notice.
     *
     * @param string $configname
     * @param string $plugin
     * @return array HTML messages; those from the hook are cleaned with clean_text().
     */
    public function get_admin_setting_notifications(string $configname, string $plugin = ''): array {
        global $CFG;

        $notifications = [];

        if (class_exists('core\hook\admin_setting_notification')) {
            $setting = new \stdClass();
            $setting->name = $configname;
            $setting->plugin = $plugin;

            $notificationhook = new admin_setting_notification($setting);
            \core\di::get(\core\hook\manager::class)->dispatch($notificationhook);

            $hooknotifications = $notificationhook->get_notifications();

            if (!empty($hooknotifications)) {
                foreach ($hooknotifications as $notification) {
                    $notifications[] = clean_text($notification->get_message());
                }
            }
        }

        // If the setting is forced, add a notification.
        if (empty($notifications)) {
            if (matrix_local::is_forced_value($configname, $plugin)) {
                $notifications[] = get_string('configoverride', 'admin');
            }
        }
        return $notifications;
    }

    /**
     * Add the save and cancel buttons, when the form has at least one row.
     */
    private function render_submit_buttons() {
        $mform = $this->_form;

        $searchitems = $this->_customdata['searchitems'];
        $configitems = $this->_customdata['configitems'];

        if (!empty($configitems) || !empty($searchitems)) {
            $buttonarray = [];
            $buttonarray[] = &$mform->createElement('submit', 'submitbutton', get_string('savechanges'), ['class' => 'cb_header']);
            $buttonarray[] = &$mform->createElement('cancel');
            $mform->addGroup($buttonarray, 'buttonar', '', [' '], false);
            $mform->closeHeaderBefore('buttonar');
        }
    }
}
