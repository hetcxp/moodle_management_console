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
 * Learning path repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

use stdClass;
use moodle_exception;

/**
 * Learning path repository class.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learning_path_repository {
    /** @var array Cache en memoria para categorías de curso consultadas. */
    private static $categorycache = [];

    /** @var array Cache en memoria para IDs de módulos consultados. */
    private static $modulecache = [];

    /**
     * Invalida y limpia las cachés estáticas en memoria (útil en tests y mutaciones).
     *
     * @return void
     */
    public static function reset_caches(): void {
        self::$categorycache = [];
        self::$modulecache = [];
    }

    /**
     * Obtiene una categoría de curso cacheada en memoria por nombre para evitar consultas duplicadas.
     *
     * @param string $catname Nombre de la categoría.
     * @return \stdClass|null Registro de la categoría o null si no existe.
     */
    public static function get_cached_category(string $catname): ?\stdClass {
        global $DB;
        if (!array_key_exists($catname, self::$categorycache)) {
            $cat = $DB->get_record('course_categories', ['name' => $catname]);
            self::$categorycache[$catname] = $cat ?: null;
        }
        return self::$categorycache[$catname];
    }

    /**
     * Obtiene el ID de un módulo de Moodle cacheado en memoria por nombre para evitar consultas repetidas.
     *
     * @param string $modulename Nombre del módulo (ej. 'subcourse').
     * @return int ID del módulo.
     */
    public static function get_cached_module_id(string $modulename = 'subcourse'): int {
        global $DB;
        if (!array_key_exists($modulename, self::$modulecache)) {
            self::$modulecache[$modulename] = (int)$DB->get_field('modules', 'id', ['name' => $modulename]);
        }
        return self::$modulecache[$modulename];
    }

    /**
     * Construye determinísticamente la cláusula SQL LIKE para búsquedas de cursos por fullname y shortname.
     *
     * @param string $search Término de búsqueda.
     * @param array $sqlparams Array de parámetros SQL por referencia.
     * @param string $prefix Prefijo único de parámetro para evitar colisiones.
     * @param string $alias Prefijo de tabla opcional (ej. 'c.' o '').
     * @return string Cláusula SQL condicional.
     */
    public static function build_course_search_conditions(
        string $search,
        array &$sqlparams,
        string $prefix = 'search',
        string $alias = 'c.'
    ): string {
        global $DB;
        $paramfull = $prefix . '_fn';
        $paramshort = $prefix . '_sn';
        $escapedsearch = $DB->sql_like_escape($search);
        $sqlparams[$paramfull] = '%' . $escapedsearch . '%';
        $sqlparams[$paramshort] = '%' . $escapedsearch . '%';
        return "(" . $DB->sql_like($alias . 'fullname', ':' . $paramfull, false, false) .
               " OR " . $DB->sql_like($alias . 'shortname', ':' . $paramshort, false, false) . ")";
    }

    /**
     * Ejecuta una consulta paginada centralizada en base de datos.
     *
     * @param string $sql Consulta SQL.
     * @param array $sqlparams Parámetros SQL.
     * @param int $limitfrom Offset.
     * @param int $perpage Límite por página.
     * @return array Registros obtenidos.
     */
    public static function fetch_paginated_records(string $sql, array $sqlparams, int $limitfrom, int $perpage): array {
        global $DB;
        return $DB->get_records_sql($sql, $sqlparams, $limitfrom, $perpage) ?: [];
    }

    /**
     * Obtiene el ID de la categoría de rutas de aprendizaje sin mutación colateral opcionalmente.
     *
     * @param bool $createifmissing Si es true, crea la categoría si no existe.
     * @return int ID de la categoría (0 si no existe y no se fuerza creación).
     */
    public static function get_lp_category_id(bool $createifmissing = false): int {
        $catname = get_config('tool_management_console', 'tool_management_console_lp_category_name');
        if (empty($catname)) {
            $catname = 'Rutas de Aprendizaje';
        }

        $cat = self::get_cached_category($catname);
        if ($cat) {
            return (int)$cat->id;
        }

        if ($createifmissing) {
            return self::get_or_create_lp_category();
        }

        return 0;
    }

    /**
     * Count learning path courses.
     *
     * @param string|null $search Optional search query.
     * @return int
     */
    public static function count_learning_paths(?string $search = null): int {
        global $DB;
        $lpcategoryid = self::get_lp_category_id(false);
        if (!$lpcategoryid) {
            return 0;
        }
        $where = "category = :lpcat AND id <> 1";
        $sqlparams = ['lpcat' => $lpcategoryid];
        if (!empty($search)) {
            $where .= " AND " . self::build_course_search_conditions($search, $sqlparams, 'search', '');
        }
        return (int)$DB->count_records_select('course', $where, $sqlparams);
    }

    /**
     * Obtiene o crea la categoría de rutas de aprendizaje.
     * Lee el ajuste configurable 'tool_management_console_lp_category_name'.
     *
     * @return int ID de la categoría.
     */
    public static function get_or_create_lp_category(): int {
        global $DB;
        $catname = get_config('tool_management_console', 'tool_management_console_lp_category_name');
        if (empty($catname)) {
            $catname = 'Rutas de Aprendizaje';
        }

        $cat = self::get_cached_category($catname);
        if ($cat) {
            return (int)$cat->id;
        }

        if (class_exists('\core_course_category')) {
            $newcat = \core_course_category::create([
                'name' => $catname,
                'parent' => 0,
                'visible' => 1,
            ]);
            self::$categorycache[$catname] = (object)['id' => (int)$newcat->id, 'name' => $catname];
            return (int)$newcat->id;
        }

        $catrecord = new stdClass();
        $catrecord->name = $catname;
        $catrecord->parent = 0;
        $catrecord->visible = 1;
        $catrecord->sortorder = 999;
        $catrecord->timemodified = time();
        $catrecord->depth = 1;
        $id = $DB->insert_record('course_categories', $catrecord);
        $DB->set_field('course_categories', 'path', '/' . $id, ['id' => $id]);
        self::$categorycache[$catname] = (object)['id' => (int)$id, 'name' => $catname];
        return (int)$id;
    }

    /**
     * Normaliza parámetros de paginación y búsqueda para listados de cursos.
     *
     * @param array $params Parámetros de búsqueda y paginación.
     * @return array Lista [$search, $page, $perpage].
     */
    private static function normalize_list_params(array $params): array {
        $search = '';
        if (isset($params['search'])) {
            $search = trim((string)$params['search']);
        }
        $page = 0;
        if (isset($params['page'])) {
            $page = (int)$params['page'];
        }
        $perpage = 20;
        if (isset($params['perpage'])) {
            $perpage = (int)$params['perpage'];
        }

        return [$search, $page, $perpage];
    }

    /**
     * Lista los cursos contenedor en la categoría de rutas con métricas.
     *
     * @param array $params Parámetros de búsqueda, orden y paginación.
     * @return array Lista de stdClass con las rutas.
     */
    public static function get_learning_paths(array $params): array {
        $lpcategoryid = self::get_lp_category_id(false);
        if (!$lpcategoryid) {
            return [];
        }

        [$search, $page, $perpage] = self::normalize_list_params($params);

        $where = "c.category = :lpcategory AND c.id <> 1";
        $sqlparams = ['lpcategory' => $lpcategoryid];

        if (!empty($search)) {
            $where .= " AND " . self::build_course_search_conditions($search, $sqlparams, 'search');
        }

        // Subcourse module count.
        $submoduleid = self::get_cached_module_id('subcourse');

        $sql = "
            SELECT c.id, c.fullname, c.shortname, c.visible, c.startdate, c.timecreated,
                   COALESCE(sc.subcourse_count, 0) AS subcourse_count,
                   COALESCE(enr.enrolled_count, 0) AS enrolled_count,
                   COALESCE(coh.cohort_count, 0) AS cohort_count
              FROM {course} c
         LEFT JOIN (
                SELECT cm.course, COUNT(cm.id) AS subcourse_count
                  FROM {course_modules} cm
                 WHERE cm.module = :submoduleid AND cm.deletioninprogress = 0
              GROUP BY cm.course
         ) sc ON sc.course = c.id
         LEFT JOIN (
                SELECT e.courseid, COUNT(DISTINCT ue.userid) AS enrolled_count
                  FROM {enrol} e
                  JOIN {user_enrolments} ue ON ue.enrolid = e.id
                  JOIN {user} u ON u.id = ue.userid
                 WHERE ue.status = 0 AND u.deleted = 0
              GROUP BY e.courseid
         ) enr ON enr.courseid = c.id
         LEFT JOIN (
                SELECT e.courseid, COUNT(DISTINCT e.customint1) AS cohort_count
                  FROM {enrol} e
                  WHERE e.enrol = 'cohort'
              GROUP BY e.courseid
         ) coh ON coh.courseid = c.id
             WHERE $where
          ORDER BY c.startdate DESC, c.id DESC
        ";

        $sqlparams['submoduleid'] = $submoduleid;

        $limitfrom = $page * $perpage;
        $records = self::fetch_paginated_records($sql, $sqlparams, $limitfrom, $perpage);

        return self::map_learning_path_records($records);
    }

    /**
     * Mapea los registros SQL de rutas de aprendizaje a objetos stdClass tipados.
     *
     * @param array $records Registros obtenidos desde BD.
     * @return array Lista de stdClass con métricas de ruta.
     */
    private static function map_learning_path_records(array $records): array {
        $result = [];
        foreach ($records as $r) {
            $result[] = (object)[
                'id'              => (int)$r->id,
                'fullname'        => $r->fullname,
                'shortname'       => $r->shortname,
                'visible'         => (int)$r->visible,
                'startdate'       => (int)$r->startdate,
                'timecreated'     => (int)$r->timecreated,
                'subcourse_count' => (int)$r->subcourse_count,
                'enrolled_count'  => (int)$r->enrolled_count,
                'cohort_count'    => (int)$r->cohort_count,
            ];
        }

        return $result;
    }

    /**
     * Obtiene el detalle de una ruta de aprendizaje (secciones, subcursos, disponibilidades, cohortes).
     *
     * @param int $courseid ID del curso contenedor.
     * @param int $limitfrom Offset para paginación de usuarios.
     * @param int $limitnum Límite de usuarios (máx 500, default 100).
     * @return stdClass Detalle de la ruta.
     * @throws moodle_exception Si el curso no existe o no pertenece a la categoría LP.
     */
    public static function get_learning_path_detail(int $courseid, int $limitfrom = 0, int $limitnum = 100): stdClass {
        global $DB;

        // Read-only check: do not create missing categories during read operations (TD-READ-001).
        $lpcategoryid = self::get_lp_category_id(false);
        $course = $DB->get_record('course', ['id' => $courseid]);
        if (!$course || ($lpcategoryid > 0 && (int)$course->category !== $lpcategoryid)) {
            throw new moodle_exception('invalidcourseid', 'error');
        }

        [$sections, $hassequentialrules] = self::fetch_lp_sections($courseid);
        $cohorts = course_enrolment_repository::get_learning_path_cohorts($courseid);
        $progressmatrix = self::build_progress_matrix($courseid, $sections);

        // Usuarios matriculados en la ruta con límite y offset (TD-DATA-001 / TD-PERF-001).
        $enrolledusers = course_enrolment_repository::get_learning_path_enrolled_users($courseid, $limitfrom, $limitnum);

        $detail = new stdClass();
        $detail->id = (int)$course->id;
        $detail->fullname = $course->fullname;
        $detail->shortname = $course->shortname;
        $detail->visible = (int)$course->visible;
        $detail->startdate = (int)$course->startdate;
        $detail->enddate = (int)$course->enddate;
        $detail->summary = $course->summary;
        $detail->sections = $sections;
        $detail->enforce_sequence = $hassequentialrules;
        $detail->cohorts = $cohorts;
        $detail->users = $enrolledusers;
        $detail->progress_matrix = $progressmatrix;

        return $detail;
    }

    /**
     * Determina si un JSON de disponibilidad Moodle define condiciones secuenciales.
     *
     * @param ?string $availability Cadena JSON de disponibilidad o null.
     * @return bool True si contiene condiciones configuradas.
     */
    private static function has_sequential_availability(?string $availability): bool {
        if (empty($availability)) {
            return false;
        }
        $decoded = json_decode($availability, true);
        return !empty($decoded['c']);
    }

    /**
     * Convierte un valor escalar opcional a entero o null si está vacío.
     *
     * @param mixed $value Valor de columna opcional.
     * @return ?int Entero positivo o null.
     */
    private static function optional_int($value): ?int {
        return $value ? (int)$value : null;
    }

    /**
     * Formatea una fila de sección y subcurso de la ruta de aprendizaje.
     *
     * @param stdClass $sec Registro combinado de sección y subcurso.
     * @param bool $hasrule Indica si la sección posee regla secuencial.
     * @return array Estructura asociativa de sección.
     */
    private static function format_lp_section(stdClass $sec, bool $hasrule): array {
        return [
            'section'             => (int)$sec->section,
            'section_id'          => (int)$sec->sectionid,
            'section_name'        => isset($sec->sectionname) ? $sec->sectionname : '',
            'cm_id'               => self::optional_int($sec->cmid),
            'subcourse_id'        => self::optional_int($sec->subcourseid),
            'subcourse_course_id' => self::optional_int($sec->subcourse_course_id),
            'subcourse_fullname'  => isset($sec->subcourse_fullname) ? $sec->subcourse_fullname : null,
            'subcourse_shortname' => isset($sec->subcourse_shortname) ? $sec->subcourse_shortname : null,
            'availability'        => $sec->availability,
            'has_sequential_rule' => $hasrule,
        ];
    }

    /**
     * Obtiene y formatea las secciones y módulos subcourse de una ruta de aprendizaje.
     *
     * @param int $courseid ID del curso contenedor.
     * @return array Tupla [$sections, $hassequentialrules].
     */
    private static function fetch_lp_sections(int $courseid): array {
        global $DB;
        $submoduleid = self::get_cached_module_id('subcourse');

        $sqlsections = "
            SELECT cs.id AS sectionid, cs.section, cs.name AS sectionname, cs.summary,
                   cm.id AS cmid, cm.availability, cm.completion,
                   s.id AS subcourseid, s.refcourse AS subcourse_course_id,
                   subc.fullname AS subcourse_fullname, subc.shortname AS subcourse_shortname
              FROM {course_sections} cs
         LEFT JOIN {course_modules} cm ON cm.course = cs.course AND cm.section = cs.id
                   AND cm.module = :submoduleid AND cm.deletioninprogress = 0
         LEFT JOIN {subcourse} s ON s.id = cm.instance
         LEFT JOIN {course} subc ON subc.id = s.refcourse
             WHERE cs.course = :courseid AND cs.section > 0
          ORDER BY cs.section ASC
        ";

        $sectionrecords = $DB->get_records_sql($sqlsections, [
            'courseid'    => $courseid,
            'submoduleid' => $submoduleid,
        ]);

        $sections = [];
        $hassequentialrules = false;
        foreach ($sectionrecords as $sec) {
            $hasrule = self::has_sequential_availability($sec->availability);
            if ($hasrule) {
                $hassequentialrules = true;
            }
            $sections[] = self::format_lp_section($sec, $hasrule);
        }

        return [$sections, $hassequentialrules];
    }

    /**
     * Construye la matriz de progreso por usuario y módulos de la ruta.
     *
     * @param int $courseid ID del curso contenedor.
     * @param array $sections Secciones ya formateadas.
     * @return array Matriz de progreso por usuario.
     */
    private static function build_progress_matrix(int $courseid, array $sections): array {
        global $DB;

        $sqlusers = "
            SELECT DISTINCT u.id, u.firstname, u.lastname, u.email
              FROM {enrol} e
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
              JOIN {user} u ON u.id = ue.userid
             WHERE e.courseid = :courseid AND ue.status = 0 AND u.deleted = 0
          ORDER BY u.lastname ASC, u.firstname ASC
             LIMIT 100
        ";
        $users = $DB->get_records_sql($sqlusers, ['courseid' => $courseid]);
        if (empty($users)) {
            return [];
        }

        $cmids = array_filter(array_column($sections, 'cm_id'));
        $completions = self::fetch_course_module_completions($cmids, array_keys($users));

        $progressmatrix = [];
        foreach ($users as $u) {
            $progressmatrix[] = self::format_user_progress($u, $sections, $completions);
        }

        return $progressmatrix;
    }

    /**
     * Obtiene el mapa de estados de finalización por usuario y coursemoduleid.
     *
     * @param array $cmids IDs de módulos del curso.
     * @param array $userids IDs de usuarios.
     * @return array Mapa [userid => [cmid => completionstate]].
     */
    private static function fetch_course_module_completions(array $cmids, array $userids): array {
        global $DB;
        if (empty($cmids) || empty($userids)) {
            return [];
        }

        [$incms, $cmparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED, 'cm');
        [$inusers, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'usr');
        $compparams = array_merge($cmparams, $userparams);

        $sqlcomp = "
            SELECT cmc.id, cmc.coursemoduleid, cmc.userid, cmc.completionstate
              FROM {course_modules_completion} cmc
             WHERE cmc.coursemoduleid $incms AND cmc.userid $inusers
        ";
        $comprecords = $DB->get_records_sql($sqlcomp, $compparams);
        $completions = [];
        foreach ($comprecords as $cr) {
            $completions[$cr->userid][$cr->coursemoduleid] = (int)$cr->completionstate;
        }

        return $completions;
    }

    /**
     * Formatea la fila de progreso de un usuario en las secciones de la ruta.
     *
     * @param stdClass $user Registro de usuario.
     * @param array $sections Secciones de la ruta.
     * @param array $completions Mapa de estados de finalización.
     * @return array Entrada de matriz de progreso para el usuario.
     */
    private static function format_user_progress(stdClass $user, array $sections, array $completions): array {
        $modules = [];
        foreach ($sections as $s) {
            if (!$s['cm_id']) {
                continue;
            }
            $state = 0;
            if (isset($completions[$user->id][$s['cm_id']])) {
                $state = $completions[$user->id][$s['cm_id']];
            }
            $modules[] = [
                'cm_id'           => $s['cm_id'],
                'completionstate' => $state,
            ];
        }

        return [
            'user_id'  => (int)$user->id,
            'fullname' => $user->firstname . ' ' . $user->lastname,
            'email'    => $user->email,
            'modules'  => $modules,
        ];
    }

    /**
     * Crea un curso contenedor para la ruta de aprendizaje.
     *
     * @param string $fullname Nombre completo.
     * @param string $shortname Nombre corto.
     * @param int $startdate Fecha inicio timestamp.
     * @return int ID del curso creado.
     */
    public static function create_learning_path(string $fullname, string $shortname, int $startdate): int {
        global $DB, $CFG;

        $categoryid = self::get_or_create_lp_category();

        $coursedata = new stdClass();
        $coursedata->fullname = $fullname;
        $coursedata->shortname = $shortname;
        $coursedata->category = $categoryid;
        $coursedata->format = 'topics';
        $coursedata->visible = 1;
        $coursedata->enablecompletion = 1;
        $coursedata->numsections = 1;
        $coursedata->startdate = $startdate > 0 ? $startdate : time();

        if (file_exists($CFG->dirroot . '/course/lib.php')) {
            require_once($CFG->dirroot . '/course/lib.php');
        }

        if (function_exists('create_course')) {
            $newcourse = create_course($coursedata);
            $courseid = (int)$newcourse->id;
        } else {
            $coursedata->timecreated = time();
            $coursedata->timemodified = time();
            $courseid = (int)$DB->insert_record('course', $coursedata);
        }

        self::sync_numsections($courseid, 1);

        return $courseid;
    }

    /**
     * Sincroniza la cantidad de secciones format=topics en mdl_course_format_options.
     *
     * @param int $courseid ID del curso.
     * @param int $count Cantidad de secciones.
     */
    public static function sync_numsections(int $courseid, int $count): void {
        global $DB;
        $count = max(1, $count);
        $record = $DB->get_record('course_format_options', [
            'courseid' => $courseid,
            'format'   => 'topics',
            'sectionid' => 0,
            'name'     => 'numsections',
        ]);

        if ($record) {
            $record->value = (string)$count;
            $DB->update_record('course_format_options', $record);
        } else {
            $newrec = new stdClass();
            $newrec->courseid = $courseid;
            $newrec->format = 'topics';
            $newrec->sectionid = 0;
            $newrec->name = 'numsections';
            $newrec->value = (string)$count;
            $DB->insert_record('course_format_options', $newrec);
        }
    }

    /**
     * Sincroniza secciones, módulos mod_subcourse y reglas de prelación availability.
     *
     * @param int $courseid ID del curso contenedor.
     * @param array $subcourseids IDs de los cursos hijos en orden secuencial.
     * @param bool $enforcesequence Si true, inyecta regla availability JSON secuencial.
     */
    public static function update_structure(int $courseid, array $subcourseids, bool $enforcesequence): void {
        global $CFG;

        if (file_exists($CFG->dirroot . '/mod/subcourse/lib.php')) {
            require_once($CFG->dirroot . '/mod/subcourse/lib.php');
        }

        $submoduleid = self::get_cached_module_id('subcourse');
        $total = count($subcourseids);
        self::sync_numsections($courseid, max(1, $total));

        $previouscmid = null;
        for ($i = 0; $i < $total; $i++) {
            $sectionid = self::ensure_lp_section($courseid, $i + 1);
            $cmid = self::sync_subcourse_module($courseid, $sectionid, $submoduleid, (int)$subcourseids[$i]);
            self::sync_section_availability($cmid, $enforcesequence, $previouscmid);
            $previouscmid = $cmid;
        }

        self::cleanup_excess_sections($courseid, $total);

        if (function_exists('rebuild_course_cache')) {
            rebuild_course_cache($courseid, true);
        }
    }

    /**
     * Obtiene o crea una sección numerada del curso contenedor.
     *
     * @param int $courseid ID del curso contenedor.
     * @param int $sectionnum Número de sección.
     * @return int ID de la sección.
     */
    private static function ensure_lp_section(int $courseid, int $sectionnum): int {
        global $DB;
        $section = $DB->get_record('course_sections', ['course' => $courseid, 'section' => $sectionnum]);
        if ($section) {
            return (int)$section->id;
        }

        $newsec = new stdClass();
        $newsec->course = $courseid;
        $newsec->section = $sectionnum;
        $newsec->name = 'Paso ' . $sectionnum;
        $newsec->summary = '';
        $newsec->summaryformat = FORMAT_HTML;
        $newsec->visible = 1;
        $newsec->sequence = '';
        $newsec->timemodified = time();

        return (int)$DB->insert_record('course_sections', $newsec);
    }

    /**
     * Sincroniza la instancia mod_subcourse y su course_module en una sección.
     *
     * @param int $courseid ID del curso contenedor.
     * @param int $sectionid ID de la sección.
     * @param int $submoduleid ID del módulo subcourse.
     * @param int $refcourseid ID del curso hijo referenciado.
     * @return int ID del course_module sincronizado.
     */
    private static function sync_subcourse_module(
        int $courseid,
        int $sectionid,
        int $submoduleid,
        int $refcourseid
    ): int {
        global $DB;
        $refcourse = $DB->get_record('course', ['id' => $refcourseid]);
        $subcname = $refcourse ? $refcourse->fullname : ('Subcurso ' . $refcourseid);

        $cm = $DB->get_record('course_modules', [
            'course'  => $courseid,
            'section' => $sectionid,
            'module'  => $submoduleid,
            'deletioninprogress' => 0,
        ]);

        if ($cm) {
            $cmid = (int)$cm->id;
            $subcourseid = (int)$cm->instance;
            self::update_existing_subcourse($subcourseid, $refcourseid, $subcname);
        } else {
            [$cmid, $subcourseid] = self::create_subcourse_module(
                $courseid,
                $sectionid,
                $submoduleid,
                $refcourseid,
                $subcname
            );
        }

        if (function_exists('subcourse_grade_item_update')) {
            $screcord = $DB->get_record('subcourse', ['id' => $subcourseid]);
            if ($screcord) {
                subcourse_grade_item_update($screcord);
            }
        }

        // Sincronizar campo sequence en course_sections para renderizado nativo en Moodle.
        $DB->set_field('course_sections', 'sequence', (string)$cmid, ['id' => $sectionid]);

        return $cmid;
    }

    /**
     * Actualiza una instancia existente de mod_subcourse.
     *
     * @param int $instanceid ID de la instancia subcourse.
     * @param int $refcourseid ID del curso hijo referenciado.
     * @param string $subcname Nombre de la instancia.
     */
    private static function update_existing_subcourse(int $instanceid, int $refcourseid, string $subcname): void {
        global $DB;
        $subcourse = $DB->get_record('subcourse', ['id' => $instanceid]);
        if ($subcourse) {
            $subcourse->refcourse = $refcourseid;
            $subcourse->name = $subcname;
            $subcourse->completioncourse = 1;
            $subcourse->timemodified = time();
            $DB->update_record('subcourse', $subcourse);
        }
    }

    /**
     * Crea una nueva instancia mod_subcourse y su registro en course_modules.
     *
     * @param int $courseid ID del curso contenedor.
     * @param int $sectionid ID de la sección.
     * @param int $submoduleid ID del módulo subcourse.
     * @param int $refcourseid ID del curso hijo referenciado.
     * @param string $subcname Nombre de la instancia.
     * @return array Tupla [$cmid, $subcourseid].
     */
    private static function create_subcourse_module(
        int $courseid,
        int $sectionid,
        int $submoduleid,
        int $refcourseid,
        string $subcname
    ): array {
        global $DB;
        $subcourse = new stdClass();
        $subcourse->course = $courseid;
        $subcourse->name = $subcname;
        $subcourse->refcourse = $refcourseid;
        $subcourse->intro = '';
        $subcourse->introformat = FORMAT_HTML;
        $subcourse->completioncourse = 1;
        $subcourse->timecreated = time();
        $subcourse->timemodified = time();
        $subcourseid = (int)$DB->insert_record('subcourse', $subcourse);

        $newcm = new stdClass();
        $newcm->course = $courseid;
        $newcm->module = $submoduleid;
        $newcm->instance = $subcourseid;
        $newcm->section = $sectionid;
        $newcm->visible = 1;
        $newcm->completion = 2; // Track completion when conditions met.
        $newcm->completionview = 0;
        $newcm->added = time();
        $cmid = (int)$DB->insert_record('course_modules', $newcm);

        return [$cmid, $subcourseid];
    }

    /**
     * Actualiza la regla JSON de disponibilidad secuencial de un módulo.
     *
     * @param int $cmid ID del course_module.
     * @param bool $enforcesequence Indica si se aplica prelación secuencial.
     * @param ?int $previouscmid ID del módulo previo requerido.
     */
    private static function sync_section_availability(int $cmid, bool $enforcesequence, ?int $previouscmid): void {
        global $DB;
        if ($enforcesequence && $previouscmid !== null) {
            $availability = json_encode([
                'op'    => '&',
                'c'     => [
                    [
                        'type' => 'completion',
                        'cm'   => (int)$previouscmid,
                        'e'    => 1,
                    ],
                ],
                'showc' => [true],
            ]);
            $DB->set_field('course_modules', 'availability', $availability, ['id' => $cmid]);
            return;
        }
        $DB->set_field('course_modules', 'availability', null, ['id' => $cmid]);
    }

    /**
     * Marca para borrado módulos sobrantes y limpia secuencias en secciones superiores al total.
     *
     * @param int $courseid ID del curso contenedor.
     * @param int $total Total de secciones activas en la ruta.
     */
    private static function cleanup_excess_sections(int $courseid, int $total): void {
        global $DB;
        $sqlexcess = "
            SELECT cm.id
              FROM {course_modules} cm
              JOIN {course_sections} cs ON cs.id = cm.section
             WHERE cm.course = :courseid AND cs.section > :totalsec
        ";
        $excesscms = $DB->get_records_sql($sqlexcess, ['courseid' => $courseid, 'totalsec' => $total]);
        foreach ($excesscms as $ecm) {
            $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $ecm->id]);
        }

        $excesssections = $DB->get_records_select('course_sections', 'course = :courseid AND section > :totalsec', [
            'courseid' => $courseid,
            'totalsec' => $total,
        ]);
        foreach ($excesssections as $esec) {
            $DB->set_field('course_sections', 'sequence', '', ['id' => $esec->id]);
        }
    }

    /**
     * Verifica si un curso tiene estudiantes matriculados activos o suspendidos.
     *
     * @param int $courseid ID del curso.
     * @return bool True si hay usuarios inscritos.
     */
    public static function has_enrolled_users(int $courseid): bool {
        global $DB;
        $sql = "
            SELECT COUNT(ue.id)
              FROM {enrol} e
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
              JOIN {user} u ON u.id = ue.userid
             WHERE e.courseid = :courseid AND u.deleted = 0
        ";
        return (int)$DB->count_records_sql($sql, ['courseid' => $courseid]) > 0;
    }

    /**
     * Oculta el curso contenedor (visible = 0).
     *
     * @param int $courseid ID del curso.
     */
    public static function hide_learning_path(int $courseid): void {
        global $DB;
        $DB->set_field('course', 'visible', 0, ['id' => $courseid]);
        if (function_exists('rebuild_course_cache')) {
            rebuild_course_cache($courseid, true);
        }
    }

    /**
     * Elimina físicamente el curso contenedor si no tiene estudiantes matriculados.
     * Si tiene estudiantes matriculados, solo lo oculta como salvaguarda.
     *
     * @param int $courseid ID del curso.
     */
    public static function delete_learning_path(int $courseid): void {
        global $DB, $CFG;

        if (self::has_enrolled_users($courseid)) {
            self::hide_learning_path($courseid);
            return;
        }

        if (file_exists($CFG->dirroot . '/course/lib.php')) {
            require_once($CFG->dirroot . '/course/lib.php');
        }

        if (function_exists('delete_course')) {
            delete_course($courseid, false);
        } else {
            $DB->delete_records('course', ['id' => $courseid]);
            $DB->delete_records('course_modules', ['course' => $courseid]);
            $DB->delete_records('course_sections', ['course' => $courseid]);
        }
    }

    /**
     * Busca cursos del catálogo excluyendo la categoría de Rutas y cursos excluidos.
     *
     * @param array $params Parámetros de búsqueda.
     * @param int $lpcategoryid ID de la categoría de rutas.
     * @param array $excludeids IDs a excluir.
     * @return array Cursos encontrados.
     */
    public static function search_available_courses(array $params, int $lpcategoryid, array $excludeids = []): array {
        global $DB;

        [$search, $page, $perpage] = self::normalize_list_params($params);

        $where = "c.id <> 1 AND c.category <> :lpcat";
        $sqlparams = ['lpcat' => $lpcategoryid];

        if (!empty($excludeids)) {
            [$inexclude, $exparams] = $DB->get_in_or_equal($excludeids, SQL_PARAMS_NAMED, 'exc', false);
            $where .= " AND c.id $inexclude";
            $sqlparams = array_merge($sqlparams, $exparams);
        }

        if (!empty($search)) {
            $where .= " AND " . self::build_course_search_conditions($search, $sqlparams, 'srch');
        }

        $sql = "
            SELECT c.id, c.fullname, c.shortname, c.visible, cc.name AS categoryname
              FROM {course} c
              JOIN {course_categories} cc ON cc.id = c.category
             WHERE $where
          ORDER BY c.fullname ASC
        ";

        $limitfrom = $page * $perpage;
        $records = self::fetch_paginated_records($sql, $sqlparams, $limitfrom, $perpage);
        $items = self::map_available_course_records($records);
        $total = $DB->count_records_sql("SELECT COUNT(c.id) FROM {course} c WHERE $where", $sqlparams);

        return [
            'items' => $items,
            'total' => (int)$total,
            'page'  => $page,
            'perpage' => $perpage,
        ];
    }

    /**
     * Mapea registros SQL de cursos disponibles al formato esperado por el catálogo.
     *
     * @param array $records Registros obtenidos desde BD.
     * @return array Lista de arreglos asociativos de cursos.
     */
    private static function map_available_course_records(array $records): array {
        $items = [];
        foreach ($records as $r) {
            $items[] = [
                'id'           => (int)$r->id,
                'fullname'     => $r->fullname,
                'shortname'    => $r->shortname,
                'visible'      => (int)$r->visible,
                'categoryname' => $r->categoryname,
            ];
        }

        return $items;
    }

    /**
     * Comprueba si mod_subcourse y local_subcourseenrol están instalados y habilitados.
     *
     * @return array Array con ['is_ready' => bool, 'missing' => string[]].
     */
    public static function check_dependencies(): array {
        global $DB;
        $missing = [];

        if (class_exists('\core_plugin_manager')) {
            $pm = \core_plugin_manager::instance();
            $subcourse = $pm->get_plugin_info('mod_subcourse');
            if (!$subcourse || !$subcourse->is_enabled()) {
                $missing[] = 'mod_subcourse';
            }
            $subenrol = $pm->get_plugin_info('local_subcourseenrol');
            if (!$subenrol || $subenrol->is_enabled() === false) {
                $missing[] = 'local_subcourseenrol';
            }
        } else {
            // Verificación directa en base de datos.
            $hassubcourse = $DB->record_exists('modules', ['name' => 'subcourse']);
            if (!$hassubcourse) {
                $missing[] = 'mod_subcourse';
            }
            $hassubenrol = $DB->record_exists('config_plugins', ['plugin' => 'local_subcourseenrol']);
            if (!$hassubenrol) {
                $missing[] = 'local_subcourseenrol';
            }
        }

        return [
            'is_ready' => empty($missing),
            'missing'  => $missing,
        ];
    }
}
