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
 * External service for autologin in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Autologin external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autologin extends external_api {
    /**
     * Describes the parameters for get_autologin_url.
     *
     * @return external_function_parameters
     */
    public static function get_autologin_url_parameters(): external_function_parameters {
        return new external_function_parameters([
            'destination' => new external_value(PARAM_URL, 'Destination path'),
        ]);
    }

    /**
     * Generate autologin URL for destination.
     *
     * @param string $destination
     * @return array
     * @throws \moodle_exception
     * @throws \required_capability_exception
     */
    public static function get_autologin_url($destination): array {
        global $USER, $CFG;

        $params = self::validate_parameters(self::get_autologin_url_parameters(), [
            'destination' => $destination,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_login(null, false);
        if (!is_siteadmin() && !has_capability('tool/management_console:access', $context)) {
            throw new \required_capability_exception($context, 'tool/management_console:access', 'nopermissions', '');
        }

        // Security TD-AUTH-001: Validate destination to prevent open redirect.
        $dest = trim($params['destination']);
        if (!self::is_internal_redirect_destination($dest)) {
            throw new \invalid_parameter_exception('The destination redirect URL must be internal to this Moodle site.');
        }

        require_once($CFG->dirroot . '/user/lib.php');
        $key = self::get_or_create_autologin_token((int)$USER->id);

        // Endpoint de autologin en plugin root: admin/tool/management_console/autologin.php.
        $autologinurl = new \moodle_url('/admin/tool/management_console/autologin.php', [
            'token' => $key,
            'redirect' => $dest,
        ]);

        return [
            'url' => $autologinurl->out(false),
        ];
    }

    /**
     * Validate that redirect destination is a safe internal relative path or same-host URL.
     *
     * @param string $dest
     * @return bool
     */
    private static function is_internal_redirect_destination(string $dest): bool {
        global $CFG;

        if (str_starts_with($dest, '/') && !str_starts_with($dest, '//') && !str_starts_with($dest, '/\\')) {
            return true;
        }

        $parseddest = parse_url($dest);
        $parsedwww = parse_url($CFG->wwwroot);
        if (empty($parseddest['host']) || empty($parsedwww['host'])) {
            return false;
        }

        return strcasecmp($parseddest['host'], $parsedwww['host']) === 0;
    }

    /**
     * Retrieve an existing autologin user key or create a new short-lived token.
     *
     * @param int $userid
     * @return string
     */
    private static function get_or_create_autologin_token(int $userid): string {
        $key = get_user_key('tool/management_console', $userid);
        if (!$key) {
            $key = create_user_key('tool/management_console', $userid, null, null, time() + 900);
        }

        return $key;
    }

    /**
     * Describes the return structure for get_autologin_url.
     *
     * @return external_single_structure
     */
    public static function get_autologin_url_returns(): external_single_structure {
        return new external_single_structure([
            'url' => new external_value(PARAM_URL, 'Autologin URL'),
        ]);
    }
}
