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

namespace cleaner_orphaned_sitedata\tests\unit;

use cleaner_orphaned_sitedata\orphan_cleaner;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/orphaned_sitedata_testcase.php');

/**
 * orphan_cleaner test class.
 *
 * @package     cleaner_orphaned_sitedata
 * @copyright   2016 Daniel Thee Roperto <daniel.roperto@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(orphan_cleaner::class)]
final class orphan_cleaner_test extends orphaned_sitedata_testcase {
    /**
     * Tests that orphan_cleaner can be instantiated.
     */
    public function test_it_exists(): void {
        self::assertNotNull(new orphan_cleaner(true));
    }

    /**
     * Tests that orphaned files are removed.
     */
    public function test_it_removes_orphaned_files(): void {
        global $DB;
        $this->resetAfterTest(true);

        $file = $this->create_test_file('test_it_removes_orphaned_files.test');
        self::assertTrue($this->file_is_readable($file));

        $DB->delete_records('files', ['id' => $file->get_id()]); // Make it orphaned.

        $this->execute(new orphan_cleaner(false));

        self::assertFalse($this->file_is_readable($file));
    }

    /**
     * Tests that orphaned files are not removed in dry run mode.
     */
    public function test_it_does_not_remove_orphaned_files_in_dry_run(): void {
        global $DB;
        $this->resetAfterTest(true);

        $file = $this->create_test_file('test_it_does_not_remove_orphaned_files_in_dry_run.test');
        self::assertTrue($this->file_is_readable($file));

        $DB->delete_records('files', ['id' => $file->get_id()]); // Make it orphaned.

        $this->execute(new orphan_cleaner(true));

        self::assertTrue($this->file_is_readable($file));
    }

    /**
     * Tests that non-orphaned files are not removed.
     */
    public function test_it_does_not_remove_non_orphaned_files(): void {
        $this->resetAfterTest(true);

        $file = $this->create_test_file('test_it_does_not_remove_non_orphaned_files.test');
        self::assertTrue($this->file_is_readable($file));

        $this->execute(new orphan_cleaner(false));

        self::assertTrue($this->file_is_readable($file));
    }

    /**
     * The file pool is $CFG->filedir, wherever config.php puts it: with it moved, the default
     * dataroot/filedir is not scanned.
     */
    public function test_it_scans_cfg_filedir(): void {
        global $CFG, $DB;
        $this->resetAfterTest(true);

        $file = $this->create_test_file('test_it_scans_cfg_filedir.test');
        $DB->delete_records('files', ['id' => $file->get_id()]); // Make it orphaned.

        $CFG->filedir = make_request_directory();
        $cleaner = new orphan_cleaner(false);
        $this->execute($cleaner);
        $this->assertSame([realpath($CFG->filedir)], $cleaner->get_scanned_directories());
        $this->assertTrue($this->file_is_readable($file));

        // Control: back on the real pool, the orphan goes.
        unset($CFG->filedir);
        $this->execute(new orphan_cleaner(false));
        $this->assertFalse($this->file_is_readable($file));
    }

    /**
     * A missing file pool is skipped, not scanned from the file system root.
     */
    public function test_it_skips_a_missing_directory(): void {
        global $CFG;
        $this->resetAfterTest(true);

        $CFG->filedir = make_request_directory() . '/missing';
        // A dry run, so a broken guard could only read the file system root, never delete there.
        $cleaner = new orphan_cleaner(true);
        $output = $this->execute($cleaner);

        $this->assertSame([], $cleaner->get_scanned_directories());
        $this->assertStringContainsString('skipping', $output);
    }

    /**
     * The automated backup destination, a flat directory of backup files, is never scanned.
     */
    public function test_it_does_not_scan_the_backup_destination(): void {
        $this->resetAfterTest(true);

        $destination = make_request_directory();
        mkdir($destination . '/00');
        file_put_contents($destination . '/00/backup.mbz', 'backup');
        set_config('backup_auto_destination', $destination, 'backup');

        $cleaner = new orphan_cleaner(false);
        $this->execute($cleaner);

        $this->assertFileExists($destination . '/00/backup.mbz');
        $this->assertNotContains(realpath($destination), $cleaner->get_scanned_directories());
    }

    /**
     * Creates a test file in component 'course', path '/orphanfiles/'.
     *
     * @param string $filename The filename to create.
     * @return stored_file The created file object.
     */
    private function create_test_file($filename) {
        return $this->create_file('course', '/orphanfiles/', $filename);
    }
}
