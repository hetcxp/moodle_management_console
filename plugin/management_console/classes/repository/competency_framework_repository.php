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
 * Competency framework repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specialized in competency frameworks, scales, and global KPIs.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_framework_repository {
    /**
     * Devuelve las escalas del sitio identificando la estándar por defecto.
     *
     * @return array
     */
    public static function get_scales(): array {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $records = $DB->get_records('scale', ['courseid' => 0], 'id ASC', 'id, name, scale, description');
        $scales = [];
        $first = true;
        foreach ($records as $r) {
            $scales[] = self::format_scale_record($r, $first);
            $first = false;
        }
        return $scales;
    }

    /**
     * Formatea un registro de escala del sitio con métricas de bloqueo y uso.
     *
     * @param \stdClass $r
     * @param bool $isdefault
     * @return array
     */
    private static function format_scale_record(\stdClass $r, bool $isdefault): array {
        $scaleid = (int)$r->id;

        return [
            'id'               => $scaleid,
            'name'             => (string)$r->name,
            'isdefault'        => $isdefault ? 1 : 0,
            'items'            => array_map('trim', explode(',', $r->scale)),
            'locked'           => self::is_scale_locked($scaleid) ? 1 : 0,
            'frameworks_count' => self::count_frameworks_by_scale($scaleid),
        ];
    }

    /**
     * KPIs globales de competencias.
     *
     * @return array
     */
    public static function get_kpis(): array {
        $cached = \tool_management_console\cache_manager::get_kpi('competency_kpis');
        if ($cached !== null) {
            return $cached;
        }

        global $DB;
        $totalframeworks = (int)$DB->count_records('competency_framework');
        $visibleframeworks = (int)$DB->count_records('competency_framework', ['visible' => 1]);
        $hiddenframeworks = (int)$DB->count_records('competency_framework', ['visible' => 0]);
        $totalcompetencies = (int)$DB->count_records('competency');
        $pendingreviews = 0;
        try {
            $pendingreviews = (int)$DB->count_records_select('competency_usercomp', 'status IN (1, 2)');
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
            $pendingreviews = 0;
        }

        $result = [
            'total_frameworks'   => $totalframeworks,
            'visible_frameworks' => $visibleframeworks,
            'hidden_frameworks'  => $hiddenframeworks,
            'total_competencies' => $totalcompetencies,
            'pending_reviews'    => $pendingreviews,
        ];

        \tool_management_console\cache_manager::set_kpi('competency_kpis', $result);
        return $result;
    }

    /**
     * Listado paginado de marcos de competencias.
     *
     * @param int $page
     * @param int $perpage
     * @param string $sort
     * @param string $dir
     * @param string $search
     * @param array $filters
     * @return array
     */
    public static function get_paginated_frameworks(
        int $page = 0,
        int $perpage = 50,
        string $sort = 'shortname',
        string $dir = 'ASC',
        string $search = '',
        array $filters = []
    ): array {
        global $DB;

        [$where, $sqlparams] = self::build_frameworks_where_clause($search, $filters);
        $sortfield = self::resolve_framework_sort_field($sort);
        $d = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';

        $sqlselect = "
            SELECT f.id, f.shortname, f.idnumber, f.description, f.visible, f.scaleid, f.timecreated, f.timemodified,
                   COALESCE(s.name, '') AS scalename,
                   (SELECT COUNT(c.id) FROM {competency} c WHERE c.competencyframeworkid = f.id) AS competenciescount
              FROM {competency_framework} f
         LEFT JOIN {scale} s ON s.id = f.scaleid
             WHERE $where
          ORDER BY $sortfield $d
        ";

        $sqlcount = "SELECT COUNT(f.id) FROM {competency_framework} f WHERE $where";
        $totalcount = (int)$DB->count_records_sql($sqlcount, $sqlparams);

        $limitfrom = $page * $perpage;
        $records = $DB->get_records_sql($sqlselect, $sqlparams, $limitfrom, $perpage);

        return [
            'totalcount' => $totalcount,
            'page'       => (int)$page,
            'perpage'    => (int)$perpage,
            'frameworks' => array_map([self::class, 'map_framework_list_record'], array_values($records)),
        ];
    }

    /**
     * Construye la cláusula WHERE y parámetros para el listado de marcos.
     *
     * @param string $search
     * @param array $filters
     * @return array
     */
    private static function build_frameworks_where_clause(string $search, array $filters): array {
        global $DB;

        $where = '1=1';
        $sqlparams = [];

        if (!empty($search)) {
            $like = '%' . $search . '%';
            $where .= " AND (" . $DB->sql_like('f.shortname', ':s1', false, false) .
                      " OR " . $DB->sql_like('f.idnumber', ':s2', false, false) .
                      " OR " . $DB->sql_like('f.description', ':s3', false, false) . ")";
            $sqlparams['s1'] = $like;
            $sqlparams['s2'] = $like;
            $sqlparams['s3'] = $like;
        }

        if (isset($filters['visible']) && $filters['visible'] !== '' && $filters['visible'] !== '-1') {
            $where .= " AND f.visible = :visible";
            $sqlparams['visible'] = (int)$filters['visible'];
        }

        return [$where, $sqlparams];
    }

    /**
     * Resuelve el campo de ordenamiento permitido para marcos de competencias.
     *
     * @param string $sort
     * @return string
     */
    private static function resolve_framework_sort_field(string $sort): string {
        $sortmap = [
            'idnumber'          => 'f.idnumber',
            'competenciescount' => 'competenciescount',
            'visible'           => 'f.visible',
            'timecreated'       => 'f.timecreated',
            'shortname'         => 'f.shortname',
            'name'              => 'f.shortname',
        ];

        return $sortmap[strtolower($sort)] ?? 'f.shortname';
    }

    /**
     * Mapea un registro de marco de competencias al formato de listado paginado.
     *
     * @param \stdClass $r
     * @return array
     */
    private static function map_framework_list_record(\stdClass $r): array {
        $scalename = !empty($r->scalename) ? (string)$r->scalename : 'Escala estándar';

        return [
            'id'                => (int)$r->id,
            'shortname'         => (string)$r->shortname,
            'idnumber'          => isset($r->idnumber) ? (string)$r->idnumber : '',
            'description'       => clean_text(isset($r->description) ? (string)$r->description : '', FORMAT_HTML),
            'visible'           => (int)$r->visible,
            'scaleid'           => (int)$r->scaleid,
            'scalename'         => $scalename,
            'competenciescount' => (int)$r->competenciescount,
            'timecreated'       => (int)$r->timecreated,
            'timemodified'      => (int)$r->timemodified,
        ];
    }

    /**
     * Detalle de un marco y sus competencias de nivel 1.
     *
     * @param int $frameworkid
     * @param string $search
     * @return array|null
     */
    public static function get_framework_detail(int $frameworkid, string $search = ''): ?array {
        $framework = self::fetch_framework_with_scale($frameworkid);
        if (!$framework) {
            return null;
        }

        $comprecords = self::fetch_framework_competencies($frameworkid, $search);
        $competencies = array_map([self::class, 'map_competency_detail_record'], array_values($comprecords));

        return self::format_framework_detail($framework, $competencies);
    }

    /**
     * Obtiene el registro base de un marco con el nombre de su escala asociada.
     *
     * @param int $frameworkid
     * @return \stdClass|false
     */
    private static function fetch_framework_with_scale(int $frameworkid): \stdClass|false {
        global $DB;

        $sqlframework = "
            SELECT f.id, f.shortname, f.idnumber, f.description, f.visible, f.scaleid, f.scaleconfiguration, f.taxonomies,
                   f.timecreated, f.timemodified,
                   COALESCE(s.name, '') AS scalename
              FROM {competency_framework} f
         LEFT JOIN {scale} s ON s.id = f.scaleid
             WHERE f.id = :frameworkid
        ";

        return $DB->get_record_sql($sqlframework, ['frameworkid' => $frameworkid]);
    }

    /**
     * Obtiene las competencias de un marco filtradas opcionalmente por búsqueda.
     *
     * @param int $frameworkid
     * @param string $search
     * @return array
     */
    private static function fetch_framework_competencies(int $frameworkid, string $search): array {
        global $DB;

        $wherecomp = "c.competencyframeworkid = :frameworkid";
        $sqlparamscomp = ['frameworkid' => $frameworkid];

        if (!empty($search)) {
            $like = '%' . $search . '%';
            $wherecomp .= " AND (" . $DB->sql_like('c.shortname', ':s1', false, false) .
                           " OR " . $DB->sql_like('c.idnumber', ':s2', false, false) .
                           " OR " . $DB->sql_like('c.description', ':s3', false, false) . ")";
            $sqlparamscomp['s1'] = $like;
            $sqlparamscomp['s2'] = $like;
            $sqlparamscomp['s3'] = $like;
        }

        $sqlcompetencies = "
            SELECT c.id, c.shortname, c.idnumber, c.description, c.parentid, c.path, c.sortorder,
                   c.ruletype, c.ruleoutcome, c.timecreated, c.timemodified,
                   COALESCE(p.shortname, '') AS parentname,
                   COALESCE((SELECT COUNT(DISTINCT cc.courseid)
                               FROM {competency_coursecomp} cc
                              WHERE cc.competencyid = c.id), 0) AS coursescount,
                   COALESCE((SELECT COUNT(sub.id)
                               FROM {competency} sub
                              WHERE sub.parentid = c.id), 0) AS childrencount,
                   COALESCE((SELECT COUNT(uc.id)
                               FROM {competency_usercomp} uc
                              WHERE uc.competencyid = c.id AND uc.status IN (1, 2)), 0) AS pendingreviewscount
              FROM {competency} c
         LEFT JOIN {competency} p ON p.id = c.parentid
             WHERE $wherecomp
          ORDER BY c.path ASC, c.sortorder ASC, c.shortname ASC
        ";

        return $DB->get_records_sql($sqlcompetencies, $sqlparamscomp);
    }

    /**
     * Calcula el nivel jerárquico de una competencia a partir de su path y parentid.
     *
     * @param string $path
     * @param int $parentid
     * @return int
     */
    private static function compute_competency_level(string $path, int $parentid): int {
        $cleanpath = trim($path, '/');
        $parts = array_filter(explode('/', $cleanpath), static function (string $p): bool {
            return $p !== '' && $p !== '0';
        });
        $level = max(1, count($parts));
        if ($level === 1 && $parentid > 0) {
            return 2;
        }

        return $level;
    }

    /**
     * Transforma un registro de competencia en el DTO esperado por la vista detalle.
     *
     * @param \stdClass $c
     * @return array
     */
    private static function map_competency_detail_record(\stdClass $c): array {
        $parentid = (int)$c->parentid;
        $level = self::compute_competency_level((string)$c->path, $parentid);

        return [
            'id'                  => (int)$c->id,
            'shortname'           => (string)$c->shortname,
            'idnumber'            => (string)$c->idnumber,
            'description'         => clean_text((string)$c->description, FORMAT_HTML),
            'parentid'            => $parentid,
            'parentname'          => (string)$c->parentname,
            'level'               => $level,
            'path'                => (string)$c->path,
            'sortorder'           => (int)$c->sortorder,
            'coursescount'        => (int)$c->coursescount,
            'childrencount'       => (int)$c->childrencount,
            'ruletype'            => (string)$c->ruletype,
            'ruleoutcome'         => isset($c->ruleoutcome) ? (int)$c->ruleoutcome : 1,
            'pendingreviewscount' => (int)$c->pendingreviewscount,
            'timecreated'         => (int)$c->timecreated,
            'timemodified'        => (int)$c->timemodified,
        ];
    }

    /**
     * Construye la respuesta completa del detalle de marco de competencias.
     *
     * @param \stdClass $framework
     * @param array $competencies
     * @return array
     */
    private static function format_framework_detail(\stdClass $framework, array $competencies): array {
        return [
            'id'                  => (int)$framework->id,
            'shortname'           => (string)$framework->shortname,
            'idnumber'            => (string)$framework->idnumber,
            'description'         => (string)$framework->description,
            'visible'             => (int)$framework->visible,
            'scaleid'             => (int)$framework->scaleid,
            'scalename'           => !empty($framework->scalename) ? (string)$framework->scalename : 'Escala estándar',
            'scaleconfiguration'  => (string)$framework->scaleconfiguration,
            'taxonomies'          => (string)$framework->taxonomies,
            'timecreated'         => (int)$framework->timecreated,
            'timemodified'        => (int)$framework->timemodified,
            'competenciescount'   => count($competencies),
            'pendingreviewscount' => competency_review_repository::count_pending_reviews_by_framework((int)$framework->id),
            'competencies'        => $competencies,
        ];
    }

    /**
     * Ejecuta acciones CRUD sobre escalas de calificación.
     *
     * @param string $action create, update, delete
     * @param int $scaleid
     * @param string $name
     * @param string $items
     * @param int $userid
     * @return array
     * @throws \moodle_exception
     */
    public static function scale_action(
        string $action,
        int $scaleid = 0,
        string $name = '',
        string $items = '',
        int $userid = 0
    ): array {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');

        switch ($action) {
            case 'create':
                return self::create_scale($name, $items, $userid);
            case 'update':
                return self::update_scale($scaleid, $name, $items);
            case 'delete':
                return self::delete_scale($scaleid);
            default:
                throw new \moodle_exception('error', '', '', 'Unsupported scale action: ' . $action);
        }
    }

    /**
     * Crea una nueva escala estándar de sitio.
     *
     * @param string $name
     * @param string $items
     * @param int $userid
     * @return array
     * @throws \moodle_exception
     */
    private static function create_scale(string $name, string $items, int $userid): array {
        global $DB;

        if (empty($name)) {
            throw new \moodle_exception('error', '', '', 'Scale name cannot be empty');
        }

        $record = new \stdClass();
        $record->name = $name;
        $record->scale = self::parse_scale_items($items, 'Scale must contain at least 2 items separated by commas');
        $record->courseid = 0;
        $record->userid = $userid;
        $record->description = '';
        $record->descriptionformat = FORMAT_HTML;
        $record->timemodified = time();

        $newid = (int)$DB->insert_record('scale', $record);

        return [
            'success'          => 1,
            'scaleid'          => $newid,
            'locked'           => 0,
            'frameworks_count' => 0,
        ];
    }

    /**
     * Actualiza una escala estándar existente respetando bloqueo por uso en calificaciones.
     *
     * @param int $scaleid
     * @param string $name
     * @param string $items
     * @return array
     * @throws \moodle_exception
     */
    private static function update_scale(int $scaleid, string $name, string $items): array {
        global $DB;

        if ($scaleid <= 0) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'Invalid scale ID');
        }

        $scale = $DB->get_record('scale', ['id' => $scaleid, 'courseid' => 0], '*', MUST_EXIST);
        $locked = self::is_scale_locked($scaleid);

        if (!empty($name)) {
            $scale->name = $name;
        }
        if (!$locked && !empty($items)) {
            $scale->scale = self::parse_scale_items($items, 'Scale must contain at least 2 items');
        }

        $scale->timemodified = time();
        $DB->update_record('scale', $scale);

        return [
            'success'          => 1,
            'scaleid'          => $scaleid,
            'locked'           => $locked ? 1 : 0,
            'frameworks_count' => self::count_frameworks_by_scale($scaleid),
        ];
    }

    /**
     * Elimina una escala estándar si no tiene marcos ni registros de calificación asociados.
     *
     * @param int $scaleid
     * @return array
     * @throws \moodle_exception
     */
    private static function delete_scale(int $scaleid): array {
        global $DB;

        if ($scaleid <= 0) {
            throw new \moodle_exception('invalidrecord', 'error', '', 'Invalid scale ID');
        }

        $frameworkscount = self::count_frameworks_by_scale($scaleid);
        if ($frameworkscount > 0) {
            $errmsg = 'Scale cannot be deleted because it is used by ' . $frameworkscount . ' competency framework(s)';
            throw new \moodle_exception('error', '', '', $errmsg);
        }
        if (self::is_scale_locked($scaleid)) {
            throw new \moodle_exception('error', '', '', 'Scale cannot be deleted because it has grading records');
        }

        $DB->delete_records('scale', ['id' => $scaleid, 'courseid' => 0]);

        return [
            'success'          => 1,
            'scaleid'          => $scaleid,
            'locked'           => 0,
            'frameworks_count' => 0,
        ];
    }

    /**
     * Normaliza y valida los niveles de una escala separados por comas.
     *
     * @param string $items
     * @param string $errormessage
     * @return string
     * @throws \moodle_exception
     */
    private static function parse_scale_items(string $items, string $errormessage): string {
        $itemarray = array_values(array_filter(array_map('trim', explode(',', $items)), static function (string $v): bool {
            return $v !== '';
        }));
        if (count($itemarray) < 2) {
            throw new \moodle_exception('error', '', '', $errormessage);
        }

        return implode(',', $itemarray);
    }

    /**
     * Determina si una escala está bloqueada por tener registros de calificación.
     *
     * @param int $scaleid
     * @return bool
     */
    private static function is_scale_locked(int $scaleid): bool {
        global $DB;

        if ($DB->record_exists('grade_items', ['scaleid' => $scaleid])) {
            return true;
        }
        if (function_exists('scale_has_records') && scale_has_records($scaleid)) {
            return true;
        }

        return self::is_grade_scale_used($scaleid);
    }

    /**
     * Verifica vía API grade_scale si la escala posee calificaciones asociadas.
     *
     * @param int $scaleid
     * @return bool
     */
    private static function is_grade_scale_used(int $scaleid): bool {
        if (!class_exists('\grade_scale')) {
            return false;
        }
        $gs = \grade_scale::fetch(['id' => $scaleid]);

        return $gs && method_exists($gs, 'is_used') && $gs->is_used();
    }

    /**
     * Ejecuta acciones de creación, edición, visibilidad y eliminación de marcos de competencias.
     *
     * @param string $action create, edit, toggle_visibility, hide, show, delete
     * @param int $frameworkid
     * @param string $shortname
     * @param string $idnumber
     * @param string $description
     * @param int $scaleid
     * @param int $visible
     * @param int $contextid
     * @param int $userid
     * @return array
     */
    public static function framework_action(
        string $action,
        int $frameworkid = 0,
        string $shortname = '',
        string $idnumber = '',
        string $description = '',
        int $scaleid = 0,
        int $visible = 1,
        int $contextid = 0,
        int $userid = 0
    ): array {
        $now = time();

        switch ($action) {
            case 'create':
                return self::create_framework(
                    $shortname,
                    $idnumber,
                    $description,
                    $scaleid,
                    $visible,
                    $contextid,
                    $userid,
                    $now
                );

            case 'edit':
                return self::edit_framework(
                    $frameworkid,
                    $shortname,
                    $idnumber,
                    $description,
                    $scaleid,
                    $visible,
                    $userid,
                    $now
                );

            case 'toggle_visibility':
            case 'hide':
            case 'show':
                return self::set_framework_visibility($frameworkid, $action, $userid, $now);

            case 'delete':
                return self::delete_framework($frameworkid);

            default:
                return ['success' => false, 'message' => 'Acción no reconocida: ' . $action, 'affectedcount' => 0];
        }
    }

    /**
     * Cuenta los marcos de competencias que referencian una escala dada.
     *
     * @param int $scaleid
     * @return int
     */
    private static function count_frameworks_by_scale(int $scaleid): int {
        global $DB;

        return (int)$DB->count_records('competency_framework', ['scaleid' => $scaleid]);
    }

    /**
     * Obtiene un registro de marco de competencias existente o lanza excepción.
     *
     * @param int $frameworkid
     * @return \stdClass
     */
    private static function get_framework_record_or_fail(int $frameworkid): \stdClass {
        global $DB;

        return $DB->get_record('competency_framework', ['id' => $frameworkid], '*', MUST_EXIST);
    }

    /**
     * Inserta un nuevo marco de competencias e invalida la caché de KPIs.
     *
     * @param \stdClass $record
     * @return int
     */
    private static function insert_framework_record(\stdClass $record): int {
        global $DB;

        $newid = (int)$DB->insert_record('competency_framework', $record);
        \tool_management_console\cache_manager::invalidate_kpis('competency_kpis');

        return $newid;
    }

    /**
     * Persiste cambios de un marco de competencias e invalida la caché de KPIs.
     *
     * @param \stdClass $existing
     * @return void
     */
    private static function save_framework_record(\stdClass $existing): void {
        global $DB;

        $DB->update_record('competency_framework', $existing);
        \tool_management_console\cache_manager::invalidate_kpis('competency_kpis');
    }

    /**
     * Elimina un marco de competencias y sus dependencias e invalida la caché de KPIs.
     *
     * @param int $frameworkid
     * @return void
     */
    private static function delete_framework_record(int $frameworkid): void {
        global $DB;

        competency_crud_repository::delete_by_framework($frameworkid);
        $DB->delete_records('competency_framework', ['id' => $frameworkid]);
        \tool_management_console\cache_manager::invalidate_kpis('competency_kpis');
    }

    /**
     * Resuelve el ID de escala por defecto cuando no se especifica uno explícito.
     *
     * @param int $scaleid
     * @return int
     */
    private static function resolve_default_scale_id(int $scaleid): int {
        global $DB;

        if (!empty($scaleid)) {
            return $scaleid;
        }
        $firstscale = $DB->get_record('scale', ['courseid' => 0], 'id ASC', 'id, scale');

        return $firstscale ? (int)$firstscale->id : 1;
    }

    /**
     * Construye la matriz de configuración JSON para los ítems de una escala.
     *
     * @param int $scaleid
     * @return array|null
     */
    private static function build_scale_configuration(int $scaleid): ?array {
        global $DB;

        $scalerec = $DB->get_record('scale', ['id' => $scaleid]);
        if (!$scalerec || empty($scalerec->scale)) {
            return null;
        }

        $items = array_map('trim', explode(',', $scalerec->scale));
        $itemcount = count($items);
        $scaleconfig = [];
        foreach ($items as $idx => $item) {
            $valid = $idx + 1;
            $flag = ($valid === $itemcount) ? 1 : 0;
            $scaleconfig[] = [
                'scaleid'      => $scaleid,
                'id'           => $valid,
                'scaledefault' => $flag,
                'proficient'   => $flag,
            ];
        }

        return $scaleconfig;
    }

    /**
     * Crea un nuevo marco de competencias.
     *
     * @param string $shortname
     * @param string $idnumber
     * @param string $description
     * @param int $scaleid
     * @param int $visible
     * @param int $contextid
     * @param int $userid
     * @param int $now
     * @return array
     */
    private static function create_framework(
        string $shortname,
        string $idnumber,
        string $description,
        int $scaleid,
        int $visible,
        int $contextid,
        int $userid,
        int $now
    ): array {
        if (empty(trim($shortname))) {
            return ['success' => false, 'message' => 'El nombre del marco es obligatorio.', 'affectedcount' => 0];
        }

        $targetscaleid = self::resolve_default_scale_id($scaleid);
        $scaleconfig = self::build_scale_configuration($targetscaleid);

        $record = new \stdClass();
        $record->shortname          = trim($shortname);
        $record->idnumber           = trim($idnumber);
        $record->description        = clean_text($description, FORMAT_HTML);
        $record->descriptionformat  = FORMAT_HTML;
        $record->visible            = $visible ? 1 : 0;
        $record->scaleid            = $targetscaleid;
        $record->scaleconfiguration = json_encode($scaleconfig !== null ? $scaleconfig : []);
        $record->contextid          = $contextid;
        $record->taxonomies         = json_encode(['1' => 'competency']);
        $record->timecreated        = $now;
        $record->timemodified       = $now;
        $record->usermodified       = $userid;

        $newid = self::insert_framework_record($record);

        return [
            'success'       => true,
            'message'       => 'Marco de competencias creado exitosamente.',
            'affectedcount' => $newid,
        ];
    }

    /**
     * Actualiza un marco de competencias existente.
     *
     * @param int $frameworkid
     * @param string $shortname
     * @param string $idnumber
     * @param string $description
     * @param int $scaleid
     * @param int $visible
     * @param int $userid
     * @param int $now
     * @return array
     */
    private static function edit_framework(
        int $frameworkid,
        string $shortname,
        string $idnumber,
        string $description,
        int $scaleid,
        int $visible,
        int $userid,
        int $now
    ): array {
        if (empty($frameworkid)) {
            return ['success' => false, 'message' => 'Se requiere el ID del marco a editar.', 'affectedcount' => 0];
        }
        if (empty(trim($shortname))) {
            return ['success' => false, 'message' => 'El nombre del marco es obligatorio.', 'affectedcount' => 0];
        }

        $existing = self::get_framework_record_or_fail($frameworkid);
        $existing->shortname = trim($shortname);
        $existing->idnumber = trim($idnumber);
        $existing->description = clean_text($description, FORMAT_HTML);
        $existing->visible = $visible ? 1 : 0;
        $existing->timemodified = $now;
        $existing->usermodified = $userid;

        self::apply_scale_change_if_needed($existing, $scaleid);
        self::save_framework_record($existing);

        return [
            'success'       => true,
            'message'       => 'Marco de competencias actualizado exitosamente.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Aplica actualización de escala y su configuración si cambió en edición.
     *
     * @param \stdClass $existing
     * @param int $scaleid
     * @return void
     */
    private static function apply_scale_change_if_needed(\stdClass $existing, int $scaleid): void {
        if (empty($scaleid) || $scaleid == $existing->scaleid) {
            return;
        }
        $existing->scaleid = $scaleid;
        $scaleconfig = self::build_scale_configuration($existing->scaleid);
        if ($scaleconfig !== null) {
            $existing->scaleconfiguration = json_encode($scaleconfig);
        }
    }

    /**
     * Actualiza el estado de visibilidad de un marco de competencias.
     *
     * @param int $frameworkid
     * @param string $mode
     * @param int $userid
     * @param int $now
     * @return array
     */
    private static function set_framework_visibility(
        int $frameworkid,
        string $mode,
        int $userid,
        int $now
    ): array {
        if (empty($frameworkid)) {
            return ['success' => false, 'message' => 'Se requiere el ID del marco.', 'affectedcount' => 0];
        }

        $existing = self::get_framework_record_or_fail($frameworkid);
        $newvisible = self::resolve_target_visibility($mode, (int)$existing->visible);
        $existing->visible = $newvisible;
        $existing->timemodified = $now;
        $existing->usermodified = $userid;
        self::save_framework_record($existing);

        return self::build_visibility_response($mode, $newvisible);
    }

    /**
     * Resuelve el nuevo valor booleano de visibilidad según el modo de acción.
     *
     * @param string $mode
     * @param int $currentvisible
     * @return int
     */
    private static function resolve_target_visibility(string $mode, int $currentvisible): int {
        if ($mode === 'hide') {
            return 0;
        }
        if ($mode === 'show') {
            return 1;
        }

        return $currentvisible ? 0 : 1;
    }

    /**
     * Construye el mensaje y payload de retorno para acciones de visibilidad.
     *
     * @param string $mode
     * @param int $newvisible
     * @return array
     */
    private static function build_visibility_response(string $mode, int $newvisible): array {
        if ($mode === 'hide') {
            return [
                'success'       => true,
                'message'       => 'Marco de competencias ocultado.',
                'affectedcount' => 0,
            ];
        }
        if ($mode === 'show') {
            return [
                'success'       => true,
                'message'       => 'Marco de competencias hecho visible.',
                'affectedcount' => 1,
            ];
        }
        $label = $newvisible ? 'visible' : 'oculto';

        return [
            'success'       => true,
            'message'       => 'Visibilidad del marco actualizada a ' . $label,
            'affectedcount' => $newvisible,
        ];
    }

    /**
     * Elimina un marco de competencias y sus competencias asociadas.
     *
     * @param int $frameworkid
     * @return array
     */
    private static function delete_framework(int $frameworkid): array {
        if (empty($frameworkid)) {
            return ['success' => false, 'message' => 'Se requiere el ID del marco a eliminar.', 'affectedcount' => 0];
        }

        self::delete_framework_record($frameworkid);

        return [
            'success'       => true,
            'message'       => 'Marco y competencias eliminados exitosamente.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Obtiene todas las competencias de forma plana con datos de su marco.
     *
     * @return array
     */
    public static function get_all_competencies_flat(): array {
        global $DB;

        $sql = "SELECT c.id, c.shortname, c.idnumber, c.description, c.descriptionformat,
                       c.competencyframeworkid AS frameworkid,
                       f.shortname AS frameworkname,
                       f.idnumber AS frameworkidnumber
                  FROM {competency} c
                  JOIN {competency_framework} f ON f.id = c.competencyframeworkid
              ORDER BY f.shortname ASC, c.shortname ASC";

        $records = $DB->get_records_sql($sql);

        return array_map([self::class, 'map_flat_competency_record'], array_values($records));
    }

    /**
     * Mapea un registro de competencia plana con datos de su marco.
     *
     * @param \stdClass $r
     * @return array
     */
    private static function map_flat_competency_record(\stdClass $r): array {
        return [
            'id'                => (int)$r->id,
            'shortname'         => (string)$r->shortname,
            'idnumber'          => isset($r->idnumber) ? (string)$r->idnumber : '',
            'description'       => isset($r->description) ? (string)$r->description : '',
            'descriptionformat' => isset($r->descriptionformat) ? (int)$r->descriptionformat : 1,
            'frameworkid'       => (int)$r->frameworkid,
            'frameworkname'     => (string)$r->frameworkname,
            'frameworkidnumber' => isset($r->frameworkidnumber) ? (string)$r->frameworkidnumber : '',
        ];
    }
}
