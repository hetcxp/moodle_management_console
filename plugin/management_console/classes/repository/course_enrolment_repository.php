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
 * Course enrolment and progress repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specialized in course enrolments, completions, and user activity metrics.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_enrolment_repository {
    /**
     * Get detailed list of enrolled users in a course.
     *
     * @param int $courseid
     * @param int $limitfrom
     * @param int $limitnum
     * @return array
     */
    public static function get_course_enrolled_users_detail(int $courseid, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;
        $sqlusers = "
            SELECT u.id, u.firstname, u.lastname, u.email,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                   MIN(ue.status) as enrolstatus,
                   MIN(ue.timestart) as timestart,
                   MAX(ue.timeend) as timeend,
                   MIN(ue.timecreated) as timecreated,
                   MAX(COALESCE(ula.timeaccess, 0)) as lastaccess,
                   COALESCE(ccmp.timecompleted, 0) as timecompleted
              FROM {user} u
              JOIN {user_enrolments} ue ON ue.userid = u.id
              JOIN {enrol} e ON e.id = ue.enrolid
         LEFT JOIN {user_lastaccess} ula ON ula.userid = u.id AND ula.courseid = e.courseid
         LEFT JOIN {course_completions} ccmp ON ccmp.userid = u.id AND ccmp.course = e.courseid
             WHERE e.courseid = :courseid AND u.deleted = 0
          GROUP BY u.id, u.firstname, u.lastname, u.email,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                   ccmp.timecompleted
          ORDER BY u.lastname ASC, u.firstname ASC
        ";
        return $DB->get_records_sql($sqlusers, ['courseid' => $courseid], $limitfrom, $limitnum);
    }

    /**
     * Build an optional SQL AND IN (...) filter for a user ID column.
     *
     * @param array $userids User IDs list.
     * @param string $column SQL column reference.
     * @param array $params Existing named query parameters.
     * @return array Tuple of SQL fragment and merged parameters.
     */
    private static function build_user_in_filter(array $userids, string $column, array $params): array {
        global $DB;
        if (empty($userids)) {
            return ['', $params];
        }
        [$inus, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
        return [" AND $column $inus", array_merge($params, $uparams)];
    }

    /**
     * Fetch records using a parameterized SQL query.
     *
     * @param string $sql SQL query string.
     * @param array $params Named SQL parameters.
     * @return array Record objects indexed by first column.
     */
    private static function fetch_records_sql(string $sql, array $params = []): array {
        global $DB;
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Get mapping of course user IDs to their cohort IDs.
     *
     * @param int $courseid
     * @param array $userids
     * @return array
     */
    public static function get_course_user_cohort_map(int $courseid, array $userids = []): array {
        global $DB;
        [$usersql, $params] = self::build_user_in_filter($userids, 'ue.userid', ['courseid' => $courseid]);
        $sql = "
            SELECT ue.userid, e.customint1 as cohortid
              FROM {user_enrolments} ue
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE e.courseid = :courseid AND e.enrol = 'cohort' $usersql
        ";
        $rs = $DB->get_recordset_sql($sql, $params);
        $map = [];
        foreach ($rs as $uc) {
            $map[$uc->userid][] = (int)$uc->cohortid;
        }
        $rs->close();
        return $map;
    }

    /**
     * Get all enrolments for users in a course.
     *
     * @param int $courseid
     * @param array $userids
     * @return array
     */
    public static function get_course_all_enrolments(int $courseid, array $userids = []): array {
        [$usersql, $params] = self::build_user_in_filter($userids, 'ue.userid', ['courseid' => $courseid]);
        $sql = "
            SELECT ue.id, ue.userid, e.enrol as method, ue.status, ue.timestart, ue.timeend, ue.timecreated
              FROM {user_enrolments} ue
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE e.courseid = :courseid $usersql
        ";
        return self::fetch_records_sql($sql, $params);
    }

    /**
     * Get mapping of user IDs to course role shortnames.
     *
     * @param int $courseid
     * @param array $userids
     * @return array
     */
    public static function get_course_user_roles_map(int $courseid, array $userids = []): array {
        [$usersql, $params] = self::build_user_in_filter($userids, 'ra.userid', ['courseid' => $courseid]);
        $sql = "
            SELECT ra.userid, r.shortname
              FROM {role_assignments} ra
              JOIN {role} r ON r.id = ra.roleid
              JOIN {context} ctx ON ctx.id = ra.contextid
             WHERE ctx.contextlevel = 50 AND ctx.instanceid = :courseid $usersql
        ";
        $assignments = self::fetch_records_sql($sql, $params);
        $map = [];
        foreach ($assignments as $ra) {
            $map[$ra->userid][] = $ra->shortname;
        }
        return $map;
    }

    /**
     * Build a parameterized IN clause for course module IDs.
     *
     * @param array $cmids Course module IDs.
     * @return array Tuple of SQL IN fragment and named parameters.
     */
    private static function build_cm_in_filter(array $cmids): array {
        global $DB;
        return $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
    }

    /**
     * Get completion counts per user for given course module IDs.
     *
     * @param array $cmids
     * @param array $userids
     * @return array
     */
    public static function get_course_cm_completions(array $cmids, array $userids = []): array {
        global $DB;
        if (empty($cmids)) {
            return [];
        }
        [$incmids, $cmparams] = self::build_cm_in_filter($cmids);
        [$usersql, $params] = self::build_user_in_filter($userids, 'userid', $cmparams);
        $sql = "
            SELECT userid, COUNT(DISTINCT coursemoduleid) as completedcount
              FROM {course_modules_completion}
             WHERE coursemoduleid $incmids $usersql
               AND completionstate IN (1, 2)
          GROUP BY userid
        ";
        return $DB->get_records_sql_menu($sql, $params);
    }

    /**
     * Get cohorts enrolled in a course with metrics.
     *
     * @param int $courseid
     * @return array
     */
    public static function get_course_linked_cohorts(int $courseid): array {
        global $DB;
        $sql = "
            SELECT c.id, c.name, c.idnumber, e.id as enrolid, e.status as enrolstatus,
                   e.timecreated, e.enrolenddate, e.customint2 as groupid, e.roleid,
                   COUNT(DISTINCT ue.userid) as enrolledcount,
                   COUNT(DISTINCT ccmp.userid) as completedcount
              FROM {cohort} c
              JOIN {enrol} e ON e.customint1 = c.id
         LEFT JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.status = 0
         LEFT JOIN {course_completions} ccmp ON ccmp.userid = ue.userid AND ccmp.course = e.courseid AND ccmp.timecompleted > 0
             WHERE e.courseid = :courseid AND e.enrol = 'cohort'
          GROUP BY c.id, c.name, c.idnumber, e.id, e.status, e.timecreated, e.enrolenddate, e.customint2, e.roleid
        ";
        return $DB->get_records_sql($sql, ['courseid' => $courseid]);
    }

    /**
     * Get list of groups in a course.
     *
     * @param int $courseid
     * @return array
     */
    public static function get_course_groups_list(int $courseid): array {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        $groups = groups_get_all_groups($courseid);
        $result = [];
        if ($groups) {
            foreach ($groups as $g) {
                $result[] = [
                    'id' => (int)$g->id,
                    'name' => (string)$g->name,
                ];
            }
        }
        return $result;
    }

    /**
     * Get enrolments for a specific user in a course.
     *
     * @param int $courseid
     * @param int $userid
     * @return array
     */
    public static function get_course_user_enrolments(int $courseid, int $userid): array {
        global $DB;
        $sql = "
            SELECT ue.id, e.enrol as method, ue.status, ue.timestart, ue.timeend, ue.timecreated
              FROM {user_enrolments} ue
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE e.courseid = :courseid AND ue.userid = :userid
        ";
        return $DB->get_records_sql($sql, ['courseid' => $courseid, 'userid' => $userid]);
    }

    /**
     * Get first and last access timestamp for a user in a course.
     *
     * @param int $courseid
     * @param int $userid
     * @return array
     */
    public static function get_course_user_first_and_last_access(int $courseid, int $userid): array {
        global $DB;
        $lastaccessrec = $DB->get_record('user_lastaccess', ['courseid' => $courseid, 'userid' => $userid]);
        $lastaccess = $lastaccessrec ? (int)$lastaccessrec->timeaccess : 0;
        $firstaccess = 0;
        if ($lastaccess > 0) {
            try {
                $sqllogs = "
                    SELECT MIN(timecreated) as firstaccess
                      FROM {logstore_standard_log}
                     WHERE courseid = :courseid AND userid = :userid
                ";
                $logdata = $DB->get_record_sql($sqllogs, ['courseid' => $courseid, 'userid' => $userid]);
                if ($logdata && $logdata->firstaccess) {
                    $firstaccess = (int)$logdata->firstaccess;
                }
            } catch (\Throwable $e) {
                debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
            }
            if ($firstaccess == 0) {
                $firstaccess = $lastaccess;
            }
        }
        return [$firstaccess, $lastaccess];
    }

    /**
     * Roll back a delegated transaction while propagating distinct rollback errors.
     *
     * @param \moodle_transaction $transaction Active transaction handle.
     * @param \Throwable $cause Original exception triggering rollback.
     * @return void
     */
    private static function rollback_transaction(\moodle_transaction $transaction, \Throwable $cause): void {
        try {
            $transaction->rollback($cause);
        } catch (\Throwable $rollbackex) {
            if ($rollbackex !== $cause) {
                throw $rollbackex;
            }
        }
    }

    /**
     * Execute a batch enrolment callback inside a delegated DB transaction.
     *
     * @param callable $callback Callback returning the number of affected records.
     * @param bool $includeaffectedonsuccess Whether to include affectedcount in the success payload.
     * @return array Result payload with success, message, and optional affectedcount.
     */
    private static function execute_in_transaction(callable $callback, bool $includeaffectedonsuccess = true): array {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        try {
            $affected = (int)$callback();
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            self::rollback_transaction($transaction, $e);
            debugging($e->getMessage(), DEBUG_DEVELOPER);
            return ['success' => false, 'message' => $e->getMessage(), 'affectedcount' => 0];
        }

        $result = [
            'success' => true,
            'message' => "Successfully processed $affected enrolments",
        ];
        if ($includeaffectedonsuccess) {
            $result['affectedcount'] = $affected;
        }
        return $result;
    }

    /**
     * Resolve option values against defaults without losing null safety.
     *
     * @param array $options Caller-supplied options array.
     * @param array $defaults Default values keyed by option name.
     * @return array Resolved options map.
     */
    private static function extract_batch_options(array $options, array $defaults): array {
        $resolved = [];
        foreach ($defaults as $key => $default) {
            $resolved[$key] = isset($options[$key]) ? $options[$key] : $default;
        }
        return $resolved;
    }

    /**
     * Find the active manual enrolment instance for a course.
     *
     * @param int $courseid Course ID.
     * @return \stdClass|null Manual enrol instance record or null if missing.
     */
    private static function get_manual_enrol_instance(int $courseid): ?\stdClass {
        $instances = enrol_get_instances($courseid, true);
        foreach ($instances as $instance) {
            if ($instance->enrol === 'manual') {
                return $instance;
            }
        }
        return null;
    }

    /**
     * Determine whether an action requires an existing manual enrol instance.
     *
     * @param string $action Batch action identifier.
     * @return bool True if manual enrolment instance is required.
     */
    private static function requires_manual_instance(string $action): bool {
        return in_array($action, ['add', 'remove', 'suspend', 'activate', 'set_expiration'], true);
    }

    /**
     * Apply a single manual enrolment action for a user on a course instance.
     *
     * @param \enrol_plugin $enrol Manual enrolment plugin instance.
     * @param \stdClass $instance Course manual enrolment instance.
     * @param string $action Action identifier.
     * @param int $userid Target user ID.
     * @param int|null $roleid Student role ID for add action.
     * @param int $timestart Enrolment start timestamp.
     * @param int $timeend Enrolment end timestamp.
     * @return int 1 if processed, 0 if action did not apply.
     */
    private static function apply_manual_enrolment_action(
        \enrol_plugin $enrol,
        \stdClass $instance,
        string $action,
        int $userid,
        ?int $roleid,
        int $timestart = 0,
        int $timeend = 0
    ): int {
        $statusmap = [
            'suspend'  => ENROL_USER_SUSPENDED,
            'activate' => ENROL_USER_ACTIVE,
        ];
        if (isset($statusmap[$action])) {
            $enrol->update_user_enrol($instance, $userid, $statusmap[$action]);
            return 1;
        }

        switch ($action) {
            case 'add':
                $enrol->enrol_user($instance, $userid, $roleid);
                return 1;
            case 'remove':
                $enrol->unenrol_user($instance, $userid);
                return 1;
            case 'update_dates':
                $enrol->update_user_enrol($instance, $userid, null, $timestart, $timeend);
                return 1;
            case 'set_expiration':
                $enrol->update_user_enrol($instance, $userid, null, null, $timeend);
                return 1;
            default:
                return 0;
        }
    }

    /**
     * Process a batch of courses for a single user within a transaction.
     *
     * @param string $action Action identifier.
     * @param int $userid Target user ID.
     * @param array $courseids Course IDs to process.
     * @param \enrol_plugin $enrol Manual enrolment plugin instance.
     * @param int $timestart Enrolment start timestamp.
     * @param int $timeend Enrolment end timestamp.
     * @return int Number of processed enrolments.
     */
    private static function apply_user_courses_batch(
        string $action,
        int $userid,
        array $courseids,
        \enrol_plugin $enrol,
        int $timestart,
        int $timeend
    ): int {
        $roleid = null;
        if ($action === 'add') {
            $rawroleid = user_repository::get_role_id_by_shortname('student');
            $roleid = $rawroleid !== false ? (int)$rawroleid : null;
        }

        $affected = 0;
        foreach ($courseids as $cid) {
            $coursecontext = \context_course::instance($cid);
            require_capability('enrol/manual:enrol', $coursecontext);

            $manualinstance = self::get_manual_enrol_instance((int)$cid);
            if (!$manualinstance) {
                continue;
            }
            $affected += self::apply_manual_enrolment_action(
                $enrol,
                $manualinstance,
                $action,
                $userid,
                $roleid,
                $timestart,
                $timeend
            );
        }
        return $affected;
    }

    /**
     * Resolve or create the target group ID for setgroup actions.
     *
     * @param int $courseid Course ID.
     * @param int $groupid Existing group ID or 0.
     * @param string $newgroupname Optional new group name when groupid is 0.
     * @return int Target group ID.
     */
    private static function resolve_target_group_id(int $courseid, int $groupid, string $newgroupname): int {
        global $CFG;
        if ($groupid !== 0 || empty($newgroupname)) {
            return $groupid;
        }
        require_once($CFG->dirroot . '/group/lib.php');
        $newgroup = new \stdClass();
        $newgroup->courseid = $courseid;
        $newgroup->name = $newgroupname;
        return (int)groups_create_group($newgroup);
    }

    /**
     * Add a user to a course group if target group ID is valid.
     *
     * @param int $groupid Target group ID.
     * @param int $userid User ID.
     * @return int 1 if added, 0 otherwise.
     */
    private static function add_user_to_group(int $groupid, int $userid): int {
        global $CFG;
        require_once($CFG->dirroot . '/group/lib.php');
        if ($groupid <= 0) {
            return 0;
        }
        return groups_add_member($groupid, $userid) ? 1 : 0;
    }

    /**
     * Send an instant message to a user within a course context.
     *
     * @param int $courseid Course ID.
     * @param int $userid Recipient user ID.
     * @param string $messagetext Raw message text.
     * @return int 1 if sent, 0 otherwise.
     */
    private static function send_course_instant_message(int $courseid, int $userid, string $messagetext): int {
        global $DB, $USER;
        if (empty($messagetext)) {
            return 0;
        }
        $recipient = $DB->get_record('user', ['id' => $userid]);
        if (!$recipient) {
            return 0;
        }
        $cleanmsg = clean_text(substr($messagetext, 0, 65535), FORMAT_HTML);
        $message = new \core\message\message();
        $message->courseid          = $courseid;
        $message->component         = 'moodle';
        $message->name              = 'instantmessage';
        $message->userfrom          = $USER;
        $message->userto            = $recipient;
        $message->subject           = 'Mensaje';
        $message->fullmessage       = $cleanmsg;
        $message->fullmessageformat = FORMAT_HTML;
        $message->fullmessagehtml   = $cleanmsg;
        $message->smallmessage      = strip_tags($cleanmsg);
        message_send($message);
        return 1;
    }

    /**
     * Execute a single user operation within batch_course_user_enrolment.
     *
     * @param string $action Action identifier.
     * @param int $courseid Course ID.
     * @param int $userid Target user ID.
     * @param \enrol_plugin $enrol Manual enrolment plugin instance.
     * @param \stdClass|null $manualinstance Course manual enrolment instance.
     * @param int|null $roleid Student role ID.
     * @param int $timeend Enrolment end timestamp.
     * @param int $groupid Target group ID.
     * @param string $messagetext Message body text.
     * @return int 1 if processed, 0 otherwise.
     */
    private static function process_single_course_user(
        string $action,
        int $courseid,
        int $userid,
        \enrol_plugin $enrol,
        ?\stdClass $manualinstance,
        ?int $roleid,
        int $timeend,
        int $groupid,
        string $messagetext
    ): int {
        if ($action === 'setgroup') {
            return self::add_user_to_group($groupid, $userid);
        }
        if ($action === 'message') {
            return self::send_course_instant_message($courseid, $userid, $messagetext);
        }
        if (!$manualinstance) {
            return 0;
        }
        return self::apply_manual_enrolment_action(
            $enrol,
            $manualinstance,
            $action,
            $userid,
            $roleid,
            0,
            $timeend
        );
    }

    /**
     * Process a batch of users for a single course within a transaction.
     *
     * @param string $action Action identifier.
     * @param int $courseid Course ID.
     * @param array $userids Target user IDs.
     * @param array $options Resolved batch options.
     * @param \enrol_plugin $enrol Manual enrolment plugin instance.
     * @param \stdClass|null $manualinstance Course manual enrolment instance.
     * @param int|null $roleid Student role ID.
     * @return int Number of affected users.
     */
    private static function apply_course_users_batch(
        string $action,
        int $courseid,
        array $userids,
        array $options,
        \enrol_plugin $enrol,
        ?\stdClass $manualinstance,
        ?int $roleid
    ): int {
        $timeend = (int)$options['timeend'];
        $groupid = (int)$options['groupid'];
        $newgroupname = (string)$options['newgroupname'];
        $messagetext = (string)$options['message_text'];

        if ($action === 'setgroup') {
            $groupid = self::resolve_target_group_id($courseid, $groupid, $newgroupname);
        }

        $affected = 0;
        foreach ($userids as $uid) {
            $affected += self::process_single_course_user(
                $action,
                $courseid,
                (int)$uid,
                $enrol,
                $manualinstance,
                $roleid,
                $timeend,
                $groupid,
                $messagetext
            );
        }
        return $affected;
    }

    /**
     * Executes batch manual enrolments for one user across multiple courses.
     *
     * @param string $action
     * @param int $userid
     * @param array $courseids
     * @param array $options
     * @return array
     */
    public static function batch_user_course_enrolment(string $action, int $userid, array $courseids, array $options = []): array {
        $enrol = enrol_get_plugin('manual');
        if (!$enrol) {
            return ['success' => false, 'message' => 'Manual enrolment plugin is disabled'];
        }

        $opts = self::extract_batch_options($options, [
            'timestart' => 0,
            'timeend'   => 0,
        ]);

        return self::execute_in_transaction(function () use ($action, $userid, $courseids, $enrol, $opts): int {
            return self::apply_user_courses_batch(
                $action,
                $userid,
                $courseids,
                $enrol,
                (int)$opts['timestart'],
                (int)$opts['timeend']
            );
        }, false);
    }

    /**
     * Executes batch manual enrolments for multiple users in a single course.
     *
     * @param string $action
     * @param int $courseid
     * @param array $userids
     * @param array $options
     * @return array
     */
    public static function batch_course_user_enrolment(string $action, int $courseid, array $userids, array $options = []): array {
        global $DB;
        $coursecontext = \context_course::instance($courseid);
        require_capability('enrol/manual:enrol', $coursecontext);

        $enrol = enrol_get_plugin('manual');
        if (!$enrol) {
            return ['success' => false, 'message' => 'Manual enrolment plugin disabled'];
        }

        $manualinstance = self::get_manual_enrol_instance($courseid);
        if (!$manualinstance && self::requires_manual_instance($action)) {
            return ['success' => false, 'message' => 'No manual enrolment instance found for course'];
        }

        $opts = self::extract_batch_options($options, [
            'timeend'      => 0,
            'groupid'      => 0,
            'newgroupname' => '',
            'message_text' => '',
        ]);
        $rawroleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        $roleid = $rawroleid !== false ? (int)$rawroleid : null;

        return self::execute_in_transaction(function () use (
            $action,
            $courseid,
            $userids,
            $opts,
            $enrol,
            $manualinstance,
            $roleid
        ): int {
            return self::apply_course_users_batch(
                $action,
                $courseid,
                $userids,
                $opts,
                $enrol,
                $manualinstance,
                $roleid
            );
        }, true);
    }

    /**
     * Get learning path assigned cohorts.
     *
     * @param int $courseid
     * @return array
     */
    public static function get_learning_path_cohorts(int $courseid): array {
        global $DB;
        $sqlcohorts = "
            SELECT e.id AS enrolid, e.customint1 AS cohortid, coh.name AS cohortname,
                   COUNT(DISTINCT ue.userid) AS membercount
              FROM {enrol} e
              JOIN {cohort} coh ON coh.id = e.customint1
         LEFT JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.status = 0
             WHERE e.courseid = :courseid AND e.enrol = 'cohort'
          GROUP BY e.id, e.customint1, coh.name
          ORDER BY coh.name ASC
        ";
        $cohortrecords = $DB->get_records_sql($sqlcohorts, ['courseid' => $courseid], 0, 100);
        if (!$cohortrecords) {
            return [];
        }
        return array_values(array_map(function ($c) {
            return [
                'enrol_id'     => (int)$c->enrolid,
                'cohort_id'    => (int)$c->cohortid,
                'name'         => $c->cohortname,
                'member_count' => (int)$c->membercount,
            ];
        }, $cohortrecords));
    }

    /**
     * Get learning path enrolled users with pagination.
     *
     * @param int $courseid
     * @param int $limitfrom
     * @param int $limitnum
     * @return array
     */
    public static function get_learning_path_enrolled_users(int $courseid, int $limitfrom = 0, int $limitnum = 100): array {
        global $DB;
        $offset = max(0, $limitfrom);
        $limit = ($limitnum > 0 && $limitnum <= 500) ? $limitnum : 100;
        $sqlenrolledusers = "
            SELECT ue.id AS userenrolid, u.id, u.firstname, u.lastname, u.email,
                   ue.status, ue.timecreated, e.enrol AS enrolmethod
              FROM {user} u
              JOIN {user_enrolments} ue ON ue.userid = u.id
              JOIN {enrol} e ON e.id = ue.enrolid
             WHERE e.courseid = :courseid AND u.deleted = 0
          ORDER BY u.lastname ASC, u.firstname ASC
        ";
        $enrolleduserrecords = $DB->get_records_sql($sqlenrolledusers, ['courseid' => $courseid], $offset, $limit);
        $enrolledusers = [];
        if ($enrolleduserrecords) {
            foreach ($enrolleduserrecords as $eur) {
                $uid = (int)$eur->id;
                if (!isset($enrolledusers[$uid])) {
                    $enrolledusers[$uid] = [
                        'id'           => $uid,
                        'fullname'     => $eur->firstname . ' ' . $eur->lastname,
                        'email'        => $eur->email,
                        'status'       => (int)$eur->status,
                        'enrol_method' => $eur->enrolmethod,
                        'timecreated'  => (int)$eur->timecreated,
                    ];
                } else if ($eur->enrolmethod === 'manual') {
                    $enrolledusers[$uid]['enrol_method'] = 'manual';
                }
            }
        }
        return array_values($enrolledusers);
    }

    /**
     * Get user enrolled courses list.
     *
     * @param int $userid User ID.
     * @param int $limitfrom Offset.
     * @param int $limitnum Limit.
     * @return array Enrolled courses.
     */
    public static function get_user_enrolled_courses(int $userid, int $limitfrom = 0, int $limitnum = 0): array {
        global $DB;
        $sqlcourses = "
            SELECT c.id, c.fullname, c.shortname, MAX(e.enrol) as enrolmethod, MIN(ue.status) as enrolstatus
              FROM {course} c
              JOIN {enrol} e ON e.courseid = c.id
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
             WHERE ue.userid = :userid
          GROUP BY c.id, c.fullname, c.shortname
          ORDER BY c.fullname ASC
        ";
        return $DB->get_records_sql($sqlcourses, ['userid' => $userid], $limitfrom, $limitnum);
    }

    /**
     * Calculate completion progress for a user across a set of courses.
     *
     * @param int $userid User ID.
     * @param array $enrolledcourses Enrolled courses array.
     * @return array Progress map indexed by course ID.
     */
    public static function get_user_courses_progress_data(int $userid, array $enrolledcourses): array {
        global $CFG;
        if (empty($enrolledcourses)) {
            return [];
        }

        require_once($CFG->libdir . '/completionlib.php');

        $courseids = array_keys($enrolledcourses);
        $completedmap = self::fetch_completed_courses_map($userid, $courseids);
        [$trackablebycourse, $allcmids] = self::collect_trackable_activities($enrolledcourses);
        $cmcompletedcounts = self::fetch_completed_cm_counts($userid, array_keys($allcmids));

        $progressmap = [];
        foreach ($enrolledcourses as $c) {
            $progressmap[$c->id] = self::calculate_course_progress_percentage(
                (int)$c->id,
                $completedmap,
                $trackablebycourse,
                $cmcompletedcounts
            );
        }

        return $progressmap;
    }

    /**
     * Fetch directly completed courses map for a user.
     *
     * @param int $userid User ID.
     * @param array $courseids Course IDs.
     * @return array Map of course ID => 100.
     */
    private static function fetch_completed_courses_map(int $userid, array $courseids): array {
        global $DB;
        [$incsql, $incparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
        $params = array_merge(['userid' => $userid], $incparams);

        $sqlcompletions = "
            SELECT course, 100 AS progress
              FROM {course_completions}
             WHERE userid = :userid AND course $incsql AND timecompleted > 0
        ";
        return $DB->get_records_sql_menu($sqlcompletions, $params) ?: [];
    }

    /**
     * Collect trackable activity counts and course-module IDs across courses.
     *
     * @param array $enrolledcourses Enrolled course records.
     * @return array Tuple of [$trackablebycourse, $allcmids].
     */
    private static function collect_trackable_activities(array $enrolledcourses): array {
        $trackablebycourse = [];
        $allcmids = [];
        foreach ($enrolledcourses as $c) {
            $cmids = self::get_course_trackable_cmids((int)$c->id);
            if ($cmids === null) {
                continue;
            }
            $trackablebycourse[$c->id] = count($cmids);
            foreach ($cmids as $cmid) {
                $allcmids[$cmid] = $c->id;
            }
        }
        return [$trackablebycourse, $allcmids];
    }

    /**
     * Get trackable course module IDs for a single course.
     *
     * @param int $courseid Course ID.
     * @return array|null Trackable CM IDs, or null if course record not found.
     */
    private static function get_course_trackable_cmids(int $courseid): ?array {
        $courseobj = \tool_management_console\repository\course_repository::get_course($courseid);
        if (!$courseobj) {
            return null;
        }
        $cinfo = \tool_management_console\moodle_version_helper::get_completion_info($courseobj);
        if (!$cinfo->is_enabled()) {
            return [];
        }
        return array_keys($cinfo->get_activities());
    }

    /**
     * Batch fetch completed module counts per course for a user.
     *
     * @param int $userid User ID.
     * @param array $cmids Course module IDs.
     * @return array Map of course ID => completed module count.
     */
    private static function fetch_completed_cm_counts(int $userid, array $cmids): array {
        global $DB;
        if (empty($cmids)) {
            return [];
        }
        [$incmsql, $incmparams] = self::build_cm_in_filter($cmids);
        $cmparams = array_merge(['userid' => $userid], $incmparams);
        $sqlcm = "
            SELECT cm.course, COUNT(DISTINCT cmc.coursemoduleid) as completed_count
              FROM {course_modules_completion} cmc
              JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
             WHERE cmc.userid = :userid AND cmc.coursemoduleid $incmsql AND cmc.completionstate IN (1, 2)
          GROUP BY cm.course
        ";
        return $DB->get_records_sql_menu($sqlcm, $cmparams) ?: [];
    }

    /**
     * Calculate final completion percentage for a single course.
     *
     * @param int $courseid Course ID.
     * @param array $completedmap Direct course completions map.
     * @param array $trackablebycourse Trackable activity counts per course.
     * @param array $cmcompletedcounts Completed activity counts per course.
     * @return int Completion percentage (0-100).
     */
    private static function calculate_course_progress_percentage(
        int $courseid,
        array $completedmap,
        array $trackablebycourse,
        array $cmcompletedcounts
    ): int {
        if (isset($completedmap[$courseid])) {
            return 100;
        }
        if (empty($trackablebycourse[$courseid])) {
            return 0;
        }
        $cmdone = isset($cmcompletedcounts[$courseid]) ? (int)$cmcompletedcounts[$courseid] : 0;
        return (int)round(($cmdone / $trackablebycourse[$courseid]) * 100);
    }
}
