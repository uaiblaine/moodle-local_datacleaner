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

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Deletes content files in the file pool ($CFG->filedir) that no {files} record references.
 *
 * @package     cleaner_orphaned_sitedata
 * @copyright   2016 Ghada El-Zoghbi <ghada@catalyst-au.net>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class orphan_cleaner {
    /**
     * True to only report what would be deleted.
     *
     * @var mixed
     */
    private $dryrun;

    /**
     * Orphaned files found so far, for the progress output.
     *
     * @var int
     */
    private $deletecount = 0;

    /**
     * Total size in bytes of the orphaned files found so far.
     *
     * @var int
     */
    private $deletebytes = 0;

    /**
     * The directories scanned so far, as real paths.
     *
     * @var string[]
     */
    private $scanned = [];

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
        clean::println(
            get_string(
                $this->dryrun ? 'woulddeleteorphanedfiles' : 'willdeleteorphanedfiles',
                'cleaner_orphaned_sitedata'
            )
        );

        $this->delete_orphaned_files();
    }

    /**
     * The directories this cleaner has scanned, as real paths.
     *
     * @return string[]
     */
    public function get_scanned_directories(): array {
        return $this->scanned;
    }

    /**
     * Delete orphaned files from the file pool: $CFG->filedir when config.php sets it, else the dataroot's
     * filedir, the same choice as core's {@see \file_system_filedir::__construct()}.
     *
     * Only the file pool is scanned: the automated backup destination is a flat directory of backup files,
     * whose names are not content hashes, so this cleaner would read every one of them as orphaned.
     */
    private function delete_orphaned_files() {
        global $CFG;

        $directories = [$CFG->filedir ?? $CFG->dataroot . '/filedir'];

        foreach ($directories as $directory) {
            // A missing or unreadable directory has no real path: scanning it would start from the file
            // system root.
            $real = is_dir($directory) ? realpath($directory) : false;
            if ($real === false) {
                clean::println('Directory not found, skipping: ' . $directory);
                continue;
            }
            $this->scanned[] = $real;
            $this->delete_orphaned_files_from($real);
        }
    }

    /**
     * Delete orphaned files from the given directory.
     *
     * Only its subdirectories named 00 to ff, the file pool's first-byte level, are scanned.
     *
     * @param string $directory The directory to scan for orphaned files.
     */
    private function delete_orphaned_files_from($directory) {
        clean::debug(__METHOD__ . "('{$directory}')");

        for ($i = 0x00; $i <= 0xFF; $i++) {
            $hex = sprintf('%02x', $i);
            $subdir = $directory . DIRECTORY_SEPARATOR . $hex;
            if (!is_dir($subdir)) {
                continue;
            }
            $this->delete_orphaned_files_by_first_hash_byte($subdir);
        }
    }

    /**
     * Delete orphaned files by the first byte of their content hash.
     *
     * @param string $directory The directory to scan for orphaned files.
     */
    private function delete_orphaned_files_by_first_hash_byte($directory) {
        clean::debug(__FUNCTION__ . "('{$directory}')");

        $firstbyte = basename($directory);
        $dbfiles = $this->get_database_files_starting_with($firstbyte);

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $filename = basename($file);

            if (array_key_exists($filename, $dbfiles)) {
                continue;
            }

            $this->deletecount++;
            $this->deletebytes += filesize($file);
            clean::debug(
                sprintf(
                    '(%5d files, %7s) Orphaned: %s',
                    $this->deletecount,
                    display_size($this->deletebytes),
                    $filename
                )
            );

            if (!$this->dryrun) {
                unlink($file);
            }
        }
    }

    /**
     * Get the list of database files starting with the given first byte.
     *
     * @param string $firstbyte The first byte of the content hash, in hexadecimal (e.g. '0a').
     * @return array Records keyed by full content hash, the name of the file in the pool.
     */
    private function get_database_files_starting_with($firstbyte) {
        global $DB;
        $firstbyte .= '%';
        return $DB->get_records_select(
            'files',
            'contenthash LIKE ?',
            [$firstbyte],
            'contenthash ASC',
            'DISTINCT contenthash'
        );
    }
}
