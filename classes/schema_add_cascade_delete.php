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
 * Add cascade delete constraints to the database schema based on field names.
 *
 * Moodle declares no ON DELETE CASCADE foreign keys, so deleting users or courses row by row through
 * the APIs is slow. This class guesses the references from the install.xml field names (e.g. a userid
 * field references user.id) and checks each against the data. On PostgreSQL it adds the accepted ones as
 * ON DELETE CASCADE foreign keys for the wash and drops them again at shutdown; the index statements and
 * the error-text checks there are PostgreSQL syntax. On every other database it changes no schema (an
 * InnoDB foreign key rebuilds the table): it records the accepted references, and {@see sweep()} deletes
 * the rows they leave orphaned after each cleaner that deletes users or courses.
 *
 * Two facts of install.xml correct the guess: a field whose declared foreign key names another table is never a
 * reference to this one ({@see is_declared_elsewhere()}), and the tables that hold what a user wrote under a field not
 * named after its parent are listed by hand ({@see CONTENT_REFERENCES}).
 *
 * @package    local_datacleaner
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schema_add_cascade_delete extends clean {
    /**
     * Statements that drop the constraints and indexes added so far; {@see revert()} runs them.
     *
     * @var array
     */
    protected static $constraintremovalqueries = [];

    /**
     * Names of the tables, as keys, with no field that looks like a reference to a processed parent
     * table; listed in verbose mode. A table leaves the list on the name match, even when its foreign
     * key could not be added.
     *
     * @var array
     */
    protected static $unrelated = [];

    /**
     * Parent tables {@see execute()} has processed in this wash, as keys; {@see reset()} empties it.
     *
     * @var array
     */
    protected static $visited = [];

    /**
     * References accepted on a database without the foreign keys, in discovery order (a parent's before its
     * children's), as [parent table, child table, child field] lists; {@see sweep()} reads them.
     *
     * @var array
     */
    protected static $references = [];

    /**
     * Recursion depth of {@see execute()}; the summary prints when it returns to 0.
     *
     * @var int
     */
    protected static $depth = 0;

    /**
     * Indexes a dry run would add.
     *
     * @var int
     */
    protected static $numindices = 0;

    /**
     * Cascade deletes a dry run would add.
     *
     * @var int
     */
    protected static $numcascadedeletes = 0;

    /**
     * Fields whose names look like a reference to the parent's id but are not, as [parent][child][field].
     *
     * For example competency_usercomp.grade is the competency's own grade, not a grade_grades id, quiz_slots.page a page
     * number and lesson.feedback a switch. Only fields with no declared foreign key need an entry (the declared ones are
     * read, {@see is_declared_elsewhere()}), and only core's are listed: cascade_core_schema_test fails on a field
     * core adds until somebody decides on it. rating.scaleid is declared as a key to scale all the same, and holds the
     * maximum points when it is positive and a scale's id only when it is negative.
     *
     * The fields under user do name a user, but only whose act made the row (who added, created or marked), and the row
     * belongs to a course, to the site or to somebody else: it stays when that person goes. The users cleaner deletes the
     * calendar events, the calendar feeds, the RSS feeds and the question attempts that are a removed user's own, with the
     * files of what goes. It empties the forum posts, which carry the replies of others, and gives them and the pages of
     * shared wikis to the guest account.
     */
    protected const NOT_FOREIGN_KEYS = [
        'user' => [
            'event' => ['userid' => 1],
            'event_subscriptions' => ['userid' => 1],
            'question_attempt_steps' => ['userid' => 1],
            'scale' => ['userid' => 1],
            'scale_history' => ['userid' => 1],
            'tag' => ['userid' => 1],
            'adminpresets' => ['userid' => 1],
            'adminpresets_app' => ['userid' => 1],
            'tool_monitor_rules' => ['userid' => 1],
            'forum_discussions' => ['userid' => 1],
            'forum_posts' => ['userid' => 1],
            'rating' => ['userid' => 1],
            'wiki_pages' => ['userid' => 1],
            'wiki_versions' => ['userid' => 1],
            'files' => ['userid' => 1],
            'block_rss_client' => ['userid' => 1],
        ],
        'grade_grades' => [
            'competency_usercomp' => ['grade' => 1],
            'competency_usercompcourse' => ['grade' => 1],
            'competency_usercompplan' => ['grade' => 1],
            'competency_evidence' => ['grade' => 1],
        ],
        'page' => [
            'quiz_slots' => ['page' => 1],
            'wiki_synonyms' => ['pageid' => 1],
            'wiki_locks' => ['pageid' => 1],
        ],
        'feedback' => ['lesson' => ['feedback' => 1]],
        'scale' => [
            'forum' => ['scale' => 1],
            'glossary' => ['scale' => 1],
            'data' => ['scale' => 1],
            'rating' => ['scaleid' => 1],
        ],
        'choice' => [
            'qtype_ddimageortext_drops' => ['choice' => 1],
            'qtype_ddmarker_drops' => ['choice' => 1],
        ],
        'comments' => ['data' => ['comments' => 1]],
        'rating' => ['post' => ['rating' => 1]],
        'post' => ['forum_read' => ['postid' => 1]],
        'resource' => ['enrol_lti_resource_link' => ['resourceid' => 1]],
    ];

    /**
     * Declared foreign keys that name the wrong table, as [child][field] => the table whose ids the field holds.
     *
     * mod_lti declares lti_tool_settings.coursemoduleid as a key to lti and stores the course module's id there.
     */
    protected const MISDECLARED_KEYS = [
        'lti_tool_settings' => ['coursemoduleid' => 'course_modules'],
    ];

    /**
     * References to what a user wrote or received that the name rule misses, as [parent][child] => fields.
     *
     * The userid fields in it have a name the rule knows, but core leaves them at 0 or NULL in the rows of a team, a
     * collaborative wiki, a guest or a group's override: as a guess, enough of those rows would have the reference refused
     * and the text of every removed user kept. cascade_core_schema_test fails on a user reference of core until somebody
     * decides on it. The calendar's courseid fields are here for the same reason: they are 0 in every personal event and feed.
     *
     * A list and not every declared key on purpose: most of the others name somebody else's act or an optional
     * link (question.createdby, grade_items.categoryid), and a cascade through them would delete the content of the
     * courses that are kept. The author and the reviewer of a workshop are not here either: a submission carries the reviews
     * others wrote and a review belongs to whoever received it, so the users cleaner empties the first and keeps the second.
     * {@see SUBPLUGIN_CONTENT} adds the tables of assignment subplugins.
     */
    protected const CONTENT_REFERENCES = [
        'user' => [
            'assign_submission' => ['userid'],
            'assign_overrides' => ['userid'],
            'lesson_overrides' => ['userid'],
            'quiz_overrides' => ['userid'],
            'wiki_subwikis' => ['userid'],
            'feedback_completed' => ['userid'],
            'feedback_completedtmp' => ['userid'],
            'badge_manual_award' => ['recipientid'],
            'notifications' => ['useridto'],
        ],
        'course' => [
            'event' => ['courseid'],
            'event_subscriptions' => ['courseid'],
        ],
        'grade_items' => ['grade_grades' => ['itemid']],
        'data_records' => ['data_content' => ['recordid']],
        'feedback_item' => ['feedback_value' => ['item'], 'feedback_valuetmp' => ['item']],
        'feedback_completed' => ['feedback_value' => ['completed']],
        'feedback_completedtmp' => ['feedback_valuetmp' => ['completed']],
        'forum_discussions' => ['forum_posts' => ['discussion']],
        'h5pactivity_attempts' => ['h5pactivity_attempts_results' => ['attemptid']],
        'scorm_attempt' => ['scorm_scoes_value' => ['attemptid']],
        'wiki_subwikis' => ['wiki_pages' => ['subwikiid']],
        'wiki_pages' => ['wiki_versions' => ['pageid']],
        'workshop_submissions' => ['workshop_assessments' => ['submissionid']],
        'workshop_assessments' => ['workshop_grades' => ['assessmentid']],
    ];

    /**
     * Prefix of the subplugin tables whose declared foreign keys to the parent are content references too, by parent:
     * assignsubmission_onlinetext.submission, assignfeedback_comments.grade and those of any other subplugin.
     */
    protected const SUBPLUGIN_CONTENT = [
        'assign_submission' => 'assignsubmission_',
        'assign_grades' => 'assignfeedback_',
    ];

    /**
     * Returns whether its OK to create a foreign key for this parent/child/field combo.
     *
     * True only means the combination is not in {@see NOT_FOREIGN_KEYS}; {@see try_add_cascade_delete()}
     * still checks the data.
     *
     * @param string $parenttable
     * @param string $childtable
     * @param string $field
     * @return bool
     */
    protected static function can_foreign_key_be_added(string $parenttable, string $childtable, string $field): bool {
        return !isset(self::NOT_FOREIGN_KEYS[$parenttable][$childtable][$field]);
    }

    /**
     * The tables a field's declared single-column foreign keys to an id name, with {@see MISDECLARED_KEYS} corrected.
     *
     * @param \xmldb_table $table The table, as install.xml declares it.
     * @param string $fieldname The field.
     * @return string[] Table names; empty when no key is declared on the field alone.
     */
    private static function get_declared_parents(\xmldb_table $table, string $fieldname): array {
        $parents = [];
        foreach ($table->getKeys() as $key) {
            if (
                in_array($key->getType(), [XMLDB_KEY_FOREIGN, XMLDB_KEY_FOREIGN_UNIQUE])
                && $key->getFields() === [$fieldname] && $key->getRefFields() === ['id']
            ) {
                $parents[] = self::MISDECLARED_KEYS[$table->getName()][$fieldname] ?? $key->getRefTable();
            }
        }
        return $parents;
    }

    /**
     * Does install.xml declare that the field holds the ids of another table than this parent?
     *
     * lesson_answers.pageid is named like a reference to page (mod_page) and declared as one to lesson_pages: its values
     * match page ids by chance, so the check against the data cannot tell.
     *
     * @param string $parent The parent table.
     * @param \xmldb_table $table The child table.
     * @param string $fieldname The child field.
     * @return bool
     */
    private static function is_declared_elsewhere(string $parent, \xmldb_table $table, string $fieldname): bool {
        $declared = self::get_declared_parents($table, $fieldname);
        return $declared && !in_array($parent, $declared, true);
    }

    /**
     * Is the field one of the known references to users' content ({@see CONTENT_REFERENCES})?
     *
     * @param string $parent The parent table.
     * @param \xmldb_table $table The child table.
     * @param string $fieldname The child field.
     * @return bool
     */
    private static function is_content_reference(string $parent, \xmldb_table $table, string $fieldname): bool {
        $tablename = $table->getName();
        if (in_array($fieldname, self::CONTENT_REFERENCES[$parent][$tablename] ?? [], true)) {
            return true;
        }
        return isset(self::SUBPLUGIN_CONTENT[$parent]) && str_starts_with($tablename, self::SUBPLUGIN_CONTENT[$parent])
            && in_array($parent, self::get_declared_parents($table, $fieldname), true);
    }

    /**
     * Read the install.xml files of core and every plugin into one structure.
     *
     * Based on {@see \database_manager::get_install_xml_schema()}. Kept in the local_datacleaner/schema
     * application cache.
     *
     * @return xmldb_structure schema from install.xml files
     */
    private static function get_xml_schema() {
        global $CFG;

        $cache = \cache::make('local_datacleaner', 'schema');
        $schema = $cache->get('schema');

        if ($schema) {
            return $schema;
        }

        require_once($CFG->libdir . '/adminlib.php');

        $schema = new \xmldb_structure('export');
        $schema->setVersion($CFG->version);
        $dbdirs = get_db_directories();
        foreach ($dbdirs as $dbdir) {
            $xmldbfile = new \xmldb_file($dbdir . '/install.xml');
            if (!$xmldbfile->fileExists() || !$xmldbfile->loadXMLStructure()) {
                continue;
            }
            $structure = $xmldbfile->getStructure();
            $tables = $structure->getTables();
            foreach ($tables as $table) {
                $table->setPrevious(null);
                $table->setNext(null);
                $schema->addTable($table);
            }
        }

        $cache->set('schema', $schema);

        return $schema;
    }

    /**
     * Queue an undo statement for {@see revert()}; a call on an empty queue registers revert() as a shutdown function.
     *
     * @param string $query The string to save
     */
    private static function add_constraint_removal_query($query) {
        if (empty(self::$constraintremovalqueries)) {
            register_shutdown_function(['local_datacleaner\schema_add_cascade_delete', 'revert']);
        }
        self::$constraintremovalqueries[] = $query;
    }

    /**
     * Get additional field names to try for a parent table.
     *
     * @param string $parent The parent table name
     * @return array The list of base field names to consider
     */
    private static function get_checks_for_parent_table($parent) {
        $checks = [$parent];

        // Additional table names to try. Eg. an assignment[id|instance|_id] field will be tested against assign.
        switch ($parent) {
            case 'assign':
                $checks[] = 'assignment';
                break;
            case 'course_sections':
                $checks[] = 'section';
                break;
            case 'course_modules':
                $checks[] = 'coursemodule';
                break;
            case 'user':
                $checks[] = 'student';
                $checks[] = 'appraiser';
                $checks[] = 'manager';
                $checks[] = 'reportsto';
                $checks[] = 'useridfrom';
                break;
            case 'course':
                $checks[] = 'courses';
                break;
            case 'context':
                $checks[] = 'parentcontext';
                break;
        }

        return $checks;
    }

    /**
     * Does this fieldname look like a candidate for a foreign key?
     *
     * @param array $checks The list of base field names to match
     * @param string $fieldname The field to consider
     *
     * @return bool Whether the fieldname matches the checks.
     */
    private static function will_use_table($checks, $fieldname) {
        foreach ($checks as $test) {
            if (
                $fieldname == $test || $fieldname == "{$test}id" || $fieldname == "{$test}instance" ||
                $fieldname == "{$test}_id"
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check a candidate reference against the data, before any parent row is deleted.
     *
     * Child rows whose field matches no parent id would make the foreign key fail, so they are deleted
     * first, under the mismatch_threshold setting (a percentage, default 5): with a threshold, orphans
     * are deleted only when the table has more than 100 rows and the orphans are under the threshold,
     * otherwise the field is not treated as a reference; with a threshold of 0, orphans are always deleted.
     * A row whose field is NULL or 0 (the userid of a file nobody uploaded) names no parent: it counts as a mismatch and is
     * never deleted. The same check runs on every database; a statement the database refuses throws to the caller.
     *
     * A content reference is known, not guessed: it is accepted whatever the data says, and its orphans are deleted
     * whatever their share.
     *
     * @param string $parent The parent (one) table in the relationship.
     * @param string $tablename The child (many) table in the relationship.
     * @param string $fieldname The child field that may contain the parent id.
     * @param string|null $dbfamily The database family; the site's when null.
     * @param bool $content Whether the field is one of {@see is_content_reference()}.
     * @return bool Whether the field is taken for a reference.
     * @throws \dml_exception When the database refuses a statement.
     */
    private static function qualify_reference(
        string $parent,
        string $tablename,
        string $fieldname,
        ?string $dbfamily,
        bool $content = false
    ): bool {
        global $DB;

        if ($content) {
            self::debug("Deleting the rows of {$tablename} whose {$fieldname} names no {$parent} row.\n");
            $DB->execute(self::orphan_delete_sql($parent, $tablename, $fieldname, $dbfamily));
            return true;
        }

        $config = get_config('local_datacleaner');
        $mismatchlimit = isset($config->mismatch_threshold) ? $config->mismatch_threshold : 5;

        if ($mismatchlimit) {
            // Count the orphaned child rows that would make the foreign key fail.
            self::debug("Checking for mismatches between {$parent} and {$tablename}.{$fieldname}.\r");
            $conflicts = $DB->count_records_sql(
                "SELECT COUNT('x') FROM {{$tablename}}
                LEFT JOIN {{$parent}} ON {{$tablename}}.{$fieldname} = {{$parent}}.id
                WHERE {{$parent}}.id IS NULL"
            );
            if ($conflicts) {
                self::debug("Getting total number of records in {$tablename}.\r");
                $total = $DB->count_records($tablename);
                if ($total > 100 && ($conflicts / $total) < ($mismatchlimit / 100)) {
                    self::debug("Deleting {$conflicts} of {$total} records from {$tablename} that don't match {$parent} ... ");
                    $DB->execute(self::orphan_delete_sql($parent, $tablename, $fieldname, $dbfamily));
                } else {
                    if ($conflicts < $total) {
                        $percentage = round($conflicts * 100 / $total, 2);
                        if ($total < 100) {
                            $lessthan100 = "Since the total number of records is less than 100, the system is erring on the" .
                                           " side of caution. ";
                        } else {
                            $lessthan100 = '';
                        }
                        self::debug("{$conflicts}/{$total} records ({$percentage}%) from the {$fieldname} field in " .
                                    "{$tablename} don't match {$parent} ids. " .
                                    "{$lessthan100}Assuming this is not really a candidate for referential integrity.\n");
                    }
                    return false;
                }
            }
        } else {
            $DB->execute(self::orphan_delete_sql($parent, $tablename, $fieldname, $dbfamily));
        }
        return true;
    }

    /**
     * The statement that deletes the child rows whose field names no parent row; a NULL or 0 field names no parent, so
     * its row is no orphan and stays.
     *
     * MySQL and MariaDB get their multi-table DELETE with a LEFT JOIN; every other database, PostgreSQL
     * included, the NOT EXISTS form, which PostgreSQL plans as an anti-join.
     *
     * @param string $parent The parent table.
     * @param string $child The child table.
     * @param string $field The child field that holds the parent id.
     * @param string|null $dbfamily The database family; the site's when null.
     * @return string
     */
    public static function orphan_delete_sql(
        string $parent,
        string $child,
        string $field,
        ?string $dbfamily = null
    ): string {
        global $DB;

        if (($dbfamily ?? $DB->get_dbfamily()) === 'mysql') {
            return "DELETE c FROM {{$child}} c LEFT JOIN {{$parent}} p ON p.id = c.{$field}
                     WHERE p.id IS NULL AND c.{$field} <> 0";
        }
        return "DELETE FROM {{$child}} WHERE NOT EXISTS (
                    SELECT 1 FROM {{$parent}} WHERE {{$child}}.{$field} = {{$parent}}.id)
                  AND {{$child}}.{$field} <> 0";
    }

    /**
     * Try to make deletes from $parent reach $tablename through $fieldname.
     *
     * The reference is first checked against the data ({@see qualify_reference()}). On PostgreSQL an accepted
     * one becomes an ON DELETE CASCADE foreign key; on every other database it is recorded for {@see sweep()}
     * ({@see try_record_reference()}).
     *
     * @param string $parent The parent (one) table in the relationship.
     * @param string $tablename The child (many) table in the relationship.
     * @param string $fieldname The child field that may contain the parent id.
     * @param string $indexname The indexname upon which to base the constraint name.
     * @param string|null $dbfamily The database family; the site's when null.
     * @param bool $content Whether the field is one of {@see is_content_reference()}.
     *
     * @return bool Whether a relationship was added or recorded.
     */
    private static function try_add_cascade_delete(
        $parent,
        $tablename,
        $fieldname,
        $indexname,
        ?string $dbfamily = null,
        bool $content = false
    ) {
        global $DB;

        if (!self::can_foreign_key_be_added($parent, $tablename, $fieldname)) {
            self::debug("Skipping {$tablename}:{$fieldname} for {$parent} because a foreign key shold not be added.\n");
            return false;
        }

        if (!self::is_supported($dbfamily)) {
            return self::try_record_reference($parent, $tablename, $fieldname, $dbfamily, $content);
        }

        try {
            if (!self::qualify_reference($parent, $tablename, $fieldname, $dbfamily, $content)) {
                return false;
            }
            // PostgreSQL would refuse the key over a row whose field is 0; NOT VALID leaves the rows there unchecked and
            // still cascades.
            self::debug("Adding cascade delete to {$tablename}, field {$fieldname} for deletions from table {$parent} ... ");
            $DB->execute("ALTER TABLE {{$tablename}}
                       ADD CONSTRAINT c_{$indexname}
                          FOREIGN KEY ({$fieldname})
                           REFERENCES {{$parent}}(id)
                    ON DELETE CASCADE NOT VALID");
            self::add_constraint_removal_query("ALTER TABLE {{$tablename}} DROP CONSTRAINT c_{$indexname}");
            self::debug("success.\n");
            return true;
        } catch (\dml_write_exception $e) {
            if (substr($e->error, -14) == "already exists") {
                // Only the ALTER TABLE names a constraint, and c_ names are this class's own: a wash that died
                // before its shutdown function left it, so this wash drops it at the end like the ones it adds.
                self::add_constraint_removal_query("ALTER TABLE {{$tablename}} DROP CONSTRAINT c_{$indexname}");
                self::debug("already exists.\n");
                return true;
            } else {
                self::debug("failed ({$e->error}).\n");
            }
        } catch (\dml_read_exception $e) {
            // Trying to match fields of different types?
            if (substr($e->error, 0, 32) == "ERROR:  operator does not exist:") {
                self::debug("ID field from {$parent} table and {$fieldname} from {$tablename} have different data types.\n");
            } else if (substr($e->error, 0, 16) == "ERROR:  relation") {
                self::debug("{$tablename} table missing?! Perhaps there's an upgrade to be done.\n");
            } else {
                self::debug("failed ({$e->error})\n");
            }
        }
        return false;
    }

    /**
     * Check a reference and record it for {@see sweep()}, on a database that gets no foreign keys.
     *
     * A statement the database refuses (a table the schema names and the database lacks, before an upgrade) skips
     * this reference only, whatever the error: the error texts differ between databases, so none is read.
     *
     * @param string $parent The parent table.
     * @param string $tablename The child table.
     * @param string $fieldname The child field that may contain the parent id.
     * @param string|null $dbfamily The database family; the site's when null.
     * @param bool $content Whether the field is one of {@see is_content_reference()}.
     * @return bool Whether the reference was recorded.
     */
    private static function try_record_reference(
        string $parent,
        string $tablename,
        string $fieldname,
        ?string $dbfamily,
        bool $content = false
    ): bool {
        try {
            if (!self::qualify_reference($parent, $tablename, $fieldname, $dbfamily, $content)) {
                return false;
            }
        } catch (\dml_exception $e) {
            self::debug("Skipping {$tablename}.{$fieldname} for {$parent}: {$e->getMessage()}\n");
            return false;
        }
        self::$references[] = [$parent, $tablename, $fieldname];
        self::debug("Recorded {$tablename}.{$fieldname} for the sweep of deletions from {$parent}.\n");
        return true;
    }

    /**
     * Delete the rows the recorded references leave orphaned, on a database that got no foreign keys.
     *
     * {@see clean::run_wash()} calls it after each cleaner that deletes users or courses. The references go in
     * discovery order, a parent's before its children's, so the rows a reference deletes leave their own
     * children orphaned in time for the later references of the same pass. A reference earlier in the order
     * whose parent loses rows later in the pass needs another one: passes repeat until one finds nothing, at
     * most one per reference plus one. A NULL or 0 field is never swept: it names no parent.
     * A reference whose statement fails is reported and left out of the later passes. Through the wash a dry
     * run records no reference, so the sweep has nothing to count; called with recorded references it counts one
     * pass and deletes nothing. PostgreSQL records no reference, so there nothing runs. The sweep cannot tell an
     * orphan left by the cleaners from a dangling row written during the wash after the discovery: it deletes both,
     * as the foreign key would have refused the second.
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return int The rows deleted, or in a dry run the rows the first pass would delete.
     */
    public static function sweep(?string $dbfamily = null): int {
        global $DB;

        $references = self::$references;
        $dryrun = !empty(self::$options['dryrun']);
        $maxpasses = count($references) + 1;
        $total = 0;
        $pass = 0;
        do {
            $pass++;
            $found = 0;
            foreach ($references as $key => [$parent, $child, $field]) {
                try {
                    $count = $DB->count_records_sql(
                        "SELECT COUNT('x') FROM {{$child}} c LEFT JOIN {{$parent}} p ON p.id = c.{$field}
                          WHERE p.id IS NULL AND c.{$field} <> 0"
                    );
                    if (!$count) {
                        continue;
                    }
                    if ($dryrun) {
                        mtrace("Would delete {$count} rows of {$child} whose {$field} names no {$parent} row.");
                    } else {
                        $DB->execute(self::orphan_delete_sql($parent, $child, $field, $dbfamily));
                        mtrace("Deleted {$count} rows of {$child} whose {$field} names no {$parent} row.");
                    }
                    $found += $count;
                } catch (\dml_exception $e) {
                    mtrace("ERROR: could not sweep {$child}.{$field} for {$parent}: {$e->getMessage()}");
                    unset($references[$key]);
                }
            }
            $total += $found;
        } while ($found && !$dryrun && $pass < $maxpasses);

        if ($found && !$dryrun) {
            mtrace("WARNING: the sweep still deleted rows in its last pass ({$pass}); orphans may remain.");
        }
        return $total;
    }

    /**
     * Forget the discovery of an earlier wash of this process: the tables visited, the references recorded and
     * the counters. The statements {@see revert()} runs stay: they belong to the foreign keys already added.
     *
     * {@see clean::run_wash()} calls it before and after every wash; the two top-level calls of one wash
     * (user, then course) share the visited tables, so {@see execute()} never calls it.
     *
     * @return void
     */
    public static function reset(): void {
        self::$unrelated = [];
        self::$visited = [];
        self::$references = [];
        self::$depth = 0;
        self::$numindices = 0;
        self::$numcascadedeletes = 0;
    }

    /**
     * Add cascade deletes from $parent to every table with a field that looks like a reference to it,
     * then recurse into those tables. Each table is visited once per request.
     *
     * On PostgreSQL each accepted reference becomes a foreign key; elsewhere it is recorded for {@see sweep()}.
     * The candidates, their order and their check are the same on every database.
     *
     * @param string $parent The parent table to process.
     * @param \xmldb_structure|null $schema Schema of every table; null to load it, as the top-level call does.
     * @param string|null $dbfamily The database family; the site's when null.
     * @return void
     */
    public static function execute($parent = 'user', $schema = null, ?string $dbfamily = null) {
        global $DB;

        $dbfamily ??= $DB->get_dbfamily();
        $foreignkeys = self::is_supported($dbfamily);

        self::$depth++;

        // Load the schema for all tables.
        if (is_null($schema)) {
            $schema = self::get_xml_schema();
            foreach ($schema->getTables() as $table) {
                if ($table->getName() === $parent) {
                    continue;
                }
                self::$unrelated[$table->getName()] = 1;
            }
        }

        if (isset(self::$visited[$parent])) {
            self::$depth--;
            return;
        }

        self::$visited[$parent] = true;

        if (self::$options['dryrun']) {
            if ($foreignkeys) {
                self::$numindices++;
            }
        } else if ($foreignkeys) {
            self::debug(">> Setting up cascade deletion for {$parent}\n");

            // Add index.
            try {
                self::debug("Adding index to {$parent} for id ... ");
                $DB->execute("CREATE INDEX {$parent}_id ON {{$parent}} USING btree (id)");
                self::add_constraint_removal_query("DROP INDEX {$parent}_id");
                self::debug("success.\n");
            } catch (\dml_write_exception $e) {
                // We don't mind if it already exists.
                if (substr($e->error, -14) == "already exists") {
                    self::debug("already exists\n");
                } else {
                    self::debug("failed {$e->error}.\n");
                }
            }
        }

        $checks = self::get_checks_for_parent_table($parent);
        $torecurseinto = [];

        foreach ($schema->getTables() as $table) {
            $tablename = $table->getName();
            // Skip the parent table itself.
            if ($tablename == $parent) {
                continue;
            }
            $fields = $table->getFields();
            foreach ($fields as $field) {
                // Only an integer field can hold an id. MySQL and MariaDB turn a text value into a number
                // without an error ('abc' is 0, '1 - Intro' is 1), so a text column named like a reference would
                // be qualified, swept and, with a mismatch threshold of 0, emptied by the check itself;
                // PostgreSQL refuses the comparison, which only cost a failing statement. Skipped everywhere.
                if ($field->getType() != XMLDB_TYPE_INTEGER) {
                    continue;
                }
                $fieldname = $field->getName();
                $willuse = self::will_use_table($checks, $fieldname)
                    && !self::is_declared_elsewhere($parent, $table, $fieldname)
                    && self::can_foreign_key_be_added($parent, $tablename, $fieldname);
                // Asked of a field the name rule matches too: a known reference is not refused over its rows with a 0.
                $content = self::is_content_reference($parent, $table, $fieldname);

                if ($willuse || $content) {
                    self::debug(($content ? 'C ' : 'X ') . " {$parent}: {$fieldname} in {$tablename}\n");

                    unset(self::$unrelated[$tablename]);

                    $indices = $table->getIndexes();
                    $indexname = false;
                    foreach ($indices as $index) {
                        $indexfields = $index->getFields();
                        if (count($indexfields) == 1 && $indexfields[0] == $fieldname) {
                            $indexname = $index->getName();
                        }
                    }

                    if (!$indexname) {
                        // The field in the name: two content references of a table to one parent get a key each.
                        $indexname = $content ? "u_{$fieldname}" : "u_{$parent}";
                    }

                    if (self::$options['dryrun']) {
                        self::$numcascadedeletes++;
                    } else {
                        if (!self::try_add_cascade_delete($parent, $tablename, $fieldname, $indexname, $dbfamily, $content)) {
                            continue;
                        }
                    }

                    $torecurseinto[] = $tablename;
                }
            }
        }

        foreach ($torecurseinto as $tablename) {
            self::execute($tablename, $schema, $dbfamily);
        }

        self::$depth--;

        if (!self::$depth) {
            if (!empty(self::$unrelated) && self::$options['verbose']) {
                $toprint = array_keys(self::$unrelated);
                sort($toprint);
                foreach ($toprint as $table) {
                    echo "- {$table}\n";
                }
            }

            if (self::$options['dryrun'] && (self::$numindices || self::$numcascadedeletes)) {
                if ($foreignkeys) {
                    echo "Would attempt to add " . self::$numindices . " indices and " . self::$numcascadedeletes .
                         " cascade deletes flowing from table '{$parent}'.\n";
                } else {
                    echo "Would check " . self::$numcascadedeletes . " references flowing from table '{$parent}', and " .
                         "delete the rows they leave orphaned after each cleaner that deletes users or courses.\n";
                }
            }
        }
    }

    /**
     * Drop the constraints and indexes this request added, newest first.
     *
     * Registered as a shutdown function by {@see add_constraint_removal_query()}. Each statement runs on its own:
     * one that fails is logged and the others still run, so a failure never leaves the remaining ON DELETE
     * CASCADE keys in place on the washed site.
     *
     * @return int The number of statements that failed.
     */
    public static function revert() {
        global $DB;

        self::debug("Removing cascade deletions and indices that were added.\n");

        $failed = 0;
        foreach (array_reverse(self::$constraintremovalqueries) as $query) {
            try {
                $DB->execute($query);
            } catch (\dml_exception $e) {
                $failed++;
                mtrace("ERROR: could not run {$query}: {$e->getMessage()}");
            }
        }

        self::$constraintremovalqueries = [];
        return $failed;
    }

    /**
     * Does this database get the ON DELETE CASCADE foreign keys? Every other one gets {@see sweep()}.
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return bool True on PostgreSQL only, whose syntax and error texts the foreign key path reads.
     */
    public static function is_supported(?string $dbfamily = null): bool {
        global $DB;
        return ($dbfamily ?? $DB->get_dbfamily()) === 'postgres';
    }
}
