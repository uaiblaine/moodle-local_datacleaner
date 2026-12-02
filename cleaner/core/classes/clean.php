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
 * credentials, empties the messaging tables unless keepmessages is ticked, and can empty the MUC
 * configuration directory ($CFG->dataroot/muc).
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
     * Site-level OAuth 2 credentials removed on every wash: [table, column to blank or null to delete the rows].
     *
     * Production's tokens and client secrets must not work from a copy. The issuers and system accounts stay, so
     * an administrator of the copy can connect them again; core reads an empty refresh token as not connected.
     * The users' own OAuth 2 rows are the users cleaner's, for the cleaned users only.
     */
    const SECRET_ROWS = [
        ['oauth2_access_token', null],
        ['oauth2_system_account', 'refreshtoken'],
        ['oauth2_issuer', 'clientsecret'],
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

            if ($deletemucfile) {
                // There's only one file here.
                printf("%s\n", get_string('woulddeletemuc', 'cleaner_core'));
            }
        } else {
            // Printed regardless of the verbose option.
            printf("%s\n", get_string('willtruncatetables', 'cleaner_core', count($tablelist)));
            foreach ($tablelist as $table) {
                printf("\r   - %s\n", $table);
                $DB->delete_records($table);
            }
            self::clear_rows($tables, $keepmessages, false);

            if ($deletemucfile) {
                printf("%s\n", get_string('willdeletemuc', 'cleaner_core'));
                if (!remove_dir($mucdirectory, true)) {
                    printf("%s\n", get_string('errordeletingdir', 'local_datacleaner', $mucdirectory));
                }
            }
        }

        printf("\n");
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
}
