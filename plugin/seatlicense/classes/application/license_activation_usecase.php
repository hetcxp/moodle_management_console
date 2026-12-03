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
 * Use case orchestrating course seat confirmation and non-destructive seat revocation.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\application;

use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Application use case for confirming course access and revoking user seats.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_activation_usecase {
    /**
     * Confirm a pending course allocation and activate enrolment under single-seat accounting.
     *
     * @param int $licenseid License ID.
     * @param int $userid Student user ID.
     * @param int $courseid Target course ID.
     * @return array Confirmation result payload.
     */
    public static function confirm_course_access(int $licenseid, int $userid, int $courseid): array {
        if ($licenseid <= 0 || $userid <= 0 || $courseid <= 0) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }

        $alloc = allocation_repository::get_by_key($licenseid, $userid, $courseid);
        if ($alloc === null || $alloc->state !== allocation_repository::STATE_ALLOCATED) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }

        $plugin = self::get_enrol_plugin();
        $instance = $plugin->get_course_instance($courseid);
        if ($instance === null) {
            throw new \moodle_exception('enrolnotpermitted', 'enrol_seatlicense');
        }

        $confirmed = $plugin->confirm_allocation_access($instance, $userid, (int)$alloc->id);
        if (!$confirmed) {
            throw new \moodle_exception('enrolnotpermitted', 'enrol_seatlicense');
        }

        $metrics = license_repository::get_license_seat_metrics($licenseid);

        return [
            'success'        => true,
            'allocid'        => (int)$alloc->id,
            'licenseid'      => $licenseid,
            'courseid'       => $courseid,
            'availableseats' => (int)$metrics['availableseats'],
            'message'        => get_string('seatconfirmed', 'enrol_seatlicense'),
        ];
    }

    /**
     * Revoke a specific course allocation or an entire user seat on a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid Target user ID.
     * @param int $courseid Optional course ID (0 revokes all allocations for the user on this license).
     * @return array Result payload with success, releasedseat, and message.
     */
    public static function revoke_seat(int $licenseid, int $userid, int $courseid = 0): array {
        $license = license_repository::get_by_id($licenseid);
        if ($license === null) {
            throw new \moodle_exception('error_licensenotfound', 'enrol_seatlicense');
        }
        if ($userid <= 0) {
            throw new \moodle_exception('error_usernotfound', 'enrol_seatlicense');
        }

        if ($courseid > 0) {
            return self::revoke_single_course_allocation($license, $userid, $courseid);
        }

        return self::revoke_full_user_seat($license, $userid);
    }

    /**
     * Revoke a single course allocation row for a user within a license.
     *
     * @param \stdClass $license Parent license record.
     * @param int $userid Target user ID.
     * @param int $courseid Target course ID.
     * @return array Revocation result payload.
     */
    private static function revoke_single_course_allocation(
        \stdClass $license,
        int $userid,
        int $courseid
    ): array {
        $licenseid = (int)$license->id;
        $alloc = allocation_repository::get_by_key($licenseid, $userid, $courseid);
        if ($alloc === null) {
            throw new \moodle_exception('error_seatnotfound', 'enrol_seatlicense');
        }

        if ($alloc->state === allocation_repository::STATE_ALLOCATED) {
            allocation_repository::mark_revoked((int)$alloc->id, time());
            return self::build_revoke_response(false);
        }

        if ($alloc->state !== allocation_repository::STATE_IN_USE) {
            throw new \moodle_exception('error_seatnotrevokable', 'enrol_seatlicense');
        }

        if ((int)$license->licensetype === license_repository::TYPE_STANDARD) {
            throw new \moodle_exception('cannotrevokestandardinuse', 'enrol_seatlicense');
        }

        return self::suspend_and_revoke_single($licenseid, $userid, $courseid, (int)$alloc->id);
    }

    /**
     * Suspend enrolment and mark a single active reusable course allocation revoked.
     *
     * @param int $licenseid License ID.
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @param int $allocid Allocation ID.
     * @return array Revocation result payload.
     */
    private static function suspend_and_revoke_single(
        int $licenseid,
        int $userid,
        int $courseid,
        int $allocid
    ): array {
        $plugin = self::get_enrol_plugin();
        $now = time();

        $releasedseat = (bool)self::run_in_transaction(
            function () use ($licenseid, $userid, $courseid, $allocid, $plugin, $now): bool {
                $instance = $plugin->get_course_instance($courseid);
                if ($instance !== null) {
                    $plugin->suspend_user_enrolment($instance, $userid);
                }
                allocation_repository::mark_revoked($allocid, $now);
                return empty(allocation_repository::get_user_active_allocations($licenseid, $userid));
            }
        );

        return self::build_revoke_response($releasedseat);
    }

    /**
     * Revoke all pending and active allocations for a user across an entire license.
     *
     * @param \stdClass $license Parent license record.
     * @param int $userid Target user ID.
     * @return array Revocation result payload.
     */
    private static function revoke_full_user_seat(\stdClass $license, int $userid): array {
        $licenseid = (int)$license->id;
        $activeallocs = allocation_repository::get_user_active_allocations($licenseid, $userid);

        if (!empty($activeallocs) && (int)$license->licensetype === license_repository::TYPE_STANDARD) {
            throw new \moodle_exception('cannotrevokestandardinuse', 'enrol_seatlicense');
        }

        $now = time();
        $releasedseat = (bool)self::run_in_transaction(
            function () use ($licenseid, $userid, $activeallocs, $now): bool {
                allocation_repository::revoke_pending_for_user_license($licenseid, $userid, $now);
                return self::suspend_active_allocations($activeallocs, $userid, $now);
            }
        );

        return self::build_revoke_response($releasedseat);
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
     * Suspend enrolments and mark all active allocations revoked on a reusable license.
     *
     * @param \stdClass[] $activeallocs Active allocation records.
     * @param int $userid User ID.
     * @param int $now Current Unix timestamp.
     * @return bool True if at least one active seat was released.
     */
    private static function suspend_active_allocations(array $activeallocs, int $userid, int $now): bool {
        if (empty($activeallocs)) {
            return false;
        }

        $plugin = self::get_enrol_plugin();
        $instances = [];

        foreach ($activeallocs as $alloc) {
            $cid = (int)$alloc->courseid;
            if (!array_key_exists($cid, $instances)) {
                $instances[$cid] = $plugin->get_course_instance($cid);
            }
            if ($instances[$cid] !== null) {
                $plugin->suspend_user_enrolment($instances[$cid], $userid);
            }
            allocation_repository::mark_revoked((int)$alloc->id, $now);
        }

        return true;
    }

    /**
     * Resolve the enrol_seatlicense plugin instance.
     *
     * @return \enrol_seatlicense_plugin Enrolment plugin instance.
     */
    private static function get_enrol_plugin(): \enrol_seatlicense_plugin {
        $plugin = enrol_get_plugin('seatlicense');
        if (!$plugin instanceof \enrol_seatlicense_plugin) {
            throw new \moodle_exception('enrolnotpermitted', 'enrol_seatlicense');
        }
        return $plugin;
    }

    /**
     * Build canonical seat revocation response array.
     *
     * @param bool $releasedseat Whether a consumed seat returned to the pool.
     * @return array Revocation result payload.
     */
    private static function build_revoke_response(bool $releasedseat): array {
        return [
            'success'      => true,
            'releasedseat' => $releasedseat,
            'message'      => get_string('seatrevoked', 'enrol_seatlicense'),
        ];
    }
}
