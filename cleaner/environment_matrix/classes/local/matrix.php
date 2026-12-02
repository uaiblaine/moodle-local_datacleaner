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

namespace cleaner_environment_matrix\local;

use admin_setting_confightmleditor;
use admin_setting_configtextarea;
use admin_setting_heading;
use local_datacleaner\lib;
use local_datacleaner\local\envbar;
use local_datacleaner\local\secrets;
use stdClass;

/**
 * Environment matrix class.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class matrix {
    /** @var string Placeholder displayed instead of secret or forced production values. */
    const REDACTED = secrets::MASK;

    /** @var array|null Cache of secret settings, keyed by plugin then setting name. */
    private static $secretsettings = null;

    /**
     * Is the admin setting a password type setting?
     *
     * @param mixed $setting An admin_setting instance.
     * @return bool
     */
    public static function is_password_setting($setting): bool {
        return $setting instanceof \admin_setting_configpasswordunmask
            || $setting instanceof \admin_setting_encryptedpassword;
    }

    /**
     * Returns the list of settings that contain secrets (passwords, keys, tokens, etc).
     *
     * This is built from the password type settings in the admin tree and from the
     * admin presets "sensible settings" list.
     *
     * @return array Keyed by plugin ('core' for core settings), then setting name.
     */
    public static function get_secret_settings(): array {
        global $CFG;

        if (self::$secretsettings !== null) {
            return self::$secretsettings;
        }

        $secrets = [];

        // Settings flagged as sensitive by admin presets, in the format name@@plugin.
        $sensible = get_config('adminpresets', 'sensiblesettings');
        if (!empty($sensible)) {
            foreach (explode(',', $sensible) as $entry) {
                $parts = explode('@@', trim($entry));
                if (count($parts) != 2 || $parts[0] === '') {
                    continue;
                }
                [$name, $plugin] = $parts;
                $plugin = ($plugin === '' || $plugin === 'none') ? 'core' : $plugin;
                $secrets[$plugin][$name] = true;
            }
        }

        // Password type settings from the admin tree.
        require_once($CFG->libdir . '/adminlib.php');
        self::collect_password_settings(admin_get_root(), $secrets);

        self::$secretsettings = $secrets;
        return $secrets;
    }

    /**
     * Recursively collect password settings from an admin tree node.
     *
     * @param mixed $node An admin tree node.
     * @param array $secrets Collected secrets, keyed by plugin then setting name.
     */
    private static function collect_password_settings($node, array &$secrets): void {
        if ($node instanceof \admin_settingpage) {
            foreach ((array) $node->settings as $setting) {
                if (self::is_password_setting($setting)) {
                    $plugin = empty($setting->plugin) ? 'core' : $setting->plugin;
                    $secrets[$plugin][$setting->name] = true;
                }
            }
        } else if ($node instanceof \admin_category && method_exists($node, 'get_children')) {
            foreach ($node->get_children() as $child) {
                self::collect_password_settings($child, $secrets);
            }
        }
    }

    /**
     * Returns true if the setting holds a secret value.
     *
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function is_secret(string $configname, string $plugin): bool {
        $plugin = empty($plugin) ? 'core' : $plugin;
        $secrets = self::get_secret_settings();
        return !empty($secrets[$plugin][$configname]);
    }

    /**
     * Returns true if the setting name looks like a secret.
     *
     * @param string $configname
     * @return bool
     */
    public static function is_secret_like(string $configname): bool {
        return secrets::is_secret_name($configname);
    }

    /**
     * Returns true if the value of this setting must not be displayed.
     *
     * Only production values are redacted: they are the live ones, and a non-production value shown in an
     * editable field must not be replaced by the mask on save. On production (by the data cleaner's or the
     * Environment bar's URL), secrets, settings whose name looks like a secret and values forced in
     * config.php are redacted; {@see redact_value()} also redacts a value that looks like a secret.
     *
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function should_redact(string $configname, string $plugin): bool {
        return lib::is_production_site() &&
            (
                self::is_forced_value($configname, $plugin) ||
                self::is_secret($configname, $plugin) ||
                self::is_secret_like($configname)
            );
    }

    /**
     * Must this value of this setting be hidden: a production value of a secret or forced setting, or a
     * production value shaped like a secret ({@see secrets::looks_secret()}), whatever the setting is called?
     *
     * @param mixed $value
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function is_redacted($value, string $configname, string $plugin): bool {
        return self::should_redact($configname, $plugin)
            || (lib::is_production_site() && secrets::looks_secret($value));
    }

    /**
     * Redact a value if the setting is a secret or forced, or the value looks like a secret, on production.
     * Empty values are left as is.
     *
     * @param mixed $value
     * @param string $configname
     * @param string $plugin
     * @return mixed
     */
    public static function redact_value($value, string $configname, string $plugin) {
        if ($value === null || $value === false || $value === '') {
            return $value;
        }
        return self::is_redacted($value, $configname, $plugin) ? self::REDACTED : $value;
    }

    /**
     * Does the search term match the setting by anything other than its value?
     *
     * Used to prevent the search from being used as an oracle to discover secret values.
     *
     * @param string $search
     * @param array $fields Strings to match against (name, plugin, visible name, description).
     * @return bool - True if the search term matches the setting by anything other than its value, false otherwise.
     */
    private static function matches_non_value(string $search, array $fields): bool {
        $search = \core_text::strtolower($search);
        foreach ($fields as $field) {
            if ($field !== null && strpos(\core_text::strtolower((string) $field), $search) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check that the data cleaner and Environment bar production URLs are both set and equal.
     *
     * The matrix relies on Environment bar to identify production (the Production column), and
     * on the data cleaner production URL for redaction. These must agree.
     *
     * @param bool $html Escape the URLs in the message for HTML output.
     * @return string|null A warning message if there is a problem, null if the configuration is consistent.
     */
    public static function get_production_config_warning(bool $html = false): ?string {
        $original = lib::get_original_wwwroot();
        $envbar = lib::get_envbar_prod_wwwroot();

        if (empty($original)) {
            $key = 'prodconfig_nooriginalwwwroot';
        } else if (empty($envbar)) {
            $key = 'prodconfig_noenvbarprodwwwroot';
        } else if (!lib::same_site($original, $envbar)) {
            $key = 'prodconfig_mismatch';
        } else {
            return null;
        }

        // The message is printed and logged: no user or password of a URL goes into it.
        $original = lib::redact_url((string) $original);
        $envbar = lib::redact_url((string) $envbar);
        $a = (object) [
            'original' => $html ? s($original) : $original,
            'envbar' => $html ? s($envbar) : $envbar,
        ];
        return get_string($key, 'cleaner_environment_matrix', $a);
    }

    /**
     * Checks to see if environment bar is installed and exists.
     * @return bool
     */
    public static function environmentbar_exists() {
        return \core\di::get(envbar::class)->is_installed();
    }

    /**
     * Find the settings matching a search term, for adding them to the matrix.
     *
     * Searches the admin tree first (name, label, description, value or default), then the config_plugins
     * rows other than 'version' by plugin, name or value. On production, a redacted setting matched only
     * by its value is left out.
     *
     * @param string $search
     * @param array $configitems Settings already in the matrix, as returned by get_matrix_data(); their
     *        results get display = false.
     * @return array Records with plugin, name, value, textarea and display, keyed by plugin then name.
     */
    public static function search($search, $configitems = []) {
        global $DB;
        $result = [];

        $adminroot = admin_get_root();
        $findings = $adminroot->search($search);

        foreach ($findings as $found) {
            $settings = $found->settings;

            foreach ($settings as $setting) {
                // Prevent heading types from populating the list. There is nothing to configure.
                if ($setting instanceof admin_setting_heading) {
                    continue;
                }

                $record = new stdClass();

                $record->plugin = (empty($setting->plugin) ? 'core' : $setting->plugin);
                $record->name = $setting->name;

                $value = get_config($record->plugin, $record->name);
                $redact = self::is_redacted($value, $record->name, $record->plugin);

                // The admin search also matches on values, do not reveal that a redacted value matched.
                if (
                    $redact && !self::matches_non_value(
                        $search,
                        [$record->name, $record->plugin, $setting->visiblename, $setting->description]
                    )
                ) {
                    continue;
                }

                $record->value = self::redact_value($value, $record->name, $record->plugin);

                $record->textarea = false;
                $record->display = true;

                // Identify that this is a text area, during search.
                if (
                    $setting instanceof admin_setting_configtextarea ||
                    $setting instanceof admin_setting_confightmleditor
                ) {
                    $record->textarea = true;
                }

                // A setting already in the matrix is listed under the saved items, not the search results.
                if (array_key_exists($record->plugin, $configitems)) {
                    if (array_key_exists($record->name, $configitems[$record->plugin])) {
                        $record->display = false;
                    }
                }

                $result[$record->plugin][$record->name] = $record;
            }
        }

        // Get all configs that match the search term from config_plugins.
        $likeplugin = $DB->sql_like('plugin', ':likeplugin');
        $likename = $DB->sql_like('name', ':likename');
        $notlikename = $DB->sql_like('name', ':notlikename', true, true, true);
        $likevalue = $DB->sql_like('value', ':likevalue');
        $nontreefindings = $DB->get_records_sql(
            "SELECT *
               FROM {config_plugins}
              WHERE ({$likeplugin}
                 OR {$likename}
                 OR {$likevalue})
                AND $notlikename",
            [
                'likeplugin' => '%' . $DB->sql_like_escape($search) . '%',
                'likename' => '%' . $DB->sql_like_escape($search) . '%',
                'likevalue' => '%' . $DB->sql_like_escape($search) . '%',
                'notlikename' => 'version',
            ]
        );

        // Add those to the result array as well.
        foreach ($nontreefindings as $setting) {
            $record = new stdClass();
            $record->plugin = (empty($setting->plugin) ? 'core' : $setting->plugin);
            $record->name = $setting->name;

            // Do not reveal that a redacted value matched the search term.
            $value = get_config($record->plugin, $record->name);
            if (
                self::is_redacted($value, $record->name, $record->plugin) &&
                !self::matches_non_value($search, [$record->name, $record->plugin])
            ) {
                continue;
            }

            $record->value = self::redact_value($value, $record->name, $record->plugin);
            $record->textarea = false;
            $record->display = true;
            // Make sure we don't overwrite things that have already been added to the result array,
            // as they might have been created as admin_setting_configtextarea or admin_setting_confightmleditor,
            // and we won't be able to tell that here.
            if (empty($result[$record->plugin][$record->name])) {
                $result[$record->plugin][$record->name] = $record;
            }
        }

        return $result;
    }

    /**
     * Get the environments configured in local_envbar, as saved in cleaner_environment_matrix.
     *
     * Reads only: {@see refresh_environments()} brings the rows up to date, on a POST or in the wash. On the
     * production site (local_envbar's production URL), the Production pseudo-environment (id -1) comes first.
     * Without local_envbar there are no environments.
     *
     * @return array Environment records keyed by id.
     */
    public static function get_environments() {
        global $CFG;

        $records = self::filter_envbar_environments();

        $data = [];

        $prodwwwroot = lib::get_envbar_prod_wwwroot();
        if ($prodwwwroot !== null && lib::same_site($prodwwwroot, $CFG->wwwroot)) {
            // On the production system, show the production column to assist with setting config data.
            $prod = new stdClass();
            $prod->id = -1;
            $prod->environment = 'Production';
            $prod->wwwroot = $prodwwwroot;
            $data = ['-1' => $prod];
        }

        // The Production environment will be the first element of this array.
        return $data + $records;
    }

    /**
     * Do the saved environment rows lag behind local_envbar (an environment without a row, or a renamed one)?
     *
     * @return bool
     */
    public static function environments_need_refresh(): bool {
        global $DB;

        $rows = $DB->get_records('cleaner_environment_matrix');
        foreach (\core\di::get(envbar::class)->get_records() as $env) {
            $found = false;
            foreach ($rows as $row) {
                if ($row->wwwroot == $env->matchpattern) {
                    $found = $row->environment == $env->showtext;
                    break;
                }
            }
            if (!$found) {
                return true;
            }
        }
        return false;
    }

    /**
     * Insert or update a cleaner_environment_matrix row for each local_envbar environment, matched on its URL.
     *
     * @return bool False when local_envbar is not installed.
     */
    public static function refresh_environments() {
        global $DB;

        if (!self::environmentbar_exists()) {
            return false;
        }

        foreach (\core\di::get(envbar::class)->get_records() as $env) {
            $select = $DB->sql_compare_text('wwwroot') . ' = ' . $DB->sql_compare_text(':wwwroot');
            $params = ['wwwroot' => $env->matchpattern];
            $record = $DB->get_record_select('cleaner_environment_matrix', $select, $params);

            $data = new stdClass();
            $data->environment = $env->showtext;
            $data->wwwroot = $env->matchpattern;

            if (empty($record)) {
                $DB->insert_record('cleaner_environment_matrix', $data);
            } else if ($record->environment != $data->environment) {
                $data->id = $record->id;
                $DB->update_record('cleaner_environment_matrix', $data);
            }
        }

        return true;
    }

    /**
     * Returns the saved environments that local_envbar still configures.
     *
     * Environments deleted from the Environment bar config are left out, although their rows remain.
     *
     * @return array Records keyed by id; empty when local_envbar is not installed.
     */
    public static function filter_envbar_environments() {
        global $DB;

        $environments = \core\di::get(envbar::class)->get_records();
        if (!$environments) {
            return [];
        }

        $records = $DB->get_records('cleaner_environment_matrix');

        $display = [];

        foreach ($environments as $env) {
            foreach ($records as $key => $record) {
                if ($record->wwwroot == $env->matchpattern) {
                    $display[$key] = $records[$key];
                }
            }
        }

        return $display;
    }

    /**
     * Obtains the saved matrix values for all or a specified environment.
     *
     * On the production site each setting also gets a Production entry (envid '-1') holding the live value,
     * redacted for secret or forced settings.
     *
     * @param stdClass|null $environment
     * @return array Records keyed by plugin, then setting name, then environment id.
     */
    public static function get_matrix_data($environment = null) {
        global $DB;

        $data = [];

        $params = [];

        if (!empty($environment)) {
            $params['envid'] = $environment->id;
        }

        $records = $DB->get_records('cleaner_environment_matrixd', $params);

        $isprod = lib::is_production_site();

        foreach ($records as $record) {
            if ($isprod) {
                // This is a production site.
                // Create a copy of the record that will be displayed in the first column.
                $prodrecord = clone $record;
                $prodrecord->name = $record->config;
                $prodrecord->value = self::redact_value(
                    get_config($record->plugin, $record->config),
                    $record->config,
                    $record->plugin
                );
                $prodrecord->envid = '-1';
                $prodrecord->id = '-1';

                $data[$record->plugin][$record->config]['-1'] = $prodrecord;
            }

            $data[$record->plugin][$record->config][$record->envid] = $record;
        }

        return $data;
    }

    /**
     * Returns true if the config value is forced (defined in config.php).
     *
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function is_forced_value(string $configname, string $plugin): bool {
        global $CFG;
        if ($plugin == 'core' || empty($plugin)) {
            return array_key_exists($configname, $CFG->config_php_settings);
        } else {
            return array_key_exists($plugin, $CFG->forced_plugin_settings) &&
                   array_key_exists($configname, $CFG->forced_plugin_settings[$plugin]);
        }
    }

    /**
     * Delete the saved values of every environment except the given one.
     *
     * @param int|null $keepenvid Id of the environment to keep; null deletes the values of every environment,
     *                            said explicitly so that a missing or 0 id never means "all".
     */
    public static function purge_other_environments(?int $keepenvid): void {
        global $DB;

        if ($keepenvid === null) {
            $DB->delete_records('cleaner_environment_matrixd');
            return;
        }
        $DB->delete_records_select('cleaner_environment_matrixd', 'envid <> :envid', ['envid' => $keepenvid]);
    }
}
