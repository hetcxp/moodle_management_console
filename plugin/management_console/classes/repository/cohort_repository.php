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
 * Cohort repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Cohort repository class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cohort_repository {
    /**
     * Decode JSON or array cohort filters safely.
     *
     * @param array $params Request parameters.
     * @return array Decoded filters array.
     */
    private static function decode_cohort_filters(array $params): array {
        if (!isset($params['filters'])) {
            return [];
        }
        $rawfilters = $params['filters'];
        $decoded = is_string($rawfilters) ? json_decode($rawfilters, true) : $rawfilters;
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Append SQL LIKE conditions for cohort text filters.
     *
     * @param array $decodedfilters Decoded filters map.
     * @param string $where Existing WHERE SQL clause.
     * @param array $sqlparams Existing named SQL parameters.
     * @return array Tuple of updated [$where, $sqlparams].
     */
    private static function append_cohort_text_filters(array $decodedfilters, string $where, array $sqlparams): array {
        global $DB;
        $allowedfilters = ['name' => 'c.name', 'idnumber' => 'c.idnumber'];
        $filterindex = 1;
        foreach ($decodedfilters as $key => $value) {
            if (!array_key_exists($key, $allowedfilters) || $value === '') {
                continue;
            }
            if (is_string($value)) {
                $fieldname = $allowedfilters[$key];
                $where .= " AND " . $DB->sql_like($fieldname, ":filterval$filterindex", false, false);
                $sqlparams["filterval$filterindex"] = '%' . $value . '%';
            }
            $filterindex++;
        }
        return [$where, $sqlparams];
    }

    /**
     * Build SQL condition for empty_only cohort filter.
     *
     * @param array $decodedfilters Decoded filters map.
     * @return string SQL AND fragment or empty string.
     */
    private static function build_empty_only_clause(array $decodedfilters): string {
        if (empty($decodedfilters['empty_only'])) {
            return '';
        }
        $emptyonly = $decodedfilters['empty_only'];
        if ($emptyonly === '1' || $emptyonly === true) {
            return " AND NOT EXISTS (SELECT 1 FROM {cohort_members} cm_f WHERE cm_f.cohortid = c.id)";
        }
        if ($emptyonly === '0') {
            return " AND EXISTS (SELECT 1 FROM {cohort_members} cm_f WHERE cm_f.cohortid = c.id)";
        }
        return '';
    }

    /**
     * Build WHERE clause and SQL parameters for cohort listing queries.
     *
     * @param array $params Filter parameters.
     * @return array Tuple of [$where, $sqlparams].
     */
    private static function build_cohort_where_clause(array $params): array {
        global $DB;
        $where = "1=1";
        $sqlparams = [];

        if (!empty($params['search'])) {
            $like = '%' . $params['search'] . '%';
            $where .= " AND (" . $DB->sql_like('c.name', ':s1', false, false) .
                      " OR " . $DB->sql_like('c.idnumber', ':s2', false, false) . ")";
            $sqlparams['s1'] = $like;
            $sqlparams['s2'] = $like;
        }

        $decodedfilters = self::decode_cohort_filters($params);
        if (!empty($decodedfilters)) {
            [$where, $sqlparams] = self::append_cohort_text_filters($decodedfilters, $where, $sqlparams);
            $where .= self::build_empty_only_clause($decodedfilters);
        }

        return [$where, $sqlparams];
    }

    /**
     * Resolve ORDER BY expression for cohort queries.
     *
     * @param array $params Sort and direction parameters.
     * @return string SQL ORDER BY fragment.
     */
    private static function resolve_cohort_order_by(array $params): string {
        $sortable = [
            'name' => 'c.name',
            'idnumber' => 'c.idnumber',
            'memberscount' => 'memberscount',
            'coursescount' => 'coursescount',
        ];
        $sortkey = isset($params['sort']) ? strtolower((string)$params['sort']) : 'name';
        $sortfield = isset($sortable[$sortkey]) ? $sortable[$sortkey] : 'c.name';
        $rawdir = isset($params['dir']) ? strtoupper((string)$params['dir']) : 'ASC';
        $direction = $rawdir === 'DESC' ? 'DESC' : 'ASC';
        return "$sortfield $direction";
    }

    /**
     * Get cohorts filtered with pagination.
     *
     * @param array $params Filter and pagination parameters.
     * @return array Array containing records and total count.
     */
    public static function get_cohorts_filtered(array $params): array {
        [$where, $sqlparams] = self::build_cohort_where_clause($params);
        $orderby = self::resolve_cohort_order_by($params);

        $sqlselect = "
            SELECT c.id, c.name, c.idnumber, c.description,
                   (SELECT COUNT(cm.id) FROM {cohort_members} cm WHERE cm.cohortid = c.id) AS memberscount,
                   (SELECT COUNT(DISTINCT e.courseid) FROM {enrol} e
                     WHERE e.enrol = 'cohort' AND e.customint1 = c.id) AS coursescount
              FROM {cohort} c
             WHERE $where
          ORDER BY $orderby
        ";

        $sqlcount = "SELECT COUNT(c.id) FROM {cohort} c WHERE $where";
        $totalcount = self::count_cohorts($sqlcount, $sqlparams);

        $page = isset($params['page']) ? (int)$params['page'] : 0;
        $perpage = isset($params['perpage']) ? (int)$params['perpage'] : 50;
        $limitfrom = $page * $perpage;
        $records = self::get_paginated_cohorts($sqlselect, $sqlparams, $limitfrom, $perpage);

        return [$records, $totalcount];
    }

    /**
     * Count cohorts matching SQL.
     *
     * @param string $sqlcount SQL query for counting.
     * @param array $sqlparams Query parameters.
     * @return int Total cohorts count.
     */
    public static function count_cohorts(string $sqlcount, array $sqlparams = []): int {
        global $DB;
        return (int)$DB->count_records_sql($sqlcount, $sqlparams);
    }

    /**
     * Get paginated cohorts.
     *
     * @param string $sql SQL query.
     * @param array $sqlparams Query parameters.
     * @param int $limitfrom Offset.
     * @param int $perpage Records per page.
     * @return array Records array.
     */
    public static function get_paginated_cohorts(string $sql, array $sqlparams, int $limitfrom, int $perpage): array {
        global $DB;
        return $DB->get_records_sql($sql, $sqlparams, $limitfrom, $perpage);
    }

    /**
     * Get single cohort progress percentage.
     *
     * @param int $cohortid Cohort ID.
     * @return int Progress percentage (0-100).
     */
    public static function get_cohort_progress(int $cohortid): int {
        $map = self::get_cohorts_progress_map([(int)$cohortid]);
        return $map[(int)$cohortid] ?? 0;
    }

    /**
     * Get cohorts progress map indexed by cohort ID.
     *
     * @param array $cohortids Array of cohort IDs.
     * @return array Map of cohort ID to progress percentage.
     */
    public static function get_cohorts_progress_map(array $cohortids): array {
        global $DB;
        if (empty($cohortids)) {
            return [];
        }

        $cohortids = array_values(array_unique(array_map('intval', $cohortids)));
        [$insql, $inparams] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED, 'coh');

        [$cohortcourses, $allcoursesrecords] = self::fetch_cohort_synced_courses_grouped($insql, $inparams);
        [$cohortmembers, $alluserids] = self::fetch_cohort_members_grouped($insql, $inparams);

        $progressmap = array_fill_keys($cohortids, 0);
        if (empty($alluserids) || empty($allcoursesrecords)) {
            return $progressmap;
        }

        $progressdata = self::get_cohort_members_progress_data(
            array_values($alluserids),
            array_values($allcoursesrecords)
        );

        foreach ($cohortids as $cid) {
            $progressmap[$cid] = self::compute_single_cohort_progress(
                $cohortcourses,
                $cohortmembers,
                $cid,
                $progressdata
            );
        }

        return $progressmap;
    }

    /**
     * Fetch synced courses grouped by cohort ID and deduplicated across cohorts.
     *
     * @param string $insql Parameterized IN SQL fragment.
     * @param array $inparams Named SQL parameters.
     * @return array Tuple of [$cohortcourses, $allcoursesrecords].
     */
    private static function fetch_cohort_synced_courses_grouped(string $insql, array $inparams): array {
        global $DB;
        $sqlsynced = "
            SELECT e.id AS enrolid, e.customint1 AS cohortid, c.id AS courseid, c.*
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
             WHERE e.enrol = 'cohort' AND e.customint1 $insql
        ";
        $syncedrecords = $DB->get_records_sql($sqlsynced, $inparams);

        $cohortcourses = [];
        $allcoursesrecords = [];
        foreach ($syncedrecords as $r) {
            $cid = (int)$r->id;
            $cohortcourses[$r->cohortid][$cid] = $r;
            $allcoursesrecords[$cid] = $r;
        }
        return [$cohortcourses, $allcoursesrecords];
    }

    /**
     * Fetch active cohort members grouped by cohort ID and deduplicated globally.
     *
     * @param string $insql Parameterized IN SQL fragment.
     * @param array $inparams Named SQL parameters.
     * @return array Tuple of [$cohortmembers, $alluserids].
     */
    private static function fetch_cohort_members_grouped(string $insql, array $inparams): array {
        global $DB;
        $sqlmembers = "
            SELECT cm.id, cm.cohortid, cm.userid
              FROM {cohort_members} cm
              JOIN {user} u ON u.id = cm.userid
             WHERE cm.cohortid $insql AND u.deleted = 0
        ";
        $memberrecords = $DB->get_records_sql($sqlmembers, $inparams);

        $cohortmembers = [];
        $alluserids = [];
        foreach ($memberrecords as $m) {
            $uid = (int)$m->userid;
            $cohortmembers[$m->cohortid][$uid] = $uid;
            $alluserids[$uid] = $uid;
        }
        return [$cohortmembers, $alluserids];
    }

    /**
     * Compute aggregate progress percentage for a single cohort.
     *
     * @param array $cohortcourses Map of cohort ID => [courseid => course].
     * @param array $cohortmembers Map of cohort ID => [userid => userid].
     * @param int $cid Cohort ID.
     * @param array $progressdata Precalculated user-course progress map.
     * @return int Average progress percentage (0-100).
     */
    private static function compute_single_cohort_progress(
        array $cohortcourses,
        array $cohortmembers,
        int $cid,
        array $progressdata
    ): int {
        if (empty($cohortcourses[$cid]) || empty($cohortmembers[$cid])) {
            return 0;
        }

        $total = 0;
        $pairs = 0;
        foreach ($cohortmembers[$cid] as $uid) {
            foreach ($cohortcourses[$cid] as $courseid => $crec) {
                $total += isset($progressdata[$uid][$courseid]) ? $progressdata[$uid][$courseid] : 0;
                $pairs++;
            }
        }

        return (int)round($total / $pairs);
    }

    /**
     * Calculate progress data for user and course combinations.
     *
     * @param array $userids Array of user IDs.
     * @param array $coursesrecords Array of course record objects.
     * @return array Progress data indexed by user ID and course ID.
     */
    public static function get_cohort_members_progress_data(array $userids, array $coursesrecords): array {
        global $DB, $CFG;
        if (empty($userids) || empty($coursesrecords)) {
            return [];
        }

        require_once($CFG->libdir . '/completionlib.php');

        $courseids = array_map(static function ($c): int {
            return (int)$c->id;
        }, $coursesrecords);
        [$inusql, $inuparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        [$incsql, $incparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        $sqlparams = array_merge($inuparams, $incparams);

        $completedmap = self::fetch_cohort_course_completions_map($inusql, $incsql, $sqlparams);
        [$trackablebycourse, $alltrackablecmids] = self::collect_cohort_trackable_activities($coursesrecords);
        $cmcompletedcounts = self::fetch_cohort_cm_completion_counts(
            $inusql,
            $inuparams,
            array_keys($alltrackablecmids)
        );

        $result = [];
        foreach ($userids as $uid) {
            $result[$uid] = [];
            foreach ($courseids as $cid) {
                $result[$uid][$cid] = self::resolve_user_course_progress(
                    (int)$uid,
                    $cid,
                    $completedmap,
                    $trackablebycourse,
                    $cmcompletedcounts
                );
            }
        }

        return $result;
    }

    /**
     * Fetch course completion map keyed by "userid-courseid".
     *
     * @param string $inusql Parameterized IN clause for user IDs.
     * @param string $incsql Parameterized IN clause for course IDs.
     * @param array $sqlparams Combined SQL parameters.
     * @return array Map of "userid-courseid" => 100.
     */
    private static function fetch_cohort_course_completions_map(
        string $inusql,
        string $incsql,
        array $sqlparams
    ): array {
        global $DB;
        $sqlcompletions = "
            SELECT " . $DB->sql_concat('cc.userid', "'-'", 'cc.course') . " AS u_c, 100 AS progress
              FROM {course_completions} cc
             WHERE cc.userid $inusql AND cc.course $incsql AND cc.timecompleted > 0
        ";
        return $DB->get_records_sql_menu($sqlcompletions, $sqlparams) ?: [];
    }

    /**
     * Collect trackable activity counts and CM IDs for a list of course records.
     *
     * @param array $coursesrecords Array of course objects.
     * @return array Tuple of [$trackablebycourse, $alltrackablecmids].
     */
    private static function collect_cohort_trackable_activities(array $coursesrecords): array {
        $trackablebycourse = [];
        $alltrackablecmids = [];
        foreach ($coursesrecords as $c) {
            $cinfo = \tool_management_console\moodle_version_helper::get_completion_info($c);
            if (!$cinfo->is_enabled()) {
                $trackablebycourse[$c->id] = 0;
                continue;
            }
            $acts = $cinfo->get_activities();
            $trackablebycourse[$c->id] = count($acts);
            foreach (array_keys($acts) as $cmid) {
                $alltrackablecmids[$cmid] = $c->id;
            }
        }
        return [$trackablebycourse, $alltrackablecmids];
    }

    /**
     * Fetch completed course module counts grouped by "userid-courseid".
     *
     * @param string $inusql Parameterized IN clause for user IDs.
     * @param array $inuparams User SQL parameters.
     * @param array $cmids Trackable course module IDs.
     * @return array Map of "userid-courseid" => completed count.
     */
    private static function fetch_cohort_cm_completion_counts(
        string $inusql,
        array $inuparams,
        array $cmids
    ): array {
        global $DB;
        if (empty($cmids)) {
            return [];
        }
        [$incmsql, $incmparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        $cmparams = array_merge($inuparams, $incmparams);
        $sqlcm = "
            SELECT " . $DB->sql_concat('cmc.userid', "'-'", 'cm.course') . " AS u_c,
                   COUNT(DISTINCT cmc.coursemoduleid) AS completed_count
              FROM {course_modules_completion} cmc
              JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
             WHERE cmc.userid $inusql AND cmc.coursemoduleid $incmsql AND cmc.completionstate IN (1, 2)
          GROUP BY cmc.userid, cm.course
        ";
        return $DB->get_records_sql_menu($sqlcm, $cmparams) ?: [];
    }

    /**
     * Resolve progress percentage for a single user-course pair.
     *
     * @param int $uid User ID.
     * @param int $cid Course ID.
     * @param array $completedmap Course completions map.
     * @param array $trackablebycourse Trackable activity counts per course.
     * @param array $cmcompletedcounts Completed activity counts per user-course.
     * @return int Progress percentage (0-100).
     */
    private static function resolve_user_course_progress(
        int $uid,
        int $cid,
        array $completedmap,
        array $trackablebycourse,
        array $cmcompletedcounts
    ): int {
        $key = $uid . '-' . $cid;
        if (isset($completedmap[$key])) {
            return 100;
        }
        if (empty($trackablebycourse[$cid])) {
            return 0;
        }
        $cmdone = isset($cmcompletedcounts[$key]) ? (int)$cmcompletedcounts[$key] : 0;
        return (int)round(($cmdone / $trackablebycourse[$cid]) * 100);
    }

    /**
     * Get cohort record by ID.
     *
     * @param int $cohortid Cohort ID.
     * @return \stdClass|false Cohort record or false if not found.
     */
    public static function get_cohort(int $cohortid) {
        global $DB;
        return $DB->get_record('cohort', ['id' => $cohortid]);
    }

    /**
     * Get cohort record by ID or throw exception.
     *
     * @param int $cohortid Cohort ID.
     * @return \stdClass Cohort record.
     */
    public static function get_cohort_strict(int $cohortid): \stdClass {
        global $DB;
        return $DB->get_record('cohort', ['id' => $cohortid], '*', MUST_EXIST);
    }

    /**
     * Get synced courses for a cohort.
     *
     * @param int $cohortid Cohort ID.
     * @param int $limitfrom Offset.
     * @param int $limitnum Limit count.
     * @return array Courses array.
     */
    public static function get_cohort_synced_courses(int $cohortid, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;
        $sqlcourses = "
            SELECT c.*, e.id as enrolid,
                   (SELECT COUNT(ue.id) FROM {user_enrolments} ue WHERE ue.enrolid = e.id) as enrolledcount
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
             WHERE e.customint1 = :cohortid AND e.enrol = 'cohort'
          ORDER BY c.fullname ASC
        ";
        return $DB->get_records_sql($sqlcourses, ['cohortid' => $cohortid], $limitfrom, $limitnum);
    }

    /**
     * Get members of a cohort.
     *
     * @param int $cohortid Cohort ID.
     * @param int $limitfrom Offset.
     * @param int $limitnum Limit count.
     * @return array Cohort member records.
     */
    public static function get_cohort_members(int $cohortid, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;
        $sqlmembers = "
            SELECT u.id, u.firstname, u.lastname, u.email, u.lastaccess, u.suspended,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
              FROM {user} u
              JOIN {cohort_members} cm ON cm.userid = u.id
             WHERE cm.cohortid = :cohortid AND u.deleted = 0
          ORDER BY u.lastname ASC, u.firstname ASC
        ";
        return $DB->get_records_sql($sqlmembers, ['cohortid' => $cohortid], $limitfrom, $limitnum);
    }

    /**
     * Get cohort KPI metrics.
     *
     * @return array KPI metrics.
     */
    public static function get_kpis(): array {
        $cached = \tool_management_console\cache_manager::get_kpi('cohort_kpis');
        if ($cached !== null) {
            return $cached;
        }

        global $DB;
        $sqlcohorts = "SELECT COUNT(id) FROM {cohort}";
        $totalcohorts = (int)$DB->count_records_sql($sqlcohorts);

        $sqlmembers = "SELECT COUNT(id) FROM {cohort_members}";
        $totalmembers = (int)$DB->count_records_sql($sqlmembers);

        $avgmembers = $totalcohorts > 0 ? round($totalmembers / $totalcohorts, 1) : 0;

        $sqlempty = "
            SELECT COUNT(c.id)
              FROM {cohort} c
             WHERE NOT EXISTS (SELECT 1 FROM {cohort_members} cm WHERE cm.cohortid = c.id)
        ";
        $emptycohorts = (int)$DB->count_records_sql($sqlempty);

        $sqlsynced = "
            SELECT COUNT(DISTINCT customint1)
              FROM {enrol}
             WHERE enrol = 'cohort'
        ";
        $syncedcourses = (int)$DB->count_records_sql($sqlsynced);

        $result = [
            'total_cohorts' => $totalcohorts,
            'total_members' => $totalmembers,
            'avg_members' => $avgmembers,
            'empty_cohorts' => $emptycohorts,
            'synced_courses' => $syncedcourses,
        ];

        \tool_management_console\cache_manager::set_kpi('cohort_kpis', $result);
        return $result;
    }
}
