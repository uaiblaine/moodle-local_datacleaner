<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Post-install steps.
 *
 * @package   local_datacleaner
 * @copyright 2025 Dustin Huynh <dustinhuynh@catalyst-au.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Records this site's wwwroot as the production URL ($CFG->original_wwwroot).
 *
 * The CLI and the postwash task refuse to wash a site whose wwwroot matches it. A production URL already
 * stored (a reinstall) or pinned in config.php is kept. The value is base64-encoded
 * so that a database-wide search and replace of the URL on a copy of the site leaves it intact.
 */
function xmldb_local_datacleaner_install() {
    global $CFG;
    if (!\local_datacleaner\lib::is_original_wwwroot_set() && !\local_datacleaner\lib::is_original_wwwroot_pinned()) {
        \local_datacleaner\lib::set_original_wwwroot($CFG->wwwroot);
    }
}
