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

    /**
     * Is the admin setting a password type setting?
     *
     * @param mixed $setting An admin_setting instance.
     * @return bool
     */
    public static function is_password_setting($setting): bool {
        return secrets::is_password_setting($setting);
    }

    /**
     * Returns the list of settings that contain secrets (passwords, keys, tokens, etc).
     *
     * @return array Keyed by plugin ('core' for core settings), then setting name.
     */
    public static function get_secret_settings(): array {
        return secrets::get_secret_settings();
    }

    /**
     * Returns true if the admin tree or the admin presets list declares the setting secret.
     *
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function is_secret(string $configname, string $plugin): bool {
        return secrets::is_secret($configname, $plugin);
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
     * Must this value of this setting be hidden: a production value of a forced setting, or a production value
     * the shared rule calls secret ({@see secrets::is_secret_setting()}: name, admin tree, admin presets list,
     * value shape)?
     *
     * @param mixed $value
     * @param string $configname
     * @param string $plugin
     * @return bool
     */
    public static function is_redacted($value, string $configname, string $plugin): bool {
        return lib::is_production_site()
            && (self::is_forced_value($configname, $plugin) || secrets::is_secret_setting($plugin, $configname, $value));
    }

    /**
     * Redact a value on production if the setting is forced or the shared rule calls it secret
     * ({@see secrets::mask_setting()}). Empty values are left as is.
     *
     * @param mixed $value
     * @param string $configname
     * @param string $plugin
     * @return mixed
     */
    public static function redact_value($value, string $configname, string $plugin) {
        if ($value === null || $value === false || $value === '' || !lib::is_production_site()) {
            return $value;
        }
        if (self::is_forced_value($configname, $plugin)) {
            return self::REDACTED;
        }
        return secrets::mask_setting($plugin, $configname, $value);
    }

    /**
     * Is the setting forced in config.php and one whose value must not reach the matrix off production?
     *
     * Off production a forced value is this server's live one, which core's own settings page never shows for a
     * password. The matrix gives it an empty prefill instead of the mask, because the cell is an editable field
     * whose content is saved. Hidden are: a password type, a value the shared rule calls secret
     * ({@see secrets::is_secret_setting()}) and a setting outside the admin tree, which core shows nowhere.
     * An ordinary tree setting stays visible: core displays it read-only anyway.
     *
     * @param string $configname
     * @param string $plugin
     * @param mixed $value The forced value.
     * @param bool $passwordtype Whether the setting is a password type of the admin tree.
     * @return bool
     */
    public static function is_forced_hidden(string $configname, string $plugin, $value, bool $passwordtype): bool {
        return self::is_forced_value($configname, $plugin)
            && (
                $passwordtype
                || secrets::is_secret_setting($plugin, $configname, $value)
                || !secrets::is_in_admin_tree($configname, $plugin)
            );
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
     * The value a search result shows: empty for a forced value {@see is_forced_hidden()} hides off production, else the value
     * {@see redact_value()} gives.
     *
     * @param mixed $value The setting's value.
     * @param string $configname
     * @param string $plugin
     * @param bool $forcedpassword Whether {@see is_forced_hidden()} holds.
     * @return mixed
     */
    private static function search_value($value, string $configname, string $plugin, bool $forcedpassword) {
        if ($forcedpassword && !lib::is_production_site()) {
            return '';
        }
        return self::redact_value($value, $configname, $plugin);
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
     * rows other than 'version' by plugin, name or value. A setting whose value is hidden (on production a
     * redacted one, anywhere a password forced in config.php) is left out when only its value matched.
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
                $forcedpassword = self::is_forced_hidden(
                    $record->name,
                    $record->plugin,
                    $value,
                    secrets::is_password_setting($setting)
                );
                $redact = $forcedpassword || self::is_redacted($value, $record->name, $record->plugin);

                // The admin search also matches on values, do not reveal that a redacted value matched.
                if (
                    $redact && !self::matches_non_value(
                        $search,
                        [$record->name, $record->plugin, $setting->visiblename, $setting->description]
                    )
                ) {
                    continue;
                }

                $record->value = self::search_value($value, $record->name, $record->plugin, $forcedpassword);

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
            $forcedpassword = self::is_forced_hidden(
                $record->name,
                $record->plugin,
                $value,
                secrets::is_password_type($record->name, $record->plugin)
            );
            if (
                ($forcedpassword || self::is_redacted($value, $record->name, $record->plugin)) &&
                !self::matches_non_value($search, [$record->name, $record->plugin])
            ) {
                continue;
            }

            $record->value = self::search_value($value, $record->name, $record->plugin, $forcedpassword);
            $record->textarea = false;
            // A setting already in the matrix is listed under the saved items, as in the admin tree loop above:
            // shown twice, its row would post the same field names twice.
            $record->display = !isset($configitems[$record->plugin][$record->name]);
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
        return secrets::is_forced_value($configname, $plugin);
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

    /**
     * The condition selecting saved values whose environment local_envbar no longer configures.
     *
     * Null without local_envbar or without any known environment: then every row would look orphaned (an
     * Environment bar not configured yet, or environments not refreshed), and none may be purged for that.
     *
     * @return array|null [$select, $params] for cleaner_environment_matrixd.
     */
    private static function orphan_select(): ?array {
        global $DB;

        if (!self::environmentbar_exists()) {
            return null;
        }
        $known = array_keys(self::filter_envbar_environments());
        if (!$known) {
            return null;
        }
        [$notin, $params] = $DB->get_in_or_equal($known, SQL_PARAMS_NAMED, 'env', false);
        return ["envid {$notin}", $params];
    }

    /**
     * How many saved values belong to environments local_envbar no longer configures?
     *
     * @return int 0 when {@see orphan_select()} cannot tell.
     */
    public static function count_orphan_values(): int {
        global $DB;

        $orphans = self::orphan_select();
        if ($orphans === null) {
            return 0;
        }
        return $DB->count_records_select('cleaner_environment_matrixd', $orphans[0], $orphans[1]);
    }

    /**
     * Delete the saved values of environments local_envbar no longer configures, and record it in the config log.
     *
     * The log names the environment ids and the number of rows, never a value.
     *
     * @return int The number of rows deleted.
     */
    public static function purge_orphan_values(): int {
        global $DB;

        $orphans = self::orphan_select();
        if ($orphans === null) {
            return 0;
        }
        [$select, $params] = $orphans;
        $count = $DB->count_records_select('cleaner_environment_matrixd', $select, $params);
        if ($count === 0) {
            return 0;
        }
        $envids = array_map('intval', $DB->get_fieldset_select('cleaner_environment_matrixd', 'DISTINCT envid', $select, $params));
        sort($envids);
        $DB->delete_records_select('cleaner_environment_matrixd', $select, $params);
        add_to_config_log(
            'matrix_orphans_purged',
            null,
            'envid ' . implode(',', $envids) . ': ' . $count . ' rows',
            'cleaner_environment_matrix'
        );
        return $count;
    }

    /**
     * Save a submission of the matrix form: write the values of ticked rows, delete those of unticked ones.
     *
     * Only environments local_envbar still configures are written, so a crafted post cannot create rows the page
     * never shows. Each insert, change and deletion adds a config log row naming the setting and the
     * environment id, never the value: matrix values are secrets copied from production.
     *
     * @param stdClass $data The form data, with selected[plugin][name] and config[plugin][name][envid].
     * @param array $searchitems The search results the form was built with, by plugin then name.
     */
    public static function save_submission(stdClass $data, array $searchitems): void {
        global $DB;

        $known = self::filter_envbar_environments();
        $select = $DB->sql_compare_text('config') . ' = ' . $DB->sql_compare_text(':config');
        $select .= ' AND ' . $DB->sql_compare_text('plugin') . ' = ' . $DB->sql_compare_text(':plugin');
        $select .= ' AND envid = :envid';

        $selected = !empty($data->selected) ? $data->selected : [];
        $config = !empty($data->config) ? $data->config : [];

        foreach ($selected as $plugin => $configs) {
            foreach ($configs as $name => $ticked) {
                $plugin = (string) $plugin;
                $name = (string) $name;
                $envs = $config[$plugin][$name] ?? [];
                foreach ($envs as $envid => $value) {
                    // The production column (-1) is never saved, nor an environment the page does not show.
                    if (!array_key_exists($envid, $known)) {
                        continue;
                    }
                    $key = ['plugin' => $plugin, 'config' => $name, 'envid' => (int) $envid];
                    $record = $DB->get_record_select('cleaner_environment_matrixd', $select, $key);
                    $label = "{$plugin}/{$name} envid {$key['envid']}";

                    if ($ticked != '1') {
                        // An unticked row deletes the values saved for it.
                        if ($record) {
                            $DB->delete_records('cleaner_environment_matrixd', ['id' => $record->id]);
                            add_to_config_log('matrix_value_deleted', null, $label, 'cleaner_environment_matrix');
                        }
                        continue;
                    }

                    $entry = $key + ['value' => (string) $value];
                    // A row added from the search results records whether the setting uses a textarea.
                    if (isset($searchitems[$plugin][$name])) {
                        $entry['textarea'] = $searchitems[$plugin][$name]->textarea;
                    }
                    if (!$record) {
                        $DB->insert_record('cleaner_environment_matrixd', $entry);
                        add_to_config_log('matrix_value_added', null, $label, 'cleaner_environment_matrix');
                    } else if ((string) $record->value !== $entry['value']) {
                        $entry['id'] = $record->id;
                        $DB->update_record('cleaner_environment_matrixd', $entry);
                        add_to_config_log('matrix_value_changed', null, $label, 'cleaner_environment_matrix');
                    }
                }
            }
        }
    }
}
