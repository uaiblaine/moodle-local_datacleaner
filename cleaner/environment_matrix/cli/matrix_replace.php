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
 * CLI script that applies the environment matrix on its own, without the other cleaners.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require_once(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/local/datacleaner/cli/lib.php');
require_once($CFG->dirroot . '/local/datacleaner/lib.php');

// Now get cli options.
[$options, $unrecognized] = cli_get_params(
    [
        'help' => false,
        'force' => false,
        'run' => false,
        'verbose' => false,
        'reset' => false,
    ],
    [
        'h' => 'help',
    ]
);

if ($unrecognized) {
    $unrecognized = implode("\n  ", $unrecognized);
    cli_error(get_string('cliunknowoption', 'admin', $unrecognized));
}

$help = "Standalone Environment matrix cleaner.

Options:
 -h, --help     Print out this help
     --run      Actually run the clean process
     --force    Skip the check of the production URL saved in the database (missing, or equal to this
                site's URL). The config.php flag, a production URL pinned in config.php and the
                Environment bar's production URL are always checked
     --verbose  Be noisy about what is being done or would be done
     --reset    Clear the values saved for other environments even when the matrix is set to keep them

Example:
\$sudo -u www-data /usr/bin/php local/datacleaner/cleaner/environment_matrix/cli/matrix_replace.php --run
";

if (!$options['run']) {
    echo $help;
    die();
}

if ($options['help']) {
    echo $help;
    die();
}

$options['dryrun'] = false;
\local_datacleaner\clean::set_options(['dryrun' => false, 'verbose' => (bool) $options['verbose']]);

// Exits on an unsafe site, see lib::get_unsafe_reasons(); --force skips only the stored production URL. The
// safeguards decide before anything is printed through the log: a refused run writes nothing.
safety_checks(false, false, $options['force']);
// On the terminal only: run_wash() logs it once it holds the wash lock.
if ($options['force']) {
    echo "\033[1m--force: the check of the production URL saved in the database is skipped.\033[0m\n";
}

// The cleaner's output goes to clean.log as well, as in cli/clean.php.
$CFG->mtrace_wrapper = 'local_datacleaner_mtrace_wrapper';

// The same door as cli/clean.php: run_wash() checks again and holds the wash lock.
$plugins = array_filter(
    \local_datacleaner\plugininfo\cleaner::get_plugins_by_sortorder(),
    fn($plugin) => $plugin->name === 'environment_matrix'
);
\local_datacleaner\clean::run_wash($plugins, $options + ['filter' => 'environment_matrix']);

\local_datacleaner\clean::log("Done.\n");
