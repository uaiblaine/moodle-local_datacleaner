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

use cleaner_email\clean;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Testcase for cleaner_email
 *
 * @package    cleaner_email
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class cleaner_email_test extends advanced_testcase {
    /** @var stdClass $config */
    private $config;

    /** @var array $users */
    private $users;

    /** Number of users created */
    const MAX_USERS = 10;

    /**
     * Create some test users.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        for ($i = 0; $i < self::MAX_USERS; $i++) {
            $this->users[] = $this->getDataGenerator()->create_user();
        }

        // Set some defaults.
        $this->config = new stdClass();
        $this->config->emailsuffix = '.test';
        $this->config->emailsuffixignore = '';
    }

    /**
     * Test appending the suffix
     *
     * @param string $input
     * @param string $suffix
     * @param string $expected
     */
    #[DataProvider('provider_for_cleaner_email_suffix_append')]
    public function test_cleaner_email_suffix_append($input, $suffix, $expected): void {
        global $DB;

        $this->config->emailsuffix = $suffix;

        $user = $this->getDataGenerator()->create_user(['email' => $input]);
        $this->assertStringEndsNotWith($suffix, $user->email);

        clean::execute_appendsuffix($this->config, false, false);

        // Check that suffix exists.
        $record = $DB->get_record('user', ['id' => $user->id]);
        $this->assertEquals($expected, $record->email);

        // Check that no other fields were modified.
        $this->assertEquals($user->password, $record->password);
    }

    /**
     * Provider for test_cleaner_email_suffix_append.
     *
     * The array values are,
     *
     * 1. Input.
     * 2. Suffix.
     * 3. Expected output.
     *
     * @return array
     */
    public static function provider_for_cleaner_email_suffix_append(): array {
        return [
            'default suffix' => ['user@example.com', '.test', 'user@example.com.test'],
            'custom suffix' => ['user@example.com', '.invalid', 'user@example.com.invalid'],
            'subdomain' => ['user@mail.example.com', '.test', 'user@mail.example.com.test'],
            'plus alias' => ['user+alias@example.com', '.test', 'user+alias@example.com.test'],
            'sql injection' => ['user@example.com', ".test', password = 'test", "user@example.com.test', password = 'test"],
        ];
    }

    /**
     * Teardown unit tests.
     */
    protected function tearDown(): void {
        $this->config = null;
        $this->users = null;
        parent::tearDown();
    }

    /**
     * Test appending the suffix and ignoring a basic pattern.
     */
    public function test_cleaner_email_suffix_ignore(): void {
        global $DB;

        // The generator gives every user a <username>@example.com address, so this pattern keeps them all.
        $this->config->emailsuffixignore = 'example.com';

        // Precondition: no address carries the suffix yet.
        foreach ($this->users as $user) {
            $this->assertStringNotContainsString('.test', $user->email);
        }

        clean::execute_appendsuffix($this->config, false, false);

        // Check that suffix does not exist for users.
        foreach ($this->users as $user) {
            $record = $DB->get_record('user', ['id' => $user->id]);
            $this->assertStringNotContainsString('.test', $record->email);
        }
    }

    /**
     * Test appending the suffix and ignoring a regular expression.
     *
     * @param string $input
     * @param string $expected
     * @param string $suffix
     * @param string $ignorepattern
     *
     */
    #[DataProvider('provider_for_cleaner_email_suffix_ignore_pattern')]
    public function test_cleaner_email_suffix_ignore_pattern($input, $expected, $suffix, $ignorepattern): void {
        global $DB;

        $this->config->emailsuffix = $suffix;
        $this->config->emailsuffixignore = $ignorepattern;

        $user = $this->getDataGenerator()->create_user(['email' => $input]);

        clean::execute_appendsuffix($this->config, false, false);

        $record = $DB->get_record('user', ['id' => $user->id]);
        $this->assertEquals($expected, $record->email);

        // Check that no other fields were modified.
        $this->assertEquals($user->password, $record->password);
    }

    /**
     * Provider for test_cleaner_email_suffix_ignore_pattern.
     *
     * The array values are,
     *
     * 1. Input.
     * 2. Expected output.
     * 3. Suffix.
     * 4. Ignore pattern.
     *
     * @return array
     */
    public static function provider_for_cleaner_email_suffix_ignore_pattern(): array {
        return [
            ['user@example.com', 'user@example.com.suffix', '.suffix', 'moodle.com'],
            ['user@email.com', 'user@email.com.suffix', '.suffix', 'emailsuffix.com'],
            ['user@email+alias.com', 'user@email+alias.com.suffix', '.suffix', 'email+alias'],
            ['user@email+alias.com', 'user@email+alias.com', ' .nosuffix', 'email[\+]alias'],
            ['user@email+alias.com', 'user@email+alias.com', '.nosuffix', 'email.alias'],
            ['user@example.com', 'user@example.com', '.nosuffix', 'example.com'],
            ['user@example.com', 'user@example.com.nosuffix', '.nosuffix', "'example.com', password='<hash>'"],
        ];
    }

    /**
     * The suffix is compared as a literal at the end of the address: an address that only contains it
     * elsewhere still gets it, one that ends with it keeps its value.
     */
    public function test_suffix_is_an_anchored_literal(): void {
        global $DB;

        $this->config->emailsuffix = '.invalid';
        $contains = $this->getDataGenerator()->create_user(['email' => 'x@invalidmail.com']);
        $inside = $this->getDataGenerator()->create_user(['email' => 'x.invalid@example.com']);
        $dotted = $this->getDataGenerator()->create_user(['email' => 'y@example.com-invalid']);
        $ends = $this->getDataGenerator()->create_user(['email' => 'z@example.com.invalid']);

        clean::execute_appendsuffix($this->config, false, false);

        $this->assertSame('x@invalidmail.com.invalid', $DB->get_field('user', 'email', ['id' => $contains->id]));
        $this->assertSame('x.invalid@example.com.invalid', $DB->get_field('user', 'email', ['id' => $inside->id]));
        $this->assertSame('y@example.com-invalid.invalid', $DB->get_field('user', 'email', ['id' => $dotted->id]));
        // Control: the address already ending with the suffix is left alone.
        $this->assertSame('z@example.com.invalid', $DB->get_field('user', 'email', ['id' => $ends->id]));
    }

    /**
     * A divert or noemailever setting with no saved value leaves core's setting alone instead of deleting it;
     * a saved value is copied (the control).
     */
    public function test_configreplace_skips_settings_with_no_value(): void {
        global $CFG;
        set_config('noemailever', 1);
        set_config('divertallemailsto', 'sink@example.com');

        clean::execute_configreplace(new stdClass(), false, false);
        $this->assertEquals(1, get_config('core', 'noemailever'));
        $this->assertSame('sink@example.com', get_config('core', 'divertallemailsto'));

        clean::execute_configreplace((object) ['noemailever' => '0', 'divertallemailsto' => 'other@example.com'], false, false);
        $this->assertEquals(0, get_config('core', 'noemailever'));
        $this->assertSame('other@example.com', $CFG->divertallemailsto);
    }

    /**
     * With no saved suffix the default .invalid is appended; a suffix saved empty appends nothing (the control).
     */
    public function test_missing_suffix_takes_the_default(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['email' => 'a@example.com']);

        clean::execute_appendsuffix((object) ['emailsuffix' => ''], false, false);
        $this->assertSame('a@example.com', $DB->get_field('user', 'email', ['id' => $user->id]));

        $this->assertTrue(clean::execute_appendsuffix(new stdClass(), false, false));
        $this->assertSame('a@example.com.invalid', $DB->get_field('user', 'email', ['id' => $user->id]));
    }

    /**
     * The ignore pattern is refused on save when the database does not accept it, and saved when it does.
     */
    public function test_ignore_pattern_is_validated_on_save(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new \cleaner_email\admin_setting_regex('cleaner_email/emailsuffixignore', 'x', 'x', '');

        $this->assertSame('', $setting->write_setting('@example\\.com$'));
        $this->assertSame('@example\\.com$', get_config('cleaner_email', 'emailsuffixignore'));

        $this->assertSame(get_string('invalidregex', 'cleaner_email'), $setting->write_setting('(unclosed'));
        $this->assertSame('@example\\.com$', get_config('cleaner_email', 'emailsuffixignore'));
        $this->assertSame('', $setting->write_setting(''));
    }

    /**
     * A user who chose another address for notifications gets no mail of the copy there either: core uses that address
     * when overriding it is allowed. The address of another preference is left alone.
     */
    public function test_notification_address_gets_the_suffix(): void {
        global $DB;
        set_config('messagingallowemailoverride', 1);
        $this->config->emailsuffix = '.invalid';
        $user = $this->getDataGenerator()->create_user(['email' => 'ana@uni.example.com']);
        set_user_preference('message_processor_email_email', 'ana@home.example.com', $user->id);
        set_user_preference('another_address', 'ana@home.example.com', $user->id);
        $empty = $this->getDataGenerator()->create_user();
        set_user_preference('message_processor_email_email', '', $empty->id);

        clean::execute_appendsuffix($this->config, false, true);
        $address = fn(string $name, int $userid) => (string) $DB->get_field(
            'user_preferences',
            'value',
            ['userid' => $userid, 'name' => $name],
            MUST_EXIST
        );
        $this->assertSame('ana@home.example.com', $address('message_processor_email_email', $user->id));

        // Twice: the second run finds the suffix there.
        clean::execute_appendsuffix($this->config, false, false);
        clean::execute_appendsuffix($this->config, false, false);

        $this->assertSame('ana@home.example.com.invalid', $address('message_processor_email_email', $user->id));
        $this->assertSame('ana@home.example.com', $address('another_address', $user->id));
        $this->assertSame('', $address('message_processor_email_email', $empty->id));

        // Through core: it still picks the address the user chose, and refuses to mail an .invalid one.
        $this->preventResetByRollback();
        $sink = $this->redirectEmails();
        $message = new \core\message\message();
        $message->component = 'moodle';
        $message->name = 'instantmessage';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $DB->get_record('user', ['id' => $user->id]);
        $message->subject = 'x';
        $message->fullmessage = 'x';
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = 'x';
        $message->notification = 1;
        set_user_preference('message_provider_moodle_instantmessage_enabled', 'email', $user->id);
        message_send($message);
        $this->assertSame([], array_map(fn($mail) => $mail->to, $sink->get_messages()));
        $this->assertStringContainsString('(ana@home.example.com.invalid) is invalid', $this->getDebuggingMessages()[0]->message);
        $this->resetDebugging();
    }

    /**
     * The ignore pattern is asked of the address it would change: a notification address it matches stays while the
     * account's gets the suffix, and the other way round.
     */
    public function test_ignore_pattern_reads_the_notification_address(): void {
        global $DB;
        $this->config->emailsuffixignore = '@staff\.example\.com$';
        $first = $this->getDataGenerator()->create_user(['email' => 'a@uni.example.com']);
        set_user_preference('message_processor_email_email', 'a@staff.example.com', $first->id);
        $second = $this->getDataGenerator()->create_user(['email' => 'b@staff.example.com']);
        set_user_preference('message_processor_email_email', 'b@uni.example.com', $second->id);

        clean::execute_appendsuffix($this->config, false, false);

        $preference = fn(int $userid) => $DB->get_field(
            'user_preferences',
            'value',
            ['userid' => $userid, 'name' => 'message_processor_email_email']
        );
        $this->assertSame('a@uni.example.com.test', $DB->get_field('user', 'email', ['id' => $first->id]));
        $this->assertSame('a@staff.example.com', $preference($first->id));
        $this->assertSame('b@staff.example.com', $DB->get_field('user', 'email', ['id' => $second->id]));
        $this->assertSame('b@uni.example.com.test', $preference($second->id));
    }
}
