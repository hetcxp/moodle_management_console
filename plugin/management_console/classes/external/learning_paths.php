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
 * External service for learning paths in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_course;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_management_console\repository\learning_path_repository;
use moodle_exception;
use stdClass;

/**
 * Learning paths external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learning_paths extends external_api {
    /**
     * Describes the parameters for check_dependencies.
     *
     * @return external_function_parameters
     */
    public static function check_dependencies_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Check if mod_subcourse dependency is available.
     *
     * @return array
     */
    public static function check_dependencies(): array {
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);
        return learning_path_repository::check_dependencies();
    }

    /**
     * Describes the return structure for check_dependencies.
     *
     * @return external_single_structure
     */
    public static function check_dependencies_returns(): external_single_structure {
        return new external_single_structure([
            'is_ready' => new external_value(PARAM_BOOL, 'True if dependencies are met'),
            'missing'  => new external_multiple_structure(
                new external_value(PARAM_TEXT, 'Missing plugin component name')
            ),
        ]);
    }

    /**
     * Describes the parameters for get_learning_paths.
     *
     * @return external_function_parameters
     */
    public static function get_learning_paths_parameters(): external_function_parameters {
        return new external_function_parameters([
            'page'    => new external_value(PARAM_INT, 'Page index', VALUE_DEFAULT, 0),
            'perpage' => new external_value(PARAM_INT, 'Items per page', VALUE_DEFAULT, 20),
            'search'  => new external_value(PARAM_TEXT, 'Search term', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Get paginated learning paths.
     *
     * @param int $page
     * @param int $perpage
     * @param string $search
     * @return array
     */
    public static function get_learning_paths(int $page = 0, int $perpage = 20, string $search = ''): array {
        $params = self::validate_parameters(self::get_learning_paths_parameters(), [
            'page'    => $page,
            'perpage' => $perpage,
            'search'  => $search,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);

        global $DB;
        $items = learning_path_repository::get_learning_paths($params);

        $total = learning_path_repository::count_learning_paths($params['search']);

        return [
            'items'   => $items,
            'total'   => $total,
            'page'    => (int)$params['page'],
            'perpage' => (int)$params['perpage'],
        ];
    }

    /**
     * Describes the return structure for get_learning_paths.
     *
     * @return external_single_structure
     */
    public static function get_learning_paths_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(new external_single_structure([
                'id'              => new external_value(PARAM_INT, 'Course id'),
                'fullname'        => new external_value(PARAM_TEXT, 'Full name'),
                'shortname'       => new external_value(PARAM_TEXT, 'Short name'),
                'visible'         => new external_value(PARAM_INT, 'Visible status (0 or 1)'),
                'startdate'       => new external_value(PARAM_INT, 'Start timestamp'),
                'timecreated'     => new external_value(PARAM_INT, 'Time created timestamp'),
                'subcourse_count' => new external_value(PARAM_INT, 'Number of subcourses'),
                'enrolled_count'  => new external_value(PARAM_INT, 'Number of enrolled users'),
                'cohort_count'    => new external_value(PARAM_INT, 'Number of assigned cohorts'),
            ])),
            'total'   => new external_value(PARAM_INT, 'Total count'),
            'page'    => new external_value(PARAM_INT, 'Current page index'),
            'perpage' => new external_value(PARAM_INT, 'Items per page'),
        ]);
    }

    /**
     * Describes the parameters for get_learning_path_detail.
     *
     * @return external_function_parameters
     */
    public static function get_learning_path_detail_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid'  => new external_value(PARAM_INT, 'Container course ID'),
            'limitfrom' => new external_value(PARAM_INT, 'Offset for enrolled users', VALUE_DEFAULT, 0),
            'limitnum'  => new external_value(
                PARAM_INT,
                'Limit for enrolled users (max 500, default 100)',
                VALUE_DEFAULT,
                100
            ),
        ]);
    }

    /**
     * Get detail and structure of a learning path.
     *
     * @param int $courseid
     * @param int $limitfrom
     * @param int $limitnum
     * @return array
     */
    public static function get_learning_path_detail(int $courseid, int $limitfrom = 0, int $limitnum = 100): array {
        $params = self::validate_parameters(self::get_learning_path_detail_parameters(), [
            'courseid'  => $courseid,
            'limitfrom' => $limitfrom,
            'limitnum'  => $limitnum,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('tool/management_console:access', context_system::instance());
        require_capability('moodle/course:view', $context);

        $detail = (array)learning_path_repository::get_learning_path_detail(
            $params['courseid'],
            $params['limitfrom'],
            $params['limitnum']
        );
        if (empty($detail['visible'])) {
            require_capability('moodle/course:viewhiddencourses', $context);
        }

        return $detail;
    }

    /**
     * Describes the return structure for get_learning_path_detail.
     *
     * @return external_single_structure
     */
    public static function get_learning_path_detail_returns(): external_single_structure {
        return new external_single_structure([
            'id'               => new external_value(PARAM_INT, 'Course ID'),
            'fullname'         => new external_value(PARAM_TEXT, 'Course fullname'),
            'shortname'        => new external_value(PARAM_TEXT, 'Course shortname'),
            'visible'          => new external_value(PARAM_INT, 'Course visibility'),
            'startdate'        => new external_value(PARAM_INT, 'Start date timestamp'),
            'enddate'          => new external_value(PARAM_INT, 'End date timestamp'),
            'summary'          => new external_value(PARAM_RAW, 'Course summary', VALUE_OPTIONAL),
            'enforce_sequence' => new external_value(PARAM_BOOL, 'Sequential rules active'),
            'sections'         => new external_multiple_structure(new external_single_structure([
                'section'             => new external_value(PARAM_INT, 'Section number'),
                'section_id'          => new external_value(PARAM_INT, 'Course section DB ID'),
                'section_name'        => new external_value(PARAM_TEXT, 'Section title'),
                'cm_id'               => new external_value(PARAM_INT, 'Course module ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
                'subcourse_id'        => new external_value(PARAM_INT, 'Subcourse instance ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
                'subcourse_course_id' => new external_value(PARAM_INT, 'Child course ID', VALUE_OPTIONAL, null, NULL_ALLOWED),
                'subcourse_fullname'  => new external_value(
                    PARAM_TEXT,
                    'Child course fullname',
                    VALUE_OPTIONAL,
                    null,
                    NULL_ALLOWED
                ),
                'subcourse_shortname' => new external_value(
                    PARAM_TEXT,
                    'Child course shortname',
                    VALUE_OPTIONAL,
                    null,
                    NULL_ALLOWED
                ),
                'availability'        => new external_value(PARAM_RAW, 'Availability JSON', VALUE_OPTIONAL, null, NULL_ALLOWED),
                'has_sequential_rule' => new external_value(PARAM_BOOL, 'Has sequential rule'),
            ])),
            'cohorts'          => new external_multiple_structure(new external_single_structure([
                'enrol_id'     => new external_value(PARAM_INT, 'Enrol instance ID'),
                'cohort_id'    => new external_value(PARAM_INT, 'Cohort ID'),
                'name'         => new external_value(PARAM_TEXT, 'Cohort name'),
                'member_count' => new external_value(PARAM_INT, 'Enrolled members count'),
            ])),
            'users'            => new external_multiple_structure(new external_single_structure([
                'id'           => new external_value(PARAM_INT, 'User ID'),
                'fullname'     => new external_value(PARAM_TEXT, 'User full name'),
                'email'        => new external_value(PARAM_TEXT, 'User email'),
                'status'       => new external_value(PARAM_INT, 'Enrolment status (0=active, 1=suspended)'),
                'enrol_method' => new external_value(PARAM_TEXT, 'Enrol method: manual, cohort, etc.'),
                'timecreated'  => new external_value(PARAM_INT, 'Enrolment timestamp', VALUE_OPTIONAL, 0),
            ]), 'Enrolled users list', VALUE_OPTIONAL),
            'progress_matrix'  => new external_multiple_structure(new external_single_structure([
                'user_id'  => new external_value(PARAM_INT, 'User ID'),
                'fullname' => new external_value(PARAM_TEXT, 'User full name'),
                'email'    => new external_value(PARAM_TEXT, 'User email'),
                'modules'  => new external_multiple_structure(new external_single_structure([
                    'cm_id'           => new external_value(PARAM_INT, 'Module ID'),
                    'completionstate' => new external_value(PARAM_INT, 'Completion state (0, 1, 2)'),
                ])),
            ])),
        ]);
    }

    // ------------------------------------------------------------------------
    // 4. search_courses_for_path
    // ------------------------------------------------------------------------

    /**
     * Parameter definition for search_courses_for_path.
     *
     * @return external_function_parameters
     */
    public static function search_courses_for_path_parameters(): external_function_parameters {
        return new external_function_parameters([
            'search'          => new external_value(PARAM_TEXT, 'Search query', VALUE_DEFAULT, ''),
            'exclude_path_id' => new external_value(
                PARAM_INT,
                'Learning path course ID to exclude already added subcourses',
                VALUE_DEFAULT,
                0
            ),
            'page'            => new external_value(PARAM_INT, 'Page index', VALUE_DEFAULT, 0),
            'perpage'         => new external_value(PARAM_INT, 'Items per page', VALUE_DEFAULT, 20),
        ]);
    }

    /**
     * Search available courses for learning path container.
     *
     * @param string $search Search query.
     * @param int $excludepathid Learning path course ID to exclude.
     * @param int $page Page index.
     * @param int $perpage Items per page.
     * @return array Search result items and pagination metadata.
     */
    public static function search_courses_for_path(
        $search = '',
        $excludepathid = 0,
        $page = 0,
        $perpage = 20
    ): array {
        $params = self::validate_parameters(self::search_courses_for_path_parameters(), [
            'search'          => $search,
            'exclude_path_id' => $excludepathid,
            'page'            => $page,
            'perpage'         => $perpage,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('tool/management_console:access', $context);

        $lpcategoryid = learning_path_repository::get_lp_category_id(false);
        if (!$lpcategoryid) {
            return [
                'items'   => [],
                'total'   => 0,
                'page'    => (int)$params['page'],
                'perpage' => (int)$params['perpage'],
            ];
        }

        $excludeids = [];
        if ($params['exclude_path_id'] > 0) {
            $excludeids[] = (int)$params['exclude_path_id'];
            $linked = self::get_linked_subcourse_ids((int)$params['exclude_path_id']);
            if (!empty($linked)) {
                $excludeids = array_merge($excludeids, $linked);
            }
        }

        return learning_path_repository::search_available_courses($params, $lpcategoryid, array_unique($excludeids));
    }

    /**
     * Return structure for search_courses_for_path.
     *
     * @return external_single_structure
     */
    public static function search_courses_for_path_returns(): external_single_structure {
        return new external_single_structure([
            'items' => new external_multiple_structure(new external_single_structure([
                'id'           => new external_value(PARAM_INT, 'Course ID'),
                'fullname'     => new external_value(PARAM_TEXT, 'Fullname'),
                'shortname'    => new external_value(PARAM_TEXT, 'Shortname'),
                'visible'      => new external_value(PARAM_INT, 'Visibility'),
                'categoryname' => new external_value(PARAM_TEXT, 'Category name'),
            ])),
            'total'   => new external_value(PARAM_INT, 'Total courses count'),
            'page'    => new external_value(PARAM_INT, 'Page index'),
            'perpage' => new external_value(PARAM_INT, 'Items per page'),
        ]);
    }

    // ------------------------------------------------------------------------
    // 5. create_learning_path
    // ------------------------------------------------------------------------

    /**
     * Parameter definition for create_learning_path.
     *
     * @return external_function_parameters
     */
    public static function create_learning_path_parameters(): external_function_parameters {
        return new external_function_parameters([
            'fullname'  => new external_value(PARAM_TEXT, 'Learning path course fullname'),
            'shortname' => new external_value(PARAM_TEXT, 'Learning path course shortname'),
            'startdate' => new external_value(PARAM_INT, 'Course start timestamp', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Create a learning path course.
     *
     * @param string $fullname Learning path full name.
     * @param string $shortname Learning path short name.
     * @param int $startdate Course start timestamp.
     * @return array Created course data.
     */
    public static function create_learning_path($fullname, $shortname, $startdate = 0): array {
        $params = self::validate_parameters(self::create_learning_path_parameters(), [
            'fullname'  => $fullname,
            'shortname' => $shortname,
            'startdate' => $startdate,
        ]);

        $syscontext = context_system::instance();
        self::validate_context($syscontext);
        require_capability('moodle/course:create', $syscontext);
        \tool_management_console\license_manager::require_active_license();

        $courseid = learning_path_repository::create_learning_path(
            $params['fullname'],
            $params['shortname'],
            $params['startdate']
        );

        return [
            'id'        => $courseid,
            'fullname'  => $params['fullname'],
            'shortname' => $params['shortname'],
        ];
    }

    /**
     * Return structure for create_learning_path.
     *
     * @return external_single_structure
     */
    public static function create_learning_path_returns(): external_single_structure {
        return new external_single_structure([
            'id'        => new external_value(PARAM_INT, 'Created course ID'),
            'fullname'  => new external_value(PARAM_TEXT, 'Course fullname'),
            'shortname' => new external_value(PARAM_TEXT, 'Course shortname'),
        ]);
    }

    // ------------------------------------------------------------------------
    // 6. update_learning_path_structure
    // ------------------------------------------------------------------------

    /**
     * Parameter definition for update_learning_path_structure.
     *
     * @return external_function_parameters
     */
    public static function update_learning_path_structure_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid'             => new external_value(PARAM_INT, 'Container course ID'),
            'subcourse_course_ids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Child course ID')
            ),
            'enforce_sequence'     => new external_value(PARAM_INT, 'Enforce sequential rules (1/0)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Update structure of subcourses in learning path.
     *
     * @param int $courseid Container course ID.
     * @param array $subcoursecourseids Array of child course IDs.
     * @param int $enforcesequence Enforce sequential order flag.
     * @return array Success status.
     */
    public static function update_learning_path_structure(
        $courseid,
        $subcoursecourseids,
        $enforcesequence = 0
    ): array {
        $params = self::validate_parameters(self::update_learning_path_structure_parameters(), [
            'courseid'             => $courseid,
            'subcourse_course_ids' => $subcoursecourseids,
            'enforce_sequence'     => $enforcesequence,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:update', $context);
        \tool_management_console\license_manager::require_active_license();

        learning_path_repository::update_structure(
            $params['courseid'],
            $params['subcourse_course_ids'],
            (bool)$params['enforce_sequence']
        );

        return ['success' => true];
    }

    /**
     * Return structure for update_learning_path_structure.
     *
     * @return external_single_structure
     */
    public static function update_learning_path_structure_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'True on success'),
        ]);
    }

    // ------------------------------------------------------------------------
    // 7. delete_learning_path
    // ------------------------------------------------------------------------

    /**
     * Parameter definition for delete_learning_path.
     *
     * @return external_function_parameters
     */
    public static function delete_learning_path_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Container course ID'),
        ]);
    }

    /**
     * Delete or hide learning path course.
     *
     * @param int $courseid Container course ID.
     * @return array Success status and action taken.
     */
    public static function delete_learning_path($courseid): array {
        $params = self::validate_parameters(self::delete_learning_path_parameters(), [
            'courseid' => $courseid,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:delete', $context);
        \tool_management_console\license_manager::require_active_license();

        $hasstudents = learning_path_repository::has_enrolled_users($params['courseid']);
        if ($hasstudents) {
            learning_path_repository::hide_learning_path($params['courseid']);
            return [
                'success'      => true,
                'action_taken' => 'hidden',
            ];
        }

        learning_path_repository::delete_learning_path($params['courseid']);
        return [
            'success'      => true,
            'action_taken' => 'deleted',
        ];
    }

    /**
     * Return structure for delete_learning_path.
     *
     * @return external_single_structure
     */
    public static function delete_learning_path_returns(): external_single_structure {
        return new external_single_structure([
            'success'      => new external_value(PARAM_BOOL, 'Operation succeeded'),
            'action_taken' => new external_value(PARAM_ALPHA, 'hidden or deleted'),
        ]);
    }

    // ------------------------------------------------------------------------
    // 8. manage_learning_path_enrolments
    // ------------------------------------------------------------------------

    /**
     * Parameter definition for manage_learning_path_enrolments.
     *
     * @return external_function_parameters
     */
    public static function manage_learning_path_enrolments_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid'  => new external_value(PARAM_INT, 'Container course ID'),
            'action'    => new external_value(PARAM_ALPHA, 'Action: assign or remove'),
            'cohortids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Cohort ID'),
                'Cohort IDs',
                VALUE_DEFAULT,
                []
            ),
            'userids'   => new external_multiple_structure(
                new external_value(PARAM_INT, 'User ID'),
                'User IDs',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    /**
     * Manage cohort and user enrolments in learning path.
     *
     * @param int $courseid Container course ID.
     * @param string $action Action: assign or remove.
     * @param array $cohortids Array of cohort IDs.
     * @param array $userids Array of user IDs.
     * @return array Operation status and message.
     */
    public static function manage_learning_path_enrolments(
        $courseid,
        $action,
        $cohortids = [],
        $userids = []
    ): array {
        $params = self::validate_parameters(self::manage_learning_path_enrolments_parameters(), [
            'courseid'  => $courseid,
            'action'    => $action,
            'cohortids' => $cohortids,
            'userids'   => $userids,
        ]);

        $context = context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('moodle/course:enrolreview', $context);
        \tool_management_console\license_manager::require_active_license();

        $course = get_course($params['courseid']);
        self::process_cohort_enrolments($course, $params['action'], $params['cohortids']);
        self::process_manual_enrolments($course, $params['action'], $params['userids']);

        return [
            'success' => true,
            'message' => 'Enrolments processed successfully',
        ];
    }

    /**
     * Resolve the subcourse module ID from Moodle modules table.
     *
     * @return int Subcourse module ID (0 if not found).
     */
    private static function get_subcourse_module_id(): int {
        global $DB;
        return (int)$DB->get_field('modules', 'id', ['name' => 'subcourse']);
    }

    /**
     * Resolve all child course IDs linked as subcourses inside a container course.
     *
     * @param int $courseid Container course ID.
     * @return array<int> Linked child course IDs.
     */
    private static function get_linked_subcourse_ids(int $courseid): array {
        global $DB;

        $submoduleid = self::get_subcourse_module_id();
        if (!$submoduleid) {
            return [];
        }

        $sql = "
            SELECT DISTINCT s.refcourse
              FROM {course_modules} cm
              JOIN {subcourse} s ON s.id = cm.instance
             WHERE cm.course = :courseid AND cm.module = :submoduleid AND cm.deletioninprogress = 0
        ";
        $linked = $DB->get_fieldset_sql($sql, [
            'courseid'    => $courseid,
            'submoduleid' => $submoduleid,
        ]);

        return $linked ? array_map('intval', $linked) : [];
    }

    /**
     * Resolve the Moodle student role ID (fallback to standard role ID 5).
     *
     * @return int Student role ID.
     */
    private static function get_student_role_id(): int {
        global $DB;
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], 'id', IGNORE_MULTIPLE);
        return $studentrole ? (int)$studentrole->id : 5;
    }

    /**
     * Fetch the manual enrolment instance for a course if present.
     *
     * @param int $courseid Course ID.
     * @return stdClass|null Enrolment instance record or null.
     */
    private static function get_manual_enrol_instance(int $courseid): ?stdClass {
        global $DB;
        $instance = $DB->get_record('enrol', ['enrol' => 'manual', 'courseid' => $courseid]);
        return $instance ? $instance : null;
    }

    /**
     * Fetch or create the manual enrolment instance for a container course.
     *
     * @param stdClass $course Course object.
     * @param \enrol_plugin $manualplugin Manual enrolment plugin instance.
     * @return stdClass|null Enrolment instance record or null.
     */
    private static function resolve_manual_enrol_instance(stdClass $course, \enrol_plugin $manualplugin): ?stdClass {
        global $DB;

        $instance = self::get_manual_enrol_instance((int)$course->id);
        if ($instance) {
            return $instance;
        }

        $instanceid = $manualplugin->add_instance($course);
        $created = $DB->get_record('enrol', ['id' => $instanceid]);
        return $created ? $created : null;
    }

    /**
     * Process cohort enrolment assignments or removals on the container course.
     *
     * @param stdClass $course Course object.
     * @param string $action Action: assign or remove.
     * @param array $cohortids List of cohort IDs.
     * @return void
     */
    private static function process_cohort_enrolments(stdClass $course, string $action, array $cohortids): void {
        $enrolplugin = enrol_get_plugin('cohort');
        if (empty($cohortids) || !$enrolplugin) {
            return;
        }

        $roleid = self::get_student_role_id();
        foreach ($cohortids as $cohortid) {
            self::sync_single_cohort_enrolment($course, $enrolplugin, (int)$cohortid, $action, $roleid);
        }
    }

    /**
     * Assign or remove a single cohort enrolment instance for the course.
     *
     * @param stdClass $course Course object.
     * @param \enrol_plugin $enrolplugin Cohort enrolment plugin.
     * @param int $cohortid Cohort ID.
     * @param string $action Action: assign or remove.
     * @param int $roleid Role ID.
     * @return void
     */
    private static function sync_single_cohort_enrolment(
        stdClass $course,
        \enrol_plugin $enrolplugin,
        int $cohortid,
        string $action,
        int $roleid
    ): void {
        global $DB;

        $instance = $DB->get_record('enrol', [
            'enrol'      => 'cohort',
            'courseid'   => $course->id,
            'customint1' => $cohortid,
        ]);

        if ($action === 'assign') {
            if (!$instance) {
                $enrolplugin->add_instance($course, [
                    'customint1' => $cohortid,
                    'roleid'     => $roleid,
                    'status'     => ENROL_INSTANCE_ENABLED,
                ]);
            }
            \tool_management_console\moodle_version_helper::sync_cohort_enrolments($course->id);
            return;
        }

        if ($action === 'remove' && $instance) {
            $enrolplugin->delete_instance($instance);
        }
    }

    /**
     * Process direct manual user enrolments and removals on the learning path.
     *
     * @param stdClass $course Course object.
     * @param string $action Action: assign or remove.
     * @param array $userids List of user IDs.
     * @return void
     */
    private static function process_manual_enrolments(stdClass $course, string $action, array $userids): void {
        if (empty($userids)) {
            return;
        }

        $manualplugin = enrol_get_plugin('manual');
        if (!$manualplugin) {
            return;
        }

        $instance = self::resolve_manual_enrol_instance($course, $manualplugin);
        if (!$instance) {
            return;
        }

        $roleid = self::get_student_role_id();
        $subcourseids = ($action === 'remove') ? self::get_linked_subcourse_ids((int)$course->id) : [];

        foreach ($userids as $userid) {
            self::sync_single_manual_enrolment($manualplugin, $instance, (int)$userid, $action, $roleid, $subcourseids);
        }
    }

    /**
     * Enrol or unenrol a single user via manual enrolment and cascade removal to subcourses.
     *
     * @param \enrol_plugin $manualplugin Manual enrolment plugin.
     * @param stdClass $instance Manual enrolment instance on the container course.
     * @param int $userid User ID.
     * @param string $action Action: assign or remove.
     * @param int $roleid Role ID.
     * @param array<int> $subcourseids Linked child course IDs.
     * @return void
     */
    private static function sync_single_manual_enrolment(
        \enrol_plugin $manualplugin,
        stdClass $instance,
        int $userid,
        string $action,
        int $roleid,
        array $subcourseids
    ): void {
        if ($action === 'assign') {
            $manualplugin->enrol_user($instance, $userid, $roleid);
            return;
        }

        if ($action === 'remove') {
            $manualplugin->unenrol_user($instance, $userid);
            self::unenrol_user_from_subcourses($manualplugin, $userid, $subcourseids);
        }
    }

    /**
     * Unenrol a user from manual enrolment instances of linked child subcourses.
     *
     * @param \enrol_plugin $manualplugin Manual enrolment plugin.
     * @param int $userid User ID.
     * @param array<int> $subcourseids Linked child course IDs.
     * @return void
     */
    private static function unenrol_user_from_subcourses(
        \enrol_plugin $manualplugin,
        int $userid,
        array $subcourseids
    ): void {
        foreach ($subcourseids as $subcourseid) {
            $submanual = self::get_manual_enrol_instance($subcourseid);
            if ($submanual) {
                $manualplugin->unenrol_user($submanual, $userid);
            }
        }
    }

    /**
     * Return structure for manage_learning_path_enrolments.
     *
     * @return external_single_structure
     */
    public static function manage_learning_path_enrolments_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Operation succeeded'),
            'message' => new external_value(PARAM_TEXT, 'Status message'),
        ]);
    }
}
