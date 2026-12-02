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
    /**
     * The rows the cleaner would delete, for the template.
     *
     * @return array Rows with plugin, name and value, the value masked when it looks secret.
     */
    public function get_rows(): array {
        global $DB;

        [$where, $params] = clean::get_where();
        if (!$where) {
            return [];
        }

        $rows = [];
        $core = $DB->get_records_sql("SELECT id, name, value FROM {config} WHERE ($where) ORDER BY name", $params);
        foreach ($core as $record) {
            $rows[] = ['plugin' => 'core', 'name' => $record->name, 'value' => secrets::mask($record->name, $record->value)];
        }
        $plugins = $DB->get_records_sql(
            "SELECT id, plugin, name, value FROM {config_plugins} WHERE ($where) ORDER BY plugin, name",
            $params
        );
        foreach ($plugins as $record) {
            $rows[] = [
                'plugin' => $record->plugin,
                'name' => $record->name,
                'value' => secrets::mask($record->name, $record->value),
            ];
        }
        return $rows;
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
        $rows = $this->get_rows();
        return $OUTPUT->render_from_template('cleaner_config/settings_preview', [
            'heading' => $this->visiblename,
            'hasrows' => !empty($rows),
            'rows' => $rows,
        ]);
    }
}
