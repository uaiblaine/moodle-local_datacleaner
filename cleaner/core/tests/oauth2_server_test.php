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
 * Tests of the keys, tokens and client secrets of the site's own OAuth 2 server, which the core cleaner removes on
 * every wash so that nobody holding the copy's database can sign or present a token production accepts.
 *
 * @package    cleaner_core
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class oauth2_server_test extends \advanced_testcase {
    /** @var string[] Tables emptied on every wash, each with one row in the fixture. */
    private const EMPTIED = [
        'oauth2_server_client_access_tokens',
        'oauth2_server_client_refresh_tokens',
        'oauth2_server_client_auth_codes',
        'oauth2_server_client_granted_scopes',
        'oauth2_server_client_secrets',
    ];

    /** @var string[] Tables kept (configuration, not secrets), each with one row in the fixture. */
    private const KEPT = [
        'oauth2_server_clients',
        'oauth2_server_client_redirect_uris',
    ];

    /** @var string[] Cache files core's \core\oauth2\setup writes, in the shared and the node-local cache. */
    private const KEY_FILES = ['oauth2_private_key.pem', 'oauth2_public_key.pem', 'oauth2_encryption_key.pem'];

    /** @var string The private key production signed with. */
    private string $oldprivate;

    /** @var string The encryption key production encrypted refresh tokens and auth codes with. */
    private string $oldencryption;

    /** @var string The public key derived from the old private key. */
    private string $oldpublic;

    /** @var int The client row. */
    private int $clientid;

    /**
     * The server's keys in the config table and in both caches; one client with a redirect URI, a secret, an access
     * token, a refresh token, an authorisation code and a granted scope.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        set_config('deletemucfile', 0, 'cleaner_core');

        $setup = new \core\oauth2\setup();
        $this->oldprivate = $setup->get_private_key();
        $this->oldencryption = $setup->get_encryption_key();
        $this->oldpublic = $setup->get_public_key();
        // The config rows and both caches hold the same keys, as on a site that has used its server.
        set_config('oauth2_private_key', $this->oldprivate);
        set_config('oauth2_encryption_key', $this->oldencryption);
        $this->plant_key_files();

        $now = time();
        $this->clientid = (int) $DB->insert_record('oauth2_server_clients', (object) [
            'name' => 'Client', 'clientidentifier' => 'client-id', 'ownercontext' => SYSCONTEXTID, 'status' => 1,
            'isconfidential' => 1, 'granttypes' => 'authorization_code', 'ispkcerequired' => 1, 'timecreated' => $now,
            'scopes' => 'openid',
        ]);
        $DB->insert_record('oauth2_server_client_redirect_uris', (object) [
            'clientidentifier' => 'client-id', 'uri' => 'https://client.example/callback',
        ]);
        $DB->insert_record('oauth2_server_client_secrets', (object) [
            'clientidentifier' => 'client-id', 'secret' => 'production-client-secret-hash', 'expirytime' => $now + 3600,
            'revoked' => 0, 'timecreated' => $now,
        ]);
        $DB->insert_record('oauth2_server_client_access_tokens', (object) [
            'identifier' => 'production-access-token-id', 'userid' => 2, 'clientidentifier' => 'client-id',
            'scopes' => 'openid', 'expirytime' => $now - 3600, 'revoked' => 0, 'timecreated' => $now,
        ]);
        $DB->insert_record('oauth2_server_client_refresh_tokens', (object) [
            'identifier' => 'production-refresh-token-id', 'accesstokenidentifier' => 'production-access-token-id',
            'expirytime' => $now + 3600, 'revoked' => 0, 'timecreated' => $now,
        ]);
        $DB->insert_record('oauth2_server_client_auth_codes', (object) [
            'identifier' => 'production-auth-code-id', 'userid' => 2, 'clientidentifier' => 'client-id',
            'redirecturi' => 'https://client.example/callback', 'scopes' => 'openid', 'expirytime' => $now + 600,
            'revoked' => 0, 'timecreated' => $now,
        ]);
        $DB->insert_record('oauth2_server_client_granted_scopes', (object) [
            'clientidentifier' => 'client-id', 'userid' => 2, 'scope' => 'openid', 'timecreated' => $now,
        ]);
    }

    /**
     * Write the old keys to the shared and the node-local cache files, as a copied dataroot carries them.
     */
    private function plant_key_files(): void {
        $keys = [
            'oauth2_private_key.pem' => $this->oldprivate,
            'oauth2_public_key.pem' => $this->oldpublic,
            'oauth2_encryption_key.pem' => $this->oldencryption,
        ];
        foreach ([make_cache_directory('oauth2'), make_localcache_directory('oauth2')] as $dir) {
            foreach ($keys as $filename => $content) {
                file_put_contents("{$dir}/{$filename}", $content);
            }
        }
    }

    /**
     * The key cache files that exist, in the shared and the node-local cache.
     *
     * @return string[] Paths of the files present.
     */
    private function key_files_present(): array {
        global $CFG;

        $present = [];
        foreach (["{$CFG->cachedir}/oauth2", "{$CFG->localcachedir}/oauth2"] as $dir) {
            foreach (self::KEY_FILES as $filename) {
                clearstatcache(true, "{$dir}/{$filename}");
                if (file_exists("{$dir}/{$filename}")) {
                    $present[] = "{$dir}/{$filename}";
                }
            }
        }
        return $present;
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
     * Assert that the output carries none of the fixture's keys, token identifiers or secrets.
     *
     * @param string $output The cleaner's output.
     */
    private function assert_no_value_printed(string $output): void {
        $this->assertStringNotContainsString('production-', $output);
        $this->assertStringNotContainsString('PRIVATE KEY', $output);
        $this->assertStringNotContainsString('PUBLIC KEY', $output);
        $this->assertStringNotContainsString($this->oldencryption, $output);
    }

    /**
     * Every token, authorisation code, consent and client secret goes; the clients and their redirect URIs stay.
     */
    public function test_server_tokens_and_secrets_go(): void {
        global $DB;

        $output = $this->run_cleaner();

        foreach (self::EMPTIED as $table) {
            $this->assertSame(0, $DB->count_records($table), $table);
        }
        // Control: the clients' configuration stays, so an administrator of the copy issues them a new secret.
        foreach (self::KEPT as $table) {
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        $this->assertSame('client-id', $DB->get_field('oauth2_server_clients', 'clientidentifier', ['id' => $this->clientid]));
        $this->assert_no_value_printed($output);
    }

    /**
     * Both key rows go, and core makes fresh keys on first use: a token signed or encrypted with production's keys
     * no longer verifies on the copy, and the copy's own tokens no longer verify on production.
     */
    public function test_server_keys_go_and_are_regenerated(): void {
        global $CFG, $DB;

        $this->assertTrue(isset($CFG->oauth2_private_key));

        $this->run_cleaner();

        $this->assertFalse($DB->record_exists('config', ['name' => 'oauth2_private_key']));
        $this->assertFalse($DB->record_exists('config', ['name' => 'oauth2_encryption_key']));
        // Gone from this process's $CFG too, so nothing later in the wash reads the old key back.
        $this->assertFalse(isset($CFG->oauth2_private_key));
        $this->assertFalse(isset($CFG->oauth2_encryption_key));
        $this->assertFalse(get_config('core', 'oauth2_private_key'));
        $this->assertFalse(get_config('core', 'oauth2_encryption_key'));

        $setup = new \core\oauth2\setup();
        $newprivate = $setup->get_private_key();
        $newencryption = $setup->get_encryption_key();
        $this->assertStringContainsString('PRIVATE KEY', $newprivate);
        $this->assertNotSame($this->oldprivate, $newprivate);
        $this->assertNotSame($this->oldencryption, $newencryption);
        $this->assertNotSame($this->oldpublic, $setup->get_public_key());
        // Control: core stored the fresh keys, so every node reads the same new pair.
        $this->assertSame($newprivate, get_config('core', 'oauth2_private_key'));
        $this->assertSame($newencryption, get_config('core', 'oauth2_encryption_key'));
    }

    /**
     * A copied dataroot can carry the key files when the config rows are already gone: a real run still removes
     * them from the shared and the node-local cache, and marks every other node's local cache as purged.
     */
    public function test_key_files_go_even_without_config_rows(): void {
        global $CFG;

        unset_config('oauth2_private_key');
        unset_config('oauth2_encryption_key');
        $this->plant_key_files();
        $this->assertCount(6, $this->key_files_present());
        $before = time();

        $this->run_cleaner();

        $this->assertSame([], $this->key_files_present());
        // Other nodes compare this stamp with their own .lastpurged and empty their localcachedir on the next use.
        $this->assertGreaterThanOrEqual($before, (int) get_config('core', 'localcachedirpurged'));
        $this->assertGreaterThanOrEqual($before, (int) $CFG->localcachedirpurged);
        // Control: the key core now hands out is not the planted one.
        $this->assertNotSame($this->oldprivate, (new \core\oauth2\setup())->get_private_key());
    }

    /**
     * A dry run prints the rows each table and the config would lose, never a value, and deletes and purges nothing.
     */
    public function test_dry_run_counts_and_changes_nothing(): void {
        global $DB;

        $purgedbefore = get_config('core', 'localcachedirpurged');

        $output = $this->run_cleaner(true);

        foreach (self::EMPTIED as $table) {
            $this->assertStringContainsString("- {$table}: 1", $output);
            $this->assertSame(1, $DB->count_records($table), $table);
        }
        $this->assertStringContainsString('- config.oauth2_private_key: 1', $output);
        $this->assertStringContainsString('- config.oauth2_encryption_key: 1', $output);
        $this->assertStringNotContainsString('- oauth2_server_clients:', $output);
        $this->assert_no_value_printed($output);
        $this->assertSame($this->oldprivate, get_config('core', 'oauth2_private_key'));
        $this->assertSame($this->oldencryption, get_config('core', 'oauth2_encryption_key'));
        $this->assertCount(6, $this->key_files_present());
        $this->assertSame($purgedbefore, get_config('core', 'localcachedirpurged'));

        // Control: the same run without dry run removes them.
        $this->run_cleaner();
        $this->assertSame(0, $DB->count_records('oauth2_server_client_access_tokens'));
        $this->assertFalse(get_config('core', 'oauth2_private_key'));
        $this->assertSame([], $this->key_files_present());
    }

    /**
     * A table the site does not have is skipped: the clearing reads the site's table list, and a name missing from
     * it is never queried.
     */
    public function test_missing_table_is_skipped(): void {
        global $DB;

        $tables = array_diff($DB->get_tables(), ['oauth2_server_client_granted_scopes']);
        new clean(['dryrun' => false, 'verbose' => false]);
        $method = new \ReflectionMethod(clean::class, 'clear_oauth2_server');
        ob_start();
        try {
            $method->invoke(null, $tables, false);
        } finally {
            ob_end_clean();
        }

        $this->assertSame(1, $DB->count_records('oauth2_server_client_granted_scopes'));
        // Control: the tables the list names are emptied by the same call.
        $this->assertSame(0, $DB->count_records('oauth2_server_client_access_tokens'));
        $this->assertSame(0, $DB->count_records('oauth2_server_client_secrets'));
    }
}
