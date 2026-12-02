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
     * Rows of the cleaned users removed or blanked on every wash: live credentials, secrets and hashes.
     *
     * Each entry is [table, column holding the user id, column to blank or null to delete the row]. Only the
     * cleaned users' rows go: the kept users (site administrators, keepusernames, the minimum age window) keep
     * their tokens, MFA factors and password history, so they can still log in on the copy.
     */
    const SECRET_ROWS = [
        ['external_tokens', 'userid', null],
        ['user_private_key', 'userid', null],
        ['user_devices', 'userid', null],
        ['tool_mfa', 'userid', null],
        ['tool_mfa_secrets', 'userid', null],
        ['tool_mfa_auth', 'userid', null],
        ['user_password_history', 'userid', null],
        ['user_password_resets', 'userid', null],
        ['auth_oauth2_linked_login', 'userid', null],
        ['oauth2_refresh_token', 'userid', null],
        ['rest_api_tokens', 'userid', null],
        ['badge_backpack_oauth2', 'userid', null],
        ['user', 'id', 'secret'],
    ];

    /**
     * Rows of the cleaned users removed or blanked unless keepprofiledata is ticked: personal data the scrambler
     * does not reach.
     *
     * Same shape as {@see SECRET_ROWS}, with an optional fourth element: [column => allowed values] narrowing the
     * rows. The preferences are those of a pending email change; newemailkey is the name before 4.x and may
     * survive on an old site.
     */
    const PROFILE_ROWS = [
        ['user_info_data', 'userid', null],
        ['user', 'id', 'imagealt'],
        ['user_preferences', 'userid', null, ['name' => ['newemail', 'newemailkey', 'newemailattemptsleft']]],
    ];

    /**
     * The ids of the users to clean.
     *
     * @var int[]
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

        // Only an explicit '1' keeps the data; a missing row (settings never saved since the upgrade) cleans it.
        $keepprofiledata = (string) get_config('cleaner_users', 'keepprofiledata') === '1';

        if (self::$options['dryrun']) {
            self::clear_user_rows($keepprofiledata, true);
            printf("%s\n", get_string('wouldscramble', 'cleaner_users', count(self::$idstoupdate)));
            echo "Dry run mode, no records were updated.\n";
            return;
        }

        self::set_fixed_fields();
        static::delete_pictures();
        self::clear_user_rows($keepprofiledata, false);
        self::replace_usernames();
        self::scramble_fields();
    }

    /**
     * The cleaned user ids in chunks of ID_CHUNK, for statements that bind them as parameters.
     *
     * @return array Lists of user ids.
     */
    protected static function id_chunks(): array {
        return array_chunk(self::$idstoupdate, static::ID_CHUNK);
    }

    /**
     * The cleaned user ids as a comma-separated list to inline into SQL; they are integers by construction.
     *
     * @return string The list.
     */
    private static function inline_ids(): string {
        return implode(',', self::$idstoupdate);
    }

    /**
     * Remove or blank the cleaned users' credentials, secrets and profile data, or in a dry run print how many
     * rows each table would lose (counts only, never a value) and write nothing.
     *
     * A table of a plugin the site uninstalled is skipped.
     *
     * @param bool $keepprofiledata Whether the rows of {@see PROFILE_ROWS} stay.
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function clear_user_rows(bool $keepprofiledata, bool $dryrun): void {
        global $DB;

        $rules = self::SECRET_ROWS;
        if (!$keepprofiledata) {
            $rules = array_merge($rules, self::PROFILE_ROWS);
        }

        if ($dryrun) {
            printf("%s\n", get_string('wouldclearrows', 'cleaner_users', count(self::$idstoupdate)));
        } else {
            printf("%s\n", get_string('willclearrows', 'cleaner_users'));
        }

        $tables = $DB->get_tables();
        foreach ($rules as $rule) {
            [$table, , $blank] = $rule;
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $count = 0;
            foreach (static::id_chunks() as $chunk) {
                [$select, $params] = self::get_rule_select($rule, $chunk);
                if ($dryrun) {
                    $count += $DB->count_records_select($table, $select, $params);
                } else if ($blank === null) {
                    $DB->delete_records_select($table, $select, $params);
                } else {
                    $DB->set_field_select($table, $blank, '', $select, $params);
                }
            }
            $label = $blank === null ? $table : "{$table}.{$blank}";
            if ($dryrun) {
                printf("   - %s: %d\n", $label, $count);
            } else {
                self::debug("* Cleared: {$label}\n");
            }
        }
    }

    /**
     * The WHERE clause selecting the rows of one rule that belong to a chunk of cleaned users.
     *
     * A column to blank selects only the rows where it is not empty yet, so a dry run counts what would change.
     *
     * @param array $rule An entry of {@see SECRET_ROWS} or {@see PROFILE_ROWS}.
     * @param int[] $chunk Cleaned user ids.
     * @return array [$select, $params]
     */
    private static function get_rule_select(array $rule, array $chunk): array {
        global $DB;

        [$table, $usercolumn, $blank] = $rule;
        [$insql, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'uid');
        $select = "{$usercolumn} {$insql}";
        if ($blank !== null) {
            $select .= ' AND ' . $DB->sql_isnotempty($table, $blank, true, false);
        }
        foreach ($rule[3] ?? [] as $column => $values) {
            [$onlysql, $onlyparams] = $DB->get_in_or_equal($values, SQL_PARAMS_NAMED, 'only');
            $select .= " AND {$column} {$onlysql}";
            $params += $onlyparams;
        }
        return [$select, $params];
    }

    /**
     * Get the list of user IDs to update, based on the criteria defined in the settings.
     *
     * @return int[] User ids; empty when no user matches.
     */
    private static function create_user_id_list_to_update() {
        global $DB;

        echo "Fetching users to update...\n";

        $criteria = self::get_user_criteria(get_config('cleaner_users'));
        [$where, $whereparams] = self::get_user_where_sql($criteria);

        $ids = $DB->get_records_select('user', 'id > 2 ' . $where, $whereparams, 'id', 'id');
        self::debug(sprintf("* Users to update: %d\n", count($ids)));

        return array_map('intval', array_keys($ids));
    }

    /**
     * Rename every cleaned user to USERNAME_PREFIX followed by the user id.
     */
    private static function replace_usernames() {
        global $DB;

        echo "Updating all usernames...\n";

        $where = 'id IN (' . self::inline_ids() . ')';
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

        $cleaned = array_flip(self::$idstoupdate);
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
     * Scramble the name, institution, address and locale fields of the cleaned users.
     *
     * Each group is [fields, whether the pool leaves out every value a retained user holds]. The free-text groups
     * are restricted, so a kept administrator's name, department or address never lands on a cleaned account.
     * The locale group is not: its values are a short vocabulary every account shares, and leaving out the kept
     * users' values would empty the pool and blank the cleaned users' country, language and time zone.
     */
    private static function scramble_fields() {
        $fieldset = [
            'main names'  => [['firstname', 'lastname'], true],
            'other names' => [['firstnamephonetic', 'alternatename', 'middlename', 'lastnamephonetic'], true],
            'department'  => [['institution', 'department'], true],
            'address'     => [['address', 'city'], true],
            'locale'      => [['country', 'lang', 'calendartype', 'timezone'], false],
        ];

        foreach ($fieldset as $title => [$fields, $restrict]) {
            echo "Scrambling: {$title} ...\n";
            $scrambler = new table_scrambler('user', $fields);
            $scrambler->set_change_only_ids(self::$idstoupdate);
            $scrambler->set_restrict_values_to_changed_ids($restrict);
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

        $select = 'id IN (' . self::inline_ids() . ')';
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
        foreach (static::id_chunks() as $chunk) {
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
