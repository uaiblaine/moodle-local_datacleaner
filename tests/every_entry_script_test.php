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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Holds the wash rules to every door the tree has: every CLI script and task checks the safeguards and
 * washes through clean::run_wash(), no other code runs a cleaner, and every web page of the plugin asks for a
 * login and, where it writes, for the session key first.
 *
 * The members are found by glob, so a new script, task, page or cleaner call is checked the day it is added
 * (moodle-dev/docs/security-defect-shapes.md, K6). Calls are read from PHP tokens, so a call named in a
 * comment or a string does not count. Shape of moodle-dev/templates/tests/every_entry_script_test.php.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class every_entry_script_test extends \basic_testcase {
    /** @var string The component under test. */
    private const COMPONENT = 'local_datacleaner';

    /**
     * The rules for the CLI scripts and tasks: a name, the globs that enumerate its members, the names of
     * the calls one of which each member must make, and the members exempt from it, each with the reason.
     */
    private const RULES = [
        'doors_check_the_safeguards' => [
            'globs' => ['cli/*.php', 'cleaner/*/cli/*.php', 'classes/task/*.php', 'cleaner/*/classes/task/*.php'],
            'calls' => ['safety_checks', 'require_safe_to_wash'],
            'exempt' => [
                'cli/lib.php', // Defines safety_checks(); not an entry script.
                'cli/sitedata_file_list.php', // Read only: prints the content hashes, writes nothing.
            ],
        ],
        'doors_wash_through_run_wash' => [
            'globs' => ['cli/*.php', 'cleaner/*/cli/*.php', 'classes/task/*.php', 'cleaner/*/classes/task/*.php'],
            'calls' => ['run_wash'],
            'exempt' => [
                'cli/lib.php', // Defines safety_checks(); not an entry script.
                'cli/sitedata_file_list.php', // Read only: prints the content hashes, writes nothing.
            ],
        ],
    ];

    /** @var string[] The calls of the safeguards: the first one a door makes decides whether the run is refused. */
    private const SAFEGUARD_CALLS = ['safety_checks', 'require_safe_to_wash'];

    /**
     * @var string[] Calls that write the wash log, the config log or a setting: a door makes none of them before
     * the safeguards decide, since a refused run must write nothing.
     */
    private const LOG_CALLS = ['print_message', 'log', 'debug_info', 'set_config', 'add_to_config_log'];

    /** @var string[] The top-level files that are not web entries: libraries, settings and version files. */
    private const NOT_WEB_ENTRIES = ['lib.php', 'settings.php', 'version.php'];

    /** @var string[] Calls that make a login or an admin page check: one each web entry must make. */
    private const LOGIN_CALLS = ['require_login', 'admin_externalpage_setup'];

    /** @var string[] Calls that check the session key, or read a form, which checks it. */
    private const SESSKEY_CALLS = ['require_sesskey', 'confirm_sesskey', 'get_data'];

    /** @var string[] Calls that make a write need a POST: data_submitted(), or a form's get_data(). */
    private const POST_CALLS = ['data_submitted', 'get_data'];

    /** @var string[] Calls that write: the config, the database, the matrix rows, the stored production URL. */
    private const WRITE_CALLS = [
        'set_config', 'unset_config', 'set_original_wwwroot', 'add_to_config_log', 'insert_record', 'insert_records',
        'update_record', 'delete_records', 'delete_records_select', 'set_field', 'set_field_select', 'execute',
        'refresh_environments', 'purge_other_environments', 'purge_orphan_values', 'save_submission',
    ];

    /**
     * Files outside tests/ allowed to run an execute() that is not the database's, which is how a cleaner
     * runs.
     *
     * Each with the reason; anything else calling it is a door that skips run_wash().
     */
    private const EXECUTE_CALLERS = [
        'classes/clean.php' => 'run_wash() itself.',
        'cleaner/users/classes/clean.php' => 'Runs a table_scrambler inside the users cleaner, not a cleaner.',
        'cleaner/orphaned_sitedata/classes/clean.php' => 'Runs its own sub-cleaners inside the cleaner.',
    ];

    /**
     * The tokens of a source that carry meaning: comments, white space and inline HTML are dropped.
     *
     * @param string $source PHP source.
     * @return array List of [token id or null for a single character, text].
     */
    private static function tokens(string $source): array {
        $ignored = [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_INLINE_HTML, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG];
        $tokens = [];
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (!in_array($token[0], $ignored, true)) {
                    $tokens[] = [$token[0], $token[1]];
                }
            } else {
                $tokens[] = [null, $token];
            }
        }
        return $tokens;
    }

    /**
     * Every call in a source, in order, read from tokens.
     *
     * A function declaration is not a call. A method call keeps the text of the token before its operator as
     * its receiver ($DB, db for $this->db, self, a class name).
     *
     * @param string $source PHP source.
     * @return array List of [name (lower case), receiver, true when the call has arguments, true for a method].
     */
    private static function calls(string $source): array {
        $tokens = self::tokens($source);
        $names = [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED];
        $operators = [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON];
        $calls = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!in_array($tokens[$i][0], $names, true) || ($tokens[$i + 1][1] ?? '') !== '(') {
                continue;
            }
            $previous = $tokens[$i - 1] ?? [null, ''];
            if ($previous[0] === T_FUNCTION) {
                continue;
            }
            $ismethod = in_array($previous[0], $operators, true);
            $name = strtolower(substr(strrchr('\\' . $tokens[$i][1], '\\'), 1));
            $calls[] = [
                $name,
                $ismethod ? ($tokens[$i - 2][1] ?? '') : '',
                ($tokens[$i + 2][1] ?? ')') !== ')',
                $ismethod,
            ];
        }
        return $calls;
    }

    /**
     * Does a source make one of these calls?
     *
     * @param string $source PHP source.
     * @param string[] $names Call names.
     * @return bool
     */
    private static function makes_call(string $source, array $names): bool {
        foreach (self::calls($source) as [$name]) {
            if (in_array($name, $names, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The position of the first call of a source among the names, or null when there is none.
     *
     * @param string $source PHP source.
     * @param string[] $names Call names.
     * @return int|null
     */
    private static function first_call(string $source, array $names): ?int {
        foreach (self::calls($source) as $position => [$name]) {
            if (in_array($name, $names, true)) {
                return $position;
            }
        }
        return null;
    }

    /**
     * Does a source run something that is not the database's execute(), by a call or by a callable name?
     *
     * A method or static call named execute whose receiver is not $DB, the db property, self, static or
     * parent counts, with or without arguments; so does a string that names it ('execute', 'class::execute'),
     * which is how a callable array or call_user_func() reaches it.
     *
     * @param string $source PHP source.
     * @return bool
     */
    private static function runs_a_cleaner(string $source): bool {
        foreach (self::calls($source) as [$name, $receiver, , $ismethod]) {
            if (
                $name === 'execute' && $ismethod
                && !in_array(strtolower($receiver), ['$db', 'db', 'self', 'static', 'parent'], true)
            ) {
                return true;
            }
        }
        foreach (self::tokens($source) as [$id, $text]) {
            if ($id === T_CONSTANT_ENCAPSED_STRING && preg_match('/^[\'"](?:[\w\\\\]*::)?execute[\'"]$/i', $text)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The PHP files of the plugin outside tests/, relative to its root.
     *
     * @return string[]
     */
    private static function source_files(): array {
        $root = dirname(__DIR__);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($file->getExtension() === 'php' && !preg_match('#(^|/)tests/#', $relative)) {
                $found[] = $relative;
            }
        }
        sort($found);
        return $found;
    }

    /**
     * Every (rule, member) pair the tree holds for the CLI scripts and tasks.
     *
     * @return array List of [rule name, path relative to the plugin root].
     */
    public static function members(): array {
        $root = dirname(__DIR__);
        $cases = [];
        foreach (self::RULES as $name => $rule) {
            foreach ($rule['globs'] as $glob) {
                foreach (glob($root . '/' . $glob) as $file) {
                    $relative = substr($file, strlen($root) + 1);
                    if (in_array($relative, $rule['exempt'], true)) {
                        continue;
                    }
                    $cases["{$name}: {$relative}"] = [$name, $relative];
                }
            }
        }
        return $cases;
    }

    /**
     * Every wash door of the tree: the members of the rule that the safeguards are checked.
     *
     * @return array List of [path relative to the plugin root].
     */
    public static function doors(): array {
        $cases = [];
        foreach (self::members() as [$name, $relative]) {
            if ($name === 'doors_check_the_safeguards') {
                $cases[$relative] = [$relative];
            }
        }
        return $cases;
    }

    /**
     * Does a source make one of the log calls before its first safeguard call?
     *
     * @param string $source PHP source.
     * @return bool True when a log call comes first, or when there is a log call and no safeguard call.
     */
    private static function logs_before_the_safeguards(string $source): bool {
        $log = self::first_call($source, self::LOG_CALLS);
        if ($log === null) {
            return false;
        }
        $check = self::first_call($source, self::SAFEGUARD_CALLS);
        return $check === null || $log < $check;
    }

    /**
     * Every web entry of the tree: a top-level PHP file of the plugin or of a cleaner that is not a library,
     * settings or version file.
     *
     * @return array List of [path relative to the plugin root].
     */
    public static function web_entries(): array {
        $root = dirname(__DIR__);
        $cases = [];
        foreach (array_merge(glob($root . '/*.php'), glob($root . '/cleaner/*/*.php')) as $file) {
            if (in_array(basename($file), self::NOT_WEB_ENTRIES, true)) {
                continue;
            }
            $relative = substr($file, strlen($root) + 1);
            $cases[$relative] = [$relative];
        }
        return $cases;
    }

    /**
     * Each member of each rule's class holds the rule.
     *
     * @param string $name The rule.
     * @param string $relative The member, relative to the plugin root.
     */
    #[DataProvider('members')]
    public function test_every_member_holds_the_rule(string $name, string $relative): void {
        $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
        $this->assertTrue(
            self::makes_call($source, self::RULES[$name]['calls']),
            "{$relative} does not hold the rule '{$name}'; add the check, or exempt it with the reason."
        );
    }

    /**
     * No wash door writes the log, the config log or a setting before the safeguards decide: print_message()
     * and the --force notice write clean.log and a config log row, which a run refused on production must not.
     *
     * @param string $relative The door, relative to the plugin root.
     */
    #[DataProvider('doors')]
    public function test_no_door_writes_before_the_safeguards(string $relative): void {
        $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
        $this->assertNotNull(self::first_call($source, self::SAFEGUARD_CALLS), "{$relative} never checks the safeguards.");
        $this->assertFalse(
            self::logs_before_the_safeguards($source),
            "{$relative} writes through the log before the safeguards decide; move the call after safety_checks()."
        );
    }

    /**
     * The scanner of the rule above sees a log call before the safeguards, and accepts one after (its control).
     */
    public function test_the_scanner_sees_a_log_call_before_the_safeguards(): void {
        $early = "<?php\nif (\$force) {\n    print_message('--force');\n}\nsafety_checks(false);\nclean::log('x');\n";
        $this->assertTrue(self::logs_before_the_safeguards($early));
        $late = "<?php\nsafety_checks(false);\nif (\$force) {\n    print_message('--force');\n}\nclean::log('x');\n";
        $this->assertFalse(self::logs_before_the_safeguards($late));
        foreach (['clean::debug_info();', "set_config('a', 1);", "add_to_config_log('a', '', '', 'b');"] as $code) {
            $this->assertTrue(self::logs_before_the_safeguards("<?php\n{$code}\nsafety_checks(false);\n"), $code);
        }
        $this->assertTrue(self::logs_before_the_safeguards("<?php\nclean::log('x');\n"));
    }

    /**
     * The rules have members: the CLI wash, the environment matrix CLI and the post-wash task.
     */
    public function test_known_doors_are_members(): void {
        $members = array_column(self::members(), 1);
        foreach (['cli/clean.php', 'cleaner/environment_matrix/cli/matrix_replace.php', 'classes/task/postwash.php'] as $door) {
            $this->assertContains($door, $members);
        }
    }

    /**
     * Every web entry asks for a login or an admin page setup.
     *
     * @param string $relative The entry, relative to the plugin root.
     */
    #[DataProvider('web_entries')]
    public function test_every_web_entry_requires_a_login(string $relative): void {
        $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
        $this->assertTrue(
            self::makes_call($source, self::LOGIN_CALLS),
            "{$relative} is a web entry that never calls require_login() or admin_externalpage_setup()."
        );
    }

    /**
     * Every web entry that writes checks the session key, or reads a form, before its first write.
     *
     * @param string $relative The entry, relative to the plugin root.
     */
    #[DataProvider('web_entries')]
    public function test_every_web_entry_that_writes_checks_the_sesskey_first(string $relative): void {
        $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
        $write = self::first_call($source, self::WRITE_CALLS);
        if ($write === null) {
            $this->assertNull($write, 'A page that writes nothing needs no session key.');
            return;
        }
        $key = self::first_call($source, self::SESSKEY_CALLS);
        $this->assertNotNull($key, "{$relative} writes and never checks the session key or reads a form.");
        $this->assertLessThan($write, $key, "{$relative} writes before it checks the session key.");
    }

    /**
     * Every web entry that writes takes a POST before its first write: a GET carrying a valid sesskey,
     * which a link, a log or a referrer can leak, must change nothing.
     *
     * @param string $relative The entry, relative to the plugin root.
     */
    #[DataProvider('web_entries')]
    public function test_every_web_entry_that_writes_takes_a_post_first(string $relative): void {
        $source = file_get_contents(dirname(__DIR__) . '/' . $relative);
        $write = self::first_call($source, self::WRITE_CALLS);
        if ($write === null) {
            $this->assertNull($write, 'A page that writes nothing needs no POST.');
            return;
        }
        $post = self::first_call($source, self::POST_CALLS);
        $this->assertNotNull($post, "{$relative} writes and never checks that the request is a POST.");
        $this->assertLessThan($write, $post, "{$relative} writes before it checks that the request is a POST.");
    }

    /**
     * The entries are found: the management page and the matrix and task pages are web entries.
     */
    public function test_known_pages_are_web_entries(): void {
        $entries = array_column(self::web_entries(), 0);
        foreach (['index.php', 'cleaner/environment_matrix/index.php', 'cleaner/scheduled_tasks/index.php'] as $page) {
            $this->assertContains($page, $entries);
        }
    }

    /**
     * The scanner reads calls from tokens: a call in a comment or a string is not one, a write before the key
     * is seen, and a callable name or a call with arguments counts as running a cleaner (the controls of the
     * rules above, which a source of the tree cannot be bent to show).
     */
    public function test_the_scanner_reads_tokens(): void {
        $commented = "<?php\n// require_login();\n/* set_config('a', 'b'); */\n\$x = 'require_sesskey()';\n";
        $this->assertFalse(self::makes_call($commented, self::LOGIN_CALLS));
        $this->assertNull(self::first_call($commented, self::WRITE_CALLS));

        $late = "<?php\nset_original_wwwroot(\$url);\nrequire_sesskey();\n";
        $this->assertGreaterThan(self::first_call($late, self::WRITE_CALLS), self::first_call($late, self::SESSKEY_CALLS));
        $early = "<?php\nrequire_sesskey();\nset_original_wwwroot(\$url);\n";
        $this->assertLessThan(self::first_call($early, self::WRITE_CALLS), self::first_call($early, self::SESSKEY_CALLS));

        $running = [
            '$class->execute();',
            '$class->execute($options);',
            'clean::execute($options);',
            '$method = [$cleaner, \'execute\'];',
            'call_user_func(\'cleaner_x\\\\clean::execute\');',
            '$run = $class->execute(...);',
        ];
        foreach ($running as $code) {
            $this->assertTrue(self::runs_a_cleaner("<?php\n" . $code . "\n"), $code);
        }
        $notrunning = ['$DB->execute($sql);', 'self::execute($a);', '$this->db->execute($sql);', '// $x->execute();'];
        foreach ($notrunning as $code) {
            $this->assertFalse(self::runs_a_cleaner("<?php\n" . $code . "\n"), $code);
        }
    }

    /**
     * No code outside tests/ runs a cleaner except run_wash() (and the listed inner runners).
     */
    public function test_no_other_code_runs_a_cleaner(): void {
        $root = dirname(__DIR__);
        $callers = [];
        foreach (self::source_files() as $relative) {
            if (self::runs_a_cleaner(file_get_contents($root . '/' . $relative))) {
                $callers[] = $relative;
            }
        }
        $allowed = array_keys(self::EXECUTE_CALLERS);
        sort($allowed);
        $this->assertSame($allowed, $callers, 'A cleaner runs outside run_wash(); route the door through clean::run_wash().');
    }

    /**
     * Every exemption still names a file, so a renamed member cannot keep a stale pass.
     */
    public function test_every_exemption_names_a_file(): void {
        foreach (self::RULES as $name => $rule) {
            foreach ($rule['exempt'] as $relative) {
                $this->assertFileExists(dirname(__DIR__) . '/' . $relative, "Rule '{$name}' exempts a missing file.");
            }
        }
        foreach (array_keys(self::EXECUTE_CALLERS) as $relative) {
            $this->assertFileExists(dirname(__DIR__) . '/' . $relative);
        }
    }
}
