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

namespace cleaner_core;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the LTI 1.3 signing keys, of mod_lti (the platform) and of enrol_lti (the tool), which the core cleaner
 * replaces on every wash so that the copy cannot sign a launch or a service request production's partners accept.
 *
 * @package    cleaner_core
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class lti_signing_keys_test extends \advanced_testcase {
    /** @var array Map of plugin => [private key setting, key id setting]. */
    private const KEYS = [
        'mod_lti' => ['privatekey', 'kid'],
        'enrol_lti' => ['lti_13_privatekey', 'lti_13_kid'],
    ];

    /** @var array Map of plugin => [private key, key id] as production left them. */
    private array $old = [];

    /**
     * Each plugin holds a key pair of its own, as production's install made it.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('deletemucfile', 0, 'cleaner_core');

        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($resource, $pem);
            $kid = 'production-kid-' . $plugin;
            set_config($keyname, $pem, $plugin);
            set_config($kidname, $kid, $plugin);
            $this->old[$plugin] = [$pem, $kid];
        }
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
     * Assert that the output carries no key and no key id, old or new.
     *
     * @param string $output The cleaner's output.
     */
    private function assert_no_key_printed(string $output): void {
        $this->assertStringNotContainsString('PRIVATE KEY', $output);
        $this->assertStringNotContainsString('production-kid', $output);
        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            $kid = (string) get_config($plugin, $kidname);
            if ($kid !== '') {
                $this->assertStringNotContainsString($kid, $output);
            }
        }
    }

    /**
     * Both pairs are replaced at once by a new private key, valid PEM, and a new key id; the old ones are gone from
     * the database and from core's config cache.
     */
    public function test_keys_are_replaced(): void {
        global $DB;

        $output = $this->run_cleaner();

        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            [$oldpem, $oldkid] = $this->old[$plugin];
            $pem = get_config($plugin, $keyname);
            $kid = get_config($plugin, $kidname);
            $this->assertIsString($pem, $plugin);
            $this->assertNotSame($oldpem, $pem, $plugin);
            $this->assertNotFalse(openssl_pkey_get_private($pem), $plugin);
            $this->assertNotEmpty($kid, $plugin);
            $this->assertNotSame($oldkid, $kid, $plugin);
            // The database holds the new pair, so every node reads it.
            $this->assertSame($pem, $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => $keyname]));
            $this->assertSame($kid, $DB->get_field('config_plugins', 'value', ['plugin' => $plugin, 'name' => $kidname]));
        }
        $this->assert_no_key_printed($output);
    }

    /**
     * A site whose key rows are already gone gets a new pair all the same: the regeneration does not depend on the
     * rows the wash found.
     */
    public function test_missing_keys_are_created(): void {
        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            unset_config($keyname, $plugin);
            unset_config($kidname, $plugin);
        }

        $this->run_cleaner();

        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            $this->assertNotFalse(openssl_pkey_get_private((string) get_config($plugin, $keyname)), $plugin);
            $this->assertNotEmpty(get_config($plugin, $kidname), $plugin);
        }
    }

    /**
     * A dry run prints how many rows would be replaced, never a key, and changes nothing; the same run without dry
     * run replaces them (the control).
     */
    public function test_dry_run_counts_and_keeps_the_keys(): void {
        $output = $this->run_cleaner(true);

        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            $this->assertStringContainsString("- {$plugin}.{$keyname}: 1", $output);
            $this->assertStringContainsString("- {$plugin}.{$kidname}: 1", $output);
            $this->assertSame($this->old[$plugin], [get_config($plugin, $keyname), get_config($plugin, $kidname)], $plugin);
        }
        $this->assert_no_key_printed($output);

        $this->run_cleaner();
        foreach (self::KEYS as $plugin => [$keyname, $kidname]) {
            $this->assertNotSame($this->old[$plugin][0], get_config($plugin, $keyname), $plugin);
            $this->assertNotSame($this->old[$plugin][1], get_config($plugin, $kidname), $plugin);
        }
    }
}
