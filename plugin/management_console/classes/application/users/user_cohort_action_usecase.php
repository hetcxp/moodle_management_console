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
 * Use case for managing user cohort memberships within transactional boundaries.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\application\users;

use moodle_exception;
use required_capability_exception;
use Throwable;
use tool_management_console\repository\user_repository;

/**
 * User cohort action use case class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_cohort_action_usecase {
    /**
     * Execute cohort membership modification for a user.
     *
     * Validates input parameters, verifies membership actions ('add' or 'remove'),
     * and performs atomic database updates with safe rollback handling.
     *
     * @param array $params Parameter map with 'action', 'userid', and 'cohortids'.
     * @return array Result map with 'success', 'message', and 'affectedcount'.
     * @throws required_capability_exception If authorization checks fail.
     * @throws moodle_exception If permission checks fail.
     */
    public static function execute(array $params): array {
        global $DB;

        $validationerror = self::validate_basic_inputs($params);
        if ($validationerror !== null) {
            return $validationerror;
        }

        $resolved = self::resolve_target_cohorts($params);
        if ($resolved['error'] !== null) {
            return $resolved['error'];
        }

        $userid = (int)$params['userid'];
        $action = (string)$params['action'];
        $user = user_repository::get_user_strict($userid);
        $transaction = null;

        try {
            $transaction = $DB->start_delegated_transaction();
            $affected = self::apply_cohort_action($action, (int)$user->id, $resolved['cohortids']);
            $transaction->allow_commit();

            return self::build_response(true, 'Cohorts updated for user.', $affected);
        } catch (Throwable $e) {
            return self::handle_execution_exception($transaction, $e);
        }
    }

    /**
     * Validate required user ID and cohort action parameters.
     *
     * @param array $params Input parameter dictionary.
     * @return array|null Normalised error response or null when inputs are valid.
     */
    private static function validate_basic_inputs(array $params): ?array {
        $userid = isset($params['userid']) ? (int)$params['userid'] : 0;
        if ($userid <= 0) {
            return self::build_response(false, 'Valid user ID is required.', 0);
        }

        $action = isset($params['action']) ? (string)$params['action'] : '';
        $allowed = ['add', 'remove'];
        if (!in_array($action, $allowed, true)) {
            return self::build_response(false, 'Invalid cohort action.', 0);
        }

        return null;
    }

    /**
     * Sanitize requested cohort IDs and intersect against existing cohorts in repository.
     *
     * @param array $params Input parameter dictionary.
     * @return array Map with 'error' (array|null) and 'cohortids' (int[]).
     */
    private static function resolve_target_cohorts(array $params): array {
        $rawcohortids = isset($params['cohortids']) ? (array)$params['cohortids'] : [];
        $cohortids = array_values(array_unique(array_filter(
            array_map('intval', $rawcohortids),
            fn($id) => $id > 0
        )));

        if (empty($cohortids)) {
            return [
                'error'     => self::build_response(true, 'No cohorts to process.', 0),
                'cohortids' => [],
            ];
        }

        $existingcohorts = user_repository::get_existing_cohort_ids($cohortids);
        $validids = array_values(array_intersect($cohortids, $existingcohorts));

        if (empty($validids)) {
            return [
                'error'     => self::build_response(false, 'None of the specified cohorts exist.', 0),
                'cohortids' => [],
            ];
        }

        return ['error' => null, 'cohortids' => $validids];
    }

    /**
     * Apply the requested membership action across all validated cohort IDs.
     *
     * @param string $action Cohort action ('add' or 'remove').
     * @param int $userid Target user ID.
     * @param array $cohortids Validated existing cohort IDs.
     * @return int Count of modified cohort memberships.
     */
    private static function apply_cohort_action(string $action, int $userid, array $cohortids): int {
        $affected = 0;
        foreach ($cohortids as $cohortid) {
            if (self::toggle_cohort_membership($action, $cohortid, $userid)) {
                $affected++;
            }
        }
        return $affected;
    }

    /**
     * Add or remove a single cohort membership when current state differs.
     *
     * @param string $action Cohort action ('add' or 'remove').
     * @param int $cohortid Target cohort ID.
     * @param int $userid Target user ID.
     * @return bool True if membership state changed.
     */
    private static function toggle_cohort_membership(string $action, int $cohortid, int $userid): bool {
        $ismember = cohort_is_member($cohortid, $userid);
        if ($action === 'add' && !$ismember) {
            cohort_add_member($cohortid, $userid);
            return true;
        }
        if ($action === 'remove' && $ismember) {
            cohort_remove_member($cohortid, $userid);
            return true;
        }
        return false;
    }

    /**
     * Rollback active transaction if not yet disposed.
     *
     * @param \moodle_transaction|null $transaction Active delegated transaction or null.
     * @param Throwable $e Exception triggering rollback.
     * @return void
     */
    private static function rollback_safely($transaction, Throwable $e): void {
        if (!$transaction || $transaction->is_disposed()) {
            return;
        }
        try {
            $transaction->rollback($e);
        } catch (Throwable $rollbackex) {
            debugging('Transaction rollback failed: ' . $rollbackex->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Rollback transaction, rethrow permission exceptions, and return error payload.
     *
     * @param \moodle_transaction|null $transaction Active delegated transaction or null.
     * @param Throwable $e Caught exception.
     * @return array Normalised error response array.
     * @throws required_capability_exception If authorization checks fail.
     * @throws moodle_exception If permission checks fail.
     */
    private static function handle_execution_exception($transaction, Throwable $e): array {
        self::rollback_safely($transaction, $e);

        $isnoperm = ($e instanceof moodle_exception && $e->errorcode === 'nopermissions');
        if ($e instanceof required_capability_exception || $isnoperm) {
            throw $e;
        }

        debugging('Cohort update failed: ' . get_class($e) . ' (' . $e->getCode() . ')', DEBUG_DEVELOPER);
        return self::build_response(false, 'Failed to modify user cohorts.', 0);
    }

    /**
     * Build standard usecase response array.
     *
     * @param bool $success Operation outcome.
     * @param string $message Summary message.
     * @param int $affectedcount Number of affected items.
     * @return array Standard response dictionary.
     */
    private static function build_response(bool $success, string $message, int $affectedcount): array {
        return [
            'success'       => $success,
            'message'       => $message,
            'affectedcount' => $affectedcount,
        ];
    }
}
