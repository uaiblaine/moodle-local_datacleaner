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

use core\base;

/**
 * Base class for data cleaning plugins.
 *
 * A cleaner subplugin extends it as cleaner_<name>\clean and overrides execute(); one that reports
 * progress through new_task() and next_step() must also declare a TASK constant, its progress label.
 *
 * @package    local_datacleaner
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class clean {
    /**
     * Cleaners with a sortorder at or above this run in the post-wash, the others in the pre-wash.
     *
     * {@see run_wash()}, the management page and the post-wash task read this one value.
     */
    const POSTWASH_SORTORDER = 200;

    /** @var string Resource of the core lock that serialises washes across processes and web nodes. */
    const WASH_LOCK = 'wash';

    /** @var int Seconds a wash lock lives before a lock factory with expiry may reclaim it (a week). */
    const WASH_LOCK_LIFETIME = 604800;

    /** @var string The ASCII characters after which a `$` runs on an identifier (the bytes \x80-\xff do too). */
    const DOLLAR_QUOTE_PREVIOUS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_$';

    /**
     * Time of the last status line of each running task, keyed by task name.
     *
     * @var array
     */
    private static $tasks = [];

    /**
     * Runtime options shared by every cleaner, e.g. 'verbose', 'dryrun', 'filter'.
     *
     * Static: each constructor merges its options into the same array, so they persist for every
     * cleaner that runs later in the same process.
     *
     * @var array
     */
    protected static $options = [
        'verbose' => false,
        'dryrun' => false,
    ];

    /**
     * Is the current run refused by the safety rule? A refused run prints its reasons and writes nothing:
     * no clean.log line, no config log row and no lastwash setting.
     *
     * @var bool
     */
    private static $refused = false;

    /**
     * Whether {@see run_wash()} must add the ON DELETE CASCADE foreign keys of
     * {@see schema_add_cascade_delete} before this cleaner runs.
     *
     * @var bool
     */
    protected $needscascadedelete = false;

    /**
     * Steps completed in the current task.
     *
     * @var int
     */
    protected static $step = 0;

    /**
     * Total steps of the current task.
     *
     * @var int
     */
    protected static $maxsteps = 0;

    /**
     * Minus the start time while a task runs, then its duration in seconds once the last step is done.
     *
     * @var float
     */
    protected static $exectime = 0;

    /**
     * Constructor
     *
     * @param array $options Runtime configuration options for the plugin to apply.
     */
    public function __construct($options = []) {
        if (!is_array($options)) {
            throw new \coding_exception('Options should be an array');
        }

        self::$options = array_merge(self::$options, $options);
    }

    /**
     * Merge runtime options into the ones every cleaner reads, before any cleaner is built.
     *
     * The CLI calls it first, so that {@see log()} already knows about a dry run.
     *
     * @param array $options Options such as 'dryrun' and 'verbose'.
     */
    public static function set_options(array $options): void {
        self::$options = array_merge(self::$options, $options);
    }

    /**
     * Mark the current run as refused by the safety rule, or not; {@see log()} and {@see debug_info()} then
     * print without writing.
     *
     * Set by {@see run_wash()} and by safety_checks() of the CLI, before either prints the reasons.
     *
     * @param bool $refused True when {@see lib::get_unsafe_reasons()} gave a reason.
     */
    public static function set_refused(bool $refused): void {
        self::$refused = $refused;
    }

    /**
     * Is the current run refused by the safety rule?
     *
     * @return bool
     */
    public static function is_refused(): bool {
        return self::$refused;
    }

    /**
     * Is the current run a dry run?
     *
     * @return bool
     */
    public static function is_dryrun(): bool {
        return !empty(self::$options['dryrun']);
    }

    /**
     * Get whether this class needs cascade deletion.
     *
     * @return bool Whether cascade deletion is needed.
     */
    public function needs_cascade_delete() {
        return $this->needscascadedelete;
    }

    /**
     * Execute the plugin. Template to be overridden.
     */
    public static function execute() {
    }

    /**
     * In verbose mode, collect garbage cycles and print the memory use before and after.
     */
    public static function debugmemory() {
        if (isset(self::$options['verbose']) && self::$options['verbose']) {
            $before = display_size(memory_get_usage());
            $cycles = gc_collect_cycles();
            $after = display_size(memory_get_usage());
            self::debug(sprintf('Collected %03d cycles, memory use from %s to %s.', $cycles, $before, $after));
        }
    }

    /**
     * Print a message with the time and memory use, in verbose mode only.
     *
     * @param string $message
     */
    public static function debug($message = '') {
        if (isset(self::$options['verbose']) && self::$options['verbose']) {
            mtrace(sprintf('%s [%6s] %s', date('H:i:s'), display_size(memory_get_usage()), $message));
        }
    }

    /**
     * Shows a message with timestamp.
     *
     * @param string $message
     */
    public static function println($message = '') {
        printf("%s %s\n", date('H:i:s'), $message);
    }

    /**
     * Print the progress line of the current task (static::TASK), in verbose mode only.
     */
    protected static function update_status() {

        $taskname = static::TASK;
        $itemno = static::$step;
        $total = static::$maxsteps;

        // A task of no steps is complete from the start.
        $perc = $total > 0 ? $itemno * 100 / $total : 100;
        $timeleft = null;

        if (isset(self::$tasks[$taskname])) {
            // Time since the previous status line of this task.
            $now = time();

            $start = self::$tasks[$taskname];
            $elapsed = $now - $start;
            $timeleft = gmdate("H:i:s", intval($elapsed)) . ' elapsed.';

            // The next status line measures from here.
            self::$tasks[$taskname] = time();
        } else {
            // Save the start time for this task.
            self::$tasks[$taskname] = time();
        }

        if (!isset(self::$options['verbose']) || self::$options['verbose'] == true) {
            printf("\r %-20s %4d%% (%d/%d)    $timeleft  \n", $taskname, $perc, $itemno, $total);
        }

        if ($itemno == $total) {
            // The task is complete: forget its time and end the progress output.
            unset(self::$tasks[$taskname]);
            if (!isset(self::$options['verbose']) || self::$options['verbose'] == true) {
                printf("\n");
            }
        }
    }

    /**
     * Start a new task.
     *
     * @param int $maxsteps The number of steps for the task.
     */
    protected static function new_task($maxsteps) {
        static::$step = 0;
        static::$maxsteps = $maxsteps;
        static::update_status();
        static::$exectime = -microtime(true);
    }

    /**
     * Completed a step. Possibly the last one.
     *
     * @param int $increment The amount by which to increase the step number.
     */
    protected static function next_step($increment = 1) {
        static::$step += $increment;
        static::update_status();

        // Print the execution time if we're done.
        if (static::$step == static::$maxsteps) {
            static::$exectime += microtime(true);
            if (!isset(self::$options['verbose']) || self::$options['verbose'] == true) {
                echo "Execution took ", gmdate("H:i:s", (int) static::$exectime), PHP_EOL;
            }
        }
    }

    // Helpers for the cleaner subplugins: user and course selection, and running raw SQL.

    /**
     * Build the user selection criteria from a cleaner's config.
     *
     * @param object $config Cleaner config: minimumage (days since last access), keepsiteadmins (on unless
     *                       saved as off), keepusernames (comma-separated usernames).
     * @return array $criteria Criteria for {@see get_user_where_sql()}.
     */
    protected static function get_user_criteria($config) {
        global $CFG;

        $criteria = [];

        if (isset($config->minimumage)) {
            $interval = $config->minimumage;
            $criteria['timestamp'] = time() - ($interval * 24 * 60 * 60);
        }

        $keepsiteadmins = isset($config->keepsiteadmins) ? $config->keepsiteadmins : true;
        if ($keepsiteadmins) {
            $criteria['ignored_uids'] = explode(',', $CFG->siteadmins);
        }

        $keepusernames = isset($config->keepusernames) ? trim((string) $config->keepusernames) : "";
        if (!empty($keepusernames)) {
            $criteria['ignored_usernames'] = $keepusernames;
        }

        return $criteria;
    }

    /**
     * Build the SQL conditions on {user} for the criteria provided.
     *
     * @param  array $criteria Keys timestamp (lastaccess before), ignored_uids, ignored_usernames
     *                         (separated by commas or line breaks) and deleted; each one is optional.
     *
     * @return array [$sql, $params]: $sql is a run of ' AND ...' conditions to append to a WHERE
     *               clause, or '' when no criterion applies.
     */
    public static function get_user_where_sql($criteria = []) {
        global $DB;

        $extrasql = '';
        $params = [];

        if (isset($criteria['timestamp'])) {
            $extrasql = ' AND lastaccess < :timestamp ';
            $params['timestamp'] = $criteria['timestamp'];
        }

        if (isset($criteria['ignored_uids'])) {
            [$newextrasql, $extraparams] = $DB->get_in_or_equal($criteria['ignored_uids'], SQL_PARAMS_NAMED, 'uid', false);
            $extrasql .= ' AND id ' . $newextrasql;
            $params = array_merge($params, $extraparams);
        }

        if (isset($criteria['ignored_usernames'])) {
            $keepusernames = lib::split_list($criteria['ignored_usernames'], true);
            if (!empty($keepusernames)) {
                foreach ($keepusernames as &$name) {
                    $name = clean_param($name, PARAM_USERNAME);
                }
                [$newextrasql, $extraparams] = $DB->get_in_or_equal($keepusernames, SQL_PARAMS_NAMED, 'uname', false);
                $extrasql .= ' AND username ' . $newextrasql;
                $params = array_merge($params, $extraparams);
            }
        }

        if (isset($criteria['deleted'])) {
            $extrasql .= ' AND deleted = :deleted ';
            $params['deleted'] = $criteria['deleted'];
        }

        return [$extrasql, $params];
    }

    /**
     * Count the users that {@see get_user_chunk()} pages through. Ids 1 and 2 (guest and the
     * first admin) are never selected.
     *
     * @param  array $config An array of plugin configuration settings to apply.
     *
     * @return int The number of users that meet the criteria.
     */
    public static function get_user_count($config = []) {
        global $DB;

        $criteria = self::get_user_criteria($config);
        [$where, $whereparams] = self::get_user_where_sql($criteria);

        return $DB->count_records_select('user', 'id > 2 ' . $where, $whereparams);
    }

    /**
     * Return up to 10000 ids, in id order, of the users matching the config criteria.
     *
     * @param object $config Plugin configuration settings.
     * @param int $offset Offset for pagination.
     * @return int[] Array of user IDs.
     */
    public static function get_user_chunk($config = [], $offset = 0) {
        global $DB;

        $criteria = self::get_user_criteria($config);
        [$where, $whereparams] = self::get_user_where_sql($criteria);

        $uids = $DB->get_records_select('user', 'id > 2 ' . $where, $whereparams, 'id', 'id', $offset, 10000);
        return array_keys($uids);
    }

    /**
     * Build the course selection criteria from a cleaner's config.
     *
     * @param object $config Cleaner config: minimumage (days since the course start date), categories
     *                       (comma-separated ids), courses (shortnames to keep, one per line).
     * @return array Criteria for {@see get_courses()}.
     */
    protected static function get_courses_criteria($config) {
        $criteria = [];

        if (isset($config->minimumage)) {
            $criteria = [];
            $criteria['timestamp'] = time() - ($config->minimumage * 24 * 60 * 60);
        }

        if (isset($config->categories) && !empty($config->categories)) {
            $criteria['categories'] = $config->categories;
        }
        if (isset($config->courses) && !empty($config->courses)) {
            $criteria['courses'] = $config->courses;
        }

        return $criteria;
    }

    /**
     * Get the ids of the courses meeting the criteria provided; the site course is never included.
     *
     * @param  array $criteria Criteria from {@see get_courses_criteria()}.
     * @return array $result   Matching course ids, keyed by id.
     */
    protected static function get_courses($criteria = []) {
        global $DB;

        $extrasql = '';
        $params = [];

        // If no criteria are selected, clean nothing rather than everything.
        if (empty($criteria)) {
            return [];
        }

        if (isset($criteria['timestamp'])) {
            $extrasql .= ' AND startdate <= :startdate ';
            $params['startdate'] = $criteria['timestamp'];
        }

        if (isset($criteria['categories'])) {
            [$sql, $sqlparams] = $DB->get_in_or_equal(explode(",", $criteria['categories']), SQL_PARAMS_NAMED, 'crit_');
            $extrasql .= ' AND category ' . $sql;
            $params = array_merge($params, $sqlparams);
        }

        // The courses criterion is a keep list: its shortnames are excluded. A browser posts the textarea
        // with CRLF line endings, so every line ending counts.
        $keep = isset($criteria['courses']) ? lib::split_list($criteria['courses']) : [];
        if ($keep) {
            [$sql, $sqlparams] = $DB->get_in_or_equal($keep, SQL_PARAMS_NAMED, 'course_', false);
            $extrasql .= ' AND shortname ' . $sql;
            $params = array_merge($params, $sqlparams);
        }

        return $DB->get_records_select_menu('course', 'id > 1 ' . $extrasql, $params, '', 'id, id');
    }

    /**
     * Run one statement with bound parameters; nothing runs in a dry run.
     *
     * For SQL the code builds from values (a task class name, say): on MySQL and MariaDB a backslash
     * inside a quoted literal is an escape, so a class name such as \core\task\x written into the
     * statement would not reach the database as written.
     *
     * @param string $sql One statement with ? placeholders.
     * @param array $params Values for the placeholders, in order.
     * @return void
     */
    protected static function execute_bound(string $sql, array $params): void {
        global $DB;

        if (!empty(self::$options['verbose'])) {
            mtrace("Executing: {$sql}");
        }
        if (!empty(self::$options['dryrun'])) {
            return;
        }
        $DB->execute($sql, $params);
    }

    /**
     * Run semicolon-separated SQL statements in one transaction; nothing runs in a dry run.
     *
     * Each single-quoted literal becomes a bound parameter, see {@see split_sql()}. SQL built from
     * values goes through {@see execute_bound()} instead.
     *
     * The verbose output, which reaches clean.log, the config log and the task log, prints each statement with
     * its placeholders and never the parameters: SQL typed into a setting may carry a password in a literal.
     * Text that {@see split_sql()} copies as it is can carry one too, so the printed copy hides it, see
     * {@see loggable_statement()}.
     * The split runs in a dry run too, so a statement {@see split_sql()} refuses is refused there as well.
     *
     * @param  string $sql
     * @throws \moodle_exception error:sqlversioncomment from {@see split_sql()}.
     */
    protected static function execute_sql($sql) {
        global $DB;

        $dryrun = (bool)self::$options['dryrun'];
        $verbose = (bool)self::$options['verbose'];

        $statements = self::split_sql((string) $sql);
        if ($verbose) {
            foreach ($statements as [$statement]) {
                mtrace('Executing: ' . self::loggable_statement($statement));
            }
        }

        if ($dryrun) {
            return;
        }

        $transaction = $DB->start_delegated_transaction();
        foreach ($statements as [$statement, $params]) {
            $DB->execute($statement, $params);
        }
        $transaction->allow_commit();
    }

    /**
     * A statement from {@see split_sql()} as it may be printed or logged: the text that parser copies unbound
     * and that can hold a value is replaced with a marker.
     *
     * Single-quoted literals are already bound parameters in split_sql()'s output; one read here (a caller that passes
     * other text) becomes `'[hidden]'` all the same. What stays is a PostgreSQL dollar-quoted body (`$$ ... $$`,
     * `$tag$ ... $tag$`, a string whatever it holds), which becomes `$tag$[hidden]$tag$`, and on MySQL and MariaDB a
     * double-quoted string, which becomes `"[hidden]"`; an unclosed
     * one runs to the end, as split_sql() copies it. Names (double-quoted on PostgreSQL, backtick-quoted on MySQL)
     * are copied whole, so a quote or a dollar inside one never opens a string. The statement is read once, by
     * {@see sql_tokens()}, the reader split_sql() uses, with no regular expression that could fail on a long value.
     *
     * Fails closed: the whole statement is [hidden] when its reading may not be the database's, that is when it
     * holds a name, literal or block comment left open, a backtick-quoted name off MySQL, any comment (split_sql()
     * drops every comment, so one here was not one when the SQL was split), or when the reading throws. Only the
     * logged copy changes; the statement that runs is the one split_sql() returned.
     *
     * @param string $statement One statement from {@see split_sql()}.
     * @param string|null $dbfamily The database family; the site's when null.
     * @return string The statement with those bodies replaced by [hidden], or [hidden] alone.
     */
    public static function loggable_statement(string $statement, ?string $dbfamily = null): string {
        global $DB;

        $dbfamily ??= $DB->get_dbfamily();
        $mysql = $dbfamily === 'mysql';
        $copy = '';
        try {
            foreach (self::sql_tokens($statement, $dbfamily) as [$kind, $start, $end, $closed, $value]) {
                $text = substr($statement, $start, $end - $start);
                if ($kind === self::SQL_DOLLAR) {
                    $copy .= '$' . $value . '$' . self::LOG_HIDDEN . '$' . $value . '$';
                } else if ($kind === self::SQL_LITERAL && $closed) {
                    $copy .= "'" . self::LOG_HIDDEN . "'";
                } else if ($kind === self::SQL_QUOTED && $mysql && $text[0] === '"') {
                    $copy .= '"' . self::LOG_HIDDEN . '"';
                } else if (
                    !$closed || $kind === self::SQL_LINE_COMMENT || $kind === self::SQL_BLOCK_COMMENT
                    || ($kind === self::SQL_QUOTED && !$mysql && $text[0] === "\x60")
                ) {
                    return self::LOG_HIDDEN;
                } else {
                    $copy .= $text;
                }
            }
        } catch (\Throwable $e) {
            return self::LOG_HIDDEN;
        }
        return $copy;
    }

    /**
     * May the custom SQL cleaners run their SQL? Prints why not when they may not.
     *
     * The SQL is typed into a setting any holder of moodle/site:config can edit, and the post-wash task runs it
     * from cron or from "Run now", so a second flag that only config.php can set is required on top of the
     * wash flag, see {@see lib::is_custom_sql_allowed()}.
     *
     * @return bool
     */
    protected static function custom_sql_allowed(): bool {
        if (lib::is_custom_sql_allowed()) {
            return true;
        }
        mtrace(get_string(
            self::is_dryrun() ? 'customsqlwouldrefuse' : 'customsqlrefused',
            'local_datacleaner',
            lib::CUSTOM_SQL_FLAG_KEY
        ));
        return false;
    }

    /**
     * Does a wash keep the values saved for environments other than this site's?
     *
     * The one reader of the keepotherenvironments setting of the environment matrix and of the --reset option,
     * for every cleaner that keeps values per environment. An absent setting keeps nothing.
     *
     * @return bool
     */
    public static function keeps_other_environments(): bool {
        return empty(self::$options['reset']) && (bool) get_config('cleaner_environment_matrix', 'keepotherenvironments');
    }

    /**
     * Split SQL into statements on the semicolons outside quoted text and comments, and turn each
     * single-quoted literal into a ? placeholder with its value as a parameter.
     *
     * What the parser knows, so that a semicolon or quote inside it never splits or ends a statement early:
     * - `--` line comments and block comments (and `#` comments on MySQL and MariaDB), which are
     *   dropped, so a `?` or `:name` in a comment cannot reach the placeholder count of the database layer.
     *   On MySQL and MariaDB `--` opens a comment only before white space, a control character or the end
     *   (`1--1` is arithmetic there); on PostgreSQL block comments nest, so a comment ends only where the
     *   database ends it and no statement written inside one runs;
     * - single-quoted literals, with a doubled quote (`'it''s'` is the value it's) and a backslash escape
     *   (`'it\'s'`) on MySQL and MariaDB, and in PostgreSQL's `E'...'` literals;
     * - double-quoted and backtick-quoted names, copied as they are (a backslash escapes only inside a MySQL
     *   double-quoted string; a backtick name takes no escape);
     * - on PostgreSQL, dollar-quoted text (`$$ ... $$` and `$tag$ ... $tag$`), copied as it is.
     * A `?` or `:name` left inside a copied name or a dollar-quoted body is still seen by core, which refuses
     * the statement when the placeholder count does not match. Empty statements are dropped. MySQL's executable
     * comments (`/*! ... *\/`, `/*M! ... *\/`) run their body, so the SQL that holds one is refused.
     *
     * @param string $sql The SQL typed into a cleaner's setting.
     * @param string|null $dbfamily The database family ('mysql', 'postgres', ...); the site's when null.
     * @return array List of [statement, parameters].
     * @throws \moodle_exception error:sqlversioncomment for a MySQL executable comment on MySQL and MariaDB.
     */
    public static function split_sql(string $sql, ?string $dbfamily = null): array {
        global $DB;

        $dbfamily ??= $DB->get_dbfamily();
        $statements = [];
        $current = '';
        $params = [];

        foreach (self::sql_tokens($sql, $dbfamily) as [$kind, $start, $end, , $value]) {
            if ($kind === self::SQL_END) {
                if (trim($current) !== '') {
                    $statements[] = [trim($current), $params];
                }
                $current = '';
                $params = [];
            } else if ($kind === self::SQL_LITERAL) {
                $current .= '?';
                $params[] = $value;
            } else if ($kind === self::SQL_BLOCK_COMMENT && $dbfamily === 'mysql' && str_ends_with($current, '-')) {
                // On MySQL and MariaDB `--` opens a comment only before white space: the space that replaces a
                // dropped comment would turn `1--/**/ x` into a comment, so after a dash the comment stays as written.
                $current .= substr($sql, $start, $end - $start);
            } else if ($kind === self::SQL_BLOCK_COMMENT) {
                // A block comment is dropped and leaves a space, so the words around it do not join.
                $current .= ' ';
            } else if ($kind !== self::SQL_LINE_COMMENT) {
                // A line comment is dropped; the line end after it stays, as code.
                $current .= substr($sql, $start, $end - $start);
            }
        }
        if (trim($current) !== '') {
            $statements[] = [trim($current), $params];
        }

        return $statements;
    }

    /** @var string What the log prints instead of text it hides, see {@see loggable_statement()}. */
    const LOG_HIDDEN = '[hidden]';

    /** @var string Token of {@see sql_tokens()}: code outside every quote and comment. */
    private const SQL_CODE = 'code';

    /** @var string Token of {@see sql_tokens()}: a `--` (or MySQL `#`) comment, up to the line end it leaves. */
    private const SQL_LINE_COMMENT = 'linecomment';

    /** @var string Token of {@see sql_tokens()}: a block comment. */
    private const SQL_BLOCK_COMMENT = 'blockcomment';

    /** @var string Token of {@see sql_tokens()}: a single-quoted literal, with the E of a PostgreSQL E'...'. */
    private const SQL_LITERAL = 'literal';

    /** @var string Token of {@see sql_tokens()}: a double-quoted or backtick-quoted text. */
    private const SQL_QUOTED = 'quoted';

    /** @var string Token of {@see sql_tokens()}: a PostgreSQL dollar-quoted text, its quotes included. */
    private const SQL_DOLLAR = 'dollar';

    /** @var string Token of {@see sql_tokens()}: the semicolon that ends a statement. */
    private const SQL_END = 'end';

    /**
     * Read SQL once, left to right, into tokens: the one lexer of {@see split_sql()} and {@see loggable_statement()},
     * so the statement that runs and its logged copy are read by the same rules.
     *
     * Each token is [kind, start, end, closed, value]: one of the SQL_* kinds, its byte offsets in $sql (end
     * exclusive), whether it ends before the input does, and for a literal the value it holds or for a dollar
     * quote its tag (`q` for `$q$`, empty for `$$`). The tokens cover the input in order, with no gap and no
     * overlap. Every character is visited a bounded number of times and no regular expression runs, so the time is
     * linear in the length and nothing can fail on a long input. The rules are those {@see split_sql()} lists.
     *
     * Context the rules read (what the statement holds before a `$` or an E) is what split_sql() builds: a block
     * comment counts as a space, a literal as its `?`, a line comment as nothing, and a statement starts empty.
     *
     * @param string $sql The SQL.
     * @param string $dbfamily The database family ('mysql', 'postgres', ...).
     * @return \Generator Of [string kind, int start, int end, bool closed, string value].
     * @throws \moodle_exception error:sqlversioncomment for a MySQL executable comment on MySQL and MariaDB.
     */
    private static function sql_tokens(string $sql, string $dbfamily): \Generator {
        $mysql = $dbfamily === 'mysql';
        $postgres = $dbfamily === 'postgres';
        $length = strlen($sql);
        // The start of the code not yielded yet, and the character the statement holds before it ('' at its start).
        $code = 0;
        $last = '';

        for ($i = 0; $i < $length; $i++) {
            // Code runs on to the next character that can open a token.
            $i += strcspn($sql, "-#/'\"\x60\$;", $i);
            if ($i >= $length) {
                break;
            }
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';
            $token = null;

            // A line comment runs to the end of the line, which stays.
            $dashes = $char === '-' && $next === '-'
                && (!$mysql || $i + 2 >= $length || $sql[$i + 2] === ' ' || ctype_cntrl($sql[$i + 2]));
            if ($dashes || ($mysql && $char === '#')) {
                $end = strpos($sql, "\n", $i);
                $token = [self::SQL_LINE_COMMENT, $i, $end === false ? $length : $end, true, ''];
            }

            if ($char === '/' && $next === '*') {
                // MySQL and MariaDB run the body of an executable comment, which dropping it would hide.
                $executable = substr($sql, $i + 2, 1) === '!' || substr($sql, $i + 2, 2) === 'M!';
                if ($mysql && $executable) {
                    throw new \moodle_exception('error:sqlversioncomment', 'local_datacleaner');
                }
                $close = self::block_comment_end($sql, $i, $postgres);
                $token = [self::SQL_BLOCK_COMMENT, $i, $close === null ? $length : $close + 1, $close !== null, ''];
            }

            if ($char === "'") {
                // PostgreSQL's E'...' takes backslash escapes; the E goes with the literal.
                $escaped = $mysql;
                $start = $i;
                if ($postgres && self::opens_escape_string($sql, $i, $code, $last)) {
                    $escaped = true;
                    $start = $i - 1;
                }
                $value = '';
                $closed = false;
                for ($i++; $i < $length; $i++) {
                    if ($escaped && $sql[$i] === '\\' && $i + 1 < $length) {
                        $i++;
                        $value .= $mysql ? self::unescape_mysql($sql[$i]) : self::unescape_postgres($sql, $i);
                        continue;
                    }
                    if ($sql[$i] === "'") {
                        if ($i + 1 < $length && $sql[$i + 1] === "'") {
                            $value .= "'";
                            $i++;
                            continue;
                        }
                        $closed = true;
                        break;
                    }
                    $value .= $sql[$i];
                }
                $token = [self::SQL_LITERAL, $start, $closed ? $i + 1 : $length, $closed, $value];
            }

            if ($char === '"' || $char === "\x60") {
                $start = $i;
                $closed = false;
                for ($i++; $i < $length; $i++) {
                    if ($mysql && $char === '"' && $sql[$i] === '\\' && $i + 1 < $length) {
                        $i++;
                        continue;
                    }
                    if ($sql[$i] === $char) {
                        if ($i + 1 < $length && $sql[$i + 1] === $char) {
                            $i++;
                            continue;
                        }
                        $closed = true;
                        break;
                    }
                }
                $token = [self::SQL_QUOTED, $start, $closed ? $i + 1 : $length, $closed, ''];
            }

            // A dollar quote opens only where an identifier does not run on ($1 and a$b$c are not one).
            $tag = null;
            if ($postgres && $char === '$' && !self::runs_on_name($i > $code ? $sql[$i - 1] : $last)) {
                $tag = self::dollar_tag($sql, $i);
            }
            if ($tag !== null) {
                $quote = '$' . $tag . '$';
                $close = strpos($sql, $quote, $i + strlen($quote));
                $end = $close === false ? $length : $close + strlen($quote);
                $token = [self::SQL_DOLLAR, $i, $end, $close !== false, $tag];
            }

            if ($char === ';') {
                $token = [self::SQL_END, $i, $i + 1, true, ''];
            }

            if ($token === null) {
                // A character that opens nothing here (a lone dash, slash or dollar) is code.
                continue;
            }
            [$kind, $start, $end] = $token;
            if ($start > $code) {
                yield [self::SQL_CODE, $code, $start, true, ''];
            }
            yield $token;
            // What split_sql() appends for the token; a line comment appends nothing, and the line end after it is code.
            if ($kind === self::SQL_BLOCK_COMMENT) {
                $last = ' ';
            } else if ($kind === self::SQL_LITERAL) {
                $last = '?';
            } else if ($kind === self::SQL_END) {
                $last = '';
            } else if ($kind !== self::SQL_LINE_COMMENT) {
                $last = $sql[$end - 1];
            }
            $code = $end;
            $i = $end - 1;
        }
        if ($length > $code) {
            yield [self::SQL_CODE, $code, $length, true, ''];
        }
    }

    /**
     * Does the character run on an identifier, so that a `$` after it opens no dollar quote (or an E before a quote
     * is no escape-string prefix)?
     *
     * The bytes \x80-\xff count: PostgreSQL identifiers may hold them, so `\xc3\xa9$a$` is one name.
     *
     * @param string $char One character, or '' at the start of a statement.
     * @return bool
     */
    private static function runs_on_name(string $char): bool {
        if ($char === '') {
            return false;
        }
        return strpos(self::DOLLAR_QUOTE_PREVIOUS, $char) !== false || ord($char) >= 0x80;
    }

    /**
     * Does the single quote at $quote open a PostgreSQL E'...' literal: an E or e right before it, in the code not
     * yielded yet, that does not end a name?
     *
     * @param string $sql The SQL.
     * @param int $quote The position of the quote.
     * @param int $code The start of the code not yielded yet, see {@see sql_tokens()}.
     * @param string $last The character the statement holds before that code.
     * @return bool
     */
    private static function opens_escape_string(string $sql, int $quote, int $code, string $last): bool {
        if ($quote - 1 < $code || ($sql[$quote - 1] !== 'E' && $sql[$quote - 1] !== 'e')) {
            return false;
        }
        return !self::runs_on_name($quote - 2 >= $code ? $sql[$quote - 2] : $last);
    }

    /**
     * The tag of the dollar quote that opens at $i (`q` for `$q$`, empty for `$$`), or null when none opens there.
     *
     * A tag starts with a letter, an underscore or a byte \x80-\xff, and goes on with those and digits.
     *
     * @param string $sql The SQL.
     * @param int $i The position of the `$`.
     * @return string|null
     */
    private static function dollar_tag(string $sql, int $i): ?string {
        $length = strlen($sql);
        $j = $i + 1;
        while ($j < $length && $sql[$j] !== '$') {
            $byte = $sql[$j];
            $letter = $byte === '_' || ord($byte) >= 0x80 || ctype_alpha($byte);
            if (!$letter && ($j === $i + 1 || !ctype_digit($byte))) {
                return null;
            }
            $j++;
        }
        return $j < $length ? substr($sql, $i + 1, $j - $i - 1) : null;
    }

    /**
     * The position of the last character of the block comment that opens at $start.
     *
     * PostgreSQL nests block comments: `/* a /* b *\/ c *\/` is one comment there, and reading it as ending at the
     * first closer would run `c` as a statement. MySQL and MariaDB do not nest.
     *
     * @param string $sql The SQL.
     * @param int $start The position of the slash that opens the comment.
     * @param bool $nested Whether comments nest (PostgreSQL).
     * @return int|null The position of the closing slash, or null when the comment is left open (it runs to the end).
     */
    private static function block_comment_end(string $sql, int $start, bool $nested): ?int {
        $length = strlen($sql);
        $depth = 0;
        for ($i = $start; $i + 1 < $length; $i++) {
            if ($sql[$i] === '/' && $sql[$i + 1] === '*') {
                if ($depth === 0 || $nested) {
                    $depth++;
                }
                $i++;
                continue;
            }
            if ($sql[$i] === '*' && $sql[$i + 1] === '/') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * What a backslash escape inside a PostgreSQL E'...' literal stands for, moving $i to its last character.
     *
     * @param string $sql The SQL.
     * @param int $i The position of the character after the backslash; moved to the last character of the escape.
     * @return string The bytes the escape stands for: \b \f \n \r \t, an octal or \x hexadecimal byte, a \u or \U
     *                code point in UTF-8, and any other character as itself (\' and \\ among them).
     */
    private static function unescape_postgres(string $sql, int &$i): string {
        $simple = ['b' => "\x08", 'f' => "\f", 'n' => "\n", 'r' => "\r", 't' => "\t"];
        if (isset($simple[$sql[$i]])) {
            return $simple[$sql[$i]];
        }
        if (preg_match('/\G[0-7]{1,3}/', $sql, $match, 0, $i)) {
            $i += strlen($match[0]) - 1;
            return chr(octdec($match[0]) & 0xff);
        }
        if (preg_match('/\Gx([0-9A-Fa-f]{1,2})/', $sql, $match, 0, $i)) {
            $i += strlen($match[0]) - 1;
            return chr(hexdec($match[1]));
        }
        if (preg_match('/\G(?:u([0-9A-Fa-f]{4})|U([0-9A-Fa-f]{8}))/', $sql, $match, 0, $i)) {
            $i += strlen($match[0]) - 1;
            return (string) mb_chr(hexdec($match[1] !== '' ? $match[1] : $match[2]), 'UTF-8');
        }
        return $sql[$i];
    }

    /**
     * The character a MySQL backslash escape inside a single-quoted literal stands for.
     *
     * @param string $char The character after the backslash.
     * @return string What the literal holds; `\%` and `\_` keep their backslash, as MySQL does.
     */
    private static function unescape_mysql(string $char): string {
        return match ($char) {
            'n' => "\n",
            't' => "\t",
            'r' => "\r",
            '0' => "\0",
            '%', '_' => '\\' . $char,
            default => $char,
        };
    }

    /**
     * Get the settings section url.
     * @param string $sectionname The settings section name.
     * @return \moodle_url
     */
    public static function get_settings_section_url($sectionname) {
        return new \moodle_url('/admin/settings.php', ['section' => $sectionname]);
    }

    /**
     * Log where, when and by whom this wash runs, and store it in the lastwash setting of local_datacleaner.
     *
     * {@see run_wash()} calls it once it holds the wash lock, so a run refused for any reason leaves the log and
     * lastwash of the wash that runs alone. A dry run and a refused run print the same lines and write nothing.
     */
    public static function debug_info() {
        global $CFG, $USER;

        $context = "Time: " . \userdate(time()) . "\n";
        $context .= "TZ:   " . $CFG->timezone . "\n";
        $context .= "Host: " . gethostname() . "\n";
        $context .= "Moodle User: " . ($USER->username ?? 'none') . "\n";
        $context .= "\$CFG->dbhost: " . $CFG->dbhost . "\n";
        $context .= "\$CFG->dbuser: " . $CFG->dbuser . "\n";
        $context .= "\$CFG->dataroot: " . $CFG->dataroot . "\n";
        $context .= "\$CFG->wwwroot: " . lib::redact_url($CFG->wwwroot) . "\n";
        $context .= "Production URL: " . lib::redact_url(lib::get_original_wwwroot() ?? 'none') .
            (lib::is_original_wwwroot_pinned() ? " (config.php)" : '') . "\n";

        if (self::is_dryrun() || self::$refused) {
            debugging($context, DEBUG_DEVELOPER);
            return;
        }

        // Separate each run in the log file.
        self::append_to_log_file(str_repeat('=', 80) . "\n");

        self::log($context);

        set_config('lastwash', $context, 'local_datacleaner');
    }

    /**
     * Create $CFG->dataroot/datacleaner, the directory of clean.log, when it is missing.
     */
    protected static function make_log_directory(): void {
        global $CFG;
        $directory = "{$CFG->dataroot}/datacleaner";
        if (!file_exists($directory)) {
            mkdir($directory, $CFG->directorypermissions, true);
        }
    }

    /**
     * Append text to $CFG->dataroot/datacleaner/clean.log, creating it with the site's file permissions.
     *
     * file_put_contents() creates a file with the process umask, which may let every local user read a log that
     * names hosts, database users and the statements a wash ran: the file is created under a restrictive umask
     * and its mode is brought down to $CFG->filepermissions & 0660 whenever it has any other bit.
     *
     * @param string $text The text to append.
     */
    protected static function append_to_log_file(string $text): void {
        global $CFG;
        self::make_log_directory();
        $file = "{$CFG->dataroot}/datacleaner/clean.log";
        $created = !file_exists($file);
        // A restrictive umask while the file may be created: no moment exists at which another local user can
        // read it.
        $umask = umask(0077);
        try {
            file_put_contents($file, $text, FILE_APPEND);
        } finally {
            umask($umask);
        }
        // The log names the database host and user and the SQL run: no world bit, whatever the site grants its
        // other files (core's default filepermissions is 0666). A log that already existed keeps the mode it
        // was created with, so one that has a bit outside the wanted mode is corrected too.
        $wanted = $CFG->filepermissions & 0660;
        if ($created || (fileperms($file) & 0777 & ~$wanted) !== 0) {
            // Silenced: on a log another user owns chmod() cannot succeed, and its warning would repeat on every append.
            @chmod($file, $wanted);
        }
    }

    /**
     * Log a message as developer debugging, to $CFG->dataroot/datacleaner/clean.log with a timestamp
     * on every line, and to the config changes log (first 100 characters).
     *
     * A dry run and a run refused by the safety rule only raise the debugging message: they write no file and
     * no config log row.
     *
     * @param string $string
     */
    public static function log($string) {
        debugging($string, DEBUG_DEVELOPER);

        if (self::is_dryrun() || self::$refused) {
            return;
        }

        $time = microtime(true);
        $when = userdate($time, '%H:%M:%S' . substr(round($time - (int)$time, 3), 1));

        // Prefix every non-empty line with the timestamp.
        $stamped = preg_replace('/^(?=.)/m', $when . ' ', $string);

        self::append_to_log_file($stamped);

        // The config changes report shows it on the washed site itself.
        add_to_config_log($when, '', substr($string, 0, 100), 'local_datacleaner');
    }

    /**
     * Run a data wash for the given plugins, in the order given.
     *
     * Every door (cli/clean.php, the environment matrix CLI, the post-wash task) comes through here, so the
     * safety rule is applied here as well as by the door: an unsafe site throws before anything is written,
     * and a dry run on an unsafe site only lists the cleaners. A real wash holds a core lock for its whole
     * length, so a CLI wash and the post-wash task on another node never overlap.
     *
     * Cleaners below {@see POSTWASH_SORTORDER} form the pre-wash, the others the post-wash. The cascade
     * delete foreign keys are added once, before the first cleaner that needs them; on a database other than
     * PostgreSQL the references are recorded instead, and swept after each such cleaner.
     *
     * A real wash ends with a purge of every cache, also when a cleaner throws: several cleaners, and the custom SQL
     * above all, change rows core has cached (settings, courses, users) without telling core.
     *
     * @param array $plugins The plugins to run.
     * @param mixed $options The options to pass to the plugins; this method also reads 'filter' (run only
     *                       the cleaner of that name), 'run-pre-wash', 'run-post-wash', 'dryrun' and 'force'
     *                       (skip the check of the stored production URL, {@see lib::get_unsafe_reasons()}).
     * @return void
     * @throws \moodle_exception error:unsafetowash on an unsafe site, error:washrunning while another wash runs.
     */
    public static function run_wash(array $plugins, mixed $options) {
        // Every option a cleaner reads gets a value, so one left by an earlier call in this process
        // (the options are static) cannot carry over.
        $options = (array) $options + ['dryrun' => false, 'verbose' => false, 'reset' => false, 'force' => false];
        self::set_options($options);
        $dryrun = !empty($options['dryrun']);

        // The discovery of the cascade deletes keeps its state in statics: a wash starts without the last one's.
        schema_add_cascade_delete::reset();

        $reasons = lib::get_unsafe_reasons(!empty($options['force']));
        self::set_refused(!empty($reasons));
        if ($reasons && !$dryrun) {
            throw new \moodle_exception('error:unsafetowash', 'local_datacleaner', '', null, implode("\n", $reasons));
        }

        // A dry run writes nothing, so it needs no lock and cannot hold one up.
        $lock = null;
        if (!$dryrun) {
            $factory = \core\lock\lock_config::get_lock_factory('local_datacleaner');
            $lock = $factory->get_lock(self::WASH_LOCK, 0, self::WASH_LOCK_LIFETIME);
            if (!$lock) {
                throw new \moodle_exception('error:washrunning', 'local_datacleaner');
            }
        }

        try {
            // Only now, under the lock: a run refused above (unsafe, or another wash running) must not write the
            // separator, the context or lastwash into the log of the wash that holds the lock.
            if (!$dryrun) {
                self::debug_info();
            }
            if (!empty($options['force'])) {
                self::log("--force: the check of the production URL saved in the database was skipped.\n");
            }
            if (!empty($options['filter'])) {
                self::log("Filtering to ONLY run: {$options['filter']}\n");
            }
            try {
                self::run_cleaners($plugins, $options, !empty($reasons));
            } finally {
                if (!$dryrun) {
                    purge_all_caches();
                }
            }
        } finally {
            if ($lock) {
                $lock->release();
            }
            schema_add_cascade_delete::reset();
        }

        // After a post-wash, enable the postwash scheduled task so it repeats at its scheduled time.
        if (!$dryrun && !empty($options['run-post-wash']) && get_config('local_datacleaner', 'enable_postwash')) {
            $scheduledtask = \core\task\manager::get_scheduled_task('local_datacleaner\task\postwash');
            $scheduledtask->enable();
        }
    }

    /**
     * Run each selected cleaner, or only name it when $listonly is set.
     *
     * @param array $plugins The plugins to run.
     * @param array $options The wash options, see {@see run_wash()}.
     * @param bool $listonly Print the cleaners that would run without running any (a dry run on an unsafe site).
     */
    private static function run_cleaners(array $plugins, array $options, bool $listonly): void {
        $filter = $options['filter'] ?? false;
        $cascade = null;

        foreach ($plugins as $plugin) {
            $classname = 'cleaner_' . $plugin->name . '\clean';

            if ($filter && $plugin->name != $filter) {
                continue;
            }

            if (!empty($options['run-pre-wash']) && $plugin->sortorder >= self::POSTWASH_SORTORDER) {
                self::log("NOTICE: Pre washing only. Skipping {$plugin->name} ({$plugin->sortorder}) cleaner.\n");
                continue;
            }

            if (!empty($options['run-post-wash']) && $plugin->sortorder < self::POSTWASH_SORTORDER) {
                self::log("NOTICE: Post washing only. Skipping {$plugin->name} ({$plugin->sortorder}) cleaner.\n");
                continue;
            }

            if (!class_exists($classname)) {
                self::log("ERROR: Unable to locate local/datacleaner/cleaner/{$plugin->name}/classes/clean.php class. Skipping.\n");
                continue;
            }

            if ($listonly) {
                mtrace("  [{$plugin->sortorder}] {$plugin->name}: would run once the safety checks pass.");
                continue;
            }

            $class = new $classname($options);
            $task = defined("$classname::TASK") ? $classname::TASK : $plugin->name;
            $header = str_repeat('-', 60);
            mtrace("\n{$header}");
            mtrace("  [{$plugin->sortorder}] {$task}");
            mtrace($header);

            if (is_null($cascade) && $class->needs_cascade_delete()) {
                $cascade = new \local_datacleaner\schema_add_cascade_delete($options);

                // On PostgreSQL a shutdown function drops the foreign keys again, see
                // schema_add_cascade_delete::revert(); elsewhere the references are only recorded.
                $cascade->execute('user');
                $cascade->execute('course');
            }

            $class->execute();

            // Without foreign keys the rows that depended on the deleted users and courses go now, before the
            // next cleaner reads them; on PostgreSQL nothing is recorded and this does nothing.
            if ($class->needs_cascade_delete()) {
                schema_add_cascade_delete::sweep();
            }
        }
    }
}
