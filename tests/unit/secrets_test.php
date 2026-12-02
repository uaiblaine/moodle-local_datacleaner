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
            'control: ordinary' => ['fullnamedisplay', false],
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
            'long token' => ['Abcdef0123456789Abcdef0123456789', true],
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
     * Mask() hides by name or by shape and leaves empty values visible.
     */
    public function test_mask(): void {
        $this->assertSame(secrets::MASK, secrets::mask('bind_pw', 'short'));
        $this->assertSame(secrets::MASK, secrets::mask('anything', 'mysql://u:pa/ss@h'));
        $this->assertSame('plain', secrets::mask('anything', 'plain'));
        $this->assertSame('', secrets::mask('bind_pw', ''));
    }
}
