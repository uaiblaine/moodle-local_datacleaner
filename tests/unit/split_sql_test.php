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
        // A tag does not start with a digit; it may hold one after its first character.
        $this->assertSame([['SELECT $1$', []], ['$1$', []]], $this->split('SELECT $1$ ; $1$'));
        $this->assertSame([['SELECT $_1$ ; $_1$', []], ['SELECT 2', []]], $this->split('SELECT $_1$ ; $_1$; SELECT 2'));
        // PostgreSQL names may hold the bytes \x80-\xff, so a dollar after one runs on the name and opens no quote.
        $this->assertSame(
            [["SELECT 1 AS \xc3\xa9\$a\$", []], ['SELECT 2', []]],
            $this->split("SELECT 1 AS \xc3\xa9\$a\$; SELECT 2")
        );
        // Control: after a plain letter the same text is a dollar-quoted body holding the semicolon.
        $this->assertSame(
            [["SELECT 1 AS e \$a\$; SELECT 2", []]],
            $this->split("SELECT 1 AS e \$a\$; SELECT 2")
        );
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
     * PostgreSQL nests block comments: a statement written inside a nested comment stays a comment and never
     * runs. MySQL does not nest, and ends the comment at the first closer (the control).
     */
    public function test_nested_block_comments_on_postgres(): void {
        $sql = 'SELECT 1; /* outer /* inner */ DROP TABLE x; */ SELECT 2';
        $this->assertSame([['SELECT 1', []], ['SELECT 2', []]], $this->split($sql, 'postgres'));
        $this->assertSame(
            [['SELECT 1', []], ['DROP TABLE x', []], ['*/ SELECT 2', []]],
            $this->split($sql, 'mysql')
        );
        // A nested comment left open runs to the end on PostgreSQL.
        $this->assertSame([['SELECT 1', []]], $this->split('SELECT 1; /* a /* b */ DROP TABLE x;', 'postgres'));
    }

    /**
     * On MySQL and MariaDB a double dash opens a comment only before white space, a control character or the end:
     * `1--1` is arithmetic, and the rest of its line is code. PostgreSQL reads every double dash as a comment.
     */
    public function test_mysql_double_dash_needs_white_space(): void {
        $sql = "UPDATE t SET a = 1--1; UPDATE t SET b = 2\n; SELECT 3";
        $this->assertSame(
            [['UPDATE t SET a = 1--1', []], ['UPDATE t SET b = 2', []], ['SELECT 3', []]],
            $this->split($sql, 'mysql')
        );
        $this->assertSame([['UPDATE t SET a = 1', []], ['SELECT 3', []]], $this->split($sql, 'postgres'));
        // Before a space, a tab or the end it is a comment on MySQL too.
        foreach (["SELECT 1 -- x; DROP TABLE t\nSELECT 2", "SELECT 1 --\tx; DROP TABLE t\nSELECT 2"] as $comment) {
            $this->assertSame([['SELECT 1 SELECT 2', []]], $this->split($comment, 'mysql'), $comment);
        }
        $this->assertSame([['SELECT 1', []]], $this->split('SELECT 1 --', 'mysql'));
    }

    /**
     * After a dash, a block comment stays as written on MySQL and MariaDB: the space that replaces a dropped comment
     * would turn the arithmetic `1--/**\/ 2` into `1-- 2`, a comment that hides the rest of the line.
     */
    public function test_mysql_block_comment_after_dash_stays(): void {
        $sql = "UPDATE t SET a = 1--/**/ 2 WHERE id = 3";
        $this->assertSame([[$sql, []]], $this->split($sql, 'mysql'));
        // Control: elsewhere, and on PostgreSQL, the comment is dropped and leaves a space.
        $this->assertSame([['UPDATE t SET a = 1 2', []]], $this->split('UPDATE t SET a = 1 /**/ 2', 'mysql'));
        $this->assertSame([['UPDATE t SET a = 1', []]], $this->split($sql, 'postgres'));
    }

    /**
     * A PostgreSQL E'...' literal takes backslash escapes: an escaped quote does not end it, and the E goes with
     * the literal into the parameter. A plain literal ends at the quote after a backslash (the control, in
     * {@see self::test_backslash_escapes()}).
     */
    public function test_postgres_escape_strings(): void {
        $this->assertSame(
            [['SELECT ?', ["it's;x"]], ['SELECT 2', []]],
            $this->split("SELECT E'it\\'s;x'; SELECT 2", 'postgres')
        );
        $this->assertSame(
            [['SELECT ?, ?', ["a\nb\\", "AA\u{e9}q"]]],
            $this->split("SELECT e'a\\nb\\\\', E'\\x41\\101\\u00e9\\q'", 'postgres')
        );
        // An E that ends a name is not a prefix, and MySQL has no E literals.
        $this->assertSame([['SELECT nameE?', ['x']]], $this->split("SELECT nameE'x'", 'postgres'));
        $this->assertSame([['SELECT E?', ['x']]], $this->split("SELECT E'x'", 'mysql'));
    }

    /**
     * A MySQL backtick name takes no backslash escape: the backtick after a backslash ends it. A double-quoted
     * MySQL string does take one (the control).
     */
    public function test_mysql_backtick_takes_no_escape(): void {
        $this->assertSame(
            [["SELECT \x60a\\\x60", []], ['SELECT 2', []]],
            $this->split("SELECT \x60a\\\x60; SELECT 2", 'mysql')
        );
        $this->assertSame(
            [['SELECT "a\\"; b"', []], ['SELECT 2', []]],
            $this->split('SELECT "a\\"; b"; SELECT 2', 'mysql')
        );
    }

    /**
     * A MySQL executable comment runs its body on MySQL and MariaDB, so the SQL is refused there instead of the
     * comment being dropped. On PostgreSQL it is an ordinary comment (the control).
     */
    public function test_mysql_executable_comments_are_refused(): void {
        foreach (['SELECT 1 /*! , DROP TABLE x */', 'SELECT 1 /*M!100000 , DROP TABLE x */'] as $sql) {
            try {
                clean::split_sql($sql, 'mysql');
                $this->fail('An executable comment was accepted: ' . $sql);
            } catch (\moodle_exception $e) {
                $this->assertSame('error:sqlversioncomment', $e->errorcode);
            }
            $this->assertSame([['SELECT 1', []]], $this->split($sql, 'postgres'));
        }
        // An ordinary comment is still dropped on MySQL.
        $this->assertSame([['SELECT 1', []]], $this->split('SELECT 1 /* ! */', 'mysql'));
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
     * The verbose log reads each statement split_sql() returns again, with the same tokeniser: every statement of
     * this file's SQL splits again into itself alone with no parameter, so the second reading finds each name,
     * dollar body and string where the first found it, and the log never has to hide a whole statement for it.
     */
    public function test_statements_read_again_the_same_way(): void {
        $corpus = [
            "SELECT 1 -- what? ; DROP TABLE x '\n; SELECT 'a'",
            "SELECT 1 ; DROP TABLE x '\n; SELECT '",
            "SELECT 1 # a; b\n; SELECT 2",
            'SELECT 1 # a; b # ; SELECT 2',
            "UPDATE t SET a = 1/* ; ' ? :name */WHERE b = 'x'; SELECT 2",
            'SELECT 1 /* ; DROP TABLE x',
            'SELECT "a;b\'c" FROM t; SELECT 2',
            'SELECT "a""; b" FROM t',
            "SELECT \x60a;b\x60 FROM t; SELECT 2",
            "DO \$\$ BEGIN PERFORM 1; PERFORM 'x'; END \$\$; SELECT 'y'",
            "DO \$body\$ SELECT 1; \$\$ ; \$body\$; SELECT 2",
            'SELECT $1, a$b$c; SELECT 2',
            "SELECT 'it\\'s;x'; SELECT 2",
            "SELECT 'a\\\\'; SELECT 2",
            'SELECT 1; /* outer /* inner */ DROP TABLE x; */ SELECT 2',
            "UPDATE t SET a = 1--1; UPDATE t SET b = 2\n; SELECT 3",
            "SELECT E'it\\'s;x'; SELECT 2",
            "SELECT e'a\\nb\\\\', E'\\x41\\101\\u00e9\\q'",
            "SELECT nameE'x'",
            "SELECT \x60a\\\x60; SELECT 2",
            'SELECT "a\\"; b"; SELECT 2',
            "UPDATE t SET a = '?', b = 'x' -- why?\n WHERE c = ':name' /* ? */ AND d = 'it''s?'; SELECT '?'",
            "SELECT 'x'\$\$y\$\$, \xc3\xa9\$a\$ b \$a\$, \"\$\$c\" = \$q\$d\$q\$",
        ];
        foreach (['postgres', 'mysql'] as $family) {
            foreach ($corpus as $sql) {
                foreach (clean::split_sql($sql, $family) as [$statement]) {
                    $this->assertSame([[$statement, []]], clean::split_sql($statement, $family), "{$family}: {$sql}");
                    // A backtick is no quote on PostgreSQL, and a name left open is no statement the database runs:
                    // the log hides the whole statement for either.
                    $hidden = $family === 'postgres' && (str_contains($statement, "\x60") || $statement === 'b"; SELECT 2');
                    $this->assertSame(
                        $hidden,
                        clean::loggable_statement($statement, $family) === '[hidden]',
                        "{$family}: {$statement}"
                    );
                }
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
