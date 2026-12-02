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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of which values the users cleaner may copy onto the scrambled accounts.
 *
 * The fixture makes the scrambler's choice deterministic: 20 cleaned users with consecutive ids cover every
 * pool position each field's prime can reach (22 user rows give the primes 5 and 7 for a group of two fields,
 * 5, 7, 11 and 13 for four), and the kept administrator's values sort right after the empty string, so they sit
 * at the second position of the pool. Without the restriction a cleaned user takes them.
 *
 * @package    cleaner_users
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class scramble_scope_test extends \advanced_testcase {
    /** @var string[] Free-text values only the kept administrator holds, by field. */
    private const ADMIN_VALUES = [
        'alternatename' => 'aa admin alternate',
        'department' => 'aa admin department',
        'address' => 'aa admin street',
        'city' => 'aa admin city',
    ];

    /** @var \stdClass A site administrator kept by keepsiteadmins. */
    private \stdClass $admin;

    /** @var int[] Ids of the cleaned users. */
    private array $cleaned = [];

    /**
     * A kept administrator with values nobody else holds, and 20 cleaned users sharing the locale values.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();

        $locale = ['country' => 'BR', 'lang' => 'en', 'calendartype' => 'gregorian', 'timezone' => 'America/Sao_Paulo'];
        $this->admin = $this->getDataGenerator()->create_user(['username' => 'kept.admin'] + self::ADMIN_VALUES + $locale);
        set_config('siteadmins', $CFG->siteadmins . ',' . $this->admin->id);

        for ($i = 1; $i <= 20; $i++) {
            $user = $this->getDataGenerator()->create_user([
                'alternatename' => "zz alternate {$i}",
                'department' => "zz department {$i}",
                'address' => "zz street {$i}",
                'city' => "zz city {$i}",
            ] + $locale);
            $this->cleaned[] = (int) $user->id;
        }
    }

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
     * Values of one field on the cleaned users.
     *
     * @param string $field The user field.
     * @return string[] The values.
     */
    private function cleaned_values(string $field): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($this->cleaned);
        return $DB->get_fieldset_select('user', $field, "id {$insql}", $params);
    }

    /**
     * Data provider: the free-text fields of each restricted group.
     *
     * @return array
     */
    public static function restricted_field_provider(): array {
        return [
            'other names' => ['alternatename'],
            'department' => ['department'],
            'address' => ['address'],
            'city' => ['city'],
        ];
    }

    /**
     * A kept administrator's free-text value never lands on a scrambled account, and stays on the administrator.
     *
     * @param string $field The user field.
     */
    #[DataProvider('restricted_field_provider')]
    public function test_kept_admin_values_never_reach_cleaned_users(string $field): void {
        global $DB;

        $this->run_cleaner();

        $values = $this->cleaned_values($field);
        $this->assertNotContains(self::ADMIN_VALUES[$field], $values);
        // Control: the cleaned users were scrambled from their own values, and the administrator kept the value.
        $this->assertContains("zz {$this->label($field)} 2", $values);
        $this->assertSame(self::ADMIN_VALUES[$field], $DB->get_field('user', $field, ['id' => $this->admin->id]));
    }

    /**
     * Country, language, calendar type and time zone draw from the values every account shares, the kept
     * administrator's included, instead of being emptied.
     *
     * The pool of a field holds its distinct values (here the guest's and administrator's defaults and the shared
     * one), so a row whose position passes the pool's end gets an empty value, as in every group; restricting
     * the pool would leave out the shared value too and empty every cleaned user's country and time zone.
     */
    public function test_locale_fields_keep_common_values(): void {
        $this->run_cleaner();

        $this->assertContains('BR', $this->cleaned_values('country'));
        $this->assertContains('America/Sao_Paulo', $this->cleaned_values('timezone'));
    }

    /**
     * The word the fixture puts in the cleaned users' value of a field.
     *
     * @param string $field The user field.
     * @return string The word.
     */
    private function label(string $field): string {
        return match ($field) {
            'alternatename' => 'alternate',
            'address' => 'street',
            default => $field,
        };
    }
}
