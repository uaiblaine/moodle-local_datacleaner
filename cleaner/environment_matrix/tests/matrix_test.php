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

namespace cleaner_environment_matrix;

use advanced_testcase;
use cleaner_environment_matrix\local\matrix;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the environment matrix redaction of production values.
 *
 * @package cleaner_environment_matrix
 * @author Jason den Dulk <jasondendulk@catalyst-au.net>
 * @copyright 2026 Catalyst IT
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(matrix::class)]
final class matrix_test extends advanced_testcase {
    /** @var string A secret value that must not be displayed on production. */
    const SECRET = 'zzunittestsecretzz';

    /** @var string A core secret setting (password setting, and in the sensible settings list). */
    const CORE_SECRET = 'smtppass';

    /** @var string A plugin with a secret setting. */
    const PLUGIN = 'tiny_premium';

    /** @var string A plugin secret setting (password setting, and in the sensible settings list). */
    const PLUGIN_SECRET = 'apikey';

    /** @var string A secret-like setting name to test independently of the sensible settings list. */
    const SECRET_LIKE = 'proxypassword';

    /** @var string A plugin used for settings that are not in the admin tree. */
    const NON_TREE_PLUGIN = 'unittest_matrix_plugin';

    /** @var string A core setting that is not a secret. */
    const CORE_NON_SECRET = 'fullnamedisplay';

    /** @var string A core setting forced in config.php. */
    const FORCED = 'unittestforced';

    /** @var string The production site URL, when this is not the production site. */
    const PROD_URL = 'https://prod.example.com';

    /** @var string A URL that does not match the production site URL, with HTML to check escaping. */
    const OTHER_URL = 'https://other.example.com/<b>';

    /** @var int The id of a non-production environment. */
    const ENV_ID = 5;

    /** @var string A saved non-production value. */
    const SAVED_VALUE = 'fakepassword';

    /**
     * Set up the secret values.
     */
    protected function setUp(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        parent::setUp();
        $this->resetAfterTest(true);
        $this->setAdminUser();

        set_config(self::CORE_SECRET, self::SECRET);
        set_config(self::PLUGIN_SECRET, self::SECRET, self::PLUGIN);
        $CFG->config_php_settings[self::FORCED] = 'forced';
    }

    /**
     * Make this site the production site, or not.
     *
     * @param bool $isprod
     */
    private function set_production(bool $isprod): void {
        global $CFG;
        $prod = $isprod ? $CFG->wwwroot : self::PROD_URL;
        set_config('original_wwwroot', base64_encode($prod));
    }

    /**
     * Save a non-production value for the core secret setting.
     */
    private function insert_saved_value(): void {
        global $DB;
        $DB->insert_record('cleaner_environment_matrixd', [
            'envid' => self::ENV_ID,
            'plugin' => 'core',
            'config' => self::CORE_SECRET,
            'value' => self::SAVED_VALUE,
        ]);
    }

    /**
     * Secrets and forced values are redacted on production.
     */
    public function test_should_redact_production(): void {
        $this->set_production(true);

        $this->assertTrue(matrix::should_redact(self::CORE_SECRET, 'core'));
        $this->assertTrue(matrix::should_redact(self::PLUGIN_SECRET, self::PLUGIN));
        $this->assertTrue(matrix::should_redact(self::FORCED, 'core'));
        $this->assertFalse(matrix::should_redact(self::CORE_NON_SECRET, 'core'));

        $this->assertEquals(matrix::REDACTED, matrix::redact_value(self::SECRET, self::CORE_SECRET, 'core'));
        $this->assertEquals('', matrix::redact_value('', self::CORE_SECRET, 'core'));
        $this->assertEquals(self::SAVED_VALUE, matrix::redact_value(self::SAVED_VALUE, self::CORE_NON_SECRET, 'core'));
    }

    /**
     * Nothing is redacted on non-production sites.
     */
    public function test_should_redact_non_production(): void {
        $this->set_production(false);

        $this->assertFalse(matrix::should_redact(self::CORE_SECRET, 'core'));
        $this->assertFalse(matrix::should_redact(self::PLUGIN_SECRET, self::PLUGIN));
        $this->assertFalse(matrix::should_redact(self::FORCED, 'core'));
        $this->assertEquals(self::SECRET, matrix::redact_value(self::SECRET, self::CORE_SECRET, 'core'));
    }

    /**
     * Search results redact secrets on production.
     */
    public function test_search_redacts_production(): void {
        $this->set_production(true);

        $result = matrix::search(self::CORE_SECRET);
        $this->assertEquals(matrix::REDACTED, $result['core'][self::CORE_SECRET]->value);

        $result = matrix::search(self::PLUGIN_SECRET);
        $this->assertEquals(matrix::REDACTED, $result[self::PLUGIN][self::PLUGIN_SECRET]->value);

        set_config(self::SECRET_LIKE, self::SECRET);
        $result = matrix::search(self::SECRET_LIKE);
        $this->assertEquals(matrix::REDACTED, $result['core'][self::SECRET_LIKE]->value);
    }

    /**
     * Secret-like configs outside the admin setting tree are found and redacted on production.
     */
    public function test_search_redacts_non_tree_secret_like_config(): void {
        $this->set_production(true);
        $configname = 'unittestmatrixproxypassword';
        set_config($configname, self::SECRET, self::NON_TREE_PLUGIN);

        $result = matrix::search($configname);
        $this->assertEquals(matrix::REDACTED, $result[self::NON_TREE_PLUGIN][$configname]->value);

        $result = matrix::search(self::SECRET);
        $this->assertArrayNotHasKey($configname, $result[self::NON_TREE_PLUGIN] ?? []);
    }

    /**
     * A search string with multiple words matches a setting whose label contains the phrase ('Proxy password').
     */
    public function test_search_multiple_words(): void {
        $this->set_production(false);
        set_config(self::SECRET_LIKE, 'proxy value');

        $result = matrix::search('proxy pass');
        $this->assertArrayHasKey(self::SECRET_LIKE, $result['core'] ?? []);
    }

    /**
     * Searching for a term that matches configs in and outside the admin tree returns both.
     */
    public function test_search_multiple_configs(): void {
        $this->set_production(false);
        $nontreeconfig = 'unittest_smtppass';
        set_config($nontreeconfig, 'non-tree value', self::NON_TREE_PLUGIN);

        $result = matrix::search(self::CORE_SECRET);
        $this->assertArrayHasKey(self::CORE_SECRET, $result['core']);
        $this->assertEquals('non-tree value', $result[self::NON_TREE_PLUGIN][$nontreeconfig]->value);
    }

    /**
     * Searching for a secret value on production does not reveal which setting it belongs to.
     */
    public function test_search_by_secret_value_production(): void {
        $this->set_production(true);

        $result = matrix::search(self::SECRET);
        $this->assertArrayNotHasKey(self::CORE_SECRET, $result['core'] ?? []);
        $this->assertArrayNotHasKey(self::PLUGIN_SECRET, $result[self::PLUGIN] ?? []);
    }

    /**
     * Search results are not redacted on non-production sites.
     */
    public function test_search_non_production(): void {
        $this->set_production(false);

        $result = matrix::search(self::CORE_SECRET);
        $this->assertEquals(self::SECRET, $result['core'][self::CORE_SECRET]->value);

        $result = matrix::search(self::SECRET);
        $this->assertEquals(self::SECRET, $result[self::PLUGIN][self::PLUGIN_SECRET]->value);
    }

    /**
     * On production, the production column is redacted, but saved non-production values are not.
     */
    public function test_get_matrix_data_production(): void {
        $this->set_production(true);
        $this->insert_saved_value();

        $data = matrix::get_matrix_data();
        $this->assertEquals(matrix::REDACTED, $data['core'][self::CORE_SECRET]['-1']->value);
        $this->assertEquals(self::SAVED_VALUE, $data['core'][self::CORE_SECRET][self::ENV_ID]->value);
    }

    /**
     * There is no production column on non-production sites, and saved values are not redacted.
     */
    public function test_get_matrix_data_non_production(): void {
        $this->set_production(false);
        $this->insert_saved_value();

        $data = matrix::get_matrix_data();
        $this->assertArrayNotHasKey('-1', $data['core'][self::CORE_SECRET]);
        $this->assertEquals(self::SAVED_VALUE, $data['core'][self::CORE_SECRET][self::ENV_ID]->value);
    }

    /**
     * Stand for an installed Environment bar.
     *
     * @param string|null $prodwwwroot Its production URL.
     * @param array $records Its environments.
     */
    private function set_envbar(?string $prodwwwroot, array $records = []): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/datacleaner/tests/fixtures/fake_envbar.php');
        \core\di::set(\local_datacleaner\local\envbar::class, new \local_datacleaner\fake_envbar($prodwwwroot, $records));
    }

    /**
     * The data cleaner and Environment bar production URLs must be set and equal; without local_envbar the
     * warning says so instead of failing.
     */
    public function test_get_production_config_warning(): void {
        // No Environment bar installed.
        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        $this->assertFalse(matrix::environmentbar_exists());
        $this->assertEquals(
            get_string('prodconfig_noenvbarprodwwwroot', 'cleaner_environment_matrix'),
            matrix::get_production_config_warning()
        );

        // Consistent, after normalisation.
        $this->set_envbar(self::PROD_URL . '/');
        $this->assertNull(matrix::get_production_config_warning());

        // Mismatched.
        set_config('original_wwwroot', base64_encode(self::OTHER_URL));
        $warning = matrix::get_production_config_warning();
        $this->assertStringContainsString(self::OTHER_URL, $warning);
        $this->assertStringContainsString(self::PROD_URL, $warning);
        $this->assertStringContainsString(s(self::OTHER_URL), matrix::get_production_config_warning(true));

        // Data cleaner URL not set.
        unset_config('original_wwwroot');
        $this->assertEquals(
            get_string('prodconfig_nooriginalwwwroot', 'cleaner_environment_matrix'),
            matrix::get_production_config_warning()
        );
    }

    /**
     * Without local_envbar there are no environments and no fatal error.
     */
    public function test_get_environments_without_envbar(): void {
        $this->assertSame([], matrix::get_environments());
        $this->assertFalse(matrix::refresh_environments());
    }

    /**
     * Reading the environments writes nothing; refresh_environments() writes the rows.
     */
    public function test_get_environments_does_not_write(): void {
        global $DB;
        $this->set_envbar(self::PROD_URL, [(object) ['showtext' => 'Staging', 'matchpattern' => 'https://staging.example.com']]);

        $this->assertSame([], matrix::get_environments());
        $this->assertSame(0, $DB->count_records('cleaner_environment_matrix'));
        $this->assertTrue(matrix::environments_need_refresh());

        // Control: the refresh writes the row, which the next read lists.
        matrix::refresh_environments();
        $this->assertSame(1, $DB->count_records('cleaner_environment_matrix'));
        $this->assertCount(1, matrix::get_environments());
        $this->assertFalse(matrix::environments_need_refresh());
    }

    /**
     * On production a value shaped like a secret is redacted whatever the setting is called.
     */
    public function test_redacts_secret_shaped_values_on_production(): void {
        $token = 'Ab12Cd34Ef56Gh78Ij90Kl12';

        $this->set_production(true);
        $this->assertEquals(matrix::REDACTED, matrix::redact_value($token, self::CORE_NON_SECRET, 'core'));
        $this->assertEquals('https://ldap.example.com', matrix::redact_value('https://ldap.example.com', 'host_url', 'core'));
        $this->assertEquals(
            matrix::REDACTED,
            matrix::redact_value('ldaps://admin:pw@ldap.example.com', self::CORE_NON_SECRET, 'core')
        );

        // Control: elsewhere the value stays editable.
        $this->set_production(false);
        $this->assertEquals($token, matrix::redact_value($token, self::CORE_NON_SECRET, 'core'));
    }

    /**
     * Run the matrix cleaner on this site and return what it printed.
     *
     * @param array $options Cleaner options.
     * @return string
     */
    private function run_cleaner(array $options): string {
        new clean($options + ['dryrun' => false, 'verbose' => true, 'reset' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * Save a value for this site's environment and for another one; return this site's environment id.
     *
     * @param string $value The value saved for this site.
     * @return int
     */
    private function setup_environments(string $value): int {
        global $CFG, $DB;
        $this->set_envbar(self::PROD_URL, [
            (object) ['showtext' => 'This copy', 'matchpattern' => $CFG->wwwroot],
            (object) ['showtext' => 'Other', 'matchpattern' => 'https://other.example.com'],
        ]);
        matrix::refresh_environments();
        // The environment column is text, so the rows are matched here rather than in SQL.
        $ids = [];
        foreach ($DB->get_records('cleaner_environment_matrix') as $row) {
            $ids[$row->environment] = (int) $row->id;
        }
        $here = $ids['This copy'];
        $other = $ids['Other'];
        $DB->insert_record('cleaner_environment_matrixd', [
            'envid' => $here, 'plugin' => self::NON_TREE_PLUGIN, 'config' => 'unittestvalue', 'value' => $value,
        ]);
        $DB->insert_record('cleaner_environment_matrixd', [
            'envid' => $other, 'plugin' => self::NON_TREE_PLUGIN, 'config' => 'unittestvalue', 'value' => 'othervalue',
        ]);
        return $here;
    }

    /**
     * The wash applies this site's value without printing it, even in verbose mode, and without warnings for
     * a setting outside the admin tree or a missing reset option.
     */
    public function test_execute_never_prints_values(): void {
        $this->set_production(false);
        $this->setup_environments(self::SECRET);

        $output = $this->run_cleaner([]);

        $this->assertSame(self::SECRET, get_config(self::NON_TREE_PLUGIN, 'unittestvalue'));
        $this->assertStringContainsString(self::NON_TREE_PLUGIN . '/unittestvalue', $output);
        $this->assertStringNotContainsString(self::SECRET, $output);
    }

    /**
     * After a wash only this site's values remain, unless the matrix keeps the others; --reset deletes them anyway.
     */
    public function test_execute_purges_other_environments_by_default(): void {
        global $DB;
        $this->set_production(false);
        $here = $this->setup_environments('herevalue');

        set_config('keepotherenvironments', 1, 'cleaner_environment_matrix');
        $this->run_cleaner(['reset' => false]);
        $this->assertSame(2, $DB->count_records('cleaner_environment_matrixd'));

        $this->run_cleaner(['reset' => true]);
        $this->assertSame(1, $DB->count_records('cleaner_environment_matrixd'));

        $this->setup_environments('herevalue');
        set_config('keepotherenvironments', 0, 'cleaner_environment_matrix');
        $this->run_cleaner(['reset' => false]);
        $this->assertSame(0, $DB->count_records_select('cleaner_environment_matrixd', 'envid <> ?', [$here]));
        $this->assertGreaterThan(0, $DB->count_records('cleaner_environment_matrixd', ['envid' => $here]));
    }

    /**
     * When no environment has this site's URL, every saved value is deleted (none of them is this site's).
     */
    public function test_execute_without_matching_environment_purges_all(): void {
        global $DB;
        $this->set_production(false);
        $here = $this->setup_environments('herevalue');
        $DB->set_field('cleaner_environment_matrix', 'wwwroot', 'https://gone.example.com', ['id' => $here]);
        $this->set_envbar(self::PROD_URL, [
            (object) ['showtext' => 'This copy', 'matchpattern' => 'https://gone.example.com'],
            (object) ['showtext' => 'Other', 'matchpattern' => 'https://other.example.com'],
        ]);

        $this->run_cleaner(['reset' => false]);

        $this->assertSame(0, $DB->count_records('cleaner_environment_matrixd'));
        $this->assertFalse(get_config(self::NON_TREE_PLUGIN, 'unittestvalue'));
    }

    /**
     * The matrix form prints plugin and setting names escaped in its row labels.
     */
    public function test_form_escapes_row_labels(): void {
        $environments = [5 => (object) ['id' => 5, 'environment' => 'Copy', 'wwwroot' => 'https://copy.example.com']];
        $configitems = [
            'unittest<i>plug</i>' => [
                'cfg<b>name</b>' => [
                    5 => (object) ['plugin' => 'unittest<i>plug</i>', 'config' => 'cfg<b>name</b>', 'value' => 'v', 'envid' => 5],
                ],
            ],
        ];
        $url = new \moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
        $form = new \cleaner_environment_matrix\form\matrix($url, [
            'searchitems' => [],
            'configitems' => $configitems,
            'environments' => $environments,
            'search' => '',
        ]);
        $html = $form->render();

        $this->assertStringNotContainsString('cfg<b>name</b>', $html);
        $this->assertStringContainsString('cfg&lt;b&gt;name&lt;/b&gt;', $html);
    }

    /**
     * The matrix page sends no header that disables the browser's protections.
     */
    public function test_page_sends_no_xss_protection_header(): void {
        global $CFG;
        $source = file_get_contents($CFG->dirroot . '/local/datacleaner/cleaner/environment_matrix/index.php');
        $this->assertStringNotContainsString('X-XSS-Protection', $source);
    }

    /**
     * A dry run keeps every row: it does not refresh the environments from local_envbar and does not purge.
     */
    public function test_dry_run_keeps_rows(): void {
        global $CFG, $DB;
        $this->set_production(false);
        $this->setup_environments('herevalue');
        $values = $DB->count_records('cleaner_environment_matrixd');
        $environments = $DB->count_records('cleaner_environment_matrix');

        // The Environment bar gains an environment the matrix has no row for.
        $this->set_envbar(self::PROD_URL, [
            (object) ['showtext' => 'This copy', 'matchpattern' => $CFG->wwwroot],
            (object) ['showtext' => 'Other', 'matchpattern' => 'https://other.example.com'],
            (object) ['showtext' => 'Newest', 'matchpattern' => 'https://newest.example.com'],
        ]);

        $this->run_cleaner(['dryrun' => true, 'reset' => true]);
        $this->assertSame($values, $DB->count_records('cleaner_environment_matrixd'));
        $this->assertSame($environments, $DB->count_records('cleaner_environment_matrix'));

        // Control: the same run for real refreshes the rows and purges the other environments.
        $this->run_cleaner(['dryrun' => false, 'reset' => true]);
        $this->assertSame($environments + 1, $DB->count_records('cleaner_environment_matrix'));
        $this->assertLessThan($values, $DB->count_records('cleaner_environment_matrixd'));
    }

    /**
     * The Environment bar naming this site as production makes the production column appear and redacts it,
     * whatever URL the data cleaner has stored: redaction decides on every recorded fact.
     */
    public function test_get_matrix_data_envbar_production(): void {
        global $CFG;
        $this->set_production(false);
        $this->set_envbar($CFG->wwwroot . '/moodle');
        $this->insert_saved_value();

        $data = matrix::get_matrix_data();
        $this->assertEquals(matrix::REDACTED, $data['core'][self::CORE_SECRET]['-1']->value);

        // Control: the Environment bar naming another site shows no production column.
        $this->set_envbar(self::PROD_URL);
        $this->assertArrayNotHasKey('-1', matrix::get_matrix_data()['core'][self::CORE_SECRET]);
    }

    /**
     * The warning that is printed and logged carries no user or password of the URLs.
     */
    public function test_production_config_warning_has_no_credentials(): void {
        set_config('original_wwwroot', base64_encode('https://user:s3cr3tpw@other.example.com'));
        $this->set_envbar('https://admin:t0psecret@prod.example.com');
        $warning = matrix::get_production_config_warning();
        $this->assertStringContainsString('other.example.com', $warning);
        $this->assertStringNotContainsString('s3cr3tpw', $warning);
        $this->assertStringNotContainsString('t0psecret', $warning);
    }

    /**
     * The wash finds this site's environment by host and port, whatever scheme, path and capitals its URL has.
     */
    public function test_execute_matches_this_site_by_host(): void {
        global $CFG, $DB;
        $this->set_production(false);
        $here = $this->setup_environments('herevalue');
        $variant = 'http://' . strtoupper(parse_url($CFG->wwwroot, PHP_URL_HOST)) . '/elsewhere/';
        $DB->set_field('cleaner_environment_matrix', 'wwwroot', $variant, ['id' => $here]);
        $this->set_envbar(self::PROD_URL, [
            (object) ['showtext' => 'This copy', 'matchpattern' => $variant],
            (object) ['showtext' => 'Other', 'matchpattern' => 'https://other.example.com'],
        ]);

        $this->run_cleaner(['reset' => false]);
        $this->assertSame('herevalue', get_config(self::NON_TREE_PLUGIN, 'unittestvalue'));
    }

    /**
     * Off production a password forced in config.php is matched by its name only and gets an empty prefill;
     * on production it is redacted.
     */
    public function test_search_forced_password(): void {
        global $CFG;
        $this->set_production(false);
        $CFG->config_php_settings[self::CORE_SECRET] = 'forcedpw123';
        $CFG->{self::CORE_SECRET} = 'forcedpw123';

        $result = matrix::search(self::CORE_SECRET);
        $this->assertSame('', $result['core'][self::CORE_SECRET]->value);
        $this->assertArrayNotHasKey(self::CORE_SECRET, matrix::search('forcedpw123')['core'] ?? []);

        $this->set_production(true);
        $this->assertSame(matrix::REDACTED, matrix::search(self::CORE_SECRET)['core'][self::CORE_SECRET]->value);

        // Control: the same setting stored in the database stays editable off production.
        unset($CFG->config_php_settings[self::CORE_SECRET]);
        unset($CFG->{self::CORE_SECRET});
        $this->set_production(false);
        $this->assertSame(self::SECRET, matrix::search(self::CORE_SECRET)['core'][self::CORE_SECRET]->value);
    }

    /**
     * Off production a forced value the shared rule calls secret, or one outside the admin tree, gets an empty
     * prefill and is matched by name only, in the admin tree loop and in the config_plugins loop; a forced
     * ordinary tree value is still shown.
     */
    public function test_search_forced_non_password_secret_and_non_tree_value(): void {
        global $CFG;
        \local_datacleaner\local\secrets::reset_caches();
        $this->set_production(false);

        // Tree loop: a plain text setting that the site's list declares secret, forced in config.php.
        set_config('sensiblesettings', self::CORE_NON_SECRET . '@@none', 'adminpresets');
        $CFG->config_php_settings[self::CORE_NON_SECRET] = 'forcedsecretvalue';
        $CFG->{self::CORE_NON_SECRET} = 'forcedsecretvalue';
        $this->assertSame('', matrix::search(self::CORE_NON_SECRET)['core'][self::CORE_NON_SECRET]->value);
        $this->assertArrayNotHasKey(self::CORE_NON_SECRET, matrix::search('forcedsecretvalue')['core'] ?? []);

        // Config_plugins loop: a forced value of a setting the admin tree does not have.
        set_config('unittestforcedplain', 'dbvalue', self::NON_TREE_PLUGIN);
        $CFG->forced_plugin_settings[self::NON_TREE_PLUGIN]['unittestforcedplain'] = 'forcednontree';
        $found = matrix::search('unittestforcedplain');
        $this->assertSame('', $found[self::NON_TREE_PLUGIN]['unittestforcedplain']->value);
        $this->assertArrayNotHasKey('unittestforcedplain', matrix::search('forcednontree')[self::NON_TREE_PLUGIN] ?? []);

        // Control: a forced ordinary setting of the tree is shown, and found by its value (core shows it read-only).
        set_config('sensiblesettings', '', 'adminpresets');
        \local_datacleaner\local\secrets::reset_caches();
        $CFG->config_php_settings['defaultcity'] = 'Paris';
        $CFG->defaultcity = 'Paris';
        $this->assertSame('Paris', matrix::search('defaultcity')['core']['defaultcity']->value);
        // Control: the secret setting is shown again once nothing calls it secret.
        $this->assertSame('forcedsecretvalue', matrix::search(self::CORE_NON_SECRET)['core'][self::CORE_NON_SECRET]->value);
    }

    /**
     * A setting outside the admin tree that is already in the matrix is listed only under the saved items.
     */
    public function test_search_non_tree_saved_row_not_displayed_twice(): void {
        $this->set_production(false);
        set_config('unittestdup', 'dupvalue', self::NON_TREE_PLUGIN);
        $configitems = [self::NON_TREE_PLUGIN => ['unittestdup' => [self::ENV_ID => (object) ['value' => 'x']]]];

        $this->assertFalse(matrix::search('unittestdup', $configitems)[self::NON_TREE_PLUGIN]['unittestdup']->display);
        // Control: not saved yet, it is a search result.
        $this->assertTrue(matrix::search('unittestdup')[self::NON_TREE_PLUGIN]['unittestdup']->display);
    }

    /**
     * On production a value the shared rule calls secret is redacted: an encrypted value, a setting of the
     * admin presets list.
     */
    public function test_redacts_through_the_shared_rule(): void {
        \local_datacleaner\local\secrets::reset_caches();
        $this->set_production(true);
        set_config('sensiblesettings', 'unittestsens@@none', 'adminpresets');

        $this->assertSame(matrix::REDACTED, matrix::redact_value('sodium:c2hvcnQ=', self::CORE_NON_SECRET, 'core'));
        $this->assertSame(matrix::REDACTED, matrix::redact_value('plainvalue', 'unittestsens', 'core'));
        // Control: an ordinary value of an ordinary setting.
        $this->assertSame('plainvalue', matrix::redact_value('plainvalue', 'unittestother', 'core'));
    }

    /**
     * Saved values of environments local_envbar no longer has are counted and purged, with a config log row
     * naming the environment ids; nothing is purged without local_envbar or without a known environment.
     */
    public function test_purge_orphan_values(): void {
        global $CFG, $DB;
        $this->set_production(false);
        $here = $this->setup_environments('herevalue');
        $DB->insert_record('cleaner_environment_matrixd', [
            'envid' => 999, 'plugin' => self::NON_TREE_PLUGIN, 'config' => 'unittestvalue', 'value' => 'orphanvalue',
        ]);
        $total = $DB->count_records('cleaner_environment_matrixd');

        // Without local_envbar.
        \core\di::set(\local_datacleaner\local\envbar::class, new \local_datacleaner\local\envbar());
        $this->assertSame(0, matrix::count_orphan_values());
        $this->assertSame(0, matrix::purge_orphan_values());
        // With local_envbar but no environment.
        $this->set_envbar(self::PROD_URL, []);
        $this->assertSame(0, matrix::count_orphan_values());
        $this->assertSame(0, matrix::purge_orphan_values());
        $this->assertSame($total, $DB->count_records('cleaner_environment_matrixd'));
        $this->assertSame(0, $DB->count_records('config_log', ['name' => 'matrix_orphans_purged']));

        // Control: with the environments, the row of environment 999 goes.
        $this->set_envbar(self::PROD_URL, [
            (object) ['showtext' => 'This copy', 'matchpattern' => $CFG->wwwroot],
            (object) ['showtext' => 'Other', 'matchpattern' => 'https://other.example.com'],
        ]);
        $this->assertSame(1, matrix::count_orphan_values());
        $this->assertSame(1, matrix::purge_orphan_values());
        $this->assertSame($total - 1, $DB->count_records('cleaner_environment_matrixd'));
        $this->assertSame(0, $DB->count_records('cleaner_environment_matrixd', ['envid' => 999]));
        $this->assertGreaterThan(0, $DB->count_records('cleaner_environment_matrixd', ['envid' => $here]));
        $log = $DB->get_record('config_log', ['name' => 'matrix_orphans_purged'], '*', MUST_EXIST);
        $this->assertStringContainsString('999', $log->value);
        $this->assertStringNotContainsString('orphanvalue', $log->value . $log->oldvalue);
    }

    /**
     * A save writes the environments the page shows only, and logs each change by name and environment id,
     * never by value.
     */
    public function test_save_submission(): void {
        global $DB;
        $this->set_production(false);
        $here = $this->setup_environments('herevalue');
        $DB->delete_records('cleaner_environment_matrixd');
        $DB->delete_records('config_log');

        $data = (object) [
            'selected' => [self::NON_TREE_PLUGIN => ['unittestsaved' => '1']],
            'config' => [self::NON_TREE_PLUGIN => ['unittestsaved' => [$here => 'savedsecret', 999 => 'strayvalue']]],
        ];
        matrix::save_submission($data, []);

        // An environment the page does not show is not written.
        $this->assertSame(0, $DB->count_records('cleaner_environment_matrixd', ['envid' => 999]));
        // Control: the environment it shows is.
        $row = $DB->get_record('cleaner_environment_matrixd', ['envid' => $here], '*', MUST_EXIST);
        $this->assertSame('savedsecret', $row->value);
        $log = $DB->get_record('config_log', ['name' => 'matrix_value_added'], '*', MUST_EXIST);
        $this->assertStringContainsString(self::NON_TREE_PLUGIN . '/unittestsaved', $log->value);
        $this->assertStringNotContainsString('savedsecret', $log->value . $log->oldvalue);

        // Saving the same value again changes and logs nothing.
        matrix::save_submission($data, []);
        $this->assertSame(1, $DB->count_records('config_log'));

        $data->config[self::NON_TREE_PLUGIN]['unittestsaved'][$here] = 'newsecret';
        matrix::save_submission($data, []);
        $this->assertSame(1, $DB->count_records('config_log', ['name' => 'matrix_value_changed']));

        $data->selected[self::NON_TREE_PLUGIN]['unittestsaved'] = '0';
        matrix::save_submission($data, []);
        $this->assertSame(0, $DB->count_records('cleaner_environment_matrixd'));
        $this->assertSame(1, $DB->count_records('config_log', ['name' => 'matrix_value_deleted']));
        foreach ($DB->get_records('config_log') as $entry) {
            $this->assertStringNotContainsString('secret', $entry->value . $entry->oldvalue);
        }
    }

    /**
     * Save a value for a core admin setting in this site's environment.
     *
     * @param string $name The setting.
     * @param string $value The value.
     */
    private function save_core_value(string $name, string $value): void {
        global $DB;
        $here = $this->setup_environments('herevalue');
        $DB->insert_record('cleaner_environment_matrixd', [
            'envid' => $here, 'plugin' => 'core', 'config' => $name, 'value' => $value,
        ]);
    }

    /**
     * A dry run writes nothing and leaves the user as it was; a real run writes and switches back to the user.
     */
    public function test_apply_restores_the_user_and_writes_nothing_in_dry_run(): void {
        global $USER;
        $this->set_production(false);
        set_config('minpasswordlength', 8);
        $this->save_core_value('minpasswordlength', '12');
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->run_cleaner(['dryrun' => true]);
        $this->assertSame('8', get_config('core', 'minpasswordlength'));
        $this->assertSame((int) $user->id, (int) $USER->id);

        // Control: a real run writes, as the administrator, and gives the user back.
        $this->run_cleaner([]);
        $this->assertSame('12', get_config('core', 'minpasswordlength'));
        $this->assertSame((int) $user->id, (int) $USER->id);
    }

    /**
     * A value the admin setting rejects leaves the previous value, or no value when there was none.
     */
    public function test_apply_restores_a_rejected_value(): void {
        $this->set_production(false);
        set_config('minpasswordlength', 8);
        $this->save_core_value('minpasswordlength', 'notanumber');

        $output = $this->run_cleaner([]);
        $this->assertSame('8', get_config('core', 'minpasswordlength'));
        $this->assertStringNotContainsString('notanumber', $output);

        unset_config('minpasswordlength');
        $this->run_cleaner([]);
        $this->assertFalse(get_config('core', 'minpasswordlength'));
    }

    /**
     * Which method of the setting double throws.
     *
     * @return array
     */
    public static function throwing_methods(): array {
        return ['write_setting' => ['write_setting'], 'get_setting' => ['get_setting']];
    }

    /**
     * A setting that throws while its stored value is written through it leaves the previous value (or none),
     * and the exception goes on to the caller.
     *
     * @param string $method The method of the setting double that throws.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('throwing_methods')]
    public function test_apply_restores_a_value_when_the_setting_throws(string $method): void {
        $setting = new class ('minpasswordlength', 'Min', '', 8) extends \admin_setting_configtext {
            /** @var string The method that throws. */
            public $throwin = '';

            /**
             * Throw, or write.
             *
             * @param mixed $data The data.
             * @return string
             */
            public function write_setting($data) {
                if ($this->throwin === 'write_setting') {
                    throw new \RuntimeException('boom');
                }
                return '';
            }

            /**
             * Throw, or read.
             *
             * @return mixed
             */
            public function get_setting() {
                if ($this->throwin === 'get_setting') {
                    throw new \RuntimeException('boom');
                }
                return parent::get_setting();
            }
        };
        $page = new \admin_settingpage('unittestpage', 'Page');
        $page->add($setting);
        $tree = $this->createMock(\admin_root::class);
        $tree->method('search')->willReturn([(object) ['page' => $page]]);
        $apply = new \ReflectionMethod(clean::class, 'apply_value');
        $row = (object) ['plugin' => 'core', 'config' => 'minpasswordlength', 'value' => '12'];

        set_config('minpasswordlength', 8);
        $setting->throwin = $method;
        try {
            $apply->invoke(null, $tree, clone $row, false);
            $this->fail('The exception of the setting must reach the caller.');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
        $this->assertSame('8', get_config('core', 'minpasswordlength'));

        // With no previous value the setting is unset again.
        unset_config('minpasswordlength');
        try {
            $apply->invoke(null, $tree, clone $row, false);
            $this->fail('The exception of the setting must reach the caller.');
        } catch (\RuntimeException $e) {
            $this->assertFalse(get_config('core', 'minpasswordlength'));
        }

        // Control: the same value is kept when the setting does not throw.
        $setting->throwin = '';
        $apply->invoke(null, $tree, clone $row, false);
        $this->assertSame('12', get_config('core', 'minpasswordlength'));
    }

    /**
     * The environment header shows each environment's address without its user and password.
     */
    public function test_form_header_redacts_credentials(): void {
        $environments = [5 => (object) ['id' => 5, 'environment' => 'Copy', 'wwwroot' => 'https://user:s3cr3tpw@copy.example.com']];
        // The header row is drawn above a list, so the form needs a saved row.
        $configitems = ['unittest_plug' => ['cfg' => [
            5 => (object) ['plugin' => 'unittest_plug', 'config' => 'cfg', 'value' => 'v', 'envid' => 5],
        ]]];
        $url = new \moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
        $form = new \cleaner_environment_matrix\form\matrix($url, [
            'searchitems' => [],
            'configitems' => $configitems,
            'environments' => $environments,
            'search' => '',
        ]);
        $html = $form->render();
        $this->assertStringNotContainsString('s3cr3tpw', $html);
        $this->assertStringContainsString('copy.example.com', $html);
    }

    /**
     * Two plugins with a setting of the same name get a row each, each with its own help button.
     */
    public function test_form_rows_of_same_name_in_two_plugins(): void {
        global $CFG;
        $CFG->forced_plugin_settings['unittest_plugb']['samename'] = 'forced';
        $environments = [5 => (object) ['id' => 5, 'environment' => 'Copy', 'wwwroot' => 'https://copy.example.com']];
        $configitems = [];
        foreach (['unittest_pluga', 'unittest_plugb'] as $plugin) {
            $configitems[$plugin]['samename'][5] = (object) [
                'plugin' => $plugin, 'config' => 'samename', 'value' => 'v', 'envid' => 5,
            ];
        }
        $url = new \moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php');
        $form = new \cleaner_environment_matrix\form\matrix($url, [
            'searchitems' => [],
            'configitems' => $configitems,
            'environments' => $environments,
            'search' => '',
        ]);
        $html = $form->render();

        $a = strpos($html, 'unittest_pluga | samename');
        $b = strpos($html, 'unittest_plugb | samename');
        $this->assertNotFalse($a);
        $this->assertNotFalse($b);
        $this->assertLessThan($b, $a);
        $help = get_string('helpprefix2', '', get_string('configuration', 'cleaner_environment_matrix'));
        // Only the forced setting of the second plugin has a help button, beside its own row.
        $this->assertStringNotContainsString($help, substr($html, $a, $b - $a));
        $this->assertStringContainsString($help, substr($html, $b));
    }
}
