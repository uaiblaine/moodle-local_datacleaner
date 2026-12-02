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

namespace local_datacleaner;

/**
 * Text setting for the production site URL, stored base64-encoded in the core config original_wwwroot.
 *
 * Encoded so that a search and replace of the site URL in the database (e.g. the replace_urls cleaner)
 * cannot rewrite it. Reads go through {@see lib::get_original_wwwroot()} and writes through
 * {@see lib::set_original_wwwroot()}, which logs every change and refuses one made on production. When
 * config.php pins the URL ($CFG->local_datacleaner_original_wwwroot) the setting only displays it.
 *
 * @package   local_datacleaner
 * @copyright 2025 Dustin Huynh <dustinhuynh@catalyst-au.net>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_configencodedtext extends \admin_setting_configtext {
    /**
     * Read-only when config.php pins the production URL.
     *
     * @return bool
     */
    public function is_readonly(): bool {
        return lib::is_original_wwwroot_pinned();
    }

    /**
     * Return the setting: the pinned URL, else the stored one decoded.
     *
     * @return string|null The URL; '' when a value is stored but invalid; null when nothing is stored yet.
     */
    public function get_setting() {
        global $CFG;
        if (lib::is_original_wwwroot_pinned()) {
            return (string) lib::get_pinned_original_wwwroot();
        }
        if (!isset($CFG->original_wwwroot)) {
            return null;
        }
        return (string) lib::get_stored_original_wwwroot();
    }

    /**
     * Save the URL through {@see lib::set_original_wwwroot()}; nothing is written while config.php pins it.
     *
     * @param mixed $data The submitted value.
     * @return string Empty string on success, error message otherwise.
     */
    public function write_setting($data) {
        if (lib::is_original_wwwroot_pinned()) {
            return '';
        }
        $validated = $this->validate($data);
        if ($validated !== true) {
            return $validated;
        }
        return lib::set_original_wwwroot((string) $data);
    }

    /**
     * Return an XHTML string for the setting, with a button that fills in the current $CFG->wwwroot, or the
     * pinned URL as read-only text when config.php sets it.
     *
     * @param mixed $data The current value.
     * @param string $query Search query.
     * @return string Returns an XHTML string
     */
    public function output_html($data, $query = '') {
        global $CFG;
        if (lib::is_original_wwwroot_pinned()) {
            $this->description .= ' ' . get_string('original_wwwroot_pinned', 'local_datacleaner');
            return parent::output_html($data, $query);
        }
        $elementid = $this->get_id();
        $textbox = parent::output_html($data, $query);
        $resetbutton = \html_writer::tag(
            'button',
            get_string('resetbutton', 'local_datacleaner'),
            [
                'type' => 'button',
                'onclick' => "document.getElementById('{$elementid}').value = " . json_encode($CFG->wwwroot),
                'class' => 'btn btn-secondary',
            ],
        );
        $html = \html_writer::div(
            $textbox . $resetbutton,
            'mb-3'
        );
        return $html;
    }
}
