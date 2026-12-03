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
 * Use case synchronizing bidirectional license bindings and pending allocations.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\application;

use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Bidirectional binding use case that provisions pending allocations without creating user_enrolments.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_binding_usecase {
    /**
     * Bind courses to a license, ensure enrol instances, and provision pending allocations.
     *
     * @param int $licenseid License ID.
     * @param int[] $courseids Course IDs to bind.
     * @return array Synchronization summary payload.
     */
    public static function bind_courses(int $licenseid, array $courseids): array {
        self::require_license($licenseid);
        $cleancourses = self::normalize_positive_ids($courseids);
        if (empty($cleancourses)) {
            return self::build_response($licenseid, 0, 0);
        }

        $plugin = self::get_enrol_plugin();
        $directusers = binding_repository::get_linked_user_ids($licenseid);
        $cohortmembers = self::load_linked_cohort_members($licenseid);
        $now = time();

        [$affectedusers, $affectedallocations] = self::run_in_transaction(
            function () use ($licenseid, $cleancourses, $plugin, $directusers, $cohortmembers, $now): array {
                $allocs = 0;
                $userids = [];
                foreach ($cleancourses as $courseid) {
                    $instance = $plugin->ensure_course_instance($courseid);
                    binding_repository::add_course($licenseid, $courseid, (int)$instance->id);
                    $allocs += self::provision_course_for_users(
                        $licenseid,
                        $courseid,
                        $directusers,
                        $cohortmembers,
                        $now,
                        $userids
                    );
                }
                return [count($userids), $allocs];
            }
        );

        return self::build_response($licenseid, $affectedusers, $affectedallocations);
    }

    /**
     * Unbind courses from a license and revoke only unconfirmed ('allocated') rows.
     *
     * @param int $licenseid License ID.
     * @param int[] $courseids Course IDs to unbind.
     * @return array Synchronization summary payload.
     */
    public static function unbind_courses(int $licenseid, array $courseids): array {
        self::require_license($licenseid);
        $cleancourses = self::normalize_positive_ids($courseids);
        if (empty($cleancourses)) {
            return self::build_response($licenseid, 0, 0);
        }

        $now = time();
        $affectedallocations = (int)self::run_in_transaction(function () use ($licenseid, $cleancourses, $now): int {
            $allocs = 0;
            foreach ($cleancourses as $courseid) {
                binding_repository::remove_course($licenseid, $courseid);
                $allocs += allocation_repository::revoke_pending_for_course_license($licenseid, $courseid, $now);
            }
            return $allocs;
        });

        return self::build_response($licenseid, 0, $affectedallocations);
    }

    /**
     * Bind direct users to a license and provision pending rows across all linked courses.
     *
     * @param int $licenseid License ID.
     * @param int[] $userids User IDs to bind.
     * @param int $actorid Acting user ID.
     * @return array Synchronization summary payload.
     */
    public static function bind_users(int $licenseid, array $userids, int $actorid): array {
        self::require_license($licenseid);
        $cleanusers = self::normalize_positive_ids($userids);
        if (empty($cleanusers)) {
            return self::build_response($licenseid, 0, 0);
        }

        $courseids = binding_repository::get_linked_course_ids($licenseid);
        $now = time();
        $cleanactor = max(0, $actorid);

        [$affectedusers, $affectedallocations] = self::run_in_transaction(
            function () use ($licenseid, $cleanusers, $cleanactor, $courseids, $now): array {
                $users = 0;
                $allocs = 0;
                foreach ($cleanusers as $userid) {
                    self::require_active_user($userid);
                    binding_repository::add_user($licenseid, $userid, $cleanactor);
                    $users++;
                    $allocs += self::provision_user_for_courses(
                        $licenseid,
                        $userid,
                        $courseids,
                        allocation_repository::SOURCE_USER,
                        null,
                        $now
                    );
                }
                return [$users, $allocs];
            }
        );

        return self::build_response($licenseid, $affectedusers, $affectedallocations);
    }

    /**
     * Unbind direct users and revoke pending rows when no linked cohort preserves eligibility.
     *
     * @param int $licenseid License ID.
     * @param int[] $userids User IDs to unbind.
     * @return array Synchronization summary payload.
     */
    public static function unbind_users(int $licenseid, array $userids): array {
        self::require_license($licenseid);
        $cleanusers = self::normalize_positive_ids($userids);
        if (empty($cleanusers)) {
            return self::build_response($licenseid, 0, 0);
        }

        $now = time();
        [$affectedusers, $affectedallocations] = self::run_in_transaction(
            function () use ($licenseid, $cleanusers, $now): array {
                $users = 0;
                $allocs = 0;
                foreach ($cleanusers as $userid) {
                    binding_repository::remove_user($licenseid, $userid);
                    $users++;
                    if (binding_repository::get_user_other_linked_cohort_id($licenseid, $userid, 0) === null) {
                        $allocs += allocation_repository::revoke_pending_for_user_license($licenseid, $userid, $now);
                    }
                }
                return [$users, $allocs];
            }
        );

        return self::build_response($licenseid, $affectedusers, $affectedallocations);
    }

    /**
     * Bind cohorts to a license and provision pending rows for all current members.
     *
     * @param int $licenseid License ID.
     * @param int[] $cohortids Cohort IDs to bind.
     * @param int $actorid Acting user ID.
     * @return array Synchronization summary payload.
     */
    public static function bind_cohorts(int $licenseid, array $cohortids, int $actorid): array {
        self::require_license($licenseid);
        $cleancohorts = self::normalize_positive_ids($cohortids);
        if (empty($cleancohorts)) {
            return self::build_response($licenseid, 0, 0);
        }

        $courseids = binding_repository::get_linked_course_ids($licenseid);
        $now = time();
        $cleanactor = max(0, $actorid);

        [$affectedusers, $affectedallocations] = self::run_in_transaction(
            function () use ($licenseid, $cleancohorts, $cleanactor, $courseids, $now): array {
                $userids = [];
                $allocs = 0;
                foreach ($cleancohorts as $cohortid) {
                    self::require_cohort($cohortid);
                    binding_repository::add_cohort($licenseid, $cohortid, $cleanactor);
                    $allocs += self::provision_cohort_members($licenseid, $cohortid, $courseids, $now, $userids);
                }
                return [count($userids), $allocs];
            }
        );

        return self::build_response($licenseid, $affectedusers, $affectedallocations);
    }

    /**
     * Unbind cohorts and revoke pending rows for members lacking any remaining binding path.
     *
     * @param int $licenseid License ID.
     * @param int[] $cohortids Cohort IDs to unbind.
     * @return array Synchronization summary payload.
     */
    public static function unbind_cohorts(int $licenseid, array $cohortids): array {
        self::require_license($licenseid);
        $cleancohorts = self::normalize_positive_ids($cohortids);
        if (empty($cleancohorts)) {
            return self::build_response($licenseid, 0, 0);
        }

        $now = time();
        [$affectedusers, $affectedallocations] = self::run_in_transaction(
            function () use ($licenseid, $cleancohorts, $now): array {
                $userids = [];
                $allocs = 0;
                foreach ($cleancohorts as $cohortid) {
                    $memberids = binding_repository::get_cohort_member_ids($cohortid);
                    binding_repository::remove_cohort($licenseid, $cohortid);
                    $allocs += self::revoke_unlinked_members($licenseid, $cohortid, $memberids, $now, $userids);
                }
                return [count($userids), $allocs];
            }
        );

        return self::build_response($licenseid, $affectedusers, $affectedallocations);
    }

    /**
     * Execute a callback inside a Moodle delegated database transaction.
     *
     * @param callable $operation Transactional callback.
     * @return mixed Callback return value.
     */
    private static function run_in_transaction(callable $operation): mixed {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $result = $operation();
            $transaction->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    }

    /**
     * Provision pending allocations for direct users and linked cohorts on a newly bound course.
     *
     * @param int $licenseid License ID.
     * @param int $courseid Course ID.
     * @param int[] $directusers Direct user IDs.
     * @param array $cohortmembers Map of cohortid => int[] member IDs.
     * @param int $now Current Unix timestamp.
     * @param array $affecteduserids Accumulator map keyed by affected userid.
     * @return int Count of newly created or reactivated allocations.
     */
    private static function provision_course_for_users(
        int $licenseid,
        int $courseid,
        array $directusers,
        array $cohortmembers,
        int $now,
        array &$affecteduserids
    ): int {
        $count = 0;
        foreach ($directusers as $userid) {
            $outcome = allocation_repository::upsert_pending(
                $licenseid,
                (int)$userid,
                $courseid,
                allocation_repository::SOURCE_USER,
                null,
                $now
            );
            $count += self::record_upsert_outcome($outcome, (int)$userid, $affecteduserids);
        }

        foreach ($cohortmembers as $cohortid => $memberids) {
            foreach ($memberids as $userid) {
                $outcome = allocation_repository::upsert_pending(
                    $licenseid,
                    (int)$userid,
                    $courseid,
                    allocation_repository::SOURCE_COHORT,
                    (int)$cohortid,
                    $now
                );
                $count += self::record_upsert_outcome($outcome, (int)$userid, $affecteduserids);
            }
        }

        return $count;
    }

    /**
     * Provision pending allocations for all current members of a cohort across linked courses.
     *
     * @param int $licenseid License ID.
     * @param int $cohortid Cohort ID.
     * @param int[] $courseids Linked course IDs.
     * @param int $now Current Unix timestamp.
     * @param array $affecteduserids Accumulator map keyed by member userid.
     * @return int Count of newly created or reactivated allocations.
     */
    private static function provision_cohort_members(
        int $licenseid,
        int $cohortid,
        array $courseids,
        int $now,
        array &$affecteduserids
    ): int {
        $memberids = binding_repository::get_cohort_member_ids($cohortid);
        $count = 0;

        foreach ($memberids as $userid) {
            $uid = (int)$userid;
            $affecteduserids[$uid] = true;
            $count += self::provision_user_for_courses(
                $licenseid,
                $uid,
                $courseids,
                allocation_repository::SOURCE_COHORT,
                $cohortid,
                $now
            );
        }

        return $count;
    }

    /**
     * Provision pending allocations for a single user across all linked courses.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int[] $courseids Linked course IDs.
     * @param string $source Allocation source constant.
     * @param int|null $cohortid Cohort ID if cohort-sourced.
     * @param int $now Current Unix timestamp.
     * @return int Count of newly created or reactivated allocations.
     */
    private static function provision_user_for_courses(
        int $licenseid,
        int $userid,
        array $courseids,
        string $source,
        ?int $cohortid,
        int $now
    ): int {
        $count = 0;
        foreach ($courseids as $courseid) {
            $outcome = allocation_repository::upsert_pending(
                $licenseid,
                $userid,
                (int)$courseid,
                $source,
                $cohortid,
                $now
            );
            if ($outcome === 'created' || $outcome === 'reactivated') {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Revoke pending allocations for former cohort members who retain no other binding path.
     *
     * @param int $licenseid License ID.
     * @param int $cohortid Unbound cohort ID.
     * @param int[] $memberids Member user IDs.
     * @param int $now Current Unix timestamp.
     * @param array $affecteduserids Accumulator map keyed by affected userid.
     * @return int Count of revoked pending allocation rows.
     */
    private static function revoke_unlinked_members(
        int $licenseid,
        int $cohortid,
        array $memberids,
        int $now,
        array &$affecteduserids
    ): int {
        $count = 0;
        foreach ($memberids as $userid) {
            $uid = (int)$userid;
            if (binding_repository::has_direct_user_binding($licenseid, $uid)) {
                continue;
            }
            if (binding_repository::get_user_other_linked_cohort_id($licenseid, $uid, $cohortid) !== null) {
                continue;
            }
            $revoked = allocation_repository::revoke_pending_for_user_license($licenseid, $uid, $now);
            if ($revoked > 0) {
                $affecteduserids[$uid] = true;
                $count += $revoked;
            }
        }
        return $count;
    }

    /**
     * Load member IDs grouped by cohort ID for all cohorts linked to a license.
     *
     * @param int $licenseid License ID.
     * @return array Map of cohortid => int[] member IDs.
     */
    private static function load_linked_cohort_members(int $licenseid): array {
        $cohortids = binding_repository::get_linked_cohort_ids($licenseid);
        $map = [];
        foreach ($cohortids as $cohortid) {
            $map[(int)$cohortid] = binding_repository::get_cohort_member_ids((int)$cohortid);
        }
        return $map;
    }

    /**
     * Track affected user and return 1 if allocation outcome changed pending rows.
     *
     * @param string $outcome Upsert outcome ('created'|'reactivated'|'unchanged').
     * @param int $userid User ID.
     * @param array $affecteduserids Accumulator map keyed by userid.
     * @return int 1 when created or reactivated, 0 otherwise.
     */
    private static function record_upsert_outcome(string $outcome, int $userid, array &$affecteduserids): int {
        if ($outcome === 'created' || $outcome === 'reactivated') {
            $affecteduserids[$userid] = true;
            return 1;
        }
        return 0;
    }

    /**
     * Fetch parent license or throw a Moodle exception if missing.
     *
     * @param int $licenseid License ID.
     * @return \stdClass License record.
     */
    private static function require_license(int $licenseid): \stdClass {
        $license = license_repository::get_by_id($licenseid);
        if ($license === null) {
            throw new \moodle_exception('error_licensenotfound', 'enrol_seatlicense');
        }
        return $license;
    }

    /**
     * Validate that a target user exists and is not deleted.
     *
     * @param int $userid User ID.
     * @return void
     */
    private static function require_active_user(int $userid): void {
        $user = \core_user::get_user($userid, 'id, deleted');
        if (!$user || !empty($user->deleted)) {
            throw new \moodle_exception('error_usernotfound', 'enrol_seatlicense');
        }
    }

    /**
     * Validate that a target cohort exists.
     *
     * @param int $cohortid Cohort ID.
     * @return void
     */
    private static function require_cohort(int $cohortid): void {
        global $DB;

        if (!$DB->record_exists('cohort', ['id' => $cohortid])) {
            throw new \moodle_exception('error_cohortnotfound', 'enrol_seatlicense');
        }
    }

    /**
     * Resolve the enrol_seatlicense plugin instance.
     *
     * @return \enrol_seatlicense_plugin Enrolment plugin instance.
     */
    private static function get_enrol_plugin(): \enrol_seatlicense_plugin {
        $plugin = enrol_get_plugin('seatlicense');
        if (!$plugin instanceof \enrol_seatlicense_plugin) {
            throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense');
        }
        return $plugin;
    }

    /**
     * Normalize an array of raw IDs into sorted unique positive integers.
     *
     * @param array $rawids Raw identifier list.
     * @return int[] Normalized positive integer IDs.
     */
    private static function normalize_positive_ids(array $rawids): array {
        $clean = [];
        foreach ($rawids as $rawid) {
            $id = (int)$rawid;
            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
        return array_values($clean);
    }

    /**
     * Build canonical synchronization response with refreshed available seat count.
     *
     * @param int $licenseid License ID.
     * @param int $affectedusers Count of affected users.
     * @param int $affectedallocations Count of affected allocation rows.
     * @return array Standardized binding response.
     */
    private static function build_response(int $licenseid, int $affectedusers, int $affectedallocations): array {
        $metrics = license_repository::get_license_seat_metrics($licenseid);

        return [
            'success'             => true,
            'affectedusers'       => $affectedusers,
            'affectedallocations' => $affectedallocations,
            'availableseats'      => (int)$metrics['availableseats'],
            'message'             => get_string('bindingsupdated', 'enrol_seatlicense'),
        ];
    }
}
