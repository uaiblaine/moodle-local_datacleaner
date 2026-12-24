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
     * A personal calendar event, a personal feed and an attempt at a question left by an earlier wash go though no user is
     * left to remove; a dry run keeps them.
     */
    public function test_rows_of_users_removed_earlier_go(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        set_config('keepusernames', $user->username, 'cleaner_delete_users');
        $event = fn(int $userid) => (int) $DB->insert_record('event', (object) [
            'name' => 'Clinic', 'description' => '', 'modulename' => '', 'eventtype' => 'user', 'uuid' => '',
            'userid' => $userid,
        ]);
        $feed = fn(int $userid) => (int) $DB->insert_record('event_subscriptions', (object) [
            'url' => 'https://calendar.example.com/feed.ics', 'userid' => $userid, 'eventtype' => 'user', 'name' => 'Feed',
        ]);
        $step = function (int $userid) use ($DB): int {
            $usage = $DB->insert_record('question_usages', (object) [
                'contextid' => SYSCONTEXTID, 'component' => 'mod_quiz', 'preferredbehaviour' => 'deferredfeedback',
            ]);
            $attempt = $DB->insert_record('question_attempts', (object) [
                'questionusageid' => $usage, 'slot' => 1, 'behaviour' => 'manualgraded', 'questionid' => 1, 'maxmark' => 1,
                'minfraction' => 0, 'timemodified' => 1,
            ]);
            return (int) $DB->insert_record('question_attempt_steps', (object) [
                'questionattemptid' => $attempt, 'sequencenumber' => 0, 'state' => 'todo', 'timecreated' => 1,
                'userid' => $userid,
            ]);
        };
        $write = fn(int $userid) => [
            'event' => $event($userid), 'event_subscriptions' => $feed($userid), 'question_attempt_steps' => $step($userid),
        ];
        $leftover = $write(999999999);
        $kept = $write((int) $user->id);

        new clean(['dryrun' => true]);
        $this->assertStringContainsString('No users to delete.', $this->execute());
        foreach ($leftover as $table => $id) {
            $this->assertTrue($DB->record_exists($table, ['id' => $id]), $table);
        }

        new clean(['dryrun' => false]);
        $output = $this->execute();
        $this->assertStringContainsString('No users to delete.', $output);
        $this->assertStringContainsString('Deleted 1 personal calendar events of removed users.', $output);
        $this->assertStringContainsString('Deleted 1 personal calendar feeds of removed users.', $output);
        $this->assertStringContainsString('Deleted 1 steps of the question attempts of removed users.', $output);
        foreach ($leftover as $table => $id) {
            $this->assertFalse($DB->record_exists($table, ['id' => $id]), $table);
        }
        foreach ($kept as $table => $id) {
            $this->assertTrue($DB->record_exists($table, ['id' => $id]), $table);
        }
    }

    /**
     * Forum posts and wiki pages whose author an earlier wash removed: the text of the posts goes and the guest account becomes
     * the author, which a dry run does not do. Two pages of one title cannot both be the guest's, so the second is left as it is.
     */
    public function test_shared_rows_of_users_removed_earlier_get_the_guest(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        set_config('keepusernames', $user->username, 'cleaner_delete_users');
        $guest = (int) guest_user()->id;
        $discuss = fn(int $starter, int $last) => (int) $DB->insert_record('forum_discussions', (object) [
            'course' => 1, 'forum' => 1, 'name' => 'Title', 'userid' => $starter, 'usermodified' => $last,
        ]);
        $post = fn(int $discussion, int $userid) => (int) $DB->insert_record('forum_posts', (object) [
            'discussion' => $discussion, 'userid' => $userid, 'subject' => 'Title', 'message' => 'Text', 'attachment' => '',
        ]);
        $page = fn(int $userid, string $title) => (int) $DB->insert_record('wiki_pages', (object) [
            'subwikiid' => 1, 'title' => $title, 'cachedcontent' => 'Text', 'userid' => $userid,
        ]);
        $version = fn(int $userid) => (int) $DB->insert_record('wiki_versions', (object) [
            'pageid' => 1, 'content' => 'Text', 'userid' => $userid,
        ]);
        $keptid = (int) $user->id;
        $theirs = $discuss(999999999, $keptid);
        $answered = $discuss($keptid, 999999998);
        $post($theirs, 999999999);
        $post($answered, $keptid);
        $post($answered, 0);
        foreach ([[999999999, 'A'], [999999998, 'A'], [999999999, 'B'], [$keptid, 'C'], [0, 'D']] as [$author, $title]) {
            $page($author, $title);
        }
        array_map($version, [999999999, $keptid, 0]);
        $state = fn() => [
            array_values($DB->get_records_menu('forum_posts', null, 'id', 'id, message')),
            array_values(array_map('array_values', array_map('get_object_vars', $DB->get_records(
                'forum_discussions',
                null,
                'id',
                'id, name, userid, usermodified'
            )))),
            array_map('intval', $DB->get_fieldset_select('forum_posts', 'userid', '1 = 1 ORDER BY id')),
            array_map('intval', $DB->get_fieldset_select('wiki_pages', 'userid', '1 = 1 ORDER BY id')),
            array_map('intval', $DB->get_fieldset_select('wiki_versions', 'userid', '1 = 1 ORDER BY id')),
        ];
        $before = $state();

        new clean(['dryrun' => true]);
        $this->execute();
        $this->assertSame($before, $state());

        new clean(['dryrun' => false]);
        // The second run finds the guest's page of the first beside the one it left.
        $output = $this->execute();
        $this->execute();
        $this->assertStringContainsString('Emptied 1 forum posts of removed users.', $output);
        [$messages, $discussions, $authors, $pageauthors, $versionauthors] = $state();
        $this->assertSame(['', 'Text', 'Text'], $messages);
        $this->assertEquals([
            [$theirs, get_string('forumsubjectdeleted', 'forum'), $guest, $keptid],
            [$answered, 'Title', $keptid, $guest],
        ], $discussions);
        $this->assertSame([$guest, $keptid, 0], $authors);
        $this->assertSame([$guest, 999999998, $guest, $keptid, 0], $pageauthors);
        $this->assertSame([$guest, $keptid, 0], $versionauthors);
        $this->assertEquals([1, 0, 0], $DB->get_fieldset_select('forum_posts', 'deleted', '1 = 1 ORDER BY id'));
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
