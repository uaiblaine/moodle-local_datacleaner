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

        $perc = $itemno * 100 / $total;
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
                echo "Execution took ", gmdate("H:i:s", static::$exectime), PHP_EOL;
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

        $keepusernames = isset($config->keepusernames) ? trim($config->keepusernames) : "";
        if (!empty($keepusernames)) {
            $criteria['ignored_usernames'] = $keepusernames;
        }

        return $criteria;
    }

    /**
     * Build the SQL conditions on {user} for the criteria provided.
     *
     * @param  array $criteria Keys timestamp (lastaccess before), ignored_uids, ignored_usernames
     *                         (comma-separated) and deleted; each one is optional.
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
            $keepusernames = explode(',', $criteria['ignored_usernames']);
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
     * Delete a list of records in chunks.
     *
     * @param string $table The table from which to delete records
     * @param string $field The field against which to compare values
     * @param array $ids An array of IDs to match
     */
    public static function delete_records_list_chunked($table, $field, $ids) {
        global $DB;

        $chunks = array_chunk($ids, 65000);
        foreach ($chunks as &$chunk) {
            [$sql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_list($table, $field, $params);
        }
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

        // The courses criterion is a keep list: its shortnames are excluded.
        if (isset($criteria['courses'])) {
            [$sql, $sqlparams] = $DB->get_in_or_equal(explode("\n", $criteria['courses']), SQL_PARAMS_NAMED, 'course_', false);
            $extrasql .= ' AND shortname ' . $sql;
            $params = array_merge($params, $sqlparams);
        }

        return $DB->get_records_select_menu('course', 'id > 1 ' . $extrasql, $params, '', 'id, id');
    }

    /**
     * Run semicolon-separated SQL statements in one transaction; nothing runs in a dry run.
     *
     * Each single-quoted literal is turned into a bound parameter, so a literal that contains a
     * semicolon or an escaped quote ('') is not supported.
     *
     * @param  string $sql
     */
    protected static function execute_sql($sql) {
        global $DB;

        $dryrun = (bool)self::$options['dryrun'];
        $verbose = (bool)self::$options['verbose'];

        if ($verbose) {
            mtrace("Executing: {$sql}");
        }

        if ($dryrun) {
            return;
        }

        $transaction = $DB->start_delegated_transaction();
        foreach (array_map('trim', explode(";", $sql)) as $sql1) {
            if (!empty($sql1)) {
                $params = [];
                preg_match_all("('(.+?)')", $sql1, $params);
                $sql1 = preg_replace("('(.+?)')", '?', $sql1);
                $DB->execute($sql1, $params[1]);
            }
        }
        $transaction->allow_commit();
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
     */
    public static function debug_info() {
        global $CFG, $USER;

        // Separate each run in the log file.
        if (!file_exists("{$CFG->dataroot}/datacleaner")) {
            mkdir("{$CFG->dataroot}/datacleaner");
        }
        file_put_contents("{$CFG->dataroot}/datacleaner/clean.log", str_repeat('=', 80) . "\n", FILE_APPEND);

        $context = "Time: " . \userdate(time()) . "\n";
        $context .= "TZ:   " . $CFG->timezone . "\n";
        $context .= "Host: " . gethostname() . "\n";
        $context .= "Moodle User: " . ($USER->username ?? 'none') . "\n";
        $context .= "\$CFG->dbhost: " . $CFG->dbhost . "\n";
        $context .= "\$CFG->dbuser: " . $CFG->dbuser . "\n";
        $context .= "\$CFG->dataroot: " . $CFG->dataroot . "\n";
        $context .= "\$CFG->wwwroot: " . $CFG->wwwroot . "\n";
        $context .= "\$CFG->original_wwwroot: " . $CFG->original_wwwroot . " (" . base64_decode($CFG->original_wwwroot) . ")\n";

        self::log($context);

        set_config('lastwash', $context, 'local_datacleaner');
    }

    /**
     * Log a message as developer debugging, to $CFG->dataroot/datacleaner/clean.log with a timestamp
     * on every line, and to the config changes log (first 100 characters).
     *
     * @param string $string
     */
    public static function log($string) {
        global $CFG;

        debugging($string, DEBUG_DEVELOPER);

        $time = microtime(true);
        $when = userdate($time, '%H:%M:%S' . substr(round($time - (int)$time, 3), 1));

        // Prefix every non-empty line with the timestamp.
        $stamped = preg_replace('/^(?=.)/m', $when . ' ', $string);

        if (!file_exists("{$CFG->dataroot}/datacleaner")) {
            mkdir("{$CFG->dataroot}/datacleaner");
        }

        file_put_contents("{$CFG->dataroot}/datacleaner/clean.log", $stamped, FILE_APPEND);

        // The config changes report shows it on the washed site itself.
        add_to_config_log($when, '', substr($string, 0, 100), 'local_datacleaner');
    }

    /**
     * Run a data wash for the given plugins, in the order given.
     *
     * Cleaners with a sortorder below 200 form the pre-wash, the others the post-wash. The cascade
     * delete foreign keys are added once, before the first cleaner that needs them.
     *
     * @param array $plugins The plugins to run.
     * @param mixed $options The options to pass to the plugins; this method also reads 'filter' (run only
     *                       the cleaner of that name), 'run-pre-wash' and 'run-post-wash'.
     * @return void
     */
    public static function run_wash(array $plugins, mixed $options) {
        $filter = $options['filter'] ?? false;
        $cascade = null;

        foreach ($plugins as $plugin) {
            $classname = 'cleaner_' . $plugin->name . '\clean';

            if ($filter && $plugin->name != $filter) {
                continue;
            }

            if (!empty($options['run-pre-wash']) && $plugin->sortorder >= 200) {
                self::log("NOTICE: Pre washing only. Skipping {$plugin->name} ({$plugin->sortorder}) cleaner.\n");
                continue;
            }

            if (!empty($options['run-post-wash']) && $plugin->sortorder < 200) {
                self::log("NOTICE: Post washing only. Skipping {$plugin->name} ({$plugin->sortorder}) cleaner.\n");
                continue;
            }

            if (!class_exists($classname)) {
                self::log("ERROR: Unable to locate local/datacleaner/cleaner/{$plugin->name}/classes/clean.php class. Skipping.\n");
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

                // A shutdown function drops them again, see schema_add_cascade_delete::revert().
                $cascade->execute('user');
                $cascade->execute('course');
            }

            $class->execute();
        }

        // After a post-wash, enable the postwash scheduled task so it repeats at its scheduled time.
        if (!empty($options['run-post-wash']) && get_config('local_datacleaner', 'enable_postwash')) {
            $scheduledtask = \core\task\manager::get_scheduled_task('local_datacleaner\task\postwash');
            $scheduledtask->enable();
        }
    }
}
