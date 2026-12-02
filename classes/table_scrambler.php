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

use invalid_parameter_exception;
use xmldb_table;

/**
 * Scrambles fields of a table with values taken from the same field in the table's rows.
 *
 * Each field gets a temporary pool of the table's own distinct values and a prime of its own; the row
 * with id N takes pool entry (N % prime) + 1. Different primes per field mean that the values a row ends
 * up with no longer belong together, while every value still looks real.
 *
 * @package     local_datacleaner
 * @copyright   2016 Daniel Thee Roperto <daniel.roperto@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class table_scrambler {
    /**
     * Temporary table name prefix.
     */
    const TEMPORARY_TABLE_NAME_PREFIX = 'tmp_';

    /**
     * Gets the next prime after the given number.
     *
     * @param int $number
     * @return int
     * @throws invalid_parameter_exception
     */
    public static function get_prime_after($number) {
        $primes = self::get_primes();
        for ($i = 0; $i < count($primes); $i++) {
            if ($primes[$i] > $number) {
                return $primes[$i];
            }
        }
        throw new invalid_parameter_exception('Cannot find the next prime after [' . $number . '].');
    }

    /**
     * Gets $count consecutive primes, the first one the smallest prime at or above floor(sqrt($product)).
     *
     * Fewer than $count come back when the list of {@see get_primes()} runs out.
     *
     * @param int $count   Number of factors to return
     * @param int $product Product goal
     * @return int[] Factors.
     * @throws invalid_parameter_exception When floor(sqrt($product)) is above 997, the largest known prime.
     */
    public static function get_prime_factors($count, $product) {
        $primes = self::get_primes();

        $firstfactor = (int)sqrt($product);

        // If this number is a prime, use it as the first prime of the factors. Otherwise find the next prime.
        if (!in_array($firstfactor, $primes)) {
            $firstfactor = self::get_prime_after($firstfactor);
        }

        // Return $count primes starting from $firstfactor.
        $index = array_search($firstfactor, $primes);
        return array_slice($primes, $index, $count);
    }

    /**
     * The primes below 1000, the only ones {@see get_prime_after()} can return.
     *
     * @return int[]
     */
    private static function get_primes() {
        return [
            2, 3, 5, 7, 11, 13, 17, 19, 23, 29, 31, 37, 41, 43, 47, 53, 59, 61, 67, 71, 73, 79, 83, 89, 97, 101,
            103, 107, 109, 113, 127, 131, 137, 139, 149, 151, 157, 163, 167, 173, 179, 181, 191, 193, 197, 199,
            211, 223, 227, 229, 233, 239, 241, 251, 257, 263, 269, 271, 277, 281, 283, 293, 307, 311, 313, 317,
            331, 337, 347, 349, 353, 359, 367, 373, 379, 383, 389, 397, 401, 409, 419, 421, 431, 433, 439, 443,
            449, 457, 461, 463, 467, 479, 487, 491, 499, 503, 509, 521, 523, 541, 547, 557, 563, 569, 571, 577,
            587, 593, 599, 601, 607, 613, 617, 619, 631, 641, 643, 647, 653, 659, 661, 673, 677, 683, 691, 701,
            709, 719, 727, 733, 739, 743, 751, 757, 761, 769, 773, 787, 797, 809, 811, 821, 823, 827, 829, 839,
            853, 857, 859, 863, 877, 881, 883, 887, 907, 911, 919, 929, 937, 941, 947, 953, 967, 971, 977, 983,
            991, 997,
        ];
    }

    /**
     * table_scrambler constructor.
     *
     * @param string   $table            Table to scramble.
     * @param string[] $fieldstoscramble Fields to scramble.
     */
    public function __construct($table, array $fieldstoscramble) {
        $this->tabletoscramble = $table;
        $this->fieldstoscramble = $fieldstoscramble;
    }

    /**
     * Comma-separated ids of the only rows to change, or null for every row.
     *
     * Inlined into the SQL, so it must hold integers only.
     *
     * @var string|null
     */
    protected $changeonlyids;

    /** @var string[] */
    private $fieldstoscramble;

    /** @var int[] One prime per field, in the order of $fieldstoscramble. */
    private $primefactors;

    /** @var string */
    private $tabletoscramble;

    /** @var xmldb_table[] Value pools, keyed by field index. */
    private $temporarytables = [];

    /** @var bool Whether the pools leave out values found in rows that are not changed. */
    private $restrictvaluestoids = false;

    /**
     * Creates the temporary tables with the values to be used for scrambling.
     */
    public function create_temporary_tables() {
        global $DB;
        $recordcount = $DB->count_records($this->tabletoscramble);
        $fieldcount = count($this->fieldstoscramble);
        $this->primefactors = self::get_prime_factors($fieldcount, $recordcount);

        for ($i = 0; $i < $fieldcount; $i++) {
            $this->create_temporary_table($i);
        }
    }

    /**
     * Drops the temporary tables.
     */
    public function drop_temporary_tables() {
        global $DB;
        foreach ($this->temporarytables as $table) {
            $DB->get_manager()->drop_table($table);
        }
    }

    /**
     * Runs the scrambler.
     */
    public function execute() {
        $this->create_temporary_tables();
        $this->scramble();
        $this->drop_temporary_tables();
    }

    /**
     * Gets the fields to scramble.
     *
     * @return string[]
     */
    public function get_fields_to_scramble() {
        return $this->fieldstoscramble;
    }

    /**
     * Gets the table to scramble.
     *
     * @return string
     */
    public function get_table() {
        return $this->tabletoscramble;
    }

    /**
     * If provided, only the given $ids will be changed, all others will be kept unmodified.
     *
     * @param string|null $ids A comma-separated string with the ids that can be changed. Null means all.
     */
    public function set_change_only_ids($ids) {
        $this->changeonlyids = $ids;
    }

    /**
     * If true, the values to be scrambled will be restricted to the changed ids.
     *
     * The pools then leave out every value found in a row outside the change-only ids, so a value of a
     * row kept unchanged (e.g. a site admin's name) is never copied into a scrambled row.
     *
     * @param bool $istrue
     */
    public function set_restrict_values_to_changed_ids(bool $istrue = true) {
        $this->restrictvaluestoids = $istrue;
    }

    /**
     * Creates a temporary table with the values to be used for scrambling.
     *
     * @param int $index
     */
    private function create_temporary_table($index) {
        global $DB;
        $dbmanager = $DB->get_manager();

        $field = $this->fieldstoscramble[$index];
        $name = self::TEMPORARY_TABLE_NAME_PREFIX . $field;

        // Every pool is capped at the largest prime, not at this field's own: the smaller cap would change
        // the scrambled output. See https://github.com/catalyst/moodle-local_datacleaner/issues/17.
        $maxprime = end($this->primefactors);

        $table = new xmldb_table($name);
        $table->add_field('id', XMLDB_TYPE_INTEGER, 10, true, true, true);
        $table->add_field('value', XMLDB_TYPE_TEXT);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $dbmanager->create_temp_table($table);
        $this->temporarytables[$index] = $table;

        $where = '';
        $params = [];
        if ($this->restrictvaluestoids) {
            $excludedvalues = $this->get_values_to_exclude($field);
            if (!empty($excludedvalues)) {
                [$excludedsql, $params] = $DB->get_in_or_equal(
                    $excludedvalues,
                    SQL_PARAMS_NAMED,
                    'excluded',
                    false
                );
                $where = "WHERE $field $excludedsql";
            }
        }

        // The pool: the first $maxprime distinct values in order of their lowest row id, sorted by value and
        // numbered from 1 by the id sequence.
        $sql = <<<SQL
INSERT INTO {{$name}} (value) (
  SELECT unsorted.f
  FROM (
      SELECT norepeated.f
      FROM (
        SELECT MIN(id), {$field} f
        FROM {{$this->tabletoscramble}}
        {$where}
        GROUP BY f
        ORDER BY MIN(id) ASC
      ) as norepeated
      LIMIT {$maxprime}
  ) AS unsorted
  ORDER BY unsorted.f ASC
)
SQL;
        $DB->execute($sql, $params);
    }

    /**
     * Scrambles the data.
     *
     * A row whose pool entry (id % prime) + 1 does not exist, because the pool has fewer values than
     * the prime, gets an empty string.
     */
    private function scramble() {
        global $DB;

        $sets = [];
        for ($i = 0; $i < count($this->fieldstoscramble); $i++) {
            $field = $this->fieldstoscramble[$i];
            $name = self::TEMPORARY_TABLE_NAME_PREFIX . $field;
            $prime = $this->primefactors[$i];
            $sets[] = "{$field} = COALESCE((SELECT value FROM {{$name}} tmp_{$field}
                                WHERE tmp_{$field}.id = ((original.id % {$prime}) + 1)), '')";
        }
        $sets = implode(",\n", $sets);

        $where = is_null($this->changeonlyids) ? '' : "WHERE original.id IN ({$this->changeonlyids})";

        $sql = <<<SQL
UPDATE {{$this->tabletoscramble}} original
SET {$sets}
$where
SQL;

        $DB->execute($sql);
    }

    /**
     * Get the values of $fieldname in the rows that are not changed; empty when every row changes.
     *
     * @param string $fieldname
     * @return array
     */
    private function get_values_to_exclude(string $fieldname): array {
        global $DB;

        if (empty($this->changeonlyids)) {
            return [];
        }
        $records = $DB->get_records_select_menu(
            $this->tabletoscramble,
            "NOT id IN ({$this->changeonlyids})",
            fields: "id, $fieldname"
        );

        return array_values($records);
    }
}
