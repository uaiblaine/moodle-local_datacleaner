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
 * Settings for the Email cleaner.
 *
 * @package    cleaner_email
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if (!$hassiteconfig) {
    return;
}

$settings->add(
    new admin_setting_configcheckbox(
        'cleaner_email/noemailever',
        new lang_string('noemailever', 'cleaner_email'),
        new lang_string('noemailever_desc', 'cleaner_email'),
        0
    )
);

$settings->add(
    new admin_setting_configtext(
        'cleaner_email/divertallemailsto',
        new lang_string('divertallemailsto', 'cleaner_email'),
        new lang_string('divertallemailsto_desc', 'cleaner_email'),
        ''
    )
);

$settings->add(
    new admin_setting_configtext(
        'cleaner_email/divertallemailsexcept',
        new lang_string('divertallemailsexcept', 'cleaner_email'),
        new lang_string('divertallemailsexcept_desc', 'cleaner_email'),
        ''
    )
);

// The type stays PARAM_RAW because the suffix may contain dots and UTF-8 characters.
$settings->add(
    new admin_setting_configtext(
        'cleaner_email/emailsuffix',
        new lang_string('emailsuffix', 'cleaner_email'),
        new lang_string('emailsuffix_desc', 'cleaner_email'),
        '.invalid'
    )
);

// A regular expression for the addresses that keep their value. The type stays PARAM_RAW so its
// syntax and UTF-8 characters are kept.
$settings->add(
    new \cleaner_email\admin_setting_regex(
        'cleaner_email/emailsuffixignore',
        new lang_string('emailsuffixignore', 'cleaner_email'),
        new lang_string('emailsuffixignore_desc', 'cleaner_email'),
        '',
    )
);
