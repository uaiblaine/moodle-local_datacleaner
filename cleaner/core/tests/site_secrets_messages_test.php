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

namespace cleaner_core;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the site-level OAuth 2 credentials and the messaging tables the core cleaner empties.
 *
 * @package    cleaner_core
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class site_secrets_messages_test extends \advanced_testcase {
    /** @var string[] Messaging tables emptied by default, each with one row in the fixture. */
    private const MESSAGE_TABLES = [
        'messages',
        'message_user_actions',
        'message_conversation_actions',
        'message_email_messages',
        'notifications',
        'message_popup_notifications',
    ];

    /** @var int The issuer of the fixture. */
    private int $issuerid;

    /** @var int An individual conversation between two users. */
    private int $individualid;

    /** @var int A conversation core keeps for a group. */
    private int $groupconversationid;

    /**
     * An OAuth 2 issuer with a client secret, a system account and an access token; a message, a notification and
     * the rows that hang off them; an individual and a group conversation.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        set_config('deletemucfile', 0, 'cleaner_core');

        $now = time();
        $this->issuerid = (int) $DB->insert_record('oauth2_issuer', (object) [
            'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 2, 'name' => 'Issuer', 'image' => '',
            'baseurl' => 'https://issuer.example', 'clientid' => 'client', 'clientsecret' => 'production client secret',
            'loginscopes' => '', 'loginscopesoffline' => '', 'loginparams' => '', 'loginparamsoffline' => '',
            'alloweddomains' => '', 'enabled' => 1, 'showonloginpage' => 1, 'basicauth' => 0, 'sortorder' => 0,
            'requireconfirmation' => 1,
        ]);
        $DB->insert_record('oauth2_system_account', (object) [
            'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 2, 'issuerid' => $this->issuerid,
            'refreshtoken' => 'production refresh token', 'grantedscopes' => 'drive', 'username' => 'system',
        ]);
        $DB->insert_record('oauth2_access_token', (object) [
            'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 2, 'issuerid' => $this->issuerid,
            'token' => 'production access token', 'expires' => $now + 3600, 'scope' => 'drive',
        ]);

        $from = $this->getDataGenerator()->create_user();
        $to = $this->getDataGenerator()->create_user();
        // The generator gives each user a self-conversation; start from none so the counts below are exact.
        $DB->delete_records('message_conversation_members');
        $DB->delete_records('message_conversations');
        $this->individualid = (int) $DB->insert_record('message_conversations', (object) [
            'type' => 1, 'convhash' => 'individual', 'enabled' => 1, 'timecreated' => $now,
        ]);
        $this->groupconversationid = (int) $DB->insert_record('message_conversations', (object) [
            'type' => 2, 'name' => 'Group', 'component' => 'core_group', 'itemtype' => 'groups', 'itemid' => 1,
            'contextid' => 1, 'enabled' => 1, 'timecreated' => $now,
        ]);
        foreach ([$this->individualid, $this->groupconversationid] as $conversationid) {
            foreach ([$from, $to] as $user) {
                $DB->insert_record('message_conversation_members', (object) [
                    'conversationid' => $conversationid, 'userid' => $user->id, 'timecreated' => $now,
                ]);
            }
        }
        $messageid = $DB->insert_record('messages', (object) [
            'useridfrom' => $from->id, 'conversationid' => $this->individualid, 'subject' => 'Private',
            'fullmessage' => 'Private words', 'fullmessageformat' => FORMAT_PLAIN, 'smallmessage' => 'Private words',
            'timecreated' => $now, 'fullmessagetrust' => 0,
        ]);
        $DB->insert_record('message_user_actions', (object) [
            'userid' => $to->id, 'messageid' => $messageid, 'action' => 1, 'timecreated' => $now,
        ]);
        $DB->insert_record('message_conversation_actions', (object) [
            'userid' => $to->id, 'conversationid' => $this->individualid, 'action' => 1, 'timecreated' => $now,
        ]);
        $DB->insert_record('message_email_messages', (object) [
            'useridto' => $to->id, 'conversationid' => $this->individualid, 'messageid' => $messageid,
        ]);
        $notificationid = $DB->insert_record('notifications', (object) [
            'useridfrom' => $from->id, 'useridto' => $to->id, 'subject' => 'Grade', 'fullmessage' => 'Your grade',
            'fullmessageformat' => FORMAT_PLAIN, 'timecreated' => $now,
        ]);
        $DB->insert_record('message_popup_notifications', (object) ['notificationid' => $notificationid]);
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
     * The site's OAuth 2 access tokens, system account refresh tokens and client secrets go on every wash.
     */
    public function test_site_oauth2_credentials_go(): void {
        global $DB;

        set_config('keepmessages', 1, 'cleaner_core');

        $this->run_cleaner();

        $this->assertSame(0, $DB->count_records('oauth2_access_token'));
        $this->assertSame('', $DB->get_field('oauth2_system_account', 'refreshtoken', ['issuerid' => $this->issuerid]));
        $this->assertSame('', $DB->get_field('oauth2_issuer', 'clientsecret', ['id' => $this->issuerid]));
        // Control: the issuer and its system account stay, only their secrets go.
        $this->assertSame('client', $DB->get_field('oauth2_issuer', 'clientid', ['id' => $this->issuerid]));
        $this->assertSame('system', $DB->get_field('oauth2_system_account', 'username', ['issuerid' => $this->issuerid]));
    }

    /**
     * Messages, notifications and the individual conversations go by default; a group's conversation stays with
     * its members, since core keeps it in step with the group.
     */
    public function test_messages_go_by_default(): void {
        global $DB;

        $this->run_cleaner();

        foreach (self::MESSAGE_TABLES as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        $this->assertFalse($DB->record_exists('message_conversations', ['id' => $this->individualid]));
        $this->assertSame(0, $DB->count_records('message_conversation_members', ['conversationid' => $this->individualid]));
        // Control: the group conversation and its members stay.
        $this->assertTrue($DB->record_exists('message_conversations', ['id' => $this->groupconversationid]));
        $this->assertSame(2, $DB->count_records('message_conversation_members', ['conversationid' => $this->groupconversationid]));
    }

    /**
     * With keepmessages ticked every messaging row stays; the OAuth 2 credentials still go.
     */
    public function test_keepmessages_keeps_messages(): void {
        global $DB;

        set_config('keepmessages', 1, 'cleaner_core');

        $this->run_cleaner();

        foreach (self::MESSAGE_TABLES as $table) {
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        $this->assertSame(2, $DB->count_records('message_conversations'));
        // Control: the credentials go all the same.
        $this->assertSame(0, $DB->count_records('oauth2_access_token'));
    }

    /**
     * A dry run prints how many rows each table would lose, never a value, and writes nothing.
     */
    public function test_dry_run_counts_rows_and_writes_nothing(): void {
        global $DB;

        $output = $this->run_cleaner(true);

        $this->assertStringContainsString('- oauth2_access_token: 1', $output);
        $this->assertStringContainsString('- oauth2_issuer.clientsecret: 1', $output);
        $this->assertStringContainsString('- oauth2_system_account.refreshtoken: 1', $output);
        $this->assertStringContainsString('- messages: 1', $output);
        $this->assertStringContainsString('- message_conversations: 1', $output);
        $this->assertStringContainsString('- message_conversation_members: 2', $output);
        $this->assertStringNotContainsString('production', $output);
        $this->assertStringNotContainsString('Private words', $output);
        $this->assertSame(1, $DB->count_records('oauth2_access_token'));
        $this->assertSame(1, $DB->count_records('messages'));
        $this->assertSame('production client secret', $DB->get_field('oauth2_issuer', 'clientsecret', ['id' => $this->issuerid]));
        // Control: the same run without dry run empties them.
        $this->run_cleaner();
        $this->assertSame(0, $DB->count_records('messages'));
    }
}
