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

namespace local_datacleaner;

use local_datacleaner\local\envbar;

/**
 * The production site URL and the rule that decides whether this site may be washed.
 *
 * The production URL comes from config.php when it pins one ($CFG->local_datacleaner_original_wwwroot, a
 * plain URL), otherwise from the core config original_wwwroot (base64, so that a database-wide search and
 * replace of the URL on a copy leaves it intact). Every wash door asks {@see get_unsafe_reasons()} or
 * {@see require_safe_to_wash()}, and every write of the stored URL goes through {@see set_original_wwwroot()}.
 *
 * @package local_datacleaner
 * @author Jason den Dulk <jasondendulk@catalyst-au.net>
 * @copyright 2026 Catalyst IT
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lib {
    /** @var string The config.php key that pins the production URL; only config.php counts. */
    const PIN_KEY = 'local_datacleaner_original_wwwroot';

    /** @var string The config.php key that allows a wash on this site; only config.php counts. */
    const FLAG_KEY = 'local_datacleaner_allowexecution';

    /** @var string The config.php key that lets the custom SQL cleaners run their SQL; only config.php counts. */
    const CUSTOM_SQL_FLAG_KEY = 'local_datacleaner_allowcustomsql';

    /**
     * Does config.php pin the production URL?
     *
     * Read from $CFG->config_php_settings, which holds only what config.php set, so a database value with
     * the same name does not count.
     *
     * @return bool
     */
    public static function is_original_wwwroot_pinned(): bool {
        global $CFG;
        return isset($CFG->config_php_settings[self::PIN_KEY]) && $CFG->config_php_settings[self::PIN_KEY] !== '';
    }

    /**
     * The production URL config.php pins.
     *
     * @return string|null The URL, or null when nothing is pinned or the pinned value is not an http(s) URL.
     */
    public static function get_pinned_original_wwwroot(): ?string {
        global $CFG;
        if (!self::is_original_wwwroot_pinned()) {
            return null;
        }
        $url = trim((string) $CFG->config_php_settings[self::PIN_KEY]);
        return self::normalise_url($url) === null ? null : $url;
    }

    /**
     * Decode a stored original_wwwroot value.
     *
     * Fails closed: anything but the canonical base64 of an http(s) URL with a host (a plain URL written
     * with admin/cli/cfg.php, a value cut short, garbage that happens to decode) counts as not set.
     *
     * @param mixed $stored The stored value.
     * @return string|null The URL, or null when the value is missing or invalid.
     */
    public static function decode_stored_wwwroot($stored): ?string {
        if (!is_string($stored) || $stored === '') {
            return null;
        }
        $decoded = base64_decode($stored, true);
        if ($decoded === false || base64_encode($decoded) !== $stored) {
            return null;
        }
        return self::normalise_url($decoded) === null ? null : $decoded;
    }

    /**
     * The production URL stored in the database (core config original_wwwroot), decoded.
     *
     * @return string|null The URL, or null when none is stored or the stored value is invalid.
     */
    public static function get_stored_original_wwwroot(): ?string {
        global $CFG;
        return self::decode_stored_wwwroot($CFG->original_wwwroot ?? null);
    }

    /**
     * Is a valid production URL known, pinned or stored?
     *
     * @return bool
     */
    public static function is_original_wwwroot_set(): bool {
        return self::get_original_wwwroot() !== null;
    }

    /**
     * The production site URL: the one config.php pins, else the stored one.
     *
     * A pin, even an invalid one, hides the stored value: config.php is the owner's word.
     *
     * @return string|null The URL, or null when none is known.
     */
    public static function get_original_wwwroot(): ?string {
        if (self::is_original_wwwroot_pinned()) {
            return self::get_pinned_original_wwwroot();
        }
        return self::get_stored_original_wwwroot();
    }

    /**
     * Reduce a site URL to what identifies the site: the host in lower case (a trailing dot dropped, an
     * international name converted to punycode when intl is available) and the port when it is not 80 or 443.
     *
     * The scheme, user, password, path, query and fragment are ignored on purpose: a copy of a site must live
     * on another host, so `https://prod` and `https://prod/moodle` are the same site, and in
     * `https://prod@evil` the host is `evil`.
     *
     * Lenient on purpose: the safety checks compare sites through it, and a witness of production it refused would
     * name no site, so the check that reads it would pass. White space around the URL is dropped; a URL printed as
     * a link goes through {@see is_linkable_url()} instead.
     *
     * @param string|null $url The URL.
     * @return string|null The normalised form, or null when the URL is not http(s) with a host.
     */
    public static function normalise_url(?string $url): ?string {
        if ($url === null) {
            return null;
        }
        $parts = parse_url(trim($url));
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $host = \core_text::strtolower(rtrim($parts['host'], '.'));
        if ($host === '') {
            return null;
        }
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii = idn_to_ascii($host, \IDNA_NONTRANSITIONAL_TO_ASCII);
            if ($ascii !== false) {
                $host = strtolower($ascii);
            }
        }
        $port = $parts['port'] ?? null;
        if ($port === 80 || $port === 443) {
            $port = null;
        }
        return $host . ($port === null ? '' : ':' . $port);
    }

    /**
     * A URL as it may be printed or logged: the user and password of its authority removed.
     *
     * Everything up to the last at sign goes, so a password that contains a slash cannot leave a part behind.
     *
     * @param string $url The URL.
     * @return string The URL without credentials.
     */
    public static function redact_url(string $url): string {
        if (preg_match('#^([a-z][a-z0-9+.-]*://)(.*)$#is', $url, $matches)) {
            $at = strrpos($matches[2], '@');
            if ($at !== false) {
                return $matches[1] . substr($matches[2], $at + 1);
            }
        }
        return $url;
    }

    /**
     * Text typed elsewhere (an Environment bar name or URL) made safe for an admin setting description.
     *
     * Core runs a description through markdown_to_html(), so HTML escaping is not enough: the text
     * `[click](javascript:alert(1))` is a link there. This is s() followed by the numeric entity of every
     * character Markdown (with Markdown Extra) acts on; the page shows the same text, and the Markdown parser
     * sees none of its syntax. The entities s() itself wrote (`&amp;`, `&#039;`) pass through the second step
     * untouched: escaping their `#` would show `&#35;039;`. Line breaks become spaces, because a list or
     * heading marker opens a line.
     *
     * @param string $text The text.
     * @return string The text for a description or a heading's information.
     */
    public static function markdown_safe(string $text): string {
        $text = preg_replace('/\s*[\r\n]+\s*/', ' ', $text);
        return preg_replace_callback(
            '/&(?:#[0-9]+|[A-Za-z]+);|[\[\]()\x60*_!#<>\\\\{}|~+=-]/',
            fn($m) => strlen($m[0]) > 1 ? $m[0] : '&#' . ord($m[0]) . ';',
            s($text)
        );
    }

    /**
     * May this URL be printed as the address of a link: an http(s) URL with a host, holding no white space and no
     * control character anywhere, its ends included?
     *
     * Core runs a setting description through Markdown, where a blank line ends the paragraph inside the address and
     * what follows is read as Markdown of its own. Only for printing: sites are compared through
     * {@see normalise_url()}, which must keep recognising such a URL.
     *
     * @param string|null $url The URL.
     * @return bool
     */
    public static function is_linkable_url(?string $url): bool {
        return $url !== null && preg_match('/[\x00-\x20\x7f]/', $url) === 0 && self::normalise_url($url) !== null;
    }

    /**
     * Do two URLs name the same site, after {@see normalise_url()}?
     *
     * @param string|null $a A URL.
     * @param string|null $b Another URL.
     * @return bool False when either is missing or invalid.
     */
    public static function same_site(?string $a, ?string $b): bool {
        $a = self::normalise_url($a);
        $b = self::normalise_url($b);
        return $a !== null && $a === $b;
    }

    /**
     * Is $CFG->wwwroot the production URL, the pinned one or the stored one?
     *
     * The stored URL counts even while config.php pins another: a config.php copied from a staging site to
     * production must not hide the witness production holds in its own database.
     *
     * @return bool
     */
    public static function is_original_wwwroot(): bool {
        global $CFG;
        return self::same_site($CFG->wwwroot, self::get_original_wwwroot())
            || self::same_site($CFG->wwwroot, self::get_stored_original_wwwroot());
    }

    /**
     * The production URL stored in the database when it names another site than this one and no pin replaces it.
     *
     * So it is on every copy. On a production site that changed its address it means the stored URL no longer
     * recognises the site, and nothing but the config.php flag stops a wash there: the management page shows it.
     *
     * @return string|null The URL without credentials, null when none is stored, it names this site or config.php pins one.
     */
    public static function get_other_stored_wwwroot(): ?string {
        global $CFG;
        $stored = self::get_stored_original_wwwroot();
        if ($stored === null || self::is_original_wwwroot_pinned() || self::same_site($CFG->wwwroot, $stored)) {
            return null;
        }
        return self::redact_url($stored);
    }

    /**
     * The production URL local_envbar holds, when it is installed.
     *
     * @return string|null
     */
    public static function get_envbar_prod_wwwroot(): ?string {
        return \core\di::get(envbar::class)->get_prod_wwwroot();
    }

    /**
     * Does local_envbar say this site is production?
     *
     * @return bool
     */
    public static function is_envbar_production(): bool {
        global $CFG;
        return self::same_site($CFG->wwwroot, self::get_envbar_prod_wwwroot());
    }

    /**
     * Is this site production by any recorded fact: the pinned URL, the stored URL or local_envbar's?
     *
     * @return bool
     */
    public static function is_production_site(): bool {
        return self::is_original_wwwroot() || self::is_envbar_production();
    }

    /**
     * Why this site must not be washed; the one rule every wash door applies.
     *
     * $force (the --force option of the CLI scripts) skips only the check of the URL stored in the
     * database when config.php pins nothing: missing, invalid or equal to $CFG->wwwroot. A URL pinned in
     * config.php, a stored URL equal to this site while another one is pinned, local_envbar's production URL
     * and the config.php flag are always checked.
     *
     * @param bool $force Skip the check of the stored production URL.
     * @return array Reasons keyed by lang string id, each a printable message; empty when the wash may run.
     */
    public static function get_unsafe_reasons(bool $force = false): array {
        global $CFG;

        $reasons = [];
        $wwwroot = $CFG->wwwroot;
        // The messages are printed and logged: no user or password of the URL goes into them.
        $shown = self::redact_url($wwwroot);

        if (self::is_original_wwwroot_pinned()) {
            $pinned = self::get_pinned_original_wwwroot();
            if ($pinned === null) {
                $reasons['error:pinnedwwwrootinvalid'] = get_string('error:pinnedwwwrootinvalid', 'local_datacleaner');
            } else if (self::same_site($wwwroot, $pinned)) {
                $reasons['error:ispinnedwwwroot'] = get_string('error:ispinnedwwwroot', 'local_datacleaner', $shown);
            }
            // The pin hides the stored URL from every reader, so look at it here: a config.php copied from a
            // staging site must not hide the production witness this database holds.
            if (self::same_site($wwwroot, self::get_stored_original_wwwroot())) {
                $reasons['error:isoriginalwwwroot'] = get_string('error:isoriginalwwwroot', 'local_datacleaner', $shown);
            }
        } else if (!$force) {
            $stored = self::get_stored_original_wwwroot();
            if ($stored === null) {
                $reasons['error:nooriginalwwwroot'] = get_string('error:nooriginalwwwroot', 'local_datacleaner');
            } else if (self::same_site($wwwroot, $stored)) {
                $reasons['error:isoriginalwwwroot'] = get_string('error:isoriginalwwwroot', 'local_datacleaner', $shown);
            }
        }

        if (self::is_envbar_production()) {
            $reasons['error:isenvbarproduction'] = get_string('error:isenvbarproduction', 'local_datacleaner', $shown);
        }

        if (empty($CFG->config_php_settings[self::FLAG_KEY])) {
            $reasons['error:explicitconfigphp'] = get_string('error:explicitconfigphp', 'local_datacleaner');
        }

        return $reasons;
    }

    /**
     * Does config.php let the custom SQL cleaners (cleaner_custom_sql_pre and cleaner_custom_sql_post) run SQL?
     *
     * Read from $CFG->config_php_settings, as the wash flag is: a value saved in the database, which any holder of
     * moodle/site:config can write, does not count.
     *
     * @return bool
     */
    public static function is_custom_sql_allowed(): bool {
        global $CFG;
        return !empty($CFG->config_php_settings[self::CUSTOM_SQL_FLAG_KEY]);
    }

    /**
     * Throw unless this site may be washed, see {@see get_unsafe_reasons()}.
     *
     * @param bool $force Skip the check of the stored production URL.
     * @throws \moodle_exception error:unsafetowash, with the reasons as debug information.
     */
    public static function require_safe_to_wash(bool $force = false): void {
        $reasons = self::get_unsafe_reasons($force);
        if ($reasons) {
            throw new \moodle_exception('error:unsafetowash', 'local_datacleaner', '', null, implode("\n", $reasons));
        }
    }

    /**
     * Save a production URL in the database, logged in the config changes report.
     *
     * The one writer of original_wwwroot. Refused when config.php pins the URL (nothing to save), when the
     * value is not an http(s) URL, and when this site is production by any recorded fact and the new URL
     * names another site than this one: production can only re-arm the safeguard (save its own URL),
     * never disarm it, so an administrator
     * of production who changes the setting cannot make a wash pass there. A copy whose saved URL is its own
     * is corrected from config.php (the pin) or the command line, never from the web.
     *
     * @param string $url The production URL.
     * @return string Empty on success or when nothing changes, else the error message.
     */
    public static function set_original_wwwroot(string $url): string {
        global $CFG;

        if (self::is_original_wwwroot_pinned()) {
            return get_string('error:originalwwwrootpinned', 'local_datacleaner');
        }
        $url = trim($url);
        if (self::normalise_url($url) === null) {
            return get_string('error:originalwwwrootinvalid', 'local_datacleaner');
        }

        $current = self::get_stored_original_wwwroot();
        if ($current !== null && self::same_site($current, $url)) {
            return '';
        }
        if (self::is_production_site() && !self::same_site($url, $CFG->wwwroot)) {
            return get_string('error:originalwwwrootfromproduction', 'local_datacleaner');
        }

        $old = $CFG->original_wwwroot ?? null;
        $new = base64_encode($url);
        set_config('original_wwwroot', $new);
        add_to_config_log('original_wwwroot', $old, $new, null);
        return '';
    }

    /**
     * Split a list typed into a setting: one item per line, any line ending (a browser posts CRLF), trimmed,
     * empty items dropped.
     *
     * @param string|null $text The setting value.
     * @param bool $commas Also split on commas, for the settings documented as comma-separated.
     * @return string[] The items, in order.
     */
    public static function split_list(?string $text, bool $commas = false): array {
        if ($text === null || $text === '') {
            return [];
        }
        $items = preg_split($commas ? '/(?:,|\R)/' : '/\R/', $text);
        return array_values(array_filter(array_map('trim', $items), fn($item) => $item !== ''));
    }
}
