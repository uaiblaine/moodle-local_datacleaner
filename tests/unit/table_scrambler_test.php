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

use local_datacleaner\table_scrambler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Testcase for table_scrambler
 *
 * @package     local_datacleaner
 * @copyright   2016 Daniel Thee Roperto <daniel.roperto@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(table_scrambler::class)]
final class table_scrambler_test extends advanced_testcase {
    /**
     * Drop the temporary tables a failed test left behind; the reset after a test does not, and the next test
     * could not create them again.
     */
    protected function tearDown(): void {
        global $DB;

        $dbmanager = $DB->get_manager();
        foreach (['test_names', 'tmp_first', 'tmp_last'] as $name) {
            if ($dbmanager->table_exists($name)) {
                $dbmanager->drop_table(new xmldb_table($name));
            }
        }
        parent::tearDown();
    }

    /**
     * Data provider for test_it_creates_sorted_temporary_tables.
     *
     * @return array
     */
    public static function provider_for_it_creates_sorted_temporary_tables(): array {
        return [
            'unrepeated' => [
                self::create_test_data_array(),
                [
                    ['id' => '1', 'value' => 'Bill'],
                    ['id' => '2', 'value' => 'David'],
                    ['id' => '3', 'value' => 'Nicholas'],
                ],
                [
                    ['id' => '1', 'value' => 'Hoobin'],
                    ['id' => '2', 'value' => 'Jones'],
                    ['id' => '3', 'value' => 'Smith'],
                ],
            ],
            'repeated'   => [
                [
                    ['first' => 'John', 'last' => 'Smith'],
                    ['first' => 'John', 'last' => 'Doe'],
                    ['first' => 'Daniel', 'last' => 'Silva'],
                    ['first' => 'Daniel', 'last' => 'Roperto'],
                    ['first' => 'Brendan', 'last' => 'Heywood'],
                    ['first' => 'Nicholas', 'last' => 'Hoobin'],
                ],
                [
                    ['id' => '1', 'value' => 'Brendan'],
                    ['id' => '2', 'value' => 'Daniel'],
                    ['id' => '3', 'value' => 'John'],
                ],
                [
                    ['id' => '1', 'value' => 'Doe'],
                    ['id' => '2', 'value' => 'Silva'],
                    ['id' => '3', 'value' => 'Smith'],
                ],
            ],
        ];
    }

    /**
     * Data provider for test_it_scrambles_names.
     *
     * @return array
     */
    public static function provider_for_it_scrambles_names(): array {
        return [
            [null, [
                ['id' => '1', 'first' => 'David', 'last' => 'Jones'],
                ['id' => '2', 'first' => 'Bill', 'last' => 'Smith'],
                ['id' => '3', 'first' => 'David', 'last' => 'Hoobin'],
                ['id' => '4', 'first' => 'Bill', 'last' => 'Jones'],
                ['id' => '5', 'first' => 'David', 'last' => 'Smith'],
                ['id' => '6', 'first' => 'Bill', 'last' => 'Hoobin'],
            ]],
            [[3, 4, 5, 6], [
                ['id' => '1', 'first' => 'David', 'last' => 'Smith'],
                ['id' => '2', 'first' => 'Nicholas', 'last' => 'Hoobin'],
                ['id' => '3', 'first' => 'David', 'last' => 'Hoobin'],
                ['id' => '4', 'first' => 'Bill', 'last' => 'Jones'],
                ['id' => '5', 'first' => 'David', 'last' => 'Smith'],
                ['id' => '6', 'first' => 'Bill', 'last' => 'Hoobin'],
            ]],
        ];
    }

    /**
     * Data provider for test_the_next_prime_after.
     *
     * @return array
     */
    public static function provider_for_the_next_prime_after(): array {
        return [
            [0, 2],
            [1, 2],
            [2, 3],
            [919, 929],
        ];
    }

    /**
     * Data provider for test_the_prime_factors.
     *
     * @return array
     */
    public static function provider_for_the_prime_factors(): array {
        return [
            [2, 1, [2, 3]],
            [2, 3, [2, 3]],
            [2, 6, [2, 3]],
            [2, 24, [5, 7]],
        ];
    }

    /**
     * Tests that the temporary tables are created with the correct data, sorted and without duplicates.
     *
     * Each table keeps the field's first distinct values in id order, up to the largest prime that
     * {@see table_scrambler::get_prime_factors()} returns for the record count (six records and two fields give
     * [2, 3]), then sorts them, so three values per table.
     *
     * @param array $inputdata Input records for the test table.
     * @param array $expectedfirst Expected data in the temporary first name table.
     * @param array $expectedlast Expected data in the temporary last name table.
     * @return void
     */
    #[DataProvider('provider_for_it_creates_sorted_temporary_tables')]
    public function test_it_creates_sorted_temporary_tables($inputdata, $expectedfirst, $expectedlast): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data($inputdata);

        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->create_temporary_tables();

        // Check first name table.
        $data = $DB->get_records('tmp_first', null, 'id ASC');
        self::assertCount(count($expectedfirst), $data);
        for ($i = 0; $i < count($expectedfirst); $i++) {
            self::assertSame($expectedfirst[$i], (array)($data[$i + 1]));
        }

        // Check last name table.
        $data = $DB->get_records('tmp_last', null, 'id ASC');
        self::assertCount(count($expectedlast), $data);
        for ($i = 0; $i < count($expectedlast); $i++) {
            self::assertSame($expectedlast[$i], (array)($data[$i + 1]));
        }

        // Drop test tables.
        $scrambler->drop_temporary_tables();
        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that the scrambler requires a table name and fields to be provided.
     *
     * @return void
     */
    public function test_it_requires_a_table_name_and_fields(): void {
        $scrambler = new table_scrambler('table', ['name', 'address']);
        self::assertSame('table', $scrambler->get_table());
        self::assertSame(['name', 'address'], $scrambler->get_fields_to_scramble());
    }

    /**
     * Tests that the names are scrambled only for the records with the provided ids.
     *
     * @param int[]|null $except Ids of the rows to scramble; null scrambles every row.
     * @param array $expected Expected table data after scrambling.
     * @return void
     */
    #[DataProvider('provider_for_it_scrambles_names')]
    public function test_it_scrambles_names($except, $expected): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data();

        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids($except);
        $scrambler->execute();

        // Check if it was properly scrambled.
        $scrambled = $DB->get_records('test_names', null, 'id ASC');
        self::assertCount(count($expected), $scrambled);
        for ($i = 0; $i < count($expected); $i++) {
            self::assertSame($expected[$i], (array)($scrambled[$i + 1]));
        }

        // Drop test table.
        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that scrambling can restrict replacement values to the changed IDs.
     *
     * @return void
     */
    public function test_it_scrambles_using_only_values_from_changed_ids(): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data();
        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids([3, 4, 5, 6]);
        $scrambler->set_restrict_values_to_changed_ids();
        $scrambler->execute();

        $scrambled = $DB->get_records('test_names', null, 'id ASC');

        // Assert that the first and last names of the first two records are not changed.
        self::assertSame('David', $scrambled[1]->first);
        self::assertSame('Smith', $scrambled[1]->last);
        self::assertSame('Nicholas', $scrambled[2]->first);
        self::assertSame('Hoobin', $scrambled[2]->last);

        // Assert that the names of the first two records are not used in the other records.
        for ($i = 3; $i <= 6; $i++) {
            self::assertNotSame('David', $scrambled[$i]->first);
            self::assertNotSame('Smith', $scrambled[$i]->last);
            self::assertNotSame('Nicholas', $scrambled[$i]->first);
            self::assertNotSame('Hoobin', $scrambled[$i]->last);
        }

        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that more retained rows than a statement may bind parameters (65,535 on PostgreSQL) still scramble:
     * the values of the rows kept unchanged leave the pool through a sub-query, not a list of parameters.
     *
     * @return void
     */
    public function test_it_excludes_retained_values_without_a_parameter_per_value(): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data([]);
        $rows = [];
        for ($i = 1; $i <= 66000; $i++) {
            $rows[] = ['first' => "f{$i}", 'last' => "l{$i}"];
        }
        foreach (array_chunk($rows, 5000) as $chunk) {
            $DB->insert_records('test_names', $chunk);
        }

        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids([1, 2, 3]);
        $scrambler->set_restrict_values_to_changed_ids();
        $scrambler->execute();

        $scrambled = $DB->get_records('test_names', null, 'id ASC', 'id, first, last', 0, 4);
        // The three changed rows take a value from the pool of the changed rows only, or an empty one when the
        // pool is shorter than the prime; never the value of a retained row.
        foreach ([1, 2, 3] as $id) {
            self::assertContains($scrambled[$id]->first, ['', 'f1', 'f2', 'f3']);
            self::assertContains($scrambled[$id]->last, ['', 'l1', 'l2', 'l3']);
        }
        // Control: a retained row is unchanged.
        self::assertSame('f4', $scrambled[4]->first);
        self::assertSame(66000, $DB->count_records('test_names'));

        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that the ids to change are cast to integers before they reach the SQL: an id carrying SQL changes
     * only the row its integer part names.
     *
     * @return void
     */
    public function test_change_only_ids_are_integers(): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data();
        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids(['3', '4 OR 1=1']);
        $scrambler->execute();

        $scrambled = $DB->get_records('test_names', null, 'id ASC');
        // Rows outside 3 and 4 are unchanged.
        self::assertSame('David', $scrambled[1]->first);
        self::assertSame('Smith', $scrambled[1]->last);
        self::assertSame('Sarah', $scrambled[6]->first);
        // Control: row 4 was scrambled (Daniel Roperto becomes Bill Jones, as in provider_for_it_scrambles_names).
        self::assertSame('Bill', $scrambled[4]->first);
        self::assertSame('Jones', $scrambled[4]->last);

        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that an empty list of ids changes nothing and never builds an empty IN list.
     *
     * @return void
     */
    public function test_empty_change_only_ids_change_nothing(): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data();
        $before = $DB->get_records('test_names', null, 'id ASC');

        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids([]);
        $scrambler->set_restrict_values_to_changed_ids();
        $scrambler->execute();

        self::assertEquals($before, $DB->get_records('test_names', null, 'id ASC'));
        // Control: null changes every row.
        $scrambler->set_change_only_ids(null);
        $scrambler->execute();
        self::assertNotEquals($before, $DB->get_records('test_names', null, 'id ASC'));

        $DB->get_manager()->drop_table($table);
    }

    /**
     * Tests that the temporary tables are dropped when the scrambling fails, so a second run can create them.
     *
     * @return void
     */
    public function test_temporary_tables_dropped_when_scramble_fails(): void {
        global $DB;
        $this->resetAfterTest(true);

        $table = $this->create_test_data();
        $failing = new class ('test_names', ['first', 'last']) extends table_scrambler {
            /**
             * Fail after the temporary tables exist.
             *
             * @throws \coding_exception Always.
             */
            protected function scramble(): void {
                throw new \coding_exception('scramble failed');
            }
        };
        try {
            $failing->execute();
            self::fail('The scramble should have failed.');
        } catch (\coding_exception $e) {
            self::assertStringContainsString('scramble failed', $e->getMessage());
        }

        $dbmanager = $DB->get_manager();
        self::assertFalse($dbmanager->table_exists('tmp_first'));
        self::assertFalse($dbmanager->table_exists('tmp_last'));
        // Control: a new run creates the tables again and scrambles.
        $scrambler = new table_scrambler('test_names', ['first', 'last']);
        $scrambler->set_change_only_ids([4]);
        $scrambler->execute();
        self::assertSame('Bill', $DB->get_field('test_names', 'first', ['id' => 4]));

        $dbmanager->drop_table($table);
    }

    /**
     * Tests that primes are computed past 997, the end of the list the scrambler used to carry: a table of
     * more than about 945,000 rows needs them.
     *
     * @return void
     */
    public function test_primes_have_no_upper_limit(): void {
        self::assertSame(1000003, table_scrambler::get_prime_after(999999));
        // The square root of 2,000,000 is 1414.2; the first prime at or above 1414 is 1423.
        self::assertSame([1423, 1427, 1429], table_scrambler::get_prime_factors(3, 2000000));
        self::assertTrue(table_scrambler::is_prime(1009));
        self::assertFalse(table_scrambler::is_prime(1001));
        self::assertFalse(table_scrambler::is_prime(1));
    }

    /**
     * Tests that the two prime factors returned for 14351 multiply to at least 113 * 127 (= 14351) and at most 127 * 131.
     *
     * @return void
     */
    public function test_the_2_prime_factors_for_14351_are_113_127(): void {
        $factors = table_scrambler::get_prime_factors(2, 14351);
        $product = array_product($factors);
        self::assertGreaterThanOrEqual(113 * 127, $product);
        // The current algorithm returns [127, 131]; a different one may return a smaller product, never a larger one.
        self::assertLessThanOrEqual(127 * 131, $product);
    }

    /**
     * Tests that the next prime after a number is correct.
     *
     * @param int $number Input number.
     * @param int $expected Expected next prime.
     * @return void
     */
    #[DataProvider('provider_for_the_next_prime_after')]
    public function test_the_next_prime_after($number, $expected): void {
        $next = table_scrambler::get_prime_after($number);
        self::assertSame($expected, $next);
    }

    /**
     * Tests that the prime factors returned are correct.
     *
     * @param int $count Number of factors to generate.
     * @param int $number Number to factorize.
     * @param int[] $expected Expected array of prime factors.
     * @return void
     */
    #[DataProvider('provider_for_the_prime_factors')]
    public function test_the_prime_factors($count, $number, $expected): void {
        $factors = table_scrambler::get_prime_factors($count, $number);
        self::assertSame($expected, $factors);
    }

    /**
     * Creates the test data table and fills it with the provided data.
     *
     * @param array|null $data Optional array of records to insert.
     * @return xmldb_table The created test table.
     */
    private function create_test_data($data = null) {
        global $DB;

        if (is_null($data)) {
            $data = self::create_test_data_array();
        }

        // Create test table.
        $dbmanager = $DB->get_manager();
        $table = new xmldb_table('test_names');
        $table->add_field('id', XMLDB_TYPE_INTEGER, 5, true, true, true);
        $table->add_field('first', XMLDB_TYPE_CHAR, 20);
        $table->add_field('last', XMLDB_TYPE_CHAR, 20);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbmanager->create_temp_table($table);

        // Fill some data.
        foreach ($data as $row) {
            $DB->insert_record('test_names', $row);
        }

        return $table;
    }

    /**
     * Returns the default test data array of names.
     *
     * @return array
     */
    private static function create_test_data_array() {
        return [
            ['first' => 'David', 'last' => 'Smith'],
            ['first' => 'Nicholas', 'last' => 'Hoobin'],
            ['first' => 'Bill', 'last' => 'Jones'],
            ['first' => 'Daniel', 'last' => 'Roperto'],
            ['first' => 'Brendan', 'last' => 'Heywood'],
            ['first' => 'Sarah', 'last' => 'Bryce'],
        ];
    }
}
