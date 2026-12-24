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
 * Data cleaner language strings.
 *
 * @package    cleaner_config
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['name'] = 'Config name';
$string['names'] = 'Config items to delete';
$string['names_desc'] = 'A list of config item names, one per line, which if matched will be deleted. You can use the % wildcard to match multiple names. The changes of a matched item go from the config changes report too, and so do those of every setting that holds a secret.';
$string['pluginname'] = 'Delete config';
$string['preview'] = 'Config items that would be deleted';
$string['previewempty'] = 'No config item matches the names and values above.';
$string['previewmore'] = 'More config items match than are shown here; the wash deletes them too.';
$string['privacy:metadata'] = 'The cleaner config plugin does not store any personal data.';
$string['vals'] = 'Config values to delete';
$string['vals_desc'] = 'A list of config item values, one per line, which if found in any config item will be deleted. You can use the % wildcard to match multiple values. The preview below lists an item matched only by its value when that value is not a secret; secret ones are deleted all the same.';
$string['value'] = 'Config value to be deleted';
