<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace cleaner_config;

use local_datacleaner\local\secrets;

/**
 * Settings page element listing the config rows the cleaner would delete, with secret values masked.
 *
 * The query runs and the table renders only when the page is displayed, not each time the admin tree is
 * built, and the rows are not part of the setting's description, so the admin search cannot find a
 * setting by one of its values.
 *
 * @package    cleaner_config
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_preview extends \admin_setting_heading {
    /** @var int The most rows the preview lists per table. */
    const LIMIT = 200;

    /**
     * The rows the cleaner would delete, and whether more match than are listed.
     *
     * A row matched by a name pattern is listed, its value masked when the shared rule calls it secret. A row
     * matched only by a value pattern is listed only when the rule says its value is not secret: its presence
     * would otherwise confirm that a secret matches the pattern, one LIKE wildcard at a time. Hidden rows are
     * neither listed nor counted, since a count is the same oracle; the wash deletes them all the same.
     *
     * @return array With rows (plugin, name, value) and more (true when a table had more visible rows than
     *         {@see LIMIT}).
     */
    public function get_preview(): array {
        $rows = [];
        $more = false;
        foreach (['config', 'config_plugins'] as $table) {
            [$tablerows, $tablemore] = $this->get_table_rows($table);
            $rows = array_merge($rows, $tablerows);
            $more = $more || $tablemore;
        }
        return ['rows' => $rows, 'more' => $more];
    }

    /**
     * The rows the cleaner would delete, for the template.
     *
     * @return array Rows with plugin, name and value, as {@see get_preview()} lists them.
     */
    public function get_rows(): array {
        return $this->get_preview()['rows'];
    }

    /**
     * The visible rows of one table, at most {@see LIMIT}, sorted by plugin and name.
     *
     * @param string $table config or config_plugins.
     * @return array [rows, more]: more is true when the table has more visible rows than the limit.
     */
    private function get_table_rows(string $table): array {
        global $DB;

        [$namewhere, $nameparams] = clean::get_name_where();
        [$valuewhere, $valueparams] = clean::get_value_where();
        $fields = ($table === 'config') ? 'id, name, value' : 'id, plugin, name, value';
        $order = ($table === 'config') ? 'name, id' : 'plugin, name, id';

        $rows = [];
        if ($namewhere) {
            $records = $DB->get_records_sql(
                "SELECT {$fields} FROM {{$table}} WHERE ({$namewhere}) ORDER BY {$order}",
                $nameparams,
                0,
                self::LIMIT + 1
            );
            foreach ($records as $record) {
                $record = self::with_plugin($record);
                $rows[] = $this->row($record, secrets::mask_setting($record->plugin, $record->name, $record->value));
            }
        }

        if ($valuewhere && count($rows) <= self::LIMIT) {
            // Rows a name pattern matches are listed above; the rest stream until enough visible ones are found,
            // so the limit counts what is shown and says nothing about hidden rows.
            $where = $valuewhere;
            $params = $valueparams;
            if ($namewhere) {
                $where = "({$valuewhere}) AND NOT ({$namewhere})";
                $params = array_merge($valueparams, $nameparams);
            }
            $records = $DB->get_recordset_sql("SELECT {$fields} FROM {{$table}} WHERE {$where} ORDER BY {$order}", $params);
            foreach ($records as $record) {
                if (count($rows) > self::LIMIT) {
                    break;
                }
                $record = self::with_plugin($record);
                if (secrets::is_secret_setting($record->plugin, $record->name, $record->value)) {
                    continue;
                }
                $rows[] = $this->row($record, $record->value);
            }
            $records->close();
        }

        $more = count($rows) > self::LIMIT;
        $rows = array_slice($rows, 0, self::LIMIT);
        usort($rows, fn($a, $b) => [$a['plugin'], $a['name']] <=> [$b['plugin'], $b['name']]);
        return [$rows, $more];
    }

    /**
     * One row of the template.
     *
     * @param \stdClass $record The config or config_plugins record, with plugin.
     * @param mixed $value The value to show.
     * @return array
     */
    private function row(\stdClass $record, $value): array {
        return ['plugin' => $record->plugin, 'name' => $record->name, 'value' => $value];
    }

    /**
     * Give a {config} record the plugin name core settings go by.
     *
     * @param \stdClass $record A config or config_plugins record.
     * @return \stdClass The record, with plugin set.
     */
    private static function with_plugin(\stdClass $record): \stdClass {
        $record->plugin = $record->plugin ?? 'core';
        return $record;
    }

    /**
     * Render the table through the cleaner_config/settings_preview template.
     *
     * @param mixed $data Unused.
     * @param string $query Unused.
     * @return string HTML
     */
    public function output_html($data, $query = '') {
        global $OUTPUT;
        $preview = $this->get_preview();
        return $OUTPUT->render_from_template('cleaner_config/settings_preview', [
            'heading' => $this->visiblename,
            'hasrows' => !empty($preview['rows']),
            'rows' => $preview['rows'],
            'more' => $preview['more'],
        ]);
    }
}
