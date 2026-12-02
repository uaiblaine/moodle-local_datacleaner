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
 * Masks configuration values that look secret, by the setting's name or by the value's shape.
 *
 * Shared by every place the data cleaner shows or logs a configuration value: the environment matrix
 * (its production column, search results and wash output) and the preview of the config cleaner.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class secrets {
    /** @var string What a masked value prints as. */
    const MASK = '*****';

    /**
     * Does the setting's name say it holds a secret?
     *
     * @param string $name The setting name.
     * @return bool
     */
    public static function is_secret_name(string $name): bool {
        // Substrings that are secret wherever they sit (password, passwd, apikey, ...), then the short tokens
        // pw, pwd and key as a word of the name (bind_pw, key_id) or as its ending (bindpw, sitekey).
        return (bool) preg_match(
            '/pass|secret|token|api_?key|private_?key|salt|credential|client_?key|access_?key'
            . '|(?<![a-z])(?:pw|pwd|passwd|key)(?![a-z])|(?:pw|pwd|key)$/i',
            $name
        );
    }

    /**
     * Does the value look like a secret, whatever the setting is called?
     *
     * Matches a PEM block, a JSON web token, an address carrying a password (scheme://user:pass@host, the
     * password may hold a slash) and a run of 20 or more key characters with both letters and digits (API
     * keys, salts, hex digests). A URL, a path, a word or a number does not match.
     *
     * @param mixed $value The value.
     * @return bool
     */
    public static function looks_secret($value): bool {
        if (!is_scalar($value)) {
            return false;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return false;
        }
        if (preg_match('/-----BEGIN [A-Z ]+-----/', $value)) {
            return true;
        }
        if (preg_match('/^eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*$/', $value)) {
            return true;
        }
        // A password in the address may hold a slash (mysql://user:pa/ss@host), so it runs up to the at sign.
        if (preg_match('#[a-z][a-z0-9+.-]*://[^@\s/]*:[^@\s]+@#i', $value)) {
            return true;
        }
        return preg_match('#^[A-Za-z0-9+/=_.~-]{20,}$#', $value)
            && preg_match('/[A-Za-z]/', $value)
            && preg_match('/[0-9]/', $value);
    }

    /**
     * The value to show for a setting: the mask when its name or its value looks secret, else the value.
     *
     * Empty values are returned as they are, so "not set" stays visible.
     *
     * @param string $name The setting name.
     * @param mixed $value The value.
     * @return mixed
     */
    public static function mask(string $name, $value) {
        if ($value === null || $value === false || $value === '') {
            return $value;
        }
        return (self::is_secret_name($name) || self::looks_secret($value)) ? self::MASK : $value;
    }
}
