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

namespace cleaner_delete_users;

/**
 * Deletes the user rows that the configured criteria do not keep.
 *
 * Users are deleted with plain SQL rather than delete_user(); the related rows go through the
 * ON DELETE CASCADE foreign keys that {@see \local_datacleaner\schema_add_cascade_delete} adds.
 *
 * @package    cleaner_delete_users
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the wash output for this cleaner.
     *
     * @var string
     */
    const TASK = 'Removing old users';

    /**
     * Makes the wash add cascading foreign keys before this cleaner runs.
     *
     * @var bool
     */
    protected $needscascadedelete = true;

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        global $DB;

        // With no saved settings, get_user_criteria() still keeps site admins, but not recently active users.
        $config = get_config('cleaner_delete_users');
        $numusers = self::get_user_count($config);

        if (!$numusers) {
            echo "No users to delete.\n";
            if (!self::$options['dryrun']) {
                self::delete_own_rows();
            }
            return;
        }

        if (self::$options['dryrun']) {
            echo 'Would delete ' . $numusers . " users.\n";
        } else {
            self::new_task($numusers);
            $users = self::get_user_chunk($config);
            while (!empty($users)) {
                [$sql, $params] = $DB->get_in_or_equal($users);
                $DB->delete_records_select('user', 'id ' . $sql, $params);
                self::next_step(count($users));
                $users = self::get_user_chunk($config);
            }
            echo 'Deleted ' . $numusers . " users.\n";

            // The SQL delete leaves the contexts of the deleted users behind.
            echo "Cleaning up context records.\n";
            \context_helper::cleanup_instances();
            self::delete_own_rows();
        }
    }

    /**
     * Delete what belongs to a user who no longer exists in the tables whose user field only names whose act made the row.
     *
     * The cascade leaves those tables alone ({@see \local_datacleaner\schema_add_cascade_delete::NOT_FOREIGN_KEYS}).
     */
    private static function delete_own_rows(): void {
        self::delete_personal_calendar('event', 'events');
        self::delete_personal_calendar('event_subscriptions', 'feeds');
        self::delete_question_attempts();
    }

    /**
     * Delete the calendar rows that belong to a user who no longer exists and to nobody else: the personal events and feeds,
     * and the dates of a user's own override or extension.
     *
     * The user of a course, group, category or site row is only who created it. The condition is the one core's calendar
     * uses for the events of a user, see \core_calendar\local\event\strategies\raw_event_retrieval_strategy. An imported
     * event copies these fields from its feed, so the two always go or stay together.
     *
     * @param string $table The table, event or event_subscriptions.
     * @param string $what What its rows are, for the output.
     */
    private static function delete_personal_calendar(string $table, string $what): void {
        global $DB;

        $select = "userid <> 0 AND courseid = 0 AND groupid = 0 AND categoryid = 0
                   AND NOT EXISTS (SELECT 1 FROM {user} owner WHERE owner.id = {{$table}}.userid)";
        $count = $DB->count_records_select($table, $select);
        if ($count) {
            $DB->delete_records_select($table, $select);
            echo "Deleted {$count} personal calendar {$what} of removed users.\n";
        }
    }

    /**
     * Delete the steps, with their data, of the attempts at questions of users who no longer exist, whoever took each step.
     *
     * An attempt is of the user who started it, but a teacher who updates a quiz attempt to another version of a question
     * starts it again there. So the owner of a quiz attempt decides where there is one: a usage held by an existing user's
     * is never touched, and in any other of the quiz one step of a removed user is enough.
     */
    private static function delete_question_attempts(): void {
        global $DB;

        $usages = "SELECT started.questionusageid
                     FROM {question_attempt_steps} step
                     JOIN {question_attempts} started ON started.id = step.questionattemptid
                     JOIN {question_usages} quba ON quba.id = started.questionusageid
                    WHERE (step.sequencenumber = 0 OR quba.component = 'mod_quiz')
                          AND step.userid <> 0
                          AND NOT EXISTS (SELECT 1 FROM {user} actor WHERE actor.id = step.userid)
                          AND NOT EXISTS (
                              SELECT 1
                                FROM {quiz_attempts} quiza
                                JOIN {user} holder ON holder.id = quiza.userid
                               WHERE quiza.uniqueid = quba.id)";
        $steps = "FROM {question_attempt_steps} qas
                  JOIN {question_attempts} qa ON qa.id = qas.questionattemptid
                 WHERE qa.questionusageid IN ({$usages})";
        $count = $DB->count_records_sql("SELECT COUNT('x') {$steps}");
        if ($count) {
            // DISTINCT: MySQL refuses to delete from a table it reads in a subquery it can merge.
            $ids = "SELECT DISTINCT qas.id {$steps}";
            // The data first: it is found through the steps.
            $DB->delete_records_subquery('question_attempt_step_data', 'attemptstepid', 'id', $ids);
            $DB->delete_records_subquery('question_attempt_steps', 'id', 'id', $ids);
            echo "Deleted {$count} steps of the question attempts of removed users.\n";
        }
    }
}
