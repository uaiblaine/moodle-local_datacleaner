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
     * Text the splitter copies unbound is hidden from the logged copy: PostgreSQL dollar-quoted bodies, and
     * double-quoted strings on MySQL and MariaDB; names, placeholders and the other family's text stay.
     *
     * @param string $family The database family.
     * @param string $statement The statement as split_sql() returns it.
     * @param string $expected The logged copy.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('loggable_statements')]
    public function test_loggable_statement(string $family, string $statement, string $expected): void {
        $this->assertSame($expected, clean::loggable_statement($statement, $family));
    }

    /**
     * Statements and their logged copies.
     *
     * @return array
     */
    public static function loggable_statements(): array {
        return [
            'dollar anonymous' => ['postgres', 'DO $$ BEGIN PERFORM 1 /* S3cret */; END $$', 'DO $$[hidden]$$'],
            'dollar tagged' => [
                'postgres',
                'SELECT $q$p4ss $$ inner$q$, $z$x$z$',
                'SELECT $q$[hidden]$q$, $z$[hidden]$z$',
            ],
            'dollar unclosed' => ['postgres', 'SELECT $$ p4ss', 'SELECT $$[hidden]$$'],
            'postgres double quote is a name' => [
                'postgres',
                'SELECT "col" FROM {config} WHERE a = ?',
                'SELECT "col" FROM {config} WHERE a = ?',
            ],
            'dollar after a multibyte letter runs on the name' => [
                'postgres',
                "SELECT \xc3\xa9\$a\$ secret",
                "SELECT \xc3\xa9\$a\$ secret",
            ],
            'dollar after an ascii letter is no quote' => ['postgres', 'SELECT e$a$ secret', 'SELECT e$a$ secret'],
            'postgres parameter is not a quote' => ['postgres', 'SELECT $1, a$b$c', 'SELECT $1, a$b$c'],
            'mysql double quoted' => [
                'mysql',
                'UPDATE t SET a = "p4ss", b = "it""s \\" x"',
                'UPDATE t SET a = "[hidden]", b = "[hidden]"',
            ],
            'mysql unclosed' => ['mysql', 'SELECT "p4ss', 'SELECT "[hidden]"'],
            'mysql backtick name' => ['mysql', "SELECT \x60a\x60 FROM t WHERE b = ?", "SELECT \x60a\x60 FROM t WHERE b = ?"],
            'mysql dollar text' => ['mysql', 'SELECT $$ x $$', 'SELECT $$ x $$'],
            'mysql backtick name holding a double quote' => [
                'mysql',
                "UPDATE t SET \x60col\"a\x60 = \"S3cret\" WHERE b = ?",
                "UPDATE t SET \x60col\"a\x60 = \"[hidden]\" WHERE b = ?",
            ],
            'mysql double quote inside dollar text' => ['mysql', 'SELECT $$ "S3cret" $$', 'SELECT $$ "[hidden]" $$'],
            'postgres name holding dollars' => [
                'postgres',
                'UPDATE t SET "$$col" = $$S3cret$$ WHERE b = ?',
                'UPDATE t SET "$$col" = $$[hidden]$$ WHERE b = ?',
            ],
            'postgres name holding a tag' => ['postgres', 'SELECT "a$q$b", $q$S3cret$q$', 'SELECT "a$q$b", $q$[hidden]$q$'],
            'postgres double quote inside a body' => ['postgres', 'SELECT $$ "x" S3cret $$', 'SELECT $$[hidden]$$'],
            'other family copies names' => ['mssql', 'SELECT "a" FROM t WHERE b = ?', 'SELECT "a" FROM t WHERE b = ?'],
            'single-quoted literal passed as is' => ['postgres', "SELECT 'S3cret', E'p\\'4ss'", "SELECT '[hidden]', '[hidden]'"],
            'mysql single-quoted literal passed as is' => ['mysql', "SELECT 'S3c\\'ret'", "SELECT '[hidden]'"],
            'fail closed: postgres name left open' => ['postgres', 'SELECT "$$x = $$S3cret$$', '[hidden]'],
            'fail closed: mysql backtick left open' => ['mysql', "SELECT \x60a = \"S3cret\"", '[hidden]'],
            'fail closed: postgres backtick is no name' => ['postgres', "SELECT \x60x\x60, \$\$S3cret\$\$", '[hidden]'],
            'fail closed: mysql comment read anew' => ['mysql', 'SELECT 1-- "S3cret"', '[hidden]'],
            'fail closed: mysql executable comment' => ['mysql', 'SELECT 1 /*! "S3cret" */', '[hidden]'],
        ];
    }

    /**
     * A megabyte of SQL is masked in one linear pass, with no regular expression that can fail on it: an unclosed
     * string or body, and many names holding the other quote, each decided in well under two seconds.
     */
    public function test_loggable_statement_is_linear_on_large_input(): void {
        $units = 1 << 16;
        $cases = [
            ['mysql', 'SELECT "' . str_repeat('a', 1 << 20), 'SELECT "[hidden]"'],
            ['mysql', 'SELECT "' . str_repeat('\\a', 1 << 19), 'SELECT "[hidden]"'],
            ['postgres', 'SELECT $$' . str_repeat('a', 1 << 20), 'SELECT $$[hidden]$$'],
            ['postgres', str_repeat('"$$x" = $$S3cret$$, ', $units), str_repeat('"$$x" = $$[hidden]$$, ', $units)],
            ['mysql', str_repeat("\x60c\"\x60 = \"S3cret\", ", $units), str_repeat("\x60c\"\x60 = \"[hidden]\", ", $units)],
        ];
        foreach ($cases as [$family, $statement, $expected]) {
            $start = microtime(true);
            $logged = clean::loggable_statement($statement, $family);
            $elapsed = microtime(true) - $start;

            $this->assertSame($expected, $logged, $family);
            $this->assertLessThan(2.0, $elapsed, $family);
        }
    }

    /**
     * A dollar-quoted body (PostgreSQL) or a double-quoted string (MySQL) typed into the SQL never reaches the
     * verbose output of a real or dry run, and the statement still runs unchanged.
     */
    public function test_log_hides_unbound_bodies(): void {
        global $DB;
        if ($DB->get_dbfamily() === 'postgres') {
            $sql = "INSERT INTO {config} (name, value) VALUES ('dcdollar', \$tag\$Dollar-Pw-1\$tag\$)";
        } else if ($DB->get_dbfamily() === 'mysql') {
            $sql = "INSERT INTO {config} (name, value) VALUES ('dcdollar', \"Dollar-Pw-1\")";
        } else {
            $this->markTestSkipped('Only PostgreSQL and MySQL family statements are covered.');
        }
        foreach ([true, false] as $dryrun) {
            clean::set_options(['dryrun' => $dryrun, 'verbose' => true]);
            $output = $this->run_sql($sql);
            $this->assertStringContainsString('[hidden]', $output);
            $this->assertStringNotContainsString('Dollar-Pw-1', $output);
        }
        // Control: the real run ran the statement as typed.
        $this->assertSame('Dollar-Pw-1', $DB->get_field('config', 'value', ['name' => 'dcdollar']));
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

    /**
     * A log owned by another user cannot be chmod()ed by the wash, and an unsilenced call would warn on every
     * append. PHPUnit cannot own a file as another user, so the source is read: every chmod() of the log writer
     * is silenced, and the control is that the call exists at all.
     */
    public function test_log_file_chmod_is_silenced(): void {
        global $CFG;

        $source = file_get_contents($CFG->dirroot . '/local/datacleaner/classes/clean.php');
        $start = strpos($source, 'function append_to_log_file');
        $this->assertNotFalse($start);
        $body = substr($source, $start, strpos($source, "\n    }\n", $start) - $start);
        $this->assertSame(1, preg_match_all('/\bchmod\(\$file/', $body));
        $this->assertSame(1, preg_match_all('/@chmod\(\$file/', $body));
    }
}
