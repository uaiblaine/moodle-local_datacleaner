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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the credentials, secrets and profile data the users cleaner removes from the cleaned users.
 *
 * Every test has a site administrator and a user named in keepusernames beside the cleaned users. Credentials
 * and secrets go for every user, the kept ones included; only the profile data (and, while keepkeptusersmfa is
 * ticked, the kept users' MFA rows) stays with them.
 *
 * @package    cleaner_users
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class user_rows_clean_test extends \advanced_testcase {
    /** @var string[] Tables holding a credential, secret or hash of a user, one row per user in the fixture. */
    private const SECRET_TABLES = [
        'external_tokens',
        'user_private_key',
        'user_devices',
        'tool_mfa',
        'tool_mfa_secrets',
        'tool_mfa_auth',
        'user_password_history',
        'user_password_resets',
        'auth_oauth2_linked_login',
        'oauth2_refresh_token',
        'rest_api_tokens',
        'badge_backpack_oauth2',
        'badge_backpack',
    ];

    /** @var string[] The credential tables keepkeptusersmfa spares for the kept users. */
    private const MFA_TABLES = ['tool_mfa', 'tool_mfa_secrets', 'tool_mfa_auth'];

    /** @var int A user id no account holds: the rows of a user the wash deleted before this cleaner ran. */
    private const ORPHAN_ID = 987654;

    /** @var string[] Preferences of a pending email change; the fixture adds one of each per user. */
    private const EMAIL_CHANGE_PREFERENCES = ['newemail', 'newemailkey', 'newemailattemptsleft'];

    /** @var \stdClass A site administrator kept by keepsiteadmins. */
    private \stdClass $admin;

    /** @var \stdClass A user kept by keepusernames. */
    private \stdClass $keptuser;

    /** @var \stdClass A user the wash cleans. */
    private \stdClass $cleaned;

    /**
     * Three users with one row in every table the cleaner reads, and a second site administrator.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();

        $this->admin = $this->getDataGenerator()->create_user(['username' => 'kept.admin', 'imagealt' => 'Admin photo']);
        $this->keptuser = $this->getDataGenerator()->create_user(['username' => 'kept.user', 'imagealt' => 'Kept photo']);
        $this->cleaned = $this->getDataGenerator()->create_user(['username' => 'cleaned.user', 'imagealt' => 'Cleaned photo']);
        set_config('siteadmins', $CFG->siteadmins . ',' . $this->admin->id);
        set_config('keepusernames', 'kept.user', 'cleaner_users');

        foreach ([$this->admin, $this->keptuser, $this->cleaned] as $user) {
            $this->add_user_rows((int) $user->id);
        }
    }

    /**
     * Insert one row per credential table, one custom profile field value and the email change preferences.
     *
     * @param int $userid The owner of the rows.
     */
    private function add_user_rows(int $userid): void {
        global $DB;

        $now = time();
        $DB->insert_record('external_tokens', (object) [
            'token' => "token{$userid}", 'privatetoken' => "private{$userid}", 'tokentype' => 0, 'userid' => $userid,
            'externalserviceid' => 1, 'contextid' => SYSCONTEXTID, 'creatorid' => 2, 'timecreated' => $now,
        ]);
        $DB->insert_record('user_private_key', (object) [
            'script' => 'core_user/email_change', 'value' => "key{$userid}", 'userid' => $userid, 'timecreated' => $now,
        ]);
        $DB->insert_record('user_devices', (object) [
            'userid' => $userid, 'appid' => 'com.moodle.moodlemobile', 'name' => 'phone', 'model' => 'x',
            'platform' => 'ios', 'version' => '1', 'pushid' => "push{$userid}", 'uuid' => "uuid{$userid}",
            'publickey' => 'public', 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $DB->insert_record('tool_mfa', (object) [
            'userid' => $userid, 'factor' => 'totp', 'secret' => "totp{$userid}", 'label' => 'phone',
            'timecreated' => $now, 'timemodified' => $now, 'revoked' => 0, 'lockcounter' => 0,
        ]);
        $DB->insert_record('tool_mfa_secrets', (object) [
            'userid' => $userid, 'factor' => 'email', 'secret' => '123456', 'timecreated' => $now,
            'expiry' => $now + 600, 'revoked' => 0,
        ]);
        $DB->insert_record('tool_mfa_auth', (object) ['userid' => $userid, 'lastverified' => $now]);
        $DB->insert_record('user_password_history', (object) [
            'userid' => $userid, 'hash' => "hash{$userid}", 'timecreated' => $now,
        ]);
        $DB->insert_record('user_password_resets', (object) [
            'userid' => $userid, 'timerequested' => $now, 'timererequested' => 0, 'token' => "reset{$userid}",
        ]);
        $DB->insert_record('auth_oauth2_linked_login', (object) [
            'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 2, 'userid' => $userid, 'issuerid' => 1,
            'username' => "external{$userid}", 'email' => "external{$userid}@example.com", 'confirmtoken' => "confirm{$userid}",
        ]);
        $DB->insert_record('oauth2_refresh_token', (object) [
            'timecreated' => $now, 'timemodified' => $now, 'userid' => $userid, 'issuerid' => 1,
            'token' => "refresh{$userid}", 'scopehash' => 'scopes',
        ]);
        $DB->insert_record('rest_api_tokens', (object) [
            'name' => 'token', 'token' => "rest{$userid}", 'userid' => $userid, 'scopes' => '', 'revoked' => 0,
            'timecreated' => $now,
        ]);
        $DB->insert_record('badge_backpack_oauth2', (object) [
            'usermodified' => 2, 'timecreated' => $now, 'timemodified' => $now, 'userid' => $userid, 'issuerid' => 1,
            'externalbackpackid' => 1, 'token' => "backpack{$userid}", 'refreshtoken' => "backpackrefresh{$userid}",
        ]);
        $backpackid = $DB->insert_record('badge_backpack', (object) [
            'userid' => $userid, 'email' => "backpack{$userid}@example.com", 'backpackuid' => 0, 'password' => "typed{$userid}",
            'externalbackpackid' => 1,
        ]);
        $DB->insert_record('badge_external', (object) ['backpackid' => $backpackid, 'collectionid' => 1, 'assertion' => '{}']);
        $DB->insert_record('user_info_data', (object) [
            'userid' => $userid, 'fieldid' => 1, 'data' => "Profile value {$userid}", 'dataformat' => 0,
        ]);
        foreach (self::EMAIL_CHANGE_PREFERENCES as $name) {
            set_user_preference($name, "{$name}{$userid}", $userid);
        }
        // Control: a preference that is no email change stays on every user.
        set_user_preference('cleaner_users_control', 'stays', $userid);
        $DB->set_field('user', 'secret', "secret{$userid}", ['id' => $userid]);
    }

    /**
     * Run the cleaner and return its console output.
     *
     * @param bool $dryrun Whether to run in dry run mode.
     * @return string The output.
     */
    private function run_cleaner(bool $dryrun = false): string {
        new clean(['dryrun' => $dryrun, 'verbose' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * Count the rows of a user in a table.
     *
     * @param string $table The table.
     * @param \stdClass $user The user.
     * @return int The count.
     */
    private function rows(string $table, \stdClass $user): int {
        global $DB;
        return $DB->count_records($table, ['userid' => $user->id]);
    }

    /**
     * Count the email change preferences of a user.
     *
     * @param \stdClass $user The user.
     * @return int The count.
     */
    private function email_change_preferences(\stdClass $user): int {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal(self::EMAIL_CHANGE_PREFERENCES, SQL_PARAMS_NAMED);
        $params['userid'] = $user->id;
        return $DB->count_records_select('user_preferences', "userid = :userid AND name {$insql}", $params);
    }

    /**
     * Assert that a kept user still has the profile data of the fixture.
     *
     * @param \stdClass $user The kept user.
     */
    private function assert_profile_kept(\stdClass $user): void {
        global $DB;

        $this->assertSame(1, $this->rows('user_info_data', $user));
        $this->assertSame(3, $this->email_change_preferences($user));
        $this->assertNotSame('', (string) $DB->get_field('user', 'imagealt', ['id' => $user->id]));
    }

    /**
     * Assert that a user has no credential or secret left, whichever table holds it.
     *
     * @param \stdClass $user The user.
     * @param string[] $except Tables to leave out.
     */
    private function assert_secrets_gone(\stdClass $user, array $except = []): void {
        global $DB;

        foreach (array_diff(self::SECRET_TABLES, $except) as $table) {
            $this->assertSame(0, $this->rows($table, $user), "{$table} of {$user->username}");
        }
        $this->assertSame('', $DB->get_field('user', 'secret', ['id' => $user->id]));
    }

    /**
     * Every credential, secret and hash goes for every user: the kept users cannot use production's tokens either.
     */
    public function test_secrets_of_cleaned_users_go(): void {
        global $DB;

        foreach (self::SECRET_TABLES as $table) {
            $this->assertSame(1, $this->rows($table, $this->cleaned), "{$table} before the wash");
        }

        $this->run_cleaner();

        foreach (self::SECRET_TABLES as $table) {
            $this->assertSame(0, $this->rows($table, $this->cleaned), $table);
        }
        $this->assertSame('', $DB->get_field('user', 'secret', ['id' => $this->cleaned->id]));
        $this->assert_secrets_gone($this->admin);
        $this->assert_secrets_gone($this->keptuser);
        // Control: the kept users are not cleaned, so their profile data stays.
        $this->assert_profile_kept($this->admin);
        $this->assert_profile_kept($this->keptuser);
        $this->assertSame('kept.user', $DB->get_field('user', 'username', ['id' => $this->keptuser->id]));
    }

    /**
     * The custom profile field values, image description and pending email change of a cleaned user go by default.
     */
    public function test_profile_data_of_cleaned_users_goes(): void {
        global $DB;

        $this->run_cleaner();

        $this->assertSame(0, $this->rows('user_info_data', $this->cleaned));
        $this->assertSame('', (string) $DB->get_field('user', 'imagealt', ['id' => $this->cleaned->id]));
        $this->assertSame(0, $this->email_change_preferences($this->cleaned));
        // Control: a preference that is no email change stays, and the kept users keep everything.
        $this->assertSame('stays', get_user_preferences('cleaner_users_control', null, $this->cleaned->id));
        $this->assert_profile_kept($this->admin);
        $this->assert_profile_kept($this->keptuser);
    }

    /**
     * With keepprofiledata ticked the profile data of the cleaned users stays; their secrets still go.
     */
    public function test_keepprofiledata_keeps_profile_data_but_not_secrets(): void {
        global $DB;

        set_config('keepprofiledata', 1, 'cleaner_users');

        $this->run_cleaner();

        $this->assertSame(1, $this->rows('user_info_data', $this->cleaned));
        $this->assertSame('Cleaned photo', $DB->get_field('user', 'imagealt', ['id' => $this->cleaned->id]));
        $this->assertSame(3, $this->email_change_preferences($this->cleaned));
        // Control: the secrets go all the same.
        $this->assertSame(0, $this->rows('tool_mfa', $this->cleaned));
        $this->assertSame('', $DB->get_field('user', 'secret', ['id' => $this->cleaned->id]));
    }

    /**
     * The rows of every chunk of user ids go, not only the first chunk's.
     */
    public function test_secrets_go_in_every_chunk(): void {
        $more = [
            $this->getDataGenerator()->create_user(),
            $this->getDataGenerator()->create_user(),
        ];
        foreach ($more as $user) {
            $this->add_user_rows((int) $user->id);
        }

        // One id per query, so three cleaned users make three chunks.
        $cleaner = new class (['dryrun' => false, 'verbose' => false]) extends clean {
            /** @var int One id per chunk. */
            const ID_CHUNK = 1;
        };
        ob_start();
        try {
            $cleaner::execute();
        } finally {
            ob_end_clean();
        }

        foreach (array_merge([$this->cleaned], $more) as $user) {
            $this->assertSame(0, $this->rows('external_tokens', $user));
            $this->assertSame(0, $this->rows('tool_mfa', $user));
            $this->assertSame(0, $this->rows('user_info_data', $user));
        }
        // Control: the kept administrator's profile data stays.
        $this->assert_profile_kept($this->admin);
    }

    /**
     * A dry run prints how many rows each table would lose, never a value, and writes nothing.
     */
    public function test_dry_run_counts_rows_and_writes_nothing(): void {
        global $DB;

        $output = $this->run_cleaner(true);

        // Site-wide: the two kept users' rows count with the cleaned user's.
        $this->assertStringContainsString('- external_tokens: 3', $output);
        $this->assertStringContainsString('- tool_mfa: 3', $output);
        $this->assertStringContainsString('- user.secret: 3', $output);
        $this->assertStringContainsString('- user_info_data: 1', $output);
        $this->assertStringContainsString('- user_preferences: 3', $output);
        $this->assertStringNotContainsString("token{$this->cleaned->id}", $output);
        $this->assertStringNotContainsString("secret{$this->cleaned->id}", $output);
        // Nothing changed, on the cleaned user or the kept ones.
        foreach ([$this->cleaned, $this->admin, $this->keptuser] as $user) {
            foreach (self::SECRET_TABLES as $table) {
                $this->assertSame(1, $this->rows($table, $user), $table);
            }
        }
        $this->assertSame("secret{$this->admin->id}", $DB->get_field('user', 'secret', ['id' => $this->admin->id]));
        $this->assertSame("secret{$this->cleaned->id}", $DB->get_field('user', 'secret', ['id' => $this->cleaned->id]));
        $this->assertSame('cleaned.user', $DB->get_field('user', 'username', ['id' => $this->cleaned->id]));
        // Control: the same run without dry run changes the rows.
        $this->run_cleaner();
        $this->assertSame(0, $this->rows('external_tokens', $this->cleaned));
    }

    /**
     * Insert one row per credential table, a profile field value and a preference for a user that does not exist.
     */
    private function add_orphan_rows(): void {
        global $DB;

        $this->add_user_rows(self::ORPHAN_ID);
        $this->assertFalse($DB->record_exists('user', ['id' => self::ORPHAN_ID]));
    }

    /**
     * Count the rows of the orphan user across the credential tables and the profile data.
     *
     * @param string[] $tables The tables to count.
     * @return int The count.
     */
    private function orphan_rows(array $tables): int {
        global $DB;

        $count = 0;
        foreach ($tables as $table) {
            $count += $DB->count_records($table, ['userid' => self::ORPHAN_ID]);
        }
        return $count;
    }

    /**
     * The rows of a user the delete_users cleaner left behind (MySQL, MariaDB) go from every table.
     */
    public function test_orphan_rows_go(): void {
        $this->add_orphan_rows();
        $tables = array_merge(self::SECRET_TABLES, ['user_info_data', 'user_preferences']);
        // One row in each of the thirteen credential tables and in user_info_data, four preferences.
        $this->assertSame(18, $this->orphan_rows($tables));

        $this->run_cleaner();

        $this->assertSame(0, $this->orphan_rows($tables));
        // Control: the cleaned user's own profile rows went by the same run, the kept user's did not.
        $this->assertSame(0, $this->rows('user_info_data', $this->cleaned));
        $this->assert_profile_kept($this->keptuser);
    }

    /**
     * With keepkeptusersmfa ticked the kept users keep their MFA rows; cleaned users and orphans lose theirs, and
     * every other credential still goes for everybody.
     */
    public function test_keepkeptusersmfa_keeps_only_the_kept_users_mfa(): void {
        $this->add_orphan_rows();
        set_config('keepkeptusersmfa', 1, 'cleaner_users');

        $this->run_cleaner();

        foreach ([$this->admin, $this->keptuser] as $user) {
            foreach (self::MFA_TABLES as $table) {
                $this->assertSame(1, $this->rows($table, $user), "{$table} of {$user->username}");
            }
            $this->assert_secrets_gone($user, self::MFA_TABLES);
        }
        foreach (self::MFA_TABLES as $table) {
            $this->assertSame(0, $this->rows($table, $this->cleaned), $table);
        }
        $this->assertSame(0, $this->orphan_rows(self::SECRET_TABLES));
    }

    /**
     * Without keepkeptusersmfa ticked the MFA rows of the kept users go (the control of the test above).
     */
    public function test_mfa_of_kept_users_goes_by_default(): void {
        $this->run_cleaner();

        foreach ([$this->admin, $this->keptuser] as $user) {
            foreach (self::MFA_TABLES as $table) {
                $this->assertSame(0, $this->rows($table, $user), "{$table} of {$user->username}");
            }
        }
    }

    /**
     * When every user is kept there is nobody to clean, and the credentials still go site-wide.
     */
    public function test_empty_cleaned_list_still_clears_site_wide(): void {
        global $DB;

        set_config('keepusernames', 'kept.user,cleaned.user', 'cleaner_users');
        $this->add_orphan_rows();

        $output = $this->run_cleaner();

        $this->assertStringContainsString('No users to update.', $output);
        foreach ([$this->admin, $this->keptuser, $this->cleaned] as $user) {
            $this->assert_secrets_gone($user);
            $this->assert_profile_kept($user);
        }
        $this->assertSame(0, $this->orphan_rows(self::SECRET_TABLES));
        // Control: nobody was renamed.
        $this->assertSame('cleaned.user', $DB->get_field('user', 'username', ['id' => $this->cleaned->id]));
    }

    /**
     * A dry run with nobody to clean still counts the site-wide rows and writes nothing.
     */
    public function test_empty_cleaned_list_dry_run_writes_nothing(): void {
        set_config('keepusernames', 'kept.user,cleaned.user', 'cleaner_users');

        $output = $this->run_cleaner(true);

        $this->assertStringContainsString('- external_tokens: 3', $output);
        $this->assertSame(1, $this->rows('external_tokens', $this->admin));
    }

    /**
     * A dry run counts the orphans and leaves the spared MFA rows of the kept users out of the count.
     */
    public function test_dry_run_counts_orphans_too(): void {
        $this->add_orphan_rows();
        set_config('keepkeptusersmfa', 1, 'cleaner_users');

        $output = $this->run_cleaner(true);

        // Cleaned user and orphan; the two kept users' rows stay.
        $this->assertStringContainsString('- tool_mfa: 2', $output);
        $this->assertStringContainsString('- user_info_data: 2', $output);
        $this->assertSame(1, $this->rows('tool_mfa', $this->admin));
        $this->assertSame(1, $this->orphan_rows(['tool_mfa']));
    }

    /**
     * The backpack connections go for every user and for the site itself (user id 0), with the collections imported
     * through them.
     */
    public function test_backpack_logins_go_with_their_collections(): void {
        global $DB;

        $this->add_user_rows(0);
        $this->assertSame(4, $DB->count_records('badge_external'));

        $output = $this->run_cleaner(true);
        $this->assertStringContainsString('- badge_backpack: 4', $output);
        $this->assertStringNotContainsString("typed{$this->cleaned->id}", $output);
        $this->assertSame(4, $DB->count_records('badge_backpack'));

        $this->run_cleaner();
        $this->assertSame(0, $DB->count_records('badge_backpack'));
        $this->assertSame(0, $DB->count_records('badge_external'));
    }

    /**
     * Insert what names a user beside the user id: a file of a course activity with its author, an SMS, a row of the two
     * logs before the log stores and one of the standard log, and the address notifications go to.
     *
     * @param int|null $userid The user; null for rows that name none.
     * @return array The ids of the rows, by table.
     */
    private function add_traces(?int $userid): array {
        global $DB;

        $context = \context_module::instance(
            $this->getDataGenerator()->create_module('page', ['course' => $this->getDataGenerator()->create_course()->id])->cmid
        );
        $file = get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_page', 'filearea' => 'content', 'itemid' => 0, 'filepath' => '/',
            'filename' => 'essay.txt', 'userid' => $userid, 'author' => 'Real Name', 'license' => 'cc',
        ], 'x');
        $now = time();
        $ids = [
            'files' => (int) $file->get_id(),
            'sms_messages' => (int) $DB->insert_record('sms_messages', (object) [
                'recipientnumber' => '+5561999990000', 'content' => 'Your code', 'component' => 'core', 'messagetype' => 'x',
                'recipientuserid' => $userid, 'timecreated' => $now,
            ]),
        ];
        if ($userid === null) {
            return $ids;
        }
        $ids['log'] = (int) $DB->insert_record('log', (object) [
            'time' => $now, 'userid' => $userid, 'ip' => '203.0.113.7', 'module' => 'user', 'action' => 'login', 'url' => '',
            'info' => '',
        ]);
        $ids['mnet_log'] = (int) $DB->insert_record('mnet_log', (object) [
            'time' => $now, 'userid' => $userid, 'ip' => '203.0.113.7', 'coursename' => '', 'module' => 'user',
            'action' => 'login', 'url' => '', 'info' => '',
        ]);
        $ids['logstore_standard_log'] = (int) $DB->insert_record('logstore_standard_log', (object) [
            'eventname' => '\core\event\course_viewed', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
            'crud' => 'r', 'edulevel' => 2, 'contextid' => 1, 'contextlevel' => 10, 'contextinstanceid' => 0,
            'userid' => $userid, 'anonymous' => 0, 'timecreated' => $now, 'ip' => '203.0.113.7',
        ]);
        set_user_preference('message_processor_email_email', 'real.name@example.com', $userid);
        return $ids;
    }

    /**
     * Nothing beside a cleaned user's id says who it was: the author of the files, the phone number, the IP addresses and
     * the notification address go, keepprofiledata sparing only the last; the kept user's stay.
     *
     * @param bool $keepprofiledata Whether the setting is ticked.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('keep_profile_data_provider')]
    public function test_traces_of_cleaned_users_go(bool $keepprofiledata): void {
        global $DB;

        set_config('keepprofiledata', (int) $keepprofiledata, 'cleaner_users');
        $cleaned = $this->add_traces((int) $this->cleaned->id);
        $kept = $this->add_traces((int) $this->keptuser->id);
        $nobody = $this->add_traces(null);

        $output = $this->run_cleaner(true);
        // The cleaned user's and the row that names nobody; the directory entry core adds beside a file has no author.
        $this->assertStringContainsString('- files.author: 2', $output);
        $this->assertStringContainsString('- sms_messages: 2', $output);
        $this->assertStringNotContainsString('Real Name', $output);
        $this->assertSame('Real Name', $DB->get_field('files', 'author', ['id' => $cleaned['files']]));

        $this->run_cleaner();

        $this->assertSame('', (string) $DB->get_field('files', 'author', ['id' => $cleaned['files']], MUST_EXIST));
        $this->assertSame('', (string) $DB->get_field('files', 'author', ['id' => $nobody['files']], MUST_EXIST));
        foreach (['sms_messages', 'log', 'mnet_log'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['id' => $cleaned[$table]]), $table);
            $this->assertTrue($DB->record_exists($table, ['id' => $kept[$table]]), $table);
        }
        $this->assertFalse($DB->record_exists('sms_messages', ['id' => $nobody['sms_messages']]));
        // The event stays for the reports, without the address it came from.
        $ip = fn(array $ids) => (string) $DB->get_field(
            'logstore_standard_log',
            'ip',
            ['id' => $ids['logstore_standard_log']],
            MUST_EXIST
        );
        $this->assertSame('', $ip($cleaned));
        $this->assertSame('203.0.113.7', $ip($kept));
        $this->assertSame('Real Name', $DB->get_field('files', 'author', ['id' => $kept['files']]));

        $address = fn(\stdClass $user) => $DB->record_exists(
            'user_preferences',
            ['userid' => $user->id, 'name' => 'message_processor_email_email']
        );
        $this->assertSame($keepprofiledata, $address($this->cleaned));
        $this->assertTrue($address($this->keptuser));
    }

    /**
     * The two values of keepprofiledata.
     *
     * @return array
     */
    public static function keep_profile_data_provider(): array {
        return ['profile data removed' => [false], 'profile data kept' => [true]];
    }
}
