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
 * Language en for 'cleaner_environment_matrix'
 *
 * @package    cleaner_environment_matrix
 * @copyright  2017 Nicholas Hoobin <nicholashoobin@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['button_clear'] = 'Clear';
$string['button_search'] = 'Search';
$string['configuration'] = 'setting';
$string['configuration_help'] = '{$a}';
$string['existing_configuration'] = 'Existing configuration';
$string['keepotherenvironments'] = 'Keep the other environments\' values';
$string['keepotherenvironments_desc'] = 'Whether a wash keeps the values saved in the matrix for environments other than the one being washed.

- Off (default): at the end of each wash the values of every other environment are deleted from the washed copy, so its database no longer holds them. When no environment of the matrix has the copy\'s URL, every saved value is deleted.
- On: the washed copy keeps every environment\'s values, as a copy of production holds them.
- The --reset option of the command-line scripts deletes them even when this is on.

**Example**: leave it off unless the washed copy is itself used to edit the matrix for other environments.';
$string['missingenvbar'] = 'Environment bar missing';
$string['optionspage'] = 'Environment matrix options';
$string['pluginname'] = 'Environment matrix';
$string['privacy:metadata'] = 'The cleaner environment matrix plugin does not store any personal data.';
$string['prodconfig_datacleanersettings'] = 'Data cleaner settings';
$string['prodconfig_envbarsettings'] = 'Environment bar settings';
$string['prodconfig_mismatch'] = 'The data cleaner Production site URL ({$a->original}) does not match the Environment bar production URL ({$a->envbar}). These must be the same for the environment matrix to be used.';
$string['prodconfig_noenvbarprodwwwroot'] = 'The Environment bar production URL has not been set. It must be set, and match the data cleaner Production site URL, for the environment matrix to be used.';
$string['prodconfig_nooriginalwwwroot'] = 'The data cleaner Production site URL has not been set. It must be set, and match the Environment bar production URL, for the environment matrix to be used. Visiting the data cleaner page on the production site will set it automatically.';
$string['purgeorphans'] = 'Delete the values of removed environments';
$string['purgeorphans_desc'] = '{$a} saved values belong to environments the Environment bar no longer has. The matrix does not show them and no wash applies them, but the database keeps them, and they may hold secrets copied from production.';
$string['refreshenvironments'] = 'Update the environments';
$string['refreshenvironments_desc'] = 'The Environment bar has environments the matrix does not list yet, or has renamed one. Update the matrix to show them.';
$string['search_placeholder'] = 'Search for a named configuration item.';
$string['search_results'] = 'Search results';
