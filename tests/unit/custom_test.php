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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Testcase for cleaner_custom_sql_*
 *
 * @package     local_datacleaner
 * @copyright   2019 Srdjan Janković <srdjan@catalyst.net.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\cleaner_custom_sql_pre\clean::class)]
#[CoversClass(\cleaner_custom_sql_post\clean::class)]
final class custom_test extends advanced_testcase {
    /**
     * Allow custom SQL as config.php would.
     *
     * @return void
     */
    public function setUp(): void {
        global $CFG;
        parent::setUp();
        // The custom SQL cleaners run SQL only when config.php allows it; execute_sql_test covers the refusal.
        $CFG->config_php_settings[\local_datacleaner\lib::CUSTOM_SQL_FLAG_KEY] = true;
    }

    /**
     * Restore the default dryrun and verbose options for the tests that follow.
     *
     * The cleaner constructor merges its options into a static shared by every cleaner class, which
     * resetAfterTest() does not restore.
     *
     * @return void
     */
    public function tearDown(): void {
        new \cleaner_custom_sql_pre\clean(['verbose' => false, 'dryrun' => false]);

        parent::tearDown();
    }

    /**
     * Tests that both custom SQL cleaners run the configured SQL with the table prefix expanded.
     *
     * The SQL names a missing table, so the database error carries the SQL that was sent. The dry-run pass only
     * checks that nothing throws.
     *
     * @return void
     */
    public function test_executes_sql(): void {
        global $DB;

        $this->resetAfterTest(true);

        $sql = "SELECT * FROM {table_that_is_not}";
        $prefix = $DB->get_prefix();
        $realsql = "SELECT * FROM {$prefix}table_that_is_not";

        foreach (['pre', 'post'] as $when) {
            $module = "cleaner_custom_sql_$when";
            $param = "run-$when-wash";
            $class = "$module\\clean";

            set_config('sql', $sql, $module);
            $cleaner = new $class([$param => true, 'dryrun' => false, 'verbose' => false]);
            try {
                $cleaner->execute();
                $this->fail("Should have thrown an exception");
            } catch (dml_write_exception $e) {
                $this->assertEquals($realsql, $e->sql);
            }

            set_config('sql', "SELECT 1;\nSELECT 2", $module);
            $cleaner = new $class([$param => true, 'dryrun' => true, 'verbose' => false]);
            $cleaner->execute();
        }
    }

    /**
     * A semicolon inside a quoted literal belongs to the literal, and statements split on the others.
     */
    public function test_semicolon_inside_a_literal(): void {
        global $DB;
        $this->resetAfterTest(true);
        set_config('unittestsqlsplit', 'before');

        $sql = "UPDATE {config} SET value = 'a;b' WHERE name = 'unittestsqlsplit';\r\nSELECT 1";
        set_config('sql', $sql, 'cleaner_custom_sql_pre');
        $cleaner = new \cleaner_custom_sql_pre\clean(['run-pre-wash' => true, 'dryrun' => false, 'verbose' => false]);
        $cleaner->execute();

        $this->assertSame('a;b', $DB->get_field('config', 'value', ['name' => 'unittestsqlsplit']));
    }
}
