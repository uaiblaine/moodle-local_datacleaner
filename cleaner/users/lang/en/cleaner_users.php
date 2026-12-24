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
 * @package    cleaner_users
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['keepkeptusersmfa'] = 'Keep MFA factors of kept users';
$string['keepkeptusersmfa_desc'] = 'Whether the wash leaves the multi-factor authentication (MFA) factors of the users it does not clean as production had them.

* Unticked (the default): every MFA factor, pending code and verification record of every user is removed, the kept users\' included.
* Ticked: the kept users (site administrators while "Keep site admins unmodified" is ticked, and the users in "Non site administrator usernames") keep theirs; the factors of cleaned users and of users that no longer exist are removed all the same.
* Either way, the web service and REST tokens, private keys, mobile devices, password history, password reset requests, linked OAuth 2 logins and OAuth 2 refresh tokens of every user are removed.

**Example**: tick it on a copy that enforces MFA, so the kept administrators can still sign in; leave it unticked, and turn the MFA tool off for that environment through the environment matrix, on a copy handed to a vendor.

Applies only when the MFA tool is installed.';
$string['keepprofiledata'] = 'Keep profile data of cleaned users';
$string['keepprofiledata_desc'] = 'Whether the wash leaves the custom profile field values, the profile picture descriptions, the pending email address changes and the notification and backpack email addresses of the users it cleans as production had them.

* Unticked (the default): those values are removed from every cleaned user.
* Ticked: they stay; names, addresses and the other scrambled fields are cleaned all the same.
* Either way, the web service and REST tokens, private keys, mobile devices, password history, password reset requests, linked OAuth 2 logins, OAuth 2 refresh tokens and backpack connections of every user are removed, and so are the MFA factors (see "Keep MFA factors of kept users").
* Either way, the cleaned users lose their name as author of the files they uploaded, the SMS messages sent to them, their rows in the logs of old Moodle versions and their IP address in the standard log.

**Example**: leave it unticked for a copy handed to developers or a vendor; tick it for an internal copy where testers check a report built on a custom profile field.

Site administrators (while "Keep site admins unmodified" is ticked) and the users in "Non site administrator usernames" are never cleaned, whatever this setting says.';
$string['keepsiteadmins'] = 'Keep site admins unmodified';
$string['keepsiteadmins_desc'] = 'Tick to avoid modifying site administrator accounts and data.';
$string['keepusernames'] = 'Non site administrator usernames';
$string['keepusernames_desc'] = 'A comma separated list of non site administrator usernames that should be untouched.';
$string['pluginname'] = 'Scramble user data';
$string['privacy:metadata'] = 'The cleaner users plugin does not store any personal data.';
$string['willclearrows'] = 'Removing the credentials, secrets and profile data of the cleaned users...';
$string['wouldclearrows'] = 'Would remove or blank these rows of the {$a} cleaned users:';
$string['wouldscramble'] = 'Would scramble the names, institution, address and locale fields of {$a} users.';
