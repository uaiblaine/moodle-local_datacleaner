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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The environment SQL runs for the Environment bar environment whose URL is this site's, read through the
 * data cleaner's one reader of local_envbar and its one comparison of sites.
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
     * Stand for an installed Environment bar with one environment, and give it SQL.
     *
     * @param string $matchpattern The URL of the environment.
     */
    private function set_environment(string $matchpattern): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/datacleaner/tests/fixtures/fake_envbar.php');
        \core\di::set(
            \local_datacleaner\local\envbar::class,
            new \local_datacleaner\fake_envbar('https://prod.example.com', [
                (object) ['showtext' => 'Staging', 'matchpattern' => $matchpattern],
            ])
        );
        set_config(clean::get_env_config_key('Staging'), self::SQL, 'cleaner_custom_sql_post');
    }

    /**
     * Run the cleaner for real and say whether the environment SQL ran.
     *
     * @return bool
     */
    private function environment_sql_ran(): bool {
        global $DB;
        $DB->delete_records('config', ['name' => 'dcmarker']);
        new clean(['dryrun' => false, 'verbose' => false]);
        clean::execute();
        return $DB->record_exists('config', ['name' => 'dcmarker']);
    }

    /**
     * An environment whose URL is another host does not run; the same host does, however it is spelt.
     */
    public function test_environment_sql_runs_for_this_site_only(): void {
        global $CFG;
        $this->resetAfterTest(true);

        $this->set_environment('https://other.example.com');
        $this->assertFalse($this->environment_sql_ran());

        // Control: this site, spelt with another scheme, a path and capitals, is the same site.
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $this->set_environment('http://' . strtoupper($host) . '/other/');
        $this->assertTrue($this->environment_sql_ran());
    }

    /**
     * Without local_envbar there is no environment and no fatal error.
     */
    public function test_without_envbar_only_the_global_sql_runs(): void {
        $this->resetAfterTest(true);
        \core\di::set(\local_datacleaner\local\envbar::class, new \local_datacleaner\local\envbar());
        set_config('sql', self::SQL, 'cleaner_custom_sql_post');
        $this->assertTrue($this->environment_sql_ran());
    }
}
