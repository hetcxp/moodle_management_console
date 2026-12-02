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
 * External service for permissions in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Permissions external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class permissions extends external_api {
    /**
     * Describe the parameters for get_permissions external function.
     *
     * @return external_function_parameters
     */
    public static function get_permissions_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Return capability and license permissions for the current user.
     *
     * @return array
     */
    public static function get_permissions(): array {
        global $USER;

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);

        $issiteadmin = is_siteadmin($USER->id);
        $capabilities = self::resolve_capability_flags($context, $issiteadmin);
        $license = self::resolve_license_metadata();

        return array_merge($capabilities, $license);
    }

    /**
     * Resolve capability flags for the current user in the system context.
     *
     * @param context_system $context System context.
     * @param bool $issiteadmin Whether the current user is a site administrator.
     * @return array
     */
    private static function resolve_capability_flags(context_system $context, bool $issiteadmin): array {
        $capmap = [
            'can_config_site'       => 'moodle/site:config',
            'can_view_courses'      => 'moodle/course:view',
            'can_create_courses'    => 'moodle/course:create',
            'can_delete_courses'    => 'moodle/course:delete',
            'can_manage_categories' => 'moodle/category:manage',
            'can_view_users'        => 'moodle/user:viewalldetails',
            'can_update_users'      => 'moodle/user:update',
            'can_delete_users'      => 'moodle/user:delete',
            'can_view_cohorts'      => 'moodle/cohort:view',
            'can_view_reports'      => 'moodle/site:config',
        ];

        $flags = ['is_siteadmin' => (int)$issiteadmin];
        foreach ($capmap as $key => $capability) {
            $flags[$key] = (int)has_capability($capability, $context);
        }

        $flags['can_update_courses'] = (int)self::has_any_capability(
            $context,
            ['moodle/course:update', 'moodle/course:visibility']
        );
        $flags['can_view_competencies'] = (int)($issiteadmin || self::has_any_capability(
            $context,
            ['moodle/competency:competencyview', 'moodle/competency:competencymanage']
        ));
        $flags['can_manage_competencies'] = (int)($issiteadmin || has_capability(
            'moodle/competency:competencymanage',
            $context
        ));

        return $flags;
    }

    /**
     * Check whether the user holds at least one capability in the list.
     *
     * @param context_system $context System context.
     * @param string[] $capabilities Capability names to evaluate.
     * @return bool
     */
    private static function has_any_capability(context_system $context, array $capabilities): bool {
        foreach ($capabilities as $capability) {
            if (has_capability($capability, $context)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Resolve license status metadata and site identifier.
     *
     * @return array
     */
    private static function resolve_license_metadata(): array {
        $license = \tool_management_console\license_manager::get_license_info();
        $expiresat = 0;
        if (isset($license['expires_at'])) {
            $expiresat = (int)$license['expires_at'];
        }
        $daysleft = 0;
        if (isset($license['days_left'])) {
            $daysleft = (int)$license['days_left'];
        }

        return [
            'is_licensed'        => (int)(!empty($license['valid'])),
            'license_status'     => (string)$license['status'],
            'license_expires_at' => $expiresat,
            'license_days_left'  => $daysleft,
            'site_identifier'    => \tool_management_console\license_manager::get_site_identifier(),
        ];
    }

    /**
     * Describe the return structure for get_permissions external function.
     *
     * @return external_single_structure
     */
    public static function get_permissions_returns(): external_single_structure {
        return new external_single_structure([
            'is_siteadmin'          => new external_value(PARAM_INT, '1 if site administrator'),
            'can_config_site'       => new external_value(PARAM_INT, '1 if user can configure site'),
            'can_view_courses'      => new external_value(PARAM_INT, '1 if user can view courses'),
            'can_create_courses'    => new external_value(PARAM_INT, '1 if user can create courses'),
            'can_update_courses'    => new external_value(PARAM_INT, '1 if user can edit/hide courses'),
            'can_delete_courses'    => new external_value(PARAM_INT, '1 if user can delete courses'),
            'can_manage_categories' => new external_value(PARAM_INT, '1 if user can manage categories'),
            'can_view_users'        => new external_value(PARAM_INT, '1 if user can view users list'),
            'can_update_users'      => new external_value(PARAM_INT, '1 if user can edit/suspend users'),
            'can_delete_users'      => new external_value(PARAM_INT, '1 if user can delete users'),
            'can_view_cohorts'      => new external_value(PARAM_INT, '1 if user can view cohorts'),
            'can_view_competencies'    => new external_value(PARAM_INT, '1 if user can view competencies'),
            'can_manage_competencies'  => new external_value(PARAM_INT, '1 if user can manage competencies'),
            'can_view_reports'         => new external_value(PARAM_INT, '1 if can view reports'),
            'is_licensed'              => new external_value(PARAM_INT, '1 if license active'),
            'license_status'           => new external_value(PARAM_TEXT, 'License status string'),
            'license_expires_at'       => new external_value(PARAM_INT, 'Unix expiry timestamp'),
            'license_days_left'        => new external_value(PARAM_INT, 'Days remaining'),
            'site_identifier'          => new external_value(PARAM_TEXT, 'Moodle siteidentifier'),
        ]);
    }
}
