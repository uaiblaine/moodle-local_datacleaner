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
     * Delete what belongs to a user who no longer exists in the tables whose user field only names whose act made the row, and
     * take the user out of the rows that stay for others.
     *
     * The cascade leaves those tables alone ({@see \local_datacleaner\schema_add_cascade_delete::NOT_FOREIGN_KEYS}). A site may
     * have uninstalled any module or block, so the tables of one are asked for before they are named.
     */
    private static function delete_own_rows(): void {
        self::delete_personal_calendar('event', 'events');
        self::delete_personal_calendar('event_subscriptions', 'feeds');
        self::delete_question_attempts();
        self::empty_forum_posts();
        self::empty_workshops();
        self::release_wiki_pages();
        self::delete_own_files('assign_submission', 'assignsubmission_file', 'submission_files');
        self::delete_own_files('assign_submission', 'assignsubmission_onlinetext', 'submissions_onlinetext');
        self::delete_own_files('wiki_subwikis', 'mod_wiki', 'attachments');
        self::delete_unseen_rss_feeds();
    }

    /**
     * Whether the site has every one of these tables, those of one plugin.
     *
     * @param string ...$tables The tables.
     * @return bool
     */
    private static function has_tables(string ...$tables): bool {
        global $DB;
        $dbman = $DB->get_manager();
        foreach ($tables as $table) {
            if (!$dbman->table_exists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * The condition on the rows of a table whose user field names a user who no longer exists; 0 names nobody.
     *
     * @param string $table The table.
     * @param string $field The field.
     * @return string
     */
    private static function gone_sql(string $table, string $field = 'userid'): string {
        return "{$field} <> 0 AND NOT EXISTS (SELECT 1 FROM {user} owner WHERE owner.id = {{$table}}.{$field})";
    }

    /**
     * Make the guest account the author of the rows of users who no longer exist: core joins the author to list a discussion
     * and fails on a post or a wiki version without one.
     *
     * @param string $table The table.
     * @param string $field The field that names the author.
     */
    private static function give_to_guest(string $table, string $field = 'userid'): void {
        global $CFG, $DB;
        $DB->set_field_select($table, $field, $CFG->siteguest, self::gone_sql($table, $field));
    }

    /**
     * Empty the forum posts of users who no longer exist, as core's privacy provider does, and keep the rows: the replies of
     * others hang from them. Unlike core, the title of a discussion they started goes too, being the subject of its first post.
     */
    private static function empty_forum_posts(): void {
        global $DB;

        if (!self::has_tables('forum_posts', 'forum_discussions')) {
            return;
        }
        $gone = self::gone_sql('forum_posts');
        $count = $DB->count_records_select('forum_posts', $gone);
        if ($count) {
            $theirs = "component = 'mod_forum' AND itemid IN (SELECT id FROM {forum_posts} WHERE {$gone})";
            $DB->delete_records_select('files', "{$theirs} AND filearea IN ('post', 'attachment')");
            $DB->delete_records_select('tag_instance', "{$theirs} AND itemtype = 'forum_posts'");
            // The ratings others gave to the post; the ones a removed user gave stay, being marks of somebody else's post.
            $DB->delete_records_select('rating', "{$theirs} AND ratingarea = 'post'");
            foreach (['subject' => '', 'message' => '', 'messageformat' => FORMAT_PLAIN, 'deleted' => 1] as $field => $value) {
                $DB->set_field_select('forum_posts', $field, $value, $gone);
            }
            echo "Emptied {$count} forum posts of removed users.\n";
        }
        $title = get_string('forumsubjectdeleted', 'mod_forum');
        $DB->set_field_select('forum_discussions', 'name', $title, self::gone_sql('forum_discussions'));

        // Last: the author is what tells the rows above.
        self::give_to_guest('forum_posts');
        self::give_to_guest('forum_discussions');
        self::give_to_guest('forum_discussions', 'usermodified');
    }

    /**
     * Empty the workshop submissions of users who no longer exist, as core's privacy provider does, and keep the rows with the
     * grades of whoever reviewed them. What the reviews say goes too, as it is about the author; what a removed user wrote
     * about the work of others stays with them. An example is material of the workshop and keeps its text.
     */
    private static function empty_workshops(): void {
        global $DB;

        if (!self::has_tables('workshop_submissions', 'workshop_assessments', 'workshop_grades')) {
            return;
        }
        $remove = function (string $areas, string $items) use ($DB): void {
            $DB->delete_records_select('files', "component = 'mod_workshop' AND filearea IN ({$areas}) AND itemid IN ({$items})");
        };
        $reviewfiles = "'overallfeedback_content', 'overallfeedback_attachment'";
        $goneauthor = self::gone_sql('workshop_submissions', 'authorid') . ' AND example = 0';
        $gonereviewer = self::gone_sql('workshop_assessments', 'reviewerid');

        // Practice on an example has the weight 0 and counts for nobody else; the teacher's reference assessment has 1.
        $practice = "{$gonereviewer} AND weight = 0 AND submissionid IN (SELECT id FROM {workshop_submissions} WHERE example = 1)";
        $practices = "SELECT id FROM {workshop_assessments} WHERE {$practice}";
        $remove($reviewfiles, $practices);
        $DB->delete_records_select('workshop_grades', "assessmentid IN ({$practices})");
        $DB->delete_records_select('workshop_assessments', $practice);

        $count = $DB->count_records_select('workshop_submissions', $goneauthor);
        if ($count) {
            $submissions = "SELECT id FROM {workshop_submissions} WHERE {$goneauthor}";
            $received = "submissionid IN ({$submissions})";
            $reviews = "SELECT id FROM {workshop_assessments} WHERE {$received}";
            $remove("'submission_content', 'submission_attachment'", $submissions);
            $remove($reviewfiles, $reviews);
            $DB->set_field_select('workshop_grades', 'peercomment', null, "assessmentid IN ({$reviews})");
            $DB->set_field_select('workshop_assessments', 'feedbackauthor', null, $received);
            $texts = [
                'title' => get_string('privacy:request:delete:title', 'mod_workshop'),
                'content' => get_string('privacy:request:delete:content', 'mod_workshop'),
                'feedbackauthor' => null,
            ];
            foreach ($texts as $field => $text) {
                $DB->set_field_select('workshop_submissions', $field, $text, $goneauthor);
            }
            echo "Emptied {$count} workshop submissions of removed users.\n";
        }
        $DB->set_field_select('workshop_assessments', 'feedbackreviewer', null, $gonereviewer);

        // Last: the author and the reviewer are what tells the rows above. Core reads neither row without them.
        self::give_to_guest('workshop_submissions', 'authorid');
        self::give_to_guest('workshop_assessments', 'reviewerid');
    }

    /**
     * Delete the files of the items that belong to a user who no longer exists, whoever uploaded them. The item may be gone
     * already with its user; one of nobody (a team's submission, a shared wiki) keeps its files.
     *
     * Whoever uploaded a file is not its owner: the files of a course stay when a teacher goes. Those of an account go with its
     * context.
     *
     * @param string $table The table of the items, whose userid names the owner.
     * @param string $component The component of the files.
     * @param string $area The file area, whose item id is the item's.
     */
    private static function delete_own_files(string $table, string $component, string $area): void {
        global $DB;

        if (!self::has_tables($table)) {
            return;
        }
        $DB->delete_records_select(
            'files',
            "component = :component AND filearea = :area AND NOT EXISTS (
                SELECT 1
                  FROM {{$table}} item
             LEFT JOIN {user} owner ON owner.id = item.userid
                 WHERE item.id = {files}.itemid AND (item.userid = 0 OR owner.id IS NOT NULL))",
            ['component' => $component, 'area' => $area]
        );
    }

    /**
     * Delete the RSS feeds of users who no longer exist, but those a block shows and those others may pick for theirs.
     *
     * A block shows its feeds to everybody who sees it, shared or not, and only a manager may share one: the feed a teacher adds
     * to a course is a private one. The blocks of the removed users' own dashboards went with their contexts.
     */
    private static function delete_unseen_rss_feeds(): void {
        global $DB;

        if (!self::has_tables('block_rss_client')) {
            return;
        }
        $feeds = $DB->get_fieldset_select('block_rss_client', 'id', 'shared = 0 AND ' . self::gone_sql('block_rss_client'));
        if (!$feeds) {
            return;
        }
        $shown = [];
        $blocks = $DB->get_recordset('block_instances', ['blockname' => 'rss_client'], '', 'id, configdata');
        foreach ($blocks as $block) {
            // A block nobody configured has no data; an old one may name its only feed without a list.
            $config = $block->configdata ? unserialize_object(base64_decode($block->configdata)) : null;
            $shown += array_fill_keys((array) ($config->rssid ?? []), true);
        }
        $blocks->close();
        foreach (array_chunk(array_filter($feeds, fn($id) => !isset($shown[$id])), 10000) as $ids) {
            $DB->delete_records_list('block_rss_client', 'id', $ids);
        }
    }

    /**
     * Take the users who no longer exist out of the wiki pages and versions that are left. Core counts no contribution to a
     * shared wiki as personal, so the text stays; a removed user's individual wiki goes through its subwiki.
     */
    private static function release_wiki_pages(): void {
        global $CFG, $DB;

        if (!self::has_tables('wiki_pages', 'wiki_versions')) {
            return;
        }
        self::give_to_guest('wiki_versions');

        // A subwiki, a title and an author are unique together. Core makes one page of a title, but nothing in the database
        // holds that: one page of each title at most goes to the guest, so that a second one does not stop the wash.
        $pages = $DB->get_fieldset_sql(
            "SELECT MIN(page.id)
               FROM {wiki_pages} page
          LEFT JOIN {user} author ON author.id = page.userid
          LEFT JOIN {wiki_pages} taken ON taken.subwikiid = page.subwikiid AND taken.title = page.title AND taken.userid = :guest
              WHERE page.userid <> 0 AND author.id IS NULL AND taken.id IS NULL
           GROUP BY page.subwikiid, page.title",
            ['guest' => $CFG->siteguest]
        );
        foreach (array_chunk($pages, 10000) as $ids) {
            [$sql, $params] = $DB->get_in_or_equal($ids);
            $DB->set_field_select('wiki_pages', 'userid', $CFG->siteguest, "id {$sql}", $params);
        }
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

        $select = 'courseid = 0 AND groupid = 0 AND categoryid = 0 AND ' . self::gone_sql($table);
        $count = $DB->count_records_select($table, $select);
        if ($count) {
            $DB->delete_records_select($table, $select);
            echo "Deleted {$count} personal calendar {$what} of removed users.\n";
        }
    }

    /**
     * Delete the steps, with their data and files, of the attempts at questions of users who no longer exist, whoever took
     * each step.
     *
     * An attempt is of the user who started it, but a teacher who updates a quiz attempt to another version of a question
     * starts it again there. So the owner of a quiz attempt decides where there is one: a usage held by an existing user's
     * is never touched, and in any other of the quiz one step of a removed user is enough. Without the quiz nothing tells the
     * owner but the first step.
     */
    private static function delete_question_attempts(): void {
        global $DB;

        $any = '';
        $held = '';
        if (self::has_tables('quiz_attempts')) {
            $any = " OR quba.component = 'mod_quiz'";
            $held = "AND NOT EXISTS (
                              SELECT 1
                                FROM {quiz_attempts} quiza
                                JOIN {user} holder ON holder.id = quiza.userid
                               WHERE quiza.uniqueid = quba.id)";
        }
        $usages = "SELECT started.questionusageid
                     FROM {question_attempt_steps} step
                     JOIN {question_attempts} started ON started.id = step.questionattemptid
                     JOIN {question_usages} quba ON quba.id = started.questionusageid
                    WHERE (step.sequencenumber = 0{$any})
                          AND step.userid <> 0
                          AND NOT EXISTS (SELECT 1 FROM {user} actor WHERE actor.id = step.userid)
                          {$held}";
        $steps = "FROM {question_attempt_steps} qas
                  JOIN {question_attempts} qa ON qa.id = qas.questionattemptid
                 WHERE qa.questionusageid IN ({$usages})";
        $count = $DB->count_records_sql("SELECT COUNT('x') {$steps}");
        if ($count) {
            // DISTINCT: MySQL refuses to delete from a table it reads in a subquery it can merge.
            $ids = "SELECT DISTINCT qas.id {$steps}";
            // The files and the data first: they are found through the steps.
            $files = "component = 'question' AND filearea LIKE 'response_%' AND itemid IN ({$ids})";
            $DB->delete_records_select('files', $files);
            $DB->delete_records_subquery('question_attempt_step_data', 'attemptstepid', 'id', $ids);
            $DB->delete_records_subquery('question_attempt_steps', 'id', 'id', $ids);
            echo "Deleted {$count} steps of the question attempts of removed users.\n";
        }
    }
}
