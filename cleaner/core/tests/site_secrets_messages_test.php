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
 * Tests of the site-level OAuth 2 credentials, the AI, SMS, payment and LTI secrets and the messaging tables the
 * core cleaner empties.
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

    /**
     * Insert one instance in each integration table, with a config holding a key and the enabled flag on.
     *
     * @return int[] The ids, keyed by table.
     */
    private function add_integrations(): array {
        global $DB;

        $now = time();
        $ids = [];
        $ids['ai_providers'] = (int) $DB->insert_record('ai_providers', (object) [
            'name' => 'AI', 'provider' => 'aiprovider_openai\\provider', 'enabled' => 1,
            'config' => '{"apikey":"production ai key"}', 'actionconfig' => '{"x":{"enabled":true}}',
        ]);
        $ids['sms_gateways'] = (int) $DB->insert_record('sms_gateways', (object) [
            'name' => 'SMS', 'gateway' => 'smsgateway_aws\\gateway', 'enabled' => 1,
            'config' => '{"api_secret":"production sms secret"}',
        ]);
        $accountid = (int) $DB->insert_record('payment_accounts', (object) [
            'name' => 'Account', 'idnumber' => '', 'contextid' => SYSCONTEXTID, 'enabled' => 1,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $ids['payment_gateways'] = (int) $DB->insert_record('payment_gateways', (object) [
            'accountid' => $accountid, 'gateway' => 'paypal', 'enabled' => 1,
            'config' => '{"secret":"production payment secret"}', 'timecreated' => $now, 'timemodified' => $now,
        ]);
        return $ids;
    }

    /**
     * Insert an LTI tool type with a shared secret and another setting, and a manual LTI activity with a secret.
     *
     * @return array The type id and the activity id.
     */
    private function add_lti(): array {
        global $DB;

        $now = time();
        $typeid = (int) $DB->insert_record('lti_types', (object) [
            'name' => 'Tool', 'baseurl' => 'https://tool.example', 'state' => 1, 'course' => 1, 'coursevisible' => 1,
            'createdby' => 2, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $types = [
            'password' => 'production lti secret',
            'resourcekey' => 'consumer key',
            'toolurl' => 'https://tool.example/launch',
        ];
        foreach ($types as $name => $value) {
            $DB->insert_record('lti_types_config', (object) ['typeid' => $typeid, 'name' => $name, 'value' => $value]);
        }
        $course = $this->getDataGenerator()->create_course();
        $activityid = (int) $DB->insert_record('lti', (object) [
            'course' => $course->id, 'name' => 'Activity', 'timecreated' => $now, 'timemodified' => $now,
            'typeid' => 0, 'toolurl' => 'https://tool.example', 'password' => 'production activity secret',
            'resourcekey' => 'activity key',
        ]);
        return [$typeid, $activityid];
    }

    /**
     * Insert the other LTI secrets and the lockout secret preference of two users, each beside a row that stays.
     *
     * @return array Ids: proxy, tool, consumer, and the preference rows of the lockout secret and the control.
     */
    private function add_more_secrets(): array {
        global $DB;

        $now = time();
        $ids = [];
        $ids['proxy'] = (int) $DB->insert_record('lti_tool_proxies', (object) [
            'name' => 'Proxy', 'state' => 1, 'secret' => 'proxy secret', 'capabilityoffered' => '', 'serviceoffered' => '',
            'createdby' => 2, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $course = $this->getDataGenerator()->create_course();
        $ids['tool'] = (int) $DB->insert_record('enrol_lti_tools', (object) [
            'enrolid' => 1, 'contextid' => \context_course::instance($course->id)->id, 'ltiversion' => 'LTI-1p3',
            'institution' => 'Inst', 'lang' => 'en', 'timezone' => '99', 'maxenrolled' => 0, 'maildisplay' => 2,
            'city' => '', 'country' => '', 'gradesync' => 0, 'gradesynccompletion' => 0, 'membersync' => 0,
            'membersyncmode' => 0, 'roleinstructor' => 1, 'rolelearner' => 1, 'secret' => 'tool secret',
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $ids['consumer'] = (int) $DB->insert_record('enrol_lti_lti2_consumer', (object) [
            'name' => 'Consumer', 'consumerkey256' => 'public-consumer-key', 'secret' => 'consumer secret',
            'protected' => 0, 'enabled' => 1, 'created' => $now, 'updated' => $now,
        ]);
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $ids['ltiuser'] = (int) $DB->insert_record('enrol_lti_users', (object) [
            'userid' => $first->id, 'toolid' => $ids['tool'], 'consumerkey' => 'public-user-key',
            'consumersecret' => 'lti user consumer secret', 'timecreated' => $now,
        ]);
        set_user_preference('login_lockout_secret', 'lockout secret one', $first);
        set_user_preference('login_lockout_secret', 'lockout secret two', $second);
        set_user_preference('auth_forcepasswordchange', '1', $first);
        $ids['control'] = (int) $DB->get_field(
            'user_preferences',
            'id',
            ['userid' => $first->id, 'name' => 'auth_forcepasswordchange']
        );
        return $ids;
    }

    /**
     * The tool proxy, enrol_lti tool and consumer secrets are emptied (the consumer key stays), and the lockout
     * secret preference of every user goes.
     */
    public function test_other_lti_secrets_and_lockout_secret_go(): void {
        global $DB;

        $ids = $this->add_more_secrets();
        set_config('keepmessages', 1, 'cleaner_core');

        $this->run_cleaner();

        $this->assertSame('', (string) $DB->get_field('lti_tool_proxies', 'secret', ['id' => $ids['proxy']]));
        $this->assertSame('', (string) $DB->get_field('enrol_lti_tools', 'secret', ['id' => $ids['tool']]));
        $this->assertSame('', $DB->get_field('enrol_lti_lti2_consumer', 'secret', ['id' => $ids['consumer']]));
        $this->assertSame('', (string) $DB->get_field('enrol_lti_users', 'consumersecret', ['id' => $ids['ltiuser']]));
        $this->assertSame(0, $DB->count_records('user_preferences', ['name' => 'login_lockout_secret']));
        // Control: the rows stay, with their other columns.
        $this->assertSame('Proxy', $DB->get_field('lti_tool_proxies', 'name', ['id' => $ids['proxy']]));
        $this->assertSame('Inst', $DB->get_field('enrol_lti_tools', 'institution', ['id' => $ids['tool']]));
        $this->assertSame(
            'public-consumer-key',
            $DB->get_field('enrol_lti_lti2_consumer', 'consumerkey256', ['id' => $ids['consumer']])
        );
        $this->assertSame('public-user-key', $DB->get_field('enrol_lti_users', 'consumerkey', ['id' => $ids['ltiuser']]));
        $this->assertTrue($DB->record_exists('user_preferences', ['id' => $ids['control']]));
    }

    /**
     * The AI providers, SMS gateways and payment gateways are disabled and their configuration emptied to '{}',
     * which core's readers decode; the instances stay.
     */
    public function test_integrations_are_disabled_and_emptied(): void {
        global $DB;

        $ids = $this->add_integrations();
        set_config('keepmessages', 1, 'cleaner_core');

        $this->run_cleaner();

        foreach ($ids as $table => $id) {
            $row = $DB->get_record($table, ['id' => $id], '*', MUST_EXIST);
            $this->assertSame('{}', $row->config, $table);
            $this->assertEquals(0, $row->enabled, $table);
            $this->assertSame([], json_decode($row->config, true), $table);
        }
        // Control: the instances stay with their names; actionconfig holds no key and stays.
        $this->assertSame('AI', $DB->get_field('ai_providers', 'name', ['id' => $ids['ai_providers']]));
        $actionconfig = $DB->get_field('ai_providers', 'actionconfig', ['id' => $ids['ai_providers']]);
        $this->assertSame('{"x":{"enabled":true}}', $actionconfig);
        $this->assertSame('SMS', $DB->get_field('sms_gateways', 'name', ['id' => $ids['sms_gateways']]));
        $this->assertSame('paypal', $DB->get_field('payment_gateways', 'gateway', ['id' => $ids['payment_gateways']]));
    }

    /**
     * The LTI shared secrets go, the other LTI settings stay.
     */
    public function test_lti_secrets_are_emptied(): void {
        global $DB;

        [$typeid, $activityid] = $this->add_lti();
        set_config('keepmessages', 1, 'cleaner_core');

        $this->run_cleaner();

        $this->assertSame('', $DB->get_field('lti_types_config', 'value', ['typeid' => $typeid, 'name' => 'password']));
        $this->assertSame('', (string) $DB->get_field('lti', 'password', ['id' => $activityid]));
        $this->assertSame('', $DB->get_field('lti_types_config', 'value', ['typeid' => $typeid, 'name' => 'resourcekey']));
        $this->assertSame('', (string) $DB->get_field('lti', 'resourcekey', ['id' => $activityid]));
        // Control: other settings of the type and the activity are untouched.
        $this->assertSame('https://tool.example/launch', $DB->get_field('lti_types_config', 'value', [
            'typeid' => $typeid, 'name' => 'toolurl',
        ]));
        $this->assertSame('https://tool.example', $DB->get_field('lti', 'toolurl', ['id' => $activityid]));
    }

    /**
     * A dry run counts the integration rows and the LTI secrets, prints no value and writes nothing.
     */
    public function test_integrations_dry_run_counts_and_writes_nothing(): void {
        global $DB;

        $ids = $this->add_integrations();
        [$typeid, $activityid] = $this->add_lti();
        $extra = $this->add_more_secrets();

        $output = $this->run_cleaner(true);

        $this->assertStringContainsString('- ai_providers: 1', $output);
        $this->assertStringContainsString('- sms_gateways: 1', $output);
        $this->assertStringContainsString('- payment_gateways: 1', $output);
        $this->assertStringContainsString('- lti_types_config.value: 2', $output);
        $this->assertStringContainsString('- lti.password: 1', $output);
        $this->assertStringContainsString('- lti.resourcekey: 1', $output);
        $this->assertStringContainsString('- lti_tool_proxies.secret: 1', $output);
        $this->assertStringContainsString('- enrol_lti_tools.secret: 1', $output);
        $this->assertStringContainsString('- enrol_lti_lti2_consumer.secret: 1', $output);
        $this->assertStringContainsString('- enrol_lti_users.consumersecret: 1', $output);
        $this->assertStringContainsString('- user_preferences.name: 2', $output);
        $this->assertSame(2, $DB->count_records('user_preferences', ['name' => 'login_lockout_secret']));
        $this->assertSame('proxy secret', $DB->get_field('lti_tool_proxies', 'secret', ['id' => $extra['proxy']]));
        $this->assertSame(
            'lti user consumer secret',
            $DB->get_field('enrol_lti_users', 'consumersecret', ['id' => $extra['ltiuser']])
        );
        $this->assertStringNotContainsString('production', $output);
        $this->assertSame(
            '{"apikey":"production ai key"}',
            $DB->get_field('ai_providers', 'config', ['id' => $ids['ai_providers']])
        );
        $this->assertEquals(1, $DB->get_field('sms_gateways', 'enabled', ['id' => $ids['sms_gateways']]));
        $this->assertSame(
            'production lti secret',
            $DB->get_field('lti_types_config', 'value', ['typeid' => $typeid, 'name' => 'password'])
        );
        $this->assertSame('production activity secret', $DB->get_field('lti', 'password', ['id' => $activityid]));
        // Control: the same run without dry run changes them.
        $this->run_cleaner();
        $this->assertSame('{}', $DB->get_field('sms_gateways', 'config', ['id' => $ids['sms_gateways']]));
    }
}
