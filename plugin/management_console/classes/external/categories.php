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
 * External service for categories in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\external;

use context_system;
use core_course_category;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use tool_management_console\repository\category_repository;
use stdClass;

/**
 * Categories external service class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class categories extends external_api {
    /**
     * Describes the parameters for get_categories.
     *
     * @return external_function_parameters
     */
    public static function get_categories_parameters(): external_function_parameters {
        return new external_function_parameters([
            'page'    => new external_value(PARAM_INT, 'Page index', VALUE_DEFAULT, 0),
            'perpage' => new external_value(PARAM_INT, 'Categories per page', VALUE_DEFAULT, 50),
        ]);
    }

    /**
     * Get paginated list of categories.
     *
     * @param int $page
     * @param int $perpage
     * @return array
     */
    public static function get_categories(int $page = 0, int $perpage = 50): array {
        global $DB;

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/category:viewhiddencategories', $context);

        $params = self::validate_parameters(self::get_categories_parameters(), [
            'page'    => $page,
            'perpage' => $perpage,
        ]);
        $params['perpage'] = min(max(1, $params['perpage']), 200);

        $totalcount = category_repository::count_all();
        $records = category_repository::get_paginated($params['page'], $params['perpage']);

        $categories = [];
        foreach ($records as $r) {
            $categories[] = [
                'id'          => (int)$r->id,
                'name'        => (string)$r->name,
                'idnumber'    => (string)($r->idnumber ?? ''),
                'description' => (string)($r->description ?? ''),
                'parent'      => (int)$r->parent,
                'parentname'  => (string)$r->parentname,
                'coursecount' => (int)$r->coursecount,
                'visible'     => (int)$r->visible,
            ];
        }

        return [
            'totalcount' => $totalcount,
            'page'       => (int)$params['page'],
            'perpage'    => (int)$params['perpage'],
            'categories' => $categories,
        ];
    }

    /**
     * Describes the return structure for get_categories.
     *
     * @return external_single_structure
     */
    public static function get_categories_returns(): external_single_structure {
        return new external_single_structure([
            'totalcount' => new external_value(PARAM_INT, 'Total categories count'),
            'page'       => new external_value(PARAM_INT, 'Current page index'),
            'perpage'    => new external_value(PARAM_INT, 'Items per page'),
            'categories' => new external_multiple_structure(
                new external_single_structure([
                    'id'          => new external_value(PARAM_INT, 'Category ID'),
                    'name'        => new external_value(PARAM_TEXT, 'Category name'),
                    'idnumber'    => new external_value(PARAM_TEXT, 'ID number'),
                    'description' => new external_value(PARAM_RAW, 'Description'),
                    'parent'      => new external_value(PARAM_INT, 'Parent category ID'),
                    'parentname'  => new external_value(PARAM_TEXT, 'Parent category name'),
                    'coursecount' => new external_value(PARAM_INT, 'Number of courses in category'),
                    'visible'     => new external_value(PARAM_INT, '1: visible, 0: hidden'),
                ])
            ),
        ]);
    }

    /**
     * Describes the parameters for get_categories_flat.
     *
     * @return external_function_parameters
     */
    public static function get_categories_flat_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Get all categories in flat list structure.
     *
     * @return array
     */
    public static function get_categories_flat(): array {
        global $DB;

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('moodle/category:viewhiddencategories', $context);

        $records = category_repository::get_flat_categories();
        $list = [];
        foreach ($records as $r) {
            $parentname = '';
            if ($r->parent > 0 && isset($records[$r->parent])) {
                $parentname = $records[$r->parent]->name;
            }
            $list[] = [
                'id'          => (int)$r->id,
                'name'        => (string)$r->name,
                'parent'      => (int)$r->parent,
                'parentname'  => (string)$parentname,
                'depth'       => (int)$r->depth,
                'path'        => (string)$r->path,
                'visible'     => (int)$r->visible,
                'coursecount' => (int)$r->coursecount,
            ];
        }

        return ['categories' => $list];
    }

    /**
     * Describes the return structure for get_categories_flat.
     *
     * @return external_single_structure
     */
    public static function get_categories_flat_returns(): external_single_structure {
        return new external_single_structure([
            'categories' => new external_multiple_structure(
                new external_single_structure([
                    'id'          => new external_value(PARAM_INT, 'Category ID'),
                    'name'        => new external_value(PARAM_TEXT, 'Category name'),
                    'parent'      => new external_value(PARAM_INT, 'Parent ID'),
                    'parentname'  => new external_value(PARAM_TEXT, 'Parent category name', VALUE_OPTIONAL),
                    'depth'       => new external_value(PARAM_INT, 'Category depth level'),
                    'path'        => new external_value(PARAM_TEXT, 'Category tree path'),
                    'visible'     => new external_value(PARAM_INT, 'Visibility status'),
                    'coursecount' => new external_value(PARAM_INT, 'Number of courses'),
                ])
            ),
        ]);
    }

    /**
     * Describes the parameters for category_action.
     *
     * @return external_function_parameters
     */
    public static function category_action_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action'      => new external_value(PARAM_ALPHA, 'Action: create, edit, hide, show, delete'),
            'categoryids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Category ID'),
                'Array of IDs for bulk actions',
                VALUE_DEFAULT,
                []
            ),
            'categoryid'  => new external_value(PARAM_INT, 'Target Category ID for edit or single action', VALUE_DEFAULT, 0),
            'name'        => new external_value(PARAM_TEXT, 'Category name', VALUE_DEFAULT, ''),
            'parent'      => new external_value(PARAM_INT, 'Parent category ID', VALUE_DEFAULT, 0),
            'description' => new external_value(PARAM_RAW, 'Description HTML/text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Perform course category actions (create, edit, hide, show, delete).
     *
     * @param string $action
     * @param array $categoryids
     * @param int $categoryid
     * @param string $name
     * @param int $parent
     * @param string $description
     * @return array
     * @throws \moodle_exception
     * @throws \required_capability_exception
     */
    public static function category_action(
        string $action,
        array $categoryids = [],
        int $categoryid = 0,
        string $name = '',
        int $parent = 0,
        string $description = ''
    ): array {
        global $DB;

        $context = context_system::instance();
        self::validate_context($context);

        $params = self::validate_parameters(self::category_action_parameters(), [
            'action'      => $action,
            'categoryids' => $categoryids,
            'categoryid'  => $categoryid,
            'name'        => $name,
            'parent'      => $parent,
            'description' => $description,
        ]);

        $ids = self::resolve_target_category_ids($params);
        $transaction = $DB->start_delegated_transaction();
        try {
            $result = self::dispatch_category_action($params['action'], $params, $ids);
            $transaction->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            return self::handle_category_action_exception($transaction, $e);
        }
    }

    /**
     * Merge explicit category IDs list with single target category ID.
     *
     * @param array $params
     * @return array
     */
    private static function resolve_target_category_ids(array $params): array {
        $ids = $params['categoryids'];
        if ($params['categoryid'] > 0 && !in_array($params['categoryid'], $ids)) {
            $ids[] = $params['categoryid'];
        }

        return $ids;
    }

    /**
     * Dispatch a validated category action inside the active transaction.
     *
     * @param string $act
     * @param array $params
     * @param array $ids
     * @return array
     */
    private static function dispatch_category_action(string $act, array $params, array $ids): array {
        if ($act === 'create') {
            return self::create_category_action($params);
        }
        if ($act === 'edit') {
            return self::edit_category_action($params);
        }
        if ($act === 'hide' || $act === 'show') {
            $visible = ($act === 'show') ? 1 : 0;
            $affected = self::set_categories_visibility($ids, $visible);
            return [
                'success'       => true,
                'message'       => "Category action {$act} executed successfully.",
                'affectedcount' => $affected,
            ];
        }
        if ($act === 'delete') {
            return self::delete_categories_action($ids);
        }

        return ['success' => false, 'message' => 'Unknown action: ' . $act, 'affectedcount' => 0];
    }

    /**
     * Create a new course category.
     *
     * @param array $params
     * @return array
     */
    private static function create_category_action(array $params): array {
        $parentcontext = ($params['parent'] > 0)
            ? \context_coursecat::instance($params['parent'])
            : \context_system::instance();
        require_capability('moodle/category:manage', $parentcontext);
        \tool_management_console\license_manager::require_active_license();

        if (empty($params['name'])) {
            return ['success' => false, 'message' => 'Category name is required', 'affectedcount' => 0];
        }

        $data = new stdClass();
        $data->name = $params['name'];
        $data->parent = $params['parent'];
        $data->description = clean_text($params['description'], FORMAT_HTML);
        $data->descriptionformat = FORMAT_HTML;
        $cat = core_course_category::create($data);

        return [
            'success'       => true,
            'message'       => 'Category created with ID ' . $cat->id,
            'affectedcount' => 1,
        ];
    }

    /**
     * Modify an existing course category after checking manage capabilities.
     *
     * @param array $params
     * @return array
     */
    private static function edit_category_action(array $params): array {
        if (empty($params['categoryid']) || empty($params['name'])) {
            return ['success' => false, 'message' => 'categoryid and name are required', 'affectedcount' => 0];
        }

        self::check_category_edit_permissions($params);

        $cat = core_course_category::get($params['categoryid']);
        $data = new stdClass();
        $data->id = $params['categoryid'];
        $data->name = $params['name'];
        $data->parent = $params['parent'];
        $data->description = clean_text($params['description'], FORMAT_HTML);
        $data->descriptionformat = FORMAT_HTML;
        $cat->update($data);

        return [
            'success'       => true,
            'message'       => 'Category updated successfully',
            'affectedcount' => 1,
        ];
    }

    /**
     * Enforce manage capabilities on source and destination parent categories and active license.
     *
     * @param array $params
     * @return void
     */
    private static function check_category_edit_permissions(array $params): void {
        require_capability('moodle/category:manage', \context_coursecat::instance($params['categoryid']));
        if ($params['parent'] != 0) {
            $cat = core_course_category::get($params['categoryid']);
            if ($cat->parent != $params['parent']) {
                require_capability('moodle/category:manage', \context_coursecat::instance($params['parent']));
            }
        }
        \tool_management_console\license_manager::require_active_license();
    }

    /**
     * Toggle visibility (hide/show) across target category IDs.
     *
     * @param array $ids
     * @param int $visible
     * @return int
     */
    private static function set_categories_visibility(array $ids, int $visible): int {
        $affected = 0;
        foreach ($ids as $cid) {
            require_capability('moodle/category:manage', \context_coursecat::instance($cid));
            \tool_management_console\license_manager::require_active_license();
            $cat = core_course_category::get($cid, IGNORE_MISSING);
            if (!$cat) {
                continue;
            }
            $updatedata = new stdClass();
            $updatedata->id = $cid;
            $updatedata->visible = $visible;
            $cat->update($updatedata);
            $affected++;
        }

        return $affected;
    }

    /**
     * Delete empty target categories and report any skipped categories containing courses.
     *
     * @param array $ids
     * @return array
     */
    private static function delete_categories_action(array $ids): array {
        $affected = 0;
        $undeleted = [];
        foreach ($ids as $cid) {
            require_capability('moodle/category:manage', \context_coursecat::instance($cid));
            \tool_management_console\license_manager::require_active_license();
            $cat = core_course_category::get($cid, IGNORE_MISSING);
            if (!$cat) {
                continue;
            }
            if ($cat->coursecount == 0) {
                $cat->delete_full(false);
                $affected++;
            } else {
                $undeleted[] = $cat->name;
            }
        }

        if (!empty($undeleted)) {
            $warningmsg = 'Acción completada. Las siguientes categorías no se eliminaron porque contienen cursos: '
                . implode(', ', $undeleted);
            return [
                'success'       => true,
                'message'       => $warningmsg,
                'affectedcount' => $affected,
            ];
        }

        return [
            'success'       => true,
            'message'       => 'Category action delete executed successfully.',
            'affectedcount' => $affected,
        ];
    }

    /**
     * Rollback transaction and normalize exception response for category_action.
     *
     * @param \moodle_transaction $transaction
     * @param \Throwable $e
     * @return array
     * @throws \Throwable
     */
    private static function handle_category_action_exception(\moodle_transaction $transaction, \Throwable $e): array {
        try {
            $transaction->rollback($e);
        } catch (\Throwable $rollbackex) {
            if ($rollbackex !== $e) {
                throw $rollbackex;
            }
        }
        if ($e instanceof \required_capability_exception) {
            throw $e;
        }
        debugging($e->getMessage(), DEBUG_DEVELOPER);

        return ['success' => false, 'message' => $e->getMessage(), 'affectedcount' => 0];
    }

    /**
     * Describes the return structure for category_action.
     *
     * @return external_single_structure
     */
    public static function category_action_returns(): external_single_structure {
        return new external_single_structure([
            'success'       => new external_value(PARAM_BOOL, 'True if operation succeeded'),
            'message'       => new external_value(PARAM_TEXT, 'Status description message'),
            'affectedcount' => new external_value(PARAM_INT, 'Number of categories affected'),
        ]);
    }

    /**
     * Describes the parameters for get_category_detail.
     *
     * @return external_function_parameters
     */
    public static function get_category_detail_parameters(): external_function_parameters {
        return new external_function_parameters([
            'categoryid' => new external_value(PARAM_INT, 'Category ID'),
            'limitfrom'  => new external_value(PARAM_INT, 'Offset for category courses', VALUE_DEFAULT, 0),
            'limitnum'   => new external_value(PARAM_INT, 'Limit for category courses (max 500, default 200)', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Get details and courses for a specific category.
     *
     * @param int $categoryid
     * @param int $limitfrom
     * @param int $limitnum
     * @return array
     */
    public static function get_category_detail(int $categoryid, int $limitfrom = 0, int $limitnum = 0): array {
        $params = self::validate_parameters(self::get_category_detail_parameters(), [
            'categoryid' => $categoryid,
            'limitfrom'  => $limitfrom,
            'limitnum'   => $limitnum,
        ]);

        $cat = core_course_category::get($params['categoryid'], MUST_EXIST);
        $context = \context_coursecat::instance($cat->id);
        self::validate_context($context);
        if (empty($cat->visible)) {
            require_capability('moodle/category:viewhiddencategories', $context);
        }

        $subcategories = self::format_category_subcategories($cat);

        // Security TD-DATA-001: Server-side bounded pagination with ceiling of 500.
        $offset = max(0, (int)$params['limitfrom']);
        $limit = self::resolve_category_courses_limit((int)$params['limitnum']);
        $records = category_repository::get_courses_by_category($cat->id, $offset, $limit);
        $courses = self::format_category_courses($records);

        return [
            'id'            => (int)$cat->id,
            'name'          => (string)$cat->name,
            'description'   => (string)$cat->description,
            'subcategories' => $subcategories,
            'courses'       => $courses,
        ];
    }

    /**
     * Resolve bounded pagination limit for category course listing.
     *
     * @param int $reqlimit
     * @return int
     */
    private static function resolve_category_courses_limit(int $reqlimit): int {
        if ($reqlimit > 0 && $reqlimit <= 500) {
            return $reqlimit;
        }

        return 200;
    }

    /**
     * Format direct child subcategories for a course category.
     *
     * @param core_course_category $cat
     * @return array
     */
    private static function format_category_subcategories(core_course_category $cat): array {
        $subcategories = [];
        foreach ($cat->get_children() as $child) {
            $subcategories[] = [
                'id'          => (int)$child->id,
                'name'        => (string)$child->name,
                'coursecount' => (int)$child->coursecount,
                'visible'     => (int)$child->visible,
            ];
        }

        return $subcategories;
    }

    /**
     * Format course records belonging to a category.
     *
     * @param array $records
     * @return array
     */
    private static function format_category_courses(array $records): array {
        $courses = [];
        foreach ($records as $c) {
            $courses[] = [
                'id'             => (int)$c->id,
                'fullname'       => (string)$c->fullname,
                'shortname'      => (string)$c->shortname,
                'visible'        => (int)$c->visible,
                'enrolledcount'  => (int)$c->enrolledcount,
                'completedcount' => isset($c->completedcount) ? (int)$c->completedcount : 0,
            ];
        }

        return $courses;
    }

    /**
     * Describes the return structure for get_category_detail.
     *
     * @return external_single_structure
     */
    public static function get_category_detail_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Category ID'),
            'name' => new external_value(PARAM_TEXT, 'Category name'),
            'description' => new external_value(PARAM_RAW, 'Category description'),
            'subcategories' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Category ID'),
                    'name' => new external_value(PARAM_TEXT, 'Category name'),
                    'coursecount' => new external_value(PARAM_INT, 'Course count'),
                    'visible' => new external_value(PARAM_INT, 'Visibility status'),
                ])
            ),
            'courses' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Course ID'),
                    'fullname' => new external_value(PARAM_TEXT, 'Course fullname'),
                    'shortname' => new external_value(PARAM_TEXT, 'Course shortname'),
                    'visible' => new external_value(PARAM_INT, 'Visibility status'),
                    'enrolledcount' => new external_value(PARAM_INT, 'Enrolled users count'),
                    'completedcount' => new external_value(PARAM_INT, 'Completed users count'),
                ])
            ),
        ]);
    }
}
