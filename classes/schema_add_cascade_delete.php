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
 * field references user.id), adds them as ON DELETE CASCADE foreign keys for the wash, and drops them
 * again at shutdown. The index statements and the error-text checks are PostgreSQL syntax.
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
     * For example competency_usercomp.grade is the competency's own grade, not a grade_grades id. Not exhaustive.
     */
    protected const NOT_FOREIGN_KEYS = [
        'grade_grades' => [
            'competency_usercomp' => ['grade' => 1],
            'competency_usercompcourse' => ['grade' => 1],
            'competency_usercompplan' => ['grade' => 1],
            'competency_evidence' => ['grade' => 1],
        ],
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
            case 'grade_grades':
                $checks[] = 'grade';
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
     * Try to add a cascade delete.
     *
     * Child rows whose field matches no parent id would make the foreign key fail, so they are deleted
     * first, under the mismatch_threshold setting (a percentage, default 5): with a threshold, orphans
     * are deleted only when the table has more than 100 rows and the orphans are under the threshold,
     * otherwise the field is not treated as a reference; with a threshold of 0, orphans are always deleted.
     *
     * @param string $parent The parent (one) table in the relationship.
     * @param string $tablename The child (many) table in the relationship.
     * @param string $fieldname The child field that may contain the parent id.
     * @param string $indexname The indexname upon which to base the constraint name.
     *
     * @return bool Whether a relationship was added.
     */
    private static function try_add_cascade_delete($parent, $tablename, $fieldname, $indexname) {
        global $DB;

        if (!self::can_foreign_key_be_added($parent, $tablename, $fieldname)) {
            self::debug("Skipping {$tablename}:{$fieldname} for {$parent} because a foreign key shold not be added.\n");
            return false;
        }

        try {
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
                        $DB->execute(
                            "DELETE FROM {{$tablename}} WHERE NOT EXISTS (
                        SELECT 1 FROM {{$parent}} WHERE {{$tablename}}.{$fieldname} = {{$parent}}.id)"
                        );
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
                $DB->execute(
                    "DELETE FROM {{$tablename}} WHERE NOT EXISTS (
                        SELECT 1 FROM {{$parent}} WHERE {{$tablename}}.{$fieldname} = {{$parent}}.id)"
                );
            }
            self::debug("Adding cascade delete to {$tablename}, field {$fieldname} for deletions from table {$parent} ... ");
            $DB->execute("ALTER TABLE {{$tablename}}
                       ADD CONSTRAINT c_{$indexname}
                          FOREIGN KEY ({$fieldname})
                           REFERENCES {{$parent}}(id)
                    ON DELETE CASCADE");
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
     * Add cascade deletes from $parent to every table with a field that looks like a reference to it,
     * then recurse into those tables. Each table is visited once per request.
     *
     * @param string $parent The parent table to process.
     * @param \xmldb_structure|null $schema Schema of every table; null to load it, as the top-level call does.
     * @return void
     */
    public static function execute($parent = 'user', $schema = null) {
        static $visited = [];
        global $DB;

        // The index statements and the error-text checks are PostgreSQL's; elsewhere the cleaners delete
        // without the cascade, row by row.
        if (is_null($schema) && !self::is_supported()) {
            mtrace("Cascade deletes are added on PostgreSQL only; skipped on {$DB->get_dbfamily()}.");
            return;
        }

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

        if (isset($visited[$parent])) {
            self::$depth--;
            return;
        }

        $visited[$parent] = true;

        if (self::$options['dryrun']) {
            self::$numindices++;
        } else {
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
                $fieldname = $field->getName();
                $willuse = self::will_use_table($checks, $fieldname);

                if ($willuse) {
                    self::debug(($willuse ? 'X ' : '  ') . " {$parent}: {$fieldname} in {$tablename}\n");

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
                        $indexname = "u_{$parent}";
                    }

                    if (self::$options['dryrun']) {
                        self::$numcascadedeletes++;
                    } else {
                        if (!self::try_add_cascade_delete($parent, $tablename, $fieldname, $indexname)) {
                            continue;
                        }
                    }

                    $torecurseinto[] = $tablename;
                }
            }
        }

        foreach ($torecurseinto as $tablename) {
            self::execute($tablename, $schema);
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
                echo "Would attempt to add " . self::$numindices . " indices and " . self::$numcascadedeletes .
                     " cascade deletes flowing from table '{$parent}'.\n";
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
     * Does this database get the cascade deletes?
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return bool True on PostgreSQL only, whose syntax and error texts the class reads.
     */
    public static function is_supported(?string $dbfamily = null): bool {
        global $DB;
        return ($dbfamily ?? $DB->get_dbfamily()) === 'postgres';
    }

    /**
     * The warning that deleting courses or users leaves their dependent rows on this database, or null where the
     * cascade deletes remove them. Printed by a wash running a cleaner that needs them, and on those cleaners'
     * settings pages.
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return string|null
     */
    public static function unsupported_warning(?string $dbfamily = null): ?string {
        global $DB;
        $dbfamily ??= $DB->get_dbfamily();
        return self::is_supported($dbfamily) ? null : get_string('cascadeunsupported', 'local_datacleaner', $dbfamily);
    }
}
