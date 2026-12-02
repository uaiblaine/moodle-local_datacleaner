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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The cascade deletes: their removal at the end of a wash, and the warning on the databases that do not get them.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(schema_add_cascade_delete::class)]
final class cascade_delete_test extends advanced_testcase {
    /**
     * Queue removal statements as the cascade would, without registering the shutdown function.
     *
     * @param string[] $queries The statements, oldest first.
     */
    private function queue(array $queries): void {
        $property = new \ReflectionProperty(schema_add_cascade_delete::class, 'constraintremovalqueries');
        $property->setValue(null, $queries);
    }

    /**
     * A removal statement that fails is logged and the others still run.
     */
    public function test_revert_runs_every_statement(): void {
        global $DB;
        $this->resetAfterTest(true);
        set_config('dcrevert', 'before', 'local_datacleaner');

        // Newest first: the failing statement runs before the update.
        $this->queue([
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
     * Only PostgreSQL gets the cascade deletes; every other database gets the warning that dependent rows stay.
     */
    public function test_unsupported_warning(): void {
        $this->assertTrue(schema_add_cascade_delete::is_supported('postgres'));
        $this->assertNull(schema_add_cascade_delete::unsupported_warning('postgres'));
        foreach (['mysql', 'mssql', 'oracle'] as $family) {
            $this->assertFalse(schema_add_cascade_delete::is_supported($family));
            $this->assertSame(
                get_string('cascadeunsupported', 'local_datacleaner', $family),
                schema_add_cascade_delete::unsupported_warning($family)
            );
        }
    }
}
