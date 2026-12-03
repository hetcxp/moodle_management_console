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
 * License repository (SSOT for enrol_seatlicense).
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\repository;

/**
 * Repository owning persistence and operational metrics for seat licenses.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_repository {
    /** @var int Standard license type (consumed seats are never released on expiry/revocation). */
    public const TYPE_STANDARD = 0;

    /** @var int Reusable license type (seats return to available pool when no longer in_use). */
    public const TYPE_REUSABLE = 1;

    /** @var int License disabled status. */
    public const STATUS_DISABLED = 0;

    /** @var int License active status. */
    public const STATUS_ACTIVE = 1;

    /**
     * Create a new seat license record.
     *
     * @param \stdClass $record License attributes.
     * @return int Inserted license ID.
     */
    public static function create(\stdClass $record): int {
        global $DB;

        $data = self::build_create_record($record);
        return (int)$DB->insert_record('enrol_seatlicense', $data);
    }

    /**
     * Update an existing seat license record.
     *
     * @param \stdClass $record License record containing id and fields to update.
     * @return bool True on success, false if id is missing.
     */
    public static function update(\stdClass $record): bool {
        global $DB;

        if (empty($record->id) || (int)$record->id <= 0) {
            return false;
        }

        $data = self::build_update_record($record);
        $DB->update_record('enrol_seatlicense', $data);
        return true;
    }

    /**
     * Delete a seat license record by ID.
     *
     * @param int $licenseid License ID.
     * @return bool True after deletion.
     */
    public static function delete(int $licenseid): bool {
        global $DB;

        $DB->delete_records('enrol_seatlicense', ['id' => $licenseid]);
        return true;
    }

    /**
     * Anonymize usermodified references on seat licenses for given user IDs.
     *
     * @param array $userids List of actor user IDs.
     * @return void
     */
    public static function anonymize_actor_references(array $userids): void {
        global $DB;

        $cleanids = array_values(array_unique(array_filter(
            array_map('intval', $userids),
            static fn(int $id): bool => $id > 0
        )));
        if (empty($cleanids)) {
            return;
        }

        [$insql, $params] = $DB->get_in_or_equal($cleanids, SQL_PARAMS_NAMED);
        $DB->set_field_select('enrol_seatlicense', 'usermodified', 0, "usermodified {$insql}", $params);
    }

    /**
     * Anonymize all usermodified references on seat licenses.
     *
     * @return void
     */
    public static function anonymize_all_actor_references(): void {
        global $DB;

        $DB->set_field('enrol_seatlicense', 'usermodified', 0);
    }

    /**
     * Get a license record by ID or null if missing.
     *
     * @param int $licenseid License ID.
     * @return \stdClass|null License record or null.
     */
    public static function get_by_id(int $licenseid): ?\stdClass {
        global $DB;

        $record = $DB->get_record('enrol_seatlicense', ['id' => $licenseid]);
        return $record ? $record : null;
    }

    /**
     * Get a license record by ID or throw a Moodle missing record exception.
     *
     * @param int $licenseid License ID.
     * @return \stdClass License record.
     */
    public static function get_by_id_strict(int $licenseid): \stdClass {
        global $DB;

        return $DB->get_record('enrol_seatlicense', ['id' => $licenseid], '*', MUST_EXIST);
    }

    /**
     * Get paginated licenses enriched with binding counts and per-unique-user seat metrics.
     *
     * @param int $page Zero-based page index.
     * @param int $perpage Page size (0 returns all matching rows).
     * @param string $search Search term matched against license name or reference.
     * @param int $status Filter by status (-1 for all).
     * @param int $licensetype Filter by license type (-1 for all).
     * @param int $courseid Filter by linked course ID (0 for all).
     * @param int $cohortid Filter by linked cohort ID (0 for all).
     * @return array Array with keys 'items' (\stdClass[]) and 'total' (int).
     */
    public static function get_paginated(
        int $page = 0,
        int $perpage = 20,
        string $search = '',
        int $status = -1,
        int $licensetype = -1,
        int $courseid = 0,
        int $cohortid = 0
    ): array {
        global $DB;

        [$where, $params] = self::build_filter_clause($search, $status, $licensetype, $courseid, $cohortid);
        $countsql = "SELECT COUNT(l.id) FROM {enrol_seatlicense} l WHERE {$where}";
        $total = (int)$DB->count_records_sql($countsql, $params);
        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        $seatsummarysql = self::build_seat_summary_subquery(false);
        $sql = "
            SELECT l.id, l.name, l.reference, l.licensetype, l.allocations,
                   l.validfrom, l.expiresafter, l.validlengthdays, l.cutoffdate,
                   l.status, l.usermodified, l.timecreated, l.timemodified,
                   COALESCE(crs.linkedcoursescount, 0) AS linkedcoursescount,
                   COALESCE(usr.linkeduserscount, 0) AS linkeduserscount,
                   COALESCE(coh.linkedcohortscount, 0) AS linkedcohortscount,
                   COALESCE(seat.inuseseats, 0) AS inuseseats,
                   COALESCE(seat.standardconsumed, 0) AS standardconsumed,
                   COALESCE(seat.pendingusers, 0) AS pendingusers,
                   COALESCE(seat.expiredseats, 0) AS expiredseats
              FROM {enrol_seatlicense} l
         LEFT JOIN (
                   SELECT lc.licenseid, COUNT(lc.id) AS linkedcoursescount
                     FROM {enrol_seatlicense_course} lc
                 GROUP BY lc.licenseid
              ) crs ON crs.licenseid = l.id
         LEFT JOIN (
                   SELECT lu.licenseid, COUNT(lu.id) AS linkeduserscount
                     FROM {enrol_seatlicense_user} lu
                 GROUP BY lu.licenseid
              ) usr ON usr.licenseid = l.id
         LEFT JOIN (
                   SELECT lch.licenseid, COUNT(lch.id) AS linkedcohortscount
                     FROM {enrol_seatlicense_cohort} lch
                 GROUP BY lch.licenseid
              ) coh ON coh.licenseid = l.id
         LEFT JOIN ({$seatsummarysql}) seat ON seat.licenseid = l.id
             WHERE {$where}
          ORDER BY l.timemodified DESC, l.id DESC
        ";

        $safepage = max(0, $page);
        $safeperpage = max(0, $perpage);
        $limitfrom = $safeperpage > 0 ? $safepage * $safeperpage : 0;
        $records = self::fetch_records_sql($sql, $params, $limitfrom, $safeperpage);

        $items = [];
        foreach ($records as $record) {
            $items[] = self::format_license_row($record);
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Compute global seat license inventory and usage KPIs.
     *
     * @return array Global KPI structure including usagebreakdown.
     */
    public static function get_global_kpis(): array {
        global $DB;

        $seatsummarysql = self::build_seat_summary_subquery(true);
        $sql = "
            SELECT COUNT(l.id) AS totallicenses,
                   COALESCE(SUM(l.allocations), 0) AS totalseats,
                   COALESCE(SUM(COALESCE(seat.inuseseats, 0)), 0) AS inuseseats,
                   COALESCE(SUM(COALESCE(seat.pendingusers, 0)), 0) AS pendingusers,
                   COALESCE(SUM(COALESCE(seat.expiredseats, 0)), 0) AS expiredseats,
                   COALESCE(SUM(
                       CASE
                           WHEN l.licensetype = :stdtype THEN
                               CASE
                                   WHEN l.allocations > COALESCE(seat.standardconsumed, 0)
                                   THEN l.allocations - COALESCE(seat.standardconsumed, 0)
                                   ELSE 0
                               END
                           ELSE
                               CASE
                                   WHEN l.allocations > COALESCE(seat.inuseseats, 0)
                                   THEN l.allocations - COALESCE(seat.inuseseats, 0)
                                   ELSE 0
                               END
                       END
                   ), 0) AS availableseats,
                   COALESCE(SUM(CASE WHEN l.licensetype = :stdtype2 THEN COALESCE(seat.inuseseats, 0) ELSE 0 END), 0)
                       AS standardinuse,
                   COALESCE(SUM(CASE WHEN l.licensetype = :reutype THEN COALESCE(seat.inuseseats, 0) ELSE 0 END), 0)
                       AS reusableinuse,
                   COALESCE(SUM(COALESCE(seat.directsource, 0)), 0) AS directsource,
                   COALESCE(SUM(COALESCE(seat.cohortsource, 0)), 0) AS cohortsource
              FROM {enrol_seatlicense} l
         LEFT JOIN ({$seatsummarysql}) seat ON seat.licenseid = l.id
        ";

        $params = [
            'stdtype'   => self::TYPE_STANDARD,
            'stdtype2'  => self::TYPE_STANDARD,
            'reutype'   => self::TYPE_REUSABLE,
            'srcuser'   => allocation_repository::SOURCE_USER,
            'srccohort' => allocation_repository::SOURCE_COHORT,
        ];
        $row = $DB->get_record_sql($sql, $params);
        if (!$row) {
            return self::empty_global_kpis();
        }

        return [
            'totallicenses'  => (int)$row->totallicenses,
            'totalseats'     => (int)$row->totalseats,
            'inuseseats'     => (int)$row->inuseseats,
            'pendingusers'   => (int)$row->pendingusers,
            'availableseats' => (int)$row->availableseats,
            'expiredseats'   => (int)$row->expiredseats,
            'usagebreakdown' => [
                'standard'     => (int)$row->standardinuse,
                'reusable'     => (int)$row->reusableinuse,
                'directsource' => (int)$row->directsource,
                'cohortsource' => (int)$row->cohortsource,
            ],
        ];
    }

    /**
     * Compute unique-user seat consumption metrics for a single license.
     *
     * @param int $licenseid License ID.
     * @return array Metrics map with allocations, inuseseats, consumedseats, pendingusers, availableseats, expiredseats.
     */
    public static function get_license_seat_metrics(int $licenseid): array {
        global $DB;

        $license = self::get_by_id($licenseid);
        if ($license === null) {
            return [
                'allocations'    => 0,
                'inuseseats'     => 0,
                'consumedseats'  => 0,
                'pendingusers'   => 0,
                'availableseats' => 0,
                'expiredseats'   => 0,
            ];
        }

        $seatsummarysql = self::build_seat_summary_subquery(false, 'WHERE a.licenseid = :licenseid');
        $row = $DB->get_record_sql($seatsummarysql, ['licenseid' => $licenseid]);

        $allocations = (int)$license->allocations;
        $inuseseats = $row ? (int)$row->inuseseats : 0;
        $standardconsumed = $row ? (int)$row->standardconsumed : 0;
        $pendingusers = $row ? (int)$row->pendingusers : 0;
        $expiredseats = $row ? (int)$row->expiredseats : 0;

        [$consumedseats, $availableseats] = self::compute_consumed_and_available(
            (int)$license->licensetype,
            $allocations,
            $inuseseats,
            $standardconsumed
        );

        return [
            'allocations'    => $allocations,
            'inuseseats'     => $inuseseats,
            'consumedseats'  => $consumedseats,
            'pendingusers'   => $pendingusers,
            'availableseats' => $availableseats,
            'expiredseats'   => $expiredseats,
        ];
    }

    /**
     * Build sanitized \stdClass ready for insert into enrol_seatlicense.
     *
     * @param \stdClass $record Input license properties.
     * @return \stdClass Normalized database record.
     */
    private static function build_create_record(\stdClass $record): \stdClass {
        $now = time();
        $data = new \stdClass();
        $data->name = isset($record->name) ? (string)$record->name : '';
        $data->reference = isset($record->reference) ? (string)$record->reference : null;

        $intdefaults = [
            'licensetype'     => self::TYPE_STANDARD,
            'allocations'     => 0,
            'validfrom'       => 0,
            'expiresafter'    => 0,
            'validlengthdays' => 0,
            'cutoffdate'      => 0,
            'status'          => self::STATUS_ACTIVE,
            'usermodified'    => 0,
        ];
        foreach ($intdefaults as $field => $default) {
            $data->{$field} = isset($record->{$field}) ? (int)$record->{$field} : $default;
        }

        $data->timecreated = !empty($record->timecreated) ? (int)$record->timecreated : $now;
        $data->timemodified = !empty($record->timemodified) ? (int)$record->timemodified : $data->timecreated;

        return $data;
    }

    /**
     * Build sanitized \stdClass ready for updating enrol_seatlicense.
     *
     * @param \stdClass $record Input license properties including id.
     * @return \stdClass Normalized database record.
     */
    private static function build_update_record(\stdClass $record): \stdClass {
        $data = new \stdClass();
        $data->id = (int)$record->id;

        if (property_exists($record, 'name')) {
            $data->name = (string)$record->name;
        }
        if (property_exists($record, 'reference')) {
            $data->reference = $record->reference !== null ? (string)$record->reference : null;
        }

        $intfields = [
            'licensetype',
            'allocations',
            'validfrom',
            'expiresafter',
            'validlengthdays',
            'cutoffdate',
            'status',
            'usermodified',
        ];
        foreach ($intfields as $field) {
            if (property_exists($record, $field)) {
                $data->{$field} = (int)$record->{$field};
            }
        }

        $data->timemodified = !empty($record->timemodified) ? (int)$record->timemodified : time();
        return $data;
    }

    /**
     * Build WHERE clause and named parameters for paginated license filtering.
     *
     * @param string $search Name/reference search string.
     * @param int $status Status filter (-1 for all).
     * @param int $licensetype Type filter (-1 for all).
     * @param int $courseid Linked course filter (0 for all).
     * @param int $cohortid Linked cohort filter (0 for all).
     * @return array Tuple of [$where, $params].
     */
    private static function build_filter_clause(
        string $search,
        int $status,
        int $licensetype,
        int $courseid,
        int $cohortid
    ): array {
        global $DB;

        $where = '1 = 1';
        $params = [];

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $likevalue = '%' . $DB->sql_like_escape($trimmed) . '%';
            $where .= ' AND (' . $DB->sql_like('l.name', ':searchname', false, false)
                . ' OR ' . $DB->sql_like('l.reference', ':searchref', false, false) . ')';
            $params['searchname'] = $likevalue;
            $params['searchref'] = $likevalue;
        }
        if ($status >= 0) {
            $where .= ' AND l.status = :status';
            $params['status'] = $status;
        }
        if ($licensetype >= 0) {
            $where .= ' AND l.licensetype = :licensetype';
            $params['licensetype'] = $licensetype;
        }
        if ($courseid > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM {enrol_seatlicense_course} lc_f'
                . ' WHERE lc_f.licenseid = l.id AND lc_f.courseid = :courseid)';
            $params['courseid'] = $courseid;
        }
        if ($cohortid > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM {enrol_seatlicense_cohort} lch_f'
                . ' WHERE lch_f.licenseid = l.id AND lch_f.cohortid = :cohortid)';
            $params['cohortid'] = $cohortid;
        }

        return [$where, $params];
    }

    /**
     * Build subquery summarizing unique-user seat states per license.
     *
     * @param bool $withsources Whether to include direct/cohort usage breakdown columns.
     * @param string $innerwhere Optional WHERE clause for inner allocation scan.
     * @return string SQL subquery grouped by licenseid.
     */
    private static function build_seat_summary_subquery(bool $withsources, string $innerwhere = ''): string {
        $sourceinner = '';
        $sourceouter = '';
        if ($withsources) {
            $sourceinner = ",
                   MAX(CASE WHEN a.state = 'in_use' AND a.allocsource = :srcuser THEN 1 ELSE 0 END) AS inuse_user,
                   MAX(CASE WHEN a.state = 'in_use' AND a.allocsource = :srccohort THEN 1 ELSE 0 END) AS inuse_cohort";
            $sourceouter = ",
                   SUM(CASE WHEN ustat.has_in_use = 1 AND ustat.inuse_user = 1 THEN 1 ELSE 0 END) AS directsource,
                   SUM(CASE WHEN ustat.has_in_use = 1 AND ustat.inuse_user = 0 AND ustat.inuse_cohort = 1
                            THEN 1 ELSE 0 END) AS cohortsource";
        }

        return "
            SELECT ustat.licenseid,
                   SUM(ustat.has_in_use) AS inuseseats,
                   SUM(CASE WHEN ustat.has_in_use = 0 AND ustat.has_expired = 1 THEN 1 ELSE 0 END) AS expiredseats,
                   SUM(CASE WHEN ustat.has_in_use = 1 OR ustat.has_expired = 1 THEN 1 ELSE 0 END) AS standardconsumed,
                   SUM(CASE WHEN ustat.has_allocated = 1 AND ustat.has_in_use = 0 AND ustat.has_expired = 0
                            THEN 1 ELSE 0 END) AS pendingusers{$sourceouter}
              FROM (
                  SELECT a.licenseid,
                         a.userid,
                         MAX(CASE WHEN a.state = 'in_use' THEN 1 ELSE 0 END) AS has_in_use,
                         MAX(CASE WHEN a.state = 'expired' THEN 1 ELSE 0 END) AS has_expired,
                         MAX(CASE WHEN a.state = 'allocated' THEN 1 ELSE 0 END) AS has_allocated{$sourceinner}
                    FROM {enrol_seatlicense_alloc} a
                   {$innerwhere}
                GROUP BY a.licenseid, a.userid
              ) ustat
          GROUP BY ustat.licenseid
        ";
    }

    /**
     * Normalize numeric fields and compute consumed/available seats for a paginated license row.
     *
     * @param \stdClass $row Raw SQL record.
     * @return \stdClass Enriched license row.
     */
    private static function format_license_row(\stdClass $row): \stdClass {
        $licensetype = (int)$row->licensetype;
        $allocations = (int)$row->allocations;
        $inuseseats = (int)$row->inuseseats;
        $standardconsumed = (int)$row->standardconsumed;

        [$consumedseats, $availableseats] = self::compute_consumed_and_available(
            $licensetype,
            $allocations,
            $inuseseats,
            $standardconsumed
        );

        return (object)[
            'id'                 => (int)$row->id,
            'name'               => (string)$row->name,
            'reference'          => $row->reference !== null ? (string)$row->reference : null,
            'licensetype'        => $licensetype,
            'allocations'        => $allocations,
            'validfrom'          => (int)$row->validfrom,
            'expiresafter'       => (int)$row->expiresafter,
            'validlengthdays'    => (int)$row->validlengthdays,
            'cutoffdate'         => (int)$row->cutoffdate,
            'status'             => (int)$row->status,
            'usermodified'       => (int)$row->usermodified,
            'timecreated'        => (int)$row->timecreated,
            'timemodified'       => (int)$row->timemodified,
            'linkedcoursescount' => (int)$row->linkedcoursescount,
            'linkeduserscount'   => (int)$row->linkeduserscount,
            'linkedcohortscount' => (int)$row->linkedcohortscount,
            'inuseseats'         => $inuseseats,
            'consumedseats'      => $consumedseats,
            'pendingusers'       => (int)$row->pendingusers,
            'availableseats'     => $availableseats,
            'expiredseats'       => (int)$row->expiredseats,
        ];
    }

    /**
     * Apply Standard vs Reusable seat accounting rules.
     *
     * @param int $licensetype License type constant.
     * @param int $allocations Total pool capacity.
     * @param int $inuseseats Unique users with an in_use allocation.
     * @param int $standardconsumed Unique users with an in_use or expired allocation.
     * @return array Tuple of [$consumedseats, $availableseats].
     */
    private static function compute_consumed_and_available(
        int $licensetype,
        int $allocations,
        int $inuseseats,
        int $standardconsumed
    ): array {
        $consumedseats = $licensetype === self::TYPE_REUSABLE ? $inuseseats : $standardconsumed;
        $availableseats = max(0, $allocations - $consumedseats);
        return [$consumedseats, $availableseats];
    }

    /**
     * Return zeroed global KPI structure.
     *
     * @return array Default KPI structure.
     */
    private static function empty_global_kpis(): array {
        return [
            'totallicenses'  => 0,
            'totalseats'     => 0,
            'inuseseats'     => 0,
            'pendingusers'   => 0,
            'availableseats' => 0,
            'expiredseats'   => 0,
            'usagebreakdown' => [
                'standard'     => 0,
                'reusable'     => 0,
                'directsource' => 0,
                'cohortsource' => 0,
            ],
        ];
    }

    /**
     * Execute a parameterized SQL query returning records.
     *
     * @param string $sql SQL statement.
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
