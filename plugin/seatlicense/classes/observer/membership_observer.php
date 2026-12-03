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
 * Event observer synchronizing cohort membership and referential cleanup for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\observer;

use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Observer reacting to Moodle core cohort, course, and user lifecycle events.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class membership_observer {
    /**
     * Provision pending ('allocated') rows when a user is added to a license-linked cohort.
     *
     * @param \core\event\cohort_member_added $event Cohort member added event.
     * @return void
     */
    public static function cohort_member_added(\core\event\cohort_member_added $event): void {
        try {
            $cohortid = (int)$event->objectid;
            $userid = (int)$event->relateduserid;
            if ($cohortid <= 0 || $userid <= 0) {
                return;
            }

            $licenses = binding_repository::get_licenses_for_cohort($cohortid);
            if (empty($licenses)) {
                return;
            }

            $now = time();
            foreach ($licenses as $license) {
                if ((int)$license->status !== license_repository::STATUS_ACTIVE) {
                    continue;
                }
                self::provision_user_for_license((int)$license->id, $userid, $cohortid, $now);
            }
        } catch (\Throwable $e) {
            debugging('enrol_seatlicense cohort_member_added error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Revoke unconfirmed ('allocated') rows when a user loses their last eligibility path.
     *
     * @param \core\event\cohort_member_removed $event Cohort member removed event.
     * @return void
     */
    public static function cohort_member_removed(\core\event\cohort_member_removed $event): void {
        try {
            $cohortid = (int)$event->objectid;
            $userid = (int)$event->relateduserid;
            if ($cohortid <= 0 || $userid <= 0) {
                return;
            }

            $licenses = binding_repository::get_licenses_for_cohort($cohortid);
            if (empty($licenses)) {
                return;
            }

            $now = time();
            foreach ($licenses as $license) {
                $licenseid = (int)$license->id;
                if (self::user_retains_license_eligibility($licenseid, $userid, $cohortid)) {
                    continue;
                }
                allocation_repository::revoke_pending_for_user_license($licenseid, $userid, $now);
            }
        } catch (\Throwable $e) {
            debugging('enrol_seatlicense cohort_member_removed error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up cohort bindings and orphaned pending allocations when a cohort is deleted.
     *
     * @param \core\event\cohort_deleted $event Cohort deleted event.
     * @return void
     */
    public static function cohort_deleted(\core\event\cohort_deleted $event): void {
        try {
            $cohortid = (int)$event->objectid;
            if ($cohortid <= 0) {
                return;
            }

            binding_repository::delete_by_cohort($cohortid);
            self::reconcile_deleted_cohort_allocations($cohortid, time());
        } catch (\Throwable $e) {
            debugging('enrol_seatlicense cohort_deleted error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up course bindings and allocations when a course is deleted.
     *
     * @param \core\event\course_deleted $event Course deleted event.
     * @return void
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        try {
            $courseid = (int)$event->objectid;
            if ($courseid <= 0) {
                return;
            }

            binding_repository::delete_by_course($courseid);
            allocation_repository::delete_by_course($courseid);
        } catch (\Throwable $e) {
            debugging('enrol_seatlicense course_deleted error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Clean up user bindings and allocations when a user is deleted.
     *
     * @param \core\event\user_deleted $event User deleted event.
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        try {
            $userid = (int)$event->objectid;
            if ($userid <= 0) {
                return;
            }

            binding_repository::delete_by_user($userid);
            allocation_repository::delete_by_user($userid);
        } catch (\Throwable $e) {
            debugging('enrol_seatlicense user_deleted error: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Upsert pending cohort-sourced allocations across all courses linked to a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $cohortid Cohort ID.
     * @param int $now Current Unix timestamp.
     * @return void
     */
    private static function provision_user_for_license(int $licenseid, int $userid, int $cohortid, int $now): void {
        $courseids = binding_repository::get_linked_course_ids($licenseid);
        foreach ($courseids as $courseid) {
            allocation_repository::upsert_pending(
                $licenseid,
                $userid,
                (int)$courseid,
                allocation_repository::SOURCE_COHORT,
                $cohortid,
                $now
            );
        }
    }

    /**
     * Check whether a user retains another direct or cohort path to a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $excludecohortid Removed or deleted cohort ID.
     * @return bool True if user still has an active direct or alternate cohort binding.
     */
    private static function user_retains_license_eligibility(int $licenseid, int $userid, int $excludecohortid): bool {
        if (binding_repository::has_direct_user_binding($licenseid, $userid)) {
            return true;
        }

        return binding_repository::get_user_other_linked_cohort_id($licenseid, $userid, $excludecohortid) !== null;
    }

    /**
     * Revoke or reassign pending allocations referencing a deleted cohort.
     *
     * @param int $cohortid Deleted cohort ID.
     * @param int $now Current Unix timestamp.
     * @return void
     */
    private static function reconcile_deleted_cohort_allocations(int $cohortid, int $now): void {
        global $DB;

        $pending = $DB->get_records(
            'enrol_seatlicense_alloc',
            ['cohortid' => $cohortid, 'state' => allocation_repository::STATE_ALLOCATED],
            'id ASC',
            'id, licenseid, userid, courseid'
        );
        if (empty($pending)) {
            return;
        }

        foreach ($pending as $row) {
            $licenseid = (int)$row->licenseid;
            $userid = (int)$row->userid;
            if (binding_repository::has_direct_user_binding($licenseid, $userid)) {
                allocation_repository::upsert_pending(
                    $licenseid,
                    $userid,
                    (int)$row->courseid,
                    allocation_repository::SOURCE_USER,
                    null,
                    $now
                );
                continue;
            }

            $othercohort = binding_repository::get_user_other_linked_cohort_id($licenseid, $userid, $cohortid);
            if ($othercohort !== null) {
                allocation_repository::upsert_pending(
                    $licenseid,
                    $userid,
                    (int)$row->courseid,
                    allocation_repository::SOURCE_COHORT,
                    $othercohort,
                    $now
                );
                continue;
            }

            allocation_repository::mark_revoked((int)$row->id, $now);
        }
    }
}
