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
 * Stands for an installed local_envbar, through the dependency container.
 *
 * Use: `\core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar($prod, $records));`
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_envbar extends \local_datacleaner\local\envbar {
    /** @var string|null The production URL it reports. */
    private $prodwwwroot;

    /** @var array The environments it reports. */
    private $records;

    /**
     * Constructor.
     *
     * @param string|null $prodwwwroot The production URL to report.
     * @param array $records Environments, each with showtext and matchpattern.
     */
    public function __construct(?string $prodwwwroot, array $records = []) {
        $this->prodwwwroot = $prodwwwroot;
        $this->records = $records;
    }

    /**
     * Installed.
     *
     * @return bool
     */
    public function is_installed(): bool {
        return true;
    }

    /**
     * The production URL given to the constructor.
     *
     * @return string|null
     */
    public function get_prod_wwwroot(): ?string {
        return $this->prodwwwroot;
    }

    /**
     * The environments given to the constructor.
     *
     * @return array
     */
    public function get_records(): array {
        return $this->records;
    }
}
