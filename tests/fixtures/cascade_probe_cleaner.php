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

namespace cleaner_datacleanercascadeprobe;

/**
 * A cleaner that needs the cascade deletes and deletes one parent row, for the tests of the orphan sweep.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /** @var string Name printed in the wash output. */
    const TASK = 'Cascade probe';

    /** @var bool The wash prepares the cascade deletes, or the sweep, for this cleaner. */
    protected $needscascadedelete = true;

    /** @var string Table of the row execute() deletes. */
    public static $table = '';

    /** @var int Id of the row execute() deletes. */
    public static $id = 0;

    /** @var callable|null Called first in execute(), after the wash discovered the references and before the sweep. */
    public static $before = null;

    /**
     * Delete the parent row with plain SQL, as the users and courses cleaners do.
     */
    public static function execute() {
        global $DB;
        if (self::$before) {
            (self::$before)();
        }
        $DB->delete_records(self::$table, ['id' => self::$id]);
    }
}
