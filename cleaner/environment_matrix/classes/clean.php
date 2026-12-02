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

namespace cleaner_environment_matrix;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * Applies the environment matrix values saved for the environment whose URL is this site's wwwroot.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /** @var string Name printed in the wash output for this cleaner. */
    const TASK = 'Environment matrix configuration';

    /**
     * Get the settings section url: the matrix has its own admin page instead of a settings section.
     * @param string $name Section name (unused).
     * @return \moodle_url The URL of the matrix page.
     */
    public static function get_settings_section_url($name) {
        return new \moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
    }

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        global $CFG;

        $dryrun = (bool)self::$options['dryrun'];
        $verbose = (bool)self::$options['verbose'];
        $reset = (bool)self::$options['reset'];

        self::debugmemory();

        // Warn, but continue, if the data cleaner and Environment bar production URLs disagree.
        $warning = local\matrix::get_production_config_warning();
        if ($warning) {
            mtrace("WARNING: {$warning}");
        }

        $environments = local\matrix::get_environments();

        self::new_task(1);

        foreach ($environments as $environment) {
            // This should only match once.
            if ($environment->wwwroot == $CFG->wwwroot) {
                // With --reset, drop the values saved for every other environment.
                if ($reset) {
                    mtrace("Purging other environments data.");

                    if (!$dryrun) {
                        local\matrix::purge_data_except_environment($environment->id);
                    }
                }

                // Obtain the data for this environment only.
                $matrixdata = local\matrix::get_matrix_data($environment);

                // The admin tree holds only the settings the current user may configure,
                // so build it as the main admin.
                \core\session\manager::set_user(get_admin());

                // Build admin tree once for all setting lookups.
                $admintree = admin_get_root(true);

                // Process settings.
                foreach ($matrixdata as $plugin => $items) {
                    foreach ($items as $name => $env) {
                        $config = $env[$environment->id];

                        // A core setting needs a null plugin: set_config() with 'core' would write to config_plugins.
                        $config->plugin = ($config->plugin == 'core') ? null : $config->plugin;

                        // First, set config in database.
                        if ($verbose) {
                            mtrace("set_config('{$config->config}', '{$config->value}')");
                        }
                        if (!$dryrun) {
                            set_config($config->config, $config->value, $config->plugin);
                        }

                        // A settings page keys each setting by its plugin and name joined with no separator;
                        // core settings have no plugin part.
                        $configname = $config->config;
                        $pluginname = $config->plugin;
                        $elementname = $pluginname . $configname;

                        // Search the admintree for configname.
                        $nodes = $admintree->search($configname);
                        $relevantobject = '';

                        // Iterate through tree for specific page and elementname.
                        foreach ($nodes as $node) {
                            if ($node->page instanceof \admin_settingpage && isset($node->page->settings->$elementname)) {
                                // Should only ever be reached once, so break loop.
                                $relevantobject = $node->page->settings->$elementname;
                                break;
                            }
                        }

                        // Now perform any additional validation.
                        if ($verbose) {
                            // Show the additional write_settings.
                            mtrace("{$config->plugin}:{$relevantobject->name}->write_setting('{$config->value}')");
                        }
                        if ($relevantobject != '' && $relevantobject->plugin == $pluginname) {
                            // Read back the value just stored with set_config().
                            $settings = $relevantobject->get_setting();
                            // Write it again through the setting, so its validation and any side
                            // effects of its write_setting() run. Settings whose form data differs from
                            // the stored value, such as durations, ignore it.
                            $errors = $relevantobject->write_setting($settings);
                            // Log any errors that might have been thrown.
                            if ($errors != '') {
                                mtrace($errors);
                            }
                        }
                    }
                }

                break;
            }
        }

        self::next_step();
    }
}
