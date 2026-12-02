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

namespace cleaner_users;

use local_datacleaner\table_scrambler;

/**
 * Data cleaner class for users.
 *
 * @package    cleaner_users
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Task.
     */
    const TASK = 'Scrambling user data';

    /**
     * A prefix to use for all usernames.
     *
     * @var string
     */
    const USERNAME_PREFIX = 'user_';

    /** @var int Ids per query when a list of user ids becomes bound parameters (PostgreSQL allows 65535 per statement). */
    const ID_CHUNK = 10000;

    /**
     * A SQL string with the comma-separated IDs of the users to update.
     *
     * @var string
     */
    protected static $idstoupdate;

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        if (!isset(self::$options['dryrun'])) {
            cli_error("Missing options information, cannot continue.");
        }

        self::$idstoupdate = self::create_user_id_list_to_update();

        if (empty(self::$idstoupdate)) {
            echo "No users to update.\n";
            return;
        }

        if (self::$options['dryrun']) {
            echo "Dry run mode, no records were updated.\n";
            return;
        }

        self::set_fixed_fields();
        static::delete_pictures();
        self::replace_usernames();
        self::scramble_fields();
    }

    /**
     * Get the list of user IDs to update, based on the criteria defined in the settings.
     *
     * @return string Comma-separated user ids; '' when no user matches.
     */
    private static function create_user_id_list_to_update() {
        global $DB;

        echo "Fetching users to update...\n";

        $criteria = self::get_user_criteria(get_config('cleaner_users'));
        [$where, $whereparams] = self::get_user_where_sql($criteria);

        $ids = $DB->get_records_select('user', 'id > 2 ' . $where, $whereparams, 'id', 'id');
        self::debug(sprintf("* Users to update: %d\n", count($ids)));

        $ids = array_keys($ids);
        $ids = implode(',', $ids);

        return $ids;
    }

    /**
     * Rename every cleaned user to USERNAME_PREFIX followed by the user id.
     */
    private static function replace_usernames() {
        global $DB;

        echo "Updating all usernames...\n";

        $where = 'id IN (' . self::$idstoupdate . ')';
        $prefix = self::USERNAME_PREFIX;
        $transaction = $DB->start_delegated_transaction();

        // Move the users to unpredictable interim usernames first, so that a cleaned account
        // already holding another one's target username cannot block the rename below.
        $interimname = $DB->sql_concat('?', 'id');
        $DB->execute("UPDATE {user} SET username = $interimname WHERE $where", ['datacleaner_' . random_string(20) . '_']);

        // A retained user may already hold a target username (user_<id of a cleaned user>): that cleaned user
        // gets the first free user_<id>_<n> instead, so the unique index on username never fails.
        $clashes = self::get_username_clashes();
        $sql = <<<SQL
UPDATE {user}
SET username = CONCAT('{$prefix}', id)
WHERE $where
SQL;
        $params = [];
        if ($clashes) {
            [$notin, $params] = $DB->get_in_or_equal(array_keys($clashes), SQL_PARAMS_QM, 'param', false);
            $sql .= " AND id $notin";
        }
        $DB->execute($sql, $params);

        foreach ($clashes as $id => $mnethostid) {
            $n = 1;
            do {
                $username = $prefix . $id . '_' . $n++;
            } while ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $mnethostid]));
            $DB->set_field('user', 'username', $username, ['id' => $id]);
        }
        $transaction->allow_commit();
    }

    /**
     * The cleaned users whose target username a retained user already holds on the same host.
     *
     * Called once every cleaned user has an interim username, so only retained users can hold a username
     * starting with the prefix.
     *
     * @return array Mnet host id keyed by cleaned user id.
     */
    private static function get_username_clashes(): array {
        global $DB;

        $cleaned = array_flip(array_map('intval', explode(',', self::$idstoupdate)));
        $like = $DB->sql_like('username', ':prefix');
        $holders = $DB->get_records_select(
            'user',
            $like,
            ['prefix' => $DB->sql_like_escape(self::USERNAME_PREFIX) . '%'],
            '',
            'id, username, mnethostid'
        );

        $clashes = [];
        foreach ($holders as $holder) {
            $suffix = substr($holder->username, strlen(self::USERNAME_PREFIX));
            if (!ctype_digit($suffix) || !isset($cleaned[(int) $suffix])) {
                continue;
            }
            $target = (int) $suffix;
            $targethost = $DB->get_field('user', 'mnethostid', ['id' => $target]);
            if ((int) $targethost === (int) $holder->mnethostid) {
                $clashes[$target] = (int) $targethost;
            }
        }
        return $clashes;
    }

    /**
     * Scramble the name, institution and address fields of the cleaned users.
     */
    private static function scramble_fields() {
        $fieldset = [
            'main names'  => ['firstname', 'lastname'],
            'other names' => ['firstnamephonetic', 'alternatename', 'middlename', 'lastnamephonetic'],
            'department'  => ['institution', 'department'],
            'address'     => ['address', 'city', 'country', 'lang', 'calendartype', 'timezone'],
        ];

        foreach ($fieldset as $title => $fields) {
            echo "Scrambling: {$title} ...\n";
            $scrambler = new table_scrambler('user', $fields);
            $scrambler->set_change_only_ids(self::$idstoupdate);
            if ($title == 'main names') {
                // Skip every name a retained user holds, so it never lands on a cleaned account.
                $scrambler->set_restrict_values_to_changed_ids();
            }
            $scrambler->execute();
        }
    }

    /**
     * Set fields to fixed values.
     */
    private static function set_fixed_fields() {
        global $DB;

        echo "Erasing extra information...\n";

        $fields = [
            'auth'         => 'nologin',
            'password'     => AUTH_PASSWORD_NOT_CACHED,
            'email'        => 'cleaned@datacleaner.example',
            'emailstop'    => 1,
            'firstaccess'  => 0,
            'lastlogin'    => 0,
            'currentlogin' => 0,
            'picture'      => 0,
            'description'  => '',
            'lastip'       => '',
            'phone1'       => '',
            'phone2'       => '',
            'idnumber'     => '',
        ];

        $select = 'id IN (' . self::$idstoupdate . ')';
        foreach ($fields as $field => $value) {
            self::debug("* Erasing contents for: {$field} ...\n");
            $DB->set_field_select('user', $field, $value, $select);
        }
    }

    /**
     * Delete the stored profile pictures, as resetting the picture field does not remove the files.
     */
    protected static function delete_pictures() {
        global $DB;

        echo "Deleting profile pictures...\n";

        $fs = get_file_storage();
        foreach (array_chunk(explode(',', self::$idstoupdate), static::ID_CHUNK) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $sql = "SELECT DISTINCT f.contextid
                      FROM {files} f
                      JOIN {context} c ON c.id = f.contextid
                     WHERE c.instanceid $insql
                       AND c.contextlevel = ?
                       AND f.component = ?
                       AND f.filearea = ?";
            $params = array_merge($params, [CONTEXT_USER, 'user', 'icon']);
            foreach ($DB->get_fieldset_sql($sql, $params) as $contextid) {
                $fs->delete_area_files($contextid, 'user', 'icon');
            }
        }
    }
}
