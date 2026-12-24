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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/core_schema.php');

/**
 * What the cascade discovery takes for a reference in core's own tables, judged name by name.
 *
 * A dry run of the discovery reads no data, so this replays the rule over the whole schema of core.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schema_add_cascade_delete::class)]
final class cascade_core_schema_test extends advanced_testcase {
    use core_schema;

    /**
     * References of core with no declared key that were read one by one and are right, as 'parent child.field'. The
     * parents every table names (user, course, context, course_modules, course_sections) are not listed.
     */
    private const REVIEWED = [
        'bigbluebuttonbn bigbluebuttonbn_logs.bigbluebuttonbnid',
        'book book_chapters.bookid',
        'competency competency_plancomp.competencyid',
        'competency competency_usercomp.competencyid',
        'competency competency_usercompcourse.competencyid',
        'competency competency_usercompplan.competencyid',
        'competency competency_userevidencecomp.competencyid',
        'forum forum_read.forumid',
        'forum forum_track_prefs.forumid',
        'lti lti_submission.ltiid',
        'message message_popup.messageid',
        'workshop workshopform_rubric_config.workshopid',
    ];

    /**
     * Fields of core named after the user that may be NULL and stay guesses, each with why the check against the data may
     * refuse it.
     */
    private const NULLABLE_GUESSES = [
        // Core always writes the user.
        'bigbluebuttonbn_logs.userid',
        'xapi_states.userid',
        // The core and cron cleaners empty them.
        'oauth2_server_client_access_tokens.userid',
        'task_adhoc.userid',
        // The files of the courses that are kept: followed for sure, they would go with whoever uploaded them.
        'files.userid',
        // No text of the user.
        'events_queue.userid',
        'my_pages.userid',
        // A copy of other tables' text, and no index on the field: a foreign key would read the whole table per deleted user.
        'search_simpledb_index.userid',
    ];

    /** Fields core declares with a key to the wrong table that the discovery reads by name all the same. */
    private const MISDECLARED = ['course_modules lti_tool_settings.coursemoduleid'];

    /** @var array|null What {@see discover()} found: the marker (X by name, C content) keyed by 'parent child.field'. */
    private static ?array $found = null;

    /** @var \xmldb_structure|null The schema the discovery read. */
    private static ?\xmldb_structure $schema = null;

    /**
     * Replay the discovery from the user and the course over core's schema, once for the class.
     *
     * @return array
     */
    private static function discover(): array {
        if (self::$found !== null) {
            return self::$found;
        }
        self::$schema = self::core_schema();
        schema_add_cascade_delete::reset();
        clean::set_options(['dryrun' => true, 'verbose' => true]);
        ob_start();
        try {
            schema_add_cascade_delete::execute('user', self::$schema);
            schema_add_cascade_delete::execute('course', self::$schema);
        } finally {
            $output = ob_get_clean();
            schema_add_cascade_delete::reset();
            clean::set_options(['dryrun' => false, 'verbose' => false]);
        }
        preg_match_all('/([XC])  (\w+): (\w+) in (\w+)$/m', $output, $matches, PREG_SET_ORDER);
        self::$found = [];
        foreach ($matches as [, $marker, $parent, $field, $child]) {
            self::$found["{$parent} {$child}.{$field}"] = $marker;
        }
        return self::$found;
    }

    /**
     * The tables the declared foreign keys of a field name.
     *
     * @param string $child The table.
     * @param string $fieldname The field.
     * @return string[]
     */
    private static function declared(string $child, string $fieldname): array {
        $tables = [];
        foreach (self::$schema->getTable($child)->getKeys() as $key) {
            if ($key->getFields() === [$fieldname] && $key->getRefTable()) {
                $tables[] = $key->getRefTable();
            }
        }
        return $tables;
    }

    /**
     * No field whose declared key names another table is taken for a reference; lti_tool_settings.coursemoduleid, which
     * core declares wrongly and which holds a course module id, still is.
     */
    public function test_no_candidate_is_declared_as_a_key_to_another_table(): void {
        $found = self::discover();
        // The walk reached core: a declared reference, one by name only and a dependent of a dependent.
        foreach (['user user_enrolments.userid', 'course quiz.course', 'quiz quiz_slots.quizid'] as $reference) {
            $this->assertArrayHasKey($reference, $found);
        }

        $wrong = [];
        foreach (array_keys($found) as $reference) {
            [$parent, $field] = explode(' ', $reference);
            $declared = self::declared(...explode('.', $field));
            if ($declared && !in_array($parent, $declared, true)) {
                $wrong[] = $reference;
            }
        }
        $this->assertSame(self::MISDECLARED, $wrong);
    }

    /**
     * Every reference taken by name alone was read and is right: a page number, a switch or another table's id that core
     * adds under the name of a visited table fails here until somebody decides on it.
     */
    public function test_every_undeclared_candidate_is_reviewed(): void {
        $undeclared = [];
        foreach (self::discover() as $reference => $marker) {
            [$parent, $field] = explode(' ', $reference);
            if (
                $marker === 'X' && !self::declared(...explode('.', $field))
                && !in_array($parent, ['user', 'course', 'context', 'course_modules', 'course_sections'], true)
            ) {
                $undeclared[] = $reference;
            }
        }
        sort($undeclared);
        $this->assertSame(self::REVIEWED, $undeclared);
    }

    /**
     * A user reference that may be NULL is refused as a guess once enough rows name nobody, and the rows of every removed
     * user stay: each of core's is either a known reference or was read and may be refused. One that core adds fails here
     * until somebody decides on it.
     */
    public function test_every_nullable_user_reference_is_decided(): void {
        $guesses = [];
        foreach (self::discover() as $reference => $marker) {
            [$parent, $field] = explode(' ', $reference);
            [$child, $fieldname] = explode('.', $field);
            if ($marker === 'X' && $parent === 'user' && !self::$schema->getTable($child)->getField($fieldname)->getNotNull()) {
                $guesses[] = $field;
            }
        }
        $this->assertEqualsCanonicalizing(self::NULLABLE_GUESSES, $guesses);
    }

    /**
     * The tables that hold what a user wrote are reached through a field not named after their parent, or through a
     * userid core leaves empty in the rows of a group or a guest; a field that names somebody else's act (who graded, who
     * created) is not followed.
     */
    public function test_content_references_are_reached(): void {
        $content = array_keys(array_filter(self::discover(), fn($marker) => $marker === 'C'));
        $expected = [
            'assign_submission assignsubmission_onlinetext.submission',
            'assign_submission assignsubmission_file.submission',
            'assign_grades assignfeedback_comments.grade',
            'assign_grades assignfeedback_editpdf_cmnt.gradeid',
            'data_records data_content.recordid',
            'feedback_completed feedback_value.completed',
            'feedback_item feedback_value.item',
            'forum_discussions forum_posts.discussion',
            'grade_items grade_grades.itemid',
            'h5pactivity_attempts h5pactivity_attempts_results.attemptid',
            'question_attempt_steps question_attempt_step_data.attemptstepid',
            'scorm_attempt scorm_scoes_value.attemptid',
            'user assign_overrides.userid',
            'user assign_submission.userid',
            'user badge_manual_award.recipientid',
            'user feedback_completed.userid',
            'user feedback_completedtmp.userid',
            'user lesson_overrides.userid',
            'user notifications.useridto',
            'user question_attempt_steps.userid',
            'user quiz_overrides.userid',
            'user wiki_subwikis.userid',
            'user workshop_assessments.reviewerid',
            'user workshop_submissions.authorid',
            'wiki_pages wiki_versions.pageid',
            'workshop_assessments workshop_grades.assessmentid',
            'workshop_submissions workshop_assessments.submissionid',
        ];
        $this->assertSame([], array_diff($expected, $content));

        $others = [
            'user workshop_submissions.gradeoverby', 'user question.createdby', 'user badge_manual_award.issuerid',
            'grade_categories grade_items.categoryid', 'groupings course_modules.groupingid',
        ];
        $this->assertSame([], array_intersect($others, array_keys(self::discover())));

        // Every listed reference is a field core has, so a renamed one does not stay in the list unseen.
        foreach ((new \ReflectionClassConstant(schema_add_cascade_delete::class, 'CONTENT_REFERENCES'))->getValue() as $children) {
            foreach ($children as $child => $fields) {
                foreach ($fields as $field) {
                    $this->assertNotNull(self::$schema->getTable($child)?->getField($field), "{$child}.{$field}");
                }
            }
        }
    }
}
