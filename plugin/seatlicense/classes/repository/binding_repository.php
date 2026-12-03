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
 * Binding repository (SSOT for enrol_seatlicense_course, _user, _cohort).
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\repository;

/**
 * Repository owning course, direct-user, and cohort bindings for seat licenses.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class binding_repository {
    /**
     * Link a course to a license idempotently, updating enrolid if changed.
     *
     * @param int $licenseid License ID.
     * @param int $courseid Course ID.
     * @param int $enrolid Enrol instance ID in the course.
     * @return int Binding record ID.
     */
    public static function add_course(int $licenseid, int $courseid, int $enrolid = 0): int {
        global $DB;

        $existing = $DB->get_record('enrol_seatlicense_course', [
            'licenseid' => $licenseid,
            'courseid'  => $courseid,
        ]);
        if ($existing) {
            if ($enrolid > 0 && (int)$existing->enrolid !== $enrolid) {
                $DB->update_record('enrol_seatlicense_course', (object)[
                    'id'      => (int)$existing->id,
                    'enrolid' => $enrolid,
                ]);
            }
            return (int)$existing->id;
        }

        $record = (object)[
            'licenseid'   => $licenseid,
            'courseid'    => $courseid,
            'enrolid'     => $enrolid,
            'timecreated' => time(),
        ];
        return (int)$DB->insert_record('enrol_seatlicense_course', $record);
    }

    /**
     * Unlink a course from a license.
     *
     * @param int $licenseid License ID.
     * @param int $courseid Course ID.
     * @return bool True after removal.
     */
    public static function remove_course(int $licenseid, int $courseid): bool {
        global $DB;

        $DB->delete_records('enrol_seatlicense_course', [
            'licenseid' => $licenseid,
            'courseid'  => $courseid,
        ]);
        return true;
    }

    /**
     * Get courses linked to a license with course metadata.
     *
     * @param int $licenseid License ID.
     * @return array List of \stdClass course binding records.
     */
    public static function get_linked_courses(int $licenseid): array {
        $sql = "
            SELECT lc.id, lc.licenseid, lc.courseid, lc.enrolid, lc.timecreated,
                   c.fullname, c.shortname, c.visible, c.category,
                   COALESCE(cc.name, '') AS categoryname
              FROM {enrol_seatlicense_course} lc
              JOIN {course} c ON c.id = lc.courseid
         LEFT JOIN {course_categories} cc ON cc.id = c.category
             WHERE lc.licenseid = :licenseid
          ORDER BY c.fullname ASC, lc.id ASC
        ";

        $records = self::fetch_records_sql($sql, ['licenseid' => $licenseid]);
        $intfields = ['id', 'licenseid', 'courseid', 'enrolid', 'timecreated', 'visible', 'category'];
        return self::normalize_rows($records, $intfields);
    }

    /**
     * Get IDs of courses linked to a license.
     *
     * @param int $licenseid License ID.
     * @return int[] Course IDs.
     */
    public static function get_linked_course_ids(int $licenseid): array {
        global $DB;

        $ids = $DB->get_fieldset_select(
            'enrol_seatlicense_course',
            'courseid',
            'licenseid = :licenseid',
            ['licenseid' => $licenseid]
        );
        return self::map_int_list($ids);
    }

    /**
     * Get all licenses linked to a course along with course binding details.
     *
     * @param int $courseid Course ID.
     * @return array List of \stdClass license records with courseid, enrolid, and bindingid.
     */
    public static function get_licenses_for_course(int $courseid): array {
        $sql = "
            SELECT l.id, l.name, l.reference, l.licensetype, l.allocations,
                   l.validfrom, l.expiresafter, l.validlengthdays, l.cutoffdate,
                   l.status, l.usermodified, l.timecreated, l.timemodified,
                   lc.courseid, lc.enrolid, lc.id AS bindingid
              FROM {enrol_seatlicense} l
              JOIN {enrol_seatlicense_course} lc ON lc.licenseid = l.id
             WHERE lc.courseid = :courseid
          ORDER BY l.id ASC
        ";

        $records = self::fetch_records_sql($sql, ['courseid' => $courseid]);
        $intfields = [
            'id', 'licensetype', 'allocations', 'validfrom', 'expiresafter',
            'validlengthdays', 'cutoffdate', 'status', 'usermodified',
            'timecreated', 'timemodified', 'courseid', 'enrolid', 'bindingid',
        ];
        return self::normalize_rows($records, $intfields);
    }

    /**
     * Delete all course bindings referencing a deleted course.
     *
     * @param int $courseid Course ID.
     * @return void
     */
    public static function delete_by_course(int $courseid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_course', ['courseid' => $courseid]);
    }

    /**
     * Link a direct user to a license idempotently.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $allocatedby Actor user ID performing the assignment.
     * @return int Binding record ID.
     */
    public static function add_user(int $licenseid, int $userid, int $allocatedby = 0): int {
        global $DB;

        $existing = $DB->get_record('enrol_seatlicense_user', [
            'licenseid' => $licenseid,
            'userid'    => $userid,
        ]);
        if ($existing) {
            return (int)$existing->id;
        }

        $record = (object)[
            'licenseid'   => $licenseid,
            'userid'      => $userid,
            'allocatedby' => $allocatedby,
            'timecreated' => time(),
        ];
        return (int)$DB->insert_record('enrol_seatlicense_user', $record);
    }

    /**
     * Unlink a direct user from a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @return bool True after removal.
     */
    public static function remove_user(int $licenseid, int $userid): bool {
        global $DB;

        $DB->delete_records('enrol_seatlicense_user', [
            'licenseid' => $licenseid,
            'userid'    => $userid,
        ]);
        return true;
    }

    /**
     * Get direct users linked to a license with user profile attributes.
     *
     * @param int $licenseid License ID.
     * @return array List of \stdClass user binding records.
     */
    public static function get_linked_users(int $licenseid): array {
        $sql = "
            SELECT lu.id, lu.licenseid, lu.userid, lu.allocatedby, lu.timecreated,
                   u.username, u.firstname, u.lastname, u.email, u.suspended,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
              FROM {enrol_seatlicense_user} lu
              JOIN {user} u ON u.id = lu.userid
             WHERE lu.licenseid = :licenseid
               AND u.deleted = 0
          ORDER BY u.lastname ASC, u.firstname ASC, lu.id ASC
        ";

        $records = self::fetch_records_sql($sql, ['licenseid' => $licenseid]);
        $intfields = ['id', 'licenseid', 'userid', 'allocatedby', 'timecreated', 'suspended'];
        return self::normalize_rows($records, $intfields);
    }

    /**
     * Get IDs of users directly linked to a license.
     *
     * @param int $licenseid License ID.
     * @return int[] User IDs.
     */
    public static function get_linked_user_ids(int $licenseid): array {
        global $DB;

        $ids = $DB->get_fieldset_select(
            'enrol_seatlicense_user',
            'userid',
            'licenseid = :licenseid',
            ['licenseid' => $licenseid]
        );
        return self::map_int_list($ids);
    }

    /**
     * Check whether a direct user binding exists for a license and user.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @return bool True if direct user binding exists.
     */
    public static function has_direct_user_binding(int $licenseid, int $userid): bool {
        global $DB;

        return $DB->record_exists('enrol_seatlicense_user', [
            'licenseid' => $licenseid,
            'userid'    => $userid,
        ]);
    }

    /**
     * Delete all direct user bindings for a deleted user.
     *
     * @param int $userid User ID.
     * @return void
     */
    public static function delete_by_user(int $userid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_user', ['userid' => $userid]);
    }

    /**
     * Delete all direct user bindings belonging to any of the given user IDs.
     *
     * @param array $userids List of user IDs.
     * @return void
     */
    public static function delete_by_users(array $userids): void {
        global $DB;

        $inclause = self::build_positive_id_in_clause($userids);
        if ($inclause === null) {
            return;
        }

        [$insql, $params] = $inclause;
        $DB->delete_records_select('enrol_seatlicense_user', "userid {$insql}", $params);
    }

    /**
     * Delete all direct user bindings across the system context.
     *
     * @return void
     */
    public static function delete_all_users(): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_user');
    }

    /**
     * Anonymize actor references (allocatedby) on user and cohort bindings for given user IDs.
     *
     * @param array $userids List of actor user IDs.
     * @return void
     */
    public static function anonymize_actor_references(array $userids): void {
        global $DB;

        $inclause = self::build_positive_id_in_clause($userids);
        if ($inclause === null) {
            return;
        }

        [$insql, $params] = $inclause;
        $DB->set_field_select('enrol_seatlicense_user', 'allocatedby', 0, "allocatedby {$insql}", $params);
        $DB->set_field_select('enrol_seatlicense_cohort', 'allocatedby', 0, "allocatedby {$insql}", $params);
    }

    /**
     * Anonymize all actor references (allocatedby) on user and cohort bindings.
     *
     * @return void
     */
    public static function anonymize_all_actor_references(): void {
        global $DB;

        $DB->set_field('enrol_seatlicense_user', 'allocatedby', 0);
        $DB->set_field('enrol_seatlicense_cohort', 'allocatedby', 0);
    }

    /**
     * Link a cohort to a license idempotently.
     *
     * @param int $licenseid License ID.
     * @param int $cohortid Cohort ID.
     * @param int $allocatedby Actor user ID performing the assignment.
     * @return int Binding record ID.
     */
    public static function add_cohort(int $licenseid, int $cohortid, int $allocatedby = 0): int {
        global $DB;

        $existing = $DB->get_record('enrol_seatlicense_cohort', [
            'licenseid' => $licenseid,
            'cohortid'  => $cohortid,
        ]);
        if ($existing) {
            return (int)$existing->id;
        }

        $record = (object)[
            'licenseid'   => $licenseid,
            'cohortid'    => $cohortid,
            'allocatedby' => $allocatedby,
            'timecreated' => time(),
        ];
        return (int)$DB->insert_record('enrol_seatlicense_cohort', $record);
    }

    /**
     * Unlink a cohort from a license.
     *
     * @param int $licenseid License ID.
     * @param int $cohortid Cohort ID.
     * @return bool True after removal.
     */
    public static function remove_cohort(int $licenseid, int $cohortid): bool {
        global $DB;

        $DB->delete_records('enrol_seatlicense_cohort', [
            'licenseid' => $licenseid,
            'cohortid'  => $cohortid,
        ]);
        return true;
    }

    /**
     * Get cohorts linked to a license with cohort metadata and active member counts.
     *
     * @param int $licenseid License ID.
     * @return array List of \stdClass cohort binding records.
     */
    public static function get_linked_cohorts(int $licenseid): array {
        $sql = "
            SELECT lch.id, lch.licenseid, lch.cohortid, lch.allocatedby, lch.timecreated,
                   ch.name, ch.idnumber, ch.visible,
                   COALESCE(cm_cnt.memberscount, 0) AS memberscount
              FROM {enrol_seatlicense_cohort} lch
              JOIN {cohort} ch ON ch.id = lch.cohortid
         LEFT JOIN (
                   SELECT cm.cohortid, COUNT(DISTINCT cm.userid) AS memberscount
                     FROM {cohort_members} cm
                     JOIN {user} u ON u.id = cm.userid AND u.deleted = 0
                 GROUP BY cm.cohortid
              ) cm_cnt ON cm_cnt.cohortid = lch.cohortid
             WHERE lch.licenseid = :licenseid
          ORDER BY ch.name ASC, lch.id ASC
        ";

        $records = self::fetch_records_sql($sql, ['licenseid' => $licenseid]);
        $intfields = [
            'id', 'licenseid', 'cohortid', 'allocatedby',
            'timecreated', 'visible', 'memberscount',
        ];
        return self::normalize_rows($records, $intfields);
    }

    /**
     * Get IDs of cohorts linked to a license.
     *
     * @param int $licenseid License ID.
     * @return int[] Cohort IDs.
     */
    public static function get_linked_cohort_ids(int $licenseid): array {
        global $DB;

        $ids = $DB->get_fieldset_select(
            'enrol_seatlicense_cohort',
            'cohortid',
            'licenseid = :licenseid',
            ['licenseid' => $licenseid]
        );
        return self::map_int_list($ids);
    }

    /**
     * Get all licenses linked to a cohort along with cohort binding details.
     *
     * @param int $cohortid Cohort ID.
     * @return array List of \stdClass license records with cohortid, allocatedby, and bindingid.
     */
    public static function get_licenses_for_cohort(int $cohortid): array {
        $sql = "
            SELECT l.id, l.name, l.reference, l.licensetype, l.allocations,
                   l.validfrom, l.expiresafter, l.validlengthdays, l.cutoffdate,
                   l.status, l.usermodified, l.timecreated, l.timemodified,
                   lch.cohortid, lch.allocatedby, lch.id AS bindingid
              FROM {enrol_seatlicense} l
              JOIN {enrol_seatlicense_cohort} lch ON lch.licenseid = l.id
             WHERE lch.cohortid = :cohortid
          ORDER BY l.id ASC
        ";

        $records = self::fetch_records_sql($sql, ['cohortid' => $cohortid]);
        $intfields = [
            'id', 'licensetype', 'allocations', 'validfrom', 'expiresafter',
            'validlengthdays', 'cutoffdate', 'status', 'usermodified',
            'timecreated', 'timemodified', 'cohortid', 'allocatedby', 'bindingid',
        ];
        return self::normalize_rows($records, $intfields);
    }

    /**
     * Get non-deleted user IDs belonging to a cohort.
     *
     * @param int $cohortid Cohort ID.
     * @return int[] User IDs.
     */
    public static function get_cohort_member_ids(int $cohortid): array {
        $sql = "
            SELECT DISTINCT cm.userid
              FROM {cohort_members} cm
              JOIN {user} u ON u.id = cm.userid
             WHERE cm.cohortid = :cohortid
               AND u.deleted = 0
          ORDER BY cm.userid ASC
        ";

        $records = self::fetch_records_sql($sql, ['cohortid' => $cohortid]);
        $ids = [];
        foreach ($records as $record) {
            $ids[] = (int)$record->userid;
        }
        return $ids;
    }

    /**
     * Find another cohort linked to the license that still contains the user.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $excludecohortid Cohort ID being removed/excluded.
     * @return int|null Another linked cohort ID or null if none exists.
     */
    public static function get_user_other_linked_cohort_id(
        int $licenseid,
        int $userid,
        int $excludecohortid
    ): ?int {
        $sql = "
            SELECT lch.cohortid
              FROM {enrol_seatlicense_cohort} lch
              JOIN {cohort_members} cm ON cm.cohortid = lch.cohortid
             WHERE lch.licenseid = :licenseid
               AND cm.userid = :userid
               AND lch.cohortid <> :excludecohortid
          ORDER BY lch.id ASC
        ";

        $records = self::fetch_records_sql($sql, [
            'licenseid'       => $licenseid,
            'userid'          => $userid,
            'excludecohortid' => $excludecohortid,
        ], 0, 1);

        if (empty($records)) {
            return null;
        }

        $first = reset($records);
        return (int)$first->cohortid;
    }

    /**
     * Delete all cohort bindings referencing a deleted cohort.
     *
     * @param int $cohortid Cohort ID.
     * @return void
     */
    public static function delete_by_cohort(int $cohortid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_cohort', ['cohortid' => $cohortid]);
    }

    /**
     * Delete all course, user, and cohort bindings owned by a license.
     *
     * @param int $licenseid License ID.
     * @return void
     */
    public static function delete_all_for_license(int $licenseid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_course', ['licenseid' => $licenseid]);
        $DB->delete_records('enrol_seatlicense_user', ['licenseid' => $licenseid]);
        $DB->delete_records('enrol_seatlicense_cohort', ['licenseid' => $licenseid]);
    }

    /**
     * Execute a parameterized SQL query returning records.
     *
     * @param string $sql SQL query string.
     * @param array $params Named SQL parameters.
     * @param int $limitfrom Query offset.
     * @param int $limitnum Query limit.
     * @return array Database records.
     */
    private static function fetch_records_sql(
        string $sql,
        array $params = [],
        int $limitfrom = 0,
        int $limitnum = 0
    ): array {
        global $DB;

        return $DB->get_records_sql($sql, $params, $limitfrom, $limitnum);
    }

    /**
     * Normalize integer properties across a list of records and re-index sequentially.
     *
     * @param array $records Raw SQL records.
     * @param array $intfields Property names to cast to int.
     * @return array Normalized list of \stdClass objects.
     */
    private static function normalize_rows(array $records, array $intfields): array {
        $items = [];
        foreach ($records as $record) {
            $items[] = self::cast_int_fields($record, $intfields);
        }
        return $items;
    }

    /**
     * Cast specified integer fields on a single record object.
     *
     * @param \stdClass $record Database record object.
     * @param array $intfields Property names to cast to int.
     * @return \stdClass Record with normalized integer properties.
     */
    private static function cast_int_fields(\stdClass $record, array $intfields): \stdClass {
        foreach ($intfields as $field) {
            if (property_exists($record, $field)) {
                $record->$field = (int)$record->$field;
            }
        }
        return $record;
    }

    /**
     * Convert a fieldset result into sorted unique integer IDs.
     *
     * @param array $values Raw fieldset values.
     * @return int[] Normalized integer list.
     */
    private static function map_int_list(array $values): array {
        $result = array_values(array_unique(array_map('intval', $values)));
        sort($result);
        return $result;
    }

    /**
     * Build a parameterized SQL IN clause from positive integer IDs, or null if empty.
     *
     * @param array $values Raw ID values.
     * @return array|null Tuple of [$insql, $params] or null when no positive IDs exist.
     */
    private static function build_positive_id_in_clause(array $values): ?array {
        global $DB;

        $cleanids = array_values(array_unique(array_filter(
            array_map('intval', $values),
            static fn(int $id): bool => $id > 0
        )));
        if (empty($cleanids)) {
            return null;
        }

        return $DB->get_in_or_equal($cleanids, SQL_PARAMS_NAMED);
    }
}
