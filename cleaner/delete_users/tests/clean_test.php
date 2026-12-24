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

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the cleaner that removes users.
 *
 * What a whole wash leaves of the calendar is tested in local_datacleaner's cascade_delete_test.
 *
 * @package    cleaner_delete_users
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class clean_test extends \advanced_testcase {
    /**
     * Reset the options the cleaners share.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        new clean(['dryrun' => false, 'verbose' => false]);
    }

    /**
     * Leave the options as the other tests expect them.
     */
    protected function tearDown(): void {
        new clean(['dryrun' => false, 'verbose' => false]);
        parent::tearDown();
    }

    /**
     * A personal calendar event left by an earlier wash goes though no user is left to remove; a dry run keeps it.
     */
    public function test_events_of_users_removed_earlier_go(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        set_config('keepusernames', $user->username, 'cleaner_delete_users');
        $event = fn(int $userid) => (int) $DB->insert_record('event', (object) [
            'name' => 'Clinic', 'description' => '', 'modulename' => '', 'eventtype' => 'user', 'uuid' => '',
            'userid' => $userid,
        ]);
        $leftover = $event(999999999);
        $kept = $event((int) $user->id);

        new clean(['dryrun' => true]);
        $this->assertStringContainsString('No users to delete.', $this->execute());
        $this->assertTrue($DB->record_exists('event', ['id' => $leftover]));

        new clean(['dryrun' => false]);
        $output = $this->execute();
        $this->assertStringContainsString('No users to delete.', $output);
        $this->assertStringContainsString('Deleted 1 personal calendar events of removed users.', $output);
        $this->assertFalse($DB->record_exists('event', ['id' => $leftover]));
        $this->assertTrue($DB->record_exists('event', ['id' => $kept]));
    }

    /**
     * Run the cleaner and return what it printed.
     *
     * @return string
     */
    private function execute(): string {
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }
}
