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

/**
 * Upgrade steps of the custom SQL post-wash cleaner.
 *
 * @package    cleaner_custom_sql_post
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the cleaner.
 *
 * @param int $oldversion The version the site had.
 * @return bool
 */
function xmldb_cleaner_custom_sql_post_upgrade($oldversion) {
    if ($oldversion < 2026120200) {
        // The per-environment keys now carry a hash of the environment's name, so two names with one slug no
        // longer share their SQL. A legacy key shared by several environments cannot be assigned to one.
        $left = \cleaner_custom_sql_post\clean::rename_legacy_env_keys();
        foreach ($left as $legacykey => $showtexts) {
            mtrace("cleaner_custom_sql_post: the SQL saved as {$legacykey} was not moved: it may belong to any of '" .
                implode("', '", $showtexts) . "', or the new key already holds SQL. Read it with " .
                "admin/cli/cfg.php --component=cleaner_custom_sql_post --name={$legacykey} and paste it into the " .
                "right environment's setting; the next wash deletes it with the other environments' SQL.");
        }
        upgrade_plugin_savepoint(true, 2026120200, 'cleaner', 'custom_sql_post');
    }

    return true;
}
