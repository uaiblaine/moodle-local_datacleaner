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

namespace cleaner_replace_urls;

/**
 * Data cleaner class for URLs.
 *
 * @package    cleaner_replace_urls
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Task.
     *
     * @var string
     */
    const TASK = 'Replacing URLs';

    /**
     * This cleaner's settings, with origsiteurl and newsiteurl defaults filled in by set_newsiteurl().
     *
     * @var mixed
     */
    protected static $config;

    /**
     * Names of the tables to scan, without prefix: every table not in $skiptables.
     *
     * @var array
     */
    protected static $tables = [];

    /**
     * Table names from the 'skiptables' setting, see get_skiptables().
     *
     * @var array
     */
    protected static $skiptables = [];

    /**
     * Constructor.
     *
     * @param array $options Optional initialization options.
     */
    public function __construct($options = []) {
        parent::__construct($options);
        self::$config = get_config('cleaner_replace_urls');
        self::$skiptables = self::get_skiptables(self::$config);
        self::$tables = self::get_tables(self::$skiptables);
        self::set_newsiteurl();
    }

    /**
     * Fill in origsiteurl and newsiteurl when their settings are empty.
     *
     * An empty newsiteurl becomes $CFG->wwwroot. An empty origsiteurl becomes local_envbar's
     * production wwwroot when that plugin is installed, and otherwise stays empty.
     */
    private static function set_newsiteurl() {
        global $CFG;

        if (class_exists('\local_envbar\local\envbarlib')) {
            if (empty(self::$config->origsiteurl)) {
                self::$config->origsiteurl = \local_envbar\local\envbarlib::getprodwwwroot();
            }
            if (empty(self::$config->newsiteurl)) {
                self::$config->newsiteurl = $CFG->wwwroot;
            }
            return;
        }

        if (empty(self::$config->newsiteurl)) {
            self::$config->newsiteurl = $CFG->wwwroot;
        }
    }

    /**
     * Returns a list of tables to replace in.
     *
     * @param array $skiptables A list of tables to skip.
     * @return array
     */
    private static function get_tables($skiptables) {
        global $DB;

        $finaltables = [];

        if (!$tables = $DB->get_tables()) {
            return $finaltables;
        }

        foreach ($tables as $table) {
            if (!in_array($table, $skiptables)) {
                $finaltables[] = $table;
            }
        }

        return $finaltables;
    }

    /**
     * Returns a list of tables to skip.
     *
     * With 'cleanconfig' on, every table whose name contains 'config' is dropped from the
     * 'skiptables' setting, so those tables get scanned.
     *
     * @param object $config Config object.
     * @return array
     */
    private static function get_skiptables($config) {
        $skiptables = [];
        if (isset($config->skiptables)) {
            $skiptables = array_map('trim', explode(",", $config->skiptables));
        }

        if (self::$config->cleanconfig) {
            foreach ($skiptables as $key => $table) {
                if (strpos($table, 'config') !== false) {
                    unset($skiptables[$key]);
                }
            }
        }

        return $skiptables;
    }

    /**
     * Replaces origsiteurl with newsiteurl in the selected columns of every table in $tables.
     *
     * Adapted from core {@see db_replace()}, but the tables and columns come from this cleaner's
     * settings instead of {@see db_should_replace()}.
     */
    private static function db_replace() {
        global $DB;

        $verbose = (bool)self::$options['verbose'];
        // Turn off time limits; core_php_time_limit does not exist before Moodle 2.7.
        if (class_exists('core_php_time_limit')) {
            \core_php_time_limit::raise();
        }

        $replacing = [];

        foreach (self::$tables as $table) {
            if ($columns = $DB->get_columns($table)) {
                $wysiwyg = [];

                foreach ($columns as $column) {
                    // Clean all columns in tables whose name contains 'config'.
                    if (self::$config->cleanconfig) {
                        if (strpos($table, 'config') !== false) {
                            $replacing[$table][$column->name] = $column;
                        }
                    }

                    // Clean all columns of type 'text' or 'varchar'.
                    if (self::$config->cleantext) {
                        if ($column->type === "text" || $column->type === "varchar") {
                            $replacing[$table][$column->name] = $column;
                        }
                    }
                } // End foreach columns as column.

                // Find wysiwyg columns that have a paired 'format' column.
                if (self::$config->cleanwysiwyg) {
                    foreach ($columns as $col) {
                        if (preg_match('/(.*)format$/', $col->name, $matches)) {
                            if (!empty($matches[1])) {
                                $wysiwyg[$col->name] = $matches[1];
                            }
                        }
                    }
                } // End cleanwysiwyg.

                // Add found wysiwyg columns to the list of things to clean.
                foreach ($wysiwyg as $name) {
                    if (array_key_exists($name, $columns)) {
                        $column = $columns[$name];
                        $replacing[$table][$column->name] = $column;
                    }
                }
            } // End db get columns on table.
        } // End foreach tables.

        $maxwidth = 0;
        $minlen = max(strlen(self::$config->origsiteurl), strlen(self::$config->newsiteurl));
        foreach ($replacing as $table => $columns) {
            foreach ($columns as $column) {
                $maxwidth = max($maxwidth, strlen("{$table}::{$column->name}"));
            }
        }

        self::new_task(count($replacing));
        foreach ($replacing as $table => $columns) {
            foreach ($columns as $column) {
                // Only text-like columns can contain URLs.
                if ($column->type !== 'text' && $column->type !== 'varchar' && $column->type !== 'longtext') {
                    continue;
                }
                // Skip varchar columns shorter than the longer URL: they cannot hold the original,
                // or the replacement would not fit.
                if ($column->type === 'varchar' && $column->max_length < $minlen) {
                    continue;
                }
                $count = $DB->count_records_select(
                    $table,
                    $DB->sql_like($column->name, ':search', false),
                    ['search' => '%' . $DB->sql_like_escape(self::$config->origsiteurl) . '%']
                );
                $label = str_pad("{$table}::{$column->name}", $maxwidth);
                if ($count > 0) {
                    if ($verbose) {
                        mtrace("  {$label} — {$count} row(s)");
                    }
                    $DB->replace_all_text($table, $column, self::$config->origsiteurl, self::$config->newsiteurl);
                } else if ($verbose) {
                    mtrace("  {$label} — 0 rows, skipping");
                }
            }
            self::next_step();
        }

        // Delete modinfo caches.
        rebuild_course_cache(0, true);
    }

    /**
     * Runs every block's block_<name>_global_db_replace() callback, as core {@see db_replace()} does,
     * then purges all caches.
     */
    private static function blocks_replace() {
        global $CFG;

        $blocks = \core_component::get_plugin_list('block');
        $blockfunctions = [];

        foreach ($blocks as $blockname => $fullblock) {
            if ($blockname === 'NEWBLOCK') {
                continue;
            }

            if (!is_readable($fullblock . '/lib.php')) {
                continue;
            }

            $function = 'block_' . $blockname . '_global_db_replace';
            include_once($fullblock . '/lib.php');
            if (!function_exists($function)) {
                continue;
            }

            $blockfunctions[] = $function;
        }

        self::new_task(count($blockfunctions));

        foreach ($blockfunctions as $function) {
            if (!isset(self::$options['verbose']) || self::$options['verbose'] == true) {
                mtrace("Replacing using $function function ...");
            }
            $function(self::$config->origsiteurl, self::$config->newsiteurl);
            self::next_step();
        }

        purge_all_caches();
    }

    /**
     * Execute the cleaning process.
     */
    public static function execute() {
        $orig    = self::$config->origsiteurl;
        $new     = self::$config->newsiteurl;
        $count   = count(self::$tables);
        $verbose = (bool)self::$options['verbose'];
        $dryrun  = (bool)self::$options['dryrun'];

        if (empty($orig)) {
            mtrace("ERROR: origsiteurl is not set. Configure it at the Replace URLs settings page or install local_envbar.");
            return;
        }

        if (empty($new)) {
            mtrace("ERROR: newsiteurl is not set.");
            return;
        }

        $willconfig  = !empty(self::$config->cleanconfig);
        $willtext    = !empty(self::$config->cleantext);
        $willwysiwyg = !empty(self::$config->cleanwysiwyg);

        if (!$willconfig && !$willtext && !$willwysiwyg) {
            mtrace("WARNING: No replacement targets enabled. " .
                "Enable 'Replace in config tables', 'Replace in text/varchar' or 'Replace in wysiwyg' in settings.");
            return;
        }

        $prefix = $dryrun ? 'Would replace' : 'Replacing';

        if ($verbose) {
            mtrace("{$prefix} '{$orig}' => '{$new}' in {$count} tables.");
            mtrace("  config tables:   " . ($willconfig ? 'YES' : 'NO'));
            mtrace("  text/varchar:    " . ($willtext ? 'YES' : 'NO'));
            mtrace("  wysiwyg fields:  " . ($willwysiwyg ? 'YES' : 'NO'));
        }

        if (!$dryrun) {
            self::db_replace();
            self::blocks_replace();
        }
    }
}
