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
 * Competency course link repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specializing in linking competencies with courses.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_course_link_repository {
    /**
     * Resuelve los IDs de cursos asociados directa e indirectamente a una competencia.
     *
     * @param int $competencyid Competency ID.
     * @param int $courseid Course ID.
     * @return array [$allcourseids, $relevantcourseids, $childids]
     */
    public static function resolve_competency_course_ids(int $competencyid, int $courseid = 0): array {
        global $DB;
        $directcourseids = $DB->get_fieldset_select(
            'competency_coursecomp',
            'DISTINCT courseid',
            'competencyid = :cid',
            ['cid' => $competencyid]
        ) ?: [];
        $childids = $DB->get_fieldset_select('competency', 'id', 'parentid = :cid', ['cid' => $competencyid]) ?: [];
        $subcourseids = [];
        if (!empty($childids)) {
            [$chsql, $chparams] = $DB->get_in_or_equal($childids, SQL_PARAMS_NAMED, 'ch');
            $subcourseids = $DB->get_fieldset_select(
                'competency_coursecomp',
                'DISTINCT courseid',
                "competencyid $chsql",
                $chparams
            ) ?: [];
        }
        $allcourseids = array_values(array_unique(array_merge($directcourseids, $subcourseids)));
        $relevantcourseids = ($courseid > 0)
            ? (in_array($courseid, $allcourseids) ? [$courseid] : [$courseid])
            : $allcourseids;

        return [$allcourseids, $relevantcourseids, $childids];
    }

    /**
     * Devuelve los cursos vinculados directamente a una competencia, incluyendo actividades mapeadas.
     *
     * @param int $competencyid Competency ID.
     * @return array List of courses.
     */
    public static function get_competency_courses(int $competencyid): array {
        global $DB;

        $sql = "
            SELECT cc.id, c.id AS courseid, c.fullname, c.shortname, c.idnumber, c.visible, c.category,
                   COALESCE(cat.name, '') AS categoryname,
                   cc.ruleoutcome, cc.sortorder, cc.timecreated
              FROM {competency_coursecomp} cc
              JOIN {course} c ON c.id = cc.courseid
         LEFT JOIN {course_categories} cat ON cat.id = c.category
             WHERE cc.competencyid = :competencyid
          ORDER BY cc.sortorder ASC, c.fullname ASC
        ";

        $records = $DB->get_records_sql($sql, ['competencyid' => $competencyid]);

        // Obtener actividades asociadas a la competencia en mdl_competency_modulecomp.
        $sqlmodules = "
            SELECT mc.id, mc.cmid, mc.ruleoutcome, mc.sortorder, mc.timecreated,
                   cm.course AS courseid, cm.module AS moduleid, m.name AS modname, cm.instance
              FROM {competency_modulecomp} mc
              JOIN {course_modules} cm ON cm.id = mc.cmid
              JOIN {modules} m ON m.id = cm.module
             WHERE mc.competencyid = :competencyid
          ORDER BY mc.sortorder ASC, mc.id ASC
        ";
        $modulerecords = $DB->get_records_sql($sqlmodules, ['competencyid' => $competencyid]);

        $modulesbycourse = self::group_modules_by_course($modulerecords);
        $courses = [];
        foreach ($records as $r) {
            $activities = [];
            if (isset($modulesbycourse[$r->courseid])) {
                $activities = $modulesbycourse[$r->courseid];
            }
            $courses[] = self::format_competency_course($r, $activities);
        }

        return $courses;
    }

    /**
     * Devuelve los cursos y actividades vinculados a cada subcompetencia hija de una competencia principal.
     *
     * @param int $competencyid Competency ID.
     * @return array List of subcompetencies and their courses.
     */
    public static function get_subcompetencies_courses(int $competencyid): array {
        global $DB;

        // 1. Obtener subcompetencias hijas directas.
        $sqlchildren = "
            SELECT c.id, c.shortname, c.idnumber, c.description, c.parentid, c.sortorder
              FROM {competency} c
             WHERE c.parentid = :competencyid
          ORDER BY c.sortorder ASC, c.shortname ASC
        ";
        $children = $DB->get_records_sql($sqlchildren, ['competencyid' => $competencyid]);
        if (empty($children)) {
            return [];
        }

        [$courserecords, $modulerecords] = self::fetch_subcompetencies_links(array_keys($children));
        $modulesbysubcompcourse = self::group_modules_by_subcomp_course($modulerecords);
        $coursesbysubcomp = self::group_courses_by_subcomp($courserecords, $modulesbysubcompcourse);

        $subcompetencycourses = [];
        foreach ($children as $child) {
            $subcompetencycourses[] = [
                'competencyid'       => (int)$child->id,
                'competencyname'     => (string)$child->shortname,
                'competencyidnumber' => isset($child->idnumber) ? (string)$child->idnumber : '',
                'courses'            => isset($coursesbysubcomp[$child->id]) ? $coursesbysubcomp[$child->id] : [],
            ];
        }

        return $subcompetencycourses;
    }

    /**
     * Consulta los vínculos de cursos y módulos asociados a un conjunto de subcompetencias.
     *
     * @param array $childids IDs de subcompetencias hijas.
     * @return array Tupla [$courserecords, $submodulerecords].
     */
    private static function fetch_subcompetencies_links(array $childids): array {
        global $DB;
        $subcompids = array_map('intval', $childids);
        [$insql, $params] = $DB->get_in_or_equal($subcompids, SQL_PARAMS_NAMED, 'sc');

        $sqlcourses = "
            SELECT cc.id AS linkid, cc.competencyid, c.id AS courseid, c.fullname, c.shortname,
                   c.idnumber, c.visible, c.category,
                   COALESCE(cat.name, '') AS categoryname,
                   cc.ruleoutcome, cc.sortorder, cc.timecreated
              FROM {competency_coursecomp} cc
              JOIN {course} c ON c.id = cc.courseid
         LEFT JOIN {course_categories} cat ON cat.id = c.category
             WHERE cc.competencyid $insql
          ORDER BY cc.sortorder ASC, c.fullname ASC
        ";
        $courserecords = $DB->get_records_sql($sqlcourses, $params);

        $sqlmodules = "
            SELECT mc.id, mc.competencyid, mc.cmid, mc.ruleoutcome, mc.sortorder, mc.timecreated,
                   cm.course AS courseid, cm.module AS moduleid, m.name AS modname, cm.instance
              FROM {competency_modulecomp} mc
              JOIN {course_modules} cm ON cm.id = mc.cmid
              JOIN {modules} m ON m.id = cm.module
             WHERE mc.competencyid $insql
          ORDER BY mc.sortorder ASC, mc.id ASC
        ";
        $submodulerecords = $DB->get_records_sql($sqlmodules, $params);

        return [$courserecords, $submodulerecords];
    }

    /**
     * Formatea el registro de un módulo vinculado a una competencia.
     *
     * @param \stdClass $mr Registro de competency_modulecomp y course_modules.
     * @param array $activitynames Mapa de nombres resueltos por módulo e instancia.
     * @return array Estructura formateada de actividad.
     */
    private static function format_competency_activity(\stdClass $mr, array $activitynames): array {
        $activityname = ucfirst($mr->modname) . ' #' . $mr->instance;
        if (!empty($activitynames[$mr->modname][$mr->instance])) {
            $activityname = $activitynames[$mr->modname][$mr->instance];
        }

        return [
            'id'          => (int)$mr->id,
            'cmid'        => (int)$mr->cmid,
            'modname'     => (string)$mr->modname,
            'name'        => $activityname,
            'ruleoutcome' => (int)$mr->ruleoutcome,
            'sortorder'   => (int)$mr->sortorder,
            'timecreated' => (int)$mr->timecreated,
        ];
    }

    /**
     * Formatea el registro de un curso vinculado a una competencia con sus actividades.
     *
     * @param \stdClass $record Registro de competency_coursecomp y course.
     * @param array $activities Lista de actividades formateadas del curso.
     * @return array Estructura formateada de curso.
     */
    private static function format_competency_course(\stdClass $record, array $activities): array {
        return [
            'id'           => (int)$record->courseid,
            'fullname'     => (string)$record->fullname,
            'shortname'    => (string)$record->shortname,
            'idnumber'     => isset($record->idnumber) ? (string)$record->idnumber : '',
            'visible'      => (int)$record->visible,
            'category'     => (int)$record->category,
            'categoryname' => isset($record->categoryname) ? (string)$record->categoryname : '',
            'ruleoutcome'  => (int)$record->ruleoutcome,
            'sortorder'    => (int)$record->sortorder,
            'timecreated'  => (int)$record->timecreated,
            'activities'   => $activities,
        ];
    }

    /**
     * Agrupa y formatea registros de módulos por courseid.
     *
     * @param array $modulerecords Registros de módulos vinculados.
     * @return array Mapa [courseid => array[]].
     */
    private static function group_modules_by_course(array $modulerecords): array {
        $activitynames = competency_activity_link_repository::resolve_module_activity_names($modulerecords);
        $modulesbycourse = [];
        foreach ($modulerecords as $mr) {
            $modulesbycourse[$mr->courseid][] = self::format_competency_activity($mr, $activitynames);
        }
        return $modulesbycourse;
    }

    /**
     * Agrupa y formatea registros de módulos por competencyid y courseid.
     *
     * @param array $modulerecords Registros de módulos vinculados.
     * @return array Mapa [competencyid => [courseid => array[]]].
     */
    private static function group_modules_by_subcomp_course(array $modulerecords): array {
        $activitynames = competency_activity_link_repository::resolve_module_activity_names($modulerecords);
        $modulesbysubcompcourse = [];
        foreach ($modulerecords as $mr) {
            $modulesbysubcompcourse[$mr->competencyid][$mr->courseid][] = self::format_competency_activity(
                $mr,
                $activitynames
            );
        }
        return $modulesbysubcompcourse;
    }

    /**
     * Agrupa y formatea registros de cursos por competencyid.
     *
     * @param array $courserecords Registros de cursos vinculados.
     * @param array $modulesbysubcompcourse Mapa de actividades agrupadas por subcompetencia y curso.
     * @return array Mapa [competencyid => array[]].
     */
    private static function group_courses_by_subcomp(array $courserecords, array $modulesbysubcompcourse): array {
        $coursesbysubcomp = [];
        foreach ($courserecords as $cr) {
            $activities = [];
            if (isset($modulesbysubcompcourse[$cr->competencyid][$cr->courseid])) {
                $activities = $modulesbysubcompcourse[$cr->competencyid][$cr->courseid];
            }
            $coursesbysubcomp[$cr->competencyid][] = self::format_competency_course($cr, $activities);
        }
        return $coursesbysubcomp;
    }

    /**
     * Acciones de vinculación entre competencias y cursos (add, remove, update_rule).
     *
     * @param string $action Action name (add, remove, update_rule).
     * @param int $competencyid Competency ID.
     * @param array $courseids Array of course IDs.
     * @param int $ruleoutcome Rule outcome value.
     * @param int $userid User ID performing action.
     * @return array Result array.
     */
    public static function competency_course_action(
        string $action,
        int $competencyid,
        array $courseids,
        int $ruleoutcome = 1,
        int $userid = 0
    ): array {
        global $DB;
        $competency = $DB->get_record('competency', ['id' => $competencyid], '*', MUST_EXIST);
        $now = time();

        switch ($action) {
            case 'add':
                return self::add_competency_courses($competency, $courseids, $ruleoutcome, $userid, $now);

            case 'remove':
                return self::remove_competency_courses($competency, $courseids);

            case 'update_rule':
                return self::update_competency_courses_rule($competency, $courseids, $ruleoutcome);

            default:
                return ['success' => false, 'message' => 'Acción no reconocida: ' . $action, 'affectedcount' => 0];
        }
    }

    /**
     * Vincula una lista de cursos a una competencia.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param array $courseids Lista de IDs de curso.
     * @param int $ruleoutcome Regla de resultado.
     * @param int $userid Usuario que realiza la acción.
     * @param int $now Marca temporal actual.
     * @return array Resultado de la operación.
     */
    private static function add_competency_courses(
        \stdClass $competency,
        array $courseids,
        int $ruleoutcome,
        int $userid,
        int $now
    ): array {
        $affected = 0;
        foreach ($courseids as $cid) {
            if (self::add_single_competency_course($competency, (int)$cid, $ruleoutcome, $userid, $now)) {
                $affected++;
            }
        }

        return [
            'success'       => true,
            'message'       => "Se vincularon {$affected} curso(s) a la competencia.",
            'affectedcount' => $affected,
        ];
    }

    /**
     * Verifica si un ID de curso es válido y existe para ser vinculado.
     *
     * @param int $cid ID del curso.
     * @return bool True si es elegible.
     */
    private static function is_linkable_course(int $cid): bool {
        global $DB;
        if ($cid <= 0 || (defined('SITEID') && $cid == SITEID)) {
            return false;
        }
        return $DB->record_exists('course', ['id' => $cid]);
    }

    /**
     * Vincula un curso individual a una competencia si no existe vínculo previo.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param int $cid ID del curso.
     * @param int $ruleoutcome Regla de resultado.
     * @param int $userid Usuario que realiza la acción.
     * @param int $now Marca temporal actual.
     * @return bool True si se creó un nuevo vínculo.
     */
    private static function add_single_competency_course(
        \stdClass $competency,
        int $cid,
        int $ruleoutcome,
        int $userid,
        int $now
    ): bool {
        global $DB;
        if (!self::is_linkable_course($cid)) {
            return false;
        }
        if ($DB->record_exists('competency_coursecomp', ['competencyid' => $competency->id, 'courseid' => $cid])) {
            return false;
        }
        if (self::create_core_course_competency($competency, $cid, $ruleoutcome)) {
            return true;
        }

        $maxsort = (int)$DB->count_records('competency_coursecomp', ['courseid' => $cid]);
        $record = new \stdClass();
        $record->courseid     = $cid;
        $record->competencyid = $competency->id;
        $record->ruleoutcome  = $ruleoutcome;
        $record->sortorder    = $maxsort;
        $record->timecreated  = $now;
        $record->timemodified = $now;
        $record->usermodified = !empty($userid) ? $userid : 2;

        $DB->insert_record('competency_coursecomp', $record);
        return true;
    }

    /**
     * Intenta crear el vínculo curso-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param int $cid ID del curso.
     * @param int $ruleoutcome Regla de resultado.
     * @return bool True si se creó vía core_competency.
     */
    private static function create_core_course_competency(\stdClass $competency, int $cid, int $ruleoutcome): bool {
        if (!class_exists('\core_competency\course_competency')) {
            return false;
        }
        try {
            $cc = new \core_competency\course_competency(0, (object)[
                'courseid'     => $cid,
                'competencyid' => $competency->id,
                'ruleoutcome'  => $ruleoutcome,
            ]);
            $cc->create();
            return true;
        } catch (\Exception $e) {
            debugging('Course competency creation error: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
    }

    /**
     * Desvincula una lista de cursos de una competencia y limpia los vínculos en sus actividades.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param array $courseids Lista de IDs de curso.
     * @return array Resultado de la operación.
     */
    private static function remove_competency_courses(\stdClass $competency, array $courseids): array {
        global $DB;
        $affected = 0;
        foreach ($courseids as $cid) {
            $cid = (int)$cid;
            if ($cid <= 0) {
                continue;
            }
            self::cleanup_course_module_competencies((int)$competency->id, $cid);
            if (!self::delete_core_course_competency($competency, $cid)) {
                $DB->delete_records('competency_coursecomp', [
                    'competencyid' => $competency->id,
                    'courseid'     => $cid,
                ]);
            }
            $affected++;
        }

        return [
            'success'       => true,
            'message'       => "Se desvincularon {$affected} curso(s) de la competencia.",
            'affectedcount' => $affected,
        ];
    }

    /**
     * Elimina los vínculos de módulos de actividad de un curso para una competencia.
     *
     * @param int $competencyid ID de la competencia.
     * @param int $cid ID del curso.
     */
    private static function cleanup_course_module_competencies(int $competencyid, int $cid): void {
        global $DB;
        try {
            $cmids = $DB->get_fieldset_select('course_modules', 'id', 'course = :cid', ['cid' => $cid]);
            if (empty($cmids)) {
                return;
            }
            [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
            $inparams['compid'] = $competencyid;
            $DB->delete_records_select(
                'competency_modulecomp',
                "competencyid = :compid AND cmid $insql",
                $inparams
            );
        } catch (\Exception $e) {
            debugging('Error cleaning module competency records: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Intenta eliminar el vínculo curso-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param int $cid ID del curso.
     * @return bool True si se eliminó vía core_competency.
     */
    private static function delete_core_course_competency(\stdClass $competency, int $cid): bool {
        if (!class_exists('\core_competency\course_competency')) {
            return false;
        }
        try {
            $cc = \core_competency\course_competency::get_record([
                'courseid'     => $cid,
                'competencyid' => $competency->id,
            ]);
            if ($cc) {
                $cc->delete();
                return true;
            }
        } catch (\Exception $e) {
            debugging('Error deleting course competency: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return false;
    }

    /**
     * Actualiza la regla de resultado para una lista de cursos vinculados a una competencia.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param array $courseids Lista de IDs de curso.
     * @param int $ruleoutcome Regla de resultado.
     * @return array Resultado de la operación.
     */
    private static function update_competency_courses_rule(
        \stdClass $competency,
        array $courseids,
        int $ruleoutcome
    ): array {
        global $DB;
        $affected = 0;
        foreach ($courseids as $cid) {
            $cid = (int)$cid;
            if ($cid <= 0) {
                continue;
            }
            if (!self::update_core_course_competency_rule($competency, $cid, $ruleoutcome)) {
                $DB->set_field('competency_coursecomp', 'ruleoutcome', $ruleoutcome, [
                    'competencyid' => $competency->id,
                    'courseid'     => $cid,
                ]);
            }
            $affected++;
        }

        return [
            'success'       => true,
            'message'       => 'Regla de finalización del curso actualizada correctamente.',
            'affectedcount' => $affected,
        ];
    }

    /**
     * Intenta actualizar la regla curso-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param int $cid ID del curso.
     * @param int $ruleoutcome Regla de resultado.
     * @return bool True si se actualizó vía core_competency.
     */
    private static function update_core_course_competency_rule(
        \stdClass $competency,
        int $cid,
        int $ruleoutcome
    ): bool {
        if (!class_exists('\core_competency\course_competency')) {
            return false;
        }
        try {
            $cc = \core_competency\course_competency::get_record([
                'courseid'     => $cid,
                'competencyid' => $competency->id,
            ]);
            if ($cc) {
                $cc->set('ruleoutcome', $ruleoutcome);
                $cc->update();
                return true;
            }
        } catch (\Exception $e) {
            debugging('Error updating course competency rule: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return false;
    }
}
