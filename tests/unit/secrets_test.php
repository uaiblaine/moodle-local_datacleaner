<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_datacleaner;

use advanced_testcase;
use local_datacleaner\local\secrets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the data cleaner masks when it shows or logs a configuration value.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(secrets::class)]
final class secrets_test extends advanced_testcase {
    /**
     * Setting names that say they hold a secret, and names that do not (the controls).
     *
     * @return array
     */
    public static function names(): array {
        return [
            'password' => ['smtppass', true],
            'passwd' => ['proxypasswd', true],
            'bind_pw' => ['bind_pw', true],
            'ldap_pwd' => ['ldap_pwd', true],
            'bindpw suffix' => ['bindpw', true],
            'camel case pw' => ['bindPw', true],
            'sitekey' => ['sitekey', true],
            'clientkey' => ['clientkey', true],
            'accesskey' => ['accesskey', true],
            'privatekey' => ['privatekey', true],
            'api key word' => ['api_key', true],
            'key word' => ['key_id', true],
            'plain key' => ['key', true],
            'token' => ['webservicetoken', true],
            'secret' => ['recaptchasecret', true],
            'salt' => ['passwordsaltmain', true],
            'key with digits' => ['googlemapkey3', true],
            'plural keys' => ['groupkeys', true],
            'plural keys word' => ['api_keys_list', true],
            'hmac' => ['hmacsharedvalue', true],
            'bearer' => ['bearerheader', true],
            'webhook' => ['slackwebhookurl', true],
            'dsn' => ['pdo_dsn', true],
            'dsn suffix' => ['logdsn', true],
            'control: ordinary' => ['fullnamedisplay', false],
            'control: oauth service' => ['smtpoauthservice', false],
            'control: private chat' => ['bigbluebuttonbn_disableprivatechat', false],
            'control: snippets' => ['uploadedsnippets', false],
            'control: keyboard' => ['keyboardlayout', false],
            'control: pwa' => ['pwa_enabled', false],
            'control: host' => ['host_url', false],
        ];
    }

    /**
     * The name decides, whatever the value is.
     *
     * @param string $name The setting name.
     * @param bool $expected Whether the name says secret.
     */
    #[DataProvider('names')]
    public function test_is_secret_name(string $name, bool $expected): void {
        $this->assertSame($expected, secrets::is_secret_name($name));
    }

    /**
     * Values that look like a secret, and values that do not (the controls).
     *
     * @return array
     */
    public static function values(): array {
        return [
            'pem' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIB\n-----END RSA PRIVATE KEY-----", true],
            'jwt' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.dBjftJeZ4CVPmB92K27uhbUJU1p1r_wW1gFWFOEjXk', true],
            'url password' => ['mysql://user:s3cr3t@db.example.com/moodle', true],
            'url password with slash' => ['mysql://u:pa/ss@h', true],
            'url password with colon' => ['ldaps://admin:pa:ss@ldap.example.com', true],
            'url password after text' => ['x mysql://u:p@h', true],
            'url password after a scheme sign' => ['-mysql://u:p@h', true],
            'url password, scheme after digits' => ['1db://u:p@h', true],
            'url password after a jdbc prefix' => ['jdbc:mysql://u:p@h', true],
            'long token' => ['Abcdef0123456789Abcdef0123456789', true],
            'pem with digits' => ["-----BEGIN X509 CERTIFICATE-----\nMIIB\n-----END X509 CERTIFICATE-----", true],
            'pem with hash' => ['-----BEGIN PKCS#8 PRIVATE KEY-----', true],
            'bearer' => ['Bearer abc123def456', true],
            'basic' => ['Basic dXNlcjpwYXNzd29yZA==', true],
            'authorization header' => ["Accept: text/plain\nAuthorization: Bearer abc123def456", true],
            'connection string key' => ['DefaultEndpointsProtocol=https;AccountName=acct;AccountKey=c2VjcmV0a2V5;', true],
            'connection string password' => ['Server=db;Database=moodle;User Id=sa;Password=hunter2!;', true],
            'url query token' => ['https://example.com/hook?token=abcdef', true],
            'url query signature' => ['https://store.example.com/f.zip?sv=1&sig=abcd%2Fef', true],
            'url query key' => ['https://maps.example.com/js?key=abcdef', true],
            'encrypted' => ['sodium:c2hvcnQ=', true],
            'control: url query code' => ['https://example.com/cb?code=abcdef', false],
            'control: code with spaces' => ['var key = getvalue();', false],
            'control: basic label' => ['Basic settings', false],
            'control: bearer word' => ['Bearer authentication', false],
            'control: plain url' => ['https://ldap.example.com/path', false],
            'control: url with user only' => ['https://user@example.com/x', false],
            'control: url with port' => ['https://example.com:8080/path', false],
            'control: word' => ['hello', false],
            'control: number' => ['1234567890123456789012', false],
        ];
    }

    /**
     * The value decides, whatever the name is.
     *
     * @param string $value The value.
     * @param bool $expected Whether it looks like a secret.
     */
    #[DataProvider('values')]
    public function test_looks_secret(string $value, bool $expected): void {
        $this->assertSame($expected, secrets::looks_secret($value));
    }

    /**
     * A long value with no password in its address is decided in linear time.
     *
     * The at sign after a space defeats PCRE's required-character shortcut, so the pattern really runs; the
     * quadratic form took about 14 s on the 200,000 colons of the first value.
     */
    public function test_looks_secret_long_address_is_linear(): void {
        $values = [
            'redis://' . str_repeat('a:', 200000) . ' @',
            str_repeat('://', 200000) . ' @',
            str_repeat('a1', 200000) . ' @',
        ];
        foreach ($values as $value) {
            $start = microtime(true);
            $secret = secrets::looks_secret($value);
            $elapsed = microtime(true) - $start;

            $this->assertFalse($secret);
            $this->assertLessThan(1.0, $elapsed);
        }
    }

    /**
     * A long run of scheme characters with no password in its address is decided in linear time with PCRE's JIT
     * off, where an unanchored scheme was scanned again from each of its characters (7.5 s for 240,000 of them).
     *
     * A pattern compiled once keeps its JIT code, so the test runs in a process of its own, where looks_secret()
     * compiles its patterns after the JIT is switched off.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_looks_secret_long_scheme_is_linear_without_jit(): void {
        $value = str_repeat('ab1', 80000) . '://u:p @';
        $jit = ini_set('pcre.jit', '0');
        try {
            $start = microtime(true);
            $secret = secrets::looks_secret($value);
            $elapsed = microtime(true) - $start;
        } finally {
            ini_set('pcre.jit', (string) $jit);
        }

        $this->assertFalse($secret);
        $this->assertLessThan(1.0, $elapsed);
        // Control: the same run of scheme characters before a password is still one.
        $this->assertTrue(secrets::looks_secret(str_repeat('ab1', 80000) . '://u:p@h'));
    }

    /**
     * A PCRE error hides the value instead of reading as "not a secret".
     *
     * The at sign after the space keeps PCRE from failing the address pattern before it runs, so the limit of
     * one step is reached.
     */
    public function test_looks_secret_pcre_error_counts_as_secret(): void {
        $value = 'https://user:no-at-sign @';
        $this->assertFalse(secrets::looks_secret($value));

        $limit = ini_set('pcre.backtrack_limit', '1');
        try {
            $secret = secrets::looks_secret($value);
            $error = preg_last_error();
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
        }

        $this->assertNotSame(PREG_NO_ERROR, $error);
        $this->assertTrue($secret);
    }

    /**
     * Build the admin tree as the administrator and forget what an earlier test read from it.
     */
    private function load_admin_tree(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        admin_get_root(true);
        secrets::reset_caches();
    }

    /**
     * The admin presets list declares a setting secret; the site's list only adds to core's default list.
     */
    public function test_sensible_settings(): void {
        $this->load_admin_tree();

        set_config('sensiblesettings', 'unittestsens@@none, unittestplug@@unittest_plugin', 'adminpresets');
        $this->assertTrue(secrets::is_secret('unittestsens', 'core'));
        $this->assertTrue(secrets::is_secret('unittestplug', 'unittest_plugin'));
        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'unittestsens', 'plainvalue'));
        // A site list that names one fictitious entry still protects what core's default list and the tree name.
        $this->assertTrue(secrets::is_secret('smtpuser', 'core'));
        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'smtpuser', 'someone'));
        $this->assertTrue(secrets::is_secret('smtppass', 'core'));
        // Control: a setting neither list names stays visible.
        $this->assertFalse(secrets::is_secret('fullnamedisplay', 'core'));

        set_config('sensiblesettings', '', 'adminpresets');
        $this->assertTrue(secrets::is_secret('smtpuser', 'core'));
        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'smtpuser', 'someone'));
        $this->assertFalse(secrets::is_secret('unittestsens', 'core'));
    }

    /**
     * A password type setting of the admin tree is secret whatever the admin presets list says.
     */
    public function test_password_settings_of_the_admin_tree(): void {
        $this->load_admin_tree();
        set_config('sensiblesettings', 'unittestsens@@none', 'adminpresets');

        $this->assertTrue(secrets::is_secret('apikey', 'tiny_premium'));
        $this->assertTrue(secrets::is_password_type('apikey', 'tiny_premium'));
        $this->assertTrue(secrets::is_password_type('smtppass', 'core'));
        // Control: a plain text setting of the tree.
        $this->assertFalse(secrets::is_secret('fullnamedisplay', 'core'));
        $this->assertFalse(secrets::is_password_type('fullnamedisplay', 'core'));
        $this->assertTrue(secrets::is_password_setting(
            new \admin_setting_encryptedpassword('unittest_plugin/blob', 'Blob', '')
        ));
        $this->assertFalse(secrets::is_password_setting(new \admin_setting_configtext('unittest_plugin/text', 'Text', '', '')));
    }

    /**
     * Mask_setting() applies the whole rule: name, list, shape and core's encrypted values; empty stays visible.
     */
    public function test_mask_setting(): void {
        $this->load_admin_tree();

        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'bind_pw', 'short'));
        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'anything', 'sodium:c2hvcnQ='));
        $this->assertSame(secrets::MASK, secrets::mask_setting('core', 'anything', 'Bearer abc123def456'));
        $this->assertSame(secrets::MASK, secrets::mask_setting('tiny_premium', 'apikey', 'short'));
        $this->assertSame('', secrets::mask_setting('core', 'bind_pw', ''));
        // Control: an ordinary setting and value are shown.
        $this->assertSame('plain', secrets::mask_setting('core', 'anything', 'plain'));
    }

    /**
     * A value forced in config.php is told apart from a stored one, for core and for plugins.
     */
    public function test_is_forced_value(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->config_php_settings['unittestforced'] = 'x';
        $CFG->forced_plugin_settings['unittest_plugin']['unittestforced'] = 'y';

        $this->assertTrue(secrets::is_forced_value('unittestforced', 'core'));
        $this->assertTrue(secrets::is_forced_value('unittestforced', ''));
        $this->assertTrue(secrets::is_forced_value('unittestforced', 'unittest_plugin'));
        $this->assertFalse(secrets::is_forced_value('unittestforced', 'other_plugin'));
        $this->assertFalse(secrets::is_forced_value('unittestother', 'core'));
    }

    /**
     * Mask() hides by name or by shape and leaves empty values visible.
     */
    public function test_mask(): void {
        $this->assertSame(secrets::MASK, secrets::mask('bind_pw', 'short'));
        $this->assertSame(secrets::MASK, secrets::mask('anything', 'mysql://u:pa/ss@h'));
        $this->assertSame('plain', secrets::mask('anything', 'plain'));
        $this->assertSame('', secrets::mask('bind_pw', ''));
    }
}
