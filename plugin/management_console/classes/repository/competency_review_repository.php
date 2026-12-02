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
 * Competency review and evidence repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specialized in competency reviews, evaluations, and evidence.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_review_repository {
    /** @var array<int, string> Labels for competency evidence actions. */
    private const EVIDENCE_ACTION_LABELS = [
        0 => 'Evidencia manual',
        1 => 'Evidencia adjuntada',
        2 => 'Completado en curso',
        3 => 'Revisión / Calificación',
    ];

    /**
     * Cuenta revisiones pendientes a nivel de marco.
     *
     * @param int $frameworkid
     * @return int
     */
    public static function count_pending_reviews_by_framework($frameworkid): int {
        global $DB;
        $sql = "
            SELECT COUNT(uc.id)
              FROM {competency_usercomp} uc
              JOIN {competency} c ON c.id = uc.competencyid
             WHERE c.competencyframeworkid = :frameworkid
               AND uc.status IN (1, 2)
        ";
        try {
            return (int)$DB->count_records_sql($sql, ['frameworkid' => $frameworkid]);
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }
    }

    /**
     * Cuenta revisiones pendientes a nivel de competencia.
     *
     * @param int $competencyid
     * @return int
     */
    public static function count_pending_reviews_by_competency($competencyid): int {
        global $DB;
        $sql = "
            SELECT COUNT(uc.id)
              FROM {competency_usercomp} uc
             WHERE uc.competencyid = :competencyid
               AND uc.status IN (1, 2)
        ";
        try {
            return (int)$DB->count_records_sql($sql, ['competencyid' => $competencyid]);
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }
    }

    /**
     * Cuenta revisiones pendientes a nivel de curso.
     *
     * @param int $courseid
     * @return int
     */
    public static function count_pending_reviews_by_course($courseid): int {
        global $DB;
        $sql = "
            SELECT COUNT(ucc.id)
              FROM {competency_usercompcourse} ucc
             WHERE ucc.courseid = :courseid
               AND ucc.status IN (1, 2)
        ";
        try {
            return (int)$DB->count_records_sql($sql, ['courseid' => $courseid]);
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }
    }

    /**
     * Obtiene el listado de revisiones pendientes con paginación y filtros.
     *
     * @param array $filters
     * @param int $page
     * @param int $perpage
     * @return array
     */
    public static function get_pending_reviews($filters = [], $page = 0, $perpage = 20): array {
        global $DB;

        [$where, $params] = self::build_pending_reviews_where($filters);

        $sqlselect = "
            SELECT uc.id AS usercompid, uc.userid, uc.competencyid, uc.status, uc.reviewerid,
                   uc.proficiency, uc.grade, uc.timemodified,
                   u.firstname, u.lastname, u.email, u.picture, u.imagealt,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
                   c.shortname AS competencyname, c.idnumber AS competencyidnumber, c.competencyframeworkid,
                   f.shortname AS frameworkname, f.scaleid, COALESCE(s.name, 'Escala estándar') AS scalename,
                   COALESCE(s.scale, '') AS scaleitems
              FROM {competency_usercomp} uc
              JOIN {user} u ON u.id = uc.userid
              JOIN {competency} c ON c.id = uc.competencyid
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
         LEFT JOIN {scale} s ON s.id = f.scaleid
             WHERE $where
          ORDER BY uc.timemodified DESC
        ";

        $sqlcount = "
            SELECT COUNT(uc.id)
              FROM {competency_usercomp} uc
              JOIN {user} u ON u.id = uc.userid
              JOIN {competency} c ON c.id = uc.competencyid
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
             WHERE $where
        ";

        $totalcount = (int)$DB->count_records_sql($sqlcount, $params);
        $limitfrom = $page * $perpage;
        $records = $DB->get_records_sql($sqlselect, $params, $limitfrom, $perpage);

        $reviews = [];
        foreach ($records as $r) {
            $reviews[] = self::map_pending_review_record($r);
        }

        return [
            'totalcount' => $totalcount,
            'page'       => (int)$page,
            'perpage'    => (int)$perpage,
            'reviews'    => $reviews,
        ];
    }

    /**
     * Construye la cláusula WHERE y parámetros para el listado de revisiones pendientes.
     *
     * @param array $filters Filtros de búsqueda.
     * @return array [$where, $params]
     */
    private static function build_pending_reviews_where(array $filters): array {
        global $DB;

        $clauses = ['uc.status IN (1, 2)'];
        $params = [];
        $scalarfilters = [
            'frameworkid'  => 'c.competencyframeworkid',
            'competencyid' => 'uc.competencyid',
            'userid'       => 'uc.userid',
        ];

        foreach ($scalarfilters as $key => $column) {
            if (!empty($filters[$key])) {
                $clauses[] = "$column = :$key";
                $params[$key] = (int)$filters[$key];
            }
        }

        if (!empty($filters['search'])) {
            $like = '%' . $filters['search'] . '%';
            $clauses[] = "(" . $DB->sql_like('u.firstname', ':s1', false, false) .
                         " OR " . $DB->sql_like('u.lastname', ':s2', false, false) .
                         " OR " . $DB->sql_like('u.email', ':s3', false, false) .
                         " OR " . $DB->sql_like('c.shortname', ':s4', false, false) . ")";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
            $params['s4'] = $like;
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * Convierte una cadena de escala separada por comas en opciones estructuradas.
     *
     * @param string $scaleitems Cadena de elementos de la escala.
     * @return array Opciones formateadas ['value' => int, 'name' => string].
     */
    private static function parse_scale_options(string $scaleitems): array {
        $items = array_map('trim', explode(',', $scaleitems));
        $scaleoptions = [];
        foreach ($items as $idx => $item) {
            if ($item !== '') {
                $scaleoptions[] = [
                    'value' => $idx + 1,
                    'name'  => $item,
                ];
            }
        }
        return $scaleoptions;
    }

    /**
     * Obtiene la nota de la evidencia más reciente para una competencia de usuario.
     *
     * @param int $usercompid ID de competency_usercomp.
     * @return string Nota de evidencia o cadena vacía.
     */
    private static function fetch_latest_evidence_note(int $usercompid): string {
        global $DB;
        try {
            $ev = $DB->get_records(
                'competency_evidence',
                ['usercompetencyid' => $usercompid],
                'timecreated DESC',
                'note',
                0,
                1
            );
            if (!empty($ev)) {
                $firstev = reset($ev);
                return (string)$firstev->note;
            }
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return '';
    }

    /**
     * Mapea un registro de revisión pendiente al formato de contrato de respuesta.
     *
     * @param \stdClass $r Registro SQL de revisión.
     * @return array Fila formateada de revisión pendiente.
     */
    private static function map_pending_review_record(\stdClass $r): array {
        return [
            'usercompid'            => (int)$r->usercompid,
            'userid'                => (int)$r->userid,
            'userfullname'          => fullname($r),
            'useremail'             => (string)$r->email,
            'competencyid'          => (int)$r->competencyid,
            'competencyname'        => (string)$r->competencyname,
            'competencyidnumber'    => (string)$r->competencyidnumber,
            'competencyframeworkid' => (int)$r->competencyframeworkid,
            'frameworkname'         => (string)$r->frameworkname,
            'status'                => (int)$r->status,
            'proficiency'           => (int)$r->proficiency,
            'currentgrade'          => (int)$r->grade,
            'scaleid'               => (int)$r->scaleid,
            'scalename'             => (string)$r->scalename,
            'scaleoptions'          => self::parse_scale_options((string)$r->scaleitems),
            'latestevidence'        => self::fetch_latest_evidence_note((int)$r->usercompid),
            'timemodified'          => (int)$r->timemodified,
        ];
    }

    /**
     * Evalúa y completa la revisión de una competencia de usuario.
     *
     * @param int $usercompid
     * @param int $grade
     * @param int $proficiency
     * @param string $note
     * @param int $reviewerid
     * @return bool
     */
    public static function evaluate_competency_review($usercompid, $grade, $proficiency, $note = '', $reviewerid = 0): bool {
        global $DB, $USER;

        $rid = $reviewerid > 0 ? $reviewerid : $USER->id;
        $usercomp = $DB->get_record('competency_usercomp', ['id' => $usercompid], '*', MUST_EXIST);

        $usercomp->status = 0; // STATUS_IDLE (Completada la revisión).
        $usercomp->reviewerid = $rid;
        $usercomp->grade = (int)$grade;
        $usercomp->proficiency = (int)$proficiency;
        $usercomp->timemodified = time();
        $usercomp->usermodified = $rid;

        $DB->update_record('competency_usercomp', $usercomp);

        // Registrar evidencia manual si la tabla existe.
        try {
            $evidence = new \stdClass();
            $evidence->usercompetencyid = $usercompid;
            $evidence->contextid = \context_system::instance()->id;
            $evidence->action = 0;
            $evidence->actionuserid = $rid;
            $evidence->descidentifier = 'evidence_manual';
            $evidence->desccomponent = 'core_competency';
            $evidence->desca = null;
            $evidence->url = null;
            $evidence->grade = (int)$grade;
            $evidence->note = (string)$note;
            $evidence->timecreated = time();
            $evidence->timemodified = time();
            $evidence->usermodified = $rid;
            $DB->insert_record('competency_evidence', $evidence);
        } catch (\Exception $e) {
            debugging("AdminerApi: " . $e->getMessage(), DEBUG_DEVELOPER);
        }

        return true;
    }

    /**
     * Sanitize evidence URL to strictly allow HTTP, HTTPS or same-origin root-relative paths.
     * Blocks dangerous schemes (javascript:, vbscript:, data:, file:) and protocol-relative (//).
     *
     * @param string|null $url
     * @return string Empty string if invalid, sanitized URL otherwise.
     */
    public static function sanitize_url(?string $url): string {
        $trimmed = trim((string)$url);
        if ($trimmed === '' || preg_match('/[\x00-\x1f\x7f]/', $trimmed)) {
            return '';
        }
        if (self::is_allowed_evidence_url($trimmed)) {
            return clean_param($trimmed, PARAM_URL);
        }
        return '';
    }

    /**
     * Validate that a trimmed URL uses an allowed scheme or same-origin root-relative path.
     *
     * @param string $url Trimmed URL without control characters.
     * @return bool True if allowed.
     */
    private static function is_allowed_evidence_url(string $url): bool {
        if (str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return false;
        }
        return str_starts_with($url, '/') || (bool)preg_match('#^https?://#i', $url);
    }

    /**
     * Verifica que todas las tablas indicadas existan en el esquema de Moodle.
     *
     * @param string ...$tables Nombres de tablas sin prefijo.
     * @return bool True si todas existen.
     */
    private static function tables_exist(string ...$tables): bool {
        global $DB;
        $dbman = $DB->get_manager();
        foreach ($tables as $table) {
            if (!$dbman->table_exists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Obtiene las competencias asignadas a un usuario con sus cursos vinculados, estado y evidencias.
     *
     * @param int $userid User ID.
     * @return array Competencies list with course links and evidence.
     */
    public static function get_user_competencies(int $userid): array {
        if (!self::tables_exist('competency', 'competency_usercomp')) {
            return [];
        }

        $scalesmap = self::load_scales_map();
        $enrolledcourses = course_enrolment_repository::get_user_enrolled_courses($userid);
        $enrolledcourseids = array_map('intval', array_keys($enrolledcourses));

        $records = self::fetch_base_user_competencies($userid);
        $records = self::merge_plan_competencies($records, $userid);
        $records = self::merge_course_competencies($records, $enrolledcourseids);
        if (empty($records)) {
            return [];
        }

        [$competencyids, $usercompids] = self::extract_competency_and_usercomp_ids($records);
        $records = self::enrich_records_from_course_assessments($records, $userid, $competencyids);

        $coursesbycomp = self::load_competency_courses_map($userid, $competencyids, $enrolledcourses, $enrolledcourseids);
        $evidencesbyusercomp = self::load_user_evidences_map($usercompids);
        $adhoccompids = self::load_adhoc_plan_competency_ids($userid);

        $result = [];
        foreach ($records as $key => $r) {
            $result[] = self::format_user_competency_item(
                (string)$key,
                $r,
                $scalesmap,
                $coursesbycomp,
                $evidencesbyusercomp,
                $adhoccompids
            );
        }

        return $result;
    }

    /**
     * Carga el mapa de escalas indexado por ID de escala.
     *
     * @return array<int, array<int, string>> Mapa [scaleid => items].
     */
    private static function load_scales_map(): array {
        global $DB;
        $scalesmap = [];
        try {
            $scalesrecords = $DB->get_records('scale', null, '', 'id, name, scale');
            foreach ($scalesrecords as $sc) {
                $scalesmap[$sc->id] = array_map('trim', explode(',', $sc->scale));
            }
        } catch (\Exception $e) {
            debugging('Error loading scales in competency_review_repository: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
        return $scalesmap;
    }

    /**
     * Obtiene las competencias directamente asignadas al usuario en competency_usercomp.
     *
     * @param int $userid User ID.
     * @return array<string|int, \stdClass> Registros base de competencias del usuario.
     */
    private static function fetch_base_user_competencies(int $userid): array {
        global $DB;
        $sqlusercomp = "
            SELECT uc.id AS usercompid, uc.status, uc.proficiency, uc.grade, uc.timemodified,
                   c.id AS competencyid, c.shortname, c.idnumber, c.description, c.competencyframeworkid,
                   c.scaleid AS comp_scaleid, c.scaleconfiguration,
                   f.shortname AS frameworkname, f.scaleid AS framework_scaleid
              FROM {competency_usercomp} uc
              JOIN {competency} c ON c.id = uc.competencyid
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
             WHERE uc.userid = :userid
          ORDER BY f.shortname ASC, c.shortname ASC
        ";
        return $DB->get_records_sql($sqlusercomp, ['userid' => $userid]);
    }

    /**
     * Agrega competencias provenientes de planes de aprendizaje que aún no tengan registro en usercomp.
     *
     * @param array $records Registros acumulados.
     * @param int $userid User ID.
     * @return array Registros actualizados.
     */
    private static function merge_plan_competencies(array $records, int $userid): array {
        global $DB;
        if (!self::tables_exist('competency_plan', 'competency_plancomp')) {
            return $records;
        }

        $sqlplancomp = "
            SELECT pc.competencyid,
                   c.id, c.shortname, c.idnumber, c.description, c.competencyframeworkid,
                   c.scaleid AS comp_scaleid, c.scaleconfiguration,
                   f.shortname AS frameworkname, f.scaleid AS framework_scaleid
              FROM {competency_plancomp} pc
              JOIN {competency_plan} p ON p.id = pc.planid
              JOIN {competency} c ON c.id = pc.competencyid
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
             WHERE p.userid = :userid
        ";
        $planrecords = $DB->get_records_sql($sqlplancomp, ['userid' => $userid]);
        return self::merge_missing_competency_records($records, $planrecords, 'plan_');
    }

    /**
     * Agrega competencias vinculadas a cursos matriculados que no estén en la lista.
     *
     * @param array $records Registros acumulados.
     * @param array $enrolledcourseids IDs de cursos matriculados.
     * @return array Registros actualizados.
     */
    private static function merge_course_competencies(array $records, array $enrolledcourseids): array {
        global $DB;
        if (empty($enrolledcourseids) || !self::tables_exist('competency_coursecomp')) {
            return $records;
        }

        [$inecids, $inecparams] = $DB->get_in_or_equal($enrolledcourseids, SQL_PARAMS_NAMED, 'ecid');
        $sqlcoursecomp = "
            SELECT DISTINCT c.id AS competencyid,
                   c.shortname, c.idnumber, c.description, c.competencyframeworkid,
                   c.scaleid AS comp_scaleid, c.scaleconfiguration,
                   f.shortname AS frameworkname, f.scaleid AS framework_scaleid
              FROM {competency_coursecomp} cc
              JOIN {competency} c ON c.id = cc.competencyid
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
             WHERE cc.courseid $inecids
        ";
        $coursecomprecords = $DB->get_records_sql($sqlcoursecomp, $inecparams);
        return self::merge_missing_competency_records($records, $coursecomprecords, 'course_');
    }

    /**
     * Fusiona registros candidatos cuya competencia no exista aún en el arreglo principal.
     *
     * @param array $records Registros acumulados.
     * @param array $candidates Registros candidatos.
     * @param string $keyprefix Prefijo de clave para identificar origen.
     * @return array Registros actualizados.
     */
    private static function merge_missing_competency_records(
        array $records,
        array $candidates,
        string $keyprefix
    ): array {
        $existingcompids = [];
        foreach ($records as $r) {
            $existingcompids[(int)$r->competencyid] = true;
        }
        foreach ($candidates as $cand) {
            $cid = (int)$cand->competencyid;
            if (!isset($existingcompids[$cid])) {
                $existingcompids[$cid] = true;
                $records[$keyprefix . $cid] = self::build_default_competency_record($cand);
            }
        }
        return $records;
    }

    /**
     * Construye un objeto stdClass normalizado con valores iniciales para competencias derivadas.
     *
     * @param \stdClass $row Fila fuente de competencia.
     * @return \stdClass Registro normalizado.
     */
    private static function build_default_competency_record(\stdClass $row): \stdClass {
        $obj = new \stdClass();
        $obj->usercompid = 0;
        $obj->status = 0;
        $obj->proficiency = 0;
        $obj->grade = 0;
        $obj->timemodified = 0;
        $obj->competencyid = (int)$row->competencyid;
        $obj->shortname = (string)$row->shortname;
        $obj->idnumber = (string)$row->idnumber;
        $obj->description = (string)$row->description;
        $obj->competencyframeworkid = (int)$row->competencyframeworkid;
        $obj->comp_scaleid = $row->comp_scaleid;
        $obj->scaleconfiguration = $row->scaleconfiguration;
        $obj->frameworkname = (string)$row->frameworkname;
        $obj->framework_scaleid = $row->framework_scaleid;
        return $obj;
    }

    /**
     * Extrae listas únicas de IDs de competencia y de usercomp desde los registros acumulados.
     *
     * @param array $records Registros de competencia.
     * @return array [$competencyids, $usercompids]
     */
    private static function extract_competency_and_usercomp_ids(array $records): array {
        $competencyids = [];
        $usercompids = [];
        foreach ($records as $r) {
            $competencyids[] = (int)$r->competencyid;
            if (!empty($r->usercompid)) {
                $usercompids[] = (int)$r->usercompid;
            }
        }
        return [
            array_values(array_unique($competencyids)),
            array_values(array_unique($usercompids)),
        ];
    }

    /**
     * Enriquece las competencias con evaluaciones registradas a nivel de curso.
     *
     * @param array $records Registros de competencia.
     * @param int $userid User ID.
     * @param array $competencyids IDs de competencias.
     * @return array Registros enriquecidos.
     */
    private static function enrich_records_from_course_assessments(
        array $records,
        int $userid,
        array $competencyids
    ): array {
        global $DB;
        if (empty($competencyids) || !self::tables_exist('competency_usercompcourse')) {
            return $records;
        }

        [$inucccids, $uccparams] = $DB->get_in_or_equal($competencyids, SQL_PARAMS_NAMED, 'ucccid');
        $uccparams['ucc_userid'] = $userid;
        $uccrecords = $DB->get_records_select(
            'competency_usercompcourse',
            "competencyid $inucccids AND userid = :ucc_userid",
            $uccparams,
            'timemodified DESC',
            'id, competencyid, courseid, proficiency, grade, timemodified'
        );

        [$bestproficiency, $bestgrade] = self::extract_best_ucc_metrics($uccrecords);
        return self::apply_best_ucc_metrics($records, $bestproficiency, $bestgrade);
    }

    /**
     * Extrae la primera evaluación no vacía de competencia y calificación por competencyid.
     *
     * @param array $uccrecords Registros competency_usercompcourse ordenados DESC.
     * @return array [$bestproficiency, $bestgrade]
     */
    private static function extract_best_ucc_metrics(array $uccrecords): array {
        $bestproficiency = [];
        $bestgrade = [];
        foreach ($uccrecords as $ucc) {
            $cid = (int)$ucc->competencyid;
            if (!isset($bestproficiency[$cid]) && !empty($ucc->proficiency)) {
                $bestproficiency[$cid] = (int)$ucc->proficiency;
            }
            if (!isset($bestgrade[$cid]) && !empty($ucc->grade)) {
                $bestgrade[$cid] = (int)$ucc->grade;
            }
        }
        return [$bestproficiency, $bestgrade];
    }

    /**
     * Aplica las métricas de curso sobre registros sin proficiency o grade asignado.
     *
     * @param array $records Registros de competencias.
     * @param array $bestproficiency Mapa [competencyid => proficiency].
     * @param array $bestgrade Mapa [competencyid => grade].
     * @return array Registros actualizados.
     */
    private static function apply_best_ucc_metrics(
        array $records,
        array $bestproficiency,
        array $bestgrade
    ): array {
        foreach ($records as $r) {
            $cid = (int)$r->competencyid;
            if (empty($r->proficiency) && !empty($bestproficiency[$cid])) {
                $r->proficiency = $bestproficiency[$cid];
            }
            if (empty($r->grade) && !empty($bestgrade[$cid])) {
                $r->grade = $bestgrade[$cid];
            }
        }
        return $records;
    }

    /**
     * Carga los cursos vinculados a cada competencia junto con su progreso para el usuario.
     *
     * @param int $userid User ID.
     * @param array $competencyids IDs de competencias.
     * @param array $enrolledcourses Cursos matriculados del usuario.
     * @param array $enrolledcourseids IDs de cursos matriculados.
     * @return array Mapa [competencyid => cursos].
     */
    private static function load_competency_courses_map(
        int $userid,
        array $competencyids,
        array $enrolledcourses,
        array $enrolledcourseids
    ): array {
        global $DB;
        if (empty($competencyids) || !self::tables_exist('competency_coursecomp')) {
            return [];
        }

        $coursesprogress = !empty($enrolledcourses)
            ? course_enrolment_repository::get_user_courses_progress_data($userid, $enrolledcourses)
            : [];
        [$incsql, $incparams] = $DB->get_in_or_equal($competencyids, SQL_PARAMS_NAMED, 'cid');
        $sqlcc = "
            SELECT cc.id, cc.competencyid, c.id AS courseid, c.fullname, c.shortname
              FROM {competency_coursecomp} cc
              JOIN {course} c ON c.id = cc.courseid
             WHERE cc.competencyid $incsql
          ORDER BY c.fullname ASC
        ";
        $ccrecords = $DB->get_records_sql($sqlcc, $incparams);

        $coursesbycomp = [];
        foreach ($ccrecords as $cc) {
            $cid = (int)$cc->competencyid;
            $courseid = (int)$cc->courseid;
            $isenrolled = in_array($courseid, $enrolledcourseids, true) ? 1 : 0;
            $progress = ($isenrolled && isset($coursesprogress[$courseid])) ? (int)$coursesprogress[$courseid] : 0;
            $coursesbycomp[$cid][] = [
                'id'          => $courseid,
                'fullname'    => (string)$cc->fullname,
                'shortname'   => (string)$cc->shortname,
                'is_enrolled' => $isenrolled,
                'progress'    => $progress,
            ];
        }

        return $coursesbycomp;
    }

    /**
     * Carga y formatea las evidencias agrupadas por usercompetencyid.
     *
     * @param array $usercompids IDs de competency_usercomp.
     * @return array Mapa [usercompid => evidencias].
     */
    private static function load_user_evidences_map(array $usercompids): array {
        global $DB;
        if (empty($usercompids) || !self::tables_exist('competency_evidence')) {
            return [];
        }

        [$inesql, $ineparams] = $DB->get_in_or_equal($usercompids, SQL_PARAMS_NAMED, 'evid');
        $sqlev = "
            SELECT e.id, e.usercompetencyid, e.action, e.actionuserid, e.descidentifier,
                   e.note, e.grade, e.url, e.timecreated,
                   u.firstname, u.lastname,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
              FROM {competency_evidence} e
         LEFT JOIN {user} u ON u.id = e.actionuserid
             WHERE e.usercompetencyid $inesql
          ORDER BY e.timecreated DESC
        ";
        $evrecords = $DB->get_records_sql($sqlev, $ineparams);

        $evidencesbyusercomp = [];
        foreach ($evrecords as $ev) {
            $evidencesbyusercomp[$ev->usercompetencyid][] = self::format_user_evidence_row($ev);
        }

        return $evidencesbyusercomp;
    }

    /**
     * Formatea un registro de evidencia de competencia de usuario.
     *
     * @param \stdClass $ev Registro SQL de evidencia.
     * @return array Evidencia formateada.
     */
    private static function format_user_evidence_row(\stdClass $ev): array {
        $action = (int)$ev->action;
        $actionname = isset(self::EVIDENCE_ACTION_LABELS[$action])
            ? self::EVIDENCE_ACTION_LABELS[$action]
            : 'Registro de competencia';
        $authorname = !empty($ev->firstname) ? fullname($ev) : 'Sistema';

        return [
            'id'                 => (int)$ev->id,
            'action'             => $action,
            'actionname'         => $actionname,
            'actionuserfullname' => $authorname,
            'descidentifier'     => (string)$ev->descidentifier,
            'note'               => (string)$ev->note,
            'url'                => self::sanitize_url($ev->url),
            'grade'              => (int)$ev->grade,
            'timecreated'        => (int)$ev->timecreated,
            'timecreated_str'    => userdate($ev->timecreated),
        ];
    }

    /**
     * Obtiene los IDs de competencias pertenecientes a planes ad-hoc personales del usuario.
     *
     * @param int $userid User ID.
     * @return array<int> Lista de competencyid en planes ad-hoc.
     */
    private static function load_adhoc_plan_competency_ids(int $userid): array {
        global $DB;
        if (!self::tables_exist('competency_plan', 'competency_plancomp')) {
            return [];
        }

        $sqladhoc = "
            SELECT DISTINCT pc.competencyid
              FROM {competency_plancomp} pc
              JOIN {competency_plan} p ON p.id = pc.planid
             WHERE p.userid = :userid
               AND (p.templateid IS NULL OR p.templateid = 0)
               AND p.name = :planname
        ";
        $adhocrecords = $DB->get_records_sql($sqladhoc, [
            'userid'   => $userid,
            'planname' => 'Plan de Competencias Personales',
        ]);

        return array_map('intval', array_keys($adhocrecords));
    }

    /**
     * Ensambla la estructura final de una competencia del usuario.
     *
     * @param string $key Clave del registro acumulado.
     * @param \stdClass $r Registro de competencia.
     * @param array $scalesmap Mapa de escalas.
     * @param array $coursesbycomp Mapa de cursos por competencia.
     * @param array $evidencesbyusercomp Mapa de evidencias por usercompid.
     * @param array $adhoccompids IDs de competencias ad-hoc.
     * @return array Elemento formateado de competencia de usuario.
     */
    private static function format_user_competency_item(
        string $key,
        \stdClass $r,
        array $scalesmap,
        array $coursesbycomp,
        array $evidencesbyusercomp,
        array $adhoccompids
    ): array {
        $compid = (int)$r->competencyid;
        $usercompid = (int)$r->usercompid;
        $scaleid = !empty($r->comp_scaleid) ? $r->comp_scaleid : $r->framework_scaleid;
        $gradeval = (int)$r->grade;
        $courses = isset($coursesbycomp[$compid]) ? $coursesbycomp[$compid] : [];
        $evs = ($usercompid > 0 && isset($evidencesbyusercomp[$usercompid])) ? $evidencesbyusercomp[$usercompid] : [];

        return [
            'id'                        => $compid,
            'shortname'                 => (string)$r->shortname,
            'idnumber'                  => (string)$r->idnumber,
            'description'               => (string)$r->description,
            'frameworkid'               => (int)$r->competencyframeworkid,
            'frameworkname'             => (string)$r->frameworkname,
            'proficiency'               => (int)$r->proficiency,
            'status'                    => (int)$r->status,
            'statusname'                => self::resolve_user_competency_status_label((int)$r->proficiency, (int)$r->status),
            'grade'                     => $gradeval,
            'gradename'                 => self::resolve_scale_grade_name($gradeval, $scaleid, $scalesmap),
            'courses'                   => $courses,
            'evidences_count'           => count($evs),
            'evidences'                 => $evs,
            'source'                    => self::resolve_competency_source($key, $compid, $adhoccompids),
            'enrolled_in_linked_course' => self::has_enrolled_linked_course($courses),
        ];
    }

    /**
     * Resuelve el nombre de la calificación dentro del mapa de escalas.
     *
     * @param int $gradeval Valor numérico de calificación.
     * @param mixed $scaleid ID de escala.
     * @param array $scalesmap Mapa de escalas.
     * @return string Nombre de calificación o cadena vacía.
     */
    private static function resolve_scale_grade_name(int $gradeval, $scaleid, array $scalesmap): string {
        if ($gradeval <= 0 || !isset($scalesmap[$scaleid][$gradeval - 1])) {
            return '';
        }
        return $scalesmap[$scaleid][$gradeval - 1];
    }

    /**
     * Resuelve la etiqueta de estado legible para la competencia del usuario.
     *
     * @param int $proficiency Indicador de competencia lograda.
     * @param int $status Estado de revisión.
     * @return string Etiqueta de estado.
     */
    private static function resolve_user_competency_status_label(int $proficiency, int $status): string {
        if ($proficiency === 1) {
            return 'Competente';
        }
        if ($status === 1 || $status === 2) {
            return 'En revisión';
        }
        return 'En progreso';
    }

    /**
     * Determina si el usuario está matriculado en al menos uno de los cursos vinculados.
     *
     * @param array $courses Lista de cursos vinculados.
     * @return int 1 si está matriculado en algún curso, 0 en caso contrario.
     */
    private static function has_enrolled_linked_course(array $courses): int {
        foreach ($courses as $course) {
            if (!empty($course['is_enrolled'])) {
                return 1;
            }
        }
        return 0;
    }

    /**
     * Determina el origen de asignación de la competencia para el usuario.
     *
     * @param string $key Clave del registro acumulado.
     * @param int $compid ID de la competencia.
     * @param array $adhoccompids IDs de competencias en planes ad-hoc.
     * @return string Constante de origen de competencia.
     */
    private static function resolve_competency_source(string $key, int $compid, array $adhoccompids): string {
        if (in_array($compid, $adhoccompids, true)) {
            return competency_repository::SOURCE_ADHOC;
        }
        if (strpos($key, 'course_') === 0) {
            return competency_repository::SOURCE_COURSE;
        }
        return competency_repository::SOURCE_USERCOMP;
    }
}
