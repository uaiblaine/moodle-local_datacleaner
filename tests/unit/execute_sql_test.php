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

namespace local_datacleaner;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Running the SQL typed into a cleaner's setting: what the log shows of it, and the config.php flag the custom SQL
 * cleaners need.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
#[CoversClass(lib::class)]
#[CoversClass(\cleaner_custom_sql_pre\clean::class)]
final class execute_sql_test extends advanced_testcase {
    /** @var string The statement the pre-wash SQL runs, a marker row in the config table. */
    const SQL = "INSERT INTO {config} (name, value) VALUES ('dcmarker', 'ran')";

    /**
     * Reset the shared options.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
        clean::set_options(['dryrun' => false, 'verbose' => false]);
    }

    /**
     * Restore the shared options for the tests that follow.
     */
    protected function tearDown(): void {
        clean::set_options(['dryrun' => false, 'verbose' => false]);
        parent::tearDown();
    }

    /**
     * Run SQL through execute_sql() and return what it printed.
     *
     * @param string $sql The SQL.
     * @return string
     */
    private function run_sql(string $sql): string {
        $runner = new class extends clean {
            /**
             * Run the SQL.
             *
             * @param string $sql The SQL.
             */
            public static function run(string $sql): void {
                self::execute_sql($sql);
            }
        };
        ob_start();
        try {
            $runner::run($sql);
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * The verbose output prints each statement with its placeholders and never a literal's value, in a dry run
     * and in a real run alike.
     */
    public function test_log_shows_placeholders_not_values(): void {
        global $DB;
        $sql = "UPDATE {config} SET value = 'S3cretPW' WHERE name = 'dcprobe'; " .
            "INSERT INTO {config} (name, value) VALUES ('dcprobe2', 'An0therPW')";

        foreach ([true, false] as $dryrun) {
            clean::set_options(['dryrun' => $dryrun, 'verbose' => true]);
            $output = $this->run_sql($sql);
            $this->assertStringContainsString('Executing: UPDATE {config} SET value = ? WHERE name = ?', $output);
            $this->assertStringContainsString('Executing: INSERT INTO {config} (name, value) VALUES (?, ?)', $output);
            $this->assertStringNotContainsString('S3cretPW', $output);
            $this->assertStringNotContainsString('An0therPW', $output);
        }
        // Control: the real run did run with the values.
        $this->assertSame('An0therPW', $DB->get_field('config', 'value', ['name' => 'dcprobe2']));
    }

    /**
     * Without the config.php flag the pre-wash SQL does not run and the run says why, also in a dry run; a value of
     * the same name in the database does not count. With the flag it runs (the control).
     */
    public function test_custom_sql_pre_needs_the_config_php_flag(): void {
        global $CFG, $DB;
        set_config('sql', self::SQL, 'cleaner_custom_sql_pre');
        set_config(lib::CUSTOM_SQL_FLAG_KEY, 1);
        unset($CFG->config_php_settings[lib::CUSTOM_SQL_FLAG_KEY]);
        $this->assertFalse(lib::is_custom_sql_allowed());

        $output = $this->run_pre(['dryrun' => true]);
        $wouldrefuse = get_string('customsqlwouldrefuse', 'local_datacleaner', lib::CUSTOM_SQL_FLAG_KEY);
        $refused = get_string('customsqlrefused', 'local_datacleaner', lib::CUSTOM_SQL_FLAG_KEY);
        $this->assertStringContainsString($wouldrefuse, $output);
        $output = $this->run_pre(['dryrun' => false]);
        $this->assertStringContainsString($refused, $output);
        $this->assertFalse($DB->record_exists('config', ['name' => 'dcmarker']));

        $CFG->config_php_settings[lib::CUSTOM_SQL_FLAG_KEY] = true;
        $this->assertTrue(lib::is_custom_sql_allowed());
        $output = $this->run_pre(['dryrun' => false]);
        $this->assertStringNotContainsString($refused, $output);
        $this->assertTrue($DB->record_exists('config', ['name' => 'dcmarker']));
    }

    /**
     * Run the pre-wash custom SQL cleaner and return what it printed.
     *
     * @param array $options Run options.
     * @return string
     */
    private function run_pre(array $options): string {
        new \cleaner_custom_sql_pre\clean($options + ['verbose' => false]);
        ob_start();
        try {
            \cleaner_custom_sql_pre\clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }
}
