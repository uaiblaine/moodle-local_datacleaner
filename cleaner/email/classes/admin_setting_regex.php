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

namespace cleaner_email;

/**
 * A text setting holding a regular expression the site's database must accept.
 *
 * The expression runs in the database ({@see \moodle_database::sql_regex()}), whose dialect differs by family,
 * so it is checked there on save: a pattern the database rejects would otherwise stop the email cleaner in the
 * middle of a wash.
 *
 * @package    cleaner_email
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_regex extends \admin_setting_configtext {
    /**
     * Accept an empty value, or a regular expression the database compiles.
     *
     * @param string $data The posted value.
     * @return true|string True, or the error to show.
     */
    public function validate($data) {
        global $CFG, $DB;

        $valid = parent::validate($data);
        if ($valid !== true || $data === '') {
            return $valid;
        }
        // Matched against the guest account, which every site has, so the database evaluates the pattern.
        try {
            $DB->record_exists_select(
                'user',
                'id = :id AND email ' . $DB->sql_regex(false) . ' :pattern',
                ['id' => $CFG->siteguest, 'pattern' => $data]
            );
        } catch (\dml_exception $e) {
            return get_string('invalidregex', 'cleaner_email');
        }
        return true;
    }
}
