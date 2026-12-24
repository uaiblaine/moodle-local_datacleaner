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
 * Language strings
 *
 * @package    local_datacleaner
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['cachedef_schema'] = 'Schema cache';
$string['customsqlrefused'] = 'Custom SQL not run: config.php does not set $CFG->{$a} = true;';
$string['customsqlwouldrefuse'] = 'Would not run the custom SQL: config.php does not set $CFG->{$a} = true;';
$string['disable'] = 'Disable';
$string['enable'] = 'Enable';
$string['enable_postwash'] = 'Enable postwash';
$string['enable_postwash_desc'] = 'Enable the postwash task to run after the data cleaner has completed. The postwash task will run following its scheduled time and will perform any additional cleaning tasks that are required after the main data cleaning has completed.';
$string['enabledisable'] = 'Enabled';
$string['error:explicitconfigphp'] = 'Please set the local_datacleaner_allowexecution in config.php';
$string['error:isenvbarproduction'] = 'This site\'s URL {$a} is the production URL of the Environment bar (local_envbar).';
$string['error:isoriginalwwwroot'] = 'This site\'s URL {$a} is the saved production site URL.';
$string['error:ispinnedwwwroot'] = 'This site\'s URL {$a} is the production site URL that config.php sets ($CFG->local_datacleaner_original_wwwroot).';
$string['error:nooriginalwwwroot'] = 'No valid production site URL is saved. Visit the data cleaner management page on the production site, or pin the URL in config.php with $CFG->local_datacleaner_original_wwwroot.';
$string['error:originalwwwrootfromproduction'] = 'This is the production site: the production site URL can only be saved as this site\'s own URL here.';
$string['error:originalwwwrootinvalid'] = 'The production site URL must be an http or https address.';
$string['error:originalwwwrootpinned'] = 'config.php sets the production site URL; it cannot be changed here.';
$string['error:pinnedwwwrootinvalid'] = 'The production site URL that config.php sets ($CFG->local_datacleaner_original_wwwroot) is not an http or https address.';
$string['error:sqlversioncomment'] = 'The SQL holds a MySQL executable comment (/*! ... */ or /*M! ... */), which the database would run while the data cleaner reads it as a comment. Write the statement without the comment markers.';
$string['error:unsafetowash'] = 'The data wash refused to run: this site may be production. See the reasons in the output.';
$string['error:washrunning'] = 'Another data wash is running on this site. Wait for it to finish. If none is running, a wash that was killed left its lock: the lock local_datacleaner_wash expires by itself a week after it was taken, or you can clear it at once by emptying the owner and expires columns of its row in the lock_db table (the database lock factory).';
$string['errordeletingdir'] = '-- ERROR -- An error was encountered while deleting the directory: {$a}';
$string['generalsettings'] = 'General settings';
$string['info'] = '<p>You can configure what and how data will be cleaned after it is cloned from production. </p><p>After the database and sitedata are cloned into another environment a CLI is run which will perform the cleaning. Several checks are performed to ensure that this cannot be run on the production environment.</p>';
$string['manage'] = 'Manage cleaning tasks';
$string['mismatch_threshold'] = 'Mismatch threshold';
$string['mismatch_threshold_desc'] = 'The data cleaner uses a heuristic to create cascade delete rules in the database that aren\'t normally there. Prior to creating a rule, it checks how many records would violate the potential relationship. This setting controls the threshold above which the relationship will not be created (which also means records in the target table will not be deleted). The threshold is expressed as a percentage of the total number of records involved. If the total number of records in a  table is less than 100, this value is ignored and any conflicts cause the rule not to be created.';
$string['noplugins'] = 'No data cleansing plugins found.';
$string['norecordedproduction'] = 'No valid production site URL is saved, so every wash is refused. Only on the production site, record its address with the button below. On a copy, set the address of the production site in the settings, or pin it in config.php.';
$string['original_wwwroot'] = 'Production site URL';
$string['original_wwwroot_desc'] = 'The address of the production site, the one site the data cleaner must never wash.

- A wash refuses to start when this site\'s address is this one, when none is saved, and on the site that the Environment bar (local_envbar) names as production.
- The address is compared by host and port only, so its scheme, path, letter case, final dot and default port do not matter. A copy must therefore live on another host than the production site.
- On the production site the setting only accepts that site\'s own address, so a change made there can never let a wash run.
- Every change is recorded in the config changes report.
- config.php can pin the address by setting $CFG->local_datacleaner_original_wwwroot to it, which overrides this setting and makes it read-only.

**Example**: https://moodle.example.edu';
$string['original_wwwroot_pinned'] = 'config.php sets this address ($CFG->local_datacleaner_original_wwwroot), so it cannot be changed here.';
$string['otherproduction'] = 'The recorded production site is {$a}, another site than this one. On a copy, this is as it should be: change nothing. On a production site that changed its address, save the new address under "Production site URL" in the general settings: until then the check of the address does not protect this site.';
$string['pluginname'] = 'Data cleaner';
$string['postwashcompleted'] = 'Postwash task completed.';
$string['postwashrunning'] = 'Running postwash task...';
$string['postwashtask'] = 'Data cleaner postwash task';
$string['privacy:metadata'] = 'The local datacleaner plugin does not store any personal data.';
$string['productionrecorded'] = 'This site\'s URL was saved as the production site URL.';
$string['recordproduction'] = 'Record this site as the production site';
$string['resetbutton'] = 'Reset URL';
$string['scheduledtaskpostwasherror'] = 'Data wash aborted due to safety checks failing. See the above logs for details.';
$string['sortorder'] = 'Sort order';
$string['stage'] = 'Wash stage';
$string['stagepostwash'] = 'Postwash';
$string['stageprewash'] = 'Prewash';
$string['subplugintype_cleaner'] = 'Data cleaner';
$string['subplugintype_cleaner_plural'] = 'Data cleaners';
