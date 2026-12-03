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
 * External BFF gateway delegating seat license operations to enrol_seatlicense.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use enrol_seatlicense\local\service\license_service;
use tool_management_console\license_manager;

/**
 * Seat licenses external service gateway (zero direct SQL on enrol_seatlicense tables).
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seat_licenses extends external_api {
    /**
     * Parameter definition for check_dependencies.
     *
     * @return external_function_parameters
     */
    public static function check_dependencies_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Check whether enrol_seatlicense is installed and enabled.
     *
     * @return array{installed: bool, enabled: bool, missing: string[]}
     */
    public static function check_dependencies(): array {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);

        return self::resolve_dependency_status();
    }

    /**
     * Return structure for check_dependencies.
     *
     * @return external_single_structure
     */
    public static function check_dependencies_returns(): external_single_structure {
        return new external_single_structure([
            'installed' => new external_value(PARAM_BOOL, 'True if enrol_seatlicense is installed'),
            'enabled'   => new external_value(PARAM_BOOL, 'True if enrol_seatlicense is enabled'),
            'missing'   => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Missing or disabled plugin component name')
            ),
        ]);
    }

    /**
     * Parameter definition for get_overview.
     *
     * @return external_function_parameters
     */
    public static function get_overview_parameters(): external_function_parameters {
        return new external_function_parameters([
            'page'        => new external_value(PARAM_INT, 'Zero-based page index', VALUE_DEFAULT, 0),
            'perpage'     => new external_value(PARAM_INT, 'Items per page (0 for all)', VALUE_DEFAULT, 20),
            'search'      => new external_value(PARAM_TEXT, 'Search by name or reference', VALUE_DEFAULT, ''),
            'status'      => new external_value(PARAM_INT, 'Status filter (-1 all, 0 disabled, 1 active)', VALUE_DEFAULT, -1),
            'licensetype' => new external_value(
                PARAM_INT,
                'License type filter (-1 all, 0 standard, 1 reusable)',
                VALUE_DEFAULT,
                -1
            ),
            'courseid'    => new external_value(PARAM_INT, 'Linked course ID filter (0 for all)', VALUE_DEFAULT, 0),
            'cohortid'    => new external_value(PARAM_INT, 'Linked cohort ID filter (0 for all)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get global KPIs and paginated seat license inventory via license_service.
     *
     * @param int $page Zero-based page index.
     * @param int $perpage Page size (0 for all).
     * @param string $search Search term.
     * @param int $status Status filter.
     * @param int $licensetype License type filter.
     * @param int $courseid Linked course filter.
     * @param int $cohortid Linked cohort filter.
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
        $params = self::validate_parameters(self::get_overview_parameters(), [
            'page'        => $page,
            'perpage'     => $perpage,
            'search'      => $search,
            'status'      => $status,
            'licensetype' => $licensetype,
            'courseid'    => $courseid,
            'cohortid'    => $cohortid,
        ]);

        self::require_view_access();
        self::require_seatlicense_available();

        $safeperpage = (int)$params['perpage'] < 0 ? 20 : min((int)$params['perpage'], 200);
        $raw = license_service::get_overview(
            max(0, (int)$params['page']),
            $safeperpage,
            (string)$params['search'],
            (int)$params['status'],
            (int)$params['licensetype'],
            (int)$params['courseid'],
            (int)$params['cohortid']
        );

        $items = [];
        foreach ($raw['items'] as $item) {
            $items[] = (array)$item;
        }

        return [
            'kpis'  => $raw['kpis'],
            'items' => $items,
            'total' => (int)$raw['total'],
        ];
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
                'totalseats'     => new external_value(PARAM_INT, 'Total allocated seats'),
                'inuseseats'     => new external_value(PARAM_INT, 'Seats currently in use'),
                'pendingusers'   => new external_value(PARAM_INT, 'Eligible users pending confirmation'),
                'availableseats' => new external_value(PARAM_INT, 'Available seats remaining'),
                'expiredseats'   => new external_value(PARAM_INT, 'Expired seats count'),
                'usagebreakdown' => new external_single_structure([
                    'standard'     => new external_value(PARAM_INT, 'Active seats in standard licenses'),
                    'reusable'     => new external_value(PARAM_INT, 'Active seats in reusable licenses'),
                    'directsource' => new external_value(PARAM_INT, 'Active seats assigned directly'),
                    'cohortsource' => new external_value(PARAM_INT, 'Active seats assigned via cohorts'),
                ]),
            ]),
            'items' => new external_multiple_structure(self::license_record_structure()),
            'total' => new external_value(PARAM_INT, 'Total matching licenses'),
        ]);
    }

    /**
     * Parameter definition for get_detail.
     *
     * @return external_function_parameters
     */
    public static function get_detail_parameters(): external_function_parameters {
        return new external_function_parameters([
            'licenseid'   => new external_value(PARAM_INT, 'License ID'),
            'page'        => new external_value(PARAM_INT, 'Zero-based page index for seat holders', VALUE_DEFAULT, 0),
            'perpage'     => new external_value(PARAM_INT, 'Seat holders per page (0 for all)', VALUE_DEFAULT, 20),
            'seatstate'   => new external_value(
                PARAM_ALPHANUMEXT,
                'Seat state filter (in_use, pending, expired, revoked)',
                VALUE_DEFAULT,
                ''
            ),
            'courseid'    => new external_value(PARAM_INT, 'Linked course ID filter (0 for all)', VALUE_DEFAULT, 0),
            'cohortid'    => new external_value(PARAM_INT, 'Linked cohort ID filter (0 for all)', VALUE_DEFAULT, 0),
            'allocsource' => new external_value(PARAM_ALPHA, 'Allocation source filter (user, cohort)', VALUE_DEFAULT, ''),
            'search'      => new external_value(PARAM_TEXT, 'Search term for seat holders', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Get detailed license definition, linked entities, and paginated seat holders.
     *
     * @param int $licenseid License ID.
     * @param int $page Zero-based page index.
     * @param int $perpage Seat holders per page.
     * @param string $seatstate Seat state filter.
     * @param int $courseid Linked course filter.
     * @param int $cohortid Linked cohort filter.
     * @param string $allocsource Source filter.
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

        self::require_view_access();
        self::require_seatlicense_available();

        $safeperpage = (int)$params['perpage'] < 0 ? 20 : min((int)$params['perpage'], 200);
        $raw = license_service::get_detail(
            (int)$params['licenseid'],
            max(0, (int)$params['page']),
            $safeperpage,
            (string)$params['seatstate'],
            (int)$params['courseid'],
            (int)$params['cohortid'],
            (string)$params['allocsource'],
            (string)$params['search']
        );

        return [
            'license' => (array)$raw['license'],
            'courses' => self::normalize_courses($raw['courses']),
            'users'   => self::normalize_users($raw['users']),
            'cohorts' => self::normalize_cohorts($raw['cohorts']),
            'seats'   => self::normalize_seats($raw['seats']),
            'total'   => (int)$raw['total'],
        ];
    }

    /**
     * Return structure for get_detail.
     *
     * @return external_single_structure
     */
    public static function get_detail_returns(): external_single_structure {
        return new external_single_structure([
            'license' => self::license_record_structure(),
            'courses' => new external_multiple_structure(self::linked_course_structure()),
            'users'   => new external_multiple_structure(self::linked_user_structure()),
            'cohorts' => new external_multiple_structure(self::linked_cohort_structure()),
            'seats'   => new external_multiple_structure(self::seat_holder_structure()),
            'total'   => new external_value(PARAM_INT, 'Total matching seat holders'),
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
            'licenseid'       => new external_value(PARAM_INT, 'Target license ID', VALUE_DEFAULT, 0),
            'name'            => new external_value(PARAM_TEXT, 'License name', VALUE_DEFAULT, null, NULL_ALLOWED),
            'reference'       => new external_value(PARAM_TEXT, 'External reference', VALUE_DEFAULT, null, NULL_ALLOWED),
            'licensetype'     => new external_value(
                PARAM_INT,
                'License type (0 standard, 1 reusable, -1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'allocations'     => new external_value(
                PARAM_INT,
                'Total seat allocations (-1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'validfrom'       => new external_value(
                PARAM_INT,
                'Valid from Unix timestamp (-1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'expiresafter'    => new external_value(
                PARAM_INT,
                'Activation deadline timestamp (-1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'validlengthdays' => new external_value(
                PARAM_INT,
                'Seat validity length in days (-1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'cutoffdate'      => new external_value(
                PARAM_INT,
                'Hard expiry cutoff timestamp (-1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'status'          => new external_value(
                PARAM_INT,
                'Status (0 disabled, 1 active, -1 unchanged on update)',
                VALUE_DEFAULT,
                -1
            ),
            'courseids'       => new external_multiple_structure(
                new external_value(PARAM_INT, 'Course ID'),
                'Initial course IDs to bind on create',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Create, update, or delete a seat license via license_service.
     *
     * @param string $action Operation ('create'|'update'|'delete').
     * @param int $licenseid License ID.
     * @param string|null $name License name.
     * @param string|null $reference License reference.
     * @param int $licensetype License type.
     * @param int $allocations Total seat allocations.
     * @param int $validfrom Valid from timestamp.
     * @param int $expiresafter Activation deadline timestamp.
     * @param int $validlengthdays Seat validity days.
     * @param int $cutoffdate Hard expiry cutoff timestamp.
     * @param int $status License status.
     * @param int[] $courseids Initial course IDs on create.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function license_action(
        string $action,
        int $licenseid = 0,
        ?string $name = null,
        ?string $reference = null,
        int $licensetype = -1,
        int $allocations = -1,
        int $validfrom = -1,
        int $expiresafter = -1,
        int $validlengthdays = -1,
        int $cutoffdate = -1,
        int $status = -1,
        array $courseids = []
    ): array {
        global $USER;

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

        self::require_manage_access();
        self::require_seatlicense_available();
        license_manager::require_active_license();

        $normaction = strtolower(trim($params['action']));
        return self::dispatch_license_action($normaction, $params, (int)$USER->id);
    }

    /**
     * Return structure for license_action.
     *
     * @return external_single_structure
     */
    public static function license_action_returns(): external_single_structure {
        return new external_single_structure([
            'success'   => new external_value(PARAM_BOOL, 'True if operation succeeded'),
            'licenseid' => new external_value(PARAM_INT, 'Target license ID'),
            'message'   => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }

    /**
     * Parameter definition for bind.
     *
     * @return external_function_parameters
     */
    public static function bind_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action'    => new external_value(PARAM_ALPHA, 'Action: bind or unbind'),
            'target'    => new external_value(PARAM_ALPHA, 'Target entity: courses, users, or cohorts'),
            'licenseid' => new external_value(PARAM_INT, 'License ID'),
            'targetids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Target entity ID'),
                'Target course, user, or cohort IDs',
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
     * @param int $licenseid License ID.
     * @param int[] $targetids Target IDs.
     * @return array Synchronization summary payload.
     */
    public static function bind(
        string $action,
        string $target,
        int $licenseid,
        array $targetids = []
    ): array {
        global $USER;

        $params = self::validate_parameters(self::bind_parameters(), [
            'action'    => $action,
            'target'    => $target,
            'licenseid' => $licenseid,
            'targetids' => $targetids,
        ]);

        self::require_bind_access();
        self::require_seatlicense_available();
        license_manager::require_active_license();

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
            'success'             => new external_value(PARAM_BOOL, 'True if synchronization succeeded'),
            'affectedusers'       => new external_value(PARAM_INT, 'Count of affected users'),
            'affectedallocations' => new external_value(PARAM_INT, 'Count of affected allocation rows'),
            'availableseats'      => new external_value(PARAM_INT, 'Updated available seats in license'),
            'message'             => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }

    /**
     * Parameter definition for revoke_seat.
     *
     * @return external_function_parameters
     */
    public static function revoke_seat_parameters(): external_function_parameters {
        return new external_function_parameters([
            'licenseid' => new external_value(PARAM_INT, 'License ID'),
            'userid'    => new external_value(PARAM_INT, 'Target user ID'),
            'courseid'  => new external_value(PARAM_INT, 'Optional course ID (0 revokes entire user seat)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Revoke a single course allocation or a user's full seat on a license.
     *
     * @param int $licenseid License ID.
     * @param int $userid Target user ID.
     * @param int $courseid Optional course ID (0 revokes full seat).
     * @return array Result payload with success, releasedseat, and message.
     */
    public static function revoke_seat(int $licenseid, int $userid, int $courseid = 0): array {
        $params = self::validate_parameters(self::revoke_seat_parameters(), [
            'licenseid' => $licenseid,
            'userid'    => $userid,
            'courseid'  => $courseid,
        ]);

        self::require_revoke_access();
        self::require_seatlicense_available();
        license_manager::require_active_license();

        return license_service::revoke_seat(
            (int)$params['licenseid'],
            (int)$params['userid'],
            (int)$params['courseid']
        );
    }

    /**
     * Return structure for revoke_seat.
     *
     * @return external_single_structure
     */
    public static function revoke_seat_returns(): external_single_structure {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL, 'True if revocation succeeded'),
            'releasedseat' => new external_value(PARAM_BOOL, 'True if an active seat returned to the pool'),
            'message'      => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }

    /**
     * Inspect whether enrol_seatlicense is installed and enabled.
     *
     * @return array{installed: bool, enabled: bool, missing: string[]}
     */
    private static function resolve_dependency_status(): array {
        $plugininfo = \core_plugin_manager::instance()->get_plugin_info('enrol_seatlicense');
        $installed = $plugininfo !== null
            && !empty($plugininfo->rootdir)
            && $plugininfo->versiondb !== null
            && class_exists(license_service::class);
        $enabled = $installed && enrol_is_enabled('seatlicense');
        $missing = ($installed && $enabled) ? [] : ['enrol_seatlicense'];

        return [
            'installed' => $installed,
            'enabled'   => $enabled,
            'missing'   => $missing,
        ];
    }

    /**
     * Ensure enrol_seatlicense is installed and enabled before delegating operations.
     *
     * @return void
     * @throws \moodle_exception When plugin is missing or disabled.
     */
    private static function require_seatlicense_available(): void {
        $status = self::resolve_dependency_status();
        if (!$status['installed']) {
            throw new \moodle_exception('seatlicense_not_installed', 'tool_management_console');
        }
        if (!$status['enabled']) {
            throw new \moodle_exception('seatlicense_not_enabled', 'tool_management_console');
        }
    }

    /**
     * Validate console access and read permissions for seat license reporting.
     *
     * @return void
     */
    private static function require_view_access(): void {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);
        self::require_any_capability($context, ['enrol/seatlicense:viewreports', 'moodle/site:config']);
    }

    /**
     * Validate console access and management permissions for license CRUD.
     *
     * @return void
     */
    private static function require_manage_access(): void {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);
        self::require_any_capability($context, ['enrol/seatlicense:config', 'moodle/site:config']);
    }

    /**
     * Validate console access and binding permissions.
     *
     * @return void
     */
    private static function require_bind_access(): void {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);
        self::require_any_capability($context, [
            'enrol/seatlicense:manage',
            'enrol/seatlicense:config',
            'moodle/site:config',
        ]);
    }

    /**
     * Validate console access and seat revocation permissions.
     *
     * @return void
     */
    private static function require_revoke_access(): void {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);
        self::require_any_capability($context, [
            'enrol/seatlicense:unenrol',
            'enrol/seatlicense:manage',
            'moodle/site:config',
        ]);
    }

    /**
     * Require at least one valid capability from the supplied candidate list.
     *
     * @param context_system $context System context.
     * @param string[] $capabilities Candidate capabilities.
     * @return void
     */
    private static function require_any_capability(context_system $context, array $capabilities): void {
        foreach ($capabilities as $capability) {
            if (get_capability_info($capability) && has_capability($capability, $context)) {
                return;
            }
        }
        $fallback = get_capability_info($capabilities[0]) ? $capabilities[0] : 'moodle/site:config';
        require_capability($fallback, $context);
    }

    /**
     * Dispatch license CRUD actions to license_service.
     *
     * @param string $action Normalized action string.
     * @param array $params Validated action parameters.
     * @param int $actorid Acting user ID.
     * @return array CRUD outcome payload.
     */
    private static function dispatch_license_action(string $action, array $params, int $actorid): array {
        return match ($action) {
            'create' => license_service::create_license(self::build_create_payload($params), $actorid),
            'update' => license_service::update_license(
                (int)$params['licenseid'],
                self::build_update_payload($params),
                $actorid
            ),
            'delete' => license_service::delete_license((int)$params['licenseid']),
            default  => throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense'),
        };
    }

    /**
     * Build creation payload mapping sentinel defaults to domain defaults.
     *
     * @param array $params Validated external parameters.
     * @return array Create payload for license_service::create_license.
     */
    private static function build_create_payload(array $params): array {
        $payload = [
            'name'        => (string)($params['name'] ?? ''),
            'reference'   => $params['reference'],
            'allocations' => (int)$params['allocations'],
            'courseids'   => $params['courseids'],
        ];
        $defaults = [
            'licensetype'     => 0,
            'validfrom'       => 0,
            'expiresafter'    => 0,
            'validlengthdays' => 0,
            'cutoffdate'      => 0,
            'status'          => 1,
        ];
        foreach ($defaults as $field => $default) {
            $val = (int)$params[$field];
            $payload[$field] = ($val === -1) ? $default : $val;
        }
        return $payload;
    }

    /**
     * Build partial modification payload containing only explicitly supplied fields.
     *
     * @param array $params Validated external parameters.
     * @return array Modification payload for license_service::update_license.
     */
    private static function build_update_payload(array $params): array {
        $payload = [];
        if ($params['name'] !== null && $params['name'] !== '') {
            $payload['name'] = $params['name'];
        }
        if ($params['reference'] !== null) {
            $payload['reference'] = $params['reference'];
        }

        $intfields = [
            'licensetype',
            'allocations',
            'validfrom',
            'expiresafter',
            'validlengthdays',
            'cutoffdate',
            'status',
        ];
        foreach ($intfields as $field) {
            if ((int)$params[$field] !== -1) {
                $payload[$field] = (int)$params[$field];
            }
        }

        return $payload;
    }

    /**
     * Convert linked course objects into clean associative arrays.
     *
     * @param array $courses Raw course objects from license_service.
     * @return array[] Normalized course rows.
     */
    private static function normalize_courses(array $courses): array {
        $result = [];
        foreach ($courses as $course) {
            $result[] = (array)$course;
        }
        return $result;
    }

    /**
     * Convert linked user objects into typed associative arrays with computed fullname.
     *
     * @param array $users Raw user binding objects from license_service.
     * @return array[] Normalized user rows.
     */
    private static function normalize_users(array $users): array {
        $result = [];
        foreach ($users as $user) {
            $result[] = [
                'id'          => (int)$user->id,
                'licenseid'   => (int)$user->licenseid,
                'userid'      => (int)$user->userid,
                'allocatedby' => (int)$user->allocatedby,
                'timecreated' => (int)$user->timecreated,
                'username'    => (string)$user->username,
                'firstname'   => (string)$user->firstname,
                'lastname'    => (string)$user->lastname,
                'fullname'    => \fullname($user),
                'email'       => (string)$user->email,
                'suspended'   => (int)$user->suspended,
            ];
        }
        return $result;
    }

    /**
     * Convert linked cohort objects into typed associative arrays.
     *
     * @param array $cohorts Raw cohort binding objects from license_service.
     * @return array[] Normalized cohort rows.
     */
    private static function normalize_cohorts(array $cohorts): array {
        $result = [];
        foreach ($cohorts as $cohort) {
            $row = (array)$cohort;
            $row['idnumber'] = isset($row['idnumber']) ? (string)$row['idnumber'] : '';
            $result[] = $row;
        }
        return $result;
    }

    /**
     * Convert seat holder objects and nested course usage rows into associative arrays.
     *
     * @param array $seats Raw seat holder objects from license_service.
     * @return array[] Normalized seat holder rows.
     */
    private static function normalize_seats(array $seats): array {
        $result = [];
        foreach ($seats as $seat) {
            $row = (array)$seat;
            $row['courses'] = self::normalize_courses($row['courses'] ?? []);
            $result[] = $row;
        }
        return $result;
    }

    /**
     * External return structure shared by license inventory rows and detail header.
     *
     * @return external_single_structure
     */
    private static function license_record_structure(): external_single_structure {
        return new external_single_structure([
            'id'                 => new external_value(PARAM_INT, 'License ID'),
            'name'               => new external_value(PARAM_TEXT, 'License name'),
            'reference'          => new external_value(PARAM_TEXT, 'External reference', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'licensetype'        => new external_value(PARAM_INT, 'License type (0 standard, 1 reusable)'),
            'allocations'        => new external_value(PARAM_INT, 'Total seat allocations'),
            'validfrom'          => new external_value(PARAM_INT, 'Valid from timestamp'),
            'expiresafter'       => new external_value(PARAM_INT, 'Activation deadline timestamp'),
            'validlengthdays'    => new external_value(PARAM_INT, 'Seat validity days after activation'),
            'cutoffdate'         => new external_value(PARAM_INT, 'Hard expiry cutoff timestamp'),
            'status'             => new external_value(PARAM_INT, 'Status (0 disabled, 1 active)'),
            'usermodified'       => new external_value(PARAM_INT, 'Modifier user ID'),
            'timecreated'        => new external_value(PARAM_INT, 'Creation timestamp'),
            'timemodified'       => new external_value(PARAM_INT, 'Modification timestamp'),
            'linkedcoursescount' => new external_value(PARAM_INT, 'Linked courses count'),
            'linkeduserscount'   => new external_value(PARAM_INT, 'Linked direct users count'),
            'linkedcohortscount' => new external_value(PARAM_INT, 'Linked cohorts count'),
            'inuseseats'         => new external_value(PARAM_INT, 'Active seats in use'),
            'consumedseats'      => new external_value(PARAM_INT, 'Total consumed seats'),
            'pendingusers'       => new external_value(PARAM_INT, 'Eligible users pending confirmation'),
            'availableseats'     => new external_value(PARAM_INT, 'Remaining available seats'),
            'expiredseats'       => new external_value(PARAM_INT, 'Expired seats count'),
        ]);
    }

    /**
     * External return structure for a linked course row.
     *
     * @return external_single_structure
     */
    private static function linked_course_structure(): external_single_structure {
        return new external_single_structure([
            'id'           => new external_value(PARAM_INT, 'Binding record ID'),
            'licenseid'    => new external_value(PARAM_INT, 'License ID'),
            'courseid'     => new external_value(PARAM_INT, 'Course ID'),
            'enrolid'      => new external_value(PARAM_INT, 'Enrol instance ID'),
            'timecreated'  => new external_value(PARAM_INT, 'Creation timestamp'),
            'fullname'     => new external_value(PARAM_TEXT, 'Course full name'),
            'shortname'    => new external_value(PARAM_TEXT, 'Course short name'),
            'visible'      => new external_value(PARAM_INT, 'Course visibility (0 or 1)'),
            'category'     => new external_value(PARAM_INT, 'Category ID'),
            'categoryname' => new external_value(PARAM_TEXT, 'Category name'),
        ]);
    }

    /**
     * External return structure for a linked direct user row.
     *
     * @return external_single_structure
     */
    private static function linked_user_structure(): external_single_structure {
        return new external_single_structure([
            'id'          => new external_value(PARAM_INT, 'Binding record ID'),
            'licenseid'   => new external_value(PARAM_INT, 'License ID'),
            'userid'      => new external_value(PARAM_INT, 'User ID'),
            'allocatedby' => new external_value(PARAM_INT, 'Actor user ID'),
            'timecreated' => new external_value(PARAM_INT, 'Creation timestamp'),
            'username'    => new external_value(PARAM_TEXT, 'Username'),
            'firstname'   => new external_value(PARAM_TEXT, 'First name'),
            'lastname'    => new external_value(PARAM_TEXT, 'Last name'),
            'fullname'    => new external_value(PARAM_TEXT, 'Full name'),
            'email'       => new external_value(PARAM_TEXT, 'Email address'),
            'suspended'   => new external_value(PARAM_INT, 'Suspended flag (0 or 1)'),
        ]);
    }

    /**
     * External return structure for a linked cohort row.
     *
     * @return external_single_structure
     */
    private static function linked_cohort_structure(): external_single_structure {
        return new external_single_structure([
            'id'           => new external_value(PARAM_INT, 'Binding record ID'),
            'licenseid'    => new external_value(PARAM_INT, 'License ID'),
            'cohortid'     => new external_value(PARAM_INT, 'Cohort ID'),
            'allocatedby'  => new external_value(PARAM_INT, 'Actor user ID'),
            'timecreated'  => new external_value(PARAM_INT, 'Creation timestamp'),
            'name'         => new external_value(PARAM_TEXT, 'Cohort name'),
            'idnumber'     => new external_value(PARAM_TEXT, 'Cohort ID number', VALUE_OPTIONAL, '', NULL_ALLOWED),
            'visible'      => new external_value(PARAM_INT, 'Cohort visibility (0 or 1)'),
            'memberscount' => new external_value(PARAM_INT, 'Active cohort member count'),
        ]);
    }

    /**
     * External return structure for a seat holder row including nested course usage.
     *
     * @return external_single_structure
     */
    private static function seat_holder_structure(): external_single_structure {
        return new external_single_structure([
            'userid'           => new external_value(PARAM_INT, 'User ID'),
            'username'         => new external_value(PARAM_TEXT, 'Username'),
            'firstname'        => new external_value(PARAM_TEXT, 'First name'),
            'lastname'         => new external_value(PARAM_TEXT, 'Last name'),
            'fullname'         => new external_value(PARAM_TEXT, 'Full name'),
            'email'            => new external_value(PARAM_TEXT, 'Email address'),
            'seatstate'        => new external_value(PARAM_ALPHANUMEXT, 'Seat state: in_use, pending, expired, revoked'),
            'allocsource'      => new external_value(PARAM_ALPHA, 'Primary source: user or cohort'),
            'cohortid'         => new external_value(PARAM_INT, 'Cohort ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'cohortname'       => new external_value(PARAM_TEXT, 'Cohort name', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'source'           => new external_value(PARAM_TEXT, 'Display origin label'),
            'activatedcourses' => new external_value(PARAM_INT, 'Activated courses count'),
            'inusecourses'     => new external_value(PARAM_INT, 'Active in-use courses count'),
            'pendingcourses'   => new external_value(PARAM_INT, 'Pending confirmation courses count'),
            'totalcourses'     => new external_value(PARAM_INT, 'Total linked courses for holder'),
            'timeallocated'    => new external_value(PARAM_INT, 'First allocation timestamp'),
            'timestarted'      => new external_value(PARAM_INT, 'First seat activation timestamp'),
            'timeexpires'      => new external_value(PARAM_INT, 'Seat expiration timestamp'),
            'progress'         => new external_value(PARAM_INT, 'Average completion progress percentage'),
            'courses'          => new external_multiple_structure(self::seat_holder_course_structure()),
        ]);
    }

    /**
     * External return structure for a single course allocation inside a seat holder row.
     *
     * @return external_single_structure
     */
    private static function seat_holder_course_structure(): external_single_structure {
        return new external_single_structure([
            'allocid'             => new external_value(PARAM_INT, 'Allocation record ID'),
            'courseid'            => new external_value(PARAM_INT, 'Course ID'),
            'coursename'          => new external_value(PARAM_TEXT, 'Course full name'),
            'shortname'           => new external_value(PARAM_TEXT, 'Course short name'),
            'state'               => new external_value(PARAM_ALPHANUMEXT, 'Allocation state: allocated, in_use, expired, revoked'),
            'allocsource'         => new external_value(PARAM_ALPHA, 'Allocation source: user or cohort'),
            'cohortid'            => new external_value(PARAM_INT, 'Cohort ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'cohortname'          => new external_value(PARAM_TEXT, 'Cohort name', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'userenrolmentid'     => new external_value(PARAM_INT, 'User enrolment ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'timeallocated'       => new external_value(PARAM_INT, 'Allocation timestamp'),
            'timestarted'         => new external_value(PARAM_INT, 'Activation timestamp'),
            'timeexpires'         => new external_value(PARAM_INT, 'Expiration timestamp'),
            'timeended'           => new external_value(PARAM_INT, 'Revocation or expiration timestamp'),
            'completedactivities' => new external_value(PARAM_INT, 'Completed activities count'),
            'totalactivities'     => new external_value(PARAM_INT, 'Total tracked activities count'),
            'coursecompleted'     => new external_value(PARAM_BOOL, 'True if course is completed'),
            'timecompleted'       => new external_value(PARAM_INT, 'Course completion timestamp'),
            'progress'            => new external_value(PARAM_INT, 'Course completion percentage'),
        ]);
    }
}
