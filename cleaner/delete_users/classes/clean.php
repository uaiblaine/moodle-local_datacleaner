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

namespace cleaner_delete_users;

/**
 * Deletes the user rows that the configured criteria do not keep.
 *
 * Users are deleted with plain SQL rather than delete_user(); the related rows go through the
 * ON DELETE CASCADE foreign keys that {@see \local_datacleaner\schema_add_cascade_delete} adds.
 *
 * @package    cleaner_delete_users
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the wash output for this cleaner.
     *
     * @var string
     */
    const TASK = 'Removing old users';

    /**
     * Makes the wash add cascading foreign keys before this cleaner runs.
     *
     * @var bool
     */
    protected $needscascadedelete = true;

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        global $DB;

        // With no saved settings, get_user_criteria() still keeps site admins, but not recently active users.
        $config = get_config('cleaner_delete_users');
        $numusers = self::get_user_count($config);

        if (!$numusers) {
            echo "No users to delete.\n";
            return;
        }

        if (self::$options['dryrun']) {
            echo 'Would delete ' . $numusers . " users.\n";
        } else {
            self::new_task($numusers);
            $users = self::get_user_chunk($config);
            while (!empty($users)) {
                [$sql, $params] = $DB->get_in_or_equal($users);
                $DB->delete_records_select('user', 'id ' . $sql, $params);
                self::next_step(count($users));
                $users = self::get_user_chunk($config);
            }
            echo 'Deleted ' . $numusers . " users.\n";

            // The SQL delete leaves the contexts of the deleted users behind.
            echo "Cleaning up context records.\n";
            \context_helper::cleanup_instances();
        }
    }
}
