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
 * External web service API for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\external;

use core\context\system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use enrol_seatlicense\local\service\license_service;

/**
 * Autonomous external API exposing seat license reporting, CRUD, binding, and revocation endpoints.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class licenses extends external_api {
    /** @var int Maximum page size accepted by paginated external endpoints. */
    private const MAX_PER_PAGE = 200;

    /**
     * Parameter definition for get_overview.
     *
     * @return external_function_parameters
     */
    public static function get_overview_parameters(): external_function_parameters {
        return new external_function_parameters([
            'page'        => new external_value(PARAM_INT, 'Zero-based page index', VALUE_DEFAULT, 0),
            'perpage'     => new external_value(PARAM_INT, 'Items per page (0 for all)', VALUE_DEFAULT, 20),
            'search'      => new external_value(PARAM_TEXT, 'Search filter for name or reference', VALUE_DEFAULT, ''),
            'status'      => new external_value(PARAM_INT, 'Status filter (-1 for all)', VALUE_DEFAULT, -1),
            'licensetype' => new external_value(PARAM_INT, 'License type filter (-1 for all)', VALUE_DEFAULT, -1),
            'courseid'    => new external_value(PARAM_INT, 'Linked course ID filter (0 for all)', VALUE_DEFAULT, 0),
            'cohortid'    => new external_value(PARAM_INT, 'Linked cohort ID filter (0 for all)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get global KPIs and paginated seat license inventory.
     *
     * @param int $page Zero-based page index.
     * @param int $perpage Page size (0 returns all).
     * @param string $search Search term for name or reference.
     * @param int $status Status filter (-1 for all).
     * @param int $licensetype License type filter (-1 for all).
     * @param int $courseid Linked course ID filter (0 for all).
     * @param int $cohortid Linked cohort ID filter (0 for all).
     * @return array Overview payload containing kpis, items, and total.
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
        $context = system::instance();
        self::validate_context($context);
        require_capability('enrol/seatlicense:viewreports', $context);

        $params = self::validate_parameters(self::get_overview_parameters(), [
            'page'        => $page,
            'perpage'     => $perpage,
            'search'      => $search,
            'status'      => $status,
            'licensetype' => $licensetype,
            'courseid'    => $courseid,
            'cohortid'    => $cohortid,
        ]);

        return license_service::get_overview(
            max(0, (int)$params['page']),
            self::clamp_perpage((int)$params['perpage']),
            (string)$params['search'],
            (int)$params['status'],
            (int)$params['licensetype'],
            max(0, (int)$params['courseid']),
            max(0, (int)$params['cohortid'])
        );
    }

    /**
     * Return structure for get_overview.
     *
     * @return external_single_structure
     */
    public static function get_overview_returns(): external_single_structure {
        return new external_single_structure([
            'kpis' => new external_single_structure([
                'totallicenses'  => new external_value(PARAM_INT, 'Total seat licenses'),
                'totalseats'     => new external_value(PARAM_INT, 'Total allocated user seats'),
                'inuseseats'     => new external_value(PARAM_INT, 'Active seat holders count'),
                'pendingusers'   => new external_value(PARAM_INT, 'Eligible users awaiting confirmation'),
                'availableseats' => new external_value(PARAM_INT, 'Remaining available seats'),
                'expiredseats'   => new external_value(PARAM_INT, 'Expired seat holders count'),
                'usagebreakdown' => new external_single_structure([
                    'standard'     => new external_value(PARAM_INT, 'Active standard license seats'),
                    'reusable'     => new external_value(PARAM_INT, 'Active reusable license seats'),
                    'directsource' => new external_value(PARAM_INT, 'Active seats from direct user bindings'),
                    'cohortsource' => new external_value(PARAM_INT, 'Active seats from cohort bindings'),
                ]),
            ]),
            'items' => new external_multiple_structure(self::license_structure()),
            'total' => new external_value(PARAM_INT, 'Total matching licenses count'),
        ]);
    }

    /**
     * Parameter definition for get_detail.
     *
     * @return external_function_parameters
     */
    public static function get_detail_parameters(): external_function_parameters {
        return new external_function_parameters([
            'licenseid'   => new external_value(PARAM_INT, 'Seat license ID'),
            'page'        => new external_value(PARAM_INT, 'Zero-based page index for seat holders', VALUE_DEFAULT, 0),
            'perpage'     => new external_value(PARAM_INT, 'Page size for seat holders (0 for all)', VALUE_DEFAULT, 20),
            'seatstate'   => new external_value(
                PARAM_ALPHANUMEXT,
                'Seat state filter: in_use, pending, expired, revoked, or empty',
                VALUE_DEFAULT,
                ''
            ),
            'courseid'    => new external_value(PARAM_INT, 'Linked course ID filter (0 for all)', VALUE_DEFAULT, 0),
            'cohortid'    => new external_value(PARAM_INT, 'Linked cohort ID filter (0 for all)', VALUE_DEFAULT, 0),
            'allocsource' => new external_value(
                PARAM_ALPHA,
                'Allocation source filter: user, cohort, or empty',
                VALUE_DEFAULT,
                ''
            ),
            'search'      => new external_value(PARAM_TEXT, 'Search term for holder name, username, or email', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Get detailed license metadata, linked entities, and paginated seat holders.
     *
     * @param int $licenseid Seat license ID.
     * @param int $page Zero-based page index for seat holders.
     * @param int $perpage Page size for seat holders (0 for all).
     * @param string $seatstate Seat state filter.
     * @param int $courseid Linked course ID filter.
     * @param int $cohortid Linked cohort ID filter.
     * @param string $allocsource Allocation source filter.
     * @param string $search User search term.
     * @return array Detailed license payload.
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
        $context = system::instance();
        self::validate_context($context);
        require_capability('enrol/seatlicense:viewreports', $context);

        $params = self::validate_parameters(self::get_detail_parameters(), [
            'licenseid'   => $licenseid,
            'page'        => $page,
            'perpage'     => $perpage,
            'seatstate'   => $seatstate,
            'courseid'    => $courseid,
            'cohortid'    => $cohortid,
            'allocsource' => $allocsource,
            'search'      => $search,
        ]);

        return license_service::get_detail(
            (int)$params['licenseid'],
            max(0, (int)$params['page']),
            self::clamp_perpage((int)$params['perpage']),
            (string)$params['seatstate'],
            max(0, (int)$params['courseid']),
            max(0, (int)$params['cohortid']),
            (string)$params['allocsource'],
            (string)$params['search']
        );
    }

    /**
     * Return structure for get_detail.
     *
     * @return external_single_structure
     */
    public static function get_detail_returns(): external_single_structure {
        return new external_single_structure([
            'license' => self::license_structure(),
            'courses' => new external_multiple_structure(self::linked_course_structure()),
            'users'   => new external_multiple_structure(self::linked_user_structure()),
            'cohorts' => new external_multiple_structure(self::linked_cohort_structure()),
            'seats'   => new external_multiple_structure(self::seat_holder_structure()),
            'total'   => new external_value(PARAM_INT, 'Total matching seat holders count'),
        ]);
    }

    /**
     * Parameter definition for license_action.
     *
     * @return external_function_parameters
     */
    public static function license_action_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action'          => new external_value(PARAM_ALPHA, 'Action: create, update, or delete'),
            'licenseid'       => new external_value(PARAM_INT, 'License ID for update or delete', VALUE_DEFAULT, 0),
            'name'            => new external_value(PARAM_TEXT, 'License display name', VALUE_DEFAULT, null),
            'reference'       => new external_value(PARAM_TEXT, 'Optional external reference code', VALUE_DEFAULT, null),
            'licensetype'     => new external_value(PARAM_INT, 'License type (0=standard, 1=reusable)', VALUE_DEFAULT, null),
            'allocations'     => new external_value(PARAM_INT, 'Total seat allocations capacity', VALUE_DEFAULT, null),
            'validfrom'       => new external_value(PARAM_INT, 'Validity start Unix timestamp', VALUE_DEFAULT, null),
            'expiresafter'    => new external_value(PARAM_INT, 'Activation deadline Unix timestamp', VALUE_DEFAULT, null),
            'validlengthdays' => new external_value(PARAM_INT, 'Seat validity duration in days', VALUE_DEFAULT, null),
            'cutoffdate'      => new external_value(PARAM_INT, 'Hard expiration Unix timestamp', VALUE_DEFAULT, null),
            'status'          => new external_value(PARAM_INT, 'License status (0=disabled, 1=active)', VALUE_DEFAULT, null),
            'courseids'       => new external_multiple_structure(
                new external_value(PARAM_INT, 'Course ID'),
                'Initial linked course IDs on creation',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Execute create, update, or delete operations on a seat license.
     *
     * @param string $action Operation name (create|update|delete).
     * @param int $licenseid License ID for update or delete.
     * @param string|null $name License display name.
     * @param string|null $reference Optional external reference.
     * @param int|null $licensetype License type (0=standard, 1=reusable).
     * @param int|null $allocations Total seat allocations.
     * @param int|null $validfrom Validity start Unix timestamp.
     * @param int|null $expiresafter Activation deadline Unix timestamp.
     * @param int|null $validlengthdays Seat validity duration in days.
     * @param int|null $cutoffdate Hard expiration Unix timestamp.
     * @param int|null $status License status (0=disabled, 1=active).
     * @param int[] $courseids Optional initial course IDs when creating.
     * @return array Action result payload with success, licenseid, and message.
     */
    public static function license_action(
        string $action,
        int $licenseid = 0,
        string|null $name = null,
        string|null $reference = null,
        int|null $licensetype = null,
        int|null $allocations = null,
        int|null $validfrom = null,
        int|null $expiresafter = null,
        int|null $validlengthdays = null,
        int|null $cutoffdate = null,
        int|null $status = null,
        array $courseids = []
    ): array {
        global $USER;

        $context = system::instance();
        self::validate_context($context);
        self::require_manage_capability($context);

        $params = self::validate_parameters(self::license_action_parameters(), [
            'action'          => $action,
            'licenseid'       => $licenseid,
            'name'            => $name,
            'reference'       => $reference,
            'licensetype'     => $licensetype,
            'allocations'     => $allocations,
            'validfrom'       => $validfrom,
            'expiresafter'    => $expiresafter,
            'validlengthdays' => $validlengthdays,
            'cutoffdate'      => $cutoffdate,
            'status'          => $status,
            'courseids'       => $courseids,
        ]);

        return self::dispatch_license_action($params, (int)$USER->id);
    }

    /**
     * Dispatch validated create, update, or delete license action to license_service.
     *
     * @param array $params Validated action parameters.
     * @param int $actorid Acting user ID.
     * @return array Action result payload.
     */
    private static function dispatch_license_action(array $params, int $actorid): array {
        $normalized = strtolower(trim((string)$params['action']));

        return match ($normalized) {
            'create' => license_service::create_license(self::extract_license_payload($params), $actorid),
            'update' => license_service::update_license(
                (int)$params['licenseid'],
                self::extract_license_payload($params),
                $actorid
            ),
            'delete' => license_service::delete_license((int)$params['licenseid']),
            default  => throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense'),
        };
    }

    /**
     * Return structure for license_action.
     *
     * @return external_single_structure
     */
    public static function license_action_returns(): external_single_structure {
        return new external_single_structure([
            'success'   => new external_value(PARAM_BOOL, 'Whether the action succeeded'),
            'licenseid' => new external_value(PARAM_INT, 'Affected license ID'),
            'message'   => new external_value(PARAM_TEXT, 'Result feedback message'),
        ]);
    }

    /**
     * Parameter definition for bind.
     *
     * @return external_function_parameters
     */
    public static function bind_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action'    => new external_value(PARAM_ALPHA, 'Operation: bind or unbind'),
            'target'    => new external_value(PARAM_ALPHA, 'Target entity: courses, users, or cohorts'),
            'licenseid' => new external_value(PARAM_INT, 'Seat license ID'),
            'targetids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Target entity ID'),
                'Target entity IDs to bind or unbind',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Bind or unbind courses, direct users, or cohorts on a seat license.
     *
     * @param string $action Operation ('bind'|'unbind').
     * @param string $target Target entity ('courses'|'users'|'cohorts').
     * @param int $licenseid Seat license ID.
     * @param int[] $targetids Target entity IDs.
     * @return array Synchronization summary payload.
     */
    public static function bind(
        string $action,
        string $target,
        int $licenseid,
        array $targetids = []
    ): array {
        global $USER;

        $context = system::instance();
        self::validate_context($context);
        self::require_manage_capability($context);

        $params = self::validate_parameters(self::bind_parameters(), [
            'action'    => $action,
            'target'    => $target,
            'licenseid' => $licenseid,
            'targetids' => $targetids,
        ]);

        return license_service::bind(
            (string)$params['action'],
            (string)$params['target'],
            (int)$params['licenseid'],
            $params['targetids'],
            (int)$USER->id
        );
    }

    /**
     * Return structure for bind.
     *
     * @return external_single_structure
     */
    public static function bind_returns(): external_single_structure {
        return new external_single_structure([
            'success'             => new external_value(PARAM_BOOL, 'Whether the binding operation succeeded'),
            'affectedusers'       => new external_value(PARAM_INT, 'Number of affected users'),
            'affectedallocations' => new external_value(PARAM_INT, 'Number of affected course allocations'),
            'availableseats'      => new external_value(PARAM_INT, 'Remaining available seats on the license'),
            'message'             => new external_value(PARAM_TEXT, 'Result feedback message'),
        ]);
    }

    /**
     * Parameter definition for revoke_seat.
     *
     * @return external_function_parameters
     */
    public static function revoke_seat_parameters(): external_function_parameters {
        return new external_function_parameters([
            'licenseid' => new external_value(PARAM_INT, 'Seat license ID'),
            'userid'    => new external_value(PARAM_INT, 'Target user ID'),
            'courseid'  => new external_value(PARAM_INT, 'Optional course ID (0 revokes entire seat)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Revoke a single course allocation or a user's entire seat on a license.
     *
     * @param int $licenseid Seat license ID.
     * @param int $userid Target user ID.
     * @param int $courseid Optional course ID (0 revokes full seat).
     * @return array Revocation result payload.
     */
    public static function revoke_seat(int $licenseid, int $userid, int $courseid = 0): array {
        $context = system::instance();
        self::validate_context($context);
        self::require_revoke_capability($context);

        $params = self::validate_parameters(self::revoke_seat_parameters(), [
            'licenseid' => $licenseid,
            'userid'    => $userid,
            'courseid'  => $courseid,
        ]);

        return license_service::revoke_seat(
            (int)$params['licenseid'],
            (int)$params['userid'],
            max(0, (int)$params['courseid'])
        );
    }

    /**
     * Return structure for revoke_seat.
     *
     * @return external_single_structure
     */
    public static function revoke_seat_returns(): external_single_structure {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL, 'Whether the revocation succeeded'),
            'releasedseat' => new external_value(PARAM_BOOL, 'Whether a consumed seat returned to the pool'),
            'message'      => new external_value(PARAM_TEXT, 'Result feedback message'),
        ]);
    }

    /**
     * Enforce system-level license management capability (enrol/seatlicense:manage or moodle/site:config).
     *
     * @param system $context System context.
     * @return void
     */
    private static function require_manage_capability(system $context): void {
        if (
            !has_capability('enrol/seatlicense:manage', $context)
            && !has_capability('moodle/site:config', $context)
        ) {
            require_capability('enrol/seatlicense:manage', $context);
        }
    }

    /**
     * Enforce system-level seat revocation capability (manage, unenrol, or moodle/site:config).
     *
     * @param system $context System context.
     * @return void
     */
    private static function require_revoke_capability(system $context): void {
        if (
            !has_capability('enrol/seatlicense:manage', $context)
            && !has_capability('enrol/seatlicense:unenrol', $context)
            && !has_capability('moodle/site:config', $context)
        ) {
            require_capability('enrol/seatlicense:manage', $context);
        }
    }

    /**
     * Clamp page size safely while preserving 0 for unpaginated exports.
     *
     * @param int $perpage Requested page size.
     * @return int Clamped page size.
     */
    private static function clamp_perpage(int $perpage): int {
        if ($perpage <= 0) {
            return 0;
        }
        return min($perpage, self::MAX_PER_PAGE);
    }

    /**
     * Build clean payload array containing only explicitly supplied fields for create/update.
     *
     * @param array $params Validated parameters from license_action.
     * @return array Normalized payload for license_service.
     */
    private static function extract_license_payload(array $params): array {
        $scalarfields = [
            'name',
            'reference',
            'licensetype',
            'allocations',
            'validfrom',
            'expiresafter',
            'validlengthdays',
            'cutoffdate',
            'status',
        ];

        $payload = [];
        foreach ($scalarfields as $field) {
            if ($params[$field] !== null) {
                $payload[$field] = $params[$field];
            }
        }
        if (!empty($params['courseids'])) {
            $payload['courseids'] = $params['courseids'];
        }

        return $payload;
    }

    /**
     * Shared external return description for license summary and detail records.
     *
     * @return external_single_structure
     */
    private static function license_structure(): external_single_structure {
        return new external_single_structure([
            'id'                 => new external_value(PARAM_INT, 'License ID'),
            'name'               => new external_value(PARAM_TEXT, 'License name'),
            'reference'          => new external_value(PARAM_TEXT, 'License reference', VALUE_REQUIRED, null, NULL_ALLOWED),
            'licensetype'        => new external_value(PARAM_INT, 'License type (0=standard, 1=reusable)'),
            'allocations'        => new external_value(PARAM_INT, 'Total seat capacity'),
            'validfrom'          => new external_value(PARAM_INT, 'Validity start Unix timestamp'),
            'expiresafter'       => new external_value(PARAM_INT, 'Activation deadline Unix timestamp'),
            'validlengthdays'    => new external_value(PARAM_INT, 'Seat validity length in days'),
            'cutoffdate'         => new external_value(PARAM_INT, 'Hard expiration Unix timestamp'),
            'status'             => new external_value(PARAM_INT, 'License status (0=disabled, 1=active)'),
            'usermodified'       => new external_value(PARAM_INT, 'Last modifying user ID'),
            'timecreated'        => new external_value(PARAM_INT, 'Creation Unix timestamp'),
            'timemodified'       => new external_value(PARAM_INT, 'Last modification Unix timestamp'),
            'linkedcoursescount' => new external_value(PARAM_INT, 'Linked courses count'),
            'linkeduserscount'   => new external_value(PARAM_INT, 'Linked direct users count'),
            'linkedcohortscount' => new external_value(PARAM_INT, 'Linked cohorts count'),
            'inuseseats'         => new external_value(PARAM_INT, 'Active seat holders count'),
            'consumedseats'      => new external_value(PARAM_INT, 'Consumed seats count'),
            'pendingusers'       => new external_value(PARAM_INT, 'Pending eligible users count'),
            'availableseats'     => new external_value(PARAM_INT, 'Remaining available seats count'),
            'expiredseats'       => new external_value(PARAM_INT, 'Expired seat holders count'),
        ]);
    }

    /**
     * Shared external return description for a linked course record.
     *
     * @return external_single_structure
     */
    private static function linked_course_structure(): external_single_structure {
        return new external_single_structure([
            'id'           => new external_value(PARAM_INT, 'Course binding record ID'),
            'licenseid'    => new external_value(PARAM_INT, 'License ID'),
            'courseid'     => new external_value(PARAM_INT, 'Course ID'),
            'enrolid'      => new external_value(PARAM_INT, 'Enrol instance ID'),
            'timecreated'  => new external_value(PARAM_INT, 'Binding creation timestamp'),
            'fullname'     => new external_value(PARAM_TEXT, 'Course full name'),
            'shortname'    => new external_value(PARAM_TEXT, 'Course short name'),
            'visible'      => new external_value(PARAM_INT, 'Course visibility flag'),
            'category'     => new external_value(PARAM_INT, 'Course category ID'),
            'categoryname' => new external_value(PARAM_TEXT, 'Course category name'),
        ]);
    }

    /**
     * Shared external return description for a linked direct user record.
     *
     * @return external_single_structure
     */
    private static function linked_user_structure(): external_single_structure {
        return new external_single_structure([
            'id'                => new external_value(PARAM_INT, 'User binding record ID'),
            'licenseid'         => new external_value(PARAM_INT, 'License ID'),
            'userid'            => new external_value(PARAM_INT, 'User ID'),
            'allocatedby'       => new external_value(PARAM_INT, 'Allocating user ID'),
            'timecreated'       => new external_value(PARAM_INT, 'Binding creation timestamp'),
            'username'          => new external_value(PARAM_TEXT, 'Username'),
            'firstname'         => new external_value(PARAM_TEXT, 'First name'),
            'lastname'          => new external_value(PARAM_TEXT, 'Last name'),
            'email'             => new external_value(PARAM_TEXT, 'Email address'),
            'suspended'         => new external_value(PARAM_INT, 'User suspended flag'),
            'firstnamephonetic' => new external_value(PARAM_TEXT, 'First name phonetic', VALUE_REQUIRED, null, NULL_ALLOWED),
            'lastnamephonetic'  => new external_value(PARAM_TEXT, 'Last name phonetic', VALUE_REQUIRED, null, NULL_ALLOWED),
            'middlename'        => new external_value(PARAM_TEXT, 'Middle name', VALUE_REQUIRED, null, NULL_ALLOWED),
            'alternatename'     => new external_value(PARAM_TEXT, 'Alternate name', VALUE_REQUIRED, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Shared external return description for a linked cohort record.
     *
     * @return external_single_structure
     */
    private static function linked_cohort_structure(): external_single_structure {
        return new external_single_structure([
            'id'           => new external_value(PARAM_INT, 'Cohort binding record ID'),
            'licenseid'    => new external_value(PARAM_INT, 'License ID'),
            'cohortid'     => new external_value(PARAM_INT, 'Cohort ID'),
            'allocatedby'  => new external_value(PARAM_INT, 'Allocating user ID'),
            'timecreated'  => new external_value(PARAM_INT, 'Binding creation timestamp'),
            'name'         => new external_value(PARAM_TEXT, 'Cohort name'),
            'idnumber'     => new external_value(PARAM_TEXT, 'Cohort ID number', VALUE_REQUIRED, null, NULL_ALLOWED),
            'visible'      => new external_value(PARAM_INT, 'Cohort visibility flag'),
            'memberscount' => new external_value(PARAM_INT, 'Active cohort member count'),
        ]);
    }

    /**
     * Shared external return description for a seat holder usage row and nested courses.
     *
     * @return external_single_structure
     */
    private static function seat_holder_structure(): external_single_structure {
        return new external_single_structure([
            'userid'           => new external_value(PARAM_INT, 'User ID'),
            'username'         => new external_value(PARAM_TEXT, 'Username'),
            'firstname'        => new external_value(PARAM_TEXT, 'First name'),
            'lastname'         => new external_value(PARAM_TEXT, 'Last name'),
            'fullname'         => new external_value(PARAM_TEXT, 'Formatted user full name'),
            'email'            => new external_value(PARAM_TEXT, 'Email address'),
            'seatstate'        => new external_value(PARAM_ALPHANUMEXT, 'Aggregated holder seat state'),
            'allocsource'      => new external_value(PARAM_ALPHA, 'Primary allocation source (user|cohort)'),
            'cohortid'         => new external_value(PARAM_INT, 'Primary cohort ID', VALUE_REQUIRED, null, NULL_ALLOWED),
            'cohortname'       => new external_value(PARAM_TEXT, 'Primary cohort name', VALUE_REQUIRED, null, NULL_ALLOWED),
            'source'           => new external_value(PARAM_TEXT, 'Origin display label'),
            'activatedcourses' => new external_value(PARAM_INT, 'Activated courses count'),
            'inusecourses'     => new external_value(PARAM_INT, 'Currently active courses count'),
            'pendingcourses'   => new external_value(PARAM_INT, 'Pending confirmation courses count'),
            'totalcourses'     => new external_value(PARAM_INT, 'Total linked courses for holder'),
            'timeallocated'    => new external_value(PARAM_INT, 'Earliest allocation timestamp'),
            'timestarted'      => new external_value(PARAM_INT, 'Earliest activation timestamp'),
            'timeexpires'      => new external_value(PARAM_INT, 'Seat expiration timestamp'),
            'progress'         => new external_value(PARAM_INT, 'Average completion progress percentage'),
            'courses'          => new external_multiple_structure(self::holder_course_usage_structure()),
        ]);
    }

    /**
     * Shared external return description for a holder's per-course allocation row.
     *
     * @return external_single_structure
     */
    private static function holder_course_usage_structure(): external_single_structure {
        return new external_single_structure([
            'allocid'             => new external_value(PARAM_INT, 'Allocation record ID'),
            'courseid'            => new external_value(PARAM_INT, 'Course ID'),
            'coursename'          => new external_value(PARAM_TEXT, 'Course full name'),
            'shortname'           => new external_value(PARAM_TEXT, 'Course short name'),
            'state'               => new external_value(PARAM_ALPHANUMEXT, 'Course allocation state'),
            'allocsource'         => new external_value(PARAM_ALPHA, 'Allocation source (user|cohort)'),
            'cohortid'            => new external_value(PARAM_INT, 'Cohort ID', VALUE_REQUIRED, null, NULL_ALLOWED),
            'cohortname'          => new external_value(PARAM_TEXT, 'Cohort name', VALUE_REQUIRED, null, NULL_ALLOWED),
            'userenrolmentid'     => new external_value(PARAM_INT, 'User enrolment ID', VALUE_REQUIRED, null, NULL_ALLOWED),
            'timeallocated'       => new external_value(PARAM_INT, 'Allocation timestamp'),
            'timestarted'         => new external_value(PARAM_INT, 'Activation timestamp'),
            'timeexpires'         => new external_value(PARAM_INT, 'Expiration timestamp'),
            'timeended'           => new external_value(PARAM_INT, 'End or revocation timestamp'),
            'completedactivities' => new external_value(PARAM_INT, 'Completed tracked activities count'),
            'totalactivities'     => new external_value(PARAM_INT, 'Total tracked activities count'),
            'coursecompleted'     => new external_value(PARAM_BOOL, 'Whether course completion is recorded'),
            'timecompleted'       => new external_value(PARAM_INT, 'Course completion timestamp'),
            'progress'            => new external_value(PARAM_INT, 'Activity completion progress percentage'),
        ]);
    }
}
