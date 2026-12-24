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

namespace local_datacleaner;

/**
 * The install.xml of core and of the plugins core ships, for the tests that judge core's own field names.
 *
 * A third-party plugin of the site is left out: its names are its author's, and a site may have any.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait core_schema {
    /**
     * Read the files into one structure, as the cascade discovery does.
     *
     * @return \xmldb_structure
     */
    private static function core_schema(): \xmldb_structure {
        global $CFG;
        require_once($CFG->libdir . '/ddllib.php');

        $directories = [$CFG->libdir . '/db'];
        foreach (array_keys(\core_component::get_plugin_types()) as $type) {
            $standard = \core_plugin_manager::standard_plugins_list($type) ?: [];
            foreach (\core_component::get_plugin_list($type) as $name => $directory) {
                if (in_array($name, $standard, true)) {
                    $directories[] = $directory . '/db';
                }
            }
        }

        $schema = new \xmldb_structure('core');
        foreach ($directories as $directory) {
            $file = new \xmldb_file($directory . '/install.xml');
            if (!$file->fileExists() || !$file->loadXMLStructure()) {
                continue;
            }
            foreach ($file->getStructure()->getTables() as $table) {
                $table->setPrevious(null);
                $table->setNext(null);
                $schema->addTable($table);
            }
        }
        return $schema;
    }
}
