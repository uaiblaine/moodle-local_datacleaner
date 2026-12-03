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

namespace cleaner_custom_sql_post;

use advanced_testcase;
use local_datacleaner\lib;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The environment SQL runs for the Environment bar environment whose URL is this site's, read through the
 * data cleaner's one reader of local_envbar and its one comparison of sites, only when config.php allows custom
 * SQL; each environment's SQL has a key of its own, the other environments' SQL is deleted, and the settings
 * page prints the Environment bar's values escaped.
 *
 * @package    cleaner_custom_sql_post
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class clean_test extends advanced_testcase {
    /** @var string The statement an environment runs, a marker row in the config table. */
    const SQL = "INSERT INTO {config} (name, value) VALUES ('dcmarker', 'ran')";

    /**
     * Allow custom SQL in config.php and reset the options a run leaves behind.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest(true);
        require_once($CFG->dirroot . '/local/datacleaner/tests/fixtures/fake_envbar.php');
        $CFG->config_php_settings[lib::CUSTOM_SQL_FLAG_KEY] = true;
    }

    /**
     * Restore the shared options for the tests that follow.
     */
    protected function tearDown(): void {
        new clean(['dryrun' => false, 'verbose' => false, 'reset' => false]);
        parent::tearDown();
    }

    /**
     * Stand for an installed Environment bar with the given environments.
     *
     * @param array $environments Map of showtext => matchpattern.
     */
    private function set_environments(array $environments): void {
        $records = [];
        foreach ($environments as $showtext => $matchpattern) {
            $records[] = (object) ['showtext' => (string) $showtext, 'matchpattern' => $matchpattern];
        }
        \core\di::set(
            \local_datacleaner\local\envbar::class,
            new \local_datacleaner\fake_envbar('https://prod.example.com', $records)
        );
    }

    /**
     * Stand for an installed Environment bar with one environment, and give it SQL.
     *
     * @param string $matchpattern The URL of the environment.
     */
    private function set_environment(string $matchpattern): void {
        $this->set_environments(['Staging' => $matchpattern]);
        set_config(clean::get_env_config_key('Staging'), self::SQL, 'cleaner_custom_sql_post');
    }

    /**
     * Run the cleaner and say whether the SQL ran.
     *
     * @param array $options Run options.
     * @param string|null $output Set to what the run printed.
     * @return bool
     */
    private function sql_ran(array $options = [], ?string &$output = null): bool {
        global $DB;
        $DB->delete_records('config', ['name' => 'dcmarker']);
        new clean($options + ['dryrun' => false, 'verbose' => false, 'reset' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $DB->record_exists('config', ['name' => 'dcmarker']);
    }

    /**
     * The host of this site.
     *
     * @return string
     */
    private function this_host(): string {
        global $CFG;
        return 'https://' . parse_url($CFG->wwwroot, PHP_URL_HOST);
    }

    /**
     * An environment whose URL is another host does not run; the same host does, however it is spelt.
     */
    public function test_environment_sql_runs_for_this_site_only(): void {
        global $CFG;

        $this->set_environment('https://other.example.com');
        $this->assertFalse($this->sql_ran());

        // Control: this site, spelt with another scheme, a path and capitals, is the same site.
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $this->set_environment('http://' . strtoupper($host) . '/other/');
        $this->assertTrue($this->sql_ran());
    }

    /**
     * Without local_envbar there is no environment and no fatal error.
     */
    public function test_without_envbar_only_the_global_sql_runs(): void {
        \core\di::set(\local_datacleaner\local\envbar::class, new \local_datacleaner\local\envbar());
        set_config('sql', self::SQL, 'cleaner_custom_sql_post');
        $this->assertTrue($this->sql_ran());
    }

    /**
     * Without the config.php flag neither the global SQL nor this environment's runs, and the run says why; a
     * value of the same name saved in the database does not count. With the flag both run (the control).
     */
    public function test_refuses_without_the_custom_sql_flag(): void {
        global $CFG;
        unset($CFG->config_php_settings[lib::CUSTOM_SQL_FLAG_KEY]);
        set_config(lib::CUSTOM_SQL_FLAG_KEY, 1);
        set_config('sql', self::SQL, 'cleaner_custom_sql_post');

        $this->assertFalse($this->sql_ran([], $output));
        $this->assertStringContainsString(get_string('customsqlrefused', 'local_datacleaner', lib::CUSTOM_SQL_FLAG_KEY), $output);
        $this->assertFalse($this->sql_ran(['dryrun' => true], $output));
        $this->assertStringContainsString(
            get_string('customsqlwouldrefuse', 'local_datacleaner', lib::CUSTOM_SQL_FLAG_KEY),
            $output
        );

        unset_config('sql', 'cleaner_custom_sql_post');
        $this->set_environment($this->this_host());
        $this->assertFalse($this->sql_ran());

        $CFG->config_php_settings[lib::CUSTOM_SQL_FLAG_KEY] = true;
        $this->assertTrue($this->sql_ran());
    }

    /**
     * Names that share a slug get keys of their own, so the SQL saved for one environment never runs on another
     * whose name differs only in punctuation, case or alphabet.
     */
    public function test_keys_do_not_collide(): void {
        $names = ['Staging-1', 'Staging 1', 'staging_1', 'Тест', 'Проба', 'Produção', 'Producao'];
        $keys = array_map(fn($name) => clean::get_env_config_key($name), $names);
        $this->assertCount(count($names), array_unique($keys));
        foreach ($keys as $key) {
            $this->assertMatchesRegularExpression('/^sql_env_[a-z0-9_]{0,40}_[0-9a-f]{16}$/', $key);
        }

        // The SQL of Staging-1, another host, does not run on Staging 1, this site.
        $this->set_environments(['Staging-1' => 'https://other.example.com', 'Staging 1' => $this->this_host()]);
        set_config(clean::get_env_config_key('Staging-1'), self::SQL, 'cleaner_custom_sql_post');
        $this->assertFalse($this->sql_ran());

        // Control: the SQL saved for Staging 1 runs.
        set_config(clean::get_env_config_key('Staging 1'), self::SQL, 'cleaner_custom_sql_post');
        $this->assertTrue($this->sql_ran());
    }

    /**
     * The upgrade moves the SQL of a legacy key to its environment's new key when one environment maps to it,
     * and leaves a legacy key two environments share, naming them.
     */
    public function test_rename_legacy_env_keys(): void {
        $component = 'cleaner_custom_sql_post';
        $this->set_environments(['Staging-1' => 'https://a.example.com', 'Staging 1' => 'https://b.example.com',
            'UAT' => 'https://c.example.com']);
        set_config('sql_env_staging_1', 'SELECT 1', $component);
        set_config('sql_env_uat', 'SELECT 2', $component);

        $left = clean::rename_legacy_env_keys();

        $this->assertSame(['sql_env_staging_1' => ['Staging-1', 'Staging 1']], $left);
        $this->assertSame('SELECT 1', get_config($component, 'sql_env_staging_1'));
        $this->assertFalse(get_config($component, clean::get_env_config_key('Staging-1')));
        $this->assertFalse(get_config($component, clean::get_env_config_key('Staging 1')));
        // Control: the key one environment maps to is moved.
        $this->assertFalse(get_config($component, 'sql_env_uat'));
        $this->assertSame('SELECT 2', get_config($component, clean::get_env_config_key('UAT')));
    }

    /**
     * After the SQL runs, the SQL saved for the other environments is deleted, this environment's and the global
     * SQL stay, and a setting whose name only looks like the prefix through a LIKE wildcard stays. The matrix's
     * keepotherenvironments keeps them, --reset deletes them anyway, and a dry run only counts.
     */
    public function test_other_environments_sql_is_deleted(): void {
        $component = 'cleaner_custom_sql_post';
        $this->set_environments(['Staging' => $this->this_host(), 'UAT' => 'https://uat.example.com']);
        $staging = clean::get_env_config_key('Staging');
        $uat = clean::get_env_config_key('UAT');
        $seed = function () use ($component, $staging, $uat) {
            set_config('sql', 'SELECT 1', $component);
            set_config($staging, 'SELECT 2', $component);
            set_config($uat, 'SELECT 3', $component);
            set_config('sqlXenvXlookalike', 'x', $component);
        };

        $seed();
        set_config('keepotherenvironments', 1, 'cleaner_environment_matrix');
        $this->sql_ran();
        $this->assertSame('SELECT 3', get_config($component, $uat));

        $this->sql_ran(['dryrun' => true], $output);
        $this->assertSame('SELECT 3', get_config($component, $uat));

        unset_config('keepotherenvironments', 'cleaner_environment_matrix');
        $this->sql_ran(['dryrun' => true], $output);
        $this->assertStringContainsString('Would delete the SQL of 1 other environment(s).', $output);
        $this->assertSame('SELECT 3', get_config($component, $uat));

        $this->sql_ran();
        $this->assertFalse(get_config($component, $uat));
        $this->assertSame('SELECT 1', get_config($component, 'sql'));
        $this->assertSame('SELECT 2', get_config($component, $staging));
        $this->assertSame('x', get_config($component, 'sqlXenvXlookalike'));

        // The reset option deletes them although the matrix keeps the other environments' values.
        $seed();
        set_config('keepotherenvironments', 1, 'cleaner_environment_matrix');
        $this->sql_ran(['reset' => true]);
        $this->assertFalse(get_config($component, $uat));
        $this->assertSame('SELECT 2', get_config($component, $staging));
    }

    /**
     * The settings page prints the Environment bar's names and URLs escaped, without credentials, and links only an
     * http(s) URL.
     */
    public function test_settings_escape_the_environment_bar_values(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->setAdminUser();
        $this->set_environments([
            '<img src=x onerror=alert(1)>' => 'javascript:alert(1)//"><b>x</b>',
            'Plain' => 'https://user:s3cr3t@plain.example.com/a"onmouseover="alert(1)',
        ]);

        $page = admin_get_root(true, true)->locate('cleaner_custom_sql_post');
        $html = [];
        foreach ($page->settings as $setting) {
            $html[$setting->name] = $setting->visiblename . ' | ' . $setting->description;
        }

        $evil = $html[clean::get_env_config_key('<img src=x onerror=alert(1)>')];
        $this->assertStringNotContainsString('<img', $evil);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $evil);
        $this->assertStringNotContainsString('href=', $evil);
        $this->assertStringNotContainsString('<b>', $evil);

        // Control: an http(s) URL is a link, its quote escaped and its credentials gone.
        $plain = $html[clean::get_env_config_key('Plain')];
        $this->assertStringContainsString('<a href="https://plain.example.com/a&quot;onmouseover=&quot;alert(1)">', $plain);
        $this->assertStringNotContainsString('s3cr3t', $plain);
    }

    /**
     * The descriptions of the per-environment settings are neutral to Markdown, which core applies to them, in
     * the link text and in the plain text alike; the name of a duplicated environment is warned about, escaped.
     */
    public function test_settings_are_neutral_to_markdown_and_warn_about_duplicate_names(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        require_once($CFG->libdir . '/weblib.php');
        $this->setAdminUser();
        $this->set_environments([
            'Linked' => 'https://[click](javascript:alert(1))@x.example.com/[click](javascript:alert(1))',
            'Plain' => 'ftp://[click](javascript:alert(1))',
        ]);

        $page = admin_get_root(true, true)->locate('cleaner_custom_sql_post');
        $html = [];
        foreach ($page->settings as $setting) {
            $html[$setting->name] = markdown_to_html((string) $setting->description);
        }
        foreach (['Linked', 'Plain'] as $name) {
            $desc = $html[clean::get_env_config_key($name)];
            $this->assertStringNotContainsString('href="javascript', $desc, $name);
            $this->assertStringContainsString('&#91;click&#93;', $desc, $name);
            $this->assertSame(
                $name === 'Linked' ? 1 : 0,
                substr_count($desc, '<a '),
                $name
            );
        }
        // Control: no duplicate, no warning.
        $this->assertArrayNotHasKey('env_duplicates', $html);

        // Two environments of one name share one key: a warning names them, escaped and neutral to Markdown.
        $records = [
            (object) ['showtext' => 'Twin <b>[x](javascript:alert(1))', 'matchpattern' => 'https://a.example.com'],
            (object) ['showtext' => 'Twin <b>[x](javascript:alert(1))', 'matchpattern' => 'https://b.example.com'],
            (object) ['showtext' => 'Single', 'matchpattern' => 'https://c.example.com'],
        ];
        \core\di::set(
            \local_datacleaner\local\envbar::class,
            new \local_datacleaner\fake_envbar('https://prod.example.com', $records)
        );
        $page = admin_get_root(true, true)->locate('cleaner_custom_sql_post');
        $warning = null;
        foreach ($page->settings as $setting) {
            if ($setting->name === 'env_duplicates') {
                $warning = markdown_to_html((string) $setting->description);
            }
        }
        $this->assertNotNull($warning);
        $this->assertStringNotContainsString('<b>', $warning);
        $this->assertStringNotContainsString('<a', $warning);
        $this->assertStringContainsString('Twin', $warning);
        $this->assertStringNotContainsString('Single', $warning);
    }

    /**
     * A URL with a blank line in its path is not linked: core runs the description through Markdown, which would
     * end the paragraph inside the link's address and read what follows as a Markdown link of its own. The same
     * URL without the blank line is a link (the control).
     */
    public function test_settings_do_not_link_a_url_with_white_space(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        require_once($CFG->libdir . '/weblib.php');
        $this->setAdminUser();
        $this->set_environments([
            'Split' => "https://x.example.com/a\n\n[x](javascript:alert(1))",
            'Whole' => 'https://x.example.com/a[x](javascript:alert(1))',
        ]);

        $page = admin_get_root(true, true)->locate('cleaner_custom_sql_post');
        $html = [];
        foreach ($page->settings as $setting) {
            $html[$setting->name] = markdown_to_html((string) $setting->description);
        }
        $split = $html[clean::get_env_config_key('Split')];
        $this->assertStringNotContainsString('<a', $split);
        $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\']?\s*javascript/i', $split);
        $this->assertStringContainsString('&#91;x&#93;', $split);

        $whole = $html[clean::get_env_config_key('Whole')];
        $this->assertSame(1, substr_count($whole, '<a '));
        $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\']?\s*javascript/i', $whole);
    }

    /**
     * The line that names the environment a wash runs for carries no control character of its URL or its name.
     */
    public function test_verbose_line_has_no_control_characters(): void {
        $this->set_environment($this->this_host() . '/a' . "\n" . 'FORGED LINE');
        $this->sql_ran(['dryrun' => true, 'verbose' => true], $output);
        $this->assertStringContainsString('/a FORGED LINE', $output);
        $this->assertStringNotContainsString("\nFORGED LINE", $output);

        $name = 'Staging' . "\n" . 'FORGED NAME';
        $this->set_environments([$name => $this->this_host() . '/a']);
        set_config(clean::get_env_config_key($name), self::SQL, 'cleaner_custom_sql_post');
        $this->assertTrue($this->sql_ran(['verbose' => true], $output));
        $this->assertStringContainsString('Staging FORGED NAME', $output);
        $this->assertStringNotContainsString("\nFORGED NAME", $output);
    }
}
