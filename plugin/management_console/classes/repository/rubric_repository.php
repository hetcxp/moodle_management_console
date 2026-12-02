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
 * Rubric repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

use context_system;
use core_text;
use grading_manager;
use gradingform_controller;
use gradingform_rubric_controller;
use moodle_exception;
use stdClass;

/**
 * Repository class for managing site-wide shared rubric templates.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rubric_repository {
    /**
     * Build tokenized search WHERE conditions for rubric templates.
     *
     * @param string $search Search query string.
     * @param string $where Base WHERE clause.
     * @param array $params Existing query parameters.
     * @return array Tuple of updated [$where, $params].
     */
    private static function build_templates_search_where(string $search, string $where, array $params): array {
        global $DB;
        if (empty($search)) {
            return [$where, $params];
        }
        $tokens = preg_split('/\s+/', trim($search));
        $searchconditions = [];
        $i = 0;
        foreach ($tokens as $token) {
            if (empty($token)) {
                continue;
            }
            $pname1 = 'token_n_' . $i;
            $pname2 = 'token_d_' . $i++;
            $escaped = '%' . $DB->sql_like_escape(core_text::strtolower($token)) . '%';
            $params[$pname1] = $escaped;
            $params[$pname2] = $escaped;
            $searchconditions[] = "(" . $DB->sql_like('LOWER(gd.name)', ':' . $pname1, false) .
                " OR " . $DB->sql_like('LOWER(gd.description)', ':' . $pname2, false) . ")";
        }
        if (!empty($searchconditions)) {
            $where .= " AND " . implode(' AND ', $searchconditions);
        }
        return [$where, $params];
    }

    /**
     * Fetch rubric levels indexed by criterion ID.
     *
     * @param array $critids Criterion IDs.
     * @return array Map of criterion ID to formatted level items.
     */
    private static function fetch_levels_by_criteria(array $critids): array {
        global $DB;
        if (empty($critids)) {
            return [];
        }
        [$critinsql, $critinparams] = $DB->get_in_or_equal($critids, SQL_PARAMS_NAMED);
        $levelssql = "SELECT l.id, l.criterionid, l.score, l.definition, l.definitionformat
                        FROM {gradingform_rubric_levels} l
                       WHERE l.criterionid $critinsql
                    ORDER BY l.criterionid ASC, l.score ASC";
        $levelrecords = $DB->get_records_sql($levelssql, $critinparams);
        $levelsbycriteria = [];
        foreach ($levelrecords as $lvl) {
            $levelsbycriteria[$lvl->criterionid][] = [
                'id'               => (int)$lvl->id,
                'score'            => (float)$lvl->score,
                'definition'       => clean_text((string)$lvl->definition, (int)$lvl->definitionformat),
                'definitionformat' => (int)$lvl->definitionformat,
            ];
        }
        return $levelsbycriteria;
    }

    /**
     * Fetch rubric criteria with nested levels indexed by definition ID.
     *
     * @param array $defids Grading definition IDs.
     * @return array Map of definition ID to formatted criteria items.
     */
    private static function fetch_criteria_by_definitions(array $defids): array {
        global $DB;
        if (empty($defids)) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($defids, SQL_PARAMS_NAMED);
        $criteriasql = "SELECT c.id, c.definitionid, c.sortorder, c.description, c.descriptionformat
                          FROM {gradingform_rubric_criteria} c
                         WHERE c.definitionid $insql
                      ORDER BY c.definitionid ASC, c.sortorder ASC";
        $criteriarecords = $DB->get_records_sql($criteriasql, $inparams);
        if (empty($criteriarecords)) {
            return [];
        }

        $levelsbycriteria = self::fetch_levels_by_criteria(array_keys($criteriarecords));
        $criteriabydef = [];
        foreach ($criteriarecords as $crit) {
            $critlevels = isset($levelsbycriteria[$crit->id]) ? $levelsbycriteria[$crit->id] : [];
            $criteriabydef[$crit->definitionid][] = [
                'id'                => (int)$crit->id,
                'sortorder'         => (int)$crit->sortorder,
                'description'       => clean_text((string)$crit->description, (int)$crit->descriptionformat),
                'descriptionformat' => (int)$crit->descriptionformat,
                'levels'            => $critlevels,
            ];
        }
        return $criteriabydef;
    }

    /**
     * Calculate maximum score across all levels of a single criterion.
     *
     * @param array $levels Criterion levels array.
     * @return float Maximum level score.
     */
    private static function calculate_single_criterion_max_score(array $levels): float {
        $critmax = 0.0;
        foreach ($levels as $lvl) {
            if ($lvl['score'] > $critmax) {
                $critmax = (float)$lvl['score'];
            }
        }
        return $critmax;
    }

    /**
     * Calculate total maximum score for a rubric's criteria list.
     *
     * @param array $critlist Formatted criteria list.
     * @return float Total maximum score.
     */
    private static function calculate_criteria_max_score(array $critlist): float {
        $maxscore = 0.0;
        foreach ($critlist as $crit) {
            $maxscore += self::calculate_single_criterion_max_score($crit['levels']);
        }
        return $maxscore;
    }

    /**
     * Format a rubric definition DB row into a template DTO.
     *
     * @param stdClass $row Definition DB record.
     * @param array $critlist Criteria list for the definition.
     * @return array Formatted template item.
     */
    private static function format_template_row(stdClass $row, array $critlist): array {
        $author = 'Moodle';
        if (!empty($row->firstname) || !empty($row->lastname)) {
            $author = trim($row->firstname . ' ' . $row->lastname);
        }

        return [
            'id'                => (int)$row->id,
            'areaid'            => (int)$row->areaid,
            'name'              => (string)$row->name,
            'description'       => clean_text((string)$row->description, (int)$row->descriptionformat),
            'descriptionformat' => (int)$row->descriptionformat,
            'status'            => (int)$row->status,
            'criteria_count'    => count($critlist),
            'max_score'         => self::calculate_criteria_max_score($critlist),
            'author_name'       => $author,
            'timecreated'       => (int)$row->timecreated,
            'timemodified'      => (int)$row->timemodified,
            'criteria'          => $critlist,
        ];
    }

    /**
     * Get paginated rubric templates with criteria and levels.
     *
     * @param string $search Search query
     * @param int $page Page offset
     * @param int $perpage Number of items per page
     * @return array Array with total and templates list
     */
    public static function get_templates(string $search = '', int $page = 0, int $perpage = 50): array {
        global $DB;

        $syscontext = context_system::instance();
        $params = [
            'contextid' => $syscontext->id,
            'method'    => 'rubric',
            'component' => 'core_grading',
        ];
        $basewhere = "gd.method = :method AND ga.component = :component AND ga.contextid = :contextid";
        [$where, $params] = self::build_templates_search_where($search, $basewhere, $params);

        $countsql = "SELECT COUNT(gd.id)
                       FROM {grading_definitions} gd
                       JOIN {grading_areas} ga ON gd.areaid = ga.id
                      WHERE $where";
        $total = (int)$DB->count_records_sql($countsql, $params);

        $fromandwhere = "FROM {grading_definitions} gd
                         JOIN {grading_areas} ga ON gd.areaid = ga.id
                    LEFT JOIN {user} u ON gd.usercreated = u.id
                        WHERE $where
                     ORDER BY gd.timemodified DESC, gd.name ASC";

        $fields = "gd.id, gd.areaid, gd.name, gd.description, gd.descriptionformat,
                   gd.status, gd.copiedfromid, gd.timecreated, gd.timemodified,
                   gd.usercreated, gd.usermodified,
                   u.firstname, u.lastname";

        $records = $DB->get_records_sql("SELECT $fields $fromandwhere", $params, $page * $perpage, $perpage);
        if (empty($records)) {
            return [
                'total'     => $total,
                'templates' => [],
            ];
        }

        $criteriabydef = self::fetch_criteria_by_definitions(array_keys($records));
        $templates = [];
        foreach ($records as $row) {
            $critlist = isset($criteriabydef[$row->id]) ? $criteriabydef[$row->id] : [];
            $templates[] = self::format_template_row($row, $critlist);
        }

        return [
            'total'     => $total,
            'templates' => $templates,
        ];
    }

    /**
     * Fetch and validate a site-wide rubric template record by definition ID.
     *
     * @param int $templateid Template definition ID.
     * @param string $noncoreerror Error message if template is outside core_grading.
     * @return stdClass Definition record with grading area metadata.
     */
    private static function require_site_rubric_template(int $templateid, string $noncoreerror): stdClass {
        global $DB;
        if ($templateid <= 0) {
            throw new moodle_exception('invalidrecord', 'error', '', 'ID de plantilla no proporcionado');
        }

        $sql = "SELECT gd.*, ga.contextid, ga.component
                  FROM {grading_definitions} gd
                  JOIN {grading_areas} ga ON gd.areaid = ga.id
                 WHERE gd.id = :id AND gd.method = 'rubric'";
        $record = $DB->get_record_sql($sql, ['id' => $templateid]);

        if (!$record) {
            throw new moodle_exception('invalidrecord', 'error', '', 'Plantilla de rúbrica no encontrada');
        }

        if ($record->component !== 'core_grading') {
            throw new moodle_exception('nopermissions', 'error', '', $noncoreerror);
        }

        return $record;
    }

    /**
     * Parse criteria JSON string into a non-empty criteria array.
     *
     * @param string $criteriajson JSON string with criteria and levels.
     * @return array Parsed criteria items.
     */
    private static function parse_criteria_json(string $criteriajson): array {
        if (empty($criteriajson)) {
            return [];
        }
        $decoded = json_decode($criteriajson, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Validate rubric template name and criteria payload.
     *
     * @param string $name Rubric name.
     * @param string $criteriajson Criteria JSON payload.
     * @return array Tuple of [$trimmedname, $parsedcriteria].
     */
    private static function validate_template_payload(string $name, string $criteriajson): array {
        $trimmed = trim($name);
        if (empty($trimmed)) {
            throw new moodle_exception('invalidparameter', 'error', '', 'El nombre de la rúbrica es obligatorio');
        }

        $parsedcriteria = self::parse_criteria_json($criteriajson);
        if (empty($parsedcriteria)) {
            $err = 'La rúbrica debe contener al menos un criterio de evaluación';
            throw new moodle_exception('invalidparameter', 'error', '', $err);
        }

        return [$trimmed, $parsedcriteria];
    }

    /**
     * Build grading definition payload for rubric controller persistence.
     *
     * @param string $name Rubric name.
     * @param string $description Rubric description.
     * @param array $criteriadata Formatted rubric criteria structure.
     * @return stdClass Definition object for update_definition.
     */
    private static function build_rubric_definition(string $name, string $description, array $criteriadata): stdClass {
        $def = new stdClass();
        $def->name = $name;
        $def->description = $description;
        $def->description_editor = [
            'text'   => $description,
            'format' => FORMAT_HTML,
        ];
        $def->status = gradingform_controller::DEFINITION_STATUS_READY;
        $def->rubric = [
            'options'  => gradingform_rubric_controller::get_default_options(),
            'criteria' => $criteriadata,
        ];
        return $def;
    }

    /**
     * Delete a site-wide shared rubric template.
     *
     * @param int $templateid Template definition ID.
     * @return array Result payload.
     */
    private static function delete_template(int $templateid): array {
        global $DB;
        $record = self::require_site_rubric_template(
            $templateid,
            'Solo se permite eliminar plantillas del banco del sitio'
        );

        $manager = get_grading_manager($record->areaid);
        $controller = $manager->get_controller('rubric');
        $controller->delete_definition();

        // Clean up the shared area record.
        $DB->delete_records('grading_areas', ['id' => $record->areaid]);

        return [
            'success'    => 1,
            'templateid' => $templateid,
        ];
    }

    /**
     * Create a new site-wide shared rubric template.
     *
     * @param string $name Rubric name.
     * @param string $description Rubric description.
     * @param string $criteriajson Criteria JSON string.
     * @param int $userid Current user ID.
     * @return array Result payload.
     */
    private static function create_template(
        string $name,
        string $description,
        string $criteriajson,
        int $userid
    ): array {
        [$trimmedname, $parsedcriteria] = self::validate_template_payload($name, $criteriajson);

        $syscontext = context_system::instance();
        $manager = get_grading_manager($syscontext, 'core_grading', 'shared_rubric_builder');
        $newareaid = $manager->create_shared_area('rubric');

        $targetmanager = get_grading_manager($newareaid);
        $targetcontroller = $targetmanager->get_controller('rubric');

        $criteriadata = self::format_criteria_data($parsedcriteria, false);
        $newdef = self::build_rubric_definition($trimmedname, $description, $criteriadata);

        $targetcontroller->update_definition($newdef, $userid > 0 ? $userid : null);
        $createddef = $targetcontroller->get_definition();

        return [
            'success'    => 1,
            'templateid' => (int)$createddef->id,
        ];
    }

    /**
     * Modify an existing site-wide shared rubric template.
     *
     * @param int $templateid Template definition ID.
     * @param string $name Rubric name.
     * @param string $description Rubric description.
     * @param string $criteriajson Criteria JSON string.
     * @param int $userid Current user ID.
     * @return array Result payload.
     */
    private static function update_template(
        int $templateid,
        string $name,
        string $description,
        string $criteriajson,
        int $userid
    ): array {
        $record = self::require_site_rubric_template(
            $templateid,
            'Solo se permite modificar plantillas del banco del sitio'
        );
        [$trimmedname, $parsedcriteria] = self::validate_template_payload($name, $criteriajson);

        $manager = get_grading_manager($record->areaid);
        $controller = $manager->get_controller('rubric');

        $criteriadata = self::format_criteria_data($parsedcriteria, true);
        $def = self::build_rubric_definition($trimmedname, $description, $criteriadata);

        $controller->update_definition($def, $userid > 0 ? $userid : null);

        return [
            'success'    => 1,
            'templateid' => $templateid,
        ];
    }

    /**
     * Execute actions on rubric templates (create, delete, update).
     *
     * @param string $action Action name: 'create', 'update' or 'delete'
     * @param int $templateid Template definition ID (for delete or update)
     * @param string $name Rubric name (for create or update)
     * @param string $description Rubric description (for create or update)
     * @param string $criteriajson JSON string with criteria and levels
     * @param int $userid Current user ID
     * @return array Result array with success and templateid
     */
    public static function rubric_action(
        string $action,
        int $templateid = 0,
        string $name = '',
        string $description = '',
        string $criteriajson = '',
        int $userid = 0
    ): array {
        global $CFG;

        require_once($CFG->dirroot . '/grade/grading/lib.php');
        require_once($CFG->dirroot . '/grade/grading/form/rubric/lib.php');

        switch ($action) {
            case 'delete':
                return self::delete_template($templateid);
            case 'create':
                return self::create_template($name, $description, $criteriajson, $userid);
            case 'update':
                return self::update_template($templateid, $name, $description, $criteriajson, $userid);
            default:
                throw new moodle_exception('invalidaction', 'error', '', 'Acción no reconocida: ' . s($action));
        }
    }

    /**
     * Format criteria and levels for gradingform_rubric_controller.
     *
     * @param array $parsedcriteria Array of criteria with levels
     * @param bool $preserveexistingids Whether to keep existing numeric IDs
     * @return array
     */
    private static function format_criteria_data(array $parsedcriteria, bool $preserveexistingids = false): array {
        $criteriadata = [];
        $critindex = 1;
        foreach ($parsedcriteria as $crit) {
            $existingid = self::resolve_existing_item_id($crit, $preserveexistingids);
            if ($existingid > 0) {
                $critkey = $existingid;
            } else {
                $critkey = 'NEWID' . $critindex++;
            }
            $criteriadata[$critkey] = self::build_criterion_entry($crit, $critindex, $preserveexistingids);
        }
        return $criteriadata;
    }

    /**
     * Resolve an existing positive numeric ID when preserving IDs, or 0 for new items.
     *
     * @param array $item Criterion or level payload.
     * @param bool $preserveexistingids Whether to keep existing numeric IDs.
     * @return int Existing positive ID or 0.
     */
    private static function resolve_existing_item_id(array $item, bool $preserveexistingids): int {
        if (!$preserveexistingids || empty($item['id']) || !is_numeric($item['id'])) {
            return 0;
        }
        $id = (int)$item['id'];
        return $id > 0 ? $id : 0;
    }

    /**
     * Build a single formatted criterion entry with its levels.
     *
     * @param array $crit Raw criterion payload.
     * @param int $critindex Current criterion index counter.
     * @param bool $preserveexistingids Whether to keep existing numeric IDs.
     * @return array Formatted criterion data.
     */
    private static function build_criterion_entry(array $crit, int $critindex, bool $preserveexistingids): array {
        return [
            'sortorder'         => isset($crit['sortorder']) ? (int)$crit['sortorder'] : ($critindex - 1),
            'description'       => isset($crit['description']) ? (string)$crit['description'] : '',
            'descriptionformat' => FORMAT_HTML,
            'levels'            => self::format_criterion_levels($crit, $critindex, $preserveexistingids),
        ];
    }

    /**
     * Format the levels array for a single rubric criterion.
     *
     * @param array $crit Raw criterion payload.
     * @param int $critindex Current criterion index counter.
     * @param bool $preserveexistingids Whether to keep existing numeric IDs.
     * @return array Formatted levels indexed by level key.
     */
    private static function format_criterion_levels(array $crit, int $critindex, bool $preserveexistingids): array {
        $rawlevels = !empty($crit['levels']) ? $crit['levels'] : [
            ['score' => 0, 'definition' => 'No cumple'],
            ['score' => 10, 'definition' => 'Cumple'],
        ];

        $levelsdata = [];
        $lvlindex = 1;
        foreach ($rawlevels as $lvl) {
            $existingid = self::resolve_existing_item_id($lvl, $preserveexistingids);
            if ($existingid > 0) {
                $lvlkey = $existingid;
            } else {
                $lvlkey = 'NEWID' . ($critindex * 100 + $lvlindex++);
            }
            $levelsdata[$lvlkey] = [
                'score'            => isset($lvl['score']) ? (float)$lvl['score'] : 0.0,
                'definition'       => isset($lvl['definition']) ? (string)$lvl['definition'] : '',
                'definitionformat' => FORMAT_HTML,
            ];
        }
        return $levelsdata;
    }
}
