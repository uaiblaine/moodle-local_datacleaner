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

namespace cleaner_custom_sql_post;

/**
 * Runs administrator-supplied SQL in the post-wash phase.
 *
 * The SQL for every environment runs first, then the SQL for the local_envbar environment whose
 * URL equals this site's wwwroot, when local_envbar is installed.
 *
 * @package    cleaner_custom_sql_post
 * @copyright  2019 Srdjan Janković <srdjan@catalyst.net.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the wash output for this cleaner.
     *
     * @var string
     */
    const TASK = 'Custom SQL query in post phase';

    /** @var string The component whose settings hold the SQL. */
    const COMPONENT = 'cleaner_custom_sql_post';

    /** @var string The start of the name of every per-environment SQL setting. */
    const ENV_KEY_PREFIX = 'sql_env_';

    /**
     * The config key of an environment's SQL setting: a readable slug of its name and a short hash of the name.
     *
     * The slug alone maps several names to one key ("Staging-1", "Staging 1" and "staging_1", and every name
     * written in another alphabet), so the SQL saved for one environment would run on another; the hash keeps
     * each name's key its own.
     *
     * @param string $showtext The environment's display name.
     * @return string The key, e.g. 'Staging 2' gives 'sql_env_staging_2_' and sixteen hexadecimal digits.
     */
    public static function get_env_config_key(string $showtext): string {
        $slug = substr(preg_replace('/[^a-z0-9_]/', '_', strtolower($showtext)), 0, 40);
        return self::ENV_KEY_PREFIX . $slug . '_' . substr(sha1($showtext), 0, 16);
    }

    /**
     * The key releases before 2026120200 gave an environment's SQL setting, a slug of its name only.
     *
     * @param string $showtext The environment's display name.
     * @return string The old key, e.g. 'Staging 2' gives 'sql_env_staging_2'.
     */
    public static function get_legacy_env_config_key(string $showtext): string {
        return self::ENV_KEY_PREFIX . preg_replace('/[^a-z0-9_]/', '_', strtolower($showtext));
    }

    /**
     * Move the SQL saved under a legacy key to the key of its environment, when exactly one environment maps to it.
     *
     * A legacy key that several current environments map to cannot be told apart and stays as it is, to be
     * copied by an administrator; so does one whose new key already holds SQL. A legacy key no current
     * environment maps to stays too, and the next wash deletes it with the other environments' SQL.
     *
     * @param array|null $environments Environments with showtext; local_envbar's when null.
     * @return array The legacy keys left in place, each with the names of the environments that map to it.
     */
    public static function rename_legacy_env_keys(?array $environments = null): array {
        $environments ??= \core\di::get(\local_datacleaner\local\envbar::class)->get_records();
        $names = [];
        foreach ($environments as $env) {
            $names[self::get_legacy_env_config_key((string) $env->showtext)][] = (string) $env->showtext;
        }

        $left = [];
        foreach ($names as $legacykey => $showtexts) {
            $value = get_config(self::COMPONENT, $legacykey);
            if ($value === false) {
                continue;
            }
            $showtexts = array_values(array_unique($showtexts));
            $newkey = self::get_env_config_key($showtexts[0]);
            if (count($showtexts) > 1 || get_config(self::COMPONENT, $newkey) !== false) {
                $left[$legacykey] = $showtexts;
                continue;
            }
            set_config($newkey, $value, self::COMPONENT);
            unset_config($legacykey, self::COMPONENT);
        }
        return $left;
    }

    /**
     * Execute the cleaning process.
     *
     * The global SQL and this environment's run only when config.php allows custom SQL; the SQL saved for the
     * other environments is deleted either way, unless the wash keeps other environments' values.
     */
    public static function execute() {
        global $CFG;

        $dryrun = (bool)self::$options['dryrun'];
        $verbose = (bool)self::$options['verbose'];

        $config = get_config(self::COMPONENT);

        // The environment whose URL names this site, through the one reader of local_envbar and the one
        // comparison of sites; an installation without local_envbar has no environments.
        $environment = null;
        foreach (\core\di::get(\local_datacleaner\local\envbar::class)->get_records() as $env) {
            if (\local_datacleaner\lib::same_site($env->matchpattern, $CFG->wwwroot)) {
                $environment = $env;
                break;
            }
        }
        $key = $environment ? self::get_env_config_key((string) $environment->showtext) : null;

        $global = trim((string) ($config->sql ?? '')) !== '';
        $local = $key !== null && trim((string) ($config->$key ?? '')) !== '';
        if (($global || $local) && self::custom_sql_allowed()) {
            if ($global) {
                if ($verbose) {
                    mtrace(($dryrun ? '[DRYRUN] ' : '') . 'Executing global post-wash SQL.');
                }
                self::execute_sql($config->sql);
            }
            if ($local) {
                if ($verbose) {
                    // Neither a name nor a URL may forge a line of the wash log.
                    $url = preg_replace(
                        '/[\x00-\x1F\x7F]/',
                        ' ',
                        \local_datacleaner\lib::redact_url((string) $environment->matchpattern)
                    );
                    $name = preg_replace('/[\x00-\x1F\x7F]/', ' ', (string) $environment->showtext);
                    mtrace(($dryrun ? '[DRYRUN] ' : '') . "Executing environment SQL for: {$name} ({$url})");
                }
                self::execute_sql($config->$key);
            }
        }

        self::purge_other_environments($key);
    }

    /**
     * Delete the SQL saved for every environment but this site's, as the environment matrix deletes their
     * values: it may carry the other environments' passwords. Kept when the wash keeps other environments'
     * values ({@see \local_datacleaner\clean::keeps_other_environments()}); a dry run only counts.
     *
     * @param string|null $keep The key of this site's environment; null when no environment names this site.
     */
    protected static function purge_other_environments(?string $keep): void {
        global $DB;

        if (self::keeps_other_environments()) {
            return;
        }

        // The underscores of the prefix are literal: an unescaped one matches any character.
        $like = $DB->sql_like('name', ':prefix', true, true, false);
        $params = ['plugin' => self::COMPONENT, 'prefix' => $DB->sql_like_escape(self::ENV_KEY_PREFIX) . '%'];
        $names = $DB->get_fieldset_select('config_plugins', 'name', "plugin = :plugin AND {$like}", $params);
        $names = array_values(array_filter($names, fn($name) => $name !== $keep));

        if (self::is_dryrun()) {
            if ($names) {
                mtrace('[DRYRUN] Would delete the SQL of ' . count($names) . ' other environment(s).');
            }
            return;
        }
        foreach ($names as $name) {
            unset_config($name, self::COMPONENT);
        }
        if ($names) {
            mtrace('Deleted the SQL of ' . count($names) . ' other environment(s).');
        }
    }
}
