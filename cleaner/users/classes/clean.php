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
     * Credentials, secrets and hashes removed or blanked on every wash, for every user of the site.
     *
     * Each entry is [table, column holding the user id, column to blank or null to delete the row]. The whole
     * table goes, not only the cleaned users' rows: production's tokens, keys and password history must not work
     * from a copy for the kept users (site administrators, keepusernames, the minimum age window) either, and the
     * rows of a user already deleted (orphans, which MySQL and MariaDB leave because the delete_users cleaner
     * runs first) go with them. The one exception is {@see MFA_TABLES} while keepkeptusersmfa is ticked.
     *
     * badge_backpack holds the address and password each user typed for a backpack provider, and those of the site itself
     * (user id 0), which go too; badge_external hangs off its rows and goes first.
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
        ['badge_external', 'backpackid', null],
        ['badge_backpack', 'userid', null],
        ['user', 'id', 'secret'],
    ];

    /** @var string[] The {@see SECRET_ROWS} tables that keepkeptusersmfa spares for the kept users. */
    const MFA_TABLES = ['tool_mfa', 'tool_mfa_secrets', 'tool_mfa_auth'];

    /**
     * Rows of the cleaned users removed or blanked whatever keepprofiledata says: a name, a phone number or an IP
     * address stored beside the user id undoes the scrambling with one query. The rows of a user that no longer
     * exists, and those with no user, go too.
     *
     * Same shape as {@see SECRET_ROWS}. files.author is the full name core wrote at the upload; a file with no user loses
     * it as well, since a restore leaves the author of a user it did not bring. The rows of sms_messages hold the phone
     * number and the text. log and mnet_log are core's logs before the log stores.
     */
    const TRACE_ROWS = [
        ['files', 'userid', 'author'],
        ['sms_messages', 'recipientuserid', null],
        ['log', 'userid', null],
        ['mnet_log', 'userid', null],
        ['logstore_standard_log', 'userid', 'ip'],
    ];

    /**
     * Rows of the cleaned users removed or blanked unless keepprofiledata is ticked: personal data the scrambler
     * does not reach. The rows of a user that no longer exists go too.
     *
     * Same shape as {@see SECRET_ROWS}, with an optional fourth element: [column => allowed values] narrowing the
     * rows. The preferences are those of a pending email change (newemailkey is the name before 4.x and may
     * survive on an old site), the address notifications go to instead of the account's, and a pending backpack
     * connection. The name filter narrows the cleaned users' rows only: the orphan clause of
     * {@see get_rule_selects()} ignores it on purpose, so every preference of a user that no longer exists goes
     * (those rows are junk, and the user's other preferences would otherwise outlive the account).
     */
    const PROFILE_ROWS = [
        ['user_info_data', 'userid', null],
        ['user', 'id', 'imagealt'],
        ['user_preferences', 'userid', null, ['name' => [
            'newemail', 'newemailkey', 'newemailattemptsleft', 'message_processor_email_email',
            'badges_email_verify_address', 'badges_email_verify_secret', 'badges_email_verify_password',
        ]]],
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

        // The site-wide clearing runs even when no user is cleaned: the kept users' credentials go all the same.
        if (empty(self::$idstoupdate)) {
            echo "No users to update.\n";
        }

        // Only an explicit '1' keeps the data; a missing row (settings never saved since the upgrade) cleans it.
        $keepprofiledata = (string) get_config('cleaner_users', 'keepprofiledata') === '1';

        if (self::$options['dryrun']) {
            self::clear_user_rows($keepprofiledata, true);
            if (!empty(self::$idstoupdate)) {
                printf("%s\n", get_string('wouldscramble', 'cleaner_users', count(self::$idstoupdate)));
            }
            echo "Dry run mode, no records were updated.\n";
            return;
        }

        if (empty(self::$idstoupdate)) {
            self::clear_user_rows($keepprofiledata, false);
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
     * Remove or blank every user's credentials and secrets and the cleaned users' traces and profile data, or in a dry run
     * print how many rows each table would lose (counts only, never a value) and write nothing.
     *
     * A table of a plugin the site uninstalled is skipped.
     *
     * @param bool $keepprofiledata Whether the rows of {@see PROFILE_ROWS} stay.
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function clear_user_rows(bool $keepprofiledata, bool $dryrun): void {
        global $DB;

        // Only an explicit '1' spares the kept users' MFA; a missing row (settings never saved) clears it.
        $keepmfa = (string) get_config('cleaner_users', 'keepkeptusersmfa') === '1';
        $rules = [];
        foreach (self::SECRET_ROWS as $rule) {
            $rules[] = [$rule, !($keepmfa && in_array($rule[0], self::MFA_TABLES, true))];
        }
        foreach (self::TRACE_ROWS as $rule) {
            $rules[] = [$rule, false];
        }
        if (!$keepprofiledata) {
            foreach (self::PROFILE_ROWS as $rule) {
                $rules[] = [$rule, false];
            }
        }

        if ($dryrun) {
            printf("%s\n", get_string('wouldclearrows', 'cleaner_users', count(self::$idstoupdate)));
        } else {
            printf("%s\n", get_string('willclearrows', 'cleaner_users'));
        }

        $tables = $DB->get_tables();
        foreach ($rules as [$rule, $sitewide]) {
            [$table, , $blank] = $rule;
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $count = 0;
            foreach (self::get_rule_selects($rule, $sitewide) as [$select, $params]) {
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
     * The WHERE clauses selecting the rows one rule clears, each with its parameters.
     *
     * A site-wide rule selects every row (for a column to blank, every row where it is not empty). Any other
     * selects the rows of the cleaned users, one clause per chunk, and the orphans: rows whose user no longer
     * exists. The user table itself has no orphans. The orphan clause ignores a rule's name filter (the fourth
     * element): user_preferences loses every preference of a user that no longer exists, not only the named ones.
     * A NULL user id names no user, so its row is an orphan as well.
     *
     * @param array $rule An entry of {@see SECRET_ROWS}, {@see TRACE_ROWS} or {@see PROFILE_ROWS}.
     * @param bool $sitewide Whether the rule applies to every row.
     * @return array Lists of [$select, $params].
     */
    private static function get_rule_selects(array $rule, bool $sitewide): array {
        global $DB;

        [$table, $usercolumn, $blank] = $rule;
        if ($sitewide) {
            return [[$blank === null ? '1 = 1' : $DB->sql_isnotempty($table, $blank, true, false), []]];
        }

        $selects = [];
        foreach (static::id_chunks() as $chunk) {
            $selects[] = self::get_rule_select($rule, $chunk);
        }
        if ($table !== 'user') {
            // No name filter here, on purpose: the rows of a user that no longer exists are junk, all of them.
            $orphans = "NOT EXISTS (SELECT 1 FROM {user} orphanuser WHERE orphanuser.id = {{$table}}.{$usercolumn})";
            if ($blank !== null) {
                $orphans .= ' AND ' . $DB->sql_isnotempty($table, $blank, true, false);
            }
            $selects[] = [$orphans, []];
        }
        return $selects;
    }

    /**
     * The WHERE clause selecting the rows of one rule that belong to a chunk of cleaned users.
     *
     * A column to blank selects only the rows where it is not empty yet, so a dry run counts what would change.
     *
     * @param array $rule An entry of {@see SECRET_ROWS}, {@see TRACE_ROWS} or {@see PROFILE_ROWS}.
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
