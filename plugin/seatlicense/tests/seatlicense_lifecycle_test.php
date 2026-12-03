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
 * Behavioral lifecycle tests for enrol_seatlicense use cases, services, observers, and tasks.
 *
 * @package    enrol_seatlicense
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense;

use enrol_seatlicense\application\license_activation_usecase;
use enrol_seatlicense\application\license_binding_usecase;
use enrol_seatlicense\application\license_crud_usecase;
use enrol_seatlicense\local\service\license_service;
use enrol_seatlicense\observer\membership_observer;
use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;
use enrol_seatlicense\task\sync_expirations_task;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * End-to-end behavioral tests verifying seat license invariants in Moodle.
 *
 * @package    enrol_seatlicense
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(license_crud_usecase::class)]
#[CoversClass(license_binding_usecase::class)]
#[CoversClass(license_activation_usecase::class)]
#[CoversClass(license_service::class)]
#[CoversClass(membership_observer::class)]
#[CoversClass(sync_expirations_task::class)]
final class seatlicense_lifecycle_test extends \advanced_testcase {
    /**
     * Enable enrol_seatlicense plugin in Moodle configuration for tests.
     *
     * @return void
     */
    protected function enable_plugin(): void {
        $enabled = enrol_get_plugins(true);
        $enabled['seatlicense'] = true;
        set_config('enrol_plugins_enabled', implode(',', array_keys($enabled)));
    }

    /**
     * Test bidirectional propagation across courses, direct users, and cohorts.
     *
     * @return void
     */
    public function test_bidirectional_binding_propagation(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $coursec = $gen->create_course();
        $user1 = $gen->create_user();
        $user2 = $gen->create_user();
        $cohort = $gen->create_cohort();
        cohort_add_member($cohort->id, $user2->id);

        $created = license_service::create_license([
            'name'        => 'Bidirectional License',
            'reference'   => 'BIDIR-001',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 5,
            'courseids'   => [$coursea->id],
        ], (int)$admin->id);

        $this->assertTrue($created['success']);
        $licenseid = (int)$created['licenseid'];

        $plugin = enrol_get_plugin('seatlicense');
        $this->assertInstanceOf(\enrol_seatlicense_plugin::class, $plugin);
        $instancea = $plugin->get_course_instance((int)$coursea->id);
        $this->assertNotNull($instancea);
        $this->assertSame(ENROL_INSTANCE_ENABLED, (int)$instancea->status);

        $binduserres = license_service::bind('bind', 'users', $licenseid, [$user1->id], (int)$admin->id);
        $this->assertTrue($binduserres['success']);
        $this->assertSame(1, $binduserres['affectedusers']);
        $this->assertSame(1, $binduserres['affectedallocations']);

        $bindcohortres = license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$admin->id);
        $this->assertTrue($bindcohortres['success']);
        $this->assertSame(1, $bindcohortres['affectedusers']);
        $this->assertSame(1, $bindcohortres['affectedallocations']);

        $alloc1a = allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id);
        $alloc2a = allocation_repository::get_by_key($licenseid, (int)$user2->id, (int)$coursea->id);
        $this->assertNotNull($alloc1a);
        $this->assertNotNull($alloc2a);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc1a->state);
        $this->assertSame(allocation_repository::SOURCE_USER, $alloc1a->allocsource);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc2a->state);
        $this->assertSame(allocation_repository::SOURCE_COHORT, $alloc2a->allocsource);
        $this->assertSame((int)$cohort->id, (int)$alloc2a->cohortid);

        // Adding a new course propagates pending allocations to existing direct users and cohorts.
        $bindcourseres = license_service::bind('bind', 'courses', $licenseid, [$courseb->id], (int)$admin->id);
        $this->assertTrue($bindcourseres['success']);
        $this->assertSame(2, $bindcourseres['affectedusers']);
        $this->assertSame(2, $bindcourseres['affectedallocations']);
        $this->assertSame(5, $bindcourseres['availableseats']);

        $alloc1b = allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$courseb->id);
        $alloc2b = allocation_repository::get_by_key($licenseid, (int)$user2->id, (int)$courseb->id);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc1b->state);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc2b->state);

        // Unbinding course B revokes only course B pending rows.
        $unbindcourseres = license_service::bind('unbind', 'courses', $licenseid, [$courseb->id], (int)$admin->id);
        $this->assertTrue($unbindcourseres['success']);
        $this->assertSame(2, $unbindcourseres['affectedallocations']);
        $this->assertSame(
            allocation_repository::STATE_REVOKED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$courseb->id)->state
        );
        $this->assertSame(
            allocation_repository::STATE_ALLOCATED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id)->state
        );

        // Direct user precedence over cohort on new courses and detail/overview facade queries.
        cohort_add_member($cohort->id, $user1->id);
        license_service::bind('bind', 'courses', $licenseid, [$coursec->id], (int)$admin->id);
        $alloc1c = allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursec->id);
        $this->assertSame(allocation_repository::SOURCE_USER, $alloc1c->allocsource);
        $this->assertNull($alloc1c->cohortid);

        // Removing direct user binding preserves eligibility if user still belongs to linked cohort.
        $unbinduser1 = license_service::bind('unbind', 'users', $licenseid, [$user1->id], (int)$admin->id);
        $this->assertSame(0, $unbinduser1['affectedallocations']);
        $this->assertSame(
            allocation_repository::STATE_ALLOCATED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id)->state
        );

        // Unbinding the cohort revokes pending rows for members with no remaining binding path.
        $unbindcohort = license_service::bind('unbind', 'cohorts', $licenseid, [$cohort->id], (int)$admin->id);
        $this->assertSame(2, $unbindcohort['affectedusers']);
        $this->assertSame(4, $unbindcohort['affectedallocations']);
        $this->assertSame(
            allocation_repository::STATE_REVOKED,
            allocation_repository::get_by_key($licenseid, (int)$user2->id, (int)$coursea->id)->state
        );

        $overview = license_service::get_overview(0, 20, 'Bidirectional', -1, -1, 0, 0);
        $this->assertSame(1, $overview['total']);
        $this->assertCount(1, $overview['items']);
        $this->assertSame(5, $overview['kpis']['totalseats']);

        $detail = license_service::get_detail($licenseid, 0, 20, '', 0, 0, '', '');
        $this->assertSame($licenseid, $detail['license']->id);
        $this->assertCount(2, $detail['courses']);
        $this->assertCount(0, $detail['users']);
        $this->assertCount(0, $detail['cohorts']);
    }

    /**
     * Test reactive cohort membership observer provisioning and revocation rules.
     *
     * @return void
     */
    public function test_cohort_membership_observer_reactive_sync(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $user1 = $gen->create_user();
        $user2 = $gen->create_user();
        $cohort1 = $gen->create_cohort();
        $cohort2 = $gen->create_cohort();

        $created = license_service::create_license([
            'name'        => 'Observer License',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 10,
            'courseids'   => [$coursea->id, $courseb->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'cohorts', $licenseid, [$cohort1->id, $cohort2->id], (int)$admin->id);
        license_service::bind('bind', 'users', $licenseid, [$user2->id], (int)$admin->id);

        // Adding user1 to cohort1 triggers observer to provision pending rows for all linked courses.
        cohort_add_member($cohort1->id, $user1->id);
        $alloc1a = allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id);
        $alloc1b = allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$courseb->id);
        $this->assertNotNull($alloc1a);
        $this->assertNotNull($alloc1b);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc1a->state);
        $this->assertSame(allocation_repository::STATE_ALLOCATED, $alloc1b->state);
        $this->assertSame(allocation_repository::SOURCE_COHORT, $alloc1a->allocsource);
        $this->assertSame((int)$cohort1->id, (int)$alloc1a->cohortid);

        // Removing user1 from cohort1 without direct or alternate cohort revokes pending rows.
        cohort_remove_member($cohort1->id, $user1->id);
        $this->assertSame(
            allocation_repository::STATE_REVOKED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id)->state
        );
        $this->assertSame(
            allocation_repository::STATE_REVOKED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$courseb->id)->state
        );

        // Adding and removing user2 from cohort1 keeps pending rows because user2 has direct binding.
        cohort_add_member($cohort1->id, $user2->id);
        cohort_remove_member($cohort1->id, $user2->id);
        $this->assertSame(
            allocation_repository::STATE_ALLOCATED,
            allocation_repository::get_by_key($licenseid, (int)$user2->id, (int)$coursea->id)->state
        );

        // Alternate cohort also preserves eligibility when removed from cohort1.
        cohort_add_member($cohort1->id, $user1->id);
        cohort_add_member($cohort2->id, $user1->id);
        cohort_remove_member($cohort1->id, $user1->id);
        $this->assertSame(
            allocation_repository::STATE_ALLOCATED,
            allocation_repository::get_by_key($licenseid, (int)$user1->id, (int)$coursea->id)->state
        );
    }

    /**
     * Test that binding users or cohorts grants zero immediate course access before explicit confirmation.
     *
     * @return void
     */
    public function test_zero_immediate_access_before_explicit_confirmation(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();
        $cohort = $gen->create_cohort();
        cohort_add_member($cohort->id, $student2->id);

        $created = license_service::create_license([
            'name'        => 'Deferred Access License',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 2,
            'courseids'   => [$coursea->id, $courseb->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student1->id], (int)$admin->id);
        license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$admin->id);

        $this->assert_user_enrolment_count((int)$student1->id, 0);
        $this->assert_user_enrolment_count((int)$student2->id, 0);

        $this->setUser($student1);
        $this->assertCount(0, enrol_get_my_courses());

        $plugin = enrol_get_plugin('seatlicense');
        $instancea = $plugin->get_course_instance((int)$coursea->id);
        $this->assertTrue($plugin->show_enrolme_link($instancea));

        $this->setUser($student2);
        $this->assertCount(0, enrol_get_my_courses());

        $metrics = license_repository::get_license_seat_metrics($licenseid);
        $this->assertSame(0, $metrics['inuseseats']);
        $this->assertSame(2, $metrics['pendingusers']);
        $this->assertSame(2, $metrics['availableseats']);
    }

    /**
     * Test single-seat-per-user accounting across multiple linked courses.
     *
     * @return void
     */
    public function test_single_seat_per_unique_user_across_multiple_courses(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();

        $created = license_service::create_license([
            'name'        => 'Single Seat Multi Course',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 1,
            'courseids'   => [$coursea->id, $courseb->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student1->id, $student2->id], (int)$admin->id);

        // Student 1 confirms Course A -> consumes the single seat; Course B remains hidden.
        $res1a = license_activation_usecase::confirm_course_access($licenseid, (int)$student1->id, (int)$coursea->id);
        $this->assertTrue($res1a['success']);
        $this->assertSame(0, $res1a['availableseats']);

        $this->setUser($student1);
        $mycourses = enrol_get_my_courses();
        $this->assertCount(1, $mycourses);
        $this->assertTrue(array_key_exists((int)$coursea->id, $mycourses));
        $this->assertFalse(array_key_exists((int)$courseb->id, $mycourses));

        // Student 1 confirms Course B -> succeeds consuming 0 extra seats.
        $res1b = license_activation_usecase::confirm_course_access($licenseid, (int)$student1->id, (int)$courseb->id);
        $this->assertTrue($res1b['success']);
        $this->assertSame(0, $res1b['availableseats']);

        $mycoursesafter = enrol_get_my_courses();
        $this->assertCount(2, $mycoursesafter);
        $this->assertTrue(array_key_exists((int)$coursea->id, $mycoursesafter));
        $this->assertTrue(array_key_exists((int)$courseb->id, $mycoursesafter));

        $metrics = license_repository::get_license_seat_metrics($licenseid);
        $this->assertSame(1, $metrics['inuseseats']);
        $this->assertSame(1, $metrics['consumedseats']);
        $this->assertSame(0, $metrics['availableseats']);

        // Student 2 fails with noseatsavailable when trying to confirm Course A.
        try {
            license_activation_usecase::confirm_course_access($licenseid, (int)$student2->id, (int)$coursea->id);
            $this->fail('Expected moodle_exception noseatsavailable was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertSame('noseatsavailable', $e->errorcode);
        }

        $this->assert_user_enrolment_count((int)$student2->id, 0);
    }

    /**
     * Test Standard vs Reusable revocation and non-destructive expiration suspension.
     *
     * @return void
     */
    public function test_standard_vs_reusable_revocation_and_nondestructive_expiration(): void {
        global $DB;

        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course();
        $courseb = $gen->create_course();
        $coursec = $gen->create_course();
        $coursed = $gen->create_course();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();

        // Standard license blocks revocation while in_use and blocks deletion.
        $stdcreated = license_service::create_license([
            'name'        => 'Standard License',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 1,
            'courseids'   => [$coursea->id],
        ], (int)$admin->id);
        $stdid = (int)$stdcreated['licenseid'];
        license_service::bind('bind', 'users', $stdid, [$student1->id], (int)$admin->id);
        license_activation_usecase::confirm_course_access($stdid, (int)$student1->id, (int)$coursea->id);

        try {
            license_service::revoke_seat($stdid, (int)$student1->id, (int)$coursea->id);
            $this->fail('Expected cannotrevokestandardinuse on single-course Standard revoke.');
        } catch (\moodle_exception $e) {
            $this->assertSame('cannotrevokestandardinuse', $e->errorcode);
        }

        try {
            license_service::revoke_seat($stdid, (int)$student1->id, 0);
            $this->fail('Expected cannotrevokestandardinuse on full Standard seat revoke.');
        } catch (\moodle_exception $e) {
            $this->assertSame('cannotrevokestandardinuse', $e->errorcode);
        }

        try {
            license_service::delete_license($stdid);
            $this->fail('Expected licenseinuse on Standard license delete.');
        } catch (\moodle_exception $e) {
            $this->assertSame('licenseinuse', $e->errorcode);
        }

        // Reusable license allows non-destructive revocation and seat release for another student.
        $reucreated = license_service::create_license([
            'name'        => 'Reusable License',
            'licensetype' => license_repository::TYPE_REUSABLE,
            'allocations' => 1,
            'courseids'   => [$coursea->id, $courseb->id],
        ], (int)$admin->id);
        $reuid = (int)$reucreated['licenseid'];
        license_service::bind('bind', 'users', $reuid, [$student1->id, $student2->id], (int)$admin->id);

        license_activation_usecase::confirm_course_access($reuid, (int)$student1->id, (int)$coursea->id);
        license_activation_usecase::confirm_course_access($reuid, (int)$student1->id, (int)$courseb->id);

        $allocreua = allocation_repository::get_by_key($reuid, (int)$student1->id, (int)$coursea->id);
        $allocreub = allocation_repository::get_by_key($reuid, (int)$student1->id, (int)$courseb->id);
        $ueidbeforea = (int)$allocreua->userenrolmentid;
        $ueidbeforeb = (int)$allocreub->userenrolmentid;

        $gradeitema = \grade_item::fetch_course_item((int)$coursea->id);
        $this->assertTrue($gradeitema->update_final_grade((int)$student1->id, 91.5, 'test'));

        // Revoking only course A keeps seat occupied because course B is still in_use.
        $revokepartial = license_service::revoke_seat($reuid, (int)$student1->id, (int)$coursea->id);
        $this->assertTrue($revokepartial['success']);
        $this->assertFalse($revokepartial['releasedseat']);
        $ueaftera = $DB->get_record('user_enrolments', ['id' => $ueidbeforea], '*', MUST_EXIST);
        $this->assertSame(ENROL_USER_SUSPENDED, (int)$ueaftera->status);
        $preservedgrade = \grade_grade::fetch(['itemid' => $gradeitema->id, 'userid' => (int)$student1->id]);
        $this->assertNotFalse($preservedgrade);
        $this->assertSame(91.5, (float)$preservedgrade->finalgrade);
        $this->assertTrue($DB->record_exists('role_assignments', [
            'contextid' => \context_course::instance((int)$coursea->id)->id,
            'userid'    => (int)$student1->id,
            'component' => 'enrol_seatlicense',
        ]));

        // Revoking the full seat suspends remaining active course B without deleting enrolment data.
        $revokefull = license_service::revoke_seat($reuid, (int)$student1->id, 0);
        $this->assertTrue($revokefull['success']);
        $this->assertTrue($revokefull['releasedseat']);
        $ueafterb = $DB->get_record('user_enrolments', ['id' => $ueidbeforeb], '*', MUST_EXIST);
        $this->assertSame(ENROL_USER_SUSPENDED, (int)$ueafterb->status);

        $reumetrics = license_repository::get_license_seat_metrics($reuid);
        $this->assertSame(1, $reumetrics['availableseats']);

        // Student 2 can now confirm on the released seat.
        $confirm2 = license_activation_usecase::confirm_course_access($reuid, (int)$student2->id, (int)$coursea->id);
        $this->assertTrue($confirm2['success']);
        $this->assertSame(0, $confirm2['availableseats']);

        // Non-destructive expiration task suspends enrolments on cutoff while preserving user_enrolments.
        $stdexp = license_service::create_license([
            'name'        => 'Expiring Standard',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 1,
            'courseids'   => [$coursec->id],
        ], (int)$admin->id);
        $stdexpid = (int)$stdexp['licenseid'];

        $reuexp = license_service::create_license([
            'name'        => 'Expiring Reusable',
            'licensetype' => license_repository::TYPE_REUSABLE,
            'allocations' => 1,
            'courseids'   => [$coursed->id],
        ], (int)$admin->id);
        $reuexpid = (int)$reuexp['licenseid'];

        license_service::bind('bind', 'users', $stdexpid, [$student1->id], (int)$admin->id);
        license_service::bind('bind', 'users', $reuexpid, [$student1->id], (int)$admin->id);
        license_activation_usecase::confirm_course_access($stdexpid, (int)$student1->id, (int)$coursec->id);
        license_activation_usecase::confirm_course_access($reuexpid, (int)$student1->id, (int)$coursed->id);

        $uecid = (int)allocation_repository::get_by_key($stdexpid, (int)$student1->id, (int)$coursec->id)->userenrolmentid;
        $uedid = (int)allocation_repository::get_by_key($reuexpid, (int)$student1->id, (int)$coursed->id)->userenrolmentid;

        $pastcutoff = time() - 60;
        license_service::update_license($stdexpid, ['cutoffdate' => $pastcutoff], (int)$admin->id);
        license_service::update_license($reuexpid, ['cutoffdate' => $pastcutoff], (int)$admin->id);

        (new sync_expirations_task())->execute();

        $uec = $DB->get_record('user_enrolments', ['id' => $uecid], '*', MUST_EXIST);
        $ued = $DB->get_record('user_enrolments', ['id' => $uedid], '*', MUST_EXIST);
        $this->assertSame(ENROL_USER_SUSPENDED, (int)$uec->status);
        $this->assertSame(ENROL_USER_SUSPENDED, (int)$ued->status);

        $this->setUser($student1);
        $student1courses = enrol_get_my_courses();
        $this->assertFalse(array_key_exists((int)$coursec->id, $student1courses));
        $this->assertFalse(array_key_exists((int)$coursed->id, $student1courses));

        $stdexpmetrics = license_repository::get_license_seat_metrics($stdexpid);
        $this->assertSame(1, $stdexpmetrics['expiredseats']);
        $this->assertSame(0, $stdexpmetrics['availableseats']);

        $reuexpmetrics = license_repository::get_license_seat_metrics($reuexpid);
        $this->assertSame(1, $reuexpmetrics['expiredseats']);
        $this->assertSame(1, $reuexpmetrics['availableseats']);
    }

    /**
     * Test CRUD validation boundaries and clean deletion of unused licenses.
     *
     * @return void
     */
    public function test_crud_validations_and_unused_license_deletion(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_user();

        $this->assert_validation_throws(['name' => '   ', 'allocations' => 1], (int)$admin->id);
        $this->assert_validation_throws(['name' => 'Bad Type', 'licensetype' => 9, 'allocations' => 1], (int)$admin->id);
        $this->assert_validation_throws(['name' => 'Zero Seats', 'allocations' => 0], (int)$admin->id);
        $this->assert_validation_throws([
            'name'         => 'Bad Window',
            'allocations'  => 2,
            'validfrom'    => 2000,
            'expiresafter' => 1000,
        ], (int)$admin->id);

        $created = license_service::create_license([
            'name'        => 'Deletable License',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 3,
            'courseids'   => [$course->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student->id], (int)$admin->id);

        $deleted = license_service::delete_license($licenseid);
        $this->assertTrue($deleted['success']);
        $this->assertNull(license_repository::get_by_id($licenseid));
        $this->assertCount(0, binding_repository::get_linked_course_ids($licenseid));
        $this->assertCount(0, binding_repository::get_linked_user_ids($licenseid));
    }

    /**
     * Assert that creating a license with invalid payload raises moodle_exception.
     *
     * @param array $payload Invalid creation payload.
     * @param int $actorid Acting user ID.
     * @return void
     */
    private function assert_validation_throws(array $payload, int $actorid): void {
        try {
            license_service::create_license($payload, $actorid);
            $this->fail('Expected moodle_exception was not thrown.');
        } catch (\moodle_exception $e) {
            $this->assertNotSame('', $e->errorcode);
        }
    }

    /**
     * Assert the exact number of Moodle user_enrolments records for a user.
     *
     * @param int $userid User ID.
     * @param int $expected Expected record count.
     * @return void
     */
    private function assert_user_enrolment_count(int $userid, int $expected): void {
        global $DB;

        $this->assertSame($expected, $DB->count_records('user_enrolments', ['userid' => $userid]));
    }
}
