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
 * Privacy Subsystem implementation for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\privacy;

use context;
use core\context\system;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadata_provider;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Privacy API provider for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    core_userlist_provider,
    metadata_provider,
    plugin_provider {
    /**
     * Returns metadata about the personal data stored by this plugin.
     *
     * @param collection $collection The initialised collection to add items to.
     * @return collection A listing of user data stored through this plugin.
     */
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'enrol_seatlicense_user',
            [
                'licenseid'   => 'privacy:metadata:enrol_seatlicense_user:licenseid',
                'userid'      => 'privacy:metadata:enrol_seatlicense_user:userid',
                'allocatedby' => 'privacy:metadata:enrol_seatlicense_user:allocatedby',
                'timecreated' => 'privacy:metadata:enrol_seatlicense_user:timecreated',
            ],
            'privacy:metadata:enrol_seatlicense_user'
        );

        $collection->add_database_table(
            'enrol_seatlicense_alloc',
            [
                'licenseid'       => 'privacy:metadata:enrol_seatlicense_alloc:licenseid',
                'userid'          => 'privacy:metadata:enrol_seatlicense_alloc:userid',
                'courseid'        => 'privacy:metadata:enrol_seatlicense_alloc:courseid',
                'cohortid'        => 'privacy:metadata:enrol_seatlicense_alloc:cohortid',
                'allocsource'     => 'privacy:metadata:enrol_seatlicense_alloc:allocsource',
                'state'           => 'privacy:metadata:enrol_seatlicense_alloc:state',
                'userenrolmentid' => 'privacy:metadata:enrol_seatlicense_alloc:userenrolmentid',
                'timeallocated'   => 'privacy:metadata:enrol_seatlicense_alloc:timeallocated',
                'timestarted'     => 'privacy:metadata:enrol_seatlicense_alloc:timestarted',
                'timeexpires'     => 'privacy:metadata:enrol_seatlicense_alloc:timeexpires',
                'timeended'       => 'privacy:metadata:enrol_seatlicense_alloc:timeended',
                'timemodified'    => 'privacy:metadata:enrol_seatlicense_alloc:timemodified',
            ],
            'privacy:metadata:enrol_seatlicense_alloc'
        );

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid The user ID to search.
     * @return contextlist The contextlist containing matching contexts.
     */
    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        $hasdata = $DB->record_exists('enrol_seatlicense_user', ['userid' => $userid])
            || $DB->record_exists('enrol_seatlicense_alloc', ['userid' => $userid]);

        if ($hasdata) {
            $contextlist->add_system_context();
        }

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a specific context.
     *
     * @param userlist $userlist The userlist to add users to.
     * @return void
     */
    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {enrol_seatlicense_user}', []);
        $userlist->add_from_sql('userid', 'SELECT DISTINCT userid FROM {enrol_seatlicense_alloc}', []);
    }

    /**
     * Export all user data for the specified user in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts to export information for.
     * @return void
     */
    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        if (empty($contextlist->count())) {
            return;
        }

        $sysctx = system::instance();
        $contextids = array_map('intval', $contextlist->get_contextids());
        if (!in_array((int)$sysctx->id, $contextids, true)) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        $pluginname = get_string('pluginname', 'enrol_seatlicense');

        self::export_user_bindings($sysctx, $userid, $pluginname);
        self::export_user_allocations($sysctx, $userid, $pluginname);
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param context $context The specific context to delete data for.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_all_users_in_context(context $context): void {
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        allocation_repository::delete_all();
        binding_repository::delete_all_users();
        binding_repository::anonymize_all_actor_references();
        license_repository::anonymize_all_actor_references();
    }

    /**
     * Delete all user data for the specified user in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user information to delete.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (empty($contextlist->count())) {
            return;
        }

        $sysctx = system::instance();
        $contextids = array_map('intval', $contextlist->get_contextids());
        if (!in_array((int)$sysctx->id, $contextids, true)) {
            return;
        }

        $userid = (int)$contextlist->get_user()->id;
        self::purge_user_records([$userid]);
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user IDs to delete.
     * @return void
     */
    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel != CONTEXT_SYSTEM) {
            return;
        }

        self::purge_user_records($userlist->get_userids());
    }

    /**
     * Export direct license bindings for a given user.
     *
     * @param system $sysctx The system context.
     * @param int $userid The user ID.
     * @param string $pluginname Localized plugin name.
     * @return void
     */
    private static function export_user_bindings(system $sysctx, int $userid, string $pluginname): void {
        $bindingsql = "SELECT u.id, u.licenseid, l.name AS licensename, l.reference,
                              u.allocatedby, u.timecreated
                         FROM {enrol_seatlicense_user} u
                    LEFT JOIN {enrol_seatlicense} l ON l.id = u.licenseid
                        WHERE u.userid = :userid
                     ORDER BY u.id ASC";
        $records = self::fetch_records_by_userid($bindingsql, $userid);
        if (empty($records)) {
            return;
        }

        $items = [];
        foreach ($records as $record) {
            $items[] = (object)[
                'licenseid'   => (int)$record->licenseid,
                'licensename' => $record->licensename,
                'reference'   => $record->reference,
                'allocatedby' => (int)$record->allocatedby,
                'timecreated' => self::format_timestamp((int)$record->timecreated),
            ];
        }

        $subcontext = [
            $pluginname,
            get_string('privacy:path:userbindings', 'enrol_seatlicense'),
        ];
        writer::with_context($sysctx)->export_data($subcontext, (object)['bindings' => $items]);
    }

    /**
     * Export per-course seat allocations for a given user.
     *
     * @param system $sysctx The system context.
     * @param int $userid The user ID.
     * @param string $pluginname Localized plugin name.
     * @return void
     */
    private static function export_user_allocations(system $sysctx, int $userid, string $pluginname): void {
        $allocsql = "SELECT a.id, a.licenseid, l.name AS licensename, a.courseid, c.fullname AS coursename,
                            a.cohortid, a.allocsource, a.state, a.userenrolmentid,
                            a.timeallocated, a.timestarted, a.timeexpires, a.timeended, a.timemodified
                       FROM {enrol_seatlicense_alloc} a
                  LEFT JOIN {enrol_seatlicense} l ON l.id = a.licenseid
                  LEFT JOIN {course} c ON c.id = a.courseid
                      WHERE a.userid = :userid
                   ORDER BY a.id ASC";
        $records = self::fetch_records_by_userid($allocsql, $userid);
        if (empty($records)) {
            return;
        }

        $items = [];
        foreach ($records as $record) {
            $items[] = (object)[
                'licenseid'       => (int)$record->licenseid,
                'licensename'     => $record->licensename,
                'courseid'        => (int)$record->courseid,
                'coursename'      => $record->coursename,
                'cohortid'        => $record->cohortid !== null ? (int)$record->cohortid : null,
                'allocsource'     => $record->allocsource,
                'state'           => $record->state,
                'userenrolmentid' => $record->userenrolmentid !== null ? (int)$record->userenrolmentid : null,
                'timeallocated'   => self::format_timestamp((int)$record->timeallocated),
                'timestarted'     => self::format_timestamp((int)$record->timestarted),
                'timeexpires'     => self::format_timestamp((int)$record->timeexpires),
                'timeended'       => self::format_timestamp((int)$record->timeended),
                'timemodified'    => self::format_timestamp((int)$record->timemodified),
            ];
        }

        $subcontext = [
            $pluginname,
            get_string('privacy:path:allocations', 'enrol_seatlicense'),
        ];
        writer::with_context($sysctx)->export_data($subcontext, (object)['allocations' => $items]);
    }

    /**
     * Delete user-owned allocation/binding rows and anonymize actor references.
     *
     * @param array $userids List of user IDs to delete/anonymize.
     * @return void
     */
    private static function purge_user_records(array $userids): void {
        $cleanids = array_values(array_unique(array_filter(
            array_map('intval', $userids),
            static fn(int $id): bool => $id > 0
        )));

        if (empty($cleanids)) {
            return;
        }

        allocation_repository::delete_by_users($cleanids);
        binding_repository::delete_by_users($cleanids);
        binding_repository::anonymize_actor_references($cleanids);
        license_repository::anonymize_actor_references($cleanids);
    }

    /**
     * Fetch user-scoped privacy export records via a parameterized query.
     *
     * @param string $sql Parameterized SQL query expecting :userid.
     * @param int $userid Target user ID.
     * @return array Matching database records.
     */
    private static function fetch_records_by_userid(string $sql, int $userid): array {
        global $DB;
        return $DB->get_records_sql($sql, ['userid' => $userid]);
    }

    /**
     * Format a Unix timestamp for privacy export, returning null when unset.
     *
     * @param int $timestamp Unix timestamp.
     * @return string|null Formatted datetime string or null.
     */
    private static function format_timestamp(int $timestamp): ?string {
        if ($timestamp <= 0) {
            return null;
        }
        return transform::datetime($timestamp);
    }
}
