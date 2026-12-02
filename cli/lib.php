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

/**
 * Output helpers and the production safety checks, shared by cli/clean.php and the postwash scheduled task.
 *
 * @package    local_datacleaner
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_datacleaner\clean;
use local_datacleaner\lib;

/**
 * Print a message to the terminal.
 *
 * @param string $text      The text to print.
 * @param bool   $highlight Whether to add highlighting.
 */
function print_message($text, $highlight = false) {
    $highlightstart = "\033[1m";
    $highlightend = "\033[0m";

    if ($highlight) {
        echo "{$highlightstart}{$text}{$highlightend}\n";
    } else {
        echo $text;
    }
    clean::log($text);
}

/**
 * Print a reason for aborting.
 *
 * The first call in a process also prints a header built from $prefix, e.g. "Aborting for the following
 * reason(s):"; later calls print the reason only.
 *
 * @param string $prefix    The prefix to the reason header.
 * @param string $text      The text to print.
 * @param bool   $highlight Whether to highlight the text.
 */
function abort_message($prefix, $text, $highlight = false) {
    static $haverun = false;

    if (!$haverun) {
        print_message("{$prefix} for the following reason(s):\n");
        $haverun = true;
    }

    print_message($text, $highlight);
}

/**
 * Refuse to wash a site that may be production, printing every reason {@see lib::get_unsafe_reasons()} gives.
 *
 * An unsafe site makes the process exit with status 1, or throw when $isscheduledtask is set, unless $dryrun is
 * set. {@see clean::run_wash()} applies the same rule again, so a door that forgets this call still refuses.
 *
 * @param bool $dryrun If true, just reports potential issues without aborting.
 * @param bool $isscheduledtask If true, throws an exception instead of exiting to properly fail the scheduled task.
 * @param bool $force Skip only the check of the production URL stored in the database (the --force option).
 *
 * @return bool True if it is unsafe to proceed; only a dry run can return true.
 */
function safety_checks($dryrun, $isscheduledtask = false, $force = false) {
    $abort = $dryrun ? 'Would abort' : 'Aborting';

    $reasons = lib::get_unsafe_reasons((bool) $force);
    // A refused run prints its reasons and writes nothing, so say so before the first print_message().
    clean::set_refused(!empty($reasons));
    foreach ($reasons as $reason) {
        abort_message($abort, $reason . "\n", true);
    }
    $willdie = !empty($reasons);

    if ($willdie && !$dryrun) {
        if ($isscheduledtask) {
            throw new \moodle_exception('scheduledtaskpostwasherror', 'local_datacleaner');
        }
        exit(1);
    }

    return $willdie;
}
