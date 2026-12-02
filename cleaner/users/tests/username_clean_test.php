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

namespace cleaner_users;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the username handling of the users cleaner.
 *
 * @package    cleaner_users
 * @copyright  2026 ISB Bayern
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class username_clean_test extends \advanced_testcase {
    /**
     * Run the cleaner for real and discard its console output.
     */
    private function run_cleaner(): void {
        new clean(['dryrun' => false, 'verbose' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Function execute() must not abort when an account already holds a target username.
     *
     * The account holding it is cleaned too, so it ends on its own target username.
     */
    public function test_execute_renames_account_holding_target_username(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'production.user']);
        $squatter = $this->getDataGenerator()->create_user(['username' => clean::USERNAME_PREFIX . $user->id]);

        $this->run_cleaner();

        $this->assertSame(clean::USERNAME_PREFIX . $user->id, $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame(clean::USERNAME_PREFIX . $squatter->id, $DB->get_field('user', 'username', ['id' => $squatter->id]));
    }

    /**
     * Function execute() must rename cleaned users and keep the usernames of retained users.
     */
    public function test_execute_keeps_username_of_retained_users(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'production.user']);
        $retained = $this->getDataGenerator()->create_user(['username' => 'retained.user']);
        set_config('keepusernames', 'retained.user', 'cleaner_users');

        $this->run_cleaner();

        $this->assertSame(clean::USERNAME_PREFIX . $user->id, $DB->get_field('user', 'username', ['id' => $user->id]));
        $this->assertSame('retained.user', $DB->get_field('user', 'username', ['id' => $retained->id]));
    }

    /**
     * A retained user holding a cleaned user's target username keeps it, and the cleaned user gets the
     * first free user_<id>_<n> instead of breaking the unique index.
     */
    public function test_execute_avoids_retained_user_holding_target_username(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user(['username' => 'production.user']);
        $retained = $this->getDataGenerator()->create_user(['username' => clean::USERNAME_PREFIX . $user->id]);
        $other = $this->getDataGenerator()->create_user(['username' => 'other.user']);
        set_config('keepusernames', $retained->username, 'cleaner_users');

        $this->run_cleaner();

        $this->assertSame(clean::USERNAME_PREFIX . $user->id, $DB->get_field('user', 'username', ['id' => $retained->id]));
        $this->assertSame(clean::USERNAME_PREFIX . $user->id . '_1', $DB->get_field('user', 'username', ['id' => $user->id]));
        // Control: a cleaned user without a clash gets its plain target.
        $this->assertSame(clean::USERNAME_PREFIX . $other->id, $DB->get_field('user', 'username', ['id' => $other->id]));
    }

    /**
     * Usernames to keep may be separated by line breaks as well as commas.
     */
    public function test_keep_usernames_on_separate_lines(): void {
        global $DB;

        $this->resetAfterTest();
        $a = $this->getDataGenerator()->create_user(['username' => 'keep.a']);
        $b = $this->getDataGenerator()->create_user(['username' => 'keep.b']);
        $c = $this->getDataGenerator()->create_user(['username' => 'clean.c']);
        set_config('keepusernames', "keep.a\r\nkeep.b", 'cleaner_users');

        $this->run_cleaner();

        $this->assertSame('keep.a', $DB->get_field('user', 'username', ['id' => $a->id]));
        $this->assertSame('keep.b', $DB->get_field('user', 'username', ['id' => $b->id]));
        $this->assertSame(clean::USERNAME_PREFIX . $c->id, $DB->get_field('user', 'username', ['id' => $c->id]));
    }
}
