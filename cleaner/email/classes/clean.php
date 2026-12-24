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

namespace cleaner_email;

use stdClass;

/**
 * Keeps the washed site from mailing real people.
 *
 * Copies the cleaner's noemailever and divert settings into core and appends a suffix to user email addresses, the
 * account's and the one a user chose for notifications.
 *
 * @package    cleaner_email
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /** @var string Name printed in the wash output for this cleaner. */
    const TASK = 'Email cleaner';

    /**
     * Execute the cleaning process.
     */
    public static function execute() {

        $config = get_config('cleaner_email');
        $dryrun = (bool)self::$options['dryrun'];
        $verbose = (bool)self::$options['verbose'];

        self::debugmemory();

        self::new_task(2);

        self::execute_configreplace($config, $verbose, $dryrun);
        self::next_step();

        self::execute_appendsuffix($config, $verbose, $dryrun);
        self::next_step();
    }

    /**
     * Copy the cleaner's noemailever, divertallemailsto and divertallemailsexcept values into the core
     * settings of the same name.
     *
     * A setting of the cleaner with no saved value leaves core's alone: copying it would be set_config($name,
     * null), which deletes core's setting and with it a protection the copied production site may have had.
     *
     * @param stdClass $config
     * @param bool $verbose
     * @param bool $dryrun
     *
     */
    public static function execute_configreplace($config, $verbose, $dryrun) {
        $cfgsettings = [
            'noemailever',
            'divertallemailsto',
            'divertallemailsexcept',
        ];

        foreach ($cfgsettings as $setting) {
            if (!isset($config->$setting)) {
                continue;
            }
            $value = $config->$setting;

            if ($verbose) {
                mtrace("Executing: set_config('$setting', ********);");
            }

            if (!$dryrun) {
                set_config($setting, $value);
            }
        }
    }

    /**
     * Append the configured suffix to user email addresses that do not already end with it: the account's, and the
     * notification address of the user's preferences, which core mails instead when messagingallowemailoverride is on.
     *
     * Addresses matching the emailsuffixignore regular expression (written without delimiters) keep their value.
     * With no saved suffix the setting's default, .invalid, applies: only a suffix saved empty appends nothing.
     *
     * @param stdClass $config
     * @param bool $verbose
     * @param bool $dryrun
     *
     * @return bool False when no suffix is configured, true otherwise (also in dry-run mode).
     */
    public static function execute_appendsuffix($config, $verbose, $dryrun) {
        global $DB;

        $suffix = $config->emailsuffix ?? '.invalid';
        $emailsuffixignore = $config->emailsuffixignore ?? '';

        if (empty($suffix)) {
            return false;
        }

        self::append_suffix('user', 'email', '', $suffix, $emailsuffixignore, $verbose, $dryrun);
        self::append_suffix(
            'user_preferences',
            'value',
            "name = 'message_processor_email_email' AND " . $DB->sql_isnotempty('user_preferences', 'value', false, true),
            $suffix,
            $emailsuffixignore,
            $verbose,
            $dryrun
        );

        return true;
    }

    /**
     * Append the suffix to one column of addresses.
     *
     * @param string $table The table.
     * @param string $column The column holding an address.
     * @param string $where The rows of the table that hold one, '' for every row.
     * @param string $suffix The suffix.
     * @param string $emailsuffixignore The regular expression of the addresses to leave alone, '' for none.
     * @param bool $verbose Whether to print the statement.
     * @param bool $dryrun Whether to leave the table as it is.
     */
    private static function append_suffix(
        string $table,
        string $column,
        string $where,
        string $suffix,
        string $emailsuffixignore,
        bool $verbose,
        bool $dryrun
    ): void {
        global $DB;

        // An address already ending with the suffix, compared as a literal (a dot or a % in the suffix is
        // not a pattern), keeps its value; one that only contains it elsewhere gets the suffix.
        $query  = "UPDATE {{$table}} SET {$column} = " . $DB->sql_concat_join("''", [$column, ':suffix']);
        $query .= " WHERE " . $DB->sql_like($column, ':suffixmatch', false, false, true);
        if ($where !== '') {
            $query .= " AND {$where}";
        }
        $params = ['suffix' => $suffix, 'suffixmatch' => '%' . $DB->sql_like_escape($suffix)];

        if (!empty($emailsuffixignore)) {
            $query .= " AND {$column} " . $DB->sql_regex(false) . " :suffixignore";
            $params['suffixignore'] = $emailsuffixignore;
        }

        if ($verbose) {
            mtrace("Executing: $query with params: " . json_encode($params));
        }

        if (!$dryrun) {
            $DB->execute($query, $params);
        }
    }
}
