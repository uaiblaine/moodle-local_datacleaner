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
 * The one rule deciding which configuration values are secret, and the mask that hides them.
 *
 * Shared by every place the data cleaner shows or logs a configuration value: the environment matrix
 * (its production column, search results and wash output) and the preview of the config cleaner. A value
 * is secret when the setting's name says so, when the admin tree declares the setting as a password,
 * when core's admin presets list it among the settings with passwords, or when the value itself looks
 * like a secret ({@see is_secret_setting()}).
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class secrets {
    /** @var string What a masked value prints as. */
    const MASK = '*****';

    /** @var array|null Password-type settings of the admin tree, keyed by plugin then name; null until built. */
    private static $passwordsettings = null;

    /** @var array|null Every setting of the admin tree, keyed by plugin then name; null until built. */
    private static $treesettings = null;

    /** @var string|null Core's default list of settings with passwords, read from the admin tree. */
    private static $sensibledefault = null;

    /** @var array|null The last merged list of secret settings, with the admin presets list it was built from. */
    private static $merged = null;

    /**
     * Forget what was read from the admin tree, so the next call builds it again.
     *
     * The tree is read once per request because walking it is expensive; a caller that rebuilds the tree
     * (a test switching users) calls this too.
     */
    public static function reset_caches(): void {
        self::$passwordsettings = null;
        self::$treesettings = null;
        self::$sensibledefault = null;
        self::$merged = null;
    }

    /**
     * Does the setting's name say it holds a secret?
     *
     * Bare "oauth" and "private" are left out on purpose: core names non-secret settings with them
     * (smtpoauthservice, bigbluebuttonbn_disableprivatechat). "dsn" counts only as the start of a word or the
     * ending, so "uploadedsnippets" is not a data source name.
     *
     * @param string $name The setting name.
     * @return bool
     */
    public static function is_secret_name(string $name): bool {
        // Substrings that are secret wherever they sit (password, passwd, apikey, hmac, ...); dsn at a word start
        // or the end; the short tokens pw, pwd and key as a word of the name (bind_pw, key_id) or as its ending
        // (bindpw, sitekey); key or keys followed by digits (googlemapkey3) and keys as a word end (groupkeys).
        return (bool) preg_match(
            '/pass|secret|token|api_?key|private_?key|salt|credential|client_?key|access_?key|hmac|bearer|webhook'
            . '|(?<![a-z])dsn|dsn$|keys?\d+$|keys(?![a-z])'
            . '|(?<![a-z])(?:pw|pwd|passwd|key)(?![a-z])|(?:pw|pwd|key)$/i',
            $name
        );
    }

    /**
     * Does the value look like a secret, whatever the setting is called?
     *
     * Matches a PEM block, a JSON web token, an address carrying a password (scheme://user:pass@host, the
     * password may hold a slash), an Authorization header or a bare Bearer or Basic credential, a secret
     * passed as key=value in a connection string or a URL query (AccountKey=, password=, ?token=, &sig=;
     * not code=, which is a one-time grant), a value core encrypted (sodium:...) and a run of 20 or more key
     * characters with both letters and digits (API keys, salts, hex digests). A URL, a path, a word or a
     * number does not match. A pattern that cannot finish (a PCRE error) counts as a match, so an error hides a
     * value instead of showing it.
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
        // Core's \core\encryption output: the plaintext of an encryptedpassword setting is a secret by definition.
        if (str_starts_with($value, 'sodium:')) {
            return true;
        }
        if (self::matches('/-----BEGIN [A-Z0-9# .]+-----/', $value)) {
            return true;
        }
        if (self::matches('/^eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*$/', $value)) {
            return true;
        }
        // A password in the address may hold a slash or a colon (mysql://user:pa/ss@host), so it runs up to the at
        // sign. The user part stops at the first colon and both runs are possessive, so a long value without an at
        // sign fails in linear time; the greedy form backtracked over every colon (quadratic). The scheme is read
        // only from the start of its run of scheme characters (the lookbehind), so the run is scanned once and not
        // again from each of its characters, which was quadratic without PCRE's JIT; the run may start with digits
        // or signs before its first letter (-mysql://, 1db://), as any letter of it could start the scheme before.
        if (self::matches('#(?<![a-z0-9+.-])[0-9+.-]*+[a-z][a-z0-9+.-]*+://[^@\s/:]*+:[^@\s]++@#i', $value)) {
            return true;
        }
        // The credential must hold a digit or a base64 sign, or be 16 characters long, so a label such as
        // "Basic settings" is not one.
        $credential = '(?:bearer|basic)\s+(?=\S*[0-9+/=]|\S{16})[A-Za-z0-9._~+/-]{8,}=*';
        if (self::matches("#^{$credential}$#i", $value) || self::matches("#authorization\s*:\s*{$credential}#i", $value)) {
            return true;
        }
        // No space around the equals sign: connection strings, .env lines and URLs write none, while code in a
        // custom HTML or JavaScript setting ("var key = value") usually does.
        if (
            self::matches(
                '/(?:^|[?&;,\s])(?:account_?key|shared_?access_?key|shared_?access_?signature|password|passwd|pwd|pass'
                . '|secret|client_?secret|api_?key|access_?key|access_?token|auth_?token|token|key|sig|signature)'
                . '=[^\s&;,#\'"]{4,}/i',
                $value
            )
        ) {
            return true;
        }
        return self::matches('#^[A-Za-z0-9+/=_.~-]{20,}$#', $value)
            && self::matches('/[A-Za-z]/', $value)
            && self::matches('/[0-9]/', $value);
    }

    /**
     * Does the pattern match the value, counting a PCRE error (backtrack or JIT limit) as a match?
     *
     * {@see looks_secret()} decides whether a value is shown, so an error must hide it, not read as "no".
     *
     * @param string $pattern The pattern.
     * @param string $value The value.
     * @return bool
     */
    private static function matches(string $pattern, string $value): bool {
        return preg_match($pattern, $value) !== 0;
    }

    /**
     * Is the admin setting a password type setting (core's password classes and their subclasses)?
     *
     * @param mixed $setting An admin_setting instance.
     * @return bool
     */
    public static function is_password_setting($setting): bool {
        return $setting instanceof \admin_setting_configpasswordunmask
            || $setting instanceof \admin_setting_encryptedpassword;
    }

    /**
     * Read the password-type settings and core's default list of settings with passwords from the admin tree.
     */
    private static function load_admin_tree(): void {
        global $CFG;

        if (self::$passwordsettings !== null) {
            return;
        }
        require_once($CFG->libdir . '/adminlib.php');
        $passwords = [];
        $default = '';
        $all = [];
        self::collect_password_settings(admin_get_root(), $passwords, $default, $all);
        self::$passwordsettings = $passwords;
        self::$treesettings = $all;
        self::$sensibledefault = $default;
    }

    /**
     * Recursively collect password settings, and the default of adminpresets/sensiblesettings, from a node.
     *
     * @param mixed $node An admin tree node.
     * @param array $passwords Collected password settings, keyed by plugin then setting name.
     * @param string $sensibledefault Set to the default of adminpresets/sensiblesettings when the node holds it.
     * @param array $all Every setting met, keyed by plugin then setting name.
     */
    private static function collect_password_settings($node, array &$passwords, string &$sensibledefault, array &$all): void {
        if ($node instanceof \admin_settingpage) {
            foreach ((array) $node->settings as $setting) {
                $all[empty($setting->plugin) ? 'core' : $setting->plugin][$setting->name] = true;
                if (self::is_password_setting($setting)) {
                    $plugin = empty($setting->plugin) ? 'core' : $setting->plugin;
                    $passwords[$plugin][$setting->name] = true;
                }
                if (($setting->plugin ?? '') === 'adminpresets' && $setting->name === 'sensiblesettings') {
                    $sensibledefault = (string) $setting->get_defaultsetting();
                }
            }
        } else if ($node instanceof \admin_category && method_exists($node, 'get_children')) {
            foreach ($node->get_children() as $child) {
                self::collect_password_settings($child, $passwords, $sensibledefault, $all);
            }
        }
    }

    /**
     * Parse a list of settings in core's admin presets format (name@@plugin, comma separated).
     *
     * @param string $list The list.
     * @return array Keyed by plugin ('core' for 'none' or an empty plugin), then setting name.
     */
    private static function parse_sensible_settings(string $list): array {
        $settings = [];
        foreach (explode(',', $list) as $entry) {
            $parts = explode('@@', trim($entry));
            if (count($parts) != 2 || $parts[0] === '') {
                continue;
            }
            [$name, $plugin] = $parts;
            $plugin = ($plugin === '' || $plugin === 'none') ? 'core' : $plugin;
            $settings[$plugin][$name] = true;
        }
        return $settings;
    }

    /**
     * The settings declared as holding a secret: password-type settings of the admin tree and the admin presets
     * list of settings with passwords.
     *
     * The list is the union of core's default list and the site's adminpresets/sensiblesettings: the site can
     * add settings, never remove one core names, so an emptied or shortened list unmasks nothing.
     *
     * @return array Keyed by plugin ('core' for core settings), then setting name.
     */
    public static function get_secret_settings(): array {
        self::load_admin_tree();
        $list = trim((string) self::$sensibledefault . ',' . trim((string) get_config('adminpresets', 'sensiblesettings')), ',');
        // Rebuilt only when the list changes: the preview asks once per row.
        if (self::$merged !== null && self::$merged['list'] === $list) {
            return self::$merged['secrets'];
        }
        $secrets = self::$passwordsettings;
        foreach (self::parse_sensible_settings($list) as $plugin => $names) {
            $secrets[$plugin] = ($secrets[$plugin] ?? []) + $names;
        }
        self::$merged = ['list' => $list, 'secrets' => $secrets];
        return $secrets;
    }

    /**
     * Is the setting declared as holding a secret, by the admin tree or the admin presets list?
     *
     * @param string $configname The setting name.
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @return bool
     */
    public static function is_secret(string $configname, string $plugin): bool {
        $plugin = empty($plugin) ? 'core' : $plugin;
        return !empty(self::get_secret_settings()[$plugin][$configname]);
    }

    /**
     * Is the setting a password type setting of the admin tree?
     *
     * @param string $configname The setting name.
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @return bool
     */
    public static function is_password_type(string $configname, string $plugin): bool {
        $plugin = empty($plugin) ? 'core' : $plugin;
        self::load_admin_tree();
        return !empty(self::$passwordsettings[$plugin][$configname]);
    }

    /**
     * Does the admin tree hold a setting of this name?
     *
     * @param string $configname The setting name.
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @return bool
     */
    public static function is_in_admin_tree(string $configname, string $plugin): bool {
        $plugin = empty($plugin) ? 'core' : $plugin;
        self::load_admin_tree();
        return !empty(self::$treesettings[$plugin][$configname]);
    }

    /**
     * Is the setting's value forced in config.php ($CFG->config_php_settings or $CFG->forced_plugin_settings)?
     *
     * @param string $configname The setting name.
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @return bool
     */
    public static function is_forced_value(string $configname, string $plugin): bool {
        global $CFG;
        if ($plugin == 'core' || empty($plugin)) {
            return array_key_exists($configname, $CFG->config_php_settings);
        }
        return array_key_exists($plugin, $CFG->forced_plugin_settings) &&
            array_key_exists($configname, $CFG->forced_plugin_settings[$plugin]);
    }

    /**
     * The one rule: does this value of this setting hold a secret?
     *
     * True when the name says so ({@see is_secret_name()}), the admin tree or the admin presets list declares
     * the setting secret ({@see is_secret()}), or the value looks like a secret ({@see looks_secret()}, which
     * includes core's encrypted values).
     *
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @param string $configname The setting name.
     * @param mixed $value The value.
     * @return bool
     */
    public static function is_secret_setting(string $plugin, string $configname, $value): bool {
        return self::is_secret_name($configname)
            || self::is_secret($configname, $plugin)
            || self::looks_secret($value);
    }

    /**
     * The value to show for a setting: the mask when {@see is_secret_setting()} says secret, else the value.
     *
     * Empty values are returned as they are, so "not set" stays visible.
     *
     * @param string $plugin The plugin, 'core' or empty for core settings.
     * @param string $configname The setting name.
     * @param mixed $value The value.
     * @return mixed
     */
    public static function mask_setting(string $plugin, string $configname, $value) {
        if ($value === null || $value === false || $value === '') {
            return $value;
        }
        return self::is_secret_setting($plugin, $configname, $value) ? self::MASK : $value;
    }

    /**
     * The value to show when only the name is known: the mask when the name or the value looks secret.
     *
     * Prefer {@see mask_setting()}, which also reads the admin tree and the admin presets list.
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
