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

namespace cleaner_orphaned_sitedata;

/**
 * Deletes every backup file stored in a course context (component 'backup'), orphaned or not.
 *
 * @package     cleaner_orphaned_sitedata
 * @copyright   2016 Ghada El-Zoghbi <ghada@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_cleaner {
    /**
     * True to only report what would be deleted.
     *
     * @var mixed
     */
    private $dryrun;

    /**
     * Constructor.
     *
     * @param mixed $dryrun True to only report what would be deleted.
     */
    public function __construct($dryrun) {
        $this->dryrun = $dryrun;
    }

    /**
     * Execute the cleaning process.
     */
    public function execute() {
        $count = $this->get_backups_files_count();
        clean::println(
            get_string(
                $this->dryrun ? 'woulddeletebackups' : 'willdeletebackups',
                'cleaner_orphaned_sitedata',
                $count
            )
        );

        if ($count > 0) {
            $this->delete_backup_files($count);
        }
    }

    /**
     * Delete the backup files, or only list them in a dry run.
     *
     * @param int $countdown Number of files left, printed with each file in verbose mode.
     * @return void
     */
    private function delete_backup_files($countdown) {
        global $DB;

        $sql = $this->get_backup_files_sql(
            'SELECT f.id, f.filesize, f.filepath, f.filename, f.contextid, f.component, f.filearea, f.itemid'
        );
        $results = $DB->get_recordset_sql($sql);
        $filestorage = get_file_storage();

        try {
            $this->delete_backup_records($results, $filestorage, $countdown);
        } finally {
            $results->close();
        }
    }

    /**
     * Delete, or only list in a dry run, each backup file of the recordset.
     *
     * A record whose stored file cannot be loaded is reported and skipped, so one inconsistent row does not
     * stop the wash.
     *
     * @param \moodle_recordset $results The backup file records.
     * @param \file_storage $filestorage The file storage.
     * @param int $countdown Number of files left, printed with each file in verbose mode.
     */
    private function delete_backup_records(\moodle_recordset $results, \file_storage $filestorage, int $countdown): void {
        foreach ($results as $file) {
            clean::debug(
                sprintf(
                    "[%05d] #%10d (%9s): %s%s",
                    $countdown,
                    $file->id,
                    display_size($file->filesize),
                    $file->filepath,
                    $file->filename
                )
            );
            $countdown--;

            $fileref = $filestorage->get_file(
                $file->contextid,
                $file->component,
                $file->filearea,
                $file->itemid,
                $file->filepath,
                $file->filename
            );

            if (!$fileref) {
                clean::println(get_string('backupfilemissing', 'cleaner_orphaned_sitedata', $file->id));
                continue;
            }

            if (!$this->dryrun) {
                $fileref->delete();
            }
        }
    }

    /**
     * Get the SQL query for retrieving backup files.
     *
     * @param string $select The SELECT clause of the SQL query.
     * @return string The complete SQL query for retrieving backup files.
     */
    private function get_backup_files_sql($select) {
        return "$select
                FROM {files} f
                INNER JOIN {context} c on f.contextid = c.id
                WHERE f.filename<>'.' AND f.component = 'backup' AND c.contextlevel = " . CONTEXT_COURSE;
    }

    /**
     * Get the count of backup files.
     *
     * @return int The count of backup files.
     */
    private function get_backups_files_count() {
        global $DB;
        $sql = $this->get_backup_files_sql('SELECT COUNT(f.contenthash) AS count');
        return (int)$DB->get_record_sql($sql)->count;
    }
}
