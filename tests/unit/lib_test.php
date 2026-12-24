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

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Unit tests for the data cleaner lib class.
 *
 * @package local_datacleaner
 * @author Jason den Dulk <jasondendulk@catalyst-au.net>
 * @copyright 2026 Catalyst IT
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(lib::class)]
final class lib_test extends advanced_testcase {
    /** @var string A production URL that is not this site's. */
    const PROD_URL = 'https://prod.example.com';

    /**
     * Load the fixtures.
     */
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/../fixtures/fake_envbar.php');
    }

    /**
     * Make the site safe to wash: another production URL stored and the config.php flag set.
     */
    private function make_safe_copy(): void {
        global $CFG;
        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        $CFG->config_php_settings[lib::FLAG_KEY] = true;
    }

    /**
     * $CFG->wwwroot spelt differently: host in capitals, http instead of https, a final slash.
     *
     * @return string
     */
    private function wwwroot_variant(): string {
        global $CFG;
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $variant = str_replace($host, strtoupper($host), $CFG->wwwroot);
        return preg_replace('#^https://#', 'http://', $variant) . '/';
    }

    /**
     * The category list comes back sorted by path with the table's own fields only, and with every category's context
     * loaded, so reading them asks the database nothing more. The list is cached in a static, hence the own process.
     */
    #[RunInSeparateProcess]
    public function test_categories_come_with_their_contexts_loaded(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/datacleaner/lib.php');
        $this->resetAfterTest(true);
        $parent = $this->getDataGenerator()->create_category();
        $this->getDataGenerator()->create_category(['parent' => $parent->id]);
        $this->getDataGenerator()->create_category();
        \context_helper::reset_caches();

        $categories = local_datacleaner_get_categories();

        $this->assertCount($DB->count_records('course_categories'), $categories);
        $paths = array_column($categories, 'path');
        $sorted = $paths;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $paths);
        $this->assertEqualsCanonicalizing(array_keys($DB->get_columns('course_categories')), array_keys($categories[0]));

        $reads = $DB->perf_get_reads();
        foreach ($categories as $category) {
            $this->assertInstanceOf(\context_coursecat::class, \context_coursecat::instance($category['id']));
        }
        $this->assertSame($reads, $DB->perf_get_reads());
    }

    /**
     * Tests when original_wwwroot has not been set.
     */
    public function test_original_wwwroot_not_set(): void {
        $this->resetAfterTest(true);
        unset_config('original_wwwroot');

        $this->assertFalse(lib::is_original_wwwroot_set());
        $this->assertNull(lib::get_original_wwwroot());
        $this->assertFalse(lib::is_original_wwwroot());
    }

    /**
     * Tests when original_wwwroot is set to the current site URL, i.e. this is production.
     */
    public function test_original_wwwroot_is_current_site(): void {
        global $CFG;
        $this->resetAfterTest(true);
        set_config('original_wwwroot', base64_encode($CFG->wwwroot));

        $this->assertTrue(lib::is_original_wwwroot_set());
        $this->assertEquals($CFG->wwwroot, lib::get_original_wwwroot());
        $this->assertTrue(lib::is_original_wwwroot());
    }

    /**
     * Tests when original_wwwroot is set to another URL, i.e. this is not production.
     */
    public function test_original_wwwroot_is_other_site(): void {
        $this->resetAfterTest(true);
        set_config('original_wwwroot', base64_encode(self::PROD_URL));

        $this->assertTrue(lib::is_original_wwwroot_set());
        $this->assertEquals(self::PROD_URL, lib::get_original_wwwroot());
        $this->assertFalse(lib::is_original_wwwroot());
    }

    /**
     * A stored value that is not the canonical base64 of an http(s) URL counts as not set, so the wash refuses.
     *
     * A plain URL written with admin/cli/cfg.php used to decode to garbage that never equals $CFG->wwwroot,
     * which let the wash pass on production.
     */
    public function test_invalid_stored_value_is_not_set(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $CFG->config_php_settings[lib::FLAG_KEY] = true;

        $invalid = [
            'plain URL' => $CFG->wwwroot,
            'decodes to a word' => base64_encode('hello'),
            'padding removed' => rtrim(base64_encode(self::PROD_URL . '/x'), '='),
            'not base64' => '!!!',
        ];
        foreach ($invalid as $label => $value) {
            set_config('original_wwwroot', $value);
            $this->assertNull(lib::get_original_wwwroot(), $label);
            $this->assertArrayHasKey('error:nooriginalwwwroot', lib::get_unsafe_reasons(), $label);
        }

        // Control: the canonical encoding of a URL is read.
        set_config('original_wwwroot', base64_encode(self::PROD_URL . '/x'));
        $this->assertSame(self::PROD_URL . '/x', lib::get_original_wwwroot());
        $this->assertSame([], lib::get_unsafe_reasons());
    }

    /**
     * URLs are compared on host and port, ignoring scheme, path, letter case and default ports.
     */
    public function test_same_site_normalises(): void {
        $this->assertTrue(lib::same_site('https://Prod.Example.com/', 'http://prod.example.com'));
        $this->assertTrue(lib::same_site('https://prod.example.com:443/moodle/', 'https://prod.example.com/moodle'));
        $this->assertTrue(lib::same_site('http://prod.example.com:80', 'https://prod.example.com'));
        $this->assertFalse(lib::same_site('https://prod.example.com:8443', 'https://prod.example.com'));
        $this->assertTrue(lib::same_site('https://prod.example.com/moodle', 'https://prod.example.com'));
        $this->assertFalse(lib::same_site('https://prod.example.com', 'https://test.example.com'));
        $this->assertFalse(lib::same_site('ftp://prod.example.com', 'ftp://prod.example.com'));
        $this->assertFalse(lib::same_site(null, null));
    }

    /**
     * Only the host and the port name a site: a path, userinfo, a trailing dot and an international name are
     * read the way a browser reads them, so a copy of the same host cannot pass for another site.
     */
    public function test_same_site_is_host_and_port(): void {
        // A path does not make another site: a copy must live on another host.
        $this->assertTrue(lib::same_site('https://prod.example.com', 'https://prod.example.com/moodle'));
        $this->assertTrue(lib::same_site('https://prod.example.com/a', 'http://PROD.example.com/b/'));
        // A trailing dot is the same host.
        $this->assertTrue(lib::same_site('https://prod.example.com.', 'https://prod.example.com'));
        // The host of userinfo@host is the part after the at sign.
        $this->assertSame('evil.example', lib::normalise_url('https://prod.example.com@evil.example'));
        $this->assertFalse(lib::same_site('https://prod.example.com@evil.example', 'https://prod.example.com'));
        $this->assertTrue(lib::same_site('https://user:pass@prod.example.com/x', 'https://prod.example.com'));
        // Another host, or another port, is another site (control).
        $this->assertFalse(lib::same_site('https://prod.example.com.evil.example', 'https://prod.example.com'));
        $this->assertSame('prod.example.com:8443', lib::normalise_url('https://prod.example.com:8443/x'));
        $this->assertSame('prod.example.com', lib::normalise_url('http://prod.example.com:80'));
        $this->assertNull(lib::normalise_url('https:///path'));
        $this->assertNull(lib::normalise_url('https://./'));
    }

    /**
     * An international host name and its punycode form are the same site.
     */
    public function test_same_site_converts_idn(): void {
        if (!function_exists('idn_to_ascii')) {
            $this->markTestSkipped('The intl extension is not available.');
        }
        $this->assertTrue(lib::same_site('https://b' . "\u{00fc}" . 'cher.example', 'https://xn--bcher-kva.example/moodle'));
        $this->assertFalse(lib::same_site('https://b' . "\u{00fc}" . 'cher.example', 'https://bucher.example'));
    }

    /**
     * Credentials never reach a printed URL, even a password that holds a slash.
     */
    public function test_redact_url(): void {
        $this->assertSame('https://prod.example.com/x', lib::redact_url('https://user:s3cr3t@prod.example.com/x'));
        $this->assertSame('mysql://h/db', lib::redact_url('mysql://u:pa/ss@h/db'));
        $this->assertSame('https://prod.example.com', lib::redact_url('https://prod.example.com'));
        $this->assertSame('not a url', lib::redact_url('not a url'));
    }

    /**
     * The stored production URL matches this site after normalisation, so the wash refuses.
     */
    public function test_stored_url_matches_after_normalisation(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $CFG->config_php_settings[lib::FLAG_KEY] = true;

        set_config('original_wwwroot', base64_encode($this->wwwroot_variant()));
        $this->assertArrayHasKey('error:isoriginalwwwroot', lib::get_unsafe_reasons());

        // Control: another host passes.
        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        $this->assertSame([], lib::get_unsafe_reasons());
    }

    /**
     * Each safeguard refuses on its own, and --force skips only the stored production URL.
     */
    public function test_unsafe_reasons_and_force_scope(): void {
        global $CFG;
        $this->resetAfterTest(true);

        // Control: a safe copy has no reason, with or without --force.
        $this->make_safe_copy();
        $this->assertSame([], lib::get_unsafe_reasons());
        $this->assertSame([], lib::get_unsafe_reasons(true));

        // Stored URL is this site: refused; --force skips it.
        set_config('original_wwwroot', base64_encode($CFG->wwwroot));
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons()));
        $this->assertSame([], lib::get_unsafe_reasons(true));

        // No stored URL: refused; --force skips it.
        unset_config('original_wwwroot');
        $this->assertSame(['error:nooriginalwwwroot'], array_keys(lib::get_unsafe_reasons()));
        $this->assertSame([], lib::get_unsafe_reasons(true));

        // The config.php flag: --force never skips it, and a database value does not count.
        $this->make_safe_copy();
        unset($CFG->config_php_settings[lib::FLAG_KEY]);
        set_config(lib::FLAG_KEY, 1);
        $this->assertSame(['error:explicitconfigphp'], array_keys(lib::get_unsafe_reasons(true)));
    }

    /**
     * A production URL pinned in config.php wins over the stored one, and --force never skips it.
     */
    public function test_pinned_url_wins_and_is_not_forced(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->make_safe_copy();

        $CFG->config_php_settings[lib::PIN_KEY] = $CFG->wwwroot;
        $this->assertTrue(lib::is_original_wwwroot_pinned());
        $this->assertSame($CFG->wwwroot, lib::get_original_wwwroot());
        $this->assertSame(['error:ispinnedwwwroot'], array_keys(lib::get_unsafe_reasons(true)));

        // An invalid pin refuses too, even with --force: config.php is the owner's word.
        $CFG->config_php_settings[lib::PIN_KEY] = 'not a url';
        $this->assertSame(['error:pinnedwwwrootinvalid'], array_keys(lib::get_unsafe_reasons(true)));

        // Control: a pin naming another site passes while the database stores another site too.
        $CFG->config_php_settings[lib::PIN_KEY] = self::PROD_URL;
        set_config('original_wwwroot', base64_encode('https://prod2.example.com'));
        $this->assertSame([], lib::get_unsafe_reasons());
        $this->assertSame([], lib::get_unsafe_reasons(true));
    }

    /**
     * A pin naming another URL does not hide the production URL this database stores: a config.php copied
     * from a staging site to production must still refuse, with and without --force.
     */
    public function test_pin_does_not_hide_the_stored_production_url(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->make_safe_copy();
        $CFG->config_php_settings[lib::PIN_KEY] = self::PROD_URL;

        // The convenient fact: the pin names another site, and the facts of the pin alone say "safe".
        $this->assertTrue(lib::is_original_wwwroot_pinned());
        $this->assertFalse(lib::same_site($CFG->wwwroot, lib::get_original_wwwroot()));

        set_config('original_wwwroot', base64_encode($this->wwwroot_variant()));
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons()));
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons(true)));
        $this->assertTrue(lib::is_original_wwwroot());
        $this->assertTrue(lib::is_production_site());

        // Control: the same pin with another site stored passes.
        set_config('original_wwwroot', base64_encode('https://prod2.example.com'));
        $this->assertSame([], lib::get_unsafe_reasons(true));
        $this->assertFalse(lib::is_original_wwwroot());
    }

    /**
     * The Environment bar's production URL refuses the wash, even with --force.
     */
    public function test_envbar_production_refuses(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->make_safe_copy();

        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar($this->wwwroot_variant()));
        $this->assertSame(['error:isenvbarproduction'], array_keys(lib::get_unsafe_reasons(true)));

        // Control: the Environment bar naming another site passes.
        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar(self::PROD_URL));
        $this->assertSame([], lib::get_unsafe_reasons(true));
    }

    /**
     * Without local_envbar there is no Environment bar URL and no fatal error.
     */
    public function test_envbar_missing_is_not_production(): void {
        $this->assertNull(lib::get_envbar_prod_wwwroot());
        $this->assertFalse(lib::is_envbar_production());
    }

    /**
     * require_safe_to_wash() throws with the reasons; it passes on a safe copy.
     */
    public function test_require_safe_to_wash(): void {
        $this->resetAfterTest(true);
        $this->make_safe_copy();
        lib::require_safe_to_wash();

        unset_config('original_wwwroot');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error:unsafetowash', 'local_datacleaner'));
        lib::require_safe_to_wash();
    }

    /**
     * On production, the stored URL cannot be changed to another site, and the refusal writes nothing.
     */
    public function test_set_original_wwwroot_refused_on_production(): void {
        global $CFG, $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        set_config('original_wwwroot', base64_encode($CFG->wwwroot));
        $logs = $DB->count_records('config_log');

        $error = lib::set_original_wwwroot(self::PROD_URL);
        $this->assertSame(get_string('error:originalwwwrootfromproduction', 'local_datacleaner'), $error);
        $this->assertSame($CFG->wwwroot, lib::get_original_wwwroot());
        $this->assertSame($logs, $DB->count_records('config_log'));
    }

    /**
     * On the Environment bar's production site the stored URL can be armed (this site) but not moved away.
     */
    public function test_set_original_wwwroot_on_envbar_production(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->setAdminUser();
        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar($CFG->wwwroot));

        unset_config('original_wwwroot');
        $this->assertNotSame('', lib::set_original_wwwroot(self::PROD_URL));
        $this->assertNull(lib::get_original_wwwroot());

        $this->assertSame('', lib::set_original_wwwroot($CFG->wwwroot));
        $this->assertSame($CFG->wwwroot, lib::get_original_wwwroot());
    }

    /**
     * On a copy the stored URL changes, and the change is in the config log.
     */
    public function test_set_original_wwwroot_on_copy_logs(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        $newurl = 'https://prod2.example.com';

        $this->assertSame('', lib::set_original_wwwroot($newurl));
        $this->assertSame($newurl, lib::get_original_wwwroot());
        $log = $DB->get_records('config_log', ['name' => 'original_wwwroot'], 'id DESC', '*', 0, 1);
        $log = reset($log);
        $this->assertSame(base64_encode(self::PROD_URL), $log->oldvalue);
        $this->assertSame(base64_encode($newurl), $log->value);
    }

    /**
     * Nothing is written while config.php pins the URL, and an invalid URL is refused.
     */
    public function test_set_original_wwwroot_pinned_and_invalid(): void {
        global $CFG;
        $this->resetAfterTest(true);
        set_config('original_wwwroot', base64_encode(self::PROD_URL));

        $this->assertSame(
            get_string('error:originalwwwrootinvalid', 'local_datacleaner'),
            lib::set_original_wwwroot('javascript:alert(1)')
        );

        $CFG->config_php_settings[lib::PIN_KEY] = self::PROD_URL;
        $this->assertSame(
            get_string('error:originalwwwrootpinned', 'local_datacleaner'),
            lib::set_original_wwwroot('https://other.example.com')
        );
        $this->assertSame(self::PROD_URL, lib::get_stored_original_wwwroot());
    }

    /**
     * The admin setting saves through the same rule: refused on production, read-only when pinned.
     */
    public function test_admin_setting_door(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $setting = new admin_setting_configencodedtext('local_datacleaner/original_wwwroot', 'URL', '', '', PARAM_URL);

        // Production: refused, unchanged.
        set_config('original_wwwroot', base64_encode($CFG->wwwroot));
        $this->assertNotSame('', $setting->write_setting(self::PROD_URL));
        $this->assertSame($CFG->wwwroot, $setting->get_setting());

        // Control: on a copy, saved.
        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        $this->assertSame('', $setting->write_setting('https://prod2.example.com'));
        $this->assertSame('https://prod2.example.com', $setting->get_setting());

        // Pinned: read-only, shows the pin, writes nothing.
        $CFG->config_php_settings[lib::PIN_KEY] = self::PROD_URL;
        $this->assertTrue($setting->is_readonly());
        $this->assertSame(self::PROD_URL, $setting->get_setting());
        $this->assertSame('', $setting->write_setting('https://prod3.example.com'));
        $this->assertSame('https://prod2.example.com', lib::get_stored_original_wwwroot());
    }

    /**
     * Text of the Environment bar put in a setting description cannot make a link or any other Markdown, and the
     * page shows the text as typed.
     */
    public function test_markdown_safe(): void {
        global $CFG;
        require_once($CFG->libdir . '/classes/text.php');
        require_once($CFG->libdir . '/weblib.php');

        $texts = [
            '[click](javascript:alert(1))',
            '<script>alert(1)</script> & "quoted"',
            "O'Neil [x](javascript:alert(1))",
            'Tom & Jerry "x" <b>y</b> it\'s',
            "# heading\n- item\n* bold *x* __y__ \x60code\x60 ![i](http://x/y.png) \\ {#id .c} | a | ~~s~~",
        ];
        foreach ($texts as $text) {
            $html = markdown_to_html(lib::markdown_safe($text));
            $this->assertStringNotContainsString('<a', $html);
            $this->assertStringNotContainsString('<img', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<h1', $html);
            $this->assertStringNotContainsString('<li', $html);
            $this->assertStringNotContainsString('<em', $html);
            $this->assertStringNotContainsString('<strong', $html);
            $this->assertStringNotContainsString('<code', $html);
            $visible = html_entity_decode(strip_tags($html), ENT_QUOTES);
            $this->assertSame(trim(preg_replace('/\s*[\r\n]+\s*/', ' ', $text)), trim($visible));
        }
        // Control: the same text without the helper is a link.
        $this->assertStringContainsString('<a', markdown_to_html(s('[click](javascript:alert(1))')));
    }

    /**
     * The messages of the safety rule carry the site URL without its user and password.
     */
    public function test_unsafe_reasons_redact_the_site_url(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->make_safe_copy();
        $CFG->wwwroot = 'https://copyuser:copypass@copy.example.com';
        set_config('original_wwwroot', base64_encode('https://copy.example.com'));
        $messages = implode("\n", lib::get_unsafe_reasons());
        $this->assertStringContainsString('copy.example.com', $messages);
        $this->assertStringNotContainsString('copypass', $messages);
        $this->assertStringNotContainsString('copyuser', $messages);

        // The Environment bar's reason carries the same redaction.
        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar('https://copy.example.com'));
        $reasons = lib::get_unsafe_reasons();
        $this->assertArrayHasKey('error:isenvbarproduction', $reasons);
        $this->assertStringContainsString('copy.example.com', $reasons['error:isenvbarproduction']);
        $this->assertStringNotContainsString('copypass', $reasons['error:isenvbarproduction']);
    }

    /**
     * A list typed into a setting splits on any line ending, trimmed, without empty items.
     */
    public function test_split_list(): void {
        $this->assertSame(['a', 'b', 'c'], lib::split_list("a\r\nb\r\n\r\n c \r\n"));
        $this->assertSame(['a', 'b'], lib::split_list("a\rb"));
        $this->assertSame(['a,b'], lib::split_list('a,b'));
        $this->assertSame(['a', 'b', 'c'], lib::split_list("a, b\r\nc", true));
        $this->assertSame([], lib::split_list(null));
    }

    /**
     * A URL holding white space or a control character anywhere is not linked: a blank line in the path would split
     * the Markdown paragraph of a setting description inside its link. The same URL without it is linked (the
     * control), and the sites compare as before, so a witness of production typed with such a character still counts.
     */
    public function test_linkable_url_refuses_white_space_and_controls(): void {
        $this->assertTrue(lib::is_linkable_url('https://prod.example.com/ab'));
        $this->assertFalse(lib::is_linkable_url('javascript:alert(1)'));
        $this->assertFalse(lib::is_linkable_url(null));
        $characters = array_merge(array_map('chr', range(0, 0x20)), ["\x7f"]);
        foreach ($characters as $character) {
            $urls = [
                'https://prod.example.com/a' . $character . 'b',
                'https://prod.exam' . $character . 'ple.com/',
                $character . 'https://prod.example.com',
                'https://prod.example.com' . $character,
            ];
            foreach ($urls as $url) {
                $this->assertFalse(lib::is_linkable_url($url), bin2hex($url));
            }
        }
        $markdown = "https://prod.example.com/\n\n[x](javascript:alert(1))";
        $this->assertFalse(lib::is_linkable_url($markdown));
        $this->assertTrue(lib::same_site($markdown, self::PROD_URL));
        $this->assertTrue(lib::same_site(" https://prod.example.com\n", self::PROD_URL));
    }

    /**
     * Every witness of production counts with white space around it or inside its path: $CFG->wwwroot, the stored
     * URL, the pinned URL and the Environment bar's. Refusing such a URL would make the check that reads it pass.
     * The same witnesses naming another host pass (the control).
     */
    public function test_production_witness_with_white_space_still_refuses(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->make_safe_copy();
        $wwwroot = $CFG->wwwroot;

        set_config('original_wwwroot', base64_encode("{$wwwroot}\n"));
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons()));
        $this->assertTrue(lib::is_production_site());

        $CFG->config_php_settings[lib::PIN_KEY] = self::PROD_URL;
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons(true)));
        $CFG->config_php_settings[lib::PIN_KEY] = " {$wwwroot}/my moodle\n";
        $this->assertArrayHasKey('error:ispinnedwwwroot', lib::get_unsafe_reasons(true));
        unset($CFG->config_php_settings[lib::PIN_KEY]);

        set_config('original_wwwroot', base64_encode(self::PROD_URL));
        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar(" {$wwwroot}/my moodle\n"));
        $this->assertSame(['error:isenvbarproduction'], array_keys(lib::get_unsafe_reasons(true)));

        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar(self::PROD_URL));
        $CFG->wwwroot = "{$wwwroot} ";
        set_config('original_wwwroot', base64_encode("{$wwwroot}\n"));
        $this->assertSame(['error:isoriginalwwwroot'], array_keys(lib::get_unsafe_reasons()));

        // Control: the same witnesses naming another host pass.
        $CFG->wwwroot = $wwwroot;
        set_config('original_wwwroot', base64_encode(self::PROD_URL . "\n"));
        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar(" " . self::PROD_URL . "/my moodle\n"));
        $this->assertSame([], lib::get_unsafe_reasons());
        $this->assertFalse(lib::is_production_site());
    }

    /**
     * The stored production URL is reported when it names another site, without its credentials: not when it names this
     * site, not when config.php pins one, not when none is stored.
     */
    public function test_other_stored_wwwroot(): void {
        global $CFG;
        $this->resetAfterTest();
        unset_config('original_wwwroot');
        $this->assertNull(lib::get_other_stored_wwwroot());

        set_config('original_wwwroot', base64_encode('https://u:s3cr3t@old.example.com'));
        $this->assertSame('https://old.example.com', lib::get_other_stored_wwwroot());

        $CFG->config_php_settings[lib::PIN_KEY] = 'https://new.example.com';
        $this->assertNull(lib::get_other_stored_wwwroot());
        unset($CFG->config_php_settings[lib::PIN_KEY]);

        set_config('original_wwwroot', base64_encode($CFG->wwwroot));
        $this->assertNull(lib::get_other_stored_wwwroot());
    }
}
