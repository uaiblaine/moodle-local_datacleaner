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

namespace cleaner_core;

/**
 * Data cleaner class for core: empties a fixed list of core tables (sessions, events, adhoc tasks,
 * legacy messages, backup_*, stats_*, tool_monitor_*, webdav_locks_*), removes the site's OAuth 2
 * credentials and the keys, tokens and client secrets of its own OAuth 2 server (purging every cache after them),
 * disables the AI providers, SMS gateways and payment gateways and empties their configuration,
 * empties the LTI shared secrets and keys, replaces the LTI 1.3 signing keys of mod_lti and enrol_lti with new ones,
 * deletes every user's lockout secret and the preferences that hold their logins at external services, empties the
 * secrets of the repository and portfolio instances, deletes the site's registration, empties the
 * messaging tables unless keepmessages is ticked, and can empty the MUC configuration directory ($CFG->dataroot/muc).
 *
 * @package    cleaner_core
 * @copyright  2015 Nigel Cunningham <nigelc@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class clean extends \local_datacleaner\clean {
    /**
     * Name printed in the progress output of the wash.
     */
    const TASK = 'Cleaning core tables';

    /**
     * Site-level credentials removed on every wash: [table, column to blank or null to delete the rows].
     *
     * Production's tokens and client secrets must not work from a copy. The issuers and system accounts stay, so
     * an administrator of the copy can connect them again; core reads an empty refresh token as not connected.
     * The users' own OAuth 2 rows are the users cleaner's. The registration goes whole: with production's token the
     * copy's registration task would send the copy's data to the sites directory in production's name.
     */
    const SECRET_ROWS = [
        ['oauth2_access_token', null],
        ['oauth2_system_account', 'refreshtoken'],
        ['oauth2_issuer', 'clientsecret'],
        ['lti_access_tokens', null],
        ['registration_hubs', null],
        ['repository_instances', 'password'],
    ];

    /**
     * Tables of name and value rows whose secret values are emptied on every wash: the configuration of the repository
     * and portfolio instances and the users' own portfolio settings (an access token of the external service).
     *
     * The names are each plugin's own, so {@see \local_datacleaner\local\secrets::is_secret_name()} judges them.
     */
    const SECRET_NAME_TABLES = ['repository_instance_config', 'portfolio_instance_config', 'portfolio_instance_user'];

    /** @var string[] Names {@see SECRET_NAME_TABLES} loses though they do not read as a secret: logins at a service. */
    const LOGIN_NAMES = ['webdav_user'];

    /**
     * Instances of external services whose configuration holds live keys, disabled and emptied on every wash.
     *
     * Every table has an enabled flag and a config column that core reads as JSON. The empty value is '{}':
     * core_ai\provider and core_sms\gateway json_decode() the column into a typed property (an array and a
     * stdClass), so '' would raise a TypeError on the copy's first read, while payment's own reader accepts either.
     * ai_providers.actionconfig stays: it only holds which actions are switched on, and core reads '' there as
     * the defaults, so no key lives in it.
     */
    const INTEGRATION_TABLES = ['ai_providers', 'sms_gateways', 'payment_gateways'];

    /** @var string The value core accepts as an empty configuration of an integration. */
    const EMPTY_CONFIG = '{}';

    /**
     * LTI shared secrets and keys emptied on every wash: [table, column holding the value, column naming the row
     * or null, names of the rows to empty].
     *
     * mod_lti keeps the secret and consumer key of a tool type as the 'password' and 'resourcekey' rows of
     * lti_types_config, and those of a manually configured activity in lti.password and lti.resourcekey; a tool
     * proxy (lti_tool_proxies.secret) and the tool and consumer of enrol_lti (enrol_lti_tools.secret,
     * enrol_lti_lti2_consumer.secret, whose column is NOT NULL) keep their own, and so does each enrolled user
     * of a tool (enrol_lti_users.consumersecret, the LTI 1.1 secret kept for grade sync). Every column is emptied with ''
     * (core 5.3 install.xml: lti_types_config.value is NOT NULL text, the others accept NULL or ''). The
     * consumer key of enrol_lti is the tool's public identifier and stays.
     */
    const LTI_ROWS = [
        ['lti_types_config', 'value', 'name', ['password', 'resourcekey']],
        ['lti', 'password', null, []],
        ['lti', 'resourcekey', null, []],
        ['lti_tool_proxies', 'secret', null, []],
        ['enrol_lti_tools', 'secret', null, []],
        ['enrol_lti_lti2_consumer', 'secret', null, []],
        ['enrol_lti_users', 'consumersecret', null, []],
    ];

    /**
     * Rows deleted on every wash for every user, kept users included: [table, column naming the row, names].
     *
     * The lockout secret core keeps as a user preference signs the unlock link mailed to a locked-out account,
     * so a copy that kept production's value would honour production's links. The badges_email_verify preferences are a
     * pending backpack connection, password included, and the repository_flickr ones the user's access token there. They
     * live here, not in the users cleaner, because that one narrows its rules by user and by the keepprofiledata setting,
     * and these are neither.
     */
    const NAMED_ROWS = [
        ['user_preferences', 'name', [
            'login_lockout_secret',
            'badges_email_verify_secret', 'badges_email_verify_address',
            'badges_email_verify_backpackid', 'badges_email_verify_password',
            'repository_flickr_access_token', 'repository_flickr_access_token_secret',
        ]],
    ];

    /**
     * Tables of the site's own OAuth 2 server (Moodle as authorisation server) emptied on every wash.
     *
     * Tokens, authorisation codes, consents and client secrets: a token identifier the copy holds names a row
     * production also holds, and production checks a presented token only against that row's revoked flag, never
     * its expiry. Refresh tokens go before the access tokens they name. The clients and their redirect URIs are
     * configuration and stay; a kept client has no secret afterwards, so an administrator of the copy issues one.
     */
    const SERVER_TABLES = [
        'oauth2_server_client_refresh_tokens',
        'oauth2_server_client_access_tokens',
        'oauth2_server_client_auth_codes',
        'oauth2_server_client_granted_scopes',
        'oauth2_server_client_secrets',
    ];

    /**
     * Core config rows holding the OAuth 2 server's signing and encryption keys, deleted on every wash.
     *
     * Production verifies a token by its signature with no check bound to the site, so the copy's private key signs
     * tokens production accepts. \core\oauth2\setup makes a fresh pair on first use once the rows and its cached
     * copies are gone.
     */
    const SERVER_KEYS = ['oauth2_private_key', 'oauth2_encryption_key'];

    /**
     * LTI 1.3 signing key pairs replaced on every wash: [plugin, private key setting, key id setting, file in the
     * plugin's directory, core function that makes a new pair when the private key (mod_lti) or the key id
     * (enrol_lti) is empty].
     *
     * mod_lti signs the launches and service requests of the platform with its pair, and enrol_lti (Publish as LTI
     * tool, LTI Advantage) signs those of the tool; a partner verifies them with the public key it fetched from
     * production's key set, so the copy's private key would sign messages they accept as production's. Core makes a
     * pair only on install and from the tool type form, so the wash makes the new one itself.
     */
    const LTI_SIGNING_KEYS = [
        ['mod_lti', 'privatekey', 'kid', 'upgradelib.php', 'mod_lti_verify_private_key'],
        ['enrol_lti', 'lti_13_privatekey', 'lti_13_kid', 'upgradelib.php', 'enrol_lti_verify_private_key'],
    ];

    /**
     * Messaging rows removed unless keepmessages is ticked: [table, WHERE clause, '' for every row].
     *
     * The whole tables go, as with the legacy message tables above, because a conversation is shared: a kept
     * administrator's thread with a cleaned user carries that user's words. A conversation core owns for an area
     * (a group's, with a component) stays with its members, since core keeps it in step with the group and the
     * copy's group messaging would otherwise stop; its messages go. The members go before their conversations,
     * since their clause reads them.
     */
    const MESSAGE_ROWS = [
        ['messages', ''],
        ['message_user_actions', ''],
        ['message_conversation_actions', ''],
        ['message_email_messages', ''],
        ['message_conversation_members', "conversationid IN (SELECT id FROM {message_conversations}
                                                 WHERE COALESCE(component, '') = '')"],
        ['message_conversations', "COALESCE(component, '') = ''"],
        ['message_popup_notifications', ''],
        ['notifications', ''],
    ];

    /**
     * Execute the cleaning process.
     *
     * Only tables from $DB->get_tables() are considered, so a listed name the site does not have
     * (e.g. message_working) is skipped.
     *
     * The MUC configuration goes before anything that writes or purges a cache: a copied dataroot brings
     * production's, and a purge through it empties production's own cache server when the copy can reach it.
     */
    public static function execute() {
        global $DB, $CFG;

        $config = get_config('cleaner_core');

        $deletemucfile = isset($config->deletemucfile) && $config->deletemucfile == 1 ? true : false;

        $mucdirectory = $CFG->dataroot . '/muc';

        $tables = $DB->get_tables();
        $tablelist = [];

        foreach ($tables as $table) {
            switch ($table) {
                case 'events_queue':
                case 'events_queue_handlers':
                case 'events_handlers':
                case 'sessions':
                case 'task_adhoc':
                case 'message':
                case 'message_popup':
                case 'message_read':
                case 'message_working':
                    $tablelist[] = $table;
                    break;
                default:
                    if (
                        substr($table, 0, 7) == 'backup_' ||
                        substr($table, 0, 6) == 'stats_' ||
                        substr($table, 0, 13) == 'tool_monitor_' ||
                        substr($table, 0, 13) == 'webdav_locks_'
                    ) {
                        $tablelist[] = $table;
                    }
            }
        }

        sort($tablelist);

        // Only an explicit '1' keeps the messages; a missing row (settings never saved since the upgrade) empties them.
        $keepmessages = (string) ($config->keepmessages ?? '') === '1';

        if (self::$options['dryrun']) {
            // Printed regardless of the verbose option; counts only, never a value.
            printf("%s\n", get_string('wouldtruncatetables', 'cleaner_core', count($tablelist)));
            foreach ($tablelist as $table) {
                printf("\r   - %s: %d\n", $table, $DB->count_records($table));
            }
            self::clear_rows($tables, $keepmessages, true);
            self::renew_lti_keys(true);
            self::clear_oauth2_server($tables, true);

            if ($deletemucfile) {
                // There's only one file here.
                printf("%s\n", get_string('woulddeletemuc', 'cleaner_core'));
            }
        } else {
            if ($deletemucfile) {
                printf("%s\n", get_string('willdeletemuc', 'cleaner_core'));
                if (!remove_dir($mucdirectory, true)) {
                    printf("%s\n", get_string('errordeletingdir', 'local_datacleaner', $mucdirectory));
                }
                // The stores loaded from the deleted file are dropped: from here on this process uses core's defaults.
                \core_cache\factory::reset();
                self::drop_held_loaders();
            }
            printf("%s\n", get_string('willpurgestores', 'cleaner_core', self::cache_stores()));

            // Printed regardless of the verbose option.
            printf("%s\n", get_string('willtruncatetables', 'cleaner_core', count($tablelist)));
            foreach ($tablelist as $table) {
                printf("\r   - %s\n", $table);
                // An empty conditions array makes delete_records() use DELETE: with null it issues TRUNCATE, which
                // PostgreSQL refuses on a table a foreign key references, and a wash that was killed left such a
                // key on message.
                $DB->delete_records($table, []);
            }
            self::clear_rows($tables, $keepmessages, false);
            self::renew_lti_keys(false);
            self::clear_oauth2_server($tables, false);
        }

        printf("\n");
    }

    /**
     * Make the two objects that hold a cache loader for the whole process take new ones.
     *
     * \core_cache\factory::reset() leaves a loader somebody holds as it is, so the string manager and the database object
     * would go on purging and writing the stores of the deleted file. $DB offers no way to let go of its loader without
     * purging through it first ({@see \moodle_database::reset_caches()}), hence the reflection.
     */
    private static function drop_held_loaders(): void {
        global $DB;

        get_string_manager(true);
        (new \ReflectionProperty(\moodle_database::class, 'metacache'))->setValue($DB, null);
    }

    /**
     * The cache stores this process has loaded, those a purge empties, by name and plugin; never their configuration,
     * which may hold a password.
     *
     * @return string For example 'default_application (file), redis (redis)'.
     */
    private static function cache_stores(): string {
        $stores = [];
        foreach (\core_cache\factory::instance()->create_config_instance()->get_all_stores() as $name => $store) {
            $stores[] = "{$name} ({$store['plugin']})";
        }
        return implode(', ', $stores);
    }

    /**
     * Remove the site's OAuth 2 credentials and, unless kept, the messaging rows; in a dry run print how many rows
     * each table would lose (counts only, never a value) and write nothing.
     *
     * A table of a plugin the site uninstalled (message_popup) is skipped.
     *
     * @param array $tables The site's tables, from $DB->get_tables().
     * @param bool $keepmessages Whether the rows of {@see MESSAGE_ROWS} stay.
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function clear_rows(array $tables, bool $keepmessages, bool $dryrun): void {
        global $DB;

        printf("%s\n", get_string($dryrun ? 'wouldclearsecrets' : 'willclearsecrets', 'cleaner_core'));
        foreach (self::SECRET_ROWS as [$table, $blank]) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $select = $blank === null ? '' : $DB->sql_isnotempty($table, $blank, false, true);
            $label = $blank === null ? $table : "{$table}.{$blank}";
            if ($dryrun) {
                printf("   - %s: %d\n", $label, $DB->count_records_select($table, $select));
            } else if ($blank === null) {
                $DB->delete_records_select($table, $select);
            } else {
                $DB->set_field_select($table, $blank, '', $select);
            }
        }

        self::clear_integrations($tables, $dryrun);

        if ($keepmessages) {
            printf("%s\n", get_string('messageskept', 'cleaner_core'));
            return;
        }
        printf("%s\n", get_string($dryrun ? 'wouldclearmessages' : 'willclearmessages', 'cleaner_core'));
        foreach (self::MESSAGE_ROWS as [$table, $select]) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records_select($table, $select));
            } else {
                $DB->delete_records_select($table, $select);
            }
        }
    }

    /**
     * Disable the AI providers, SMS gateways and payment gateways and empty their configuration, and empty the
     * LTI shared secrets and keys and the secrets of the repository and portfolio instances, and delete the
     * {@see NAMED_ROWS} preferences of every user; in a dry run print
     * how many rows each would change (counts only, never a value) and write nothing.
     *
     * A table the site does not have is skipped.
     *
     * @param array $tables The site's tables, from $DB->get_tables().
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function clear_integrations(array $tables, bool $dryrun): void {
        global $DB;

        printf("%s\n", get_string($dryrun ? 'wouldclearintegrations' : 'willclearintegrations', 'cleaner_core'));
        foreach (self::INTEGRATION_TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $select = 'enabled <> 0 OR COALESCE(' . $DB->sql_compare_text('config') . ", '') <> :empty";
            $params = ['empty' => self::EMPTY_CONFIG];
            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records_select($table, $select, $params));
            } else {
                $DB->execute(
                    "UPDATE {{$table}} SET enabled = 0, config = :newconfig WHERE {$select}",
                    $params + ['newconfig' => self::EMPTY_CONFIG]
                );
            }
        }

        foreach (self::LTI_ROWS as [$table, $column, $namecolumn, $names]) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $select = $DB->sql_isnotempty($table, $column, true, true);
            $params = [];
            if ($namecolumn !== null) {
                [$insql, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, 'secretname');
                $select = "{$namecolumn} {$insql} AND " . $select;
            }
            $label = "{$table}.{$column}";
            if ($dryrun) {
                printf("   - %s: %d\n", $label, $DB->count_records_select($table, $select, $params));
            } else {
                $DB->set_field_select($table, $column, '', $select, $params);
            }
        }

        foreach (self::SECRET_NAME_TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            $names = array_filter(
                $DB->get_fieldset_sql("SELECT DISTINCT name FROM {{$table}}"),
                fn($name) => in_array($name, self::LOGIN_NAMES, true)
                    || \local_datacleaner\local\secrets::is_secret_name($name)
            );
            $count = 0;
            if ($names) {
                [$insql, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, 'secretname');
                $select = "name {$insql} AND " . $DB->sql_isnotempty($table, 'value', true, true);
                if ($dryrun) {
                    $count = $DB->count_records_select($table, $select, $params);
                } else {
                    $DB->set_field_select($table, 'value', '', $select, $params);
                }
            }
            if ($dryrun) {
                printf("   - %s.value: %d\n", $table, $count);
            }
        }

        foreach (self::NAMED_ROWS as [$table, $namecolumn, $names]) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            [$select, $params] = $DB->get_in_or_equal($names, SQL_PARAMS_NAMED, 'rowname');
            $select = "{$namecolumn} {$select}";
            if ($dryrun) {
                printf("   - %s.%s: %d\n", $table, $namecolumn, $DB->count_records_select($table, $select, $params));
            } else {
                $DB->delete_records_select($table, $select, $params);
            }
        }
    }

    /**
     * Replace the LTI 1.3 signing key pairs of {@see LTI_SIGNING_KEYS} with new ones; in a dry run print how many
     * rows would be replaced (counts only, never a key or key id) and change nothing.
     *
     * Both rows of a pair go through unset_config(), which also drops them from core's config cache, then core's own
     * function makes the new pair, so the copy never signs with production's key, not even for a moment between the
     * wash and the first launch. A plugin the site has not installed is skipped. When openssl cannot make a key,
     * core's warning is printed and the pair stays empty: LTI 1.3 then refuses to sign until an administrator fixes
     * openssl, which is the safe side.
     *
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function renew_lti_keys(bool $dryrun): void {
        global $DB;

        printf("%s\n", get_string($dryrun ? 'wouldrenewltikeys' : 'willrenewltikeys', 'cleaner_core'));
        foreach (self::LTI_SIGNING_KEYS as [$plugin, $keyname, $kidname, $file, $function]) {
            $directory = \core_component::get_component_directory($plugin);
            if ($directory === null || get_config($plugin, 'version') === false) {
                continue;
            }
            foreach ([$keyname, $kidname] as $name) {
                if ($dryrun) {
                    $count = $DB->count_records('config_plugins', ['plugin' => $plugin, 'name' => $name]);
                    printf("   - %s.%s: %d\n", $plugin, $name, $count);
                } else {
                    unset_config($name, $plugin);
                }
            }
            if ($dryrun) {
                continue;
            }
            require_once($directory . '/' . $file);
            $warning = $function();
            if ($warning !== '') {
                printf("   - %s: %s\n", $plugin, $warning);
            }
        }
    }

    /**
     * Remove the keys, tokens, authorisation codes, consents and client secrets of the site's own OAuth 2 server,
     * then purge every cache so that no node keeps a copy of the old keys; in a dry run print how many rows each
     * table and the config would lose (counts only, never a value) and change nothing.
     *
     * The keys go through unset_config(), which also drops them from $CFG and core's config cache: a later read in
     * the same process would otherwise get the old key back and write it to the cache files again. The purge runs
     * on every real run, even with no key row left, because a copied dataroot carries the key files that
     * \core\oauth2\setup reads before the config. purge_all_caches() empties $CFG->cachedir (shared) and this
     * node's $CFG->localcachedir, and stamps localcachedirpurged, which makes every other node empty its own
     * localcachedir the next time make_localcache_directory() runs there, before core reads a key file.
     *
     * A table the site does not have is skipped.
     *
     * @param array $tables The site's tables, from $DB->get_tables().
     * @param bool $dryrun Whether to count instead of writing.
     */
    private static function clear_oauth2_server(array $tables, bool $dryrun): void {
        global $DB;

        printf("%s\n", get_string($dryrun ? 'wouldclearoauth2server' : 'willclearoauth2server', 'cleaner_core'));
        foreach (self::SERVER_TABLES as $table) {
            if (!in_array($table, $tables, true)) {
                continue;
            }
            if ($dryrun) {
                printf("   - %s: %d\n", $table, $DB->count_records($table));
            } else {
                $DB->delete_records($table);
            }
        }

        foreach (self::SERVER_KEYS as $name) {
            if ($dryrun) {
                printf("   - config.%s: %d\n", $name, $DB->count_records('config', ['name' => $name]));
            } else {
                unset_config($name);
            }
        }

        if ($dryrun) {
            return;
        }
        purge_all_caches();
    }
}
