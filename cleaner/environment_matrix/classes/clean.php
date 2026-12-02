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
     *
     * Applies the values saved for the environment whose URL is this site's, then deletes the values saved
     * for every other environment unless the keepotherenvironments setting is on (the --reset option of the
     * CLI deletes them even then). The output names each setting but never prints a value: matrix values
     * are settings copied from production and may be secrets.
     */
    public static function execute() {
        global $CFG;

        $dryrun = !empty(self::$options['dryrun']);
        $verbose = !empty(self::$options['verbose']);
        $purge = !empty(self::$options['reset']) || !get_config('cleaner_environment_matrix', 'keepotherenvironments');

        self::debugmemory();

        // Warn, but continue, if the data cleaner and Environment bar production URLs disagree.
        $warning = local\matrix::get_production_config_warning();
        if ($warning) {
            mtrace("WARNING: {$warning}");
        }

        // The wash may write: bring the environment rows up to date with local_envbar first.
        if (!$dryrun) {
            local\matrix::refresh_environments();
        }
        $environments = local\matrix::get_environments();

        self::new_task(1);

        $current = null;
        foreach ($environments as $environment) {
            if ($environment->id > 0 && \local_datacleaner\lib::same_site($environment->wwwroot, $CFG->wwwroot)) {
                $current = $environment;
                break;
            }
        }

        if ($current) {
            self::apply_environment($current, $dryrun, $verbose);
        } else {
            mtrace('No environment of the matrix has this site\'s URL; no setting applied.');
        }

        if ($purge) {
            mtrace($current ? 'Deleting the values saved for the other environments.'
                : 'Deleting the values saved for every environment.');
            if (!$dryrun) {
                local\matrix::purge_other_environments($current ? (int) $current->id : null);
            }
        }

        self::next_step();
    }

    /**
     * Write every value saved for an environment, through set_config() and then the admin setting's own
     * write_setting() so that its validation and side effects run.
     *
     * @param \stdClass $environment The environment record.
     * @param bool $dryrun Only print what would be written.
     * @param bool $verbose Print each setting.
     */
    private static function apply_environment(\stdClass $environment, bool $dryrun, bool $verbose): void {
        $matrixdata = local\matrix::get_matrix_data($environment);

        // The admin tree holds only the settings the current user may configure,
        // so build it as the main admin.
        \core\session\manager::set_user(get_admin());

        // Build admin tree once for all setting lookups.
        $admintree = admin_get_root(true);

        foreach ($matrixdata as $items) {
            foreach ($items as $env) {
                $config = $env[$environment->id];

                // A core setting needs a null plugin: set_config() with 'core' would write to config_plugins.
                $config->plugin = ($config->plugin == 'core') ? null : $config->plugin;
                $label = ($config->plugin ?? 'core') . '/' . $config->config;

                if ($verbose) {
                    mtrace("set_config {$label} = " . \local_datacleaner\local\secrets::MASK);
                }
                if ($dryrun) {
                    continue;
                }
                set_config($config->config, $config->value, $config->plugin);

                // A settings page keys each setting by its plugin and name joined with no separator;
                // core settings have no plugin part.
                $elementname = $config->plugin . $config->config;

                $relevantobject = null;
                foreach ($admintree->search($config->config) as $node) {
                    if ($node->page instanceof \admin_settingpage && isset($node->page->settings->$elementname)) {
                        $relevantobject = $node->page->settings->$elementname;
                        break;
                    }
                }

                if ($relevantobject === null || $relevantobject->plugin != $config->plugin) {
                    continue;
                }
                if ($verbose) {
                    mtrace("write_setting {$label} = " . \local_datacleaner\local\secrets::MASK);
                }
                // Write the value just stored again through the setting, so its validation and any side
                // effects of its write_setting() run. Settings whose form data differs from the stored
                // value, such as durations, ignore it.
                $errors = $relevantobject->write_setting($relevantobject->get_setting());
                if ($errors != '') {
                    // An error message may quote the value: name the setting only.
                    mtrace("write_setting {$label} reported an error.");
                }
            }
        }
    }
}
