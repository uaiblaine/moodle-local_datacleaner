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

use cleaner_replace_urls\clean;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for replace_urls
 *
 * @package    cleaner_replace_urls
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class replace_urls_test extends advanced_testcase {
    /** @var \stdClass Course whose fullname is the original site URL. */
    private $course;

    /**
     * Sets the original site URL and creates a course whose fullname holds it.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        // Original URL and the cleaner switches; each test sets newsiteurl itself.
        set_config('origsiteurl', 'local.origin', 'cleaner_replace_urls');
        set_config('enabled', 1, 'cleaner_replace_urls');
        set_config('cleantext', 1, 'cleaner_replace_urls');

        // Create a course to test.
        $coursearray = [
            'fullname' => get_config('cleaner_replace_urls', 'origsiteurl'),
        ];
        $this->course = $this->getDataGenerator()->create_course($coursearray);
    }

    /**
     * Teardown unit tests.
     */
    protected function tearDown(): void {
        $this->course = null;
        parent::tearDown();
    }

    /**
     * Tests that a text column holding the original URL gets the configured newsiteurl.
     */
    public function test_replace_url(): void {
        global $DB;

        $this->resetAfterTest(true);

        set_config('newsiteurl', 'new.origin', 'cleaner_replace_urls');

        $configcleaner = new clean(['dryrun' => false, 'verbose' => false]);
        $configcleaner::execute();

        $namesafter = $DB->get_record_sql('SELECT fullname FROM {course} WHERE id=:name', ['name' => $this->course->id]);

        $this->assertEquals(get_config('cleaner_replace_urls', 'newsiteurl'), $namesafter->fullname);
    }

    /**
     * Test that wysiwyg fields (columns paired with a *format column) are replaced with only 'cleanwysiwyg' on.
     */
    public function test_replace_wysiwyg(): void {
        global $DB;

        $this->resetAfterTest(true);

        // Use only wysiwyg mode (not cleantext) to isolate the wysiwyg code path.
        set_config('cleantext', 0, 'cleaner_replace_urls');
        set_config('cleanwysiwyg', 1, 'cleaner_replace_urls');
        set_config('newsiteurl', 'new.origin', 'cleaner_replace_urls');

        // Course_sections.summary / summaryformat is a classic wysiwyg pair.
        $section = $this->getDataGenerator()->create_course_section([
            'course'  => $this->course->id,
            'section' => 1,
        ]);
        $DB->set_field(
            'course_sections',
            'summary',
            'Visit http://local.origin/course/view.php?id=1',
            ['id' => $section->id]
        );

        $configcleaner = new clean(['dryrun' => false, 'verbose' => false]);
        $configcleaner::execute();

        $after = $DB->get_field('course_sections', 'summary', ['id' => $section->id]);
        $this->assertStringContainsString('new.origin', $after);
        $this->assertStringNotContainsString('local.origin', $after);
    }

    /**
     * Test that an empty newsiteurl falls back to $CFG->wwwroot.
     */
    public function test_replace_url_with_wwwroot(): void {
        global $DB, $CFG;

        $this->resetAfterTest(true);

        set_config('newsiteurl', '', 'cleaner_replace_urls');

        $configcleaner = new clean(['dryrun' => false, 'verbose' => false]);
        $configcleaner::execute();

        $namesafter = $DB->get_record_sql('SELECT fullname FROM {course} WHERE id=:name', ['name' => $this->course->id]);

        $this->assertEquals($CFG->wwwroot, $namesafter->fullname);
    }

    /**
     * Text columns are chosen by Moodle's portable meta type, whatever the native type name is
     * (MySQL and MariaDB report a TEXT column as longtext).
     */
    public function test_text_columns_by_meta_type(): void {
        $column = fn(string $type, string $metatype) => new \database_column_info((object) [
            'name' => 'x', 'type' => $type, 'meta_type' => $metatype, 'max_length' => -1,
        ]);
        $this->assertTrue(clean::is_text_column($column('longtext', 'X')));
        $this->assertTrue(clean::is_text_column($column('mediumtext', 'X')));
        $this->assertTrue(clean::is_text_column($column('varchar', 'C')));
        $this->assertFalse(clean::is_text_column($column('bigint', 'I')));
    }

    /**
     * Replacing in the config tables never rewrites the settings that hold the production URL, whatever
     * 'cleanconfig' says: they are what the wash reads to refuse itself on production.
     */
    public function test_cleanconfig_keeps_the_production_url_settings(): void {
        global $DB;

        set_config('cleanconfig', 1, 'cleaner_replace_urls');
        set_config('cleanwysiwyg', 0, 'cleaner_replace_urls');
        set_config('skiptables', '', 'cleaner_replace_urls');
        set_config('newsiteurl', 'new.origin', 'cleaner_replace_urls');

        $url = 'http://local.origin';
        set_config('prodwwwroot', $url, 'local_envbar');
        set_config('original_wwwroot', $url, 'local_datacleaner');
        set_config('original_wwwroot', $url);
        set_config('anothersetting', $url, 'local_datacleaner');

        $configcleaner = new clean(['dryrun' => false, 'verbose' => false]);
        $configcleaner::execute();

        // Control: another setting of the same table is replaced, so the config tables were in scope.
        $this->assertSame(
            'http://new.origin',
            $DB->get_field('config_plugins', 'value', ['plugin' => 'local_datacleaner', 'name' => 'anothersetting'])
        );
        $this->assertSame(
            $url,
            $DB->get_field('config_plugins', 'value', ['plugin' => 'local_envbar', 'name' => 'prodwwwroot'])
        );
        $this->assertSame(
            $url,
            $DB->get_field('config_plugins', 'value', ['plugin' => 'local_datacleaner', 'name' => 'original_wwwroot'])
        );
        $this->assertSame($url, $DB->get_field('config', 'value', ['name' => 'original_wwwroot']));
    }

    /**
     * The verbose output names the two URLs without their user and password, in a dry run as in a real run.
     */
    public function test_output_redacts_credentials(): void {
        set_config('origsiteurl', 'https://admin:s3cr3t@prod.example.com', 'cleaner_replace_urls');
        set_config('newsiteurl', 'https://copy:p4ssw0rd@copy.example.com', 'cleaner_replace_urls');

        new clean(['dryrun' => true, 'verbose' => true]);
        ob_start();
        clean::execute();
        $output = ob_get_clean();
        new clean(['dryrun' => false, 'verbose' => false]);

        $this->assertStringContainsString("'https://prod.example.com' => 'https://copy.example.com'", $output);
        $this->assertStringNotContainsString('s3cr3t', $output);
        $this->assertStringNotContainsString('p4ssw0rd', $output);
    }

    /**
     * The settings page prints the Environment bar's production URL escaped and without its credentials.
     */
    public function test_settings_escape_the_environment_bar_url(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        require_once($CFG->dirroot . '/local/datacleaner/tests/fixtures/fake_envbar.php');
        $this->setAdminUser();
        \core\di::set(
            \local_datacleaner\local\envbar::class,
            new \local_datacleaner\fake_envbar('https://u:s3cr3t@prod.example.com/"><img src=x onerror=alert(1)>')
        );

        $page = admin_get_root(true, true)->locate('cleaner_replace_urls');
        $heading = null;
        foreach ($page->settings as $setting) {
            if ($setting->name === 'envbar_heading') {
                $heading = (string) $setting->description;
            }
        }

        $this->assertNotNull($heading);
        $this->assertStringContainsString('<strong>https://prod.example.com/&quot;&gt;&lt;img', $heading);
        $this->assertStringNotContainsString('<img', $heading);
        $this->assertStringNotContainsString('s3cr3t', $heading);
    }

    /**
     * The production URL in the heading is neutral to Markdown, which core applies to it.
     */
    public function test_settings_heading_is_neutral_to_markdown(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        require_once($CFG->libdir . '/weblib.php');
        require_once($CFG->dirroot . '/local/datacleaner/tests/fixtures/fake_envbar.php');
        $this->setAdminUser();
        \core\di::set(
            \local_datacleaner\local\envbar::class,
            new \local_datacleaner\fake_envbar('https://prod.example.com/[click](javascript:alert(1))')
        );

        $page = admin_get_root(true, true)->locate('cleaner_replace_urls');
        $html = '';
        foreach ($page->settings as $setting) {
            if ($setting->name === 'envbar_heading') {
                $html = markdown_to_html((string) $setting->description);
            }
        }
        $this->assertStringContainsString('prod.example.com/', $html);
        $this->assertStringNotContainsString('<a', $html);
        $this->assertStringContainsString('click', strip_tags(html_entity_decode($html)));
    }

    /**
     * A copy whose address begins with production's gives the same text after every run: in a text column, a char column
     * and an HTML block, for an address of production and for one a first run already changed. With the config tables in
     * scope the cleaner's own two addresses stay, so the second run still looks for production's.
     */
    public function test_new_address_holding_the_old_one_is_replaced_once(): void {
        global $DB;
        $old = 'https://moodle.example.com';
        $new = 'https://moodle.example.com:8443';
        set_config('origsiteurl', $old, 'cleaner_replace_urls');
        set_config('newsiteurl', $new, 'cleaner_replace_urls');
        set_config('cleanconfig', 1, 'cleaner_replace_urls');
        set_config('cleanwysiwyg', 0, 'cleaner_replace_urls');
        set_config('skiptables', 'files', 'cleaner_replace_urls');
        set_config('anothersetting', "{$old}/x", 'local_datacleaner');
        $DB->update_record('course', (object) [
            'id' => $this->course->id, 'fullname' => "{$old}/a", 'summary' => "{$old}/a and {$new}/b",
        ]);
        $config = base64_encode(serialize((object) ['title' => 'x', 'text' => "{$old}/a", 'format' => FORMAT_HTML]));
        $block = $this->getDataGenerator()->create_block('html', ['configdata' => $config]);

        foreach (['first run', 'second run'] as $run) {
            $configcleaner = new clean(['dryrun' => false, 'verbose' => false]);
            $configcleaner::execute();

            $course = $DB->get_record('course', ['id' => $this->course->id], '*', MUST_EXIST);
            $this->assertSame("{$new}/a", $course->fullname, $run);
            $this->assertSame("{$new}/a and {$new}/b", $course->summary, $run);
            $data = unserialize_object(base64_decode($DB->get_field('block_instances', 'configdata', ['id' => $block->id])));
            $this->assertSame("{$new}/a", $data->text, $run);
            $setting = fn(string $plugin, string $name) => $DB->get_field(
                'config_plugins',
                'value',
                ['plugin' => $plugin, 'name' => $name]
            );
            $this->assertSame("{$new}/x", $setting('local_datacleaner', 'anothersetting'), $run);
            $this->assertSame($old, $setting('cleaner_replace_urls', 'origsiteurl'), $run);
            $this->assertSame($new, $setting('cleaner_replace_urls', 'newsiteurl'), $run);
        }
    }

    /**
     * The new address is turned back first only when it holds the old one; two equal addresses need no such step.
     */
    public function test_replacements(): void {
        $this->assertSame([['https://a', 'https://b']], clean::get_replacements('https://a', 'https://b'));
        $this->assertSame([['https://a.b', 'https://a']], clean::get_replacements('https://a.b', 'https://a'));
        $this->assertSame([['https://a', 'https://a']], clean::get_replacements('https://a', 'https://a'));
        $this->assertSame(
            [['https://a.test', 'https://a'], ['https://a', 'https://a.test']],
            clean::get_replacements('https://a', 'https://a.test')
        );
    }
}
