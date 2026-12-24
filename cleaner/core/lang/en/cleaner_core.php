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
 * @package    cleaner_core
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['deletemucfile'] = 'Delete muc file';
$string['deletemucfile_desc'] = 'Delete the cache (MUC) configuration file, before the wash purges any cache. Untick it only when that file describes this copy\'s own cache servers: with production\'s file, the purges reach production\'s servers when the copy can connect to them.';
$string['keepmessages'] = 'Keep messages and notifications';
$string['keepmessages_desc'] = 'Whether the wash leaves the messages, conversations and notifications as production had them.

* Unticked (the default): every message, notification, read or deleted mark, message awaiting an email digest, and individual or self conversation is removed, the kept administrators\' included. A group\'s conversation stays with its members, without its messages.
* Ticked: they all stay, with the words users wrote to each other.
* Either way, the site\'s OAuth 2 access tokens, the system account refresh tokens and the OAuth 2 client secrets are removed, so an administrator of the copy connects the OAuth 2 services again.
* Either way, the AI providers, SMS gateways and payment gateways are disabled with their configuration emptied, and the LTI shared secrets are emptied, so an administrator of the copy enters the keys and enables them again.
* Either way, this site\'s own OAuth 2 server loses its signing and encryption keys, its tokens, authorisation codes, consents and client secrets, and every cache is purged so no web node keeps the old keys. Core makes new keys on first use; the registered clients stay, and an administrator of the copy issues each one a new secret.
* Either way, the LTI 1.3 signing keys of the External tool activity and of the Publish as LTI tool enrolment method are replaced with new ones, so a launch or service request signed on the copy does not verify against production\'s keys; an LTI 1.3 partner of the copy reads the new public key from the copy\'s key set URL.

**Example**: leave it unticked for any copy that people outside the production team use; tick it only to reproduce a messaging problem on a copy kept as private as production.';
$string['messageskept'] = 'Messages, conversations and notifications are kept.';
$string['pluginname'] = 'Cleanup core';
$string['privacy:metadata'] = 'The cleaner core plugin does not store any personal data.';
$string['willclearintegrations'] = 'Will disable the AI providers, SMS gateways and payment gateways and empty their configuration, empty the LTI shared secrets and the secrets of the repository and portfolio instances, and delete the logins at external services kept in user preferences.';
$string['willclearmessages'] = 'Will empty the messages, conversations and notifications.';
$string['willclearoauth2server'] = 'Will remove the keys, tokens, authorisation codes, consents and client secrets of this site\'s OAuth 2 server, and purge all caches.';
$string['willclearsecrets'] = 'Will remove the site\'s OAuth 2 tokens and client secrets, its LTI access tokens and its registration.';
$string['willdeletemuc'] = 'Will delete muc file.';
$string['willpurgestores'] = 'Will purge the caches through these cache stores: {$a}.';
$string['willrenewltikeys'] = 'Will replace the LTI 1.3 signing keys of the External tool activity and of the Publish as LTI tool enrolment method with new ones.';
$string['willtruncatetables'] = 'Will truncate {$a} tables.';
$string['wouldclearintegrations'] = 'Would disable these AI providers, SMS gateways and payment gateways and empty their configuration, empty these LTI, repository and portfolio secrets, and delete these user preferences:';
$string['wouldclearmessages'] = 'Would remove these messages, conversations and notifications:';
$string['wouldclearoauth2server'] = 'Would remove these keys and rows of this site\'s OAuth 2 server, and purge all caches:';
$string['wouldclearsecrets'] = 'Would remove or blank these credentials of the site:';
$string['woulddeletemuc'] = 'Would delete muc file.';
$string['wouldrenewltikeys'] = 'Would replace these LTI 1.3 signing keys with new ones:';
$string['wouldtruncatetables'] = 'Would truncate {$a} tables.';
