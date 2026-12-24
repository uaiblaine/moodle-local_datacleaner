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
use cleaner_datacleanercascadeprobe\clean as cascadeprobe;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The cascade deletes: the foreign keys PostgreSQL gets, the orphan sweep every other database gets, and their removal.
 *
 * The references are discovered in tables of the test's own (dctest_*), so that no test adds a foreign key to a
 * core table of the PHPUnit site.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schema_add_cascade_delete::class)]
#[CoversClass(clean::class)]
final class cascade_delete_test extends advanced_testcase {
    /** @var string A family with neither PostgreSQL's foreign keys nor MySQL's own delete: the portable sweep. */
    const PORTABLE = 'mssql';

    /** @var array Test tables, children after their parents: name => [integer fields, char fields]. */
    const TABLES = [
        'dctest_pa' => [[], []],
        'dctest_pb' => [[], []],
        'dctest_kid' => [['dctest_paid'], []],
        'dctest_grand' => [['dctest_kidid'], []],
        'dctest_loose' => [['dctest_paid'], []],
        'dctest_text' => [[], ['dctest_paid']],
        'dctest_x' => [['dctest_paid', 'dctest_pbid'], []],
        'dctest_y' => [['dctest_xid'], []],
    ];

    /**
     * Create the test tables and forget any discovery an earlier test made.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest(true);
        require_once(__DIR__ . '/../fixtures/cascade_probe_cleaner.php');
        $this->reset_cascade_state();
        clean::set_options(['dryrun' => false, 'verbose' => false]);

        $dbman = $DB->get_manager();
        foreach (array_keys(self::TABLES) as $name) {
            $table = $this->table($name);
            if ($dbman->table_exists($table)) {
                $dbman->drop_table($table);
            }
            $dbman->create_table($table);
        }
    }

    /**
     * Drop what PostgreSQL got and the test tables, children first.
     */
    protected function tearDown(): void {
        global $DB;
        ob_start();
        schema_add_cascade_delete::revert();
        ob_end_clean();

        $dbman = $DB->get_manager();
        foreach (array_reverse(array_keys(self::TABLES)) as $name) {
            $table = new \xmldb_table($name);
            if ($dbman->table_exists($table)) {
                $dbman->drop_table($table);
            }
        }
        $this->reset_cascade_state();
        clean::set_options(['dryrun' => false, 'verbose' => false]);
        parent::tearDown();
    }

    /**
     * Put every static of the cascade class back to its default, as in a new process.
     */
    private function reset_cascade_state(): void {
        $defaults = [
            'constraintremovalqueries' => [],
            'unrelated' => [],
            'depth' => 0,
            'numindices' => 0,
            'numcascadedeletes' => 0,
            'visited' => [],
            'references' => [],
        ];
        foreach ($defaults as $name => $value) {
            $this->set_static($name, $value);
        }
    }

    /**
     * Set a static property of the cascade class.
     *
     * @param string $name Property name.
     * @param mixed $value New value.
     */
    private function set_static(string $name, mixed $value): void {
        $property = new \ReflectionProperty(schema_add_cascade_delete::class, $name);
        $property->setValue(null, $value);
    }

    /**
     * The references recorded for the sweep.
     *
     * @return array
     */
    private function references(): array {
        return (new \ReflectionProperty(schema_add_cascade_delete::class, 'references'))->getValue();
    }

    /**
     * The XMLDB definition of a test table: id, a name and the fields of {@see TABLES}.
     *
     * @param string $name Table name.
     * @return \xmldb_table
     */
    private function table(string $name): \xmldb_table {
        [$ints, $chars] = self::TABLES[$name];
        $table = new \xmldb_table($name);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('name', XMLDB_TYPE_CHAR, '20', null, null, null, null);
        foreach ($ints as $field) {
            $table->add_field($field, XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        }
        foreach ($chars as $field) {
            $table->add_field($field, XMLDB_TYPE_CHAR, '20', null, null, null, null);
        }
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        return $table;
    }

    /**
     * Run the discovery from $parent over the named test tables only, and return what it printed.
     *
     * @param string[] $names The tables of the schema, in this order.
     * @param string $parent The parent table to start from.
     * @param string|null $dbfamily The database family; the site's when null.
     * @return string
     */
    private function discover(array $names, string $parent, ?string $dbfamily): string {
        $schema = new \xmldb_structure('dctest');
        foreach ($names as $name) {
            $schema->addTable($this->table($name));
        }
        ob_start();
        try {
            schema_add_cascade_delete::execute($parent, $schema, $dbfamily);
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * Run the sweep and return the rows it counted, with what it printed.
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return array [int rows, string output]
     */
    private function sweep(?string $dbfamily): array {
        ob_start();
        try {
            $rows = schema_add_cascade_delete::sweep($dbfamily);
        } finally {
            $output = ob_get_clean();
        }
        return [$rows, $output];
    }

    /**
     * Insert a row into a test table.
     *
     * @param string $table Table name.
     * @param array $fields Field values.
     * @return int The new id.
     */
    private function row(string $table, array $fields = []): int {
        global $DB;
        return (int) $DB->insert_record($table, (object) ($fields + ['name' => 'r']));
    }

    /**
     * The number of foreign keys of a test table.
     *
     * @param string $table Table name, without the prefix.
     * @return int
     */
    private function foreign_keys(string $table): int {
        global $CFG, $DB;
        return $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM information_schema.table_constraints
              WHERE table_name = :tablename AND constraint_type = 'FOREIGN KEY'",
            ['tablename' => $CFG->prefix . $table]
        );
    }

    /**
     * Two parents, each with a child and a grandchild.
     *
     * @return array Ids: [pa1, pa2, kid1, kid2, grand1, grand2].
     */
    private function family_tree(): array {
        $pa1 = $this->row('dctest_pa');
        $pa2 = $this->row('dctest_pa');
        $kid1 = $this->row('dctest_kid', ['dctest_paid' => $pa1]);
        $kid2 = $this->row('dctest_kid', ['dctest_paid' => $pa2]);
        $grand1 = $this->row('dctest_grand', ['dctest_kidid' => $kid1]);
        $grand2 = $this->row('dctest_grand', ['dctest_kidid' => $kid2]);
        return [$pa1, $pa2, $kid1, $kid2, $grand1, $grand2];
    }

    /**
     * A removal statement that fails is logged and the others still run.
     */
    public function test_revert_runs_every_statement(): void {
        global $DB;
        set_config('dcrevert', 'before', 'local_datacleaner');

        // Newest first: the failing statement runs before the update.
        $this->set_static('constraintremovalqueries', [
            "UPDATE {config_plugins} SET value = 'after' WHERE plugin = 'local_datacleaner' AND name = 'dcrevert'",
            'DROP INDEX dc_no_such_index_for_this_test',
        ]);
        ob_start();
        $failed = schema_add_cascade_delete::revert();
        $output = ob_get_clean();

        $this->assertSame(1, $failed);
        $this->assertStringContainsString('ERROR: could not run DROP INDEX dc_no_such_index_for_this_test', $output);
        $this->assertSame(
            'after',
            $DB->get_field('config_plugins', 'value', ['plugin' => 'local_datacleaner', 'name' => 'dcrevert'])
        );

        // The queue is emptied: a second call runs nothing.
        $this->assertSame(0, schema_add_cascade_delete::revert());
    }

    /**
     * Only PostgreSQL gets the foreign keys.
     */
    public function test_is_supported_on_postgres_only(): void {
        $this->assertTrue(schema_add_cascade_delete::is_supported('postgres'));
        foreach (['mysql', 'mssql', 'oracle'] as $family) {
            $this->assertFalse(schema_add_cascade_delete::is_supported($family));
        }
    }

    /**
     * PostgreSQL gets ON DELETE CASCADE foreign keys down to the grandchild, and nothing is recorded for a sweep.
     */
    public function test_postgres_adds_foreign_keys_and_records_nothing(): void {
        global $DB;
        if ($DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('The foreign keys are added on PostgreSQL only.');
        }
        [$pa1, , $kid1, $kid2, $grand1, $grand2] = $this->family_tree();

        $this->discover(['dctest_pa', 'dctest_kid', 'dctest_grand'], 'dctest_pa', null);

        $this->assertSame([], $this->references());
        $this->assertSame(1, $this->foreign_keys('dctest_kid'));
        $this->assertSame(1, $this->foreign_keys('dctest_grand'));

        // The database itself removes the dependents, at the delete.
        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertFalse($DB->record_exists('dctest_grand', ['id' => $grand1]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid2]));
        $this->assertTrue($DB->record_exists('dctest_grand', ['id' => $grand2]));

        // Nothing is left for a sweep to do there.
        [$rows] = $this->sweep(null);
        $this->assertSame(0, $rows);
    }

    /**
     * Elsewhere the same references are recorded in discovery order, no foreign key is added, and the sweep
     * removes the child and the grandchild of a deleted parent.
     */
    public function test_portable_records_references_and_sweeps_two_levels(): void {
        global $DB;
        [$pa1, , $kid1, $kid2, $grand1, $grand2] = $this->family_tree();

        $this->discover(['dctest_pa', 'dctest_kid', 'dctest_grand'], 'dctest_pa', self::PORTABLE);

        $this->assertSame([
            ['dctest_pa', 'dctest_kid', 'dctest_paid'],
            ['dctest_kid', 'dctest_grand', 'dctest_kidid'],
        ], $this->references());
        $this->assertSame(0, $this->foreign_keys('dctest_kid'));
        $this->assertSame(0, $this->foreign_keys('dctest_grand'));

        // Without a foreign key the delete leaves the dependents until the sweep.
        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid1]));

        [$rows, $output] = $this->sweep(self::PORTABLE);

        $this->assertSame(2, $rows);
        $this->assertStringContainsString('Deleted 1 rows of dctest_kid', $output);
        $this->assertStringContainsString('Deleted 1 rows of dctest_grand', $output);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertFalse($DB->record_exists('dctest_grand', ['id' => $grand1]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid2]));
        $this->assertTrue($DB->record_exists('dctest_grand', ['id' => $grand2]));
    }

    /**
     * On MySQL and MariaDB the site's own family takes the multi-table delete: no foreign key, the dependents of
     * a deleted parent go down to the grandchild, and an empty reference stays.
     */
    public function test_mysql_sweep(): void {
        global $DB;
        if ($DB->get_dbfamily() !== 'mysql') {
            $this->markTestSkipped('The multi-table delete runs on MySQL and MariaDB only.');
        }
        [$pa1, , $kid1, $kid2, $grand1, $grand2] = $this->family_tree();

        $this->discover(['dctest_pa', 'dctest_kid', 'dctest_grand'], 'dctest_pa', null);
        $this->assertCount(2, $this->references());
        $this->assertSame(0, $this->foreign_keys('dctest_kid'));

        $empty = $this->row('dctest_kid', ['dctest_paid' => null]);
        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        [$rows] = $this->sweep(null);

        $this->assertSame(2, $rows);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertFalse($DB->record_exists('dctest_grand', ['id' => $grand1]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid2]));
        $this->assertTrue($DB->record_exists('dctest_grand', ['id' => $grand2]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $empty]));
    }

    /**
     * An empty (NULL) reference is not an orphan, as a foreign key never deletes it; a dangling one is.
     */
    public function test_null_reference_is_kept(): void {
        global $DB;
        $this->family_tree();
        $this->discover(['dctest_pa', 'dctest_kid'], 'dctest_pa', self::PORTABLE);

        $empty = $this->row('dctest_kid', ['dctest_paid' => null]);
        $dangling = $this->row('dctest_kid', ['dctest_paid' => 999999]);
        [$rows] = $this->sweep(self::PORTABLE);

        $this->assertSame(1, $rows);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $dangling]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $empty]));
    }

    /**
     * A field whose values mostly match no parent is not taken for a reference: it is not recorded, and neither
     * its old orphans nor the rows of a deleted parent are swept.
     */
    public function test_rejected_reference_is_never_swept(): void {
        global $DB;
        [$pa1, , $kid1] = $this->family_tree();
        $rows = [];
        for ($i = 0; $i < 150; $i++) {
            $rows[] = (object) ['name' => 'l', 'dctest_paid' => $i < 100 ? 999999 : $pa1];
        }
        $DB->insert_records('dctest_loose', $rows);

        $this->discover(['dctest_pa', 'dctest_kid', 'dctest_loose'], 'dctest_pa', self::PORTABLE);
        $this->assertSame([['dctest_pa', 'dctest_kid', 'dctest_paid']], $this->references());
        $this->assertSame(150, $DB->count_records('dctest_loose'));

        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        $this->sweep(self::PORTABLE);

        // The control: the accepted reference is swept.
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertSame(150, $DB->count_records('dctest_loose'));
    }

    /**
     * A statement the database refuses while checking a reference (here the schema names a table the database
     * lacks, as before an upgrade) skips that reference only: the discovery goes on and records the next one.
     */
    public function test_refused_statement_skips_reference(): void {
        global $DB;
        $this->family_tree();
        $DB->get_manager()->drop_table(new \xmldb_table('dctest_x'));

        $this->discover(['dctest_pa', 'dctest_x', 'dctest_kid'], 'dctest_pa', self::PORTABLE);

        $this->assertSame([['dctest_pa', 'dctest_kid', 'dctest_paid']], $this->references());
    }

    /**
     * A row orphaned by a reference later in the order is found by another pass: x is reached from pa first
     * (pa -> x, x -> y), then from pb (pb -> x), so deleting pb orphans y only after x -> y was swept once.
     */
    public function test_late_orphan_found_by_another_pass(): void {
        global $DB;
        $pa = $this->row('dctest_pa');
        $pb = $this->row('dctest_pb');
        $x = $this->row('dctest_x', ['dctest_paid' => $pa, 'dctest_pbid' => $pb]);
        $y = $this->row('dctest_y', ['dctest_xid' => $x]);

        $names = ['dctest_pa', 'dctest_pb', 'dctest_x', 'dctest_y'];
        $this->discover($names, 'dctest_pa', self::PORTABLE);
        $this->discover($names, 'dctest_pb', self::PORTABLE);
        $this->assertSame([
            ['dctest_pa', 'dctest_x', 'dctest_paid'],
            ['dctest_x', 'dctest_y', 'dctest_xid'],
            ['dctest_pb', 'dctest_x', 'dctest_pbid'],
        ], $this->references());

        $DB->delete_records('dctest_pb', ['id' => $pb]);
        [$rows] = $this->sweep(self::PORTABLE);

        $this->assertSame(2, $rows);
        $this->assertFalse($DB->record_exists('dctest_x', ['id' => $x]));
        $this->assertFalse($DB->record_exists('dctest_y', ['id' => $y]));
    }

    /**
     * A dry run of the sweep counts and deletes nothing; the same sweep for real deletes.
     */
    public function test_dry_run_sweep_deletes_nothing(): void {
        global $DB;
        [$pa1, , $kid1, , $grand1] = $this->family_tree();
        $this->discover(['dctest_pa', 'dctest_kid', 'dctest_grand'], 'dctest_pa', self::PORTABLE);
        $DB->delete_records('dctest_pa', ['id' => $pa1]);

        clean::set_options(['dryrun' => true]);
        [$rows, $output] = $this->sweep(self::PORTABLE);

        $this->assertSame(1, $rows);
        $this->assertStringContainsString('Would delete 1 rows of dctest_kid', $output);
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertTrue($DB->record_exists('dctest_grand', ['id' => $grand1]));

        // The control: the real run deletes them.
        clean::set_options(['dryrun' => false]);
        [$rows] = $this->sweep(self::PORTABLE);
        $this->assertSame(2, $rows);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertFalse($DB->record_exists('dctest_grand', ['id' => $grand1]));
    }

    /**
     * A dry run of the discovery neither deletes old orphans nor records a reference; it counts the candidates.
     */
    public function test_dry_run_discovery_records_nothing(): void {
        global $DB;
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $this->family_tree();
        $orphan = $this->row('dctest_kid', ['dctest_paid' => 999999]);
        $names = ['dctest_pa', 'dctest_kid', 'dctest_grand'];

        clean::set_options(['dryrun' => true]);
        $output = $this->discover($names, 'dctest_pa', self::PORTABLE);

        $this->assertStringContainsString('Would check 2 references', $output);
        $this->assertSame([], $this->references());
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $orphan]));

        // The control: the real discovery, with a threshold of 0, deletes the old orphan and records.
        $this->reset_cascade_state();
        clean::set_options(['dryrun' => false]);
        $this->discover($names, 'dctest_pa', self::PORTABLE);
        $this->assertCount(2, $this->references());
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $orphan]));
    }

    /**
     * Run the discovery from grade_grades over the real grade_grades and assign tables, and return what it printed.
     *
     * @param string|null $dbfamily The database family; the site's when null.
     * @return string
     */
    private function discover_gradebook(?string $dbfamily): string {
        global $DB;
        $installed = $DB->get_manager()->get_install_xml_schema();
        $schema = new \xmldb_structure('dctest');
        $schema->addTable($installed->getTable('grade_grades'));
        $schema->addTable($installed->getTable('assign'));
        ob_start();
        try {
            schema_add_cascade_delete::execute('grade_grades', $schema, $dbfamily);
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * An assignment whose maximum grade equals the id of a grade_grades row.
     *
     * @return array [int grade_grades id, int assign id]
     */
    private function assign_sharing_a_grade_id(): array {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $item = $DB->get_record('grade_items', ['courseid' => $course->id, 'itemmodule' => 'assign'], '*', MUST_EXIST);
        $gradeid = (int) $DB->insert_record('grade_grades', (object) ['itemid' => $item->id, 'userid' => $user->id]);
        $DB->set_field('assign', 'grade', $gradeid, ['id' => $assign->id]);
        return [$gradeid, (int) $assign->id];
    }

    /**
     * A field named grade is not a reference to grade_grades: assign.grade is the maximum grade. The row of an
     * assignment whose maximum grade equals the id of a deleted grade survives the sweep.
     */
    public function test_grade_field_is_not_a_reference_to_grade_grades(): void {
        global $DB;
        [$gradeid, $assignid] = $this->assign_sharing_a_grade_id();

        $this->discover_gradebook(self::PORTABLE);

        $this->assertNotContains(['grade_grades', 'assign', 'grade'], $this->references());
        $DB->delete_records('grade_grades', ['id' => $gradeid]);
        $this->sweep(self::PORTABLE);
        $this->assertTrue($DB->record_exists('assign', ['id' => $assignid]));
    }

    /**
     * On PostgreSQL no foreign key goes on assign.grade, so deleting the grade deletes no assignment.
     */
    public function test_postgres_adds_no_foreign_key_on_assign_grade(): void {
        global $DB;
        if ($DB->get_dbfamily() !== 'postgres') {
            $this->markTestSkipped('The foreign keys are added on PostgreSQL only.');
        }
        [$gradeid, $assignid] = $this->assign_sharing_a_grade_id();

        $this->discover_gradebook(null);

        $this->assertSame(0, $this->foreign_keys('assign'));
        $DB->delete_records('grade_grades', ['id' => $gradeid]);
        $this->assertTrue($DB->record_exists('assign', ['id' => $assignid]));
    }

    /**
     * A reference whose statements fail is reported and dropped; the other references are still swept.
     */
    public function test_sweep_error_skips_reference(): void {
        global $DB;
        [$pa1, , $kid1] = $this->family_tree();
        $this->set_static('references', [
            ['dctest_pa', 'dctest_no_such_table', 'dctest_paid'],
            ['dctest_pa', 'dctest_kid', 'dctest_paid'],
        ]);
        $DB->delete_records('dctest_pa', ['id' => $pa1]);

        [$rows, $output] = $this->sweep(self::PORTABLE);

        $this->assertSame(1, $rows);
        $this->assertStringContainsString('ERROR: could not sweep dctest_no_such_table', $output);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
    }

    /**
     * Run the wash over the probe cleaner, which has a callback run in its execute(), and return nothing.
     *
     * The wash discovers the core references first, as a real one does (tearDown reverts what PostgreSQL got).
     *
     * @param callable|null $before Called in the cleaner's execute(), once the discovery is done.
     */
    private function run_probe_wash(?callable $before): void {
        cascadeprobe::$before = $before;
        try {
            $this->run_wash_of('datacleanercascadeprobe');
        } finally {
            cascadeprobe::$before = null;
        }
    }

    /**
     * Run a real wash of one cleaner on a site the safety checks pass, without its output.
     *
     * @param string $cleaner The cleaner's name.
     */
    private function run_wash_of(string $cleaner): void {
        global $CFG;

        set_config('original_wwwroot', base64_encode('https://prod.example.com'));
        $CFG->config_php_settings[lib::FLAG_KEY] = true;
        if (file_exists("{$CFG->dataroot}/datacleaner/clean.log")) {
            unlink("{$CFG->dataroot}/datacleaner/clean.log");
        }

        ob_start();
        try {
            clean::run_wash([(object) ['name' => $cleaner, 'sortorder' => 10]], []);
        } finally {
            ob_end_clean();
            // A real run logs its context through debugging(), which this test does not assert.
            $this->resetDebugging();
            clean::set_options(['force' => false, 'reset' => false]);
        }
    }

    /**
     * The wash sweeps after a cleaner that needs the cascade deletes, through run_wash() itself.
     */
    public function test_run_wash_sweeps_after_a_cascade_cleaner(): void {
        global $DB;
        [$pa1, , $kid1, $kid2] = $this->family_tree();

        cascadeprobe::$table = 'dctest_pa';
        cascadeprobe::$id = $pa1;
        // The discovery covers the core tables only, so the test's reference is recorded as the discovery would.
        $this->run_probe_wash(function (): void {
            $this->set_static('references', [['dctest_pa', 'dctest_kid', 'dctest_paid']]);
        });

        $this->assertFalse($DB->record_exists('dctest_pa', ['id' => $pa1]));
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid2]));
    }

    /**
     * A wash starts from an empty discovery: what an earlier wash of this process left is gone before the cleaners
     * run, and the wash leaves nothing behind either.
     */
    public function test_run_wash_resets_the_discovery_state(): void {
        [$pa1] = $this->family_tree();
        cascadeprobe::$table = 'dctest_pa';
        cascadeprobe::$id = $pa1;

        // The state of an earlier wash: core discovered (visited) with a reference recorded.
        $this->set_static('visited', ['user' => true, 'course' => true]);
        $this->set_static('references', [['stale_parent', 'stale_child', 'stale_field']]);

        $seen = null;
        $this->run_probe_wash(function () use (&$seen): void {
            $seen = $this->references();
            $this->set_static('references', [['dctest_pa', 'dctest_kid', 'dctest_paid']]);
        });

        // The start reset: the stale reference is gone, and the core discovery ran again (it was visited).
        $this->assertNotContains(['stale_parent', 'stale_child', 'stale_field'], $seen);
        // The finally reset: the reference of this wash does not outlive it.
        $this->assertSame([], $this->references());
        $this->assertSame([], (new \ReflectionProperty(schema_add_cascade_delete::class, 'visited'))->getValue());
    }

    /**
     * A field that is not an integer is never a reference, on any family: a text value that coerces to an id
     * (MySQL reads '1 - Intro' as 1) would be qualified, swept, and with a threshold of 0 emptied by the check.
     * The discovery does not even try it: nothing about the field is printed or queried.
     */
    public function test_text_field_named_like_a_reference_is_never_checked(): void {
        global $DB;
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        [$pa1, , $kid1] = $this->family_tree();
        $text1 = $this->row('dctest_text', ['dctest_paid' => (string) $pa1]);
        $text2 = $this->row('dctest_text', ['dctest_paid' => '999999 - Intro']);
        clean::set_options(['dryrun' => false, 'verbose' => true]);

        $output = $this->discover(['dctest_pa', 'dctest_text', 'dctest_kid'], 'dctest_pa', self::PORTABLE);

        $this->assertStringNotContainsString('dctest_text', $output);
        $this->assertSame([['dctest_pa', 'dctest_kid', 'dctest_paid']], $this->references());
        $this->assertTrue($DB->record_exists('dctest_text', ['id' => $text1]));
        $this->assertTrue($DB->record_exists('dctest_text', ['id' => $text2]));
        // The control: the integer field of the same name is checked and recorded.
        $this->assertStringContainsString('dctest_kid', $output);
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $kid1]));
    }

    /**
     * Every static of the discovery goes back to its default, and the removal statements stay: revert() owns them.
     */
    public function test_reset_clears_the_discovery_state_and_keeps_the_removals(): void {
        $this->set_static('constraintremovalqueries', ['DROP INDEX x']);
        $this->set_static('unrelated', ['t' => 1]);
        $this->set_static('visited', ['user' => true]);
        $this->set_static('references', [['a', 'b', 'c']]);
        $this->set_static('depth', 2);
        $this->set_static('numindices', 3);
        $this->set_static('numcascadedeletes', 4);

        schema_add_cascade_delete::reset();

        foreach (['unrelated', 'visited', 'references'] as $name) {
            $this->assertSame([], (new \ReflectionProperty(schema_add_cascade_delete::class, $name))->getValue(), $name);
        }
        foreach (['depth', 'numindices', 'numcascadedeletes'] as $name) {
            $this->assertSame(0, (new \ReflectionProperty(schema_add_cascade_delete::class, $name))->getValue(), $name);
        }
        $this->assertSame(
            ['DROP INDEX x'],
            (new \ReflectionProperty(schema_add_cascade_delete::class, 'constraintremovalqueries'))->getValue()
        );
    }

    /**
     * A dry run followed by the real discovery in one process: without a reset the dry run's visited tables
     * leave the real one with nothing to record.
     */
    public function test_discovery_after_a_dry_run_records_again_once_reset(): void {
        $this->family_tree();
        $names = ['dctest_pa', 'dctest_kid', 'dctest_grand'];

        clean::set_options(['dryrun' => true]);
        $this->discover($names, 'dctest_pa', self::PORTABLE);
        clean::set_options(['dryrun' => false]);
        // Still the same process state: the tables are visited, so nothing is recorded.
        $this->discover($names, 'dctest_pa', self::PORTABLE);
        $this->assertSame([], $this->references());

        schema_add_cascade_delete::reset();
        $this->discover($names, 'dctest_pa', self::PORTABLE);
        $this->assertCount(2, $this->references());
    }

    /**
     * The two top-level calls of a wash (user, then course) share what the first visited: a table reached from both
     * is processed once.
     */
    public function test_top_level_calls_share_the_visited_tables(): void {
        $this->family_tree();
        $names = ['dctest_pa', 'dctest_pb', 'dctest_x', 'dctest_y'];

        $this->discover($names, 'dctest_pa', self::PORTABLE);
        $this->discover($names, 'dctest_pb', self::PORTABLE);

        // Y hangs from x, which pa reached first; pb adds its own reference to x but does not walk x again.
        $this->assertSame([
            ['dctest_pa', 'dctest_x', 'dctest_paid'],
            ['dctest_x', 'dctest_y', 'dctest_xid'],
            ['dctest_pb', 'dctest_x', 'dctest_pbid'],
        ], $this->references());
    }

    /**
     * Run the discovery from the course over the named core tables, recording references on every database.
     *
     * @param string[] $names Core tables.
     * @param string $parent The parent to start from.
     */
    private function discover_core(array $names, string $parent): void {
        $all = (new \ReflectionMethod(schema_add_cascade_delete::class, 'get_xml_schema'))->invoke(null);
        $schema = new \xmldb_structure('dccore');
        foreach ($names as $name) {
            $table = clone($all->getTable($name));
            $table->setPrevious(null);
            $table->setNext(null);
            $schema->addTable($table);
        }
        ob_start();
        try {
            schema_add_cascade_delete::execute($parent, $schema, self::PORTABLE);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Deleting an old course takes its page and its feedback, and not the quiz slots, lessons and lesson answers of the
     * kept course whose page number, switch or lesson page id happens to equal the deleted activity's id.
     */
    public function test_deleted_course_keeps_what_only_shares_a_number(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $old = $generator->create_course();
        $kept = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $old->id]);
        // The first feedback of a site has the id that lesson.feedback holds by default.
        $feedback = $DB->get_record(
            'feedback',
            ['id' => $generator->create_module('feedback', ['course' => $old->id])->id],
            '*',
            MUST_EXIST
        );
        $DB->delete_records('feedback', ['id' => $feedback->id]);
        $feedback->id = 1;
        $DB->import_record('feedback', $feedback);
        $quiz = $generator->create_module('quiz', ['course' => $kept->id]);
        $oldquiz = $generator->create_module('quiz', ['course' => $old->id]);
        $lesson = $generator->create_module('lesson', ['course' => $kept->id]);
        $slot = fn(int $quizid) => (int) $DB->insert_record('quiz_slots', (object) [
            'slot' => 1, 'quizid' => $quizid, 'page' => $page->id, 'maxmark' => 1, 'requireprevious' => 0,
        ]);
        $keptslot = $slot($quiz->id);
        $oldslot = $slot($oldquiz->id);
        $DB->set_field('lesson', 'feedback', $feedback->id, ['id' => $lesson->id]);
        $lessonpage = (int) $DB->insert_record('lesson_pages', (object) [
            'lessonid' => $lesson->id, 'title' => 'x', 'contents' => 'x',
        ]);
        // The answer's page id is the deleted mod_page's: the two tables number their rows on their own.
        $answer = (int) $DB->insert_record('lesson_answers', (object) ['lessonid' => $lesson->id, 'pageid' => $page->id]);

        $this->discover_core(
            ['course', 'page', 'feedback', 'quiz', 'quiz_slots', 'lesson', 'lesson_pages', 'lesson_answers'],
            'course'
        );
        $DB->delete_records('course', ['id' => $old->id]);
        $this->sweep(self::PORTABLE);

        // Control: the old course's own rows went, the slot of its quiz among them.
        $this->assertFalse($DB->record_exists('page', ['id' => $page->id]));
        $this->assertFalse($DB->record_exists('feedback', ['id' => $feedback->id]));
        $this->assertFalse($DB->record_exists('quiz_slots', ['id' => $oldslot]));
        $this->assertTrue($DB->record_exists('quiz_slots', ['id' => $keptslot]));
        $this->assertTrue($DB->record_exists('lesson', ['id' => $lesson->id]));
        $this->assertTrue($DB->record_exists('lesson_pages', ['id' => $lessonpage]));
        $this->assertTrue($DB->record_exists('lesson_answers', ['id' => $answer]));
    }

    /**
     * What a deleted user wrote goes with the row it hangs off: the essay, the database entry's text and the feedback answer.
     * The kept user's stay, and so does a row whose reference is 0, on a small table where the check against the data would have
     * refused the reference.
     */
    public function test_deleted_user_loses_the_text_they_wrote(): void {
        global $DB;
        $deleted = $this->getDataGenerator()->create_user();
        $kept = $this->getDataGenerator()->create_user();
        $now = time();
        $rows = [];
        foreach (['deleted' => $deleted, 'kept' => $kept] as $whose => $user) {
            $submission = $DB->insert_record('assign_submission', (object) [
                'assignment' => 1, 'userid' => $user->id, 'timecreated' => $now, 'timemodified' => $now, 'status' => 'submitted',
            ]);
            $rows[$whose]['assignsubmission_onlinetext'] = $DB->insert_record('assignsubmission_onlinetext', (object) [
                'assignment' => 1, 'submission' => $submission, 'onlinetext' => 'essay', 'onlineformat' => 1,
            ]);
            $record = $DB->insert_record('data_records', (object) [
                'userid' => $user->id, 'dataid' => 1, 'timecreated' => $now, 'timemodified' => $now,
            ]);
            $rows[$whose]['data_content'] = $DB->insert_record('data_content', (object) [
                'fieldid' => 1, 'recordid' => $record, 'content' => 'x',
            ]);
            $completed = $DB->insert_record('feedback_completed', (object) ['feedback' => 1, 'userid' => $user->id]);
            $rows[$whose]['feedback_value'] = $DB->insert_record('feedback_value', (object) [
                'item' => 0, 'completed' => $completed, 'value' => 'x',
            ]);
        }
        $unnamed = $DB->insert_record('data_content', (object) ['fieldid' => 1, 'recordid' => 0, 'content' => 'x']);

        $this->discover_core([
            'user', 'assign_submission', 'assignsubmission_onlinetext', 'data_records', 'data_content', 'feedback_completed',
            'feedback_value',
        ], 'user');
        $DB->delete_records('user', ['id' => $deleted->id]);
        $this->sweep(self::PORTABLE);

        foreach ($rows['kept'] as $table => $id) {
            $this->assertTrue($DB->record_exists($table, ['id' => $id]), "{$table} of the kept user");
        }
        foreach ($rows['deleted'] as $table => $id) {
            $this->assertFalse($DB->record_exists($table, ['id' => $id]), "{$table} of the deleted user");
        }
        $this->assertTrue($DB->record_exists('data_content', ['id' => $unnamed]));
    }

    /**
     * Core stores a team submission with userid 0: it names no user, so it stays with the group's text, a few such rows
     * or nearly all of them. The submission of a user who no longer exists, or whom the wash deletes, goes with its text
     * whatever the share of team rows, and the one of a kept user stays (the controls).
     *
     * @param int $individual How many submissions of a kept user stand beside the three of teams.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('individual_submissions_provider')]
    public function test_team_submissions_and_their_text_are_kept(int $individual): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $removed = $this->getDataGenerator()->create_user();
        $now = time();
        $submit = function (int $userid, int $groupid, int $attempt) use ($DB, $now): array {
            $submission = (int) $DB->insert_record('assign_submission', (object) [
                'assignment' => 1, 'userid' => $userid, 'groupid' => $groupid, 'attemptnumber' => $attempt,
                'timecreated' => $now, 'timemodified' => $now, 'status' => 'submitted',
            ]);
            return [$submission, (int) $DB->insert_record('assignsubmission_onlinetext', (object) [
                'assignment' => 1, 'submission' => $submission, 'onlinetext' => 'essay', 'onlineformat' => 1,
            ])];
        };
        $kept = [];
        for ($i = 0; $i < $individual; $i++) {
            $kept[] = $submit((int) $user->id, 0, $i);
        }
        array_push($kept, $submit(0, 1, 0), $submit(0, 2, 0), $submit(0, 3, 0));
        $gone = [$submit(999999999, 0, 0), $submit((int) $removed->id, 0, 0)];

        $this->discover_core(['user', 'assign_submission', 'assignsubmission_onlinetext'], 'user');
        $DB->delete_records('user', ['id' => $removed->id]);
        $this->sweep(self::PORTABLE);

        foreach ($gone as [$submission, $text]) {
            $this->assertFalse($DB->record_exists('assign_submission', ['id' => $submission]));
            $this->assertFalse($DB->record_exists('assignsubmission_onlinetext', ['id' => $text]));
        }
        foreach ($kept as [$submission, $text]) {
            $this->assertTrue($DB->record_exists('assign_submission', ['id' => $submission]));
            $this->assertTrue($DB->record_exists('assignsubmission_onlinetext', ['id' => $text]));
        }
    }

    /**
     * Team submissions under the default mismatch threshold, and as most of the rows.
     *
     * @return array
     */
    public static function individual_submissions_provider(): array {
        return ['a few team submissions' => [150], 'mostly team submissions' => [1]];
    }

    /**
     * A removed user's own wiki and feedback answers go though most rows of their tables name nobody: core stores a
     * collaborative wiki, and the answers of a guest, with userid 0, and those stay with their text. The page names whoever
     * saved it last, which is the removed user in the wikis of the others too.
     */
    public function test_wikis_and_answers_go_beside_rows_that_name_nobody(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $removed = $this->getDataGenerator()->create_user();
        $write = function (int $userid, int $number) use ($DB, $removed): array {
            $subwiki = $DB->insert_record('wiki_subwikis', (object) ['wikiid' => $number, 'groupid' => 0, 'userid' => $userid]);
            $rows = ['wiki_subwikis' => $subwiki, 'wiki_pages' => $DB->insert_record('wiki_pages', (object) [
                'subwikiid' => $subwiki, 'title' => 'Page', 'cachedcontent' => 'text', 'userid' => $removed->id,
            ])];
            $answers = ['feedback_completed' => 'feedback_value', 'feedback_completedtmp' => 'feedback_valuetmp'];
            foreach ($answers as $done => $value) {
                $rows[$done] = $DB->insert_record($done, (object) ['feedback' => 1, 'userid' => $userid, 'guestid' => '']);
                $rows[$value] = $DB->insert_record($value, (object) [
                    'course_id' => 0, 'item' => $number, 'completed' => $rows[$done], 'value' => 'answer',
                ]);
            }
            return $rows;
        };
        $kept = [$write((int) $user->id, 1), $write(0, 2), $write(0, 3), $write(0, 4)];
        $gone = $write((int) $removed->id, 5);

        $this->discover_core([
            'user', 'wiki_subwikis', 'wiki_pages', 'feedback_completed', 'feedback_value', 'feedback_completedtmp',
            'feedback_valuetmp',
        ], 'user');
        $DB->delete_records('user', ['id' => $removed->id]);
        $this->sweep(self::PORTABLE);

        foreach ($gone as $table => $id) {
            $this->assertFalse($DB->record_exists($table, ['id' => $id]), "{$table} of the removed user");
        }
        foreach ($kept as $index => $rows) {
            foreach ($rows as $table => $id) {
                $this->assertTrue($DB->record_exists($table, ['id' => $id]), "{$table} of writer {$index}");
            }
        }
    }

    /**
     * The overrides of a removed user, with the reason a teacher wrote, go beside one row that names nobody in a small table
     * (a group's override); that row and those of a kept user stay.
     *
     * @param string $table The table.
     * @param array $fields The other fields a row needs.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('nullable_user_reference_provider')]
    public function test_rows_of_a_removed_user_go_beside_one_that_names_nobody(string $table, array $fields): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $removed = $this->getDataGenerator()->create_user();
        $ids = [];
        foreach (['kept' => $user->id, 'nobody' => null, 'removed' => $removed->id] as $who => $userid) {
            $ids[$who] = (int) $DB->insert_record($table, (object) (['userid' => $userid] + $fields));
        }
        $this->assertNull($DB->get_field($table, 'userid', ['id' => $ids['nobody']], MUST_EXIST));

        $this->discover_core(['user', $table], 'user');
        $DB->delete_records('user', ['id' => $removed->id]);
        $this->sweep(self::PORTABLE);

        $this->assertFalse($DB->record_exists($table, ['id' => $ids['removed']]));
        $this->assertTrue($DB->record_exists($table, ['id' => $ids['kept']]));
        $this->assertTrue($DB->record_exists($table, ['id' => $ids['nobody']]));
    }

    /**
     * Core's user references that are NULL in the rows of a group.
     *
     * @return array
     */
    public static function nullable_user_reference_provider(): array {
        return [
            'quiz override' => ['quiz_overrides', ['quiz' => 1, 'reason' => 'medical']],
            'assignment override' => ['assign_overrides', ['assignid' => 1, 'reason' => 'medical']],
            'lesson override' => ['lesson_overrides', ['lessonid' => 1, 'reason' => 'medical']],
        ];
    }

    /**
     * A calendar event with nothing but its owner fields set.
     *
     * @param array $fields The fields.
     * @return int The new id.
     */
    private function calendar_event(array $fields): int {
        global $DB;
        return (int) $DB->insert_record('event', (object) ($fields + [
            'name' => 'Clinic', 'description' => 'With my doctor', 'location' => 'Room 5', 'modulename' => '',
            'eventtype' => 'user', 'timestart' => 1, 'uuid' => '',
        ]));
    }

    /**
     * A wash that removes users takes the calendar events that are theirs alone, a personal one and the date of their own
     * override, whatever the share of the table's rows with user 0 (the dates of activities). The events a removed user
     * created for a course, a group, a category or the site stay, and so do a kept user's.
     *
     * @param int $personal How many personal events a kept user has: enough for the field to pass the check of a guess, or one.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('personal_events_provider')]
    public function test_wash_removes_the_personal_events_of_removed_users(int $personal): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $removed = (int) $generator->create_user()->id;
        $user = $generator->create_user(['username' => 'stayshere']);
        $course = (int) $generator->create_course()->id;
        $group = (int) $generator->create_group(['courseid' => $course])->id;
        $category = (int) $generator->create_category()->id;
        set_config('keepusernames', $user->username, 'cleaner_delete_users');

        $kept = [];
        for ($i = 0; $i < $personal; $i++) {
            $kept["personal {$i}"] = $this->calendar_event(['userid' => $user->id]);
        }
        $date = ['modulename' => 'assign', 'instance' => 1, 'eventtype' => 'due'];
        $kept += [
            'date of an activity' => $this->calendar_event(['courseid' => $course, 'userid' => 0] + $date),
            'date of another activity' => $this->calendar_event(['courseid' => $course, 'userid' => 0] + $date),
            'override of a kept user' => $this->calendar_event(['userid' => $user->id] + $date),
            'course' => $this->calendar_event(['courseid' => $course, 'userid' => $removed, 'eventtype' => 'course']),
            'group' => $this->calendar_event([
                'courseid' => $course, 'groupid' => $group, 'userid' => $removed, 'eventtype' => 'group',
            ]),
            'category' => $this->calendar_event(['categoryid' => $category, 'userid' => $removed, 'eventtype' => 'category']),
            'site' => $this->calendar_event(['courseid' => SITEID, 'userid' => $removed, 'eventtype' => 'site']),
            'nobody' => $this->calendar_event(['userid' => 0]),
        ];
        $gone = [
            'personal' => $this->calendar_event(['userid' => $removed]),
            'override' => $this->calendar_event(['userid' => $removed] + $date),
        ];

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed]));
        $this->assertTrue($DB->record_exists('user', ['id' => $user->id]));
        foreach ($gone as $what => $id) {
            $this->assertFalse($DB->record_exists('event', ['id' => $id]), "{$what} event of the removed user");
        }
        foreach ($kept as $what => $id) {
            $this->assertTrue($DB->record_exists('event', ['id' => $id]), "{$what} event");
        }
    }

    /**
     * The guess event.userid refused (two dates in a small table) and accepted (under the threshold).
     *
     * @return array
     */
    public static function personal_events_provider(): array {
        return ['a small calendar' => [1], 'few activity dates' => [150]];
    }

    /**
     * The feeds a removed user added to a course, a group, a category and the site stay with the events imported from them:
     * the calendar of everybody who sees such an event reads its feed, and fails without it. The user's own feed goes with
     * its events, and a kept user's stays.
     */
    public function test_wash_keeps_the_feeds_a_removed_user_added_for_others(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $generator = $this->getDataGenerator();
        $removed = (int) $generator->create_user()->id;
        $user = $generator->create_user(['username' => 'stayshere']);
        $course = (int) $generator->create_course()->id;
        $group = (int) $generator->create_group(['courseid' => $course])->id;
        $generator->enrol_user($user->id, $course);
        set_config('keepusernames', $user->username, 'cleaner_delete_users');

        $import = function (string $type, int $userid, array $owner) use ($DB): array {
            $owner += ['eventtype' => $type, 'userid' => $userid, 'courseid' => 0, 'groupid' => 0, 'categoryid' => 0];
            $feed = (int) $DB->insert_record('event_subscriptions', (object) ($owner + [
                'url' => 'https://calendar.example.com/feed.ics', 'name' => 'Feed',
            ]));
            return [$feed, $this->calendar_event(['subscriptionid' => $feed, 'timestart' => time()] + $owner)];
        };
        $kept = [
            'course' => $import('course', $removed, ['courseid' => $course]),
            'group' => $import('group', $removed, ['courseid' => $course, 'groupid' => $group]),
            'category' => $import('category', $removed, ['categoryid' => (int) $generator->create_category()->id]),
            'site' => $import('site', $removed, ['courseid' => SITEID]),
            'kept user' => $import('user', (int) $user->id, []),
        ];
        $gone = $import('user', $removed, []);

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed]));
        $this->assertFalse($DB->record_exists('event_subscriptions', ['id' => $gone[0]]));
        $this->assertFalse($DB->record_exists('event', ['id' => $gone[1]]));
        foreach ($kept as $what => [$feed, $event]) {
            $this->assertTrue($DB->record_exists('event_subscriptions', ['id' => $feed]), "{$what} feed");
            $this->assertTrue($DB->record_exists('event', ['id' => $event]), "event of the {$what} feed");
        }

        // The door of the failure: the calendar of a kept student.
        $this->setUser($user);
        $PAGE->set_url('/calendar/view.php');
        [$view] = calendar_get_view(\calendar_information::create(time(), $course), 'day');
        $this->assertContains($kept['course'][1], array_map(fn($event) => (int) $event->id, $view->events));
    }

    /**
     * Write an attempt at one question with a step per user, each with one value.
     *
     * @param int $usage The question usage.
     * @param int $slot The slot.
     * @param array $userids Who took each step, the first one started the question.
     * @return array Ids of the steps and of their values.
     */
    private function question_attempt(int $usage, int $slot, array $userids): array {
        global $DB;
        $attempt = $DB->insert_record('question_attempts', (object) [
            'questionusageid' => $usage, 'slot' => $slot, 'behaviour' => 'manualgraded', 'questionid' => 1, 'maxmark' => 1,
            'minfraction' => 0, 'timemodified' => 1,
        ]);
        $ids = ['question_attempt_steps' => [], 'question_attempt_step_data' => []];
        foreach ($userids as $number => $userid) {
            $step = (int) $DB->insert_record('question_attempt_steps', (object) [
                'questionattemptid' => $attempt, 'sequencenumber' => $number, 'state' => 'complete', 'timecreated' => 1,
                'userid' => $userid,
            ]);
            $ids['question_attempt_steps'][] = $step;
            $ids['question_attempt_step_data'][] = (int) $DB->insert_record('question_attempt_step_data', (object) [
                'attemptstepid' => $step, 'name' => 'answer', 'value' => 'x',
            ]);
        }
        return $ids;
    }

    /**
     * The attempts at questions go with whose they are, not with who acted on them: the marks and comments of a removed
     * teacher stay in a kept student's attempt, and a removed student's go whole, a kept teacher's mark included. A teacher
     * who updates an attempt to another version of a question starts it again in the student's attempt.
     */
    public function test_wash_removes_the_question_attempts_of_removed_users(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $removed = (int) $generator->create_user()->id;
        $otherremoved = (int) $generator->create_user()->id;
        $teacher = (int) $generator->create_user(['username' => 'keptteacher'])->id;
        $student = (int) $generator->create_user(['username' => 'keptstudent'])->id;
        set_config('keepusernames', 'keptteacher,keptstudent', 'cleaner_delete_users');
        $quiz = (int) $generator->create_module('quiz', ['course' => $generator->create_course()->id])->id;
        $usage = fn(string $component) => (int) $DB->insert_record('question_usages', (object) [
            'contextid' => SYSCONTEXTID, 'component' => $component, 'preferredbehaviour' => 'deferredfeedback',
        ]);
        $quizattempt = function (int $userid) use ($DB, $quiz, $usage): int {
            $id = $usage('mod_quiz');
            $DB->insert_record('quiz_attempts', (object) [
                'quiz' => $quiz, 'userid' => $userid, 'attempt' => 1, 'uniqueid' => $id, 'layout' => '1,0',
            ]);
            return $id;
        };

        $own = $quizattempt($student);
        $kept = [
            'marked by a removed teacher' => $this->question_attempt($own, 1, [$student, $student, $removed]),
            'started again by a removed teacher' => $this->question_attempt($own, 2, [$removed, $student]),
            'of another component, marked by a removed teacher' =>
                $this->question_attempt($usage('mod_other'), 1, [$student, $removed]),
            'started by nobody' => $this->question_attempt($usage('mod_other'), 1, [null, $removed]),
        ];
        $theirs = $quizattempt($removed);
        $gone = [
            'marked by a kept teacher' => $this->question_attempt($theirs, 1, [$removed, $removed, $teacher]),
            'started again by a kept teacher' => $this->question_attempt($quizattempt($otherremoved), 1, [$teacher, $otherremoved]),
            'of another component' => $this->question_attempt($usage('mod_other'), 1, [$removed, $teacher]),
        ];

        $this->run_wash_of('delete_users');

        $this->assertSame([$student, $teacher], array_map('intval', $DB->get_fieldset_select(
            'user',
            'id',
            'id IN (?, ?, ?, ?) ORDER BY username',
            [$removed, $otherremoved, $student, $teacher]
        )));
        foreach ([[$kept, true], [$gone, false]] as [$attempts, $stays]) {
            foreach ($attempts as $what => $tables) {
                foreach ($tables as $table => $ids) {
                    [$sql, $params] = $DB->get_in_or_equal($ids);
                    $found = $DB->count_records_select($table, "id {$sql}", $params);
                    $this->assertSame($stays ? count($ids) : 0, $found, "{$table} {$what}");
                }
            }
        }
    }

    /**
     * What a removed teacher made for a course that is kept, or for the site, stays, though the check against the data finds
     * nothing against the field: a scale with the grade item and the grade that use it, a tag, a monitor rule and a preset.
     */
    public function test_what_a_removed_user_made_for_others_stays(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $removed = (int) $generator->create_user()->id;
        $student = $generator->create_user();
        $course = (int) $generator->create_course()->id;
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $scale = (int) $generator->create_scale(['courseid' => $course, 'userid' => $removed])->id;
        $item = (int) $generator->create_grade_item(['courseid' => $course, 'scaleid' => $scale])->id;
        $tag = (int) $generator->create_tag(['name' => 'algebra', 'userid' => $removed, 'isstandard' => 1])->id;
        $kept = [
            'scale' => $scale,
            'grade_items' => $item,
            'grade_grades' => (int) $DB->insert_record('grade_grades', (object) ['itemid' => $item, 'userid' => $student->id]),
            'tag' => $tag,
            'tag_instance' => (int) $DB->insert_record('tag_instance', (object) [
                'tagid' => $tag, 'component' => 'core', 'itemtype' => 'course', 'itemid' => $course,
                'contextid' => \context_course::instance($course)->id, 'timecreated' => 1, 'timemodified' => 1,
            ]),
            'tool_monitor_rules' => (int) $DB->insert_record('tool_monitor_rules', (object) [
                'descriptionformat' => 1, 'name' => 'Rule', 'userid' => $removed, 'courseid' => $course,
                'plugin' => 'core', 'eventname' => '\\core\\event\\course_viewed', 'template' => 'x', 'templateformat' => 1,
                'frequency' => 1, 'timewindow' => 60, 'timemodified' => 1, 'timecreated' => 1,
            ]),
            'adminpresets' => (int) $DB->insert_record('adminpresets', (object) [
                'userid' => $removed, 'name' => 'Preset', 'site' => 'x', 'author' => 'x', 'moodleversion' => 'x',
                'moodlerelease' => 'x', 'timecreated' => 1,
            ]),
        ];
        $grade = (int) $DB->insert_record('grade_grades', (object) ['itemid' => $item, 'userid' => $removed]);

        $this->discover_core(['user', ...array_keys($kept)], 'user');
        $DB->delete_records('user', ['id' => $removed]);
        $this->sweep(self::PORTABLE);

        // The control: the removed user's own grade goes.
        $this->assertFalse($DB->record_exists('grade_grades', ['id' => $grade]));
        foreach ($kept as $table => $id) {
            $this->assertTrue($DB->record_exists($table, ['id' => $id]), $table);
        }
    }

    /**
     * The discussions a removed user started, and the ones they replied to, stay with the replies and the ratings of the users
     * who are kept, a rating whose maximum points are no scale's id included; the text, the attachments, the tags and the
     * received ratings of the removed user's posts go. The forum shows them to a kept student: core lists no discussion, and
     * shows no post, whose author does not exist.
     */
    public function test_wash_keeps_the_replies_to_the_posts_of_a_removed_user(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/forum/externallib.php');
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $removed = $generator->create_and_enrol($course, 'editingteacher');
        $student = $generator->create_and_enrol($course, 'student', ['username' => 'stayshere']);
        set_config('keepusernames', $student->username, 'cleaner_delete_users');
        $forum = $generator->create_module('forum', ['course' => $course->id]);
        $context = \context_module::instance($forum->cmid);
        $forums = $generator->get_plugin_generator('mod_forum');

        $write = function (\stdClass $author, \stdClass $replier, string $name) use ($DB, $course, $forum, $context, $forums) {
            $this->setUser($author);
            $discussion = (int) $forums->create_discussion([
                'course' => $course->id, 'forum' => $forum->id, 'userid' => $author->id, 'name' => $name,
                'message' => "Text of {$name}",
            ])->id;
            $first = (int) $DB->get_field('forum_discussions', 'firstpost', ['id' => $discussion]);
            $reply = (int) $forums->create_post([
                'discussion' => $discussion, 'parent' => $first, 'userid' => $replier->id, 'subject' => "Re: {$name}",
                'message' => "Reply to {$name}",
            ])->id;
            foreach ([[$first, $replier], [$reply, $author]] as [$post, $rater]) {
                get_file_storage()->create_file_from_string([
                    'contextid' => $context->id, 'component' => 'mod_forum', 'filearea' => 'attachment', 'itemid' => $post,
                    'filepath' => '/', 'filename' => 'a.txt',
                ], 'x');
                \core_tag_tag::set_item_tags('mod_forum', 'forum_posts', $post, $context, ["tag{$post}"]);
                $DB->insert_record('rating', (object) [
                    'contextid' => $context->id, 'component' => 'mod_forum', 'ratingarea' => 'post', 'itemid' => $post,
                    'scaleid' => 100, 'rating' => 80, 'userid' => $rater->id, 'timecreated' => 1, 'timemodified' => 1,
                ]);
            }
            return [$discussion, $first, $reply];
        };
        [$theirs, $gonefirst, $keptreply] = $write($removed, $student, 'Exam doubts');
        [$own, $keptfirst, $gonereply] = $write($student, $removed, 'Study group');

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed->id]));
        $traces = fn(int $post): array => [
            $DB->record_exists('files', ['component' => 'mod_forum', 'itemid' => $post, 'filename' => 'a.txt']),
            $DB->record_exists('tag_instance', ['component' => 'mod_forum', 'itemid' => $post]),
            $DB->record_exists('rating', ['component' => 'mod_forum', 'itemid' => $post]),
        ];
        foreach ([$gonefirst, $gonereply] as $post) {
            $row = $DB->get_record('forum_posts', ['id' => $post], '*', MUST_EXIST);
            $this->assertSame(['', '', '1'], [$row->subject, $row->message, (string) $row->deleted]);
            $this->assertSame([false, false, false], $traces($post));
        }
        // The rating a removed teacher gave to a kept student's post is one of these.
        foreach ([$keptfirst => 'Text of Study group', $keptreply => 'Reply to Exam doubts'] as $post => $message) {
            $row = $DB->get_record('forum_posts', ['id' => $post], '*', MUST_EXIST);
            $this->assertSame([$message, '0', $student->id], [$row->message, (string) $row->deleted, $row->userid]);
            $this->assertSame([true, true, true], $traces($post));
        }

        // The door: the list of discussions and the posts of each, as the kept student reads them.
        $this->setUser($student);
        $list = \mod_forum_external::get_forum_discussions($forum->id)['discussions'];
        $names = array_column($list, 'name', 'discussion');
        ksort($names);
        $this->assertSame([$theirs => get_string('forumsubjectdeleted', 'forum'), $own => 'Study group'], $names);
        foreach ([$theirs => $keptreply, $own => $keptfirst] as $discussion => $post) {
            $posts = \mod_forum_external::get_discussion_posts($discussion, 'created', 'ASC')['posts'];
            // Core's own call for the read tracking, about a forum object it builds itself.
            $this->resetDebugging();
            $this->assertCount(2, $posts);
            $this->assertSame([$post], array_values(array_map(
                fn($shown) => (int) $shown->id,
                array_filter($posts, fn($shown) => !$shown->isdeleted)
            )));
        }
    }

    /**
     * The page of a collaborative wiki stays with every version when a removed user saved it last, and its history opens; the
     * removed user's own wiki goes whole, the version a kept teacher saved included.
     */
    public function test_wash_keeps_the_shared_wiki_pages_a_removed_user_edited(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/mod/wiki/pagelib.php');
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $removed = $generator->create_and_enrol($course, 'editingteacher');
        $kept = $generator->create_and_enrol($course, 'editingteacher', ['username' => 'stayshere']);
        set_config('keepusernames', $kept->username, 'cleaner_delete_users');
        $wikis = $generator->get_plugin_generator('mod_wiki');
        $write = function (string $mode, int $owner) use ($course, $generator, $kept, $removed, $wikis): array {
            $wiki = $generator->create_module('wiki', ['course' => $course->id, 'wikimode' => $mode]);
            $page = ['title' => 'Shared', 'group' => 0, 'userid' => $owner];
            foreach ([[$kept, 'First'], [$removed, 'Second']] as [$author, $content]) {
                $this->setUser($author);
                $id = (int) $wikis->create_page($wiki, $page + ['content' => $content])->id;
            }
            return [$wiki, $id];
        };
        [$wiki, $shared] = $write('collaborative', 0);
        [, $individual] = $write('individual', (int) $removed->id);
        $contents = fn(int $page): array =>
            $DB->get_fieldset_select('wiki_versions', 'content', 'pageid = ? ORDER BY version', [$page]);
        $this->assertSame(['', 'First', 'Second'], $contents($shared));
        $this->assertSame(['', 'First', 'Second'], $contents($individual));

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed->id]));
        $this->assertFalse($DB->record_exists('wiki_pages', ['id' => $individual]));
        $this->assertSame([], $contents($individual));
        $this->assertTrue($DB->record_exists('wiki_pages', ['id' => $shared]));
        $this->assertSame(['', 'First', 'Second'], $contents($shared));

        // The door: the history and the list of updated pages, whose rows core draws from the author of each.
        $this->setUser($kept);
        $cm = get_coursemodule_from_instance('wiki', $wiki->id);
        $page = $DB->get_record('wiki_pages', ['id' => $shared], '*', MUST_EXIST);
        $PAGE = new \moodle_page();
        $PAGE->set_cm($cm, $course);
        $history = new \page_wiki_history($wiki, wiki_get_subwiki($page->subwikiid), $cm);
        $history->set_page($page);
        $history->set_url();
        ob_start();
        try {
            $history->print_content();
        } finally {
            $html = ob_get_clean();
        }
        $this->assertStringContainsString(fullname($kept), $html);
        $this->assertStringContainsString(fullname(guest_user()), $html);
        $this->assertEquals(guest_user()->id, $page->userid);
    }

    /**
     * A file in a file area, by its item.
     *
     * @param \context $context The context.
     * @param string $component The component.
     * @param string $area The file area.
     * @param int $itemid The item.
     * @param int $userid Who uploaded it.
     * @return int The new id.
     */
    private function upload(\context $context, string $component, string $area, int $itemid, int $userid): int {
        return (int) get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => $component, 'filearea' => $area, 'itemid' => $itemid,
            'filepath' => '/', 'filename' => 'a.txt', 'userid' => $userid,
        ], 'x')->get_id();
    }

    /**
     * In a workshop the review a removed user gave stays with whoever received it, the work a removed user submitted stays
     * empty with the reviews kept users gave to it, and a removed teacher's example stays with its text and what the students
     * practised on it. What others wrote about the removed user goes. Core reads each of them from an author and a reviewer
     * who exist.
     */
    public function test_wash_keeps_the_workshop_work_of_others(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/workshop/locallib.php');
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $generator = $this->getDataGenerator();
        $this->setAdminUser();
        $course = $generator->create_course();
        $removed = (int) $generator->create_and_enrol($course, 'editingteacher')->id;
        $student = (int) $generator->create_and_enrol($course, 'student', ['username' => 'stayshere'])->id;
        set_config('keepusernames', 'stayshere', 'cleaner_delete_users');
        $module = $generator->create_module('workshop', ['course' => $course->id]);
        $context = \context_module::instance($module->cmid);
        $workshops = $generator->get_plugin_generator('mod_workshop');

        $submit = function (int $author, int $example) use ($context, $module, $workshops): array {
            $id = (int) $workshops->create_submission($module->id, $author, [
                'title' => 'Title', 'content' => 'Text', 'feedbackauthor' => 'Comment', 'example' => $example,
            ]);
            return [$id, $this->upload($context, 'mod_workshop', 'submission_attachment', $id, $author)];
        };
        $review = function (int $submission, int $reviewer, int $weight) use ($context, $DB, $workshops): array {
            $id = (int) $workshops->create_assessment($submission, $reviewer, [
                'grade' => 80, 'gradinggrade' => 90, 'weight' => $weight, 'feedbackauthor' => 'To the author',
                'feedbackreviewer' => 'To the reviewer',
            ]);
            $grade = (int) $DB->insert_record('workshop_grades', (object) [
                'assessmentid' => $id, 'strategy' => 'accumulative', 'dimensionid' => 1, 'grade' => 8, 'peercomment' => 'Aspect',
            ]);
            return [$id, $grade, $this->upload($context, 'mod_workshop', 'overallfeedback_attachment', $id, $reviewer)];
        };
        [$theirs, $theirfile] = $submit($removed, 0);
        [$own, $ownfile] = $submit($student, 0);
        [$example, $examplefile] = $submit($removed, 1);
        $given = $review($own, $removed, 1);
        $unweighted = $review($own, $removed, 0);
        $received = $review($theirs, $student, 1);
        $reference = $review($example, $removed, 1);
        $practice = $review($example, $student, 0);
        $theirpractice = $review($example, $removed, 0);

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed]));
        $guest = guest_user()->id;
        $deleted = get_string('privacy:request:delete:content', 'mod_workshop');
        $work = fn(int $id): array => array_values((array) $DB->get_record(
            'workshop_submissions',
            ['id' => $id],
            'authorid, title, content, feedbackauthor'
        ));
        $title = get_string('privacy:request:delete:title', 'mod_workshop');
        $this->assertSame([$guest, $title, $deleted, null], $work($theirs));
        $this->assertSame([(string) $student, 'Title', 'Text', 'Comment'], $work($own));
        $this->assertSame([$guest, 'Title', 'Text', 'Comment'], $work($example));
        $file = fn(int $id): bool => $DB->record_exists('files', ['id' => $id]);
        $this->assertSame([false, true, true], array_map($file, [$theirfile, $ownfile, $examplefile]));

        $state = function (array $review) use ($DB, $file): array {
            [$id, $grade, $upload] = $review;
            $row = $DB->get_record('workshop_assessments', ['id' => $id], '*', MUST_EXIST);
            return [
                $row->reviewerid, (int) $row->grade, $row->feedbackauthor, $row->feedbackreviewer,
                $DB->get_field('workshop_grades', 'peercomment', ['id' => $grade], MUST_EXIST), $file($upload),
            ];
        };
        $this->assertSame([$guest, 80, 'To the author', null, 'Aspect', true], $state($given));
        $this->assertSame([$guest, 80, 'To the author', null, 'Aspect', true], $state($unweighted));
        $this->assertSame([(string) $student, 80, null, 'To the reviewer', null, false], $state($received));
        $this->assertSame([$guest, 80, 'To the author', null, 'Aspect', true], $state($reference));
        $this->assertSame([(string) $student, 80, 'To the author', 'To the reviewer', 'Aspect', true], $state($practice));
        // The removed user's own practice was for nobody else.
        $this->assertFalse($DB->record_exists('workshop_assessments', ['id' => $theirpractice[0]]));
        $this->assertFalse($DB->record_exists('workshop_grades', ['id' => $theirpractice[1]]));
        $this->assertFalse($file($theirpractice[2]));

        // The door: core's own readings of the workshop.
        $workshop = new \workshop(
            $DB->get_record('workshop', ['id' => $module->id]),
            get_coursemodule_from_instance('workshop', $module->id),
            $course
        );
        $this->assertEqualsCanonicalizing([$given[0], $unweighted[0]], array_keys($workshop->get_assessments_of_submission($own)));
        $this->assertSame([$received[0]], array_keys($workshop->get_assessments_by_reviewer($student)));
        $this->assertEqualsCanonicalizing([$theirs, $own], array_keys($workshop->get_submissions()));
    }

    /**
     * The files a removed teacher uploaded to a course that is kept stay, though the check against the data finds nothing
     * against the field. The files of the removed user go with what they belong to: the account, an assignment submission, an
     * individual wiki and an attempt at a question; a team's and a kept user's stay, whoever uploaded them.
     */
    public function test_wash_keeps_the_files_a_removed_user_uploaded_for_others(): void {
        global $DB;
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $removed = (int) $generator->create_user()->id;
        $student = (int) $generator->create_user(['username' => 'stayshere'])->id;
        set_config('keepusernames', 'stayshere', 'cleaner_delete_users');
        $context = \context_course::instance($course->id);
        $module = fn(string $name): int => (int) $generator->create_module($name, ['course' => $course->id])->id;
        [$first, $second, $wiki] = [$module('assign'), $module('assign'), $module('wiki')];

        $submit = fn(int $assignment, int $userid, int $group): int => (int) $DB->insert_record('assign_submission', (object) [
            'assignment' => $assignment, 'userid' => $userid, 'groupid' => $group, 'status' => 'submitted',
        ]);
        $subwiki = fn(int $userid): int => (int) $DB->insert_record('wiki_subwikis', (object) [
            'wikiid' => $wiki, 'groupid' => 0, 'userid' => $userid,
        ]);
        $step = function (int $userid) use ($DB): int {
            $usage = (int) $DB->insert_record('question_usages', (object) [
                'contextid' => SYSCONTEXTID, 'component' => 'mod_other', 'preferredbehaviour' => 'deferredfeedback',
            ]);
            return $this->question_attempt($usage, 1, [$userid])['question_attempt_steps'][0];
        };
        $areas = [
            ['assignsubmission_file', 'submission_files', fn(int $userid) => $submit($first, $userid, 0)],
            ['assignsubmission_onlinetext', 'submissions_onlinetext', fn(int $userid) => $submit($second, $userid, 0)],
            ['mod_wiki', 'attachments', $subwiki],
            ['question', 'response_attachments', $step],
        ];
        $kept = [
            'course material' => $this->upload($context, 'mod_folder', 'content', 0, $removed),
            'submission of a team' =>
                $this->upload($context, 'assignsubmission_file', 'submission_files', $submit($first, 0, 1), $removed),
            'shared wiki' => $this->upload($context, 'mod_wiki', 'attachments', $subwiki(0), $removed),
        ];
        $gone = ['private file' => $this->upload(\context_user::instance($removed), 'user', 'private', 0, $removed)];
        foreach ($areas as [$component, $area, $item]) {
            $kept[$component] = $this->upload($context, $component, $area, $item($student), $removed);
            $gone[$component] = $this->upload($context, $component, $area, $item($removed), $removed);
        }

        $this->run_wash_of('delete_users');

        $this->assertFalse($DB->record_exists('user', ['id' => $removed]));
        foreach ($kept as $what => $id) {
            $this->assertTrue($DB->record_exists('files', ['id' => $id]), "{$what}, kept");
        }
        foreach ($gone as $what => $id) {
            $this->assertFalse($DB->record_exists('files', ['id' => $id]), "{$what}, gone");
        }
    }

    /**
     * An RSS feed a removed user added stays where a block that is left shows it, shared or not, as only a manager may share
     * one; so does a shared one, which others may pick. The rest of the user's go, those of the user's own dashboard included.
     */
    public function test_wash_keeps_the_rss_feeds_that_others_see(): void {
        global $DB;
        // Every guess is accepted.
        set_config('mismatch_threshold', 0, 'local_datacleaner');
        $generator = $this->getDataGenerator();
        $removed = (int) $generator->create_user()->id;
        $user = (int) $generator->create_user(['username' => 'stayshere'])->id;
        set_config('keepusernames', 'stayshere', 'cleaner_delete_users');
        $feed = fn(int $userid, int $shared = 0): int => (int) $DB->insert_record('block_rss_client', (object) [
            'userid' => $userid, 'title' => 'News', 'preferredtitle' => '', 'description' => '', 'shared' => $shared,
            'url' => 'https://news.example.com/feed.xml',
        ]);
        $show = function (\core\context $context, array|string|null $feeds, string $block = 'rss_client') use ($DB): void {
            $config = is_null($feeds) ? '' : base64_encode(serialize((object) ['title' => 'News', 'rssid' => $feeds]));
            $DB->insert_record('block_instances', (object) [
                'blockname' => $block, 'parentcontextid' => $context->id, 'showinsubcontexts' => 0, 'pagetypepattern' => '*',
                'defaultregion' => 'side-pre', 'defaultweight' => 0, 'configdata' => $config,
                'timecreated' => time(), 'timemodified' => time(),
            ]);
        };
        $course = \core\context\course::instance($generator->create_course()->id);

        $kept = [
            'shared, on no block' => $feed($removed, 1),
            'private, on a block of a course' => $feed($removed),
            'private, the second one of the same block' => $feed($removed),
            'private, the only one of a block, stored without a list' => $feed($removed),
            'private, on the dashboard of a kept user' => $feed($removed),
            'of a kept user, on no block' => $feed($user),
        ];
        [, $first, $second, $single, $dashboard] = array_values($kept);
        $gone = [
            'private, on no block' => $feed($removed),
            'private, on the dashboard of the removed user' => $feed($removed),
            'private, its id in a block of another kind' => $feed($removed),
        ];
        [, $own, $other] = array_values($gone);
        $show($course, [(string) $first, (string) $second]);
        $show($course, (string) $single);
        $show($course, null);
        $show($course, [(string) $other], 'html');
        $show(\core\context\user::instance($user), [(string) $dashboard]);
        $show(\core\context\user::instance($removed), [(string) $own]);

        $this->run_wash_of('delete_users');

        foreach ($kept as $what => $id) {
            $this->assertTrue($DB->record_exists('block_rss_client', ['id' => $id]), "{$what}, kept");
        }
        foreach ($gone as $what => $id) {
            $this->assertFalse($DB->record_exists('block_rss_client', ['id' => $id]), "{$what}, gone");
        }
    }

    /**
     * The calendar events and the calendar feeds of a removed course go beside the personal ones, which core stores with
     * course 0; those stay, and so do a kept course's.
     */
    public function test_calendar_of_a_removed_course_goes_beside_personal_rows(): void {
        global $DB;
        $user = (int) $this->getDataGenerator()->create_user()->id;
        $removed = (int) $this->getDataGenerator()->create_course()->id;
        $course = (int) $this->getDataGenerator()->create_course()->id;
        $write = fn(int $courseid, string $type) => [
            'event' => $this->calendar_event(['courseid' => $courseid, 'userid' => $user, 'eventtype' => $type]),
            'event_subscriptions' => (int) $DB->insert_record('event_subscriptions', (object) [
                'url' => 'https://calendar.example.com/feed.ics', 'courseid' => $courseid, 'userid' => $user,
                'eventtype' => $type, 'name' => 'Feed',
            ]),
        ];
        $kept = [$write(0, 'user'), $write($course, 'course')];
        $gone = $write($removed, 'course');

        $this->discover_core(['course', 'event', 'event_subscriptions'], 'course');
        $DB->delete_records('course', ['id' => $removed]);
        $this->sweep(self::PORTABLE);

        foreach ($gone as $table => $id) {
            $this->assertFalse($DB->record_exists($table, ['id' => $id]), "{$table} of the removed course");
        }
        foreach ($kept as $rows) {
            foreach ($rows as $table => $id) {
                $this->assertTrue($DB->record_exists($table, ['id' => $id]), $table);
            }
        }
    }

    /**
     * The check of a guessed reference deletes the rows that name a parent that is gone and keeps those whose field is
     * NULL or 0, under the threshold and with a threshold of 0; the reference still takes the rows of a deleted parent,
     * through the foreign key on PostgreSQL and the sweep elsewhere.
     *
     * @param int $threshold The mismatch_threshold setting.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('threshold_provider')]
    public function test_guessed_reference_keeps_empty_fields(int $threshold): void {
        global $DB;
        set_config('mismatch_threshold', $threshold, 'local_datacleaner');
        $pa1 = $this->row('dctest_pa');
        $pa2 = $this->row('dctest_pa');
        $rows = array_fill(0, 150, (object) ['name' => 'k', 'dctest_paid' => $pa2]);
        $DB->insert_records('dctest_kid', $rows);
        $kid = $this->row('dctest_kid', ['dctest_paid' => $pa1]);
        $null = $this->row('dctest_kid');
        $zero = $this->row('dctest_kid', ['dctest_paid' => 0]);
        $orphan = $this->row('dctest_kid', ['dctest_paid' => 999999]);

        $this->discover(['dctest_pa', 'dctest_kid'], 'dctest_pa', null);

        $postgres = $DB->get_dbfamily() === 'postgres';
        $this->assertSame($postgres ? 1 : 0, $this->foreign_keys('dctest_kid'));
        $this->assertCount($postgres ? 0 : 1, $this->references());
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $orphan]));

        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        $this->sweep(null);

        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $null]));
        $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $zero]));
        $this->assertSame(150, $DB->count_records('dctest_kid', ['dctest_paid' => $pa2]));
    }

    /**
     * The two branches of the check that delete the orphans.
     *
     * @return array
     */
    public static function threshold_provider(): array {
        return ['under the threshold' => [5], 'no threshold' => [0]];
    }

    /**
     * The orphans of a content reference go whatever their share of the table, a row whose field is NULL or 0 stays, and
     * on PostgreSQL the foreign key is added over it and cascades.
     */
    public function test_content_reference_keeps_empty_fields(): void {
        global $DB;
        [$pa1, , $kid1, $kid2] = $this->family_tree();
        $null = $this->row('dctest_kid');
        $zero = $this->row('dctest_kid', ['dctest_paid' => 0]);
        $orphan = $this->row('dctest_kid', ['dctest_paid' => 999999]);

        $added = (new \ReflectionMethod(schema_add_cascade_delete::class, 'try_add_cascade_delete'))
            ->invoke(null, 'dctest_pa', 'dctest_kid', 'dctest_paid', 'u_dctest_paid', null, true);
        $this->assertTrue($added);
        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $orphan]));

        $DB->delete_records('dctest_pa', ['id' => $pa1]);
        $this->sweep(null);

        $this->assertFalse($DB->record_exists('dctest_kid', ['id' => $kid1]));
        foreach ([$kid2, $null, $zero] as $id) {
            $this->assertTrue($DB->record_exists('dctest_kid', ['id' => $id]));
        }
    }

    /**
     * The discovery a real wash runs over the core tables reaches the content references: a foreign key each on
     * PostgreSQL, a recorded reference elsewhere.
     */
    public function test_run_wash_reaches_the_content_references(): void {
        cascadeprobe::$table = 'dctest_pa';
        cascadeprobe::$id = 0;
        $fields = [
            'data_content' => 'recordid', 'forum_posts' => 'discussion', 'scorm_scoes_value' => 'attemptid',
            'workshop_grades' => 'assessmentid',
        ];
        $reached = [];
        $this->run_probe_wash(function () use ($fields, &$reached): void {
            foreach ($fields as $table => $field) {
                $reached[$table] = schema_add_cascade_delete::is_supported()
                    ? $this->foreign_keys($table) > 0
                    : in_array([$table, $field], array_map(fn($reference) => array_slice($reference, 1), $this->references()));
            }
        });
        $this->assertSame(array_fill_keys(array_keys($fields), true), $reached);
    }
}
