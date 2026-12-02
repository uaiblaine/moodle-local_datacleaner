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

namespace local_datacleaner\local;

/**
 * The one reader of local_envbar, an optional plugin the data cleaner does not declare as a dependency.
 *
 * Every caller reaches it through the dependency container (`\core\di::get(envbar::class)`), so a site
 * without local_envbar gets empty answers instead of a fatal error, and a test replaces it with
 * `\core\di::set()` to stand for an installed Environment bar.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class envbar {
    /**
     * Is local_envbar installed?
     *
     * @return bool
     */
    public function is_installed(): bool {
        return class_exists('\local_envbar\local\envbarlib');
    }

    /**
     * The production site URL local_envbar holds.
     *
     * @return string|null The URL, or null when local_envbar is missing or has none.
     */
    public function get_prod_wwwroot(): ?string {
        if (!$this->is_installed()) {
            return null;
        }
        $url = \local_envbar\local\envbarlib::getprodwwwroot();
        return empty($url) ? null : (string) $url;
    }

    /**
     * The environments configured in local_envbar.
     *
     * @return array Records with showtext and matchpattern; empty when local_envbar is missing.
     */
    public function get_records(): array {
        if (!$this->is_installed()) {
            return [];
        }
        return (array) \local_envbar\local\envbarlib::get_records();
    }
}
