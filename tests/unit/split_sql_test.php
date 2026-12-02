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
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * How the SQL typed into a cleaner's setting is split into statements and parameters.
 *
 * Each case names the database family, so both readings of a quote run on every database.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class split_sql_test extends advanced_testcase {
    /**
     * Split, and fold every run of white space to one space so a comment's gap does not matter.
     *
     * @param string $sql The SQL.
     * @param string $family The database family.
     * @return array List of [statement, parameters].
     */
    private function split(string $sql, string $family = 'postgres'): array {
        return array_map(
            fn($pair) => [preg_replace('/\s+/', ' ', $pair[0]), $pair[1]],
            clean::split_sql($sql, $family)
        );
    }

    /**
     * A line comment is dropped: a semicolon, a quote and a placeholder inside it change nothing.
     */
    public function test_line_comments(): void {
        $sql = "SELECT 1 -- what? ; DROP TABLE x '\n; SELECT 'a'";
        foreach (['postgres', 'mysql'] as $family) {
            $this->assertSame([['SELECT 1', []], ['SELECT ?', ['a']]], $this->split($sql, $family), $family);
        }
        // Without the comment marker the same text is code (the control).
        $this->assertSame(
            [['SELECT 1', []], ['DROP TABLE x ?', ["\n; SELECT "]]],
            $this->split("SELECT 1 ; DROP TABLE x '\n; SELECT '")
        );
        // A hash comment is MySQL's alone.
        $this->assertSame([['SELECT 1', []], ['SELECT 2', []]], $this->split("SELECT 1 # a; b\n; SELECT 2", 'mysql'));
        $this->assertSame(
            [['SELECT 1 # a', []], ['b #', []], ['SELECT 2', []]],
            $this->split('SELECT 1 # a; b # ; SELECT 2', 'postgres')
        );
    }

    /**
     * A block comment is dropped, and the words around it do not join.
     */
    public function test_block_comments(): void {
        $this->assertSame(
            [['UPDATE t SET a = 1 WHERE b = ?', ['x']], ['SELECT 2', []]],
            $this->split("UPDATE t SET a = 1/* ; ' ? :name */WHERE b = 'x'; SELECT 2")
        );
        // Unterminated: the rest is comment.
        $this->assertSame([['SELECT 1', []]], $this->split('SELECT 1 /* ; DROP TABLE x'));
    }

    /**
     * A double-quoted or backtick-quoted name is copied whole, with the semicolon and quote inside it.
     */
    public function test_quoted_identifiers(): void {
        $this->assertSame(
            [['SELECT "a;b\'c" FROM t', []], ['SELECT 2', []]],
            $this->split('SELECT "a;b\'c" FROM t; SELECT 2')
        );
        $this->assertSame([['SELECT "a""; b" FROM t', []]], $this->split('SELECT "a""; b" FROM t'));
        $this->assertSame(
            [["SELECT \x60a;b\x60 FROM t", []], ['SELECT 2', []]],
            $this->split("SELECT \x60a;b\x60 FROM t; SELECT 2", 'mysql')
        );
    }

    /**
     * PostgreSQL dollar quoting holds semicolons and quotes; other databases read a dollar as any character.
     */
    public function test_dollar_quoting(): void {
        $sql = "DO \$\$ BEGIN PERFORM 1; PERFORM 'x'; END \$\$; SELECT 'y'";
        $this->assertSame(
            [["DO \$\$ BEGIN PERFORM 1; PERFORM 'x'; END \$\$", []], ['SELECT ?', ['y']]],
            $this->split($sql)
        );
        $tagged = "DO \$body\$ SELECT 1; \$\$ ; \$body\$; SELECT 2";
        $this->assertSame(
            [["DO \$body\$ SELECT 1; \$\$ ; \$body\$", []], ['SELECT 2', []]],
            $this->split($tagged)
        );
        // Control: MySQL has no dollar quoting, so the first semicolon splits.
        $this->assertSame(
            [['DO $$ BEGIN PERFORM 1', []], ["PERFORM ?", ['x']], ['END $$', []], ['SELECT ?', ['y']]],
            $this->split($sql, 'mysql')
        );
        // A positional parameter and an identifier with dollars are not quotes.
        $this->assertSame([['SELECT $1, a$b$c', []], ['SELECT 2', []]], $this->split('SELECT $1, a$b$c; SELECT 2'));
    }

    /**
     * A backslash escapes a quote on MySQL and MariaDB only.
     */
    public function test_backslash_escapes(): void {
        $sql = "SELECT 'it\\'s;x'; SELECT 2";
        $this->assertSame([['SELECT ?', ["it's;x"]], ['SELECT 2', []]], $this->split($sql, 'mysql'));
        // PostgreSQL ends the literal at the quote after the backslash: the value is a backslash.
        $this->assertSame(
            [['SELECT ?s', ['it\\']], ['x?', ['; SELECT 2']]],
            $this->split($sql, 'postgres')
        );
        // A doubled backslash does not escape the quote that follows.
        $this->assertSame([['SELECT ?', ['a\\']], ['SELECT 2', []]], $this->split("SELECT 'a\\\\'; SELECT 2", 'mysql'));
        $this->assertSame([['SELECT ?', ["a\nb"]]], $this->split("SELECT 'a\\nb'", 'mysql'));
    }

    /**
     * The placeholders left in a statement are the ones that have a parameter: a question mark in a literal or
     * a comment is data, not a placeholder.
     */
    public function test_placeholders_are_counted_outside_literals_and_comments(): void {
        $sql = "UPDATE t SET a = '?', b = 'x' -- why?\n WHERE c = ':name' /* ? */ AND d = 'it''s?'; SELECT '?'";
        foreach (['postgres', 'mysql'] as $family) {
            foreach (clean::split_sql($sql, $family) as [$statement, $params]) {
                $this->assertSame(count($params), substr_count($statement, '?'), $family . ': ' . $statement);
                $this->assertDoesNotMatchRegularExpression('/:name|why/', $statement);
            }
        }
    }

    /**
     * The family of the site is the default, so execute_sql() needs no argument.
     */
    public function test_default_family_is_the_sites(): void {
        global $DB;
        $this->assertSame(clean::split_sql("SELECT 'a'", $DB->get_dbfamily()), clean::split_sql("SELECT 'a'"));
    }
}
