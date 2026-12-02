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
 * CLI script to perform a data wash.
 *
 * @package    local_datacleaner
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(dirname(dirname(dirname(dirname(__FILE__)))) . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/../lib.php');

use local_datacleaner\clean;

[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'force' => false,
        'filter' => false,
        'run' => false,
        'run-pre-wash' => false,
        'run-post-wash' => false,
        'dryrun' => false,
        'verbose' => false,
        'reset' => false,
    ],
    [
        'h' => 'help',
        'v' => 'verbose',
    ]
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

$help = "Perform a datawash.

To configure this plugin goto $CFG->wwwroot/local/datacleaner/

Options:
 -h, --help           Print out this help
     --filter         Filter to a single exact cleaner step name
     --run            Run the full datawashing process
     --run-pre-wash   Run the washing process for the pre-restore step
     --run-post-wash  Run the washing process for the post-restore step
     --dryrun         Print an overview of what would run
     --force          Skip the check of the production URL saved in the database (missing, or equal
                      to this site's URL). The config.php flag, a production URL pinned in config.php
                      and the Environment bar's production URL are always checked
 -v, --verbose        Be noisy about what is being done or would be done

Environment matrix options
     --reset          Clear the values saved for other environments even when the matrix is set to keep them

Example:
\$sudo -u www-data /usr/bin/php local/datacleaner/cli/clean.php --run
";

if (
    !$options['run'] &&
    !$options['run-pre-wash'] &&
    !$options['run-post-wash'] &&
    !$options['filter'] &&
    !$options['dryrun']
) {
    echo $help;
    die();
}

if ($options['help']) {
    echo $help;
    die();
}

// Before the first message: a dry run must not write the log file or the config log.
clean::set_options(['dryrun' => (bool) $options['dryrun'], 'verbose' => (bool) $options['verbose']]);

// The safeguards decide before anything is printed through the log: a refused run writes nothing.
$wouldhavedied = safety_checks($options['dryrun'], false, $options['force']);
if ($wouldhavedied) {
    print_message("Remaining output lists the cleaners that would run once the safety issues are dealt with.\n");
}
// On the terminal only: run_wash() logs it once it holds the wash lock.
if ($options['force']) {
    echo "\033[1m--force: the check of the production URL saved in the database is skipped.\033[0m\n";
}

// Output goes through debugging(DEBUG_DEVELOPER), so --verbose must raise the debug level.
if ($options['verbose']) {
    $CFG->debug = DEBUG_DEVELOPER;
    $CFG->debugdisplay = 1;
    set_debugging(DEBUG_DEVELOPER, true);
}

// Divert all mtrace into datacleaner logger.
$CFG->mtrace_wrapper = 'local_datacleaner_mtrace_wrapper';

$plugins = \local_datacleaner\plugininfo\cleaner::get_enabled_plugins_by_sortorder();

if (!$plugins) {
    echo get_string('noplugins', 'local_datacleaner') . "\n";
    exit;
}

if ($options['dryrun']) {
    clean::log("=== DRY RUN ===\n");
}

// The context, lastwash and the filter are logged by run_wash() under the wash lock.
clean::run_wash($plugins, $options);

clean::log("Done.\n");
