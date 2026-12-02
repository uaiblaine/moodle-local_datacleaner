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
 * Every test has a site administrator and a user named in keepusernames beside the cleaned users: their rows
 * must survive, so that they can still log in on the copy with their password and MFA factors.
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
    ];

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
     * Assert that a kept user still has every row of the fixture.
     *
     * @param \stdClass $user The kept user.
     */
    private function assert_rows_kept(\stdClass $user): void {
        global $DB;

        foreach (self::SECRET_TABLES as $table) {
            $this->assertSame(1, $this->rows($table, $user), "{$table} of {$user->username}");
        }
        $this->assertSame("secret{$user->id}", $DB->get_field('user', 'secret', ['id' => $user->id]));
        $this->assertSame(1, $this->rows('user_info_data', $user));
        $this->assertSame(3, $this->email_change_preferences($user));
        $this->assertNotSame('', (string) $DB->get_field('user', 'imagealt', ['id' => $user->id]));
    }

    /**
     * Every credential, secret and hash of a cleaned user goes; the kept users keep theirs.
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
        // Control: the site administrator and the user in keepusernames keep everything.
        $this->assert_rows_kept($this->admin);
        $this->assert_rows_kept($this->keptuser);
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
        $this->assert_rows_kept($this->admin);
        $this->assert_rows_kept($this->keptuser);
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
        }
        $this->assert_rows_kept($this->admin);
    }

    /**
     * A dry run prints how many rows each table would lose, never a value, and writes nothing.
     */
    public function test_dry_run_counts_rows_and_writes_nothing(): void {
        global $DB;

        $output = $this->run_cleaner(true);

        $this->assertStringContainsString('- external_tokens: 1', $output);
        $this->assertStringContainsString('- tool_mfa: 1', $output);
        $this->assertStringContainsString('- user.secret: 1', $output);
        $this->assertStringContainsString('- user_info_data: 1', $output);
        $this->assertStringContainsString('- user_preferences: 3', $output);
        $this->assertStringNotContainsString("token{$this->cleaned->id}", $output);
        $this->assertStringNotContainsString("secret{$this->cleaned->id}", $output);
        // Nothing changed, on the cleaned user either.
        foreach (self::SECRET_TABLES as $table) {
            $this->assertSame(1, $this->rows($table, $this->cleaned), $table);
        }
        $this->assertSame("secret{$this->cleaned->id}", $DB->get_field('user', 'secret', ['id' => $this->cleaned->id]));
        $this->assertSame('cleaned.user', $DB->get_field('user', 'username', ['id' => $this->cleaned->id]));
        // Control: the same run without dry run changes the rows.
        $this->run_cleaner();
        $this->assertSame(0, $this->rows('external_tokens', $this->cleaned));
    }
}
