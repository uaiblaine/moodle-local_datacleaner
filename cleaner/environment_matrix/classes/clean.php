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
        // The rule cleaner_custom_sql_post follows for its own per-environment settings.
        $purge = !\local_datacleaner\clean::keeps_other_environments();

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
     * A dry run only prints the settings it would write: it neither switches the user nor builds the admin tree.
     * A real run builds the tree as the main admin and switches back to the previous user afterwards, even on an
     * exception. When write_setting() rejects a value, the setting gets back the value it had before (or none).
     *
     * @param \stdClass $environment The environment record.
     * @param bool $dryrun Only print what would be written.
     * @param bool $verbose Print each setting.
     */
    private static function apply_environment(\stdClass $environment, bool $dryrun, bool $verbose): void {
        global $USER;

        $matrixdata = local\matrix::get_matrix_data($environment);

        if ($dryrun) {
            if ($verbose) {
                foreach ($matrixdata as $items) {
                    foreach ($items as $env) {
                        $label = $env[$environment->id]->plugin . '/' . $env[$environment->id]->config;
                        mtrace("Would set_config {$label} = " . \local_datacleaner\local\secrets::MASK);
                    }
                }
            }
            return;
        }

        $previoususer = $USER;
        try {
            // The admin tree holds only the settings the current user may configure,
            // so build it as the main admin.
            \core\session\manager::set_user(get_admin());

            // Build admin tree once for all setting lookups.
            $admintree = admin_get_root(true);

            foreach ($matrixdata as $items) {
                foreach ($items as $env) {
                    self::apply_value($admintree, $env[$environment->id], $verbose);
                }
            }
        } finally {
            \core\session\manager::set_user($previoususer);
        }
    }

    /**
     * Write one saved value, then run it through its admin setting.
     *
     * The previous value comes back when the setting rejects the value and when it throws (the exception goes on).
     *
     * @param \admin_root $admintree The admin tree, built as the main admin.
     * @param \stdClass $config The saved matrix row (plugin, config, value).
     * @param bool $verbose Print the setting's name.
     */
    private static function apply_value(\admin_root $admintree, \stdClass $config, bool $verbose): void {
        global $DB;

        // A core setting needs a null plugin: set_config() with 'core' would write to config_plugins.
        $config->plugin = ($config->plugin == 'core') ? null : $config->plugin;
        $label = ($config->plugin ?? 'core') . '/' . $config->config;

        if ($verbose) {
            mtrace("set_config {$label} = " . \local_datacleaner\local\secrets::MASK);
        }

        // The stored row, not get_config(): a value forced in config.php hides what the database holds.
        if ($config->plugin === null) {
            $previous = $DB->get_field('config', 'value', ['name' => $config->config]);
        } else {
            $previous = $DB->get_field('config_plugins', 'value', ['plugin' => $config->plugin, 'name' => $config->config]);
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
            return;
        }
        if ($verbose) {
            mtrace("write_setting {$label} = " . \local_datacleaner\local\secrets::MASK);
        }
        // Write the value just stored again through the setting, so its validation and any side
        // effects of its write_setting() run. write_setting() takes the form's data, which get_setting()
        // rebuilds from the stored value (a duration or a multicheckbox differs from it).
        try {
            $errors = $relevantobject->write_setting($relevantobject->get_setting());
        } catch (\Throwable $e) {
            // A setting that throws leaves the value just stored in place: give back the previous one, then
            // let the caller see the exception.
            self::restore_value($config, $previous);
            throw $e;
        }
        if ($errors != '') {
            // The setting refused the value: leave what it had, not a value its validation rejects.
            self::restore_value($config, $previous);
            // An error message may quote the value: name the setting only.
            mtrace("write_setting {$label} reported an error; its previous value is kept.");
        }
    }

    /**
     * Give a setting back the value it had before apply_value() stored the saved one.
     *
     * @param \stdClass $config The saved matrix row (plugin, config, value); a core setting has a null plugin.
     * @param string|false $previous The stored value, or false when the setting had none.
     */
    private static function restore_value(\stdClass $config, $previous): void {
        if ($previous === false) {
            unset_config($config->config, $config->plugin);
        } else {
            set_config($config->config, $previous, $config->plugin);
        }
    }
}
