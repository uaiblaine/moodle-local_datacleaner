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
 * Registers the environment matrix admin page.
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// The matrix itself has its own admin page, added below; the options page holds the wash behaviour.
$settings = null;

if (!$hassiteconfig) {
    return;
}

$externalpage = new admin_externalpage(
    'cleaner_environment_matrix',
    get_string('pluginname', 'cleaner_environment_matrix'),
    new moodle_url('/local/datacleaner/cleaner/environment_matrix/index.php'),
    'moodle/site:config',
    !$plugininfo->enabled()
);

$ADMIN->add('datacleaner', $externalpage);

// Its own name: the section name the plugin type would use is the matrix page's.
$settings = new admin_settingpage(
    'cleaner_environment_matrix_options',
    new lang_string('optionspage', 'cleaner_environment_matrix'),
    'moodle/site:config',
    !$plugininfo->enabled()
);

if ($ADMIN->fulltree) {
    $settings->add(
        new admin_setting_configcheckbox(
            'cleaner_environment_matrix/keepotherenvironments',
            new lang_string('keepotherenvironments', 'cleaner_environment_matrix'),
            new lang_string('keepotherenvironments_desc', 'cleaner_environment_matrix'),
            0
        )
    );
}
