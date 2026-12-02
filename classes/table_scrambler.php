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
     * Is the number a prime?
     *
     * @param int $number
     * @return bool
     */
    public static function is_prime(int $number): bool {
        if ($number < 2) {
            return false;
        }
        if ($number % 2 === 0) {
            return $number === 2;
        }
        for ($divisor = 3; $divisor * $divisor <= $number; $divisor += 2) {
            if ($number % $divisor === 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Gets the smallest prime greater than the given number, computed on demand (no upper limit).
     *
     * @param int $number
     * @return int
     */
    public static function get_prime_after($number) {
        $candidate = max(2, (int) $number + 1);
        while (!self::is_prime($candidate)) {
            $candidate++;
        }
        return $candidate;
    }

    /**
     * Gets $count consecutive primes, the first one the smallest prime at or above floor(sqrt($product)).
     *
     * The primes are computed on demand, so a table of any size gets as many as it asks for.
     *
     * @param int $count   Number of factors to return
     * @param int $product Product goal
     * @return int[] Factors.
     */
    public static function get_prime_factors($count, $product) {
        $firstfactor = (int) sqrt($product);

        // If this number is a prime, use it as the first prime of the factors. Otherwise find the next prime.
        $factor = self::is_prime($firstfactor) ? $firstfactor : self::get_prime_after($firstfactor);

        $factors = [];
        for ($i = 0; $i < $count; $i++) {
            $factors[] = $factor;
            $factor = self::get_prime_after($factor);
        }
        return $factors;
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
     * Ids of the only rows to change, or null for every row.
     *
     * Inlined into the SQL (a bound list would pass the 65,535 parameters PostgreSQL allows), so
     * {@see set_change_only_ids()} keeps integers only. An empty list changes nothing.
     *
     * @var int[]|null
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
        foreach ($this->temporarytables as $index => $table) {
            $DB->get_manager()->drop_table($table);
            unset($this->temporarytables[$index]);
        }
    }

    /**
     * Runs the scrambler.
     *
     * The temporary tables are dropped whatever happens, so a failed run leaves none behind to break the next
     * one (a temporary table of the same name cannot be created twice in a session).
     */
    public function execute() {
        if ($this->changeonlyids === []) {
            return;
        }
        try {
            $this->create_temporary_tables();
            $this->scramble();
        } finally {
            $this->drop_temporary_tables();
        }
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
     * Each id is cast to an integer, since the list is inlined into the SQL.
     *
     * @param array|null $ids Ids of the rows that may change; null means every row, an empty list none.
     */
    public function set_change_only_ids(?array $ids) {
        $this->changeonlyids = $ids === null ? null : array_values(array_unique(array_map('intval', $ids)));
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

        // A value kept by a row that does not change stays out of the pool. One NOT EXISTS over the table
        // does it with no bound parameter, whatever the number of rows kept (a list of values would pass the
        // 65,535 parameters PostgreSQL allows).
        $where = '';
        if ($this->restrictvaluestoids && !empty($this->changeonlyids)) {
            $ids = implode(',', $this->changeonlyids);
            $where = "WHERE NOT EXISTS (
          SELECT 1 FROM {{$this->tabletoscramble}} kept
          WHERE kept.{$field} = src.{$field} AND NOT kept.id IN ({$ids})
        )";
        }

        // The pool: the first $maxprime distinct values in order of their lowest row id, sorted by value and
        // numbered from 1 by the id sequence.
        $sql = <<<SQL
INSERT INTO {{$name}} (value) (
  SELECT unsorted.f
  FROM (
      SELECT norepeated.f
      FROM (
        SELECT MIN(src.id), src.{$field} f
        FROM {{$this->tabletoscramble}} src
        {$where}
        GROUP BY f
        ORDER BY MIN(id) ASC
      ) as norepeated
      LIMIT {$maxprime}
  ) AS unsorted
  ORDER BY unsorted.f ASC
)
SQL;
        $DB->execute($sql);
    }

    /**
     * Scrambles the data.
     *
     * A row whose pool entry (id % prime) + 1 does not exist, because the pool has fewer values than
     * the prime, gets an empty string. Protected so that a test can make it fail after the temporary tables exist.
     */
    protected function scramble() {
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

        $where = is_null($this->changeonlyids) ? '' : 'WHERE original.id IN (' . implode(',', $this->changeonlyids) . ')';

        $sql = <<<SQL
UPDATE {{$this->tabletoscramble}} original
SET {$sets}
$where
SQL;

        $DB->execute($sql);
    }
}
