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

use advanced_testcase;
use cleaner_datacleanerprobe\clean as probe;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The wash door: run_wash() applies the safety rule itself, holds the wash lock, and a dry run writes nothing.
 *
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class wash_door_test extends advanced_testcase {
    /** @var string A production URL that is not this site's. */
    const PROD_URL = 'https://prod.example.com';

    /**
     * Load the fixtures and reset the shared state.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest(true);
        require_once(__DIR__ . '/../fixtures/probe_cleaner.php');
        require_once(__DIR__ . '/../fixtures/fake_envbar.php');
        require_once(__DIR__ . '/../fixtures/refusing_lock_factory.php');
        require_once(__DIR__ . '/../fixtures/recording_lock_factory.php');
        require_once($CFG->dirroot . '/local/datacleaner/cli/lib.php');

        probe::$runs = 0;
        probe::$throw = false;
        recording_lock_factory::$held = 0;
        recording_lock_factory::$granted = 0;
        clean::set_refused(false);
        clean::set_options(['dryrun' => false, 'verbose' => false]);
        if (file_exists("{$CFG->dataroot}/datacleaner/clean.log")) {
            unlink("{$CFG->dataroot}/datacleaner/clean.log");
        }
    }

    /**
     * Restore the shared options for the tests that follow.
     */
    protected function tearDown(): void {
        clean::set_refused(false);
        probe::$throw = false;
        clean::set_options(['dryrun' => false, 'verbose' => false, 'force' => false, 'reset' => false]);
        parent::tearDown();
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
     * The probe cleaner as run_wash() takes it.
     *
     * @param int $sortorder The probe's sort order.
     * @return array
     */
    private function plugins(int $sortorder = 10): array {
        return [(object) ['name' => 'datacleanerprobe', 'sortorder' => $sortorder]];
    }

    /**
     * Run the wash and return what it printed.
     *
     * @param array $options Wash options.
     * @param int $sortorder The probe's sort order.
     * @return string
     */
    private function wash(array $options, int $sortorder = 10): string {
        ob_start();
        try {
            clean::run_wash($this->plugins($sortorder), $options);
        } finally {
            $output = ob_get_clean();
            // A real run logs its context through debugging(), which the tests do not assert.
            $this->resetDebugging();
        }
        return $output;
    }

    /**
     * Assert that run_wash() refuses with error:unsafetowash and that no cleaner ran.
     *
     * @param array $options Wash options.
     */
    private function assert_refused(array $options): void {
        try {
            $this->wash($options);
            $this->fail('The wash was not refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:unsafetowash', $e->errorcode);
        }
        $this->assertSame(0, probe::$runs);
    }

    /**
     * A safe copy is washed (the control of every refusal below).
     */
    public function test_safe_copy_runs(): void {
        $this->make_safe_copy();
        $this->wash([]);
        $this->assertSame(1, probe::$runs);
    }

    /**
     * Without the config.php flag run_wash() refuses by itself, even with --force.
     */
    public function test_refuses_without_flag(): void {
        global $CFG;
        $this->make_safe_copy();
        unset($CFG->config_php_settings[lib::FLAG_KEY]);
        $this->assert_refused([]);
        $this->assert_refused(['force' => true]);
    }

    /**
     * On the stored production URL run_wash() refuses; --force skips that check only.
     */
    public function test_force_skips_only_the_stored_url(): void {
        global $CFG;
        $this->make_safe_copy();
        set_config('original_wwwroot', base64_encode($CFG->wwwroot));
        $this->assert_refused([]);

        $this->wash(['force' => true]);
        $this->assertSame(1, probe::$runs);
    }

    /**
     * A production URL pinned in config.php and the Environment bar's refuse even with --force.
     */
    public function test_force_does_not_skip_pin_or_envbar(): void {
        global $CFG;
        $this->make_safe_copy();

        $CFG->config_php_settings[lib::PIN_KEY] = $CFG->wwwroot;
        $this->assert_refused(['force' => true]);
        unset($CFG->config_php_settings[lib::PIN_KEY]);

        \core\di::set(\local_datacleaner\local\envbar::class, new fake_envbar($CFG->wwwroot));
        $this->assert_refused(['force' => true]);
    }

    /**
     * A wash another process holds makes run_wash() refuse before any cleaner runs.
     */
    public function test_refuses_while_another_wash_holds_the_lock(): void {
        global $CFG;
        $this->make_safe_copy();
        $CFG->lock_factory = '\\local_datacleaner\\refusing_lock_factory';

        try {
            $this->wash([]);
            $this->fail('The wash did not wait for the lock.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:washrunning', $e->errorcode);
        }
        $this->assertSame(0, probe::$runs);
    }

    /**
     * A safe run refused because another wash holds the lock writes nothing: no lastwash, no clean.log line and
     * no config log row, so the running wash's log and lastwash stay its own. The same run with the lock free
     * writes all three (the control).
     */
    public function test_lock_refused_run_writes_nothing(): void {
        global $CFG, $DB;
        $this->make_safe_copy();
        unset_config('lastwash', 'local_datacleaner');
        $logs = $DB->count_records('config_log');
        $CFG->lock_factory = '\\local_datacleaner\\refusing_lock_factory';

        try {
            $this->wash(['force' => true, 'filter' => 'datacleanerprobe']);
            $this->fail('The wash did not wait for the lock.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:washrunning', $e->errorcode);
        }
        $this->resetDebugging();
        $this->assertFalse(get_config('local_datacleaner', 'lastwash'));
        $this->assertFileDoesNotExist("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertSame($logs, $DB->count_records('config_log'));

        // Control: the lock is free, and the same run writes the context, the --force notice and the filter.
        $CFG->lock_factory = '\\local_datacleaner\\recording_lock_factory';
        $this->wash(['force' => true, 'filter' => 'datacleanerprobe']);
        $this->resetDebugging();
        $this->assertSame(1, probe::$runs);
        $this->assertNotFalse(get_config('local_datacleaner', 'lastwash'));
        $log = file_get_contents("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertStringContainsString('--force', $log);
        $this->assertStringContainsString('Filtering to ONLY run: datacleanerprobe', $log);
        $this->assertGreaterThan($logs, $DB->count_records('config_log'));
    }

    /**
     * clean.log is created with the site's file permissions, not the process umask, and never with a world bit.
     */
    public function test_log_file_takes_the_file_permissions(): void {
        global $CFG;
        $this->make_safe_copy();
        $old = umask(0);
        try {
            $CFG->filepermissions = 0666;
            clean::log("A message.\n");
        } finally {
            umask($old);
        }
        $this->resetDebugging();
        clearstatcache();
        $this->assertSame(0660, fileperms("{$CFG->dataroot}/datacleaner/clean.log") & 0777);
    }

    /**
     * A clean.log that existed before, with a mode wider than the site's file permissions allow, is brought
     * down on the next write; a narrower one is left alone (the control).
     */
    public function test_existing_log_file_is_corrected(): void {
        global $CFG;
        $this->make_safe_copy();
        $CFG->filepermissions = 0666;
        $file = "{$CFG->dataroot}/datacleaner/clean.log";
        make_writable_directory(dirname($file));

        file_put_contents($file, "older line\n");
        chmod($file, 0644);
        clean::log("A message.\n");
        $this->resetDebugging();
        clearstatcache();
        $this->assertSame(0660, fileperms($file) & 0777);
        $this->assertStringContainsString('older line', file_get_contents($file));

        // Control: a log that is narrower than the wanted mode keeps its mode.
        chmod($file, 0600);
        clean::log("Another message.\n");
        $this->resetDebugging();
        clearstatcache();
        $this->assertSame(0600, fileperms($file) & 0777);
    }

    /**
     * A dry run on an unsafe site lists the cleaners without running any, and writes nothing.
     */
    public function test_dry_run_on_unsafe_site_lists_only(): void {
        global $CFG, $DB;
        $logs = $DB->count_records('config_log');

        $output = $this->wash(['dryrun' => true]);

        $this->assertSame(0, probe::$runs);
        $this->assertStringContainsString('datacleanerprobe', $output);
        $this->assertFileDoesNotExist("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertSame($logs, $DB->count_records('config_log'));
    }

    /**
     * A dry run writes no lastwash, no log file, no config log row and does not enable the post-wash task.
     */
    public function test_dry_run_writes_nothing(): void {
        global $CFG, $DB;
        $this->make_safe_copy();
        set_config('enable_postwash', 1, 'local_datacleaner');
        unset_config('lastwash', 'local_datacleaner');
        $logs = $DB->count_records('config_log');

        clean::set_options(['dryrun' => true]);
        clean::debug_info();
        clean::log("A message.\n");
        $this->wash(['dryrun' => true, 'run-post-wash' => true], 300);
        $this->resetDebugging();

        $this->assertSame(1, probe::$runs);
        $this->assertFalse(get_config('local_datacleaner', 'lastwash'));
        $this->assertFileDoesNotExist("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertSame($logs, $DB->count_records('config_log'));
        $task = \core\task\manager::get_scheduled_task('local_datacleaner\task\postwash');
        $this->assertEquals(1, $task->get_disabled());
    }

    /**
     * Control of the dry run: a real run writes lastwash with the production URL, the log and the config log,
     * and enables the post-wash task.
     */
    public function test_real_run_writes(): void {
        global $CFG, $DB;
        $this->make_safe_copy();
        set_config('enable_postwash', 1, 'local_datacleaner');
        $logs = $DB->count_records('config_log');

        // The wash logs the context and stores lastwash by itself, under the lock.
        $this->wash(['run-post-wash' => true], 300);
        $this->resetDebugging();

        $this->assertSame(1, probe::$runs);
        $this->assertStringContainsString('Production URL: ' . self::PROD_URL, get_config('local_datacleaner', 'lastwash'));
        $this->assertFileExists("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertGreaterThan($logs, $DB->count_records('config_log'));
        $task = \core\task\manager::get_scheduled_task('local_datacleaner\task\postwash');
        $this->assertEquals(0, $task->get_disabled());
    }

    /**
     * A task of no steps prints its progress without dividing by zero, and the duration prints as an integer.
     */
    public function test_progress_output(): void {
        clean::set_options(['verbose' => true]);
        ob_start();
        probe::run_task(0);
        probe::run_task(1);
        $output = ob_get_clean();
        $this->assertStringContainsString('Execution took 00:00:0', $output);
    }

    /**
     * SQL splits on the semicolons outside literals, and every literal becomes a parameter.
     */
    public function test_split_sql(): void {
        $this->assertSame(
            [
                ["UPDATE {config} SET value = ? WHERE name = ?", ['a;b', 'x']],
                ["DELETE FROM {config} WHERE name = ?", ["it's"]],
                ["SELECT ?", ['']],
            ],
            clean::split_sql("UPDATE {config} SET value = 'a;b' WHERE name = 'x';\r\n" .
                "DELETE FROM {config} WHERE name = 'it''s';;SELECT ''")
        );
    }

    /**
     * The wash lock is released when a cleaner throws, so the next wash is not locked out for a week.
     */
    public function test_lock_is_released_when_a_cleaner_throws(): void {
        global $CFG;
        $this->make_safe_copy();
        $CFG->lock_factory = '\\local_datacleaner\\recording_lock_factory';

        // Control: a wash that ends well takes the lock and gives it back.
        $this->wash([]);
        $this->assertSame(1, recording_lock_factory::$granted);
        $this->assertSame(0, recording_lock_factory::$held);

        probe::$throw = true;
        try {
            $this->wash([]);
            $this->fail('The cleaner did not throw.');
        } catch (\RuntimeException $e) {
            $this->assertSame('The probe fails on purpose.', $e->getMessage());
        }
        $this->assertSame(2, recording_lock_factory::$granted);
        $this->assertSame(0, recording_lock_factory::$held);
    }

    /**
     * A run the safety rule refuses prints its reasons and writes nothing: no clean.log line, no config log
     * row, no lastwash. A safe run writes them (the control).
     */
    public function test_refused_run_writes_nothing(): void {
        global $CFG, $DB;
        $logs = $DB->count_records('config_log');
        unset_config('lastwash', 'local_datacleaner');
        unset_config('original_wwwroot');

        // Unsafe: no stored URL and no config.php flag. run_wash() marks the run refused by itself.
        ob_start();
        try {
            clean::run_wash($this->plugins(), ['dryrun' => false]);
            $this->fail('The wash was not refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:unsafetowash', $e->errorcode);
        }
        $this->assertTrue(clean::is_refused());

        // The CLI's safety_checks() marks it too, before its first line is printed.
        clean::set_refused(false);
        $unsafe = safety_checks(true);
        $this->assertTrue(clean::is_refused());
        clean::debug_info();
        clean::log("A message.\n");
        $output = ob_get_clean();
        $this->resetDebugging();

        $this->assertTrue($unsafe);
        $this->assertStringContainsString(get_string('error:nooriginalwwwroot', 'local_datacleaner'), $output);
        $this->assertSame(0, probe::$runs);
        $this->assertFalse(get_config('local_datacleaner', 'lastwash'));
        $this->assertFileDoesNotExist("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertSame($logs, $DB->count_records('config_log'));

        // Control: the same calls on a safe copy write all three.
        $this->make_safe_copy();
        ob_start();
        $unsafe = safety_checks(true);
        clean::debug_info();
        ob_end_clean();
        $this->resetDebugging();
        $this->assertFalse($unsafe);
        $this->assertFalse(clean::is_refused());
        $this->assertNotFalse(get_config('local_datacleaner', 'lastwash'));
        $this->assertFileExists("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertGreaterThan($logs, $DB->count_records('config_log'));
    }

    /**
     * The context a wash logs, and stores in lastwash, never holds the user or password of a URL.
     */
    public function test_debug_info_prints_no_credentials(): void {
        global $CFG;
        $this->make_safe_copy();
        set_config('original_wwwroot', base64_encode('https://admin:s3cr3tpw@prod.example.com/moodle'));

        clean::debug_info();
        $this->resetDebugging();

        $lastwash = get_config('local_datacleaner', 'lastwash');
        $log = file_get_contents("{$CFG->dataroot}/datacleaner/clean.log");
        $this->assertStringContainsString('Production URL: https://prod.example.com/moodle', $lastwash);
        foreach ([$lastwash, $log] as $text) {
            $this->assertStringNotContainsString('s3cr3tpw', $text);
            $this->assertStringNotContainsString('://admin', $text);
        }
    }

    /**
     * A real wash ends with every cache purged, also when a cleaner throws, since cleaners and custom SQL change rows core
     * has cached; a dry run purges nothing.
     */
    public function test_a_real_wash_ends_with_the_caches_purged(): void {
        $this->make_safe_copy();
        $cache = \cache::make('local_datacleaner', 'schema');
        $cache->set('schema', 'cached before the wash');
        $this->wash(['dryrun' => true]);
        $this->assertSame('cached before the wash', $cache->get('schema'));

        $this->wash([]);
        $this->assertFalse($cache->get('schema'));

        $cache->set('schema', 'cached before the wash');
        probe::$throw = true;
        try {
            $this->wash([]);
            $this->fail('The probe did not throw.');
        } catch (\RuntimeException $e) {
            $this->assertFalse($cache->get('schema'));
        }
    }
}
