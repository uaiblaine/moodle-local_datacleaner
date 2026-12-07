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

namespace cleaner_cron;

/**
 * Main executor class.
 *
 * @package    cleaner_cron
 * @copyright  2026 Catalyst IT
 * @author     Jason den Dulk <jasondendulk@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /** @var string Do nothing with the selected tasks. */
    const TASKACTION_NONE = 'none';

    /** @var string Run the selected tasks immediately. */
    const TASKACTION_IMMEDIATE = 'immediate';

    /** @var string Run the selected tasks on the next cron. */
    const TASKACTION_NEXTCRON = 'nextcron';

    /**
     * Execute the cleaning process.
     *
     * Removes every trace of running and queued tasks carried over from the
     * source environment. It does not use {@see \core\task\manager::cleanup_metadata()}:
     * that method skips tasks started within the last hour and tasks whose lock it
     * cannot acquire, so on a freshly cloned database it leaves the running-task
     * state behind.
     */
    public static function execute() {
        $config = get_config('cleaner_cron');
        $dryrun = (bool) self::$options['dryrun'];
        $verbose = (bool) self::$options['verbose'];

        self::clean_metadata($config);

        // Recompute next run times so the scheduled tasks we just cleared resume
        // on their normal schedule, instead of all firing at once from the stale
        // (past) nextruntime values inherited from the source database.
        if (!empty($config->rescheduletasks)) {
            if ($verbose) {
                mtrace("Rescheduling tasks");
            }

            if (!$dryrun) {
                foreach (\core\task\manager::get_all_scheduled_tasks() as $task) {
                    self::set_scheduled_task_nextruntime($task, $task->get_next_scheduled_time());
                }
            }
        }

        self::run_tasks($config);
    }

    /**
     * Clear running-task state: scheduled task run metadata and fail delays, the ad-hoc queue and the cron lock rows.
     *
     * When the wash runs inside a scheduled task (the post-wash task passes its class name as the
     * 'runningtask' option), that task's own task_scheduled row and its cron lock row are kept: deleting the
     * lock of the running task would let a cron on another node start it again while it runs.
     *
     * @param object $config Plugin config; nothing happens unless deletemetadata is set.
     */
    public static function clean_metadata(object $config) {
        global $DB;

        if (empty($config->deletemetadata)) {
            return;
        }

        self::debug('Removing all traces of running and queued tasks.');

        // The running task's class name is bound, never written into the SQL: MySQL and MariaDB
        // read the backslashes of a class name inside a quoted literal as escapes.
        $running = self::$options['runningtask'] ?? '';
        if (!is_string($running)) {
            $running = '';
        }
        $keeptask = $running === '' ? '' : ' WHERE classname <> ?';
        $taskparams = $running === '' ? [] : [$running];

        // Unlike the core cleanup method, there is no one-hour guard and no task lock here: see execute().
        self::execute_bound("
            UPDATE {task_scheduled}
               SET timestarted = NULL,
                   hostname = NULL,
                   pid = NULL,
                   faildelay = 0{$keeptask}
        ", $taskparams);

        // Drop the entire ad-hoc queue: running, queued and failed alike.
        self::execute_sql("DELETE FROM {task_adhoc}");

        // Purge the cron lock rows carried over from the source database (task locks and
        // the global 'cron_core_cron'), so a stale lock cannot block a task here. Only the
        // DB lock factory stores locks in lock_db; with any other factory this deletes nothing.
        // The wash lock (local_datacleaner_wash) does not start with cron_ and is never touched.
        // The underscore of the prefix is literal: unescaped it matches any character, and cronXfoo would go too.
        $like = $DB->sql_like('resourcekey', '?', true, true, false);
        $prefix = $DB->sql_like_escape('cron_') . '%';
        $keeplock = $running === '' ? '' : ' AND resourcekey <> ?';
        $lockparams = $running === '' ? [$prefix] : [$prefix, 'cron_' . $running];
        self::execute_bound("DELETE FROM {lock_db} WHERE {$like}{$keeplock}", $lockparams);
    }

    /**
     * Apply the configured task action (run now, or run on the next cron) to the selected scheduled tasks.
     *
     * @param object $config Plugin config: taskaction and scheduledtasks (comma-separated class names).
     */
    public static function run_tasks(object $config) {
        $dryrun = (bool) self::$options['dryrun'];
        $verbose = (bool) self::$options['verbose'];
        $time = \core\di::get(\core\clock::class)->time();

        // Called by execute() after the reschedule, so a "run on next cron" choice is not overwritten.
        $taskaction = $config->taskaction ?? self::TASKACTION_NONE;
        $selected = array_filter(explode(',', $config->scheduledtasks ?? ''));

        if ($taskaction === self::TASKACTION_NONE || empty($selected)) {
            return;
        }

        foreach ($selected as $classname) {
            $task = \core\task\manager::get_scheduled_task($classname);
            if (!$task) {
                continue;
            }

            if ($taskaction === self::TASKACTION_IMMEDIATE) {
                if ($verbose) {
                    mtrace("Running scheduled task immediately: {$classname}");
                }
                if (!$dryrun) {
                    self::run_scheduled_task_with_locking($task);
                }
            } else if ($taskaction === self::TASKACTION_NEXTCRON) {
                if ($verbose) {
                    mtrace("Resetting next run time to now: {$classname}");
                }
                if (!$dryrun) {
                    self::set_scheduled_task_nextruntime($task, $time);
                }
            }
        }
    }

    /**
     * Set a scheduled task's next run time without changing its failure delay.
     *
     * Unlike {@see \core\task\manager::set_scheduled_task_nextruntime()} (Moodle 5.3+), this takes no
     * task lock and also updates a task whose timestarted is set, such as one carried over from the
     * source database when metadata cleaning is off.
     *
     * @param \core\task\scheduled_task $task Task to modify.
     * @param int $nextruntime Timestamp of the next run.
     */
    private static function set_scheduled_task_nextruntime(\core\task\scheduled_task $task, int $nextruntime): void {
        global $DB;

        $DB->set_field(
            'task_scheduled',
            'nextruntime',
            $nextruntime,
            ['classname' => \core\task\manager::get_canonical_class_name($task)]
        );
    }

    /**
     * Run a scheduled task through the full cron machinery.
     *
     * Unlike calling the task's own execute method, this acquires the task lock, captures the
     * task's log output and records success or failure (setting the fail delay on
     * failure) as a normal cron run does, by delegating to
     * {@see \core\cron::run_inner_scheduled_task()}.
     *
     * @param \core\task\scheduled_task $task The task to run.
     * @param int $timeout Seconds to wait for the task lock.
     * @return bool True if the task ran, false if its lock could not be acquired.
     */
    public static function run_scheduled_task_with_locking(\core\task\scheduled_task $task, int $timeout = 10): bool {
        $cronlockfactory = \core\lock\lock_config::get_lock_factory('cron');

        // Use the same resource key core uses (DB classname, including the leading backslash)
        // so we contend on the same per-task lock as a real cron run.
        $classname = \core\task\manager::get_canonical_class_name($task);

        if (!$lock = $cronlockfactory->get_lock($classname, $timeout)) {
            self::debug("Could not obtain lock to run scheduled task: {$classname}");
            return false;
        }

        // Serialise against the global cron lock exactly as
        // \core\task\manager::get_next_scheduled_task() does: acquire it briefly
        // then release it before running.
        if (!$cronlock = $cronlockfactory->get_lock('core_cron', 10)) {
            $lock->release();
            throw new \moodle_exception('locktimeout');
        }
        $cronlock->release();

        $task->set_lock($lock);

        // The function run_inner_scheduled_task() records the start, starts/ finalises logging,
        // marks the task complete or failed (applying the fail delay on failure),
        // and releases the task lock itself.
        \core\cron::run_inner_scheduled_task($task);

        return true;
    }
}
