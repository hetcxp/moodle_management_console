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
 * Competency activity link repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specializing in linking competencies with course module activities.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_activity_link_repository {
    /**
     * Resuelve en lote los nombres de actividades por módulo e instancia para evitar N+1 queries.
     *
     * @param array $records Objetos que contienen propiedades modname e instance.
     * @return array Mapa asociativo [modname => [instance_id => name]]
     */
    public static function resolve_module_activity_names(array $records): array {
        $instancesbymod = self::group_module_instances($records);
        $names = [];
        foreach ($instancesbymod as $modname => $uniqueinstances) {
            $modnames = self::fetch_module_instance_names($modname, $uniqueinstances);
            if (!empty($modnames)) {
                $names[$modname] = $modnames;
            }
        }
        return $names;
    }

    /**
     * Agrupa y deduplica los IDs de instancia por nombre de módulo.
     *
     * @param array $records Registros con propiedades modname e instance.
     * @return array Mapa [modname => int[]] de IDs de instancia únicos.
     */
    private static function group_module_instances(array $records): array {
        $instancesbymod = [];
        foreach ($records as $record) {
            if (empty($record->modname) || empty($record->instance)) {
                continue;
            }
            $instancesbymod[$record->modname][] = (int)$record->instance;
        }
        foreach ($instancesbymod as $modname => $instances) {
            $instancesbymod[$modname] = array_values(array_unique($instances));
        }
        return $instancesbymod;
    }

    /**
     * Obtiene los nombres de instancias para un módulo concreto mediante consulta por lote.
     *
     * @param string $modname Nombre del módulo de actividad.
     * @param array $uniqueinstances IDs únicos de instancia.
     * @return array Mapa [instance_id => name].
     */
    private static function fetch_module_instance_names(string $modname, array $uniqueinstances): array {
        global $DB;
        if (empty($uniqueinstances)) {
            return [];
        }
        $modnames = [];
        try {
            [$insql, $inparams] = $DB->get_in_or_equal($uniqueinstances, SQL_PARAMS_NAMED, 'inst');
            $items = $DB->get_records_select_menu($modname, "id $insql", $inparams, '', 'id, name');
            if (empty($items)) {
                return [];
            }
            foreach ($items as $instid => $name) {
                $modnames[$instid] = (string)$name;
            }
        } catch (\Exception $e) {
            debugging("AdminerApi batch module name error for $modname: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $modnames;
    }

    /**
     * Obtiene las actividades disponibles en un curso para vincular a una competencia.
     *
     * @param int $courseid Course ID.
     * @param int $competencyid Competency ID.
     * @return array List of available course activities.
     */
    public static function get_course_available_activities(int $courseid, int $competencyid = 0): array {
        global $DB;

        $sql = "
            SELECT cm.id AS cmid, cm.course, m.name AS modname, cm.instance, cm.visible, cm.section
              FROM {course_modules} cm
              JOIN {modules} m ON m.id = cm.module
             WHERE cm.course = :courseid
          ORDER BY cm.section ASC, cm.id ASC
        ";
        $records = $DB->get_records_sql($sql, ['courseid' => $courseid]);
        $linkedcmids = self::get_linked_module_competencies($competencyid);
        $activitynames = self::resolve_module_activity_names($records);

        $activities = [];
        foreach ($records as $r) {
            $activities[] = self::format_available_activity($r, $activitynames, $linkedcmids);
        }

        return $activities;
    }

    /**
     * Obtiene el mapa de módulos ya vinculados a una competencia.
     *
     * @param int $competencyid Competency ID.
     * @return array Mapa indexado por cmid con id y ruleoutcome.
     */
    private static function get_linked_module_competencies(int $competencyid): array {
        global $DB;
        if ($competencyid <= 0) {
            return [];
        }
        $linkedcmids = [];
        $linked = $DB->get_records('competency_modulecomp', ['competencyid' => $competencyid], '', 'cmid, ruleoutcome, id');
        foreach ($linked as $l) {
            $linkedcmids[$l->cmid] = [
                'id'          => (int)$l->id,
                'ruleoutcome' => (int)$l->ruleoutcome,
            ];
        }
        return $linkedcmids;
    }

    /**
     * Formatea el registro de un módulo de curso para la respuesta de actividades disponibles.
     *
     * @param \stdClass $record Registro de course_modules y modules.
     * @param array $activitynames Mapa de nombres resueltos por módulo e instancia.
     * @param array $linkedcmids Mapa de vínculos existentes indexado por cmid.
     * @return array Estructura formateada de actividad.
     */
    private static function format_available_activity(
        \stdClass $record,
        array $activitynames,
        array $linkedcmids
    ): array {
        $name = ucfirst($record->modname) . ' #' . $record->instance;
        if (!empty($activitynames[$record->modname][$record->instance])) {
            $name = $activitynames[$record->modname][$record->instance];
        }

        $islinked = 0;
        $linkid = 0;
        $ruleoutcome = 0;
        if (isset($linkedcmids[$record->cmid])) {
            $islinked = 1;
            $linkid = $linkedcmids[$record->cmid]['id'];
            $ruleoutcome = $linkedcmids[$record->cmid]['ruleoutcome'];
        }

        return [
            'cmid'        => (int)$record->cmid,
            'courseid'    => (int)$record->course,
            'modname'     => (string)$record->modname,
            'name'        => $name,
            'visible'     => (int)$record->visible,
            'section'     => (int)$record->section,
            'islinked'    => $islinked,
            'linkid'      => $linkid,
            'ruleoutcome' => $ruleoutcome,
        ];
    }

    /**
     * Acciones de vinculación entre competencias y módulos de actividad (add, remove, update_rule).
     *
     * @param string $action Action name (add, remove, update_rule).
     * @param int $competencyid Competency ID.
     * @param int $cmid Course module ID.
     * @param int $ruleoutcome Rule outcome value.
     * @param int $userid User ID performing action.
     * @return array Result array.
     */
    public static function module_competency_action(
        string $action,
        int $competencyid,
        int $cmid,
        int $ruleoutcome = 1,
        int $userid = 0
    ): array {
        global $DB;
        $competency = $DB->get_record('competency', ['id' => $competencyid], '*', MUST_EXIST);
        $cm = $DB->get_record('course_modules', ['id' => $cmid], '*', MUST_EXIST);
        $now = time();

        switch ($action) {
            case 'add':
                return self::add_module_competency($competency, $cm, $ruleoutcome, $userid, $now);

            case 'remove':
                return self::remove_module_competency($competency, $cm);

            case 'update_rule':
                return self::update_module_competency_rule($competency, $cm, $ruleoutcome);

            default:
                return ['success' => false, 'message' => 'Acción no reconocida: ' . $action, 'affectedcount' => 0];
        }
    }

    /**
     * Vincula una competencia con un módulo de curso si no existe el vínculo previo.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @param int $ruleoutcome Regla de resultado.
     * @param int $userid Usuario que realiza la acción.
     * @param int $now Marca temporal actual.
     * @return array Resultado de la operación.
     */
    private static function add_module_competency(
        \stdClass $competency,
        \stdClass $cm,
        int $ruleoutcome,
        int $userid,
        int $now
    ): array {
        global $DB;
        if (!$DB->record_exists('competency_modulecomp', ['competencyid' => $competency->id, 'cmid' => $cm->id])) {
            if (!self::create_core_module_competency($competency, $cm, $ruleoutcome)) {
                $maxsort = (int)$DB->count_records('competency_modulecomp', ['cmid' => $cm->id]);
                $record = new \stdClass();
                $record->cmid         = $cm->id;
                $record->competencyid = $competency->id;
                $record->ruleoutcome  = $ruleoutcome;
                $record->sortorder    = $maxsort;
                $record->timecreated  = $now;
                $record->timemodified = $now;
                $record->usermodified = !empty($userid) ? $userid : 2;

                $DB->insert_record('competency_modulecomp', $record);
            }
        }

        return [
            'success'       => true,
            'message'       => 'Actividad vinculada exitosamente a la competencia.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Intenta crear el vínculo módulo-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @param int $ruleoutcome Regla de resultado.
     * @return bool True si se creó vía core_competency.
     */
    private static function create_core_module_competency(
        \stdClass $competency,
        \stdClass $cm,
        int $ruleoutcome
    ): bool {
        if (!class_exists('\core_competency\course_module_competency')) {
            return false;
        }
        try {
            $mc = new \core_competency\course_module_competency(0, (object)[
                'cmid'         => $cm->id,
                'competencyid' => $competency->id,
                'ruleoutcome'  => $ruleoutcome,
            ]);
            $mc->create();
            return true;
        } catch (\Exception $e) {
            debugging('Error creating module competency: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
    }

    /**
     * Desvincula una competencia de un módulo de curso.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @return array Resultado de la operación.
     */
    private static function remove_module_competency(\stdClass $competency, \stdClass $cm): array {
        global $DB;
        if (!self::delete_core_module_competency($competency, $cm)) {
            $DB->delete_records('competency_modulecomp', [
                'competencyid' => $competency->id,
                'cmid'         => $cm->id,
            ]);
        }

        return [
            'success'       => true,
            'message'       => 'Actividad desvinculada de la competencia.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Intenta eliminar el vínculo módulo-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @return bool True si se eliminó vía core_competency.
     */
    private static function delete_core_module_competency(\stdClass $competency, \stdClass $cm): bool {
        if (!class_exists('\core_competency\course_module_competency')) {
            return false;
        }
        try {
            $mc = \core_competency\course_module_competency::get_record([
                'cmid'         => $cm->id,
                'competencyid' => $competency->id,
            ]);
            if ($mc) {
                $mc->delete();
                return true;
            }
        } catch (\Exception $e) {
            debugging('Error deleting module competency: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return false;
    }

    /**
     * Actualiza la regla de resultado del vínculo entre competencia y módulo de curso.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @param int $ruleoutcome Regla de resultado.
     * @return array Resultado de la operación.
     */
    private static function update_module_competency_rule(
        \stdClass $competency,
        \stdClass $cm,
        int $ruleoutcome
    ): array {
        global $DB;
        if (!self::update_core_module_competency_rule($competency, $cm, $ruleoutcome)) {
            $DB->set_field('competency_modulecomp', 'ruleoutcome', $ruleoutcome, [
                'competencyid' => $competency->id,
                'cmid'         => $cm->id,
            ]);
        }

        return [
            'success'       => true,
            'message'       => 'Regla de actividad actualizada exitosamente.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Intenta actualizar la regla módulo-competencia mediante la API core_competency.
     *
     * @param \stdClass $competency Registro de competencia.
     * @param \stdClass $cm Registro de course_modules.
     * @param int $ruleoutcome Regla de resultado.
     * @return bool True si se actualizó vía core_competency.
     */
    private static function update_core_module_competency_rule(
        \stdClass $competency,
        \stdClass $cm,
        int $ruleoutcome
    ): bool {
        if (!class_exists('\core_competency\course_module_competency')) {
            return false;
        }
        try {
            $mc = \core_competency\course_module_competency::get_record([
                'cmid'         => $cm->id,
                'competencyid' => $competency->id,
            ]);
            if ($mc) {
                $mc->set('ruleoutcome', $ruleoutcome);
                $mc->update();
                return true;
            }
        } catch (\Exception $e) {
            debugging('Error updating module competency rule: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return false;
    }
}
