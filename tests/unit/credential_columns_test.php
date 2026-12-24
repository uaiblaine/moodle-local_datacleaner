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
 * Every column of core named like a credential is cleared by a wash or was read and left on purpose.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\cleaner_core\clean::class)]
#[CoversClass(\cleaner_users\clean::class)]
final class credential_columns_test extends advanced_testcase {
    use core_schema;

    /** Columns that stay, by the reason. */
    private const REVIEWED = [
        // Opens an activity, a course or a group of the copy itself, not a service.
        'bigbluebuttonbn.guestpassword', 'bigbluebuttonbn.moderatorpass', 'bigbluebuttonbn.viewerpass',
        'course_request.password', 'enrol.password', 'groups.enrolmentkey', 'lesson.password',
        'lesson_overrides.password', 'quiz.password', 'quiz_overrides.password',
        'quizaccess_seb_quizsettings.allowedbrowserexamkeys', 'quizaccess_seb_quizsettings.quitpassword',
        // Public: an identifier, a public key, an address or the name of a sort order.
        'enrol_lti_app_registration.accesstokenurl', 'enrol_lti_deployment.legacyconsumerkey',
        'enrol_lti_lti2_consumer.consumerkey', 'enrol_lti_lti2_consumer.consumerkey256',
        'enrol_lti_lti2_context.lticontextkey', 'enrol_lti_lti2_resource_link.ltiresourcelinkkey',
        'enrol_lti_lti2_tool_proxy.toolproxykey', 'enrol_lti_lti2_user_result.ltiuserkey',
        'enrol_lti_users.consumerkey', 'glossary_formats.sortkey', 'mnet_host.public_key', 'cache_filters.md5key',
        'lock_db.resourcekey',
        // Short-lived or useless without a secret the wash removes.
        'enrol_lti_lti2_share_key.sharekey', 'lti.servicesalt', 'messageinbound_datakeys.datakey',
        'mnet_session.token',
        // The cleaned users get none; the kept users sign in with theirs.
        'user.password',
    ];

    /**
     * The columns the two cleaners delete with their row or empty, as 'table.column' or 'table' for whole rows.
     *
     * @return string[]
     */
    private static function cleared(): array {
        $cleared = array_merge(\cleaner_core\clean::SERVER_TABLES, \cleaner_core\clean::INTEGRATION_TABLES);
        foreach (\cleaner_core\clean::SECRET_ROWS as [$table, $column]) {
            $cleared[] = $column === null ? $table : "{$table}.{$column}";
        }
        foreach (\cleaner_core\clean::LTI_ROWS as [$table, $column]) {
            $cleared[] = "{$table}.{$column}";
        }
        foreach (\cleaner_users\clean::SECRET_ROWS as [$table, , $column]) {
            $cleared[] = $column === null ? $table : "{$table}.{$column}";
        }
        return $cleared;
    }

    /**
     * A credential column core adds fails here until a cleaner clears it or somebody lists why it stays.
     */
    public function test_every_credential_column_is_cleared_or_reviewed(): void {
        $cleared = self::cleared();
        $left = [];
        $found = [];
        foreach (self::core_schema()->getTables() as $table) {
            foreach ($table->getFields() as $field) {
                if (
                    !in_array($field->getType(), [XMLDB_TYPE_CHAR, XMLDB_TYPE_TEXT])
                    || !local\secrets::is_secret_name($field->getName())
                ) {
                    continue;
                }
                $column = $table->getName() . '.' . $field->getName();
                $found[] = $column;
                if (!in_array($table->getName(), $cleared, true) && !in_array($column, $cleared, true)) {
                    $left[] = $column;
                }
            }
        }

        // The scan reached core's tables and a plugin's.
        foreach (['badge_backpack.password', 'registration_hubs.token', 'tool_mfa.secret'] as $column) {
            $this->assertContains($column, $found);
        }
        $this->assertSame([], array_values(array_diff($left, self::REVIEWED)));
    }
}
