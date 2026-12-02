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

/**
 * External service for course backup management and MBZ restore in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Course backups and restore external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_backups extends external_api {
    /**
     * Parameter definition for list_server_backups.
     *
     * @return external_function_parameters
     */
    public static function list_server_backups_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * List authorized .mbz backup archives available on the server.
     *
     * @return array
     */
    public static function list_server_backups(): array {
        $syscontext = context_system::instance();
        self::validate_context($syscontext);
        require_capability('moodle/course:create', $syscontext);

        $results = [];
        foreach (self::resolve_authorized_backup_directories($syscontext) as $tempdir) {
            $results = array_merge($results, self::scan_backup_directory($tempdir));
        }

        usort($results, function ($a, $b) {
            return $b['date'] <=> $a['date'];
        });

        return $results;
    }

    /**
     * Resolve authorized server directories containing .mbz backups.
     *
     * @param \context $syscontext
     * @return array
     */
    private static function resolve_authorized_backup_directories(\context $syscontext): array {
        global $CFG, $USER;

        $directories = [];
        $userdir = $CFG->dataroot . '/temp/backup/tool_management_console/' . (int)$USER->id;
        if (is_dir($userdir)) {
            $realuserdir = realpath($userdir);
            if ($realuserdir) {
                $directories[] = $realuserdir;
            }
        }

        // Global or legacy dataroot/temp/backup only accessible to site admins.
        if (!has_capability('moodle/site:config', $syscontext)) {
            return $directories;
        }

        $admindir = realpath($CFG->dataroot . '/temp/backup');
        if ($admindir && is_dir($admindir) && !in_array($admindir, $directories, true)) {
            $directories[] = $admindir;
        }

        return $directories;
    }

    /**
     * Scan a single directory for readable .mbz backup files.
     *
     * @param string $tempdir
     * @return array
     */
    private static function scan_backup_directory(string $tempdir): array {
        if (!$tempdir || !is_dir($tempdir)) {
            return [];
        }

        $files = scandir($tempdir);
        if (!is_array($files)) {
            return [];
        }

        $items = [];
        foreach ($files as $file) {
            if (!self::is_mbz_backup_file($tempdir, $file)) {
                continue;
            }
            $filepath = $tempdir . '/' . $file;
            $items[] = [
                'name' => $file,
                'path' => $file,
                'size' => (int)filesize($filepath),
                'date' => (int)filemtime($filepath),
            ];
        }

        return $items;
    }

    /**
     * Determine whether a directory entry is a valid .mbz backup archive.
     *
     * @param string $tempdir
     * @param string $file
     * @return bool
     */
    private static function is_mbz_backup_file(string $tempdir, string $file): bool {
        if ($file === '.' || $file === '..') {
            return false;
        }
        if (is_dir($tempdir . '/' . $file)) {
            return false;
        }

        return strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'mbz';
    }

    /**
     * Return definition for list_server_backups.
     *
     * @return external_multiple_structure
     */
    public static function list_server_backups_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'name' => new external_value(PARAM_TEXT, 'Backup file name'),
                'path' => new external_value(PARAM_RAW, 'Absolute file path on server'),
                'size' => new external_value(PARAM_INT, 'File size in bytes'),
                'date' => new external_value(PARAM_INT, 'Last modified timestamp'),
            ])
        );
    }

    /**
     * Parameter definition for restore_course_mbz.
     *
     * @return external_function_parameters
     */
    public static function restore_course_mbz_parameters(): external_function_parameters {
        return new external_function_parameters([
            'backupfile' => new external_value(PARAM_RAW, 'Server path to the .mbz backup archive'),
            'categoryid' => new external_value(PARAM_INT, 'Destination category ID'),
            'fullname'   => new external_value(PARAM_TEXT, 'Course full name (optional)', VALUE_DEFAULT, ''),
            'shortname'  => new external_value(PARAM_TEXT, 'Course short name (optional)', VALUE_DEFAULT, ''),
            'courseid'   => new external_value(
                PARAM_INT,
                'Target course ID if restoring into existing course (0 = new)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Restore a course from an authorized .mbz backup archive.
     *
     * @param string $backupfile
     * @param int $categoryid
     * @param string $fullname
     * @param string $shortname
     * @param int $courseid
     * @return array
     */
    public static function restore_course_mbz(
        $backupfile,
        $categoryid,
        $fullname = '',
        $shortname = '',
        $courseid = 0
    ): array {
        global $USER;

        $validated = self::validate_restore_request($backupfile, $categoryid, $fullname, $shortname, $courseid);
        $resolved = self::resolve_authorized_backup_file($validated['backupfile'], $validated['syscontext']);

        $backupdir = \restore_controller::get_tempdir_name(SITEID, $USER->id);
        $path = make_backup_temp_directory($backupdir);

        $targetcourseid = $validated['courseid'];
        $creatednewcourse = false;
        try {
            self::extract_backup_archive($resolved['realbackupfile'], $path);
            [$resolvedfullname, $resolvedshortname] = self::resolve_course_names_from_backup(
                $path,
                $validated['fullname'],
                $validated['shortname']
            );
            $resolvedshortname = self::ensure_unique_course_shortname($resolvedshortname);

            if (empty($targetcourseid)) {
                $targetcourseid = (int)\restore_dbops::create_new_course(
                    $resolvedfullname,
                    $resolvedshortname,
                    $validated['categoryid']
                );
                $creatednewcourse = true;
            }

            $warnings = self::run_restore_controller($backupdir, $targetcourseid, (int)$USER->id);
            self::cleanup_temp_backup_file($resolved['realbackupfile'], $resolved['tempdir']);

            return self::build_restored_course_response(
                $targetcourseid,
                $resolvedfullname,
                $resolvedshortname,
                $warnings
            );
        } catch (\Throwable $e) {
            if ($creatednewcourse && !empty($targetcourseid)) {
                delete_course($targetcourseid, false);
            }
            throw $e;
        } finally {
            \fulldelete($path);
        }
    }

    /**
     * Validate parameters, contexts, capabilities, and license for MBZ restore.
     *
     * @param mixed $backupfile
     * @param mixed $categoryid
     * @param mixed $fullname
     * @param mixed $shortname
     * @param mixed $courseid
     * @return array
     */
    private static function validate_restore_request(
        $backupfile,
        $categoryid,
        $fullname,
        $shortname,
        $courseid
    ): array {
        global $CFG;

        $params = self::validate_parameters(self::restore_course_mbz_parameters(), [
            'backupfile' => $backupfile,
            'categoryid' => $categoryid,
            'fullname'   => $fullname,
            'shortname'  => $shortname,
            'courseid'   => $courseid,
        ]);

        $syscontext = context_system::instance();
        self::validate_context($syscontext);
        require_capability('moodle/course:create', $syscontext);

        $resolvedcategoryid = (int)$params['categoryid'];
        $catcontext = \context_coursecat::instance($resolvedcategoryid);
        require_capability('moodle/course:create', $catcontext);
        \tool_management_console\license_manager::require_active_license();

        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        return [
            'backupfile' => (string)$params['backupfile'],
            'categoryid' => $resolvedcategoryid,
            'fullname'   => trim((string)$params['fullname']),
            'shortname'  => trim((string)$params['shortname']),
            'courseid'   => (int)$params['courseid'],
            'syscontext' => $syscontext,
        ];
    }

    /**
     * Resolve and authorize the backup file path inside allowed backup directories.
     *
     * @param string $backupfile
     * @param \context $syscontext
     * @return array{realbackupfile: string, tempdir: string|false}
     * @throws \moodle_exception
     */
    private static function resolve_authorized_backup_file(string $backupfile, \context $syscontext): array {
        global $CFG, $USER;

        $userdir = realpath($CFG->dataroot . '/temp/backup/tool_management_console/' . (int)$USER->id);
        $tempdir = realpath($CFG->dataroot . '/temp/backup');
        $isadmin = has_capability('moodle/site:config', $syscontext);

        $candidate = self::resolve_candidate_backup_path($backupfile, $userdir, $tempdir, $isadmin);
        $realbackupfile = realpath($candidate);
        if (!$realbackupfile || !file_exists($realbackupfile)) {
            throw new \moodle_exception('filenotfound', 'error');
        }

        if (!self::is_backup_path_allowed($realbackupfile, $userdir, $tempdir, $isadmin)) {
            throw new \moodle_exception(
                'error',
                'tool_management_console',
                '',
                null,
                'Unauthorized backup file path or location.'
            );
        }

        return [
            'realbackupfile' => $realbackupfile,
            'tempdir'        => $tempdir,
        ];
    }

    /**
     * Resolve candidate path checking user directory first, then admin fallback.
     *
     * @param string $backupfile
     * @param string|false $userdir
     * @param string|false $tempdir
     * @param bool $isadmin
     * @return string
     */
    private static function resolve_candidate_backup_path(
        string $backupfile,
        string|false $userdir,
        string|false $tempdir,
        bool $isadmin
    ): string {
        $base = basename($backupfile);
        if ($userdir && file_exists($userdir . '/' . $base)) {
            return $userdir . '/' . $base;
        }
        if ($isadmin && $tempdir && file_exists($tempdir . '/' . $base)) {
            return $tempdir . '/' . $base;
        }
        if (file_exists($backupfile)) {
            return $backupfile;
        }

        return '';
    }

    /**
     * Check whether the resolved backup file lies inside an authorized directory.
     *
     * @param string $realbackupfile
     * @param string|false $userdir
     * @param string|false $tempdir
     * @param bool $isadmin
     * @return bool
     */
    private static function is_backup_path_allowed(
        string $realbackupfile,
        string|false $userdir,
        string|false $tempdir,
        bool $isadmin
    ): bool {
        if ($userdir && str_starts_with($realbackupfile, $userdir . DIRECTORY_SEPARATOR)) {
            return true;
        }

        return $isadmin && $tempdir && str_starts_with($realbackupfile, $tempdir . DIRECTORY_SEPARATOR);
    }

    /**
     * Extract .mbz archive contents to temporary directory.
     *
     * @param string $realbackupfile
     * @param string $path
     * @return void
     * @throws \moodle_exception
     */
    private static function extract_backup_archive(string $realbackupfile, string $path): void {
        $fp = get_file_packer('application/vnd.moodle.backup');
        $extracted = $fp->extract_to_pathname($realbackupfile, $path);
        if (!$extracted) {
            throw new \moodle_exception('cannotextractfile', 'error');
        }
    }

    /**
     * Resolve course fullname and shortname from inputs, backup XML, or defaults.
     *
     * @param string $path
     * @param string $fullname
     * @param string $shortname
     * @return array{0: string, 1: string}
     */
    private static function resolve_course_names_from_backup(
        string $path,
        string $fullname,
        string $shortname
    ): array {
        $xmlfile = $path . '/moodle_backup.xml';
        $xmlcontent = file_exists($xmlfile) ? (string)file_get_contents($xmlfile) : '';

        return [
            self::resolve_backup_course_name(
                $fullname,
                $xmlcontent,
                'course_fullname',
                'Restored Course ' . date('Y-m-d H:i')
            ),
            self::resolve_backup_course_name(
                $shortname,
                $xmlcontent,
                'course_shortname',
                'REST_' . date('Ymd_His')
            ),
        ];
    }

    /**
     * Resolve a single course name field from input, XML detail tag, or fallback.
     *
     * @param string $value
     * @param string $xmlcontent
     * @param string $detailname
     * @param string $fallback
     * @return string
     */
    private static function resolve_backup_course_name(
        string $value,
        string $xmlcontent,
        string $detailname,
        string $fallback
    ): string {
        if (!empty($value)) {
            return $value;
        }
        $fromxml = ($xmlcontent !== '') ? self::extract_backup_xml_detail($xmlcontent, $detailname) : '';

        return !empty($fromxml) ? $fromxml : $fallback;
    }

    /**
     * Extract a detail attribute value from moodle_backup.xml content.
     *
     * @param string $xmlcontent
     * @param string $detailname
     * @return string
     */
    private static function extract_backup_xml_detail(string $xmlcontent, string $detailname): string {
        $pattern = '/<detail[^>]*name="' . preg_quote($detailname, '/') . '"[^>]*>([^<]+)<\/detail>/i';
        if (preg_match($pattern, $xmlcontent, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * Ensure the course shortname is unique in the database.
     *
     * @param string $shortname
     * @return string
     */
    private static function ensure_unique_course_shortname(string $shortname): string {
        global $DB;

        $origshortname = $shortname;
        $counter = 1;
        while ($DB->record_exists('course', ['shortname' => $shortname])) {
            $shortname = $origshortname . '_' . $counter;
            $counter++;
        }

        return $shortname;
    }

    /**
     * Execute Moodle restore controller precheck and plan.
     *
     * @param string $backupdir
     * @param int $courseid
     * @param int $userid
     * @return array
     * @throws \moodle_exception
     */
    private static function run_restore_controller(string $backupdir, int $courseid, int $userid): array {
        $rc = new \restore_controller(
            $backupdir,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid,
            \backup::TARGET_NEW_COURSE
        );

        $warnings = self::extract_precheck_warnings($rc);
        $rc->execute_plan();
        $rc->destroy();

        return $warnings;
    }

    /**
     * Execute restore precheck, throwing on errors and normalizing warnings.
     *
     * @param \restore_controller $rc
     * @return array
     * @throws \moodle_exception
     */
    private static function extract_precheck_warnings(\restore_controller $rc): array {
        if ($rc->execute_precheck()) {
            return [];
        }

        $results = $rc->get_precheck_results();
        if (!empty($results['errors'])) {
            $rc->destroy();
            throw new \moodle_exception('restoreerror', 'backup', '', null, implode(', ', $results['errors']));
        }

        $warnings = [];
        if (!empty($results['warnings'])) {
            foreach ($results['warnings'] as $w) {
                $warnings[] = is_string($w) ? $w : json_encode($w);
            }
        }

        return $warnings;
    }

    /**
     * Remove temporary uploaded backup file inside temp/backup if applicable.
     *
     * @param string $realbackupfile
     * @param string|false $tempdir
     * @return void
     */
    private static function cleanup_temp_backup_file(string $realbackupfile, string|false $tempdir): void {
        if ($tempdir && str_starts_with($realbackupfile, $tempdir)) {
            @unlink($realbackupfile);
        }
    }

    /**
     * Build external API response payload for a restored course.
     *
     * @param int $courseid
     * @param string $fullname
     * @param string $shortname
     * @param array $warnings
     * @return array
     */
    private static function build_restored_course_response(
        int $courseid,
        string $fullname,
        string $shortname,
        array $warnings
    ): array {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid]);
        $courseurl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);

        return [
            'success'   => true,
            'courseid'  => $courseid,
            'fullname'  => $course ? $course->fullname : $fullname,
            'shortname' => $course ? $course->shortname : $shortname,
            'url'       => $courseurl,
            'warnings'  => $warnings,
        ];
    }

    /**
     * Return definition for restore_course_mbz.
     *
     * @return external_single_structure
     */
    public static function restore_course_mbz_returns(): external_single_structure {
        return new external_single_structure([
            'success'   => new external_value(PARAM_BOOL, 'True if restore succeeded'),
            'courseid'  => new external_value(PARAM_INT, 'ID of restored course'),
            'fullname'  => new external_value(PARAM_TEXT, 'Full name of restored course'),
            'shortname' => new external_value(PARAM_TEXT, 'Short name of restored course'),
            'url'       => new external_value(PARAM_URL, 'URL to view the restored course'),
            'warnings'  => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Warning message'),
                'List of non-blocking warnings',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }
}
