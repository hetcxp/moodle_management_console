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
 * External service for user learning plans in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_user;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * User learning plans external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_plans extends external_api {
    /**
     * Parameter definition for user_plan_action.
     *
     * @return external_function_parameters
     */
    public static function user_plan_action_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action'       => new external_value(PARAM_ALPHANUMEXT, 'Action: assign_competency, remove_competency'),
            'userid'       => new external_value(PARAM_INT, 'User ID (for single user operation)', VALUE_DEFAULT, 0),
            'competencyid' => new external_value(PARAM_INT, 'Competency ID'),
            'userids'      => new external_multiple_structure(
                new external_value(PARAM_INT, 'User ID'),
                'List of user IDs for batch operations',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Assign or remove a competency to/from a user's dedicated personal learning plan.
     *
     * @param string $action
     * @param int $userid
     * @param int $competencyid
     * @param array $userids
     * @return array
     * @throws \moodle_exception
     */
    public static function user_plan_action(
        string $action,
        int $userid = 0,
        int $competencyid = 0,
        array $userids = []
    ): array {
        $params = self::validate_parameters(self::user_plan_action_parameters(), [
            'action'       => $action,
            'userid'       => $userid,
            'competencyid' => $competencyid,
            'userids'      => $userids,
        ]);

        $act = $params['action'];
        $cid = (int)$params['competencyid'];
        $uids = self::resolve_target_user_ids($params);
        $planname = 'Plan de Competencias Personales';
        $lastplanid = 0;
        $anyalreadyexisted = false;

        \tool_management_console\license_manager::require_active_license();

        foreach ($uids as $uid) {
            $outcome = self::process_single_user_plan_action($uid, $act, $cid, $planname);
            $lastplanid = $outcome['planid'];
            if ($outcome['alreadyexisted']) {
                $anyalreadyexisted = true;
            }
        }

        return [
            'planid'          => (int)$lastplanid,
            'competencyid'    => $cid,
            'already_existed' => (bool)$anyalreadyexisted,
            'success'         => true,
            'processed_count' => count($uids),
        ];
    }

    /**
     * Resolve and deduplicate target user IDs from batch or single-user parameters.
     *
     * @param array $params
     * @return array
     * @throws \moodle_exception
     */
    private static function resolve_target_user_ids(array $params): array {
        if (!empty($params['userids'])) {
            return array_values(array_filter(array_unique(array_map('intval', $params['userids']))));
        }
        if (!empty($params['userid'])) {
            return [(int)$params['userid']];
        }

        throw new \moodle_exception('missingparam', 'error', '', 'userid');
    }

    /**
     * Validate capability and execute a plan competency mutation for a single user.
     *
     * @param int $uid
     * @param string $act
     * @param int $cid
     * @param string $planname
     * @return array
     * @throws \moodle_exception
     */
    private static function process_single_user_plan_action(int $uid, string $act, int $cid, string $planname): array {
        $context = context_user::instance($uid);
        self::validate_context($context);
        require_capability('moodle/competency:planmanage', $context);

        $targetplan = self::find_adhoc_personal_plan($uid, $planname);

        if ($act === 'assign_competency') {
            return self::assign_competency_to_user_plan($uid, $targetplan, $cid, $planname);
        }
        if ($act === 'remove_competency') {
            return [
                'planid'         => self::remove_competency_from_user_plan($targetplan, $cid),
                'alreadyexisted' => false,
            ];
        }

        throw new \moodle_exception('invalidaction', 'error');
    }

    /**
     * Locate a user's ad-hoc personal competency plan (without template).
     *
     * @param int $uid
     * @param string $planname
     * @return mixed
     */
    private static function find_adhoc_personal_plan(int $uid, string $planname): mixed {
        $plans = \core_competency\api::list_user_plans($uid);
        foreach ($plans as $plan) {
            $name = self::get_plan_property($plan, 'name', '');
            $templateid = self::get_plan_property($plan, 'templateid', null);
            if (empty($templateid) && $name === $planname) {
                return $plan;
            }
        }

        return null;
    }

    /**
     * Read a field from either a core_competency persistent model or stdClass record.
     *
     * @param mixed $plan
     * @param string $property
     * @param mixed $default
     * @return mixed
     */
    private static function get_plan_property(mixed $plan, string $property, mixed $default = null): mixed {
        if (is_object($plan) && method_exists($plan, 'get')) {
            return $plan->get($property);
        }
        if (is_object($plan) && isset($plan->$property)) {
            return $plan->$property;
        }

        return $default;
    }

    /**
     * Ensure an active personal plan exists and link the competency to it.
     *
     * @param int $uid
     * @param mixed $targetplan
     * @param int $cid
     * @param string $planname
     * @return array
     */
    private static function assign_competency_to_user_plan(int $uid, mixed $targetplan, int $cid, string $planname): array {
        if (!$targetplan) {
            $targetplan = self::create_adhoc_personal_plan($uid, $planname);
        }

        $planid = (int)self::get_plan_property($targetplan, 'id', 0);
        self::reopen_plan_if_completed($targetplan, $planid);

        $exists = self::is_competency_in_plan($planid, $cid);
        if (!$exists) {
            \core_competency\api::add_competency_to_plan($planid, $cid);
        }

        return [
            'planid'         => $planid,
            'alreadyexisted' => $exists,
        ];
    }

    /**
     * Create a new ad-hoc personal learning plan for a user.
     *
     * @param int $uid
     * @param string $planname
     * @return mixed
     */
    private static function create_adhoc_personal_plan(int $uid, string $planname): mixed {
        $record = new \stdClass();
        $record->userid = $uid;
        $record->name = $planname;
        $record->description = 'Plan individual ad-hoc para seguimiento y acreditación de competencias personales.';
        $record->descriptionformat = FORMAT_HTML;
        $record->status = defined('\core_competency\plan::STATUS_ACTIVE')
            ? \core_competency\plan::STATUS_ACTIVE
            : 1;

        return \core_competency\api::create_plan($record);
    }

    /**
     * Reopen a personal learning plan when its current status is completed.
     *
     * @param mixed $targetplan
     * @param int $planid
     * @return void
     */
    private static function reopen_plan_if_completed(mixed $targetplan, int $planid): void {
        $status = (int)self::get_plan_property($targetplan, 'status', 1);
        $completestatus = defined('\core_competency\plan::STATUS_COMPLETE')
            ? \core_competency\plan::STATUS_COMPLETE
            : 2;
        if ($status === $completestatus) {
            \core_competency\api::reopen_plan($planid);
        }
    }

    /**
     * Remove a competency from an ad-hoc plan and delete the plan if empty.
     *
     * @param mixed $targetplan
     * @param int $cid
     * @return int
     */
    private static function remove_competency_from_user_plan(mixed $targetplan, int $cid): int {
        global $DB;

        if (!$targetplan) {
            return 0;
        }

        $planid = (int)self::get_plan_property($targetplan, 'id', 0);
        if (self::is_competency_in_plan($planid, $cid)) {
            \core_competency\api::remove_competency_from_plan($planid, $cid);
        }

        $remaining = $DB->count_records('competency_plancomp', ['planid' => $planid]);
        if ($remaining === 0) {
            \core_competency\api::delete_plan($planid);
            return 0;
        }

        return $planid;
    }

    /**
     * Check whether a competency is already linked to a learning plan.
     *
     * @param int $planid
     * @param int $competencyid
     * @return bool
     */
    private static function is_competency_in_plan(int $planid, int $competencyid): bool {
        global $DB;

        return $DB->record_exists('competency_plancomp', [
            'planid'       => $planid,
            'competencyid' => $competencyid,
        ]);
    }

    /**
     * Return structure for user_plan_action.
     *
     * @return external_single_structure
     */
    public static function user_plan_action_returns(): external_single_structure {
        return new external_single_structure([
            'planid'          => new external_value(PARAM_INT, 'Plan ID'),
            'competencyid'    => new external_value(PARAM_INT, 'Competency ID'),
            'already_existed' => new external_value(PARAM_BOOL, 'True if already in plan'),
            'success'         => new external_value(PARAM_BOOL, 'True if operation succeeded'),
            'processed_count' => new external_value(PARAM_INT, 'Count of processed users', VALUE_DEFAULT, 1),
        ]);
    }
}
