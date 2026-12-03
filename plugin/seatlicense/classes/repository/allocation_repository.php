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
 * Allocation repository (SSOT for enrol_seatlicense_alloc).
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\repository;

/**
 * Repository owning per-course seat allocation lifecycle and holder usage queries.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class allocation_repository {
    /** @var string Allocation state when user is eligible but has not confirmed the course yet. */
    public const STATE_ALLOCATED = 'allocated';

    /** @var string Allocation state when user confirmed the course and holds an active enrolment. */
    public const STATE_IN_USE = 'in_use';

    /** @var string Allocation state when seat validity or activation window expired. */
    public const STATE_EXPIRED = 'expired';

    /** @var string Allocation state when pending eligibility or reusable seat was revoked. */
    public const STATE_REVOKED = 'revoked';

    /** @var string Direct user binding allocation source. */
    public const SOURCE_USER = 'user';

    /** @var string Cohort binding allocation source. */
    public const SOURCE_COHORT = 'cohort';

    /**
     * Create or reactivate a pending ('allocated') row without overwriting active or expired usage.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @param string $allocsource Source ('user'|'cohort').
     * @param int|null $cohortid Cohort ID when source is cohort, null otherwise.
     * @param int $now Current Unix timestamp.
     * @return string Outcome status: 'created', 'reactivated', or 'unchanged'.
     */
    public static function upsert_pending(
        int $licenseid,
        int $userid,
        int $courseid,
        string $allocsource,
        ?int $cohortid,
        int $now
    ): string {
        [$source, $resolvedcohort] = self::normalize_source_and_cohort($allocsource, $cohortid);
        $existing = self::get_by_key($licenseid, $userid, $courseid);

        if ($existing === null) {
            return self::insert_pending($licenseid, $userid, $courseid, $source, $resolvedcohort, $now);
        }
        if ($existing->state === self::STATE_IN_USE || $existing->state === self::STATE_EXPIRED) {
            return 'unchanged';
        }
        if ($existing->state === self::STATE_REVOKED) {
            return self::reactivate_revoked($existing, $source, $resolvedcohort, $now);
        }

        return self::update_pending_source($existing, $source, $resolvedcohort, $now);
    }

    /**
     * Get an allocation record by ID or null if missing.
     *
     * @param int $id Allocation ID.
     * @return \stdClass|null Allocation record or null.
     */
    public static function get_by_id(int $id): ?\stdClass {
        global $DB;

        $record = $DB->get_record('enrol_seatlicense_alloc', ['id' => $id]);
        return $record ? $record : null;
    }

    /**
     * Get an allocation record by unique key (licenseid, userid, courseid).
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @return \stdClass|null Allocation record or null.
     */
    public static function get_by_key(int $licenseid, int $userid, int $courseid): ?\stdClass {
        global $DB;

        $record = $DB->get_record('enrol_seatlicense_alloc', [
            'licenseid' => $licenseid,
            'userid'    => $userid,
            'courseid'  => $courseid,
        ]);
        return $record ? $record : null;
    }

    /**
     * Find pending ('allocated') rows for a user and course ordered by seat-reuse priority then earliest expiry.
     *
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @return array List of \stdClass allocation records enriched with parent license metadata.
     */
    public static function find_eligible_for_user_course(int $userid, int $courseid): array {
        $sql = "
            SELECT a.id, a.licenseid, a.userid, a.courseid, a.cohortid, a.allocsource,
                   a.state, a.userenrolmentid, a.timeallocated, a.timestarted,
                   a.timeexpires, a.timeended, a.timemodified,
                   l.name AS licensename, l.reference AS licensereference,
                   l.licensetype, l.allocations, l.validfrom, l.expiresafter,
                   l.validlengthdays, l.cutoffdate, l.status AS licensestatus,
                   COALESCE(lc.enrolid, 0) AS enrolid,
                   CASE
                       WHEN EXISTS (
                           SELECT 1
                             FROM {enrol_seatlicense_alloc} a_use
                            WHERE a_use.licenseid = a.licenseid
                              AND a_use.userid = a.userid
                              AND a_use.state = :inuse
                       ) THEN 0
                       ELSE 1
                   END AS seatpriority
              FROM {enrol_seatlicense_alloc} a
              JOIN {enrol_seatlicense} l ON l.id = a.licenseid
         LEFT JOIN {enrol_seatlicense_course} lc
                ON lc.licenseid = a.licenseid
               AND lc.courseid = a.courseid
             WHERE a.userid = :userid
               AND a.courseid = :courseid
               AND a.state = :allocstate
               AND l.status = :activestatus
          ORDER BY seatpriority ASC,
                   CASE WHEN l.expiresafter > 0 THEN 0 ELSE 1 END ASC,
                   l.expiresafter ASC,
                   l.id ASC,
                   a.id ASC
        ";

        $records = self::fetch_records_sql($sql, [
            'inuse'        => self::STATE_IN_USE,
            'userid'       => $userid,
            'courseid'     => $courseid,
            'allocstate'   => self::STATE_ALLOCATED,
            'activestatus' => 1,
        ]);

        return array_values($records);
    }

    /**
     * Check whether a user already holds an active or consumed seat in a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $licensetype License type (0=Standard, 1=Reusable).
     * @return bool True if user already occupies or consumed a seat on this license.
     */
    public static function user_has_active_or_consumed_seat(
        int $licenseid,
        int $userid,
        int $licensetype
    ): bool {
        global $DB;

        if ($licensetype === 1) {
            return $DB->record_exists('enrol_seatlicense_alloc', [
                'licenseid' => $licenseid,
                'userid'    => $userid,
                'state'     => self::STATE_IN_USE,
            ]);
        }

        return $DB->record_exists_select(
            'enrol_seatlicense_alloc',
            'licenseid = :licenseid AND userid = :userid AND state IN (:inuse, :expired)',
            [
                'licenseid' => $licenseid,
                'userid'    => $userid,
                'inuse'     => self::STATE_IN_USE,
                'expired'   => self::STATE_EXPIRED,
            ]
        );
    }

    /**
     * Get the earliest activation timestamp of a user's active seat on a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @return int Earliest timestarted (> 0) or 0 if no active seat exists.
     */
    public static function get_user_seat_start_time(int $licenseid, int $userid): int {
        global $DB;

        $sql = "
            SELECT MIN(timestarted) AS mintimestarted
              FROM {enrol_seatlicense_alloc}
             WHERE licenseid = :licenseid
               AND userid = :userid
               AND state = :inuse
               AND timestarted > 0
        ";

        $val = $DB->get_field_sql($sql, [
            'licenseid' => $licenseid,
            'userid'    => $userid,
            'inuse'     => self::STATE_IN_USE,
        ]);

        return $val ? (int)$val : 0;
    }

    /**
     * Transition an allocation row to 'in_use' upon explicit course confirmation.
     *
     * @param int $allocid Allocation ID.
     * @param int $userenrolmentid Moodle user_enrolments.id created for this course.
     * @param int $timestarted Seat start timestamp.
     * @param int $timeexpires Seat expiration timestamp (0 if none).
     * @param int $now Current Unix timestamp.
     * @return bool True on update, false if allocation ID is invalid.
     */
    public static function mark_in_use(
        int $allocid,
        int $userenrolmentid,
        int $timestarted,
        int $timeexpires,
        int $now
    ): bool {
        if ($allocid <= 0) {
            return false;
        }

        $update = (object)[
            'id'              => $allocid,
            'state'           => self::STATE_IN_USE,
            'userenrolmentid' => $userenrolmentid,
            'timestarted'     => $timestarted,
            'timeexpires'     => $timeexpires,
            'timeended'       => 0,
            'timemodified'    => $now,
        ];
        return self::update_allocation($update);
    }

    /**
     * Transition an allocation row to 'revoked'.
     *
     * @param int $allocid Allocation ID.
     * @param int $now Current Unix timestamp.
     * @return bool True on update, false if allocation ID is invalid.
     */
    public static function mark_revoked(int $allocid, int $now): bool {
        if ($allocid <= 0) {
            return false;
        }

        $update = (object)[
            'id'           => $allocid,
            'state'        => self::STATE_REVOKED,
            'timeended'    => $now,
            'timemodified' => $now,
        ];
        return self::update_allocation($update);
    }

    /**
     * Revoke all unconfirmed ('allocated') rows for a user within a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $now Current Unix timestamp.
     * @return int Number of allocation rows revoked.
     */
    public static function revoke_pending_for_user_license(int $licenseid, int $userid, int $now): int {
        return self::revoke_pending_where(
            'licenseid = :licenseid AND userid = :userid AND state = :allocstate',
            [
                'licenseid'  => $licenseid,
                'userid'     => $userid,
                'allocstate' => self::STATE_ALLOCATED,
            ],
            $now
        );
    }

    /**
     * Revoke all unconfirmed ('allocated') rows for a course within a license.
     *
     * @param int $licenseid License ID.
     * @param int $courseid Course ID.
     * @param int $now Current Unix timestamp.
     * @return int Number of allocation rows revoked.
     */
    public static function revoke_pending_for_course_license(int $licenseid, int $courseid, int $now): int {
        return self::revoke_pending_where(
            'licenseid = :licenseid AND courseid = :courseid AND state = :allocstate',
            [
                'licenseid'  => $licenseid,
                'courseid'   => $courseid,
                'allocstate' => self::STATE_ALLOCATED,
            ],
            $now
        );
    }

    /**
     * Get all active ('in_use') allocation rows for a user in a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @return array List of \stdClass allocation records.
     */
    public static function get_user_active_allocations(int $licenseid, int $userid): array {
        global $DB;

        $records = $DB->get_records(
            'enrol_seatlicense_alloc',
            [
                'licenseid' => $licenseid,
                'userid'    => $userid,
                'state'     => self::STATE_IN_USE,
            ],
            'id ASC'
        );
        return array_values($records);
    }

    /**
     * Get allocations due for expiration (active past timeexpires/cutoffdate or pending past expiresafter).
     *
     * @param int $now Reference Unix timestamp.
     * @return array List of due \stdClass allocation records with license metadata.
     */
    public static function get_due_expirations(int $now): array {
        $sql = "
            SELECT a.id, a.licenseid, a.userid, a.courseid, a.cohortid, a.allocsource,
                   a.state, a.userenrolmentid, a.timeallocated, a.timestarted,
                   a.timeexpires, a.timeended, a.timemodified,
                   l.licensetype, l.name AS licensename, l.cutoffdate, l.expiresafter
              FROM {enrol_seatlicense_alloc} a
              JOIN {enrol_seatlicense} l ON l.id = a.licenseid
             WHERE (
                       a.state = :inuse
                       AND (
                           (a.timeexpires > 0 AND a.timeexpires <= :now1)
                           OR (l.cutoffdate > 0 AND l.cutoffdate <= :now2)
                       )
                   )
                OR (
                       a.state = :allocated
                       AND l.expiresafter > 0
                       AND l.expiresafter <= :now3
                   )
          ORDER BY a.id ASC
        ";

        $records = self::fetch_records_sql($sql, [
            'inuse'     => self::STATE_IN_USE,
            'allocated' => self::STATE_ALLOCATED,
            'now1'      => $now,
            'now2'      => $now,
            'now3'      => $now,
        ]);
        return array_values($records);
    }

    /**
     * Transition an allocation row to 'expired'.
     *
     * @param int $allocid Allocation ID.
     * @param int $now Current Unix timestamp.
     * @return bool True on update, false if allocation ID is invalid.
     */
    public static function mark_expired(int $allocid, int $now): bool {
        if ($allocid <= 0) {
            return false;
        }

        $update = (object)[
            'id'           => $allocid,
            'state'        => self::STATE_EXPIRED,
            'timeended'    => $now,
            'timemodified' => $now,
        ];
        return self::update_allocation($update);
    }

    /**
     * Check whether a license has any active ('in_use') or consumed ('expired') seat allocations.
     *
     * @param int $licenseid License ID.
     * @return bool True if deletion must be prevented.
     */
    public static function has_any_in_use_or_consumed(int $licenseid): bool {
        global $DB;

        return $DB->record_exists_select(
            'enrol_seatlicense_alloc',
            'licenseid = :licenseid AND state IN (:inuse, :expired)',
            [
                'licenseid' => $licenseid,
                'inuse'     => self::STATE_IN_USE,
                'expired'   => self::STATE_EXPIRED,
            ]
        );
    }

    /**
     * Get paginated seat holders for a license grouped by user with courses, completion progress, origin, and seat state.
     *
     * @param int $licenseid License ID.
     * @param int $page Zero-based page index.
     * @param int $perpage Page size (0 returns all matching holders).
     * @param string $seatstate Filter by holder seat state ('in_use'|'pending'|'expired'|'revoked'|'').
     * @param int $courseid Filter holders linked to a specific course ID (0 for all).
     * @param int $cohortid Filter holders linked via a specific cohort ID (0 for all).
     * @param string $allocsource Filter by allocation source ('user'|'cohort'|'').
     * @param string $search Filter by user name, username, or email.
     * @return array Array with keys 'items' (SeatHolderUsageRow[]) and 'total' (int).
     */
    public static function get_seat_holders_paginated(
        int $licenseid,
        int $page = 0,
        int $perpage = 20,
        string $seatstate = '',
        int $courseid = 0,
        int $cohortid = 0,
        string $allocsource = '',
        string $search = ''
    ): array {
        global $DB;

        [$existssql, $existsparams] = self::build_holder_filters($courseid, $cohortid, $allocsource);
        [$outerwhere, $outerparams] = self::build_holder_outer_where($seatstate, $search);

        $holdersummarysql = "
            SELECT a.userid,
                   MAX(CASE WHEN a.state = :s_inuse THEN 1 ELSE 0 END) AS has_in_use,
                   MAX(CASE WHEN a.state = :s_expired THEN 1 ELSE 0 END) AS has_expired,
                   MAX(CASE WHEN a.state = :s_alloc THEN 1 ELSE 0 END) AS has_allocated,
                   MAX(CASE WHEN a.allocsource = :src_user THEN 1 ELSE 0 END) AS has_direct_source,
                   MIN(CASE WHEN a.timestarted > 0 THEN a.timestarted ELSE NULL END) AS firststarted,
                   MAX(a.timeexpires) AS maxexpires,
                   MIN(CASE WHEN a.timeallocated > 0 THEN a.timeallocated ELSE NULL END) AS firstallocated
              FROM {enrol_seatlicense_alloc} a
             WHERE a.licenseid = :licenseid{$existssql}
          GROUP BY a.userid
        ";

        $params = array_merge([
            's_inuse'   => self::STATE_IN_USE,
            's_expired' => self::STATE_EXPIRED,
            's_alloc'   => self::STATE_ALLOCATED,
            'src_user'  => self::SOURCE_USER,
            'licenseid' => $licenseid,
        ], $existsparams, $outerparams);

        $countsql = "
            SELECT COUNT(hs.userid)
              FROM ({$holdersummarysql}) hs
              JOIN {user} u ON u.id = hs.userid
             WHERE u.deleted = 0{$outerwhere}
        ";
        $total = (int)$DB->count_records_sql($countsql, $params);
        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        $holdersql = "
            SELECT u.id AS userid, u.username, u.firstname, u.lastname, u.email,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                   hs.has_in_use, hs.has_expired, hs.has_allocated, hs.has_direct_source,
                   hs.firststarted, hs.maxexpires, hs.firstallocated
              FROM ({$holdersummarysql}) hs
              JOIN {user} u ON u.id = hs.userid
             WHERE u.deleted = 0{$outerwhere}
          ORDER BY u.lastname ASC, u.firstname ASC, u.id ASC
        ";

        $safepage = max(0, $page);
        $safeperpage = max(0, $perpage);
        $limitfrom = $safeperpage > 0 ? $safepage * $safeperpage : 0;
        $holders = self::fetch_records_sql($holdersql, $params, $limitfrom, $safeperpage);

        if (empty($holders)) {
            return ['items' => [], 'total' => $total];
        }

        $userids = array_map('intval', array_keys($holders));
        $coursesbyuser = self::fetch_holder_courses_by_user($licenseid, $userids);

        $items = [];
        foreach ($holders as $holder) {
            $uid = (int)$holder->userid;
            $usercourses = $coursesbyuser[$uid] ?? [];
            $items[] = self::assemble_seat_holder_row($holder, $usercourses);
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Delete all allocation records owned by a license.
     *
     * @param int $licenseid License ID.
     * @return void
     */
    public static function delete_by_license(int $licenseid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_alloc', ['licenseid' => $licenseid]);
    }

    /**
     * Delete all allocation records referencing a deleted course.
     *
     * @param int $courseid Course ID.
     * @return void
     */
    public static function delete_by_course(int $courseid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_alloc', ['courseid' => $courseid]);
    }

    /**
     * Delete all allocation records referencing a deleted user.
     *
     * @param int $userid User ID.
     * @return void
     */
    public static function delete_by_user(int $userid): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_alloc', ['userid' => $userid]);
    }

    /**
     * Delete all allocation records belonging to any of the given user IDs.
     *
     * @param array $userids List of user IDs.
     * @return void
     */
    public static function delete_by_users(array $userids): void {
        global $DB;

        $cleanids = array_values(array_unique(array_filter(
            array_map('intval', $userids),
            static fn(int $id): bool => $id > 0
        )));
        if (empty($cleanids)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($cleanids, SQL_PARAMS_NAMED);
        $DB->delete_records_select('enrol_seatlicense_alloc', "userid {$insql}", $params);
    }

    /**
     * Delete all allocation records across the system context.
     *
     * @return void
     */
    public static function delete_all(): void {
        global $DB;

        $DB->delete_records('enrol_seatlicense_alloc');
    }

    /**
     * Normalize allocation source and cohort ID consistently.
     *
     * @param string $allocsource Requested source string.
     * @param int|null $cohortid Cohort ID if cohort-sourced.
     * @return array Tuple of [$normalizedsource, $normalizedcohortid].
     */
    private static function normalize_source_and_cohort(string $allocsource, ?int $cohortid): array {
        if ($allocsource === self::SOURCE_COHORT) {
            $cleanid = ($cohortid !== null && $cohortid > 0) ? $cohortid : null;
            return [self::SOURCE_COHORT, $cleanid];
        }

        return [self::SOURCE_USER, null];
    }

    /**
     * Insert a fresh pending allocation record.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @param string $source Normalized source.
     * @param int|null $cohortid Normalized cohort ID.
     * @param int $now Current Unix timestamp.
     * @return string Outcome 'created'.
     */
    private static function insert_pending(
        int $licenseid,
        int $userid,
        int $courseid,
        string $source,
        ?int $cohortid,
        int $now
    ): string {
        global $DB;

        $record = (object)[
            'licenseid'       => $licenseid,
            'userid'          => $userid,
            'courseid'        => $courseid,
            'cohortid'        => $cohortid,
            'allocsource'     => $source,
            'state'           => self::STATE_ALLOCATED,
            'userenrolmentid' => null,
            'timeallocated'   => $now,
            'timestarted'     => 0,
            'timeexpires'     => 0,
            'timeended'       => 0,
            'timemodified'    => $now,
        ];
        $DB->insert_record('enrol_seatlicense_alloc', $record);
        return 'created';
    }

    /**
     * Reactivate a previously revoked allocation back into 'allocated' pending state.
     *
     * @param \stdClass $existing Existing allocation record.
     * @param string $source Normalized source.
     * @param int|null $cohortid Normalized cohort ID.
     * @param int $now Current Unix timestamp.
     * @return string Outcome 'reactivated'.
     */
    private static function reactivate_revoked(
        \stdClass $existing,
        string $source,
        ?int $cohortid,
        int $now
    ): string {
        $update = (object)[
            'id'              => (int)$existing->id,
            'cohortid'        => $cohortid,
            'allocsource'     => $source,
            'state'           => self::STATE_ALLOCATED,
            'userenrolmentid' => null,
            'timeallocated'   => $now,
            'timestarted'     => 0,
            'timeexpires'     => 0,
            'timeended'       => 0,
            'timemodified'    => $now,
        ];
        self::update_allocation($update);
        return 'reactivated';
    }

    /**
     * Refresh source metadata on an already-pending allocation while preserving user precedence.
     *
     * @param \stdClass $existing Existing allocation record.
     * @param string $source Incoming normalized source.
     * @param int|null $cohortid Incoming normalized cohort ID.
     * @param int $now Current Unix timestamp.
     * @return string Outcome 'unchanged'.
     */
    private static function update_pending_source(
        \stdClass $existing,
        string $source,
        ?int $cohortid,
        int $now
    ): string {
        $existingcohort = $existing->cohortid !== null ? (int)$existing->cohortid : null;
        if ($existing->allocsource === self::SOURCE_USER && $source === self::SOURCE_COHORT) {
            return 'unchanged';
        }

        $same = ($existing->allocsource === $source)
            && ($existingcohort === $cohortid)
            && ($existing->userenrolmentid === null);
        if ($same) {
            return 'unchanged';
        }

        $update = (object)[
            'id'              => (int)$existing->id,
            'cohortid'        => $cohortid,
            'allocsource'     => $source,
            'userenrolmentid' => null,
            'timemodified'    => $now,
        ];
        self::update_allocation($update);
        return 'unchanged';
    }

    /**
     * Persist an allocation record change to enrol_seatlicense_alloc.
     *
     * @param \stdClass $update Record with id and fields to update.
     * @return bool True on success.
     */
    private static function update_allocation(\stdClass $update): bool {
        global $DB;

        if (empty($update->id) || (int)$update->id <= 0) {
            return false;
        }
        $DB->update_record('enrol_seatlicense_alloc', $update);
        return true;
    }

    /**
     * Revoke matching pending allocation rows and return affected count.
     *
     * @param string $where Parameterized WHERE clause.
     * @param array $params Named SQL parameters for WHERE clause.
     * @param int $now Current Unix timestamp.
     * @return int Number of allocation rows revoked.
     */
    private static function revoke_pending_where(string $where, array $params, int $now): int {
        global $DB;

        $ids = $DB->get_fieldset_select('enrol_seatlicense_alloc', 'id', $where, $params);
        if (empty($ids)) {
            return 0;
        }

        $cleanids = array_values(array_map('intval', $ids));
        [$insql, $inparams] = $DB->get_in_or_equal($cleanids, SQL_PARAMS_NAMED, 'aid');
        $sql = "UPDATE {enrol_seatlicense_alloc}
                   SET state = :revokedstate,
                       timeended = :timeended,
                       timemodified = :timemodified
                 WHERE id {$insql}";

        $execparams = array_merge($inparams, [
            'revokedstate' => self::STATE_REVOKED,
            'timeended'    => $now,
            'timemodified' => $now,
        ]);
        $DB->execute($sql, $execparams);

        return count($cleanids);
    }

    /**
     * Build EXISTS filter fragments for holder eligibility criteria.
     *
     * @param int $courseid Course ID filter.
     * @param int $cohortid Cohort ID filter.
     * @param string $allocsource Source filter.
     * @return array Tuple of [$sqlfragment, $params].
     */
    private static function build_holder_filters(int $courseid, int $cohortid, string $allocsource): array {
        $clauses = [];
        $params = [];

        if ($courseid > 0) {
            $clauses[] = 'af.courseid = :f_courseid';
            $params['f_courseid'] = $courseid;
        }
        if ($cohortid > 0) {
            $clauses[] = 'af.cohortid = :f_cohortid';
            $params['f_cohortid'] = $cohortid;
        }
        if ($allocsource === self::SOURCE_USER || $allocsource === self::SOURCE_COHORT) {
            $clauses[] = 'af.allocsource = :f_allocsource';
            $params['f_allocsource'] = $allocsource;
        }
        if (empty($clauses)) {
            return ['', []];
        }

        $joined = implode(' AND ', $clauses);
        $sql = " AND EXISTS (
            SELECT 1
              FROM {enrol_seatlicense_alloc} af
             WHERE af.licenseid = a.licenseid
               AND af.userid = a.userid
               AND {$joined}
        )";
        return [$sql, $params];
    }

    /**
     * Build outer WHERE filters for holder seat state and user search.
     *
     * @param string $seatstate Requested seat state filter.
     * @param string $search Search term for user name/username/email.
     * @return array Tuple of [$wherefragment, $params].
     */
    private static function build_holder_outer_where(string $seatstate, string $search): array {
        global $DB;

        $where = self::resolve_seat_state_filter($seatstate);
        $params = [];

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $likevalue = '%' . $DB->sql_like_escape($trimmed) . '%';
            $fullnameexpr = $DB->sql_fullname('u.firstname', 'u.lastname');
            $where .= ' AND ('
                . $DB->sql_like('u.firstname', ':s_fn', false, false) . ' OR '
                . $DB->sql_like('u.lastname', ':s_ln', false, false) . ' OR '
                . $DB->sql_like($fullnameexpr, ':s_full', false, false) . ' OR '
                . $DB->sql_like('u.email', ':s_email', false, false) . ' OR '
                . $DB->sql_like('u.username', ':s_uname', false, false) . ')';
            $params['s_fn'] = $likevalue;
            $params['s_ln'] = $likevalue;
            $params['s_full'] = $likevalue;
            $params['s_email'] = $likevalue;
            $params['s_uname'] = $likevalue;
        }

        return [$where, $params];
    }

    /**
     * Map seat state filter label to SQL condition on holder summary flags.
     *
     * @param string $seatstate Filter value.
     * @return string SQL AND fragment or empty string.
     */
    private static function resolve_seat_state_filter(string $seatstate): string {
        $normalized = strtolower(trim($seatstate));
        if ($normalized === self::STATE_IN_USE) {
            return ' AND hs.has_in_use = 1';
        }
        if ($normalized === self::STATE_EXPIRED) {
            return ' AND hs.has_in_use = 0 AND hs.has_expired = 1';
        }
        if ($normalized === 'pending' || $normalized === self::STATE_ALLOCATED) {
            return ' AND hs.has_in_use = 0 AND hs.has_expired = 0 AND hs.has_allocated = 1';
        }
        if ($normalized === self::STATE_REVOKED) {
            return ' AND hs.has_in_use = 0 AND hs.has_expired = 0 AND hs.has_allocated = 0';
        }
        return '';
    }

    /**
     * Batch-fetch course allocations and completion progress grouped by user ID.
     *
     * @param int $licenseid License ID.
     * @param int[] $userids Page user IDs.
     * @return array Map of userid => \stdClass[] course usage rows.
     */
    private static function fetch_holder_courses_by_user(int $licenseid, array $userids): array {
        global $DB;

        [$inusersql1, $inparams1] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u1');
        [$inusersql2, $inparams2] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u2');
        [$inusersql3, $inparams3] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u3');

        $sql = "
            SELECT a.id AS allocid, a.licenseid, a.userid, a.courseid,
                   a.cohortid, a.allocsource, a.state, a.userenrolmentid,
                   a.timeallocated, a.timestarted, a.timeexpires, a.timeended, a.timemodified,
                   c.fullname AS coursename, c.shortname,
                   COALESCE(ch.name, '') AS cohortname,
                   COALESCE(cc_usr.timecompleted, 0) AS timecompleted,
                   COALESCE(cm_tot.total_cm, 0) AS totalactivities,
                   COALESCE(cm_usr.done_cm, 0) AS completedactivities
              FROM {enrol_seatlicense_alloc} a
              JOIN {course} c ON c.id = a.courseid
         LEFT JOIN {cohort} ch ON ch.id = a.cohortid
         LEFT JOIN (
                   SELECT ccmp.course AS courseid, ccmp.userid, MAX(ccmp.timecompleted) AS timecompleted
                     FROM {course_completions} ccmp
                    WHERE ccmp.timecompleted > 0
                      AND ccmp.userid {$inusersql1}
                 GROUP BY ccmp.course, ccmp.userid
              ) cc_usr ON cc_usr.courseid = a.courseid AND cc_usr.userid = a.userid
         LEFT JOIN (
                   SELECT cm.course AS courseid, COUNT(cm.id) AS total_cm
                     FROM {course} c_cm
                     JOIN {course_modules} cm ON cm.course = c_cm.id
                    WHERE c_cm.enablecompletion = 1
                      AND cm.completion > 0
                      AND cm.deletioninprogress = 0
                 GROUP BY cm.course
              ) cm_tot ON cm_tot.courseid = a.courseid
         LEFT JOIN (
                   SELECT cm2.course AS courseid, cmc.userid, COUNT(DISTINCT cmc.coursemoduleid) AS done_cm
                     FROM {course} c_cm2
                     JOIN {course_modules} cm2 ON cm2.course = c_cm2.id
                     JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm2.id
                    WHERE c_cm2.enablecompletion = 1
                      AND cm2.completion > 0
                      AND cm2.deletioninprogress = 0
                      AND cmc.completionstate IN (1, 2)
                      AND cmc.userid {$inusersql2}
                 GROUP BY cm2.course, cmc.userid
              ) cm_usr ON cm_usr.courseid = a.courseid AND cm_usr.userid = a.userid
             WHERE a.licenseid = :licenseid
               AND a.userid {$inusersql3}
          ORDER BY c.fullname ASC, a.id ASC
        ";

        $params = array_merge(['licenseid' => $licenseid], $inparams1, $inparams2, $inparams3);
        $records = self::fetch_records_sql($sql, $params);

        $grouped = [];
        foreach ($records as $record) {
            $uid = (int)$record->userid;
            $grouped[$uid][] = self::format_course_usage_row($record);
        }

        return $grouped;
    }

    /**
     * Format a single course allocation row including computed activity completion progress.
     *
     * @param \stdClass $row Raw course allocation + completion record.
     * @return \stdClass Formatted course usage record.
     */
    private static function format_course_usage_row(\stdClass $row): \stdClass {
        $totalactivities = (int)$row->totalactivities;
        $rawcompleted = (int)$row->completedactivities;
        $completedactivities = $totalactivities > 0 ? min($rawcompleted, $totalactivities) : 0;
        $timecompleted = (int)$row->timecompleted;
        $coursecompleted = $timecompleted > 0;

        $progress = 0;
        if ($coursecompleted) {
            $progress = 100;
        } else if ($totalactivities > 0) {
            $progress = (int)round(($completedactivities * 100) / $totalactivities);
        }

        return (object)[
            'allocid'             => (int)$row->allocid,
            'courseid'            => (int)$row->courseid,
            'coursename'          => (string)$row->coursename,
            'shortname'           => (string)$row->shortname,
            'state'               => (string)$row->state,
            'allocsource'         => (string)$row->allocsource,
            'cohortid'            => $row->cohortid !== null ? (int)$row->cohortid : null,
            'cohortname'          => $row->cohortname !== '' ? (string)$row->cohortname : null,
            'userenrolmentid'     => $row->userenrolmentid !== null ? (int)$row->userenrolmentid : null,
            'timeallocated'       => (int)$row->timeallocated,
            'timestarted'         => (int)$row->timestarted,
            'timeexpires'         => (int)$row->timeexpires,
            'timeended'           => (int)$row->timeended,
            'completedactivities' => $completedactivities,
            'totalactivities'     => $totalactivities,
            'coursecompleted'     => $coursecompleted,
            'timecompleted'       => $timecompleted,
            'progress'            => $progress,
        ];
    }

    /**
     * Assemble a SeatHolderUsageRow object from user summary and course usage rows.
     *
     * @param \stdClass $holder User summary SQL record.
     * @param array $courses Formatted course usage rows for the user.
     * @return \stdClass SeatHolderUsageRow object.
     */
    private static function assemble_seat_holder_row(\stdClass $holder, array $courses): \stdClass {
        $seatstate = self::resolve_holder_seat_state($holder);
        [$allocsource, $cohortid, $cohortname, $source] = self::resolve_holder_origin(
            ((int)$holder->has_direct_source) === 1,
            $courses
        );
        [$activatedcourses, $inusecourses, $pendingcourses, $progress] = self::summarize_holder_courses($courses);

        return (object)[
            'userid'           => (int)$holder->userid,
            'username'         => (string)$holder->username,
            'firstname'        => (string)$holder->firstname,
            'lastname'         => (string)$holder->lastname,
            'fullname'         => \fullname($holder),
            'email'            => (string)$holder->email,
            'seatstate'        => $seatstate,
            'allocsource'      => $allocsource,
            'cohortid'         => $cohortid,
            'cohortname'       => $cohortname,
            'source'           => $source,
            'activatedcourses' => $activatedcourses,
            'inusecourses'     => $inusecourses,
            'pendingcourses'   => $pendingcourses,
            'totalcourses'     => count($courses),
            'timeallocated'    => $holder->firstallocated !== null ? (int)$holder->firstallocated : 0,
            'timestarted'      => $holder->firststarted !== null ? (int)$holder->firststarted : 0,
            'timeexpires'      => $holder->maxexpires !== null ? (int)$holder->maxexpires : 0,
            'progress'         => $progress,
            'courses'          => $courses,
        ];
    }

    /**
     * Resolve overall holder seat state from aggregated boolean flags.
     *
     * @param \stdClass $holder User summary record.
     * @return string One of 'in_use', 'expired', 'pending', 'revoked'.
     */
    private static function resolve_holder_seat_state(\stdClass $holder): string {
        if ((int)$holder->has_in_use === 1) {
            return self::STATE_IN_USE;
        }
        if ((int)$holder->has_expired === 1) {
            return self::STATE_EXPIRED;
        }
        if ((int)$holder->has_allocated === 1) {
            return 'pending';
        }
        return self::STATE_REVOKED;
    }

    /**
     * Resolve primary seat origin label ('user' or cohort name) for a holder.
     *
     * @param bool $hasdirect Whether any allocation has source 'user'.
     * @param array $courses Course usage rows for the holder.
     * @return array Tuple of [$allocsource, $cohortid, $cohortname, $source].
     */
    private static function resolve_holder_origin(bool $hasdirect, array $courses): array {
        if ($hasdirect) {
            return [self::SOURCE_USER, null, null, self::SOURCE_USER];
        }

        foreach ($courses as $course) {
            if ($course->allocsource === self::SOURCE_COHORT && $course->cohortid !== null) {
                $label = $course->cohortname !== null ? $course->cohortname : self::SOURCE_COHORT;
                return [self::SOURCE_COHORT, $course->cohortid, $course->cohortname, $label];
            }
        }

        return [self::SOURCE_COHORT, null, null, self::SOURCE_COHORT];
    }

    /**
     * Summarize course activation counts and average progress across confirmed courses.
     *
     * @param array $courses Course usage rows.
     * @return array Tuple of [$activatedcourses, $inusecourses, $pendingcourses, $progress].
     */
    private static function summarize_holder_courses(array $courses): array {
        $activated = 0;
        $inuse = 0;
        $pending = 0;
        $progresssum = 0;

        foreach ($courses as $course) {
            if ($course->state === self::STATE_IN_USE) {
                $inuse++;
                $activated++;
                $progresssum += $course->progress;
            } else if ($course->state === self::STATE_EXPIRED) {
                $activated++;
                $progresssum += $course->progress;
            } else if ($course->state === self::STATE_ALLOCATED) {
                $pending++;
            }
        }

        $progress = $activated > 0 ? (int)round($progresssum / $activated) : 0;
        return [$activated, $inuse, $pending, $progress];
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
}
