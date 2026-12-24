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

/**
 * Admin page listing the cleaner subplugins, to enable, disable, configure or uninstall each one.
 *
 * A page view writes nothing. When no valid production URL is saved, the page says so and offers a button
 * that records this site's URL, a POST with the session key.
 *
 * @package    local_datacleaner
 * @copyright  2015 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once($CFG->libdir . '/tablelib.php');

admin_externalpage_setup('local_datacleaner');

$recordproduction = optional_param('recordproduction', 0, PARAM_BOOL);
$hide     = optional_param('hide', '', PARAM_ALPHAEXT);
$show     = optional_param('show', '', PARAM_ALPHAEXT);

// Every action on this page is a POST from one of its buttons, with the session key. A GET is refused even
// with a valid sesskey, which a link, a log or a referrer can leak.
if ($recordproduction || $hide !== '' || $show !== '') {
    if (!data_submitted()) {
        throw new \moodle_exception('invalidrequest', 'error');
    }
    require_sesskey();
}

// Record this site's URL as the production URL (from the button below). Saving this site's own URL only
// arms the safeguard, see lib::set_original_wwwroot().
if ($recordproduction) {
    $error = \local_datacleaner\lib::set_original_wwwroot($CFG->wwwroot);
    redirect(
        new moodle_url('/local/datacleaner/index.php'),
        $error === '' ? get_string('productionrecorded', 'local_datacleaner') : $error,
        null,
        $error === '' ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_ERROR
    );
}

$strmanage = get_string('info');
$strenable = get_string('enable', 'local_datacleaner');
$strdisable = get_string('disable', 'local_datacleaner');
$strsettings = get_string('settings');

// Enable or disable one cleaner from the buttons in the table below (checked above).
if ($hide !== '' || $show !== '') {
    $plugins = core_plugin_manager::instance()->get_plugins_of_type('cleaner');
    $pluginname = empty($hide) ? $show : $hide;
    $state = empty($hide);

    if (!isset($plugins[$pluginname])) {
        throw new \moodle_exception('plugindoesnotexist', 'error');
    }
    // Recorded in the config changes report, as core's own plugin toggles are: enabling a cleaner changes what
    // the next wash deletes.
    $oldstate = get_config('cleaner_' . $pluginname, 'enabled');
    set_config('enabled', $state, 'cleaner_' . $pluginname);
    add_to_config_log('enabled', $oldstate === false ? null : $oldstate, (int) $state, 'cleaner_' . $pluginname);
    redirect(new moodle_url('/local/datacleaner/index.php'));
}

echo $OUTPUT->header();
echo $OUTPUT->heading($strmanage);

// No valid production URL is saved or pinned: say so, and let an administrator of the production site record it.
if (!\local_datacleaner\lib::is_original_wwwroot_set() && !\local_datacleaner\lib::is_original_wwwroot_pinned()) {
    echo $OUTPUT->notification(get_string('norecordedproduction', 'local_datacleaner'), 'warning');
    echo $OUTPUT->single_button(
        new moodle_url('/local/datacleaner/index.php', ['recordproduction' => 1]),
        get_string('recordproduction', 'local_datacleaner')
    );
}

// Another site is recorded as production: right on a copy, a safeguard lost on a production site that changed its address.
// Information without the button above, which on a copy would replace the witness of production.
$otherwwwroot = \local_datacleaner\lib::get_other_stored_wwwroot();
if ($otherwwwroot !== null) {
    echo $OUTPUT->notification(get_string('otherproduction', 'local_datacleaner', s($otherwwwroot)), 'info', false);
}

$plugins = \local_datacleaner\plugininfo\cleaner::get_plugins_by_sortorder();

if (!$plugins) {
    echo get_string('noplugins', 'local_datacleaner');
    echo $OUTPUT->footer();
    exit;
}

// Print the table of all subplugins.

$table = new html_table();
$table->head = [
    get_string('enabledisable', 'local_datacleaner'),
    get_string('name'),
    get_string('settings'),
    get_string('plugin'),
    get_string('version'),
    get_string('sortorder', 'local_datacleaner'),
    get_string('uninstallplugin', 'core_admin'),
];
$table->attributes['class'] = 'admintable generaltable table table-sm table-bordered table-striped w-auto';
$data = [];

$colcount = count($table->head);
$currentstage = null;

foreach ($plugins as $plugin) {
    $ispostwash = $plugin->sortorder >= \local_datacleaner\clean::POSTWASH_SORTORDER;
    $stage = $ispostwash ? 'postwash' : 'prewash';

    if ($stage !== $currentstage) {
        $currentstage = $stage;
        $stagename = $ispostwash
            ? get_string('stagepostwash', 'local_datacleaner')
            : get_string('stageprewash', 'local_datacleaner');
        $headingrow = new html_table_row();
        $headingcell = new html_table_cell(html_writer::tag('strong', $stagename));
        $headingcell->colspan = $colcount;
        $headingrow->cells = [$headingcell];
        $headingrow->attributes['class'] = 'table-active';
        $data[] = $headingrow;
    }

    $settings = $plugin->get_settings_section_url();
    if (!is_null($settings)) {
        $settings = html_writer::link($settings, $strsettings);
    }

    // A POST form per row: the sesskey travels in the request body, never in a link.
    $class = '';
    if ($plugin->enabled()) {
        $visible = $OUTPUT->single_button(new moodle_url('/local/datacleaner/index.php', ['hide' => $plugin->name]), $strdisable);
        $class = $ispostwash ? 'bg-secondary' : 'bg-warning';
    } else {
        $visible = $OUTPUT->single_button(new moodle_url('/local/datacleaner/index.php', ['show' => $plugin->name]), $strenable);
        $class = 'dimmed_text';
    }

    $uninstall = '';
    if ($uninstallurl = core_plugin_manager::instance()->get_uninstall_url('cleaner_' . $plugin->name, 'manage')) {
        $uninstall = html_writer::link($uninstallurl, get_string('uninstallplugin', 'core_admin'));
    }

    $row = new html_table_row([
        $visible,
        $plugin->displayname,
        $settings,
        $plugin->name,
        $plugin->versiondb,
        $plugin->sortorder,
        $uninstall,
    ]);

    $row->attributes['class'] = $class;
    $data[] = $row;
}
$table->data = $data;
echo html_writer::table($table);

echo $OUTPUT->footer();
