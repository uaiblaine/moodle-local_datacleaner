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

namespace cleaner_datacleanerprobe;

/**
 * A cleaner that only counts its runs, for the tests of the wash doors.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /** @var string Name printed in the wash output. */
    const TASK = 'Probe';

    /** @var int How many times execute() ran. */
    public static $runs = 0;

    /** @var bool Whether execute() throws after counting its run. */
    public static $throw = false;

    /**
     * Count the run, and fail when asked to.
     *
     * @throws \RuntimeException When {@see $throw} is set.
     */
    public static function execute() {
        self::$runs++;
        if (self::$throw) {
            throw new \RuntimeException('The probe fails on purpose.');
        }
    }

    /**
     * Run a task of $steps steps, for the progress output tests.
     *
     * @param int $steps Number of steps.
     */
    public static function run_task(int $steps): void {
        static::new_task($steps);
        for ($i = 0; $i < $steps; $i++) {
            static::next_step();
        }
    }
}
