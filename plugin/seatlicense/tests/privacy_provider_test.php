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
 * Privacy API provider tests for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense;

use core\context\course as course_context;
use core\context\system as system_context;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use enrol_seatlicense\application\license_activation_usecase;
use enrol_seatlicense\local\service\license_service;
use enrol_seatlicense\privacy\provider;
use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\license_repository;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Unit tests verifying Privacy API metadata, discovery, export, and deletion for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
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
     * Test that get_metadata declares enrol_seatlicense_user and enrol_seatlicense_alloc tables.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $collection = new collection('enrol_seatlicense');
        $result = provider::get_metadata($collection);

        $tables = [];
        foreach ($result->get_collection() as $item) {
            if ($item instanceof database_table) {
                $tables[$item->get_name()] = $item->get_privacy_fields();
            }
        }

        $this->assertArrayHasKey('enrol_seatlicense_user', $tables);
        $this->assertArrayHasKey('enrol_seatlicense_alloc', $tables);
        $this->assertArrayHasKey('userid', $tables['enrol_seatlicense_user']);
        $this->assertArrayHasKey('allocatedby', $tables['enrol_seatlicense_user']);
        $this->assertArrayHasKey('userid', $tables['enrol_seatlicense_alloc']);
        $this->assertArrayHasKey('state', $tables['enrol_seatlicense_alloc']);
    }

    /**
     * Test context discovery and userlist discovery in CONTEXT_SYSTEM.
     *
     * @return void
     */
    public function test_get_contexts_for_userid_and_users_in_context(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $directuser = $gen->create_user();
        $cohortuser = $gen->create_user();
        $unrelateduser = $gen->create_user();
        $cohort = $gen->create_cohort();
        cohort_add_member($cohort->id, $cohortuser->id);

        $created = license_service::create_license([
            'name'        => 'Privacy Discovery License',
            'reference'   => 'PRIV-DISC-01',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 5,
            'courseids'   => [$course->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$directuser->id], (int)$admin->id);
        license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$admin->id);

        $sysctx = system_context::instance();
        $coursectx = course_context::instance((int)$course->id);

        $directcontexts = provider::get_contexts_for_userid((int)$directuser->id)->get_contextids();
        $cohortcontexts = provider::get_contexts_for_userid((int)$cohortuser->id)->get_contextids();
        $unrelatedcontexts = provider::get_contexts_for_userid((int)$unrelateduser->id)->get_contextids();

        $this->assertSame([(int)$sysctx->id], array_map('intval', $directcontexts));
        $this->assertSame([(int)$sysctx->id], array_map('intval', $cohortcontexts));
        $this->assertSame([], $unrelatedcontexts);

        $sysuserlist = new userlist($sysctx, 'enrol_seatlicense');
        provider::get_users_in_context($sysuserlist);
        $foundids = array_map('intval', $sysuserlist->get_userids());

        $this->assertContains((int)$directuser->id, $foundids);
        $this->assertContains((int)$cohortuser->id, $foundids);
        $this->assertNotContains((int)$unrelateduser->id, $foundids);

        $courseuserlist = new userlist($coursectx, 'enrol_seatlicense');
        provider::get_users_in_context($courseuserlist);
        $this->assertSame([], $courseuserlist->get_userids());
    }

    /**
     * Test that export_user_data writes direct bindings and course allocations for a user.
     *
     * @return void
     */
    public function test_export_user_data(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $admin = get_admin();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Privacy Course']);
        $student = $gen->create_user();

        $created = license_service::create_license([
            'name'        => 'Privacy Export License',
            'reference'   => 'PRIV-EXP-01',
            'licensetype' => license_repository::TYPE_REUSABLE,
            'allocations' => 3,
            'courseids'   => [$course->id],
        ], (int)$admin->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student->id], (int)$admin->id);
        license_activation_usecase::confirm_course_access($licenseid, (int)$student->id, (int)$course->id);

        $sysctx = system_context::instance();
        $approved = new approved_contextlist($student, 'enrol_seatlicense', [(int)$sysctx->id]);
        provider::export_user_data($approved);

        $writer = writer::with_context($sysctx);
        $this->assertTrue($writer->has_any_data());

        $pluginname = get_string('pluginname', 'enrol_seatlicense');
        $bindingsdata = $writer->get_data([
            $pluginname,
            get_string('privacy:path:userbindings', 'enrol_seatlicense'),
        ]);
        $allocsdata = $writer->get_data([
            $pluginname,
            get_string('privacy:path:allocations', 'enrol_seatlicense'),
        ]);

        $this->assertIsObject($bindingsdata);
        $this->assertCount(1, $bindingsdata->bindings);
        $this->assertSame($licenseid, $bindingsdata->bindings[0]->licenseid);
        $this->assertSame('Privacy Export License', $bindingsdata->bindings[0]->licensename);
        $this->assertSame('PRIV-EXP-01', $bindingsdata->bindings[0]->reference);
        $this->assertSame((int)$admin->id, $bindingsdata->bindings[0]->allocatedby);

        $this->assertIsObject($allocsdata);
        $this->assertCount(1, $allocsdata->allocations);
        $this->assertSame($licenseid, $allocsdata->allocations[0]->licenseid);
        $this->assertSame((int)$course->id, $allocsdata->allocations[0]->courseid);
        $this->assertSame('Privacy Course', $allocsdata->allocations[0]->coursename);
        $this->assertSame(allocation_repository::SOURCE_USER, $allocsdata->allocations[0]->allocsource);
        $this->assertSame(allocation_repository::STATE_IN_USE, $allocsdata->allocations[0]->state);
    }

    /**
     * Test that delete_data_for_user deletes target user records and anonymizes actor references.
     *
     * @return void
     */
    public function test_delete_data_for_user(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $actor1 = $gen->create_user();
        $actor2 = $gen->create_user();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();
        $course = $gen->create_course();
        $cohort = $gen->create_cohort();

        $created = license_service::create_license([
            'name'        => 'Delete Single License',
            'reference'   => 'PRIV-DEL-1',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 5,
            'courseids'   => [$course->id],
        ], (int)$actor1->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student1->id], (int)$actor1->id);
        license_service::bind('bind', 'users', $licenseid, [$student2->id], (int)$actor2->id);
        license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$actor1->id);

        $sysctx = system_context::instance();

        // Deleting student1 removes only student1 bindings and allocations.
        provider::delete_data_for_user(new approved_contextlist($student1, 'enrol_seatlicense', [(int)$sysctx->id]));
        $this->assert_user_privacy_presence((int)$student1->id, false);
        $this->assert_user_privacy_presence((int)$student2->id, true);

        // Deleting actor1 anonymizes allocatedby and usermodified for actor1 without touching actor2.
        provider::delete_data_for_user(new approved_contextlist($actor1, 'enrol_seatlicense', [(int)$sysctx->id]));
        $this->assert_actor_references($licenseid, (int)$cohort->id, 0, 0);
        $this->assert_direct_binding_actor($licenseid, (int)$student2->id, (int)$actor2->id);
    }

    /**
     * Test that delete_data_for_users removes multiple users and anonymizes actor columns cleanly.
     *
     * @return void
     */
    public function test_delete_data_for_users(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $actor1 = $gen->create_user();
        $actor2 = $gen->create_user();
        $student1 = $gen->create_user();
        $student2 = $gen->create_user();
        $student3 = $gen->create_user();
        $course = $gen->create_course();
        $cohort = $gen->create_cohort();

        $created = license_service::create_license([
            'name'        => 'Delete Batch License',
            'reference'   => 'PRIV-DEL-BATCH',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 5,
            'courseids'   => [$course->id],
        ], (int)$actor1->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student1->id, $student2->id], (int)$actor1->id);
        license_service::bind('bind', 'users', $licenseid, [$student3->id], (int)$actor2->id);
        license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$actor1->id);

        $sysctx = system_context::instance();
        $approvedlist = new approved_userlist(
            $sysctx,
            'enrol_seatlicense',
            [(int)$student1->id, (int)$student2->id, (int)$actor1->id]
        );
        provider::delete_data_for_users($approvedlist);

        $this->assert_user_privacy_presence((int)$student1->id, false);
        $this->assert_user_privacy_presence((int)$student2->id, false);
        $this->assert_user_privacy_presence((int)$student3->id, true);

        $this->assert_actor_references($licenseid, (int)$cohort->id, 0, 0);
        $this->assert_direct_binding_actor($licenseid, (int)$student3->id, (int)$actor2->id);
    }

    /**
     * Test that delete_data_for_all_users_in_context clears user tables and anonymizes actors in CONTEXT_SYSTEM.
     *
     * @return void
     */
    public function test_delete_data_for_all_users_in_context(): void {
        $this->resetAfterTest(true);
        $this->enable_plugin();
        $this->setAdminUser();

        $gen = $this->getDataGenerator();
        $actor = $gen->create_user();
        $student = $gen->create_user();
        $course = $gen->create_course();
        $cohort = $gen->create_cohort();

        $created = license_service::create_license([
            'name'        => 'Delete All License',
            'reference'   => 'PRIV-DEL-ALL',
            'licensetype' => license_repository::TYPE_STANDARD,
            'allocations' => 5,
            'courseids'   => [$course->id],
        ], (int)$actor->id);
        $licenseid = (int)$created['licenseid'];

        license_service::bind('bind', 'users', $licenseid, [$student->id], (int)$actor->id);
        license_service::bind('bind', 'cohorts', $licenseid, [$cohort->id], (int)$actor->id);

        // Non-system contexts must leave data untouched.
        provider::delete_data_for_all_users_in_context(course_context::instance((int)$course->id));
        $this->assert_user_table_counts(1, 1);

        // System context clears user/alloc tables and anonymizes allocatedby and usermodified.
        provider::delete_data_for_all_users_in_context(system_context::instance());
        $this->assert_user_table_counts(0, 0);
        $this->assert_actor_references($licenseid, (int)$cohort->id, 0, 0);
    }

    /**
     * Assert whether a user still has rows in enrol_seatlicense_user and enrol_seatlicense_alloc.
     *
     * @param int $userid User ID.
     * @param bool $expected Expected existence state.
     * @return void
     */
    private function assert_user_privacy_presence(int $userid, bool $expected): void {
        global $DB;

        $this->assertSame($expected, $DB->record_exists('enrol_seatlicense_user', ['userid' => $userid]));
        $this->assertSame($expected, $DB->record_exists('enrol_seatlicense_alloc', ['userid' => $userid]));
    }

    /**
     * Assert row counts for user privacy tables.
     *
     * @param int $expectedusers Expected count in enrol_seatlicense_user.
     * @param int $expectedallocs Expected count in enrol_seatlicense_alloc.
     * @return void
     */
    private function assert_user_table_counts(int $expectedusers, int $expectedallocs): void {
        global $DB;

        $this->assertSame($expectedusers, $DB->count_records('enrol_seatlicense_user'));
        $this->assertSame($expectedallocs, $DB->count_records('enrol_seatlicense_alloc'));
    }

    /**
     * Assert actor reference fields on license and cohort binding rows.
     *
     * @param int $licenseid License ID.
     * @param int $cohortid Cohort ID.
     * @param int $expectedusermodified Expected usermodified value.
     * @param int $expectedcohortactor Expected cohort allocatedby value.
     * @return void
     */
    private function assert_actor_references(
        int $licenseid,
        int $cohortid,
        int $expectedusermodified,
        int $expectedcohortactor
    ): void {
        global $DB;

        $license = license_repository::get_by_id_strict($licenseid);
        $cohortbinding = $DB->get_record(
            'enrol_seatlicense_cohort',
            ['licenseid' => $licenseid, 'cohortid' => $cohortid],
            '*',
            MUST_EXIST
        );
        $this->assertSame($expectedusermodified, (int)$license->usermodified);
        $this->assertSame($expectedcohortactor, (int)$cohortbinding->allocatedby);
    }

    /**
     * Assert allocatedby value on a direct user binding row.
     *
     * @param int $licenseid License ID.
     * @param int $userid Bound user ID.
     * @param int $expectedactor Expected allocatedby value.
     * @return void
     */
    private function assert_direct_binding_actor(int $licenseid, int $userid, int $expectedactor): void {
        global $DB;

        $binding = $DB->get_record(
            'enrol_seatlicense_user',
            ['licenseid' => $licenseid, 'userid' => $userid],
            '*',
            MUST_EXIST
        );
        $this->assertSame($expectedactor, (int)$binding->allocatedby);
    }
}
