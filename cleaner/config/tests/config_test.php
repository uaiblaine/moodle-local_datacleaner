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

use cleaner_config\clean;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for cleaner_config
 *
 * @package    cleaner_config
 * @copyright  2016 Marcus Boon <marcus@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(clean::class)]
final class config_test extends advanced_testcase {
    /** @var string[] Names of the core settings the cleaner is configured to delete. */
    private $names;

    /** @var string[] Values of the core settings the cleaner is configured to delete. */
    private $values;

    /**
     * Configure the cleaner with three names and two values, and create a core setting matching each.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);

        $this->names = ['unittestname1', 'unittestname2', 'unittestname3'];
        $confignames = implode("\n", $this->names);

        $this->values = ['unittestvalsA', 'unittestvalsB'];
        $configvalues = implode("\n", $this->values);

        // Set config for the config cleaner.
        set_config('names', $confignames, 'cleaner_config');
        set_config('vals', $configvalues, 'cleaner_config');

        // Set some dummy config so that we can clean it up later.
        foreach ($this->names as $name) {
            set_config($name, $name . 'value');
        }

        foreach ($this->values as $value) {
            set_config($value . 'name', $value);
        }
    }

    /**
     * Teardown unit tests.
     */
    protected function tearDown(): void {
        $this->names = null;
        $this->values = null;
        parent::tearDown();
    }

    /**
     * Test get_where(): one LIKE condition per configured name and value, names first.
     */
    public function test_cleaner_config_getwhere(): void {

        $this->resetAfterTest(true);

        $configcleaner = new clean();
        [$where, $params] = $configcleaner->get_where();
        $this->assertMatchesRegularExpression("/name LIKE ?/", $where);
        $this->assertMatchesRegularExpression("/value LIKE ?/", $where);
        $this->assertEquals('unittestname1', $params[0]);
        $this->assertEquals('unittestname2', $params[1]);
        $this->assertEquals('unittestname3', $params[2]);
        $this->assertEquals('unittestvalsA', $params[3]);
        $this->assertEquals('unittestvalsB', $params[4]);
    }

    /**
     * Test that execute() deletes the core settings matching the configured names and values.
     */
    public function test_cleaner_config_execute(): void {
        global $DB;

        $this->resetAfterTest(true);

        $namesbefore = $DB->count_records_select('config', "name LIKE '%unittestname%'");
        $valsbefore = $DB->count_records_select('config', "value LIKE '%unittestvals%'");
        $this->assertEquals(3, $namesbefore);
        $this->assertEquals(2, $valsbefore);

        $configcleaner = new clean();
        $configcleaner::execute();

        $namesafter = $DB->count_records_select('config', "name LIKE '%unittestname%'");
        $valsafter = $DB->count_records_select('config', "value LIKE '%unittestvals%'");
        $this->assertEquals(0, $namesafter);
        $this->assertEquals(0, $valsafter);
    }

    /**
     * The settings preview escapes names and values and masks secret ones, by name or by shape.
     */
    public function test_settings_preview_escapes_and_masks(): void {
        $this->resetAfterTest(true);

        set_config('names', "unittest%\r\npasswordsaltmain", 'cleaner_config');
        set_config('vals', '', 'cleaner_config');
        set_config('unittest<script>alert(1)</script>', '<b>bold</b>');
        set_config('passwordsaltmain', 'saltvaluenotshown');
        set_config('unittestkey', 'Abcdef0123456789Abcdef0123456789', 'cleaner_config');

        $setting = new \cleaner_config\admin_setting_preview('cleaner_config/preview', 'Preview', '');
        $html = $setting->output_html(null);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('unittest&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('saltvaluenotshown', $html);
        $this->assertStringNotContainsString('Abcdef0123456789Abcdef0123456789', $html);
        $this->assertStringContainsString(\local_datacleaner\local\secrets::MASK, $html);
        // Control: a plain value is shown.
        $this->assertStringContainsString('unittestname1value', $html);
    }

    /**
     * Render the settings preview.
     *
     * @return string HTML
     */
    private function render_preview(): string {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->setAdminUser();
        \local_datacleaner\local\secrets::reset_caches();
        $setting = new \cleaner_config\admin_setting_preview('cleaner_config/preview', 'Preview', '');
        return $setting->output_html(null);
    }

    /**
     * The name and value patterns are read apart, and get_where() joins them as before: the wash deletes the
     * same rows whatever the preview shows.
     */
    public function test_name_and_value_where(): void {
        [$namewhere, $nameparams] = clean::get_name_where();
        [$valuewhere, $valueparams] = clean::get_value_where();
        $this->assertStringNotContainsString('value', $namewhere);
        $this->assertStringNotContainsString('name', $valuewhere);
        $this->assertSame($this->names, $nameparams);
        $this->assertSame($this->values, $valueparams);
        $this->assertSame(["$namewhere OR $valuewhere", array_merge($nameparams, $valueparams)], clean::get_where());

        set_config('names', '', 'cleaner_config');
        $this->assertSame([$valuewhere, $valueparams], clean::get_where());
        set_config('vals', '', 'cleaner_config');
        $this->assertSame(['', []], clean::get_where());
    }

    /**
     * A row matched only by a value pattern is left out of the preview when its value is secret, by name,
     * by shape or as core's encrypted value; matched by a name pattern it is listed, masked.
     */
    public function test_preview_hides_rows_matched_only_by_a_secret_value(): void {
        set_config('names', '', 'cleaner_config');
        set_config('vals', "unittestv%\nsodium:unittest%", 'cleaner_config');
        set_config('unittestplainrow', 'unittestvisible');
        set_config('unittestshaperow', 'unittestvAb12Cd34Ef56Gh78Ij90');
        set_config('unittestbind_pw', 'unittestvshort');
        set_config('unittestencrow', 'sodium:unittestzz', 'unittest_plugin');

        $html = $this->render_preview();
        // Control: a plain value matched by the value pattern is listed.
        $this->assertStringContainsString('unittestplainrow', $html);
        $this->assertStringContainsString('unittestvisible', $html);
        foreach (['unittestshaperow', 'unittestbind_pw', 'unittestencrow'] as $name) {
            $this->assertStringNotContainsString($name, $html);
        }
        $this->assertStringNotContainsString(\local_datacleaner\local\secrets::MASK, $html);

        // Matched by name, the same rows are listed with their values masked.
        set_config('names', "unittestshaperow\nunittestbind_pw\nunittestencrow", 'cleaner_config');
        $html = $this->render_preview();
        foreach (['unittestshaperow', 'unittestbind_pw', 'unittestencrow'] as $name) {
            $this->assertStringContainsString($name, $html);
        }
        $this->assertStringNotContainsString('Ab12Cd34Ef56Gh78Ij90', $html);
        $this->assertStringNotContainsString('unittestvshort', $html);
        $this->assertStringNotContainsString('sodium:unittestzz', $html);
    }

    /**
     * The preview masks a setting the admin presets list declares secret, though neither its name nor its value
     * looks like one.
     */
    public function test_preview_masks_sensible_settings(): void {
        set_config('names', 'unittestsens', 'cleaner_config');
        set_config('vals', '', 'cleaner_config');
        set_config('unittestsens', 'plainvalue');

        set_config('sensiblesettings', 'unittestsens@@none', 'adminpresets');
        $this->assertStringNotContainsString('plainvalue', $this->render_preview());

        // Control: left out of the list, the value is shown.
        set_config('sensiblesettings', 'unittestother@@none', 'adminpresets');
        $this->assertStringContainsString('plainvalue', $this->render_preview());
    }

    /**
     * Each table lists at most LIMIT rows and then says more match, without a number.
     */
    public function test_preview_caps_each_table(): void {
        $limit = \cleaner_config\admin_setting_preview::LIMIT;
        set_config('names', 'unittestcap%', 'cleaner_config');
        set_config('vals', '', 'cleaner_config');
        for ($i = 1; $i <= $limit; $i++) {
            set_config(sprintf('unittestcap%04d', $i), 'v');
        }

        // Control: exactly the limit is listed in full, with no note.
        $html = $this->render_preview();
        $this->assertSame($limit, substr_count($html, '<td>unittestcap'));
        $this->assertStringNotContainsString(get_string('previewmore', 'cleaner_config'), $html);

        set_config(sprintf('unittestcap%04d', $limit + 1), 'v');
        $html = $this->render_preview();
        $this->assertSame($limit, substr_count($html, '<td>unittestcap'));
        $this->assertStringContainsString(get_string('previewmore', 'cleaner_config'), $html);
    }

    /**
     * Run the cleaner and return its console output.
     *
     * @param bool $dryrun Whether to run in dry run mode.
     * @return string
     */
    private function run_cleaner(bool $dryrun = false): string {
        new clean(['dryrun' => $dryrun, 'verbose' => false]);
        ob_start();
        try {
            clean::execute();
        } finally {
            $output = ob_get_clean();
            new clean(['dryrun' => false]);
        }
        return $output;
    }

    /**
     * A deleted setting is gone for core as well, whose answers come from a shared cache filled before the wash: a plugin's
     * and a core one, in $CFG too. A setting beside each stays, and a dry run leaves everything.
     */
    public function test_deleted_settings_leave_the_configuration_cache(): void {
        global $CFG;
        set_config('names', "%apikey%", 'cleaner_config');
        set_config('vals', '', 'cleaner_config');
        set_config('x_apikey', 'production', 'mod_y');
        set_config('other', 'stays', 'mod_y');
        set_config('unittestapikey', 'production');
        $this->assertSame('production', get_config('mod_y', 'x_apikey'));
        $this->assertSame('production', get_config('core', 'unittestapikey'));

        $this->run_cleaner(true);
        $this->assertSame('production', get_config('mod_y', 'x_apikey'));
        $this->assertSame('production', $CFG->unittestapikey);

        $this->run_cleaner();

        $this->assertFalse(get_config('mod_y', 'x_apikey'));
        $this->assertSame('stays', get_config('mod_y', 'other'));
        $this->assertFalse(get_config('core', 'unittestapikey'));
        $this->assertFalse(isset($CFG->unittestapikey));
        $this->assertSame('unittestname1value', get_config('core', 'unittestname1'));
    }

    /**
     * A setting config.php forces keeps its value in $CFG: only the row of the database went.
     */
    public function test_forced_setting_stays_in_cfg(): void {
        global $CFG, $DB;
        $CFG->config_php_settings['unittestname1'] = 'forced';
        $CFG->unittestname1 = 'forced';

        $this->run_cleaner();

        $this->assertFalse($DB->record_exists('config', ['name' => 'unittestname1']));
        $this->assertSame('forced', $CFG->unittestname1);
        $this->assertFalse(isset($CFG->unittestname2));
    }

    /**
     * The site identifier, the first of the default names, is not read back from the bootstrap files: a purge does not
     * write production's again, and core makes a new one.
     */
    public function test_site_identifier_is_not_brought_back(): void {
        global $CFG;
        // Core builds a new identifier with the host's name, and a test run on the command line has none.
        $_SERVER['HTTP_HOST'] = 'copy.example.com';
        set_config('names', 'siteidentifier', 'cleaner_config');
        set_config('siteidentifier', 'production.example.com');
        initialise_local_config_cache();
        $files = ["{$CFG->cachedir}/bootstrap.php", "{$CFG->localcachedir}/bootstrap.php"];
        foreach ($files as $file) {
            file_put_contents($file, "<?php\n// The identifier is production.example.com.\n");
        }

        $this->run_cleaner();

        foreach ($files as $file) {
            $this->assertFileDoesNotExist($file);
        }
        purge_all_caches();
        foreach ($files as $file) {
            $this->assertStringNotContainsString('production.example.com', @file_get_contents($file) ?: '');
        }
        $this->assertStringNotContainsString('production.example.com', get_site_identifier());
    }

    /**
     * What production typed is not left in the config changes log, the standard log's copy of it or a saved admin preset:
     * the settings the patterns name, by name or by an old value, and every secret. An ordinary change, the plugin's own
     * trace and an unrelated event stay; a dry run counts.
     */
    public function test_history_of_deleted_and_secret_settings_goes(): void {
        global $DB;
        $this->setAdminUser();
        $DB->delete_records('config_log');
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $gone = [
            ['unittestname2', null, 'Hunter2', null],
            ['somesetting', 'unittestvalsA', 'x', 'mod_y'],
            ['recaptchaprivatekey', 'Hunter2-old', 'Hunter2-new', null],
            ['plainname', 'https://u:Hunter2@db.example.com', 'x', 'mod_y'],
        ];
        $stays = [
            ['enablebadges', '0', '1', null],
            ['unittestname3', null, 'trace of the wash', 'local_datacleaner'],
        ];
        foreach (array_merge($gone, $stays) as $change) {
            add_to_config_log(...$change);
        }
        \core\event\course_viewed::create(['context' => \context_course::instance(SITEID)])->trigger();
        // Core's own presets are there from the install.
        $DB->delete_records('adminpresets_it_a');
        $DB->delete_records('adminpresets_it');
        $presetid = $DB->insert_record('adminpresets', (object) [
            'userid' => 2, 'name' => 'x', 'site' => 'x', 'moodleversion' => 'x', 'moodlerelease' => 'x', 'timecreated' => 1,
        ]);
        foreach ([['none', 'recaptchaprivatekey', 'Hunter2'], ['none', 'enablebadges', '1']] as [$plugin, $name, $value]) {
            $itemid = $DB->insert_record('adminpresets_it', (object) [
                'adminpresetid' => $presetid, 'plugin' => $plugin, 'name' => $name, 'value' => $value,
            ]);
            $DB->insert_record('adminpresets_it_a', (object) ['itemid' => $itemid, 'name' => "{$name}_adv", 'value' => '1']);
        }
        $created = ['eventname' => '\core\event\config_log_created'];
        $this->assertSame(6, $DB->count_records('logstore_standard_log', $created));

        $output = $this->run_cleaner(true);
        $this->assertStringContainsString('Would delete 4 records from the config_log table.', $output);
        $this->assertStringContainsString('Would delete 1 records from the adminpresets_it table.', $output);
        $this->assertSame(6, $DB->count_records('config_log'));

        $this->run_cleaner();

        $this->assertEqualsCanonicalizing(array_column($stays, 0), $DB->get_fieldset_select('config_log', 'name', ''));
        $this->assertSame(['enablebadges'], $DB->get_fieldset_select('adminpresets_it', 'name', ''));
        $this->assertSame(['enablebadges_adv'], $DB->get_fieldset_select('adminpresets_it_a', 'name', ''));
        $this->assertSame(2, $DB->count_records('logstore_standard_log', $created));
        $this->assertTrue($DB->record_exists('logstore_standard_log', ['eventname' => '\core\event\course_viewed']));
        $this->assertSame([], array_filter(
            $DB->get_fieldset_select('logstore_standard_log', 'other', ''),
            fn($other) => str_contains((string) $other, 'Hunter2')
        ));
    }

    /**
     * With no pattern at all the secrets of the history go all the same; the settings stay.
     */
    public function test_history_is_cleaned_without_patterns(): void {
        global $DB;
        set_config('names', '', 'cleaner_config');
        set_config('vals', '', 'cleaner_config');
        // The install logged every setting with its empty default, which holds nothing to remove.
        $DB->delete_records('config_log');
        add_to_config_log('recaptchaprivatekey', null, 'Hunter2', null);

        $this->run_cleaner();

        $this->assertFalse($DB->record_exists('config_log', ['name' => 'recaptchaprivatekey']));
        $this->assertSame('unittestname1value', get_config('core', 'unittestname1'));
    }
}
