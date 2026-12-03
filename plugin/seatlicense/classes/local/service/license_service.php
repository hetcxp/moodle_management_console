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
 * Stable public service facade for enrol_seatlicense external APIs and BFF gateways.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\local\service;

use enrol_seatlicense\application\license_activation_usecase;
use enrol_seatlicense\application\license_binding_usecase;
use enrol_seatlicense\application\license_crud_usecase;
use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Public facade exposing typed seat license overview, detail, CRUD, binding, and revocation operations.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_service {
    /**
     * Get global KPIs and paginated seat license inventory.
     *
     * @param int $page Zero-based page index.
     * @param int $perpage Page size (0 for all).
     * @param string $search Name/reference filter.
     * @param int $status Status filter (-1 for all).
     * @param int $licensetype Type filter (-1 for all).
     * @param int $courseid Linked course ID filter (0 for all).
     * @param int $cohortid Linked cohort ID filter (0 for all).
     * @return array Overview payload with kpis, items, and total.
     */
    public static function get_overview(
        int $page = 0,
        int $perpage = 20,
        string $search = '',
        int $status = -1,
        int $licensetype = -1,
        int $courseid = 0,
        int $cohortid = 0
    ): array {
        $kpis = license_repository::get_global_kpis();
        $paginated = license_repository::get_paginated(
            $page,
            $perpage,
            $search,
            $status,
            $licensetype,
            $courseid,
            $cohortid
        );

        return [
            'kpis'  => $kpis,
            'items' => $paginated['items'],
            'total' => $paginated['total'],
        ];
    }

    /**
     * Get detailed license info, linked courses/users/cohorts, and paginated seat holders.
     *
     * @param int $licenseid License ID.
     * @param int $page Zero-based page index for seat holders.
     * @param int $perpage Page size for seat holders.
     * @param string $seatstate Seat state filter (in_use, pending, expired, revoked, or empty).
     * @param int $courseid Linked course filter (0 for all).
     * @param int $cohortid Linked cohort filter (0 for all).
     * @param string $allocsource Allocation source filter (user, cohort, or empty).
     * @param string $search User search term.
     * @return array Detail payload with license, courses, users, cohorts, seats, and total.
     */
    public static function get_detail(
        int $licenseid,
        int $page = 0,
        int $perpage = 20,
        string $seatstate = '',
        int $courseid = 0,
        int $cohortid = 0,
        string $allocsource = '',
        string $search = ''
    ): array {
        $license = license_repository::get_by_id($licenseid);
        if ($license === null) {
            throw new \moodle_exception('error_licensenotfound', 'enrol_seatlicense');
        }

        $metrics = license_repository::get_license_seat_metrics($licenseid);
        $courses = binding_repository::get_linked_courses($licenseid);
        $users = binding_repository::get_linked_users($licenseid);
        $cohorts = binding_repository::get_linked_cohorts($licenseid);
        $holders = allocation_repository::get_seat_holders_paginated(
            $licenseid,
            $page,
            $perpage,
            $seatstate,
            $courseid,
            $cohortid,
            $allocsource,
            $search
        );

        return [
            'license' => self::format_license_detail(
                $license,
                $metrics,
                count($courses),
                count($users),
                count($cohorts)
            ),
            'courses' => $courses,
            'users'   => $users,
            'cohorts' => $cohorts,
            'seats'   => $holders['items'],
            'total'   => $holders['total'],
        ];
    }

    /**
     * Create a new seat license.
     *
     * @param array $data License properties and optional initial courseids.
     * @param int $actorid Acting user ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function create_license(array $data, int $actorid): array {
        return license_crud_usecase::create($data, $actorid);
    }

    /**
     * Modify an existing seat license.
     *
     * @param int $licenseid License ID.
     * @param array $data Updated license fields.
     * @param int $actorid Acting user ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function update_license(int $licenseid, array $data, int $actorid): array {
        return license_crud_usecase::update($licenseid, $data, $actorid);
    }

    /**
     * Delete an unused seat license.
     *
     * @param int $licenseid License ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function delete_license(int $licenseid): array {
        return license_crud_usecase::delete($licenseid);
    }

    /**
     * Bind or unbind courses, direct users, or cohorts on a license.
     *
     * @param string $action Operation ('bind'|'unbind').
     * @param string $target Target entity ('courses'|'users'|'cohorts').
     * @param int $licenseid License ID.
     * @param int[] $targetids Target entity IDs.
     * @param int $actorid Acting user ID.
     * @return array Synchronization summary payload.
     */
    public static function bind(
        string $action,
        string $target,
        int $licenseid,
        array $targetids,
        int $actorid
    ): array {
        $normaction = strtolower(trim($action));
        $normtarget = strtolower(trim($target));

        if ($normaction === 'bind') {
            return self::dispatch_bind($normtarget, $licenseid, $targetids, $actorid);
        }
        if ($normaction === 'unbind') {
            return self::dispatch_unbind($normtarget, $licenseid, $targetids);
        }

        throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense');
    }

    /**
     * Revoke a single course allocation or a user's full seat on a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid Target user ID.
     * @param int $courseid Optional course ID (0 revokes entire user seat).
     * @return array Result payload with success, releasedseat, and message.
     */
    public static function revoke_seat(int $licenseid, int $userid, int $courseid = 0): array {
        return license_activation_usecase::revoke_seat($licenseid, $userid, $courseid);
    }

    /**
     * Dispatch bind operations by target entity.
     *
     * @param string $target Normalized target ('courses'|'users'|'cohorts').
     * @param int $licenseid License ID.
     * @param int[] $targetids Target IDs.
     * @param int $actorid Acting user ID.
     * @return array Synchronization summary payload.
     */
    private static function dispatch_bind(string $target, int $licenseid, array $targetids, int $actorid): array {
        return match ($target) {
            'courses' => license_binding_usecase::bind_courses($licenseid, $targetids),
            'users'   => license_binding_usecase::bind_users($licenseid, $targetids, $actorid),
            'cohorts' => license_binding_usecase::bind_cohorts($licenseid, $targetids, $actorid),
            default   => throw new \moodle_exception('error_invalidtarget', 'enrol_seatlicense'),
        };
    }

    /**
     * Dispatch unbind operations by target entity.
     *
     * @param string $target Normalized target ('courses'|'users'|'cohorts').
     * @param int $licenseid License ID.
     * @param int[] $targetids Target IDs.
     * @return array Synchronization summary payload.
     */
    private static function dispatch_unbind(string $target, int $licenseid, array $targetids): array {
        return match ($target) {
            'courses' => license_binding_usecase::unbind_courses($licenseid, $targetids),
            'users'   => license_binding_usecase::unbind_users($licenseid, $targetids),
            'cohorts' => license_binding_usecase::unbind_cohorts($licenseid, $targetids),
            default   => throw new \moodle_exception('error_invalidtarget', 'enrol_seatlicense'),
        };
    }

    /**
     * Format enriched SeatLicenseDetail object combining record attributes, binding counts, and seat metrics.
     *
     * @param \stdClass $license Base license record.
     * @param array $metrics Computed seat metrics from license_repository.
     * @param int $linkedcourses Linked courses count.
     * @param int $linkedusers Linked direct users count.
     * @param int $linkedcohorts Linked cohorts count.
     * @return \stdClass Enriched SeatLicenseDetail DTO.
     */
    private static function format_license_detail(
        \stdClass $license,
        array $metrics,
        int $linkedcourses,
        int $linkedusers,
        int $linkedcohorts
    ): \stdClass {
        return (object)[
            'id'                 => (int)$license->id,
            'name'               => (string)$license->name,
            'reference'          => $license->reference !== null ? (string)$license->reference : null,
            'licensetype'        => (int)$license->licensetype,
            'allocations'        => (int)$license->allocations,
            'validfrom'          => (int)$license->validfrom,
            'expiresafter'       => (int)$license->expiresafter,
            'validlengthdays'    => (int)$license->validlengthdays,
            'cutoffdate'         => (int)$license->cutoffdate,
            'status'             => (int)$license->status,
            'usermodified'       => (int)$license->usermodified,
            'timecreated'        => (int)$license->timecreated,
            'timemodified'       => (int)$license->timemodified,
            'linkedcoursescount' => $linkedcourses,
            'linkeduserscount'   => $linkedusers,
            'linkedcohortscount' => $linkedcohorts,
            'inuseseats'         => (int)$metrics['inuseseats'],
            'consumedseats'      => (int)$metrics['consumedseats'],
            'pendingusers'       => (int)$metrics['pendingusers'],
            'availableseats'     => (int)$metrics['availableseats'],
            'expiredseats'       => (int)$metrics['expiredseats'],
        ];
    }
}
