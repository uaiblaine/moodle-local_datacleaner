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
 * Settings for the custom sql post cleaner.
 *
 * @package    cleaner_custom_sql_post
 * @copyright   2019 Srdjan Janković <srdjan@catalyst.net.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if (!$ADMIN->fulltree) {
    return;
}

$settings->add(
    new \local_datacleaner\admin_setting_sql_textarea(
        'cleaner_custom_sql_post/sql',
        new lang_string('sql', 'cleaner_custom_sql_post'),
        new lang_string('sql_desc', 'cleaner_custom_sql_post'),
        '',
        PARAM_RAW
    )
);

$settings->add(
    new admin_setting_heading(
        'cleaner_custom_sql_post/env_heading',
        new lang_string('environmentsql', 'cleaner_custom_sql_post'),
        ''
    )
);

$envbar = \core\di::get(\local_datacleaner\local\envbar::class);
if ($envbar->is_installed()) {
    $environments = $envbar->get_records();
    // Two environments of one name share one SQL key: the SQL saved for one runs on the other.
    $counts = array_count_values(array_map(fn($env) => (string) $env->showtext, $environments));
    $duplicates = [];
    foreach ($counts as $name => $count) {
        if ($count > 1) {
            $duplicates[] = \local_datacleaner\lib::markdown_safe((string) $name);
        }
    }
    if ($duplicates) {
        $settings->add(
            new admin_setting_heading(
                'cleaner_custom_sql_post/env_duplicates',
                '',
                new lang_string('duplicateenvironments', 'cleaner_custom_sql_post', implode(', ', $duplicates))
            )
        );
    }
    foreach ($environments as $env) {
        $key = \cleaner_custom_sql_post\clean::get_env_config_key((string) $env->showtext);
        // Core prints a setting's title as HTML and its description through markdown_to_html(), and the Environment
        // bar's names and URLs are typed by its editors: escape the title, make the description neutral to HTML and
        // to Markdown, drop a URL's credentials, and link only an address lib::is_linkable_url() accepts (http(s), no
        // white space or control character: a blank line would end the Markdown paragraph inside the address).
        $redacted = \local_datacleaner\lib::redact_url((string) $env->matchpattern);
        $url = (object) ['url' => s($redacted), 'text' => \local_datacleaner\lib::markdown_safe($redacted)];
        $islink = \local_datacleaner\lib::is_linkable_url((string) $env->matchpattern);
        $desc = $islink ? 'sqlenvironment_desc' : 'sqlenvironmenttext_desc';
        $settings->add(
            new \local_datacleaner\admin_setting_sql_textarea(
                'cleaner_custom_sql_post/' . $key,
                new lang_string('sqlenvironment', 'cleaner_custom_sql_post', s($env->showtext)),
                new lang_string($desc, 'cleaner_custom_sql_post', $desc === 'sqlenvironment_desc' ? $url : $url->text),
                '',
                PARAM_RAW
            )
        );
    }
} else {
    $settings->add(
        new admin_setting_heading(
            'cleaner_custom_sql_post/env_note',
            '',
            new lang_string('environmentsqlnote', 'cleaner_custom_sql_post')
        )
    );
}
