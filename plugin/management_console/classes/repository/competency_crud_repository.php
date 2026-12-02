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
 * Competency CRUD repository for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\repository;

/**
 * Repository specializing in CRUD, details, rules and user universe calculations for competencies.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class competency_crud_repository {
    /** @var array<int, string> Labels for competency evidence actions. */
    private const EVIDENCE_ACTION_LABELS = [
        0 => 'Evidencia manual',
        1 => 'Evidencia adjuntada',
        2 => 'Completado en curso',
        3 => 'Revisión / Calificación',
    ];

    /**
     * Obtiene el registro de una competencia con control de existencia.
     *
     * @param int $competencyid ID de la competencia.
     * @param bool $mustexist Si debe arrojar excepción si no existe.
     * @return \stdClass|null Registro de la competencia.
     */
    public static function get_competency_record(int $competencyid, bool $mustexist = true): ?\stdClass {
        global $DB;
        return $DB->get_record('competency', ['id' => $competencyid], '*', $mustexist ? MUST_EXIST : IGNORE_MISSING);
    }

    /**
     * Obtiene una competencia perteneciente a un marco específico o lanza excepción.
     *
     * @param int $competencyid ID de la competencia.
     * @param int $frameworkid ID del marco.
     * @return \stdClass Registro de la competencia.
     */
    private static function get_framework_competency(int $competencyid, int $frameworkid): \stdClass {
        global $DB;
        return $DB->get_record('competency', [
            'id'                    => $competencyid,
            'competencyframeworkid' => $frameworkid,
        ], '*', MUST_EXIST);
    }

    /**
     * Obtiene los campos mínimos de jerarquía (id, parentid) de una competencia.
     *
     * @param int $competencyid ID de la competencia.
     * @return \stdClass|null Registro parcial o null si no existe.
     */
    private static function get_competency_parent_ref(int $competencyid): ?\stdClass {
        global $DB;
        $record = $DB->get_record('competency', ['id' => $competencyid], 'id, parentid');
        return $record ? $record : null;
    }

    /**
     * Actualiza la marca de tiempo de modificación en el marco de competencias.
     *
     * @param int $frameworkid ID del marco.
     * @param int $now Marca de tiempo actual.
     * @return void
     */
    private static function touch_framework_timemodified(int $frameworkid, int $now): void {
        global $DB;
        $DB->set_field('competency_framework', 'timemodified', $now, ['id' => $frameworkid]);
    }

    /**
     * Actualiza el registro de competencia y la marca de tiempo en el marco asociado.
     *
     * @param \stdClass $record Registro de la competencia.
     * @param int $frameworkid ID del marco.
     * @param int $now Marca de tiempo actual.
     */
    private static function save_competency_and_touch(\stdClass $record, int $frameworkid, int $now): void {
        global $DB;
        $DB->update_record('competency', $record);
        self::touch_framework_timemodified($frameworkid, $now);
    }

    /**
     * Devuelve los detalles de una competencia individual y sus subcompetencias hijas.
     *
     * @param int $competencyid Competency ID.
     * @return array|null Competency details or null if not found.
     */
    public static function get_competency_detail(int $competencyid): ?array {
        global $DB;

        $sql = "
            SELECT c.id, c.shortname, c.idnumber, c.description, c.parentid, c.path, c.sortorder,
                   c.ruletype, c.ruleoutcome, c.ruleconfig,
                   c.competencyframeworkid, c.timecreated, c.timemodified,
                   p.shortname AS parentname,
                   f.shortname AS frameworkname, f.idnumber AS frameworkidnumber, f.visible AS frameworkvisible,
                   f.scaleid, COALESCE(s.name, 'Escala estándar') AS scalename
              FROM {competency} c
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
         LEFT JOIN {competency} p ON p.id = c.parentid
         LEFT JOIN {scale} s ON s.id = f.scaleid
             WHERE c.id = :competencyid
        ";

        $record = $DB->get_record_sql($sql, ['competencyid' => $competencyid]);
        if (!$record) {
            return null;
        }

        $children = self::fetch_competency_children($competencyid);
        [$level, $grandparentid, $grandparentname] = self::resolve_hierarchy_context($record);

        return self::format_competency_detail_response($record, $children, $level, $grandparentid, $grandparentname);
    }

    /**
     * Obtiene y mapea las subcompetencias hijas inmediatas con estadísticas agregadas.
     *
     * @param int $competencyid Competency ID.
     * @return array Lista de subcompetencias hijas formateadas.
     */
    private static function fetch_competency_children(int $competencyid): array {
        global $DB;

        $sqlchildren = "
            SELECT c.id, c.shortname, c.idnumber, c.description, c.parentid, c.path, c.sortorder,
                   c.ruletype, c.ruleoutcome, c.timecreated, c.timemodified,
                   COALESCE((SELECT COUNT(cc.id)
                                FROM {competency_coursecomp} cc
                               WHERE cc.competencyid = c.id), 0) AS coursescount,
                   COALESCE((SELECT COUNT(sub.id)
                                FROM {competency} sub
                               WHERE sub.parentid = c.id), 0) AS childrencount,
                   COALESCE((SELECT COUNT(uc.id)
                                FROM {competency_usercomp} uc
                               WHERE uc.competencyid = c.id AND uc.status IN (1, 2)), 0) AS pendingreviewscount
              FROM {competency} c
             WHERE c.parentid = :competencyid
          ORDER BY c.sortorder ASC, c.shortname ASC
        ";
        $childrenrecords = $DB->get_records_sql($sqlchildren, ['competencyid' => $competencyid]);

        $children = [];
        foreach ($childrenrecords as $ch) {
            $children[] = self::map_competency_child_row($ch);
        }
        return $children;
    }

    /**
     * Mapea una fila SQL de subcompetencia hija al formato de salida.
     *
     * @param \stdClass $ch Registro SQL de subcompetencia.
     * @return array Subcompetencia formateada.
     */
    private static function map_competency_child_row(\stdClass $ch): array {
        return [
            'id'                  => (int)$ch->id,
            'shortname'           => (string)$ch->shortname,
            'idnumber'            => (string)$ch->idnumber,
            'description'         => clean_text((string)$ch->description, FORMAT_HTML),
            'parentid'            => (int)$ch->parentid,
            'path'                => (string)$ch->path,
            'sortorder'           => (int)$ch->sortorder,
            'coursescount'        => (int)$ch->coursescount,
            'childrencount'       => (int)$ch->childrencount,
            'ruletype'            => (string)$ch->ruletype,
            'ruleoutcome'         => (int)$ch->ruleoutcome,
            'pendingreviewscount' => (int)$ch->pendingreviewscount,
            'timecreated'         => (int)$ch->timecreated,
            'timemodified'        => (int)$ch->timemodified,
        ];
    }

    /**
     * Calcula la profundidad jerárquica base a partir del path de la competencia.
     *
     * @param string $path Path jerárquico (ej. /0/10/25/).
     * @return int Nivel mínimo 1.
     */
    private static function compute_path_depth(string $path): int {
        $parts = array_diff(explode('/', trim($path, '/')), ['', '0']);
        return max(1, count($parts));
    }

    /**
     * Resuelve el nivel jerárquico y los datos del abuelo cuando existe parentid.
     *
     * @param \stdClass $record Registro principal de competencia.
     * @return array [$level, $grandparentid, $grandparentname]
     */
    private static function resolve_hierarchy_context(\stdClass $record): array {
        global $DB;

        $level = self::compute_path_depth((string)$record->path);
        $grandparentid = 0;
        $grandparentname = '';

        if (empty($record->parentid)) {
            return [$level, $grandparentid, $grandparentname];
        }

        $parentrec = self::get_competency_parent_ref((int)$record->parentid);
        if (!$parentrec || (int)$parentrec->parentid <= 0) {
            return [$level === 1 ? 2 : $level, $grandparentid, $grandparentname];
        }

        $gprec = $DB->get_record('competency', ['id' => $parentrec->parentid], 'id, shortname');
        if ($gprec) {
            $grandparentid = (int)$gprec->id;
            $grandparentname = (string)$gprec->shortname;
        }

        return [3, $grandparentid, $grandparentname];
    }

    /**
     * Construye la respuesta estructurada de detalle de competencia.
     *
     * @param \stdClass $record Registro de competencia.
     * @param array $children Subcompetencias hijas formateadas.
     * @param int $level Nivel jerárquico (1-3).
     * @param int $grandparentid ID del abuelo.
     * @param string $grandparentname Nombre del abuelo.
     * @return array Detalle completo de competencia.
     */
    private static function format_competency_detail_response(
        \stdClass $record,
        array $children,
        int $level,
        int $grandparentid,
        string $grandparentname
    ): array {
        return [
            'id'                    => (int)$record->id,
            'shortname'             => (string)$record->shortname,
            'idnumber'              => (string)$record->idnumber,
            'description'           => clean_text((string)$record->description, FORMAT_HTML),
            'parentid'              => (int)$record->parentid,
            'parentname'            => (string)$record->parentname,
            'level'                 => $level,
            'grandparentid'         => $grandparentid,
            'grandparentname'       => $grandparentname,
            'path'                  => (string)$record->path,
            'sortorder'             => (int)$record->sortorder,
            'ruletype'              => (string)$record->ruletype,
            'ruleoutcome'           => (int)$record->ruleoutcome,
            'ruleconfig'            => (string)$record->ruleconfig,
            'competencyframeworkid' => (int)$record->competencyframeworkid,
            'frameworkname'         => (string)$record->frameworkname,
            'frameworkidnumber'     => (string)$record->frameworkidnumber,
            'frameworkvisible'      => (int)$record->frameworkvisible,
            'scaleid'               => (int)$record->scaleid,
            'scalename'             => (string)$record->scalename,
            'timecreated'           => (int)$record->timecreated,
            'timemodified'          => (int)$record->timemodified,
            'children'              => $children,
            'childrencount'         => count($children),
        ];
    }

    /**
     * Obtiene la escala de calificación asociada al marco de la competencia.
     *
     * @param int $competencyid Competency ID.
     * @return array [$scaleinfo, $scaleitems]
     */
    public static function fetch_competency_scale_info(int $competencyid): array {
        global $DB;
        $scaleinfo = $DB->get_record_sql("
            SELECT s.id, s.name, s.scale
              FROM {competency} c
              JOIN {competency_framework} f ON f.id = c.competencyframeworkid
         LEFT JOIN {scale} s ON s.id = f.scaleid
             WHERE c.id = :cid
        ", ['cid' => $competencyid]);

        $scaleitems = [];
        if (!empty($scaleinfo->scale)) {
            $scaleitems = array_map('trim', explode(',', $scaleinfo->scale));
        }

        return [$scaleinfo, $scaleitems];
    }

    /**
     * Construye el universo tripartito de usuarios vinculados a una competencia.
     *
     * @param int $competencyid Competency ID.
     * @param array $relevantcourseids Relevant course IDs array.
     * @return array [$usercompbyuser, $adhocuserids, $alluserids]
     */
    public static function build_competency_user_universe(int $competencyid, array $relevantcourseids): array {
        global $DB;
        $usercomprecords = $DB->get_records('competency_usercomp', ['competencyid' => $competencyid]);
        $usercompbyuser = [];
        foreach ($usercomprecords as $uc) {
            $usercompbyuser[$uc->userid] = $uc;
        }

        $enrolleduserids = [];
        if (!empty($relevantcourseids)) {
            [$rcsql, $rcparams] = $DB->get_in_or_equal($relevantcourseids, SQL_PARAMS_NAMED, 'rc');
            $enrolleduserids = $DB->get_fieldset_sql("
                SELECT DISTINCT ue.userid
                  FROM {enrol} e
                  JOIN {user_enrolments} ue ON ue.enrolid = e.id
                  JOIN {user} u ON u.id = ue.userid
                 WHERE e.courseid $rcsql AND ue.status = 0 AND u.deleted = 0
            ", $rcparams) ?: [];
        }

        $adhocuserids = [];
        $dbman = $DB->get_manager();
        if ($dbman->table_exists('competency_plan') && $dbman->table_exists('competency_plancomp')) {
            $sqladhoc = "
                SELECT DISTINCT p.userid
                  FROM {competency_plancomp} pc
                  JOIN {competency_plan} p ON p.id = pc.planid
                 WHERE pc.competencyid = :cid
                   AND (p.templateid IS NULL OR p.templateid = 0)
                   AND p.name = :planname
            ";
            $adhocuserids = $DB->get_fieldset_sql($sqladhoc, [
                'cid'      => $competencyid,
                'planname' => 'Plan de Competencias Personales',
            ]) ?: [];
            $adhocuserids = array_map('intval', $adhocuserids);
        }

        $alluserids = array_values(array_unique(array_merge(
            array_keys($usercompbyuser),
            $enrolleduserids,
            $adhocuserids
        )));

        return [$usercompbyuser, $adhocuserids, $alluserids];
    }

    /**
     * Carga y computa el progreso en cursos para los usuarios de la página actual.
     *
     * @param array $pageuserids Array of page user IDs.
     * @param array $allcourseids Array of course IDs.
     * @param int $competencyid Competency ID.
     * @return array Course map for users.
     */
    public static function load_page_users_course_map(array $pageuserids, array $allcourseids, int $competencyid): array {
        global $DB;
        if (empty($allcourseids) || empty($pageuserids)) {
            return [];
        }

        [$puidsql, $puidparams] = $DB->get_in_or_equal($pageuserids, SQL_PARAMS_NAMED, 'puid');
        [$acidsql, $acidparams] = $DB->get_in_or_equal($allcourseids, SQL_PARAMS_NAMED, 'acid');
        $enrparams = array_merge($puidparams, $acidparams);

        $sqlenr = "
            SELECT ue.userid, c.id AS courseid, c.fullname, c.shortname, c.enablecompletion,
                   COALESCE(ccmp.timecompleted, 0) AS timecompleted
              FROM {enrol} e
              JOIN {user_enrolments} ue ON ue.enrolid = e.id
              JOIN {course} c ON c.id = e.courseid
         LEFT JOIN {course_completions} ccmp ON ccmp.userid = ue.userid AND ccmp.course = c.id
             WHERE ue.userid $puidsql AND e.courseid $acidsql AND ue.status = 0
          ORDER BY c.fullname ASC
        ";
        $enrolresults = $DB->get_records_sql($sqlenr, $enrparams);

        $usercoursecmdone = self::fetch_user_course_completion_counts($puidsql, $acidsql, $enrparams);
        $sqlcmtotal = "
            SELECT cm.course, COUNT(cm.id) AS totalcount
              FROM {course_modules} cm
             WHERE cm.course $acidsql AND cm.completion > 0 AND cm.deletioninprogress = 0
          GROUP BY cm.course
        ";
        $cmtotals = $DB->get_records_sql_menu($sqlcmtotal, $acidparams);
        if (!$cmtotals) {
            $cmtotals = [];
        }
        $uccbyusercourse = self::fetch_user_course_competency_map($competencyid, $puidsql, $puidparams);

        $usercoursesmap = [];
        foreach ($enrolresults as $er) {
            $key = $er->userid . '_' . $er->courseid;
            $iscompleted = (int)$er->timecompleted > 0;
            $ucc = isset($uccbyusercourse[$key]) ? $uccbyusercourse[$key] : null;
            $progress = self::calculate_course_progress(
                $iscompleted,
                (int)$er->courseid,
                (int)$er->userid,
                $cmtotals,
                $usercoursecmdone
            );
            $usercoursesmap[$er->userid][] = self::format_user_course_entry($er, $ucc, $progress, $iscompleted);
        }

        return $usercoursesmap;
    }

    /**
     * Obtiene el conteo de módulos completados por usuario y curso.
     *
     * @param string $puidsql Fragmento SQL IN para usuarios.
     * @param string $acidsql Fragmento SQL IN para cursos.
     * @param array $enrparams Parámetros combinados.
     * @return array Mapa ["userid_courseid" => int].
     */
    private static function fetch_user_course_completion_counts(
        string $puidsql,
        string $acidsql,
        array $enrparams
    ): array {
        global $DB;

        $sqlcmdone = "
            SELECT cmc.userid, cm.course, COUNT(DISTINCT cmc.coursemoduleid) AS donecount
              FROM {course_modules_completion} cmc
              JOIN {course_modules} cm ON cm.id = cmc.coursemoduleid
             WHERE cmc.userid $puidsql AND cm.course $acidsql AND cmc.completionstate IN (1, 2)
          GROUP BY cmc.userid, cm.course
        ";
        $cmdones = $DB->get_records_sql($sqlcmdone, $enrparams);

        $usercoursecmdone = [];
        foreach ($cmdones as $cmd) {
            $usercoursecmdone[$cmd->userid . '_' . $cmd->course] = (int)$cmd->donecount;
        }
        return $usercoursecmdone;
    }

    /**
     * Carga las evaluaciones competency_usercompcourse indexadas por usuario y curso.
     *
     * @param int $competencyid ID de la competencia.
     * @param string $puidsql Fragmento SQL IN para usuarios.
     * @param array $puidparams Parámetros de usuarios.
     * @return array Mapa ["userid_courseid" => \stdClass].
     */
    private static function fetch_user_course_competency_map(
        int $competencyid,
        string $puidsql,
        array $puidparams
    ): array {
        global $DB;

        $uccrecords = $DB->get_records_select(
            'competency_usercompcourse',
            "competencyid = :cid AND userid $puidsql",
            array_merge(['cid' => $competencyid], $puidparams)
        );

        $uccbyusercourse = [];
        foreach ($uccrecords as $ucc) {
            $uccbyusercourse[$ucc->userid . '_' . $ucc->courseid] = $ucc;
        }
        return $uccbyusercourse;
    }

    /**
     * Calcula el porcentaje de avance del usuario en un curso vinculado.
     *
     * @param bool $iscompleted Si el curso figura completado.
     * @param int $courseid ID del curso.
     * @param int $userid ID del usuario.
     * @param array $cmtotals Totales de módulos con completado por curso.
     * @param array $usercoursecmdone Módulos completados por usuario y curso.
     * @return int Porcentaje (0-100).
     */
    private static function calculate_course_progress(
        bool $iscompleted,
        int $courseid,
        int $userid,
        array $cmtotals,
        array $usercoursecmdone
    ): int {
        if ($iscompleted) {
            return 100;
        }
        if (empty($cmtotals[$courseid])) {
            return 0;
        }
        $key = $userid . '_' . $courseid;
        $donemods = empty($usercoursecmdone[$key]) ? 0 : (int)$usercoursecmdone[$key];
        return (int)round(($donemods / (int)$cmtotals[$courseid]) * 100);
    }

    /**
     * Formatea una entrada de curso vinculado para un usuario.
     *
     * @param \stdClass $er Registro de matrícula y completado.
     * @param \stdClass|null $ucc Evaluación de competencia en curso.
     * @param int $progress Porcentaje calculado.
     * @param bool $iscompleted Indicador de completado.
     * @return array Entrada formateada de curso.
     */
    private static function format_user_course_entry(
        \stdClass $er,
        ?\stdClass $ucc,
        int $progress,
        bool $iscompleted
    ): array {
        return [
            'courseid'    => (int)$er->courseid,
            'fullname'    => (string)$er->fullname,
            'shortname'   => (string)$er->shortname,
            'completed'   => $iscompleted ? 1 : 0,
            'progress'    => $progress,
            'proficiency' => $ucc ? (int)$ucc->proficiency : 0,
            'grade'       => $ucc ? (int)$ucc->grade : 0,
        ];
    }

    /**
     * Carga y formatea las evidencias de competencias de la página actual.
     *
     * @param array $pageuserids Page user IDs array.
     * @param array $usercompbyuser Map of user competencies by user ID.
     * @param array $scaleitems Scale items array.
     * @return array Evidence map by user.
     */
    public static function load_page_users_evidences(
        array $pageuserids,
        array $usercompbyuser,
        array $scaleitems
    ): array {
        global $DB;
        [$pageusercompids, $usercomptouserid] = self::collect_page_user_comp_mappings($pageuserids, $usercompbyuser);
        if (empty($pageusercompids)) {
            return [];
        }

        [$evsql, $evparams] = $DB->get_in_or_equal($pageusercompids, SQL_PARAMS_NAMED, 'evid');
        $sqlev = "
            SELECT e.id, e.usercompetencyid, e.action, e.actionuserid, e.descidentifier,
                   e.note, e.grade, e.url, e.timecreated,
                   u.firstname, u.lastname,
                   u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename
              FROM {competency_evidence} e
         LEFT JOIN {user} u ON u.id = e.actionuserid
             WHERE e.usercompetencyid $evsql
          ORDER BY e.timecreated DESC
        ";
        $evrecords = $DB->get_records_sql($sqlev, $evparams);

        $evidencesbyuser = [];
        foreach ($evrecords as $ev) {
            $targetuid = isset($usercomptouserid[$ev->usercompetencyid]) ? $usercomptouserid[$ev->usercompetencyid] : 0;
            if ($targetuid > 0) {
                $evidencesbyuser[$targetuid][] = self::map_competency_evidence_row($ev, $scaleitems);
            }
        }

        return $evidencesbyuser;
    }

    /**
     * Recolecta los IDs de usercomp y su mapa inverso hacia userid para los usuarios paginados.
     *
     * @param array $pageuserids IDs de usuarios de la página.
     * @param array $usercompbyuser Mapa [userid => usercomp].
     * @return array [$pageusercompids, $usercomptouserid]
     */
    private static function collect_page_user_comp_mappings(array $pageuserids, array $usercompbyuser): array {
        $pageusercompids = [];
        $usercomptouserid = [];
        foreach ($pageuserids as $puid) {
            if (isset($usercompbyuser[$puid])) {
                $ucid = (int)$usercompbyuser[$puid]->id;
                $pageusercompids[] = $ucid;
                $usercomptouserid[$ucid] = $puid;
            }
        }
        return [$pageusercompids, $usercomptouserid];
    }

    /**
     * Resuelve la etiqueta de texto de la acción de evidencia.
     *
     * @param int $action Código numérico de acción.
     * @return string Etiqueta descriptiva.
     */
    private static function resolve_evidence_action_label(int $action): string {
        if (isset(self::EVIDENCE_ACTION_LABELS[$action])) {
            return self::EVIDENCE_ACTION_LABELS[$action];
        }
        return 'Registro de competencia';
    }

    /**
     * Mapea un registro SQL de evidencia al formato de respuesta del usuario.
     *
     * @param \stdClass $ev Registro de evidencia.
     * @param array $scaleitems Elementos de escala.
     * @return array Evidencia formateada.
     */
    private static function map_competency_evidence_row(\stdClass $ev, array $scaleitems): array {
        $gradeval = (int)$ev->grade;
        $gradename = ($gradeval > 0 && isset($scaleitems[$gradeval - 1])) ? $scaleitems[$gradeval - 1] : '';
        $authorname = !empty($ev->firstname) ? fullname($ev) : 'Sistema Moodle';

        return [
            'id'                 => (int)$ev->id,
            'action'             => (int)$ev->action,
            'actionname'         => self::resolve_evidence_action_label((int)$ev->action),
            'actionuserfullname' => $authorname,
            'descidentifier'     => (string)$ev->descidentifier,
            'note'               => (string)$ev->note,
            'grade'              => $gradeval,
            'gradename'          => $gradename,
            'url'                => competency_review_repository::sanitize_url($ev->url),
            'timecreated'        => (int)$ev->timecreated,
        ];
    }

    /**
     * Carga el recuento de revisiones pendientes de competencias para los usuarios de la página actual.
     *
     * @param array $pageuserids Page user IDs array.
     * @param int $competencyid Competency ID.
     * @param array $childids Child competency IDs array.
     * @return array Pending reviews count map by user ID.
     */
    public static function load_page_users_pending_reviews(array $pageuserids, int $competencyid, array $childids): array {
        global $DB;
        if (empty($pageuserids)) {
            return [];
        }

        $compidstocheck = array_merge([(int)$competencyid], $childids);
        [$chkcsql, $chkcparams] = $DB->get_in_or_equal($compidstocheck, SQL_PARAMS_NAMED, 'chkcomp');
        [$chkusql, $chkuparams] = $DB->get_in_or_equal($pageuserids, SQL_PARAMS_NAMED, 'chku');
        $chkparams = array_merge($chkcparams, $chkuparams);
        $sqlpending = "
            SELECT userid, COUNT(id) AS cnt
              FROM {competency_usercomp}
             WHERE competencyid $chkcsql
               AND userid $chkusql
               AND status IN (1, 2)
          GROUP BY userid
        ";
        try {
            return $DB->get_records_sql_menu($sqlpending, $chkparams) ?: [];
        } catch (\Exception $e) {
            debugging('Error loading pending reviews in competency_crud_repository: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [];
        }
    }

    /**
     * Obtiene los usuarios vinculados a una competencia, junto con cursos, progreso y evidencias.
     *
     * @param int $competencyid Competency ID.
     * @param string $search Search query.
     * @param string $status Filter status.
     * @param int $courseid Course ID.
     * @param int $page Page offset.
     * @param int $perpage Records per page.
     * @param string $sort Sort field.
     * @param string $dir Sort direction.
     * @return array Competency users list and pagination info.
     */
    public static function get_competency_users(
        int $competencyid,
        string $search = '',
        string $status = 'all',
        int $courseid = 0,
        int $page = 0,
        int $perpage = 20,
        string $sort = 'lastname',
        string $dir = 'ASC'
    ): array {
        global $DB;

        [$allcourseids, $relevantcourseids, $childids] =
            competency_course_link_repository::resolve_competency_course_ids($competencyid, $courseid);
        [$scaleinfo, $scaleitems] = self::fetch_competency_scale_info($competencyid);
        [$usercompbyuser, $adhocuserids, $alluserids] = self::build_competency_user_universe($competencyid, $relevantcourseids);

        if (empty($alluserids)) {
            return self::build_competency_users_response(0, $page, $perpage, [], $scaleinfo, $scaleitems);
        }

        [$where, $params] = self::build_competency_users_where($alluserids, $search, $status, $usercompbyuser);
        $totalcount = (int)$DB->count_records_select('user', $where, $params);
        $orderby = self::resolve_competency_users_orderby($sort, $dir);

        $usersrecords = $DB->get_records_select(
            'user',
            $where,
            $params,
            $orderby,
            'id, firstname, lastname, email, picture, imagealt',
            $page * $perpage,
            $perpage
        );

        if (empty($usersrecords)) {
            return self::build_competency_users_response($totalcount, $page, $perpage, [], $scaleinfo, $scaleitems);
        }

        $pageuserids = array_keys($usersrecords);
        $usercoursesmap = self::load_page_users_course_map($pageuserids, $allcourseids, $competencyid);
        $evidencesbyuser = self::load_page_users_evidences($pageuserids, $usercompbyuser, $scaleitems);
        $userpendingmap = self::load_page_users_pending_reviews($pageuserids, $competencyid, $childids);

        $usersoutput = [];
        foreach ($usersrecords as $ur) {
            $uid = (int)$ur->id;
            $pendingoverride = isset($userpendingmap[$uid]) ? (int)$userpendingmap[$uid] : null;
            $usersoutput[] = self::format_competency_user_row(
                $ur,
                isset($usercompbyuser[$uid]) ? $usercompbyuser[$uid] : null,
                isset($usercoursesmap[$uid]) ? $usercoursesmap[$uid] : [],
                isset($evidencesbyuser[$uid]) ? $evidencesbyuser[$uid] : [],
                $scaleitems,
                $pendingoverride,
                in_array($uid, $adhocuserids, true)
            );
        }

        return self::build_competency_users_response($totalcount, $page, $perpage, $usersoutput, $scaleinfo, $scaleitems);
    }

    /**
     * Construye la estructura de respuesta paginada para get_competency_users.
     *
     * @param int $totalcount Conteo total.
     * @param int $page Página actual.
     * @param int $perpage Elementos por página.
     * @param array $users Lista de usuarios formateados.
     * @param mixed $scaleinfo Objeto o false/null de información de escala.
     * @param array $scaleitems Elementos de escala.
     * @return array Estructura estándar de respuesta.
     */
    private static function build_competency_users_response(
        int $totalcount,
        int $page,
        int $perpage,
        array $users,
        $scaleinfo,
        array $scaleitems
    ): array {
        return [
            'totalcount' => $totalcount,
            'page'       => (int)$page,
            'perpage'    => (int)$perpage,
            'users'      => $users,
            'scale'      => [
                'id'    => !empty($scaleinfo->id) ? (int)$scaleinfo->id : 0,
                'name'  => !empty($scaleinfo->name) ? (string)$scaleinfo->name : 'Escala',
                'items' => $scaleitems,
            ],
        ];
    }

    /**
     * Construye las cláusulas WHERE y parámetros SQL para filtrar usuarios de competencia.
     *
     * @param array $alluserids Universo de IDs de usuario.
     * @param string $search Término de búsqueda.
     * @param string $status Filtro de estado.
     * @param array $usercompbyuser Mapa [userid => usercomp].
     * @return array [$where, $params]
     */
    private static function build_competency_users_where(
        array $alluserids,
        string $search,
        string $status,
        array $usercompbyuser
    ): array {
        global $DB;

        [$usql, $params] = $DB->get_in_or_equal($alluserids, SQL_PARAMS_NAMED, 'uid');
        $whereclauses = ["id $usql", "deleted = 0"];

        if (!empty($search)) {
            $like = '%' . $search . '%';
            $whereclauses[] = "(" . $DB->sql_like('firstname', ':s1', false, false) .
                              " OR " . $DB->sql_like('lastname', ':s2', false, false) .
                              " OR " . $DB->sql_like('email', ':s3', false, false) . ")";
            $params['s1'] = $like;
            $params['s2'] = $like;
            $params['s3'] = $like;
        }

        self::apply_competency_users_status_filter($status, $usercompbyuser, $whereclauses, $params);
        return [implode(' AND ', $whereclauses), $params];
    }

    /**
     * Aplica el filtro de estado de competencia sobre las cláusulas WHERE.
     *
     * @param string $status Filtro de estado.
     * @param array $usercompbyuser Mapa [userid => usercomp].
     * @param array $whereclauses Cláusulas acumuladas.
     * @param array $params Parámetros acumulados.
     * @return void
     */
    private static function apply_competency_users_status_filter(
        string $status,
        array $usercompbyuser,
        array &$whereclauses,
        array &$params
    ): void {
        global $DB;

        if ($status === 'proficient') {
            $proficientuids = self::collect_proficient_user_ids($usercompbyuser);
            self::apply_user_id_inclusion_filter($proficientuids, 'prf', $whereclauses, $params);
            return;
        }
        if ($status === 'not_proficient') {
            $proficientuids = self::collect_proficient_user_ids($usercompbyuser);
            if (!empty($proficientuids)) {
                [$npsql, $npparams] = $DB->get_in_or_equal($proficientuids, SQL_PARAMS_NAMED, 'nprf');
                $whereclauses[] = "id NOT $npsql";
                $params = array_merge($params, $npparams);
            }
            return;
        }
        if (in_array($status, ['in_review', 'pending_reviews', 'with_pending'], true)) {
            $reviewuids = self::collect_in_review_user_ids($usercompbyuser);
            self::apply_user_id_inclusion_filter($reviewuids, 'rev', $whereclauses, $params);
        }
    }

    /**
     * Recolecta los IDs de usuarios con proficiency igual a 1.
     *
     * @param array $usercompbyuser Mapa [userid => usercomp].
     * @return array Lista de user IDs.
     */
    private static function collect_proficient_user_ids(array $usercompbyuser): array {
        $proficientuids = [];
        foreach ($usercompbyuser as $uid => $uc) {
            if ((int)$uc->proficiency === 1) {
                $proficientuids[] = $uid;
            }
        }
        return $proficientuids;
    }

    /**
     * Recolecta los IDs de usuarios con revisión pendiente (status 1 o 2).
     *
     * @param array $usercompbyuser Mapa [userid => usercomp].
     * @return array Lista de user IDs.
     */
    private static function collect_in_review_user_ids(array $usercompbyuser): array {
        $reviewuids = [];
        foreach ($usercompbyuser as $uid => $uc) {
            if (in_array((int)$uc->status, [1, 2], true)) {
                $reviewuids[] = $uid;
            }
        }
        return $reviewuids;
    }

    /**
     * Añade una condición SQL IN sobre id o "1 = 0" si la lista está vacía.
     *
     * @param array $uids Lista de IDs de usuario.
     * @param string $prefix Prefijo para parámetros SQL.
     * @param array $whereclauses Cláusulas acumuladas.
     * @param array $params Parámetros acumulados.
     * @return void
     */
    private static function apply_user_id_inclusion_filter(
        array $uids,
        string $prefix,
        array &$whereclauses,
        array &$params
    ): void {
        global $DB;

        if (empty($uids)) {
            $whereclauses[] = "1 = 0";
            return;
        }
        [$sqlin, $inparams] = $DB->get_in_or_equal($uids, SQL_PARAMS_NAMED, $prefix);
        $whereclauses[] = "id $sqlin";
        $params = array_merge($params, $inparams);
    }

    /**
     * Resuelve la cláusula ORDER BY permitida para el listado de usuarios.
     *
     * @param string $sort Campo de ordenamiento.
     * @param string $dir Dirección (ASC/DESC).
     * @return string Expresión ORDER BY segura.
     */
    private static function resolve_competency_users_orderby(string $sort, string $dir): string {
        $orderdir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $sortmap = [
            'firstname' => "firstname $orderdir, lastname $orderdir",
            'fullname'  => "firstname $orderdir, lastname $orderdir",
            'email'     => "email $orderdir",
            'id'        => "id $orderdir",
        ];
        return isset($sortmap[$sort]) ? $sortmap[$sort] : "lastname $orderdir, firstname $orderdir";
    }

    /**
     * Ensambla la fila de salida de un usuario asociado a una competencia.
     *
     * @param \stdClass $ur Registro de usuario.
     * @param \stdClass|null $uc Registro de competency_usercomp.
     * @param array $usercourses Cursos vinculados del usuario.
     * @param array $userevidences Evidencias formateadas del usuario.
     * @param array $scaleitems Elementos de escala.
     * @param int|null $pendingoverride Conteo precalculado de revisiones pendientes.
     * @param bool $isadhoc Si proviene de un plan ad-hoc.
     * @return array Fila formateada de usuario.
     */
    private static function format_competency_user_row(
        \stdClass $ur,
        ?\stdClass $uc,
        array $usercourses,
        array $userevidences,
        array $scaleitems,
        ?int $pendingoverride,
        bool $isadhoc
    ): array {
        $gradeval = $uc ? (int)$uc->grade : 0;
        [$completedcoursescount, $avgprogress] = self::calculate_courses_progress_summary($usercourses);

        return [
            'userid'                => (int)$ur->id,
            'fullname'              => trim(((string)$ur->firstname) . ' ' . ((string)$ur->lastname)),
            'email'                 => (string)$ur->email,
            'usercompid'            => $uc ? (int)$uc->id : 0,
            'status'                => $uc ? (int)$uc->status : 0,
            'pendingreviewscount'   => self::resolve_pending_reviews_count($pendingoverride, $uc),
            'proficiency'           => $uc ? (int)$uc->proficiency : 0,
            'grade'                 => $gradeval,
            'gradename'             => self::resolve_grade_label($gradeval, $scaleitems),
            'courses'               => $usercourses,
            'coursescount'          => count($usercourses),
            'completedcoursescount' => $completedcoursescount,
            'progress'              => $avgprogress,
            'evidencescount'        => count($userevidences),
            'evidences'             => $userevidences,
            'source'                => self::resolve_user_competency_source($isadhoc, $usercourses),
            'is_adhoc'              => $isadhoc ? 1 : 0,
        ];
    }

    /**
     * Calcula el total de cursos completados y el progreso promedio.
     *
     * @param array $usercourses Cursos vinculados del usuario.
     * @return array [$completedcoursescount, $avgprogress]
     */
    private static function calculate_courses_progress_summary(array $usercourses): array {
        if (empty($usercourses)) {
            return [0, 0];
        }

        $completedcoursescount = 0;
        $totalcourseprogress = 0;
        foreach ($usercourses as $ucourse) {
            if ($ucourse['completed'] === 1) {
                $completedcoursescount++;
                $totalcourseprogress += 100;
            } else {
                $totalcourseprogress += $ucourse['progress'];
            }
        }
        return [$completedcoursescount, (int)round($totalcourseprogress / count($usercourses))];
    }

    /**
     * Obtiene la etiqueta de calificación desde la lista de elementos de la escala.
     *
     * @param int $gradeval Valor numérico de calificación.
     * @param array $scaleitems Elementos de escala.
     * @return string Nombre de calificación o cadena vacía.
     */
    private static function resolve_grade_label(int $gradeval, array $scaleitems): string {
        if ($gradeval <= 0 || !isset($scaleitems[$gradeval - 1])) {
            return '';
        }
        return $scaleitems[$gradeval - 1];
    }

    /**
     * Resuelve el número de revisiones pendientes considerando mapa precalculado o estado directo.
     *
     * @param int|null $pendingoverride Conteo desde el mapa de página.
     * @param \stdClass|null $uc Registro de competency_usercomp.
     * @return int Conteo de revisiones pendientes.
     */
    private static function resolve_pending_reviews_count(?int $pendingoverride, ?\stdClass $uc): int {
        if ($pendingoverride !== null) {
            return $pendingoverride;
        }
        if ($uc && in_array((int)$uc->status, [1, 2], true)) {
            return 1;
        }
        return 0;
    }

    /**
     * Determina el origen de vinculación de la competencia para un usuario.
     *
     * @param bool $isadhoc Si proviene de plan ad-hoc.
     * @param array $usercourses Cursos vinculados al usuario.
     * @return string Constante de origen.
     */
    private static function resolve_user_competency_source(bool $isadhoc, array $usercourses): string {
        if ($isadhoc) {
            return competency_repository::SOURCE_ADHOC;
        }
        if (!empty($usercourses)) {
            return competency_repository::SOURCE_COURSE;
        }
        return competency_repository::SOURCE_USERCOMP;
    }

    /**
     * Ejecuta acciones de creación, edición, actualización de reglas y eliminación de competencias.
     *
     * @param string $action create, edit, update_rule, delete.
     * @param int $competencyid Competency ID.
     * @param int $frameworkid Framework ID.
     * @param int $parentid Parent competency ID.
     * @param string $shortname Competency short name.
     * @param string $idnumber ID number.
     * @param string $description Description text.
     * @param string $ruletype Rule type.
     * @param int $ruleoutcome Rule outcome value.
     * @param string $ruleconfig Rule config string.
     * @param int $userid Modifying user ID.
     * @return array Result array.
     */
    public static function competency_action(
        string $action,
        int $competencyid = 0,
        int $frameworkid = 0,
        int $parentid = 0,
        string $shortname = '',
        string $idnumber = '',
        string $description = '',
        string $ruletype = '',
        int $ruleoutcome = 1,
        string $ruleconfig = '',
        int $userid = 0
    ): array {
        $now = time();

        switch ($action) {
            case 'create':
                return self::action_create_competency(
                    $frameworkid,
                    $parentid,
                    $shortname,
                    $idnumber,
                    $description,
                    $ruletype,
                    $ruleoutcome,
                    $ruleconfig,
                    $userid,
                    $now
                );
            case 'edit':
                return self::action_edit_competency(
                    $competencyid,
                    $parentid,
                    $shortname,
                    $idnumber,
                    $description,
                    $ruletype,
                    $ruleoutcome,
                    $ruleconfig,
                    $userid,
                    $now
                );
            case 'update_rule':
                return self::action_update_competency_rule(
                    $competencyid,
                    $ruletype,
                    $ruleoutcome,
                    $ruleconfig,
                    $userid,
                    $now
                );
            case 'delete':
                return self::action_delete_competency($competencyid, $now);
            default:
                return self::action_error('Acción no reconocida: ' . $action);
        }
    }

    /**
     * Construye una respuesta de error estándar para acciones de competencia.
     *
     * @param string $message Mensaje de error.
     * @return array Respuesta de fallo.
     */
    private static function action_error(string $message): array {
        return [
            'success'       => false,
            'message'       => $message,
            'affectedcount' => 0,
        ];
    }

    /**
     * Normaliza una cadena opcional devolviendo null si está vacía tras trim.
     *
     * @param string $value Valor de entrada.
     * @return string|null Cadena recortada o null.
     */
    private static function normalize_optional_string(string $value): ?string {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        return $trimmed;
    }

    /**
     * Ejecuta la acción de creación de una competencia o subcompetencia.
     *
     * @param int $frameworkid ID del marco.
     * @param int $parentid ID del padre.
     * @param string $shortname Nombre corto.
     * @param string $idnumber Identificador externo.
     * @param string $description Descripción HTML.
     * @param string $ruletype Tipo de regla.
     * @param int $ruleoutcome Resultado de regla.
     * @param string $ruleconfig Configuración JSON de regla.
     * @param int $userid Usuario modificador.
     * @param int $now Timestamp actual.
     * @return array Resultado de operación.
     */
    private static function action_create_competency(
        int $frameworkid,
        int $parentid,
        string $shortname,
        string $idnumber,
        string $description,
        string $ruletype,
        int $ruleoutcome,
        string $ruleconfig,
        int $userid,
        int $now
    ): array {
        global $DB;

        if (empty($frameworkid)) {
            return self::action_error('Se requiere el ID del marco para crear la competencia.');
        }
        if (empty(trim($shortname))) {
            return self::action_error('El nombre de la competencia es obligatorio.');
        }

        $framework = $DB->get_record('competency_framework', ['id' => $frameworkid], '*', MUST_EXIST);
        [$parent, $error] = self::validate_create_parent($parentid, (int)$framework->id);
        if ($error !== null) {
            return self::action_error($error);
        }

        $maxsort = (int)$DB->get_field_sql(
            "SELECT MAX(sortorder) FROM {competency} WHERE competencyframeworkid = :fid AND parentid = :pid",
            ['fid' => $framework->id, 'pid' => $parentid]
        );

        $basepath = $parent ? $parent->path : '/0/';
        $record = new \stdClass();
        $record->shortname             = trim($shortname);
        $record->idnumber              = trim($idnumber);
        $record->description           = clean_text($description, FORMAT_HTML);
        $record->descriptionformat     = FORMAT_HTML;
        $record->competencyframeworkid = $framework->id;
        $record->parentid              = $parentid;
        $record->path                  = $basepath;
        $record->sortorder             = $maxsort + 1;
        $record->ruletype              = self::normalize_optional_string($ruletype);
        $record->ruleoutcome           = $ruleoutcome;
        $record->ruleconfig            = self::normalize_optional_string($ruleconfig);
        $record->scaleid               = null;
        $record->scaleconfiguration    = null;
        $record->timecreated           = $now;
        $record->timemodified          = $now;
        $record->usermodified          = $userid;

        $newid = $DB->insert_record('competency', $record);
        $DB->set_field('competency', 'path', $basepath . $newid . '/', ['id' => $newid]);
        self::touch_framework_timemodified((int)$framework->id, $now);

        $createmsg = $parentid > 0
            ? 'Subcompetencia creada exitosamente.'
            : 'Competencia creada exitosamente.';

        return [
            'success'       => true,
            'message'       => $createmsg,
            'affectedcount' => (int)$newid,
        ];
    }

    /**
     * Valida que el padre destino al crear no exceda el límite de 3 niveles de jerarquía.
     *
     * @param int $parentid ID del padre.
     * @param int $frameworkid ID del marco.
     * @return array [?\stdClass $parent, ?string $error]
     */
    private static function validate_create_parent(int $parentid, int $frameworkid): array {
        if ($parentid <= 0) {
            return [null, null];
        }

        $parent = self::get_framework_competency($parentid, $frameworkid);
        if ((int)$parent->parentid > 0) {
            $grandparent = self::get_competency_parent_ref((int)$parent->parentid);
            if ($grandparent && (int)$grandparent->parentid > 0) {
                return [
                    null,
                    'Solo se permiten hasta 3 niveles de jerarquía (competencia principal, ' .
                    'subcompetencia y subcompetencia de tercer nivel).',
                ];
            }
        }

        return [$parent, null];
    }

    /**
     * Ejecuta la acción de edición y posible reubicación jerárquica de una competencia.
     *
     * @param int $competencyid ID de la competencia.
     * @param int $parentid Nuevo parentid.
     * @param string $shortname Nombre corto.
     * @param string $idnumber Identificador externo.
     * @param string $description Descripción HTML.
     * @param string $ruletype Tipo de regla.
     * @param int $ruleoutcome Resultado de regla.
     * @param string $ruleconfig Configuración JSON de regla.
     * @param int $userid Usuario modificador.
     * @param int $now Timestamp actual.
     * @return array Resultado de operación.
     */
    private static function action_edit_competency(
        int $competencyid,
        int $parentid,
        string $shortname,
        string $idnumber,
        string $description,
        string $ruletype,
        int $ruleoutcome,
        string $ruleconfig,
        int $userid,
        int $now
    ): array {
        if (empty($competencyid)) {
            return self::action_error('Se requiere el ID de la competencia a editar.');
        }
        if (empty(trim($shortname))) {
            return self::action_error('El nombre de la competencia es obligatorio.');
        }

        $existing = self::get_competency_record($competencyid);
        $existing->shortname   = trim($shortname);
        $existing->idnumber    = trim($idnumber);
        $existing->description = clean_text($description, FORMAT_HTML);
        $existing->ruletype    = self::normalize_optional_string($ruletype);
        $existing->ruleoutcome = $ruleoutcome;
        $existing->ruleconfig  = self::normalize_optional_string($ruleconfig);

        if ($parentid !== (int)$existing->parentid) {
            [$parent, $error] = self::validate_reparent_target($existing, $parentid);
            if ($error !== null) {
                return self::action_error($error);
            }
            self::apply_reparent_paths($existing, $parentid, $parent);
        }

        $existing->timemodified = $now;
        $existing->usermodified = $userid;
        self::save_competency_and_touch($existing, (int)$existing->competencyframeworkid, $now);

        return [
            'success'       => true,
            'message'       => 'Competencia actualizada exitosamente.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Determina el nivel jerárquico (1-3) de una competencia padre potencial.
     *
     * @param \stdClass $record Registro de competencia padre.
     * @return int Nivel jerárquico.
     */
    private static function resolve_competency_level(\stdClass $record): int {
        $level = self::compute_path_depth((string)$record->path);
        if ($level === 1 && (int)$record->parentid > 0) {
            $level = 2;
            $gp = self::get_competency_parent_ref((int)$record->parentid);
            if ($gp && (int)$gp->parentid > 0) {
                $level = 3;
            }
        }
        return $level;
    }

    /**
     * Valida las reglas de jerarquía y no circularidad al mover una competencia.
     *
     * @param \stdClass $existing Registro actual de competencia.
     * @param int $newparentid Nuevo ID de padre.
     * @return array [?\stdClass $parent, ?string $error]
     */
    private static function validate_reparent_target(\stdClass $existing, int $newparentid): array {
        if ($newparentid === (int)$existing->id) {
            return [null, 'Una competencia no puede ser padre de sí misma.'];
        }
        if ($newparentid <= 0) {
            return [null, null];
        }

        $parent = self::get_framework_competency($newparentid, (int)$existing->competencyframeworkid);
        $limiterror = self::check_reparent_hierarchy_limits($existing, $parent);
        if ($limiterror !== null) {
            return [null, $limiterror];
        }

        if (!empty($parent->path) && strpos($parent->path, $existing->path) === 0) {
            return [null, 'No se puede mover una competencia dentro de sus propias subcompetencias.'];
        }

        return [$parent, null];
    }

    /**
     * Verifica que el movimiento bajo un padre destino respete el límite de 3 niveles.
     *
     * @param \stdClass $existing Competencia a mover.
     * @param \stdClass $parent Padre destino.
     * @return string|null Mensaje de error o null si es válido.
     */
    private static function check_reparent_hierarchy_limits(\stdClass $existing, \stdClass $parent): ?string {
        global $DB;

        $parentlevel = self::resolve_competency_level($parent);
        if ($parentlevel >= 3) {
            return 'Solo se permiten hasta 3 niveles de jerarquía. ' .
                'La competencia de destino ya está en el nivel máximo.';
        }

        $haschildren = $DB->record_exists('competency', ['parentid' => $existing->id]);
        if ($haschildren && $parentlevel >= 2) {
            return 'Esta competencia tiene subcompetencias y no puede moverse ' .
                'al nivel 3 porque excedería el límite de 3 niveles.';
        }

        $hasgrandchildren = $DB->record_exists_sql(
            "SELECT 1 FROM {competency} c1 JOIN {competency} c2 ON c2.parentid = c1.id WHERE c1.parentid = :id",
            ['id' => $existing->id]
        );
        if ($hasgrandchildren && $parentlevel >= 1) {
            return 'Esta competencia tiene subcompetencias de tercer nivel ' .
                'y no puede moverse debajo de otra competencia.';
        }

        return null;
    }

    /**
     * Actualiza parentid y path de la competencia y de todos sus descendientes.
     *
     * @param \stdClass $existing Registro de competencia.
     * @param int $newparentid Nuevo parentid.
     * @param \stdClass|null $parent Registro del padre o null si pasa a raíz.
     * @return void
     */
    private static function apply_reparent_paths(\stdClass $existing, int $newparentid, ?\stdClass $parent): void {
        global $DB;

        $oldpath = $existing->path;
        $newpath = $parent ? ($parent->path . $existing->id . '/') : ('/0/' . $existing->id . '/');
        $existing->parentid = $newparentid;
        $existing->path = $newpath;

        $descendants = $DB->get_records_select(
            'competency',
            'competencyframeworkid = :fid AND path LIKE :pathlike AND id != :id',
            ['fid' => $existing->competencyframeworkid, 'pathlike' => $oldpath . '%', 'id' => $existing->id]
        );
        foreach ($descendants as $desc) {
            $desc->path = $newpath . substr($desc->path, strlen($oldpath));
            $DB->update_record('competency', $desc);
        }
    }

    /**
     * Actualiza únicamente la regla de completado de una competencia existente.
     *
     * @param int $competencyid ID de la competencia.
     * @param string $ruletype Tipo de regla.
     * @param int $ruleoutcome Resultado de regla.
     * @param string $ruleconfig Configuración JSON.
     * @param int $userid Usuario modificador.
     * @param int $now Timestamp actual.
     * @return array Resultado de operación.
     */
    private static function action_update_competency_rule(
        int $competencyid,
        string $ruletype,
        int $ruleoutcome,
        string $ruleconfig,
        int $userid,
        int $now
    ): array {
        if (empty($competencyid)) {
            return self::action_error('Se requiere el ID de la competencia para actualizar la regla.');
        }

        $existing = self::get_competency_record($competencyid);
        $existing->ruletype     = self::normalize_optional_string($ruletype);
        $existing->ruleoutcome  = $ruleoutcome;
        $existing->ruleconfig   = self::normalize_optional_string($ruleconfig);
        $existing->timemodified = $now;
        $existing->usermodified = $userid;

        self::save_competency_and_touch($existing, (int)$existing->competencyframeworkid, $now);

        return [
            'success'       => true,
            'message'       => 'Regla de completado actualizada exitosamente.',
            'affectedcount' => (int)$existing->id,
        ];
    }

    /**
     * Elimina una competencia y todas sus subcompetencias descendientes.
     *
     * @param int $competencyid ID de la competencia.
     * @param int $now Timestamp actual.
     * @return array Resultado de operación.
     */
    private static function action_delete_competency(int $competencyid, int $now): array {
        global $DB;

        if (empty($competencyid)) {
            return self::action_error('Se requiere el ID de la competencia a eliminar.');
        }

        $existing = self::get_competency_record($competencyid);
        $fid = (int)$existing->competencyframeworkid;

        $DB->delete_records_select('competency', 'id = :id OR path LIKE :pathlike', [
            'id'       => $existing->id,
            'pathlike' => '%/' . $existing->id . '/%',
        ]);
        self::touch_framework_timemodified($fid, $now);

        return [
            'success'       => true,
            'message'       => 'Competencia y subcompetencias eliminadas exitosamente.',
            'affectedcount' => 1,
        ];
    }

    /**
     * Delete all competencies belonging to a framework.
     *
     * @param int $frameworkid
     * @return bool
     */
    public static function delete_by_framework(int $frameworkid): bool {
        global $DB;
        $DB->delete_records('competency', ['competencyframeworkid' => $frameworkid]);
        return true;
    }
}
