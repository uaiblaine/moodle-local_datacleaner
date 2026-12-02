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
 * CLI script to list the contenthash of all files in the system.
 *
 * After a header line, prints each distinct contenthash of the {files} table, one per line; directory entries
 * ('.') are excluded.
 *
 * @package    local_datacleaner
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB;

// A header line, not a hash: a calling script can wait for it to know this script has started
// before it changes the ownership of the target directory.
echo "Remaining files...\n";

// Streamed row by row: a large site has millions of hashes.
$sql = "SELECT DISTINCT contenthash FROM {files} WHERE filename != '.'";
$result = $DB->get_recordset_sql($sql);
foreach ($result as $hash) {
    echo "{$hash->contenthash}\n";
}
$result->close();
