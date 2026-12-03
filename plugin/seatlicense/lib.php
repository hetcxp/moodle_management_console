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
 * Seat license enrolment plugin core library.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Enrolment plugin implementing explicit per-course confirmation with single-seat licensing.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrol_seatlicense_plugin extends \enrol_plugin {
    /**
     * Does this plugin assign protected roles that cannot be manually altered?
     *
     * @return bool True because role assignments are managed by this plugin.
     */
    #[\Override]
    public function roles_protected(): bool {
        return true;
    }

    /**
     * Does this plugin allow manual enrolments via the standard manual enrol UI?
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool Always false; learners confirm allocated seats explicitly.
     */
    #[\Override]
    public function allow_enrol(\stdClass $instance): bool {
        return false;
    }

    /**
     * Does this plugin allow manual unenrolment of users?
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool Always false to prevent destructive deletion of grades and completion data.
     */
    #[\Override]
    public function allow_unenrol(\stdClass $instance): bool {
        return false;
    }

    /**
     * Does this plugin allow manual status/date adjustments in user_enrolments?
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool True so managers with enrol/seatlicense:manage can edit enrolment status/dates.
     */
    #[\Override]
    public function allow_manage(\stdClass $instance): bool {
        return true;
    }

    /**
     * Does this plugin display an "Enrol me in this course" link to the current user?
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool True when instance is enabled and user has an eligible allocation for the course.
     */
    #[\Override]
    public function show_enrolme_link(\stdClass $instance): bool {
        global $USER;

        if ((int)$instance->status !== ENROL_INSTANCE_ENABLED) {
            return false;
        }
        if (!isloggedin() || isguestuser()) {
            return false;
        }

        $eligible = allocation_repository::find_eligible_for_user_course(
            (int)$USER->id,
            (int)$instance->courseid
        );
        return !empty($eligible);
    }

    /**
     * Indicate support for the standard Moodle instance editing UI.
     *
     * @return bool Always true.
     */
    #[\Override]
    public function use_standard_editing_ui(): bool {
        return true;
    }

    /**
     * Determine whether a new seatlicense instance can be added to the course.
     *
     * @param int $courseid Course ID.
     * @return bool True if user has config capability and no instance exists yet.
     */
    #[\Override]
    public function can_add_instance($courseid): bool {
        $courseid = (int)$courseid;
        $context = \context_course::instance($courseid, MUST_EXIST);

        $hasperms = has_capability('moodle/course:enrolconfig', $context)
            && has_capability('enrol/seatlicense:config', $context);
        if (!$hasperms) {
            return false;
        }

        return $this->get_course_instance($courseid) === null;
    }

    /**
     * Determine whether an instance can be deleted via standard UI.
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool True if current user holds enrol/seatlicense:config.
     */
    #[\Override]
    public function can_delete_instance($instance): bool {
        $context = \context_course::instance((int)$instance->courseid);
        return has_capability('enrol/seatlicense:config', $context);
    }

    /**
     * Determine whether an instance can be hidden/shown via standard UI.
     *
     * @param \stdClass $instance Course enrol instance.
     * @return bool True if current user holds enrol/seatlicense:config.
     */
    #[\Override]
    public function can_hide_show_instance($instance): bool {
        $context = \context_course::instance((int)$instance->courseid);
        return has_capability('enrol/seatlicense:config', $context);
    }

    /**
     * Add form elements to the standard add/edit instance form.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param \MoodleQuickForm $mform Moodle form builder.
     * @param \context $context Course context.
     * @return void
     */
    #[\Override]
    public function edit_instance_form($instance, \MoodleQuickForm $mform, $context): void {
        $nameattribs = ['size' => '20', 'maxlength' => '255'];
        $mform->addElement('text', 'name', get_string('custominstancename', 'enrol'), $nameattribs);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'server');

        $statusoptions = $this->get_status_options();
        $mform->addElement('select', 'status', get_string('status', 'enrol_seatlicense'), $statusoptions);
        $mform->setDefault('status', $this->resolve_default_status());

        $currentrole = !empty($instance->id) ? (int)$instance->roleid : $this->resolve_default_roleid();
        $roles = get_default_enrol_roles($context, $currentrole > 0 ? $currentrole : null);
        $mform->addElement('select', 'roleid', get_string('defaultrole', 'enrol_seatlicense'), $roles);
        $mform->setDefault('roleid', $currentrole);
    }

    /**
     * Validate data submitted through the standard instance editing form.
     *
     * @param array $data Submitted form data.
     * @param array $files Uploaded files.
     * @param \stdClass $instance Existing instance data.
     * @param \context $context Course context.
     * @return array Validation errors keyed by element name.
     */
    #[\Override]
    public function edit_instance_validation($data, $files, $instance, $context): array {
        $errors = [];

        if (isset($data['name']) && \core_text::strlen((string)$data['name']) > 255) {
            $errors['name'] = get_string('err_maxlength', 'form', 255);
        }

        $currentrole = !empty($instance->roleid) ? (int)$instance->roleid : null;
        $validroles = array_keys(get_default_enrol_roles($context, $currentrole));
        $validstatus = array_keys($this->get_status_options());

        $tovalidate = [
            'name'   => PARAM_TEXT,
            'status' => $validstatus,
            'roleid' => $validroles,
        ];
        $typeerrors = $this->validate_param_types($data, $tovalidate);

        return array_merge($errors, $typeerrors);
    }

    /**
     * Add a new seatlicense enrol instance with global default settings (at most one per course).
     *
     * @param \stdClass $course Course record.
     * @param array|null $fields Optional instance field overrides.
     * @return int|null Instance ID or null if one already exists.
     */
    #[\Override]
    public function add_instance($course, ?array $fields = null): ?int {
        if ($this->get_course_instance((int)$course->id) !== null) {
            return null;
        }

        return (int)parent::add_instance($course, $fields);
    }

    /**
     * Add a default seatlicense enrolment instance to a course.
     *
     * @param \stdClass $course Course record.
     * @return int|null Instance ID or null if creation is skipped.
     */
    #[\Override]
    public function add_default_instance($course): ?int {
        $fields = [
            'status' => $this->resolve_default_status(),
            'roleid' => $this->resolve_default_roleid(),
        ];

        return $this->add_instance($course, $fields);
    }

    /**
     * Fetch the existing seatlicense enrolment instance for a course without mutating state.
     *
     * @param int $courseid Course ID.
     * @return \stdClass|null Enrol instance record or null if none exists.
     */
    public function get_course_instance(int $courseid): ?\stdClass {
        global $DB;

        if ($courseid <= 0) {
            return null;
        }

        $instances = $DB->get_records(
            'enrol',
            ['enrol' => 'seatlicense', 'courseid' => $courseid],
            'id ASC'
        );
        if (empty($instances)) {
            return null;
        }

        return reset($instances);
    }

    /**
     * Ensure an enabled seatlicense enrolment instance exists on the given course.
     *
     * @param int $courseid Course ID.
     * @return \stdClass Enabled enrol instance record.
     */
    public function ensure_course_instance(int $courseid): \stdClass {
        global $DB;

        if ($courseid <= 0) {
            throw new \moodle_exception('error_coursenotfound', 'enrol_seatlicense');
        }

        $instance = $this->get_course_instance($courseid);
        if ($instance === null) {
            $course = get_course($courseid);
            $instanceid = $this->add_default_instance($course);
            if (empty($instanceid)) {
                $instance = $this->get_course_instance($courseid);
                if ($instance === null) {
                    throw new \moodle_exception('error_coursenotfound', 'enrol_seatlicense');
                }
            } else {
                $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
            }
        }

        if ((int)$instance->status === ENROL_INSTANCE_DISABLED) {
            $this->update_status($instance, ENROL_INSTANCE_ENABLED);
            $instance->status = ENROL_INSTANCE_ENABLED;
        }

        return $instance;
    }

    /**
     * Activate or reactivate a user enrolment non-destructively and ensure role assignment.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param int $userid User ID.
     * @param int $timestart Enrolment start timestamp.
     * @param int $timeend Enrolment expiry timestamp (0 for unlimited).
     * @return int The user_enrolments.id record ID.
     */
    public function activate_user_enrolment(
        \stdClass $instance,
        int $userid,
        int $timestart,
        int $timeend
    ): int {
        $roleid = !empty($instance->roleid) ? (int)$instance->roleid : $this->resolve_default_roleid();
        $existing = $this->get_user_enrolment_record((int)$instance->id, $userid);

        if ($existing !== null) {
            $this->update_user_enrol($instance, $userid, ENROL_USER_ACTIVE, $timestart, $timeend);
            if ($roleid > 0) {
                $context = \context_course::instance((int)$instance->courseid, MUST_EXIST);
                role_assign($roleid, $userid, $context->id, 'enrol_seatlicense', (int)$instance->id);
            }
            return (int)$existing->id;
        }

        $this->enrol_user(
            $instance,
            $userid,
            $roleid > 0 ? $roleid : null,
            $timestart,
            $timeend,
            ENROL_USER_ACTIVE
        );

        $created = $this->get_user_enrolment_record((int)$instance->id, $userid);
        return $created !== null ? (int)$created->id : 0;
    }

    /**
     * Suspend a user's course enrolment non-destructively (never deletes grades or progress).
     *
     * @param \stdClass $instance Enrol instance record.
     * @param int $userid User ID.
     * @return void
     */
    public function suspend_user_enrolment(\stdClass $instance, int $userid): void {
        $this->update_user_enrol($instance, $userid, ENROL_USER_SUSPENDED);
    }

    /**
     * Atomically validate and confirm a pending course allocation under single-seat accounting.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param int $userid Confirming user ID.
     * @param int $allocid Pending allocation ID.
     * @return bool True on successful confirmation.
     */
    public function confirm_allocation_access(\stdClass $instance, int $userid, int $allocid): bool {
        global $DB;

        $this->assert_confirmation_inputs($instance, $userid, $allocid);

        $transaction = $DB->start_delegated_transaction();
        try {
            $allocation = $this->require_eligible_allocation($allocid, $userid, (int)$instance->courseid);
            $license = license_repository::get_by_id((int)$allocation->licenseid);
            $now = time();
            $this->validate_license_window($license, $now);

            $licenseid = (int)$license->id;
            $this->ensure_seat_capacity($license, $userid);

            $seatstart = allocation_repository::get_user_seat_start_time($licenseid, $userid) ?: $now;
            $timeexpires = $this->compute_seat_expiry($license, $seatstart);
            if ($timeexpires > 0 && $timeexpires < $now) {
                throw new \moodle_exception('licenseexpired', 'enrol_seatlicense');
            }

            $ueid = $this->activate_user_enrolment($instance, $userid, $now, $timeexpires);
            allocation_repository::mark_in_use($allocid, $ueid, $now, $timeexpires, $now);

            $transaction->allow_commit();
            return true;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
            return false;
        }
    }

    /**
     * Validate preconditions for confirming a seat allocation access request.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param int $userid Confirming user ID.
     * @param int $allocid Pending allocation ID.
     * @return void
     */
    private function assert_confirmation_inputs(\stdClass $instance, int $userid, int $allocid): void {
        if ($userid <= 0 || $allocid <= 0 || (int)$instance->courseid <= 0) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }
        if ((int)$instance->status !== ENROL_INSTANCE_ENABLED) {
            throw new \moodle_exception('enrolnotpermitted', 'enrol_seatlicense');
        }
    }

    /**
     * Render explicit license confirmation card or handle confirmation POST on enrol/index.php.
     *
     * @param \stdClass $instance Course enrol instance.
     * @return string Rendered HTML card or empty string.
     */
    #[\Override]
    public function enrol_page_hook(\stdClass $instance): string {
        global $OUTPUT, $USER;

        if (!isloggedin() || isguestuser()) {
            return '';
        }
        if ((int)$instance->status !== ENROL_INSTANCE_ENABLED) {
            return '';
        }

        $userid = (int)$USER->id;
        $ue = $this->get_user_enrolment_record((int)$instance->id, $userid);
        if ($ue !== null && (int)$ue->status === ENROL_USER_ACTIVE) {
            return '';
        }

        $this->handle_confirmation_post($instance, $userid);

        $eligible = allocation_repository::find_eligible_for_user_course($userid, (int)$instance->courseid);
        $contextdata = $this->build_enrol_card_context($instance, $userid, $ue, $eligible);

        return $OUTPUT->render_from_template('enrol_seatlicense/confirm_license_card', $contextdata);
    }

    /**
     * Process POST confirmation submission if present and redirect into the course.
     *
     * @param \stdClass $instance Course enrol instance.
     * @param int $userid Current user ID.
     * @return void
     */
    private function handle_confirmation_post(\stdClass $instance, int $userid): void {
        $confirm = optional_param('seatlicense_confirm', 0, PARAM_BOOL);
        $allocid = optional_param('seatlicense_allocid', 0, PARAM_INT);
        if (!$confirm || $allocid <= 0) {
            return;
        }

        require_sesskey();
        $this->confirm_allocation_access($instance, $userid, $allocid);

        $courseurl = new \moodle_url('/course/view.php', ['id' => (int)$instance->courseid]);
        redirect(
            $courseurl,
            get_string('seatconfirmed', 'enrol_seatlicense'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    /**
     * Validate that an allocation belongs to the user/course and is in allocated state.
     *
     * @param int $allocid Allocation ID.
     * @param int $userid User ID.
     * @param int $courseid Course ID.
     * @return \stdClass Valid allocation record.
     */
    private function require_eligible_allocation(int $allocid, int $userid, int $courseid): \stdClass {
        $allocation = allocation_repository::get_by_id($allocid);
        if ($allocation === null) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }
        if ((int)$allocation->userid !== $userid || (int)$allocation->courseid !== $courseid) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }
        if ($allocation->state !== allocation_repository::STATE_ALLOCATED) {
            throw new \moodle_exception('nolicenseassigned', 'enrol_seatlicense');
        }

        return $allocation;
    }

    /**
     * Validate parent license status and activation/cutoff window.
     *
     * @param \stdClass|null $license License record.
     * @param int $now Current Unix timestamp.
     * @return void
     */
    private function validate_license_window(?\stdClass $license, int $now): void {
        $errorcode = $this->resolve_license_window_error($license, $now);
        if ($errorcode !== null) {
            throw new \moodle_exception($errorcode, 'enrol_seatlicense');
        }
    }

    /**
     * Resolve license status/date error code or return null when valid.
     *
     * @param \stdClass|null $license License record.
     * @param int $now Current Unix timestamp.
     * @return string|null Error identifier or null if valid.
     */
    private function resolve_license_window_error(?\stdClass $license, int $now): ?string {
        if ($license === null || (int)$license->status !== license_repository::STATUS_ACTIVE) {
            return 'licenseinactive';
        }
        if ((int)$license->validfrom > 0 && (int)$license->validfrom > $now) {
            return 'licensenotyetvalid';
        }

        return $this->resolve_license_expiry_error($license, $now);
    }

    /**
     * Check whether activation or cutoff deadlines have passed.
     *
     * @param \stdClass $license License or enriched allocation record.
     * @param int $now Current Unix timestamp.
     * @return string|null 'licenseexpired' or null if within deadline.
     */
    private function resolve_license_expiry_error(\stdClass $license, int $now): ?string {
        if ((int)$license->expiresafter > 0 && (int)$license->expiresafter < $now) {
            return 'licenseexpired';
        }
        if ((int)$license->cutoffdate > 0 && (int)$license->cutoffdate < $now) {
            return 'licenseexpired';
        }

        return null;
    }

    /**
     * Enforce single-seat-per-user capacity (0 extra seats if user already holds/consumed a seat).
     *
     * @param \stdClass $license License record.
     * @param int $userid User ID.
     * @return void
     */
    private function ensure_seat_capacity(\stdClass $license, int $userid): void {
        $licenseid = (int)$license->id;
        $licensetype = (int)$license->licensetype;

        if (allocation_repository::user_has_active_or_consumed_seat($licenseid, $userid, $licensetype)) {
            return;
        }

        $metrics = license_repository::get_license_seat_metrics($licenseid);
        if ((int)$metrics['availableseats'] <= 0) {
            throw new \moodle_exception('noseatsavailable', 'enrol_seatlicense');
        }
    }

    /**
     * Compute coherent seat expiration timestamp from seat start, validlengthdays, and cutoffdate.
     *
     * @param \stdClass $license License record (or enriched allocation row).
     * @param int $seatstart Earliest seat activation timestamp.
     * @return int Expiration Unix timestamp or 0 if unlimited.
     */
    private function compute_seat_expiry(\stdClass $license, int $seatstart): int {
        $lengthdays = (int)$license->validlengthdays;
        $cutoff = (int)$license->cutoffdate;
        $durationend = $lengthdays > 0 ? $seatstart + ($lengthdays * DAYSECS) : 0;

        if ($durationend > 0 && $cutoff > 0) {
            return min($durationend, $cutoff);
        }
        if ($durationend > 0) {
            return $durationend;
        }

        return $cutoff > 0 ? $cutoff : 0;
    }

    /**
     * Build template context array for enrol_seatlicense/confirm_license_card.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param int $userid Current user ID.
     * @param \stdClass|null $ue Existing user_enrolments row if any.
     * @param array $eligible Eligible allocation records from allocation_repository.
     * @return array Template context data.
     */
    private function build_enrol_card_context(
        \stdClass $instance,
        int $userid,
        ?\stdClass $ue,
        array $eligible
    ): array {
        if (empty($eligible)) {
            $suspended = ($ue !== null && (int)$ue->status === ENROL_USER_SUSPENDED);
            $warning = $suspended
                ? get_string('licenseexpired', 'enrol_seatlicense')
                : get_string('nolicenseassigned', 'enrol_seatlicense');

            return $this->format_card_context($instance, null, [
                'confirmable' => false,
                'warning'     => $warning,
                'hasseat'     => false,
                'timeexpires' => 0,
            ]);
        }

        $now = time();
        $selectedalloc = $eligible[0];
        $selectedeval = $this->evaluate_candidate_eligibility($selectedalloc, $userid, $now);

        if (!$selectedeval['confirmable']) {
            foreach ($eligible as $candidate) {
                $eval = $this->evaluate_candidate_eligibility($candidate, $userid, $now);
                if ($eval['confirmable']) {
                    $selectedalloc = $candidate;
                    $selectedeval = $eval;
                    break;
                }
            }
        }

        return $this->format_card_context($instance, $selectedalloc, $selectedeval);
    }

    /**
     * Evaluate whether a pending allocation candidate can be confirmed right now.
     *
     * @param \stdClass $candidate Enriched allocation record.
     * @param int $userid Current user ID.
     * @param int $now Current Unix timestamp.
     * @return array Evaluation map with keys confirmable, warning, hasseat, timeexpires.
     */
    private function evaluate_candidate_eligibility(\stdClass $candidate, int $userid, int $now): array {
        if ((int)$candidate->validfrom > 0 && (int)$candidate->validfrom > $now) {
            return $this->card_eval_failure(
                get_string('licensenotyetvalid', 'enrol_seatlicense')
                . ' (' . userdate((int)$candidate->validfrom) . ')'
            );
        }

        $expiryerror = $this->resolve_license_expiry_error($candidate, $now);
        if ($expiryerror !== null) {
            return $this->card_eval_failure(get_string($expiryerror, 'enrol_seatlicense'));
        }

        $licenseid = (int)$candidate->licenseid;
        $seatstart = allocation_repository::get_user_seat_start_time($licenseid, $userid) ?: $now;
        $timeexpires = $this->compute_seat_expiry($candidate, $seatstart);
        if ($timeexpires > 0 && $timeexpires < $now) {
            return $this->card_eval_failure(get_string('licenseexpired', 'enrol_seatlicense'));
        }

        return $this->evaluate_seat_availability($candidate, $userid, $timeexpires);
    }

    /**
     * Verify per-user seat availability for a candidate allocation.
     *
     * @param \stdClass $candidate Enriched allocation record.
     * @param int $userid Current user ID.
     * @param int $timeexpires Computed seat expiration timestamp.
     * @return array Eligibility evaluation map.
     */
    private function evaluate_seat_availability(\stdClass $candidate, int $userid, int $timeexpires): array {
        $licenseid = (int)$candidate->licenseid;
        $hasseat = allocation_repository::user_has_active_or_consumed_seat(
            $licenseid,
            $userid,
            (int)$candidate->licensetype
        );
        if (!$hasseat) {
            $metrics = license_repository::get_license_seat_metrics($licenseid);
            if ((int)$metrics['availableseats'] <= 0) {
                return $this->card_eval_failure(get_string('noseatsavailable', 'enrol_seatlicense'));
            }
        }

        return [
            'confirmable' => true,
            'warning'     => '',
            'hasseat'     => $hasseat,
            'timeexpires' => $timeexpires,
        ];
    }

    /**
     * Build failure evaluation payload for confirm_license_card rendering.
     *
     * @param string $warning Localized warning message.
     * @return array Evaluation failure map.
     */
    private function card_eval_failure(string $warning): array {
        return [
            'confirmable' => false,
            'warning'     => $warning,
            'hasseat'     => false,
            'timeexpires' => 0,
        ];
    }

    /**
     * Format template context for enrol_seatlicense/confirm_license_card.
     *
     * @param \stdClass $instance Enrol instance record.
     * @param \stdClass|null $alloc Selected allocation record or null.
     * @param array $eval Eligibility evaluation map.
     * @return array Mustache template context.
     */
    private function format_card_context(\stdClass $instance, ?\stdClass $alloc, array $eval): array {
        global $PAGE;

        $courseid = (int)$instance->courseid;
        $context = \context_course::instance($courseid);
        $licensename = $alloc !== null
            ? format_string((string)$alloc->licensename, true, ['context' => $context])
            : '';
        $timeexpires = (int)$eval['timeexpires'];
        $courseurl = (new \moodle_url('/course/view.php', ['id' => $courseid]))->out(false);
        $actionurl = $PAGE->has_set_url()
            ? $PAGE->url->out(false)
            : (new \moodle_url('/enrol/index.php', ['id' => $courseid]))->out(false);

        return [
            'instanceid'       => (int)$instance->id,
            'courseid'         => $courseid,
            'canconfirm'       => (bool)$eval['confirmable'],
            'warningmessage'   => (string)$eval['warning'],
            'licensename'      => $licensename,
            'licensenamelabel' => $licensename !== ''
                ? get_string('confirmuse_licensename', 'enrol_seatlicense', $licensename)
                : '',
            'hasvaliduntil'    => $timeexpires > 0,
            'validuntillabel'  => $timeexpires > 0
                ? get_string('confirmuse_validuntil', 'enrol_seatlicense', userdate($timeexpires))
                : '',
            'hasexistingseat'  => (bool)$eval['hasseat'],
            'existingseatinfo' => get_string('confirmuse_existingseat', 'enrol_seatlicense'),
            'isreusable'       => $alloc !== null
                && (int)$alloc->licensetype === license_repository::TYPE_REUSABLE,
            'reusableinfo'     => get_string('confirmuse_reusableinfo', 'enrol_seatlicense'),
            'title'            => get_string('confirmuse_title', 'enrol_seatlicense'),
            'description'      => get_string('confirmuse_desc', 'enrol_seatlicense'),
            'buttonlabel'      => get_string('confirmuse_button', 'enrol_seatlicense'),
            'actionurl'        => $actionurl,
            'courseurl'        => $courseurl,
            'sesskey'          => sesskey(),
            'allocid'          => $alloc !== null ? (int)$alloc->id : 0,
        ];
    }

    /**
     * Fetch a single user_enrolments record for an enrol instance and user.
     *
     * @param int $enrolid Enrol instance ID.
     * @param int $userid User ID.
     * @return \stdClass|null User enrolment record or null.
     */
    private function get_user_enrolment_record(int $enrolid, int $userid): ?\stdClass {
        global $DB;

        if ($enrolid <= 0 || $userid <= 0) {
            return null;
        }

        $sql = 'SELECT id, status, timestart, timeend
                  FROM {user_enrolments}
                 WHERE enrolid = :enrolid AND userid = :userid';
        $record = $DB->get_record_sql($sql, ['enrolid' => $enrolid, 'userid' => $userid]);
        return $record ? $record : null;
    }

    /**
     * Return valid enable/disable options for instance forms.
     *
     * @return array Status choices map.
     */
    private function get_status_options(): array {
        return [
            ENROL_INSTANCE_ENABLED  => get_string('yes'),
            ENROL_INSTANCE_DISABLED => get_string('no'),
        ];
    }

    /**
     * Resolve default enabled/disabled status for new course instances.
     *
     * @return int ENROL_INSTANCE_ENABLED or ENROL_INSTANCE_DISABLED.
     */
    private function resolve_default_status(): int {
        $configured = $this->get_config('status');
        if ($configured === null || $configured === '') {
            return ENROL_INSTANCE_ENABLED;
        }

        return (int)$configured === ENROL_INSTANCE_DISABLED
            ? ENROL_INSTANCE_DISABLED
            : ENROL_INSTANCE_ENABLED;
    }

    /**
     * Resolve default learner role ID from plugin config with student archetype fallback.
     *
     * @return int Role ID or 0 if unavailable.
     */
    private function resolve_default_roleid(): int {
        $configured = (int)$this->get_config('roleid', 0);
        if ($configured > 0) {
            return $configured;
        }

        $studentroles = get_archetype_roles('student');
        $student = reset($studentroles);
        return $student ? (int)$student->id : 0;
    }
}
