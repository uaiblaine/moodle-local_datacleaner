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
 * Data cleaner class for config: deletes core and plugin settings whose name or value matches a pattern.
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
                $DB->delete_records_select("config", $where, $params);
            }
            self::next_step();
            if (self::$options['dryrun']) {
                $count = $DB->count_records_select('config_plugins', $where, $params);
                echo "Would delete {$count} records from the config_plugins table.\n";
            } else {
                $DB->delete_records_select("config_plugins", $where, $params);
            }
            self::next_step();
        }
    }
}
