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
 * External service for bulk course CSV imports in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use stdClass;

/**
 * Course CSV upload external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_csv extends external_api {
    /**
     * Parameter definition for upload_courses_csv.
     *
     * @return external_function_parameters
     */
    public static function upload_courses_csv_parameters(): external_function_parameters {
        return new external_function_parameters([
            'fileContent' => new external_value(PARAM_RAW, 'Base64 encoded CSV file content'),
        ]);
    }

    /**
     * Bulk upload courses via base64 encoded CSV string.
     *
     * @param string $filecontent
     * @return array
     * @throws \moodle_exception
     * @throws \required_capability_exception
     */
    public static function upload_courses_csv($filecontent): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $context = context_system::instance();
        self::validate_context($context);
        \tool_management_console\license_manager::require_active_license();

        $params = self::validate_parameters(self::upload_courses_csv_parameters(), [
            'fileContent' => $filecontent,
        ]);

        $parsed = self::parse_course_csv_payload($params['fileContent']);
        if (!empty($parsed['error'])) {
            return ['success' => false, 'message' => $parsed['error']];
        }

        $successcount = 0;
        $errors = [];
        $processedshortnames = [];

        foreach ($parsed['lines'] as $linenum => $line) {
            $rowoutcome = self::process_course_csv_row(
                $linenum,
                $line,
                $parsed['headerlen'],
                $parsed['indices'],
                $processedshortnames
            );
            if ($rowoutcome['status'] === 'success') {
                $successcount++;
            } else if ($rowoutcome['status'] === 'error') {
                $errors[] = $rowoutcome['error'];
            }
        }

        return self::build_course_csv_response($successcount, $errors);
    }

    /**
     * Decode base64 CSV payload, validate size/structure, and locate required columns.
     *
     * @param string $encoded
     * @return array
     */
    private static function parse_course_csv_payload(string $encoded): array {
        $csvcontent = base64_decode($encoded, true);
        if ($csvcontent === false) {
            return ['error' => 'Invalid base64 encoding'];
        }

        if (strlen($csvcontent) > 5242880) { // 5MB limit.
            return ['error' => 'File too large (limit 5MB)'];
        }

        $lines = explode("\n", str_replace("\r", "", $csvcontent));
        if (count($lines) < 2) {
            return ['error' => 'Empty CSV or missing header'];
        }

        $header = array_map('trim', str_getcsv(array_shift($lines)));
        $indices = self::extract_course_csv_indices($header);
        if (empty($indices)) {
            return ['error' => 'Missing required columns: shortname, fullname, category'];
        }

        return [
            'error'     => '',
            'lines'     => $lines,
            'headerlen' => count($header),
            'indices'   => $indices,
        ];
    }

    /**
     * Resolve column positions for shortname, fullname, and category.
     *
     * @param array $header
     * @return array
     */
    private static function extract_course_csv_indices(array $header): array {
        $shortnameidx = array_search('shortname', $header);
        $fullnameidx = array_search('fullname', $header);
        $categoryidx = array_search('category', $header);

        if ($shortnameidx === false || $fullnameidx === false || $categoryidx === false) {
            return [];
        }

        return [
            'shortname' => $shortnameidx,
            'fullname'  => $fullnameidx,
            'category'  => $categoryidx,
        ];
    }

    /**
     * Validate and import a single course CSV row.
     *
     * @param int $linenum
     * @param string $line
     * @param int $headerlen
     * @param array $indices
     * @param array $processedshortnames
     * @return array
     */
    private static function process_course_csv_row(
        int $linenum,
        string $line,
        int $headerlen,
        array $indices,
        array &$processedshortnames
    ): array {
        global $DB;

        $trimmed = trim($line);
        if (empty($trimmed)) {
            return ['status' => 'skip', 'error' => ''];
        }

        $data = str_getcsv($trimmed);
        if (count($data) < $headerlen) {
            return ['status' => 'error', 'error' => 'Row ' . ($linenum + 2) . ': Incomplete data'];
        }

        $shortname = trim($data[$indices['shortname']]);
        $fullname = trim($data[$indices['fullname']]);
        $category = trim($data[$indices['category']]);

        if (isset($processedshortnames[$shortname])) {
            return ['status' => 'error', 'error' => 'Row ' . ($linenum + 2) . ": Duplicate shortname in CSV ($shortname)"];
        }
        if ($DB->record_exists('course', ['shortname' => $shortname])) {
            return ['status' => 'error', 'error' => 'Row ' . ($linenum + 2) . ": Shortname already exists ($shortname)"];
        }

        $processedshortnames[$shortname] = true;
        return self::create_course_from_csv_row($linenum, $shortname, $fullname, (int)$category);
    }

    /**
     * Create a Moodle course from parsed CSV row values with category capability enforcement.
     *
     * @param int $linenum
     * @param string $shortname
     * @param string $fullname
     * @param int $categoryid
     * @return array
     */
    private static function create_course_from_csv_row(
        int $linenum,
        string $shortname,
        string $fullname,
        int $categoryid
    ): array {
        $coursedata = new stdClass();
        $coursedata->shortname = $shortname;
        $coursedata->fullname = $fullname;
        $coursedata->category = $categoryid;
        $coursedata->visible = 1;

        try {
            $catcontext = \context_coursecat::instance($coursedata->category);
            require_capability('moodle/course:create', $catcontext);

            create_course($coursedata);
            return ['status' => 'success', 'error' => ''];
        } catch (\Exception $e) {
            return ['status' => 'error', 'error' => 'Row ' . ($linenum + 2) . " ($shortname): " . $e->getMessage()];
        }
    }

    /**
     * Format summary response for bulk course CSV import.
     *
     * @param int $successcount
     * @param array $errors
     * @return array
     */
    private static function build_course_csv_response(int $successcount, array $errors): array {
        $errorcount = count($errors);
        $msg = "Created $successcount courses. ";
        if ($errorcount > 0) {
            $slice = array_slice($errors, 0, 3);
            $ellipsis = $errorcount > 3 ? '...' : '';
            $msg .= "$errorcount errors. " . implode('; ', $slice) . $ellipsis;
        }

        return [
            'success' => $errorcount === 0,
            'message' => $msg,
        ];
    }

    /**
     * Return definition for upload_courses_csv.
     *
     * @return external_single_structure
     */
    public static function upload_courses_csv_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'True if operation completely succeeded'),
            'message' => new external_value(PARAM_TEXT, 'Status description message'),
        ]);
    }
}
