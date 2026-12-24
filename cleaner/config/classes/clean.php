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

namespace cleaner_config;

/**
 * Data cleaner class for config: deletes core and plugin settings whose name or value matches a pattern, with the copies
 * core keeps of them (its cache, the config changes log and the admin presets), and every secret in those two logs.
 *
 * @package    cleaner_config
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the progress output of the wash.
     */
    const TASK = 'Removing config settings';

    /**
     * Define the config names and values to be cleaned.
     *
     * One raw LIKE pattern per non-empty line of the names and vals settings (% is a wildcard), so case
     * sensitivity follows the database.
     *
     * @return array [$where, $params]: the name patterns then the value patterns joined with OR, '' when both
     *         settings are empty.
     */
    public static function get_where() {
        [$namewhere, $nameparams] = self::get_name_where();
        [$valuewhere, $valueparams] = self::get_value_where();
        if ($namewhere && $valuewhere) {
            return ["$namewhere OR $valuewhere", array_merge($nameparams, $valueparams)];
        }
        return $namewhere ? [$namewhere, $nameparams] : [$valuewhere, $valueparams];
    }

    /**
     * The name patterns of {@see get_where()} on their own.
     *
     * The settings preview needs them apart from the value patterns: a row matched by its value alone tells
     * something about the value, which may be a secret.
     *
     * @return array [$where, $params]: one "name LIKE ?" per pattern joined with OR, '' when there is none.
     */
    public static function get_name_where(): array {
        return self::patterns_where('name', 'names');
    }

    /**
     * The value patterns of {@see get_where()} on their own.
     *
     * @return array [$where, $params]: one "value LIKE ?" per pattern joined with OR, '' when there is none.
     */
    public static function get_value_where(): array {
        return self::patterns_where('value', 'vals');
    }

    /**
     * One LIKE condition on a column per non-empty line of a setting of this cleaner.
     *
     * @param string $column The column the patterns match (name or value).
     * @param string $setting The setting holding the patterns (names or vals).
     * @return array [$where, $params], '' when the setting holds no pattern.
     */
    private static function patterns_where(string $column, string $setting): array {
        // The settings may not be saved yet.
        $patterns = \local_datacleaner\lib::split_list(get_config('cleaner_config', $setting) ?: '');

        $where = '';
        $params = [];
        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);
            if (empty($pattern)) {
                continue;
            }
            if ($where) {
                $where .= " OR ";
            }
            $where .= " {$column} LIKE ?";
            $params[] = $pattern;
        }
        return [$where, $params];
    }

    /** @var int Ids per query when a list of row ids becomes bound parameters (PostgreSQL allows 65535 per statement). */
    const ID_CHUNK = 10000;

    /**
     * Tables that hold values settings once had, each with the columns holding one: the config changes log, which keeps the
     * old and the new value in clear unless the setting is a password one, and the presets saved by Site admin presets.
     */
    const HISTORY_TABLES = [
        'config_log' => ['value', 'oldvalue'],
        'adminpresets_it' => ['value'],
    ];

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        global $DB;

        [$where, $params] = self::get_where();

        if ($where) {
            self::new_task(2);
            if (self::$options['dryrun']) {
                $count = $DB->count_records_select('config', $where, $params);
                echo "Would delete {$count} records from the config table.\n";
            } else {
                $names = $DB->get_fieldset_select('config', 'name', $where, $params);
                $DB->delete_records_select("config", $where, $params);
                self::forget_core_settings($names);
            }
            self::next_step();
            if (self::$options['dryrun']) {
                $count = $DB->count_records_select('config_plugins', $where, $params);
                echo "Would delete {$count} records from the config_plugins table.\n";
            } else {
                $plugins = array_unique($DB->get_fieldset_select('config_plugins', 'plugin', $where, $params));
                $DB->delete_records_select("config_plugins", $where, $params);
                \cache_helper::invalidate_by_definition('core', 'config', [], array_values($plugins));
            }
            self::next_step();
        }

        self::clean_history();
    }

    /**
     * Drop the copies of deleted core settings that core reads instead of the table: this process's $CFG, the shared
     * configuration cache and, for the site identifier, the bootstrap files.
     *
     * A setting config.php forces stays in $CFG. Core makes a new site identifier the first time it needs one; the
     * bootstrap file of the other web nodes goes with the purge at the end of the wash.
     *
     * @param string[] $names Names of the deleted settings.
     */
    private static function forget_core_settings(array $names): void {
        global $CFG;

        foreach ($names as $name) {
            if (!array_key_exists($name, $CFG->config_php_settings)) {
                unset($CFG->$name);
            }
        }
        if (in_array('siteidentifier', $names, true)) {
            foreach ([$CFG->cachedir, $CFG->localcachedir] as $directory) {
                if (file_exists($directory . '/bootstrap.php')) {
                    unlink($directory . '/bootstrap.php');
                }
            }
        }
        \cache_helper::invalidate_by_definition('core', 'config', [], 'core');
    }

    /**
     * Delete the rows of {@see HISTORY_TABLES} that hold a value the wash removes, and the standard log's copies of the
     * deleted config changes; a dry run only counts.
     *
     * A row goes when its name matches a name pattern, when a value matches a value pattern, or when
     * {@see \local_datacleaner\local\secrets::is_secret_setting()} says it holds a secret, whatever the patterns. The rows
     * the plugin itself wrote stay, this wash's own trace among them. A preset applied on production loses its
     * rollback of the deleted changes, which would bring the values back.
     */
    private static function clean_history(): void {
        global $DB;

        foreach (self::HISTORY_TABLES as $table => $columns) {
            $ids = self::history_ids($table, $columns);
            if (self::$options['dryrun']) {
                echo 'Would delete ' . count($ids) . " records from the {$table} table.\n";
                continue;
            }
            foreach (array_chunk($ids, self::ID_CHUNK) as $chunk) {
                if ($table === 'adminpresets_it') {
                    $DB->delete_records_list('adminpresets_it_a', 'itemid', $chunk);
                }
                $DB->delete_records_list($table, 'id', $chunk);
            }
        }

        // Every config change is also an event, with both values in its data.
        if (!self::$options['dryrun'] && $DB->get_manager()->table_exists('logstore_standard_log')) {
            $DB->delete_records_select(
                'logstore_standard_log',
                "eventname = :eventname AND NOT EXISTS (
                    SELECT 1 FROM {config_log} cl WHERE cl.id = {logstore_standard_log}.objectid)",
                ['eventname' => '\\' . \core\event\config_log_created::class]
            );
        }
    }

    /**
     * The ids of the rows of a history table to delete, see {@see clean_history()}.
     *
     * @param string $table The table, with plugin and name columns.
     * @param string[] $columns The columns holding a value.
     * @return int[]
     */
    private static function history_ids(string $table, array $columns): array {
        global $DB;

        [$where, $params] = self::get_name_where();
        $conditions = $where ? [$where] : [];
        foreach ($columns as $column) {
            [$where, $valueparams] = self::patterns_where($column, 'vals');
            if ($where) {
                $conditions[] = $where;
                $params = array_merge($params, $valueparams);
            }
        }
        $own = "COALESCE(plugin, '') <> 'local_datacleaner'";
        $ids = [];
        if ($conditions) {
            $select = '(' . implode(' OR ', $conditions) . ") AND {$own}";
            $ids = array_fill_keys($DB->get_fieldset_select($table, 'id', $select, $params), true);
        }

        $rows = $DB->get_recordset_select($table, $own, [], '', 'id, plugin, name, ' . implode(', ', $columns));
        foreach ($rows as $row) {
            foreach ($columns as $column) {
                if (
                    !isset($ids[$row->id]) && (string) $row->$column !== '' && \local_datacleaner\local\secrets::is_secret_setting(
                        $row->plugin === 'none' ? 'core' : (string) $row->plugin,
                        $row->name,
                        $row->$column
                    )
                ) {
                    $ids[$row->id] = true;
                }
            }
        }
        $rows->close();
        return array_map('intval', array_keys($ids));
    }
}
