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
 * Behavioral PHPUnit tests for tool_management_console\external\seat_licenses gateway.
 *
 * @package    tool_management_console
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console;

use advanced_testcase;
use context_system;
use core_external\external_api;
use enrol_seatlicense\application\license_activation_usecase;
use enrol_seatlicense\repository\license_repository;
use PHPUnit\Framework\Attributes\CoversClass;
use tool_management_console\external\seat_licenses;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->libdir . '/completionlib.php');

/**
 * Gateway integration tests covering dependency checks, permissions, license enforcement, and delegation.
 *
 * @package    tool_management_console
 * @category   test
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(seat_licenses::class)]
final class seat_licenses_gateway_test extends advanced_testcase {
    /**
     * Enable enrol_seatlicense plugin in Moodle configuration for test execution.
     *
     * @return void
     */
    private function enable_seatlicense_plugin(): void {
        $enabled = enrol_get_plugins(true);
        $enabled['seatlicense'] = true;
        set_config('enrol_plugins_enabled', implode(',', array_keys($enabled)));
    }

    /**
     * Disable enrol_seatlicense plugin in Moodle configuration for test execution.
     *
     * @return void
     */
    private function disable_seatlicense_plugin(): void {
        $enabled = enrol_get_plugins(true);
        unset($enabled['seatlicense']);
        set_config('enrol_plugins_enabled', implode(',', array_keys($enabled)));
    }

    /**
     * Create a user assigned a custom system role with the requested capabilities.
     *
     * @param string[] $capabilities Capability names to grant at system context.
     * @return \stdClass Created user record.
     */
    private function create_user_with_system_capabilities(array $capabilities): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $syscontext = context_system::instance();

        foreach ($capabilities as $capability) {
            assign_capability($capability, CAP_ALLOW, $roleid, $syscontext->id, true);
        }
        role_assign($roleid, $user->id, $syscontext->id);
        return $user;
    }

    /**
     * Assert that calling a closure throws a required_capability_exception.
     *
     * @param callable $operation Operation expected to fail capability check.
     * @param string $message Failure diagnostic.
     * @return void
     */
    private function assert_requires_capability(callable $operation, string $message): void {
        try {
            $operation();
            $this->fail($message);
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
    }

    /**
     * Verify dependency check reflects enabled and disabled states of enrol_seatlicense.
     *
     * @return void
     */
    public function test_check_dependencies_reports_enabled_and_disabled_states(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $this->enable_seatlicense_plugin();
        $ready = seat_licenses::check_dependencies();
        $cleanready = external_api::clean_returnvalue(seat_licenses::check_dependencies_returns(), $ready);
        $this->assertTrue($cleanready['installed']);
        $this->assertTrue($cleanready['enabled']);
        $this->assertSame([], $cleanready['missing']);

        $this->disable_seatlicense_plugin();
        $disabled = seat_licenses::check_dependencies();
        $cleandisabled = external_api::clean_returnvalue(seat_licenses::check_dependencies_returns(), $disabled);
        $this->assertTrue($cleandisabled['installed']);
        $this->assertFalse($cleandisabled['enabled']);
        $this->assertSame(['enrol_seatlicense'], $cleandisabled['missing']);
    }

    /**
     * Verify capability boundaries for console access, viewreports, config/manage/unenrol, and disabled plugin errors.
     *
     * @return void
     */
    public function test_gateway_requires_capabilities_and_enabled_plugin(): void {
        $this->resetAfterTest(true);
        $this->enable_seatlicense_plugin();
        $this->setAdminUser();

        $created = seat_licenses::license_action('create', 0, 'Perm Check License', 'PERM-01', 0, 5);
        $licenseid = (int)$created['licenseid'];

        // 1. Plain user without tool/management_console:access is blocked everywhere.
        $plainuser = $this->getDataGenerator()->create_user();
        $this->setUser($plainuser);
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::check_dependencies(),
            'Expected required_capability_exception on check_dependencies'
        );
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::get_overview(),
            'Expected required_capability_exception on get_overview'
        );

        // 2. User with only tool/management_console:access cannot view or mutate seat licenses.
        $consoleonly = $this->create_user_with_system_capabilities(['tool/management_console:access']);
        $this->setUser($consoleonly);
        $deps = seat_licenses::check_dependencies();
        $this->assertTrue($deps['enabled']);
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::get_overview(),
            'Expected view capability rejection on get_overview'
        );
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::get_detail($licenseid),
            'Expected view capability rejection on get_detail'
        );
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::license_action('create', 0, 'Blocked', '', 0, 2),
            'Expected config capability rejection on license_action'
        );

        // 3. Read-only reporter can view overview/detail, but cannot mutate or revoke.
        $reporter = $this->create_user_with_system_capabilities([
            'tool/management_console:access',
            'enrol/seatlicense:viewreports',
        ]);
        $this->setUser($reporter);
        $overview = seat_licenses::get_overview();
        $this->assertSame(1, $overview['total']);
        $detail = seat_licenses::get_detail($licenseid);
        $this->assertSame($licenseid, $detail['license']['id']);

        $this->assert_requires_capability(
            static fn(): array => seat_licenses::license_action('update', $licenseid, 'Denied'),
            'Expected config capability rejection on update'
        );
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::bind('bind', 'users', $licenseid, [$plainuser->id]),
            'Expected manage capability rejection on bind'
        );
        $this->assert_requires_capability(
            static fn(): array => seat_licenses::revoke_seat($licenseid, $plainuser->id),
            'Expected unenrol capability rejection on revoke_seat'
        );

        // 4. Disabled plugin throws seatlicense_not_enabled even for admin.
        $this->setAdminUser();
        $this->disable_seatlicense_plugin();
        try {
            seat_licenses::get_overview();
            $this->fail('Expected moodle_exception when enrol_seatlicense is disabled');
        } catch (\moodle_exception $e) {
            $this->assertSame('seatlicense_not_enabled', $e->errorcode);
        }
    }

    /**
     * Verify full gateway lifecycle: create/update -> bind -> overview -> confirm -> detail -> revoke -> delete.
     *
     * @return void
     */
    public function test_full_gateway_lifecycle_action_bind_overview_detail_and_revoke(): void {
        global $CFG;
        $this->resetAfterTest(true);
        $this->enable_seatlicense_plugin();
        $this->setAdminUser();

        $CFG->enablecompletion = 1;
        $gen = $this->getDataGenerator();
        $coursea = $gen->create_course(['fullname' => 'Seat Course Alpha', 'enablecompletion' => 1]);
        $courseb = $gen->create_course(['fullname' => 'Seat Course Beta', 'enablecompletion' => 1]);
        $pagea = $gen->create_module('page', [
            'course'     => $coursea->id,
            'name'       => 'Lesson 1',
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);

        $user1 = $gen->create_user(['firstname' => 'Alice', 'lastname' => 'Holder']);
        $user2 = $gen->create_user(['firstname' => 'Bob', 'lastname' => 'Pending']);
        $cohort = $gen->create_cohort(['name' => 'Gateway Cohort']);
        cohort_add_member($cohort->id, $user2->id);

        // 1. Create reusable license linked to Course A.
        $created = seat_licenses::license_action(
            'create',
            0,
            'Gateway Reusable License',
            'GW-REU-01',
            license_repository::TYPE_REUSABLE,
            5,
            0,
            0,
            30,
            0,
            license_repository::STATUS_ACTIVE,
            [$coursea->id]
        );
        $cleancreated = external_api::clean_returnvalue(seat_licenses::license_action_returns(), $created);
        $this->assertTrue($cleancreated['success']);
        $licenseid = (int)$cleancreated['licenseid'];
        $this->assertGreaterThan(0, $licenseid);

        // 2. Partial update preserves licensetype/reference while increasing allocations.
        $updated = seat_licenses::license_action('update', $licenseid, 'Gateway Reusable Updated', null, -1, 8);
        $cleanupdated = external_api::clean_returnvalue(seat_licenses::license_action_returns(), $updated);
        $this->assertTrue($cleanupdated['success']);
        $this->assertSame($licenseid, $cleanupdated['licenseid']);

        // 3. Bind Course B, User 1 (direct), and Cohort (with User 2).
        $bindcourses = seat_licenses::bind('bind', 'courses', $licenseid, [$courseb->id]);
        $cleanbindc = external_api::clean_returnvalue(seat_licenses::bind_returns(), $bindcourses);
        $this->assertTrue($cleanbindc['success']);
        $this->assertSame(8, $cleanbindc['availableseats']);

        $bindusers = seat_licenses::bind('bind', 'users', $licenseid, [$user1->id]);
        $cleanbindu = external_api::clean_returnvalue(seat_licenses::bind_returns(), $bindusers);
        $this->assertTrue($cleanbindu['success']);
        $this->assertSame(1, $cleanbindu['affectedusers']);
        $this->assertSame(2, $cleanbindu['affectedallocations']);

        $bindcohorts = seat_licenses::bind('bind', 'cohorts', $licenseid, [$cohort->id]);
        $cleanbindch = external_api::clean_returnvalue(seat_licenses::bind_returns(), $bindcohorts);
        $this->assertTrue($cleanbindch['success']);
        $this->assertSame(1, $cleanbindch['affectedusers']);
        $this->assertSame(2, $cleanbindch['affectedallocations']);

        // 4. Overview KPIs reflect 2 pending users and 8 available seats before confirmation.
        $overview = seat_licenses::get_overview(0, 20, 'Gateway Reusable', 1, license_repository::TYPE_REUSABLE);
        $cleanoverview = external_api::clean_returnvalue(seat_licenses::get_overview_returns(), $overview);
        $this->assertSame(1, $cleanoverview['total']);
        $this->assertSame(1, $cleanoverview['kpis']['totallicenses']);
        $this->assertSame(8, $cleanoverview['kpis']['totalseats']);
        $this->assertSame(0, $cleanoverview['kpis']['inuseseats']);
        $this->assertSame(2, $cleanoverview['kpis']['pendingusers']);
        $this->assertSame(8, $cleanoverview['kpis']['availableseats']);
        $this->assertSame('GW-REU-01', $cleanoverview['items'][0]['reference']);

        // 5. User 1 confirms both courses (1 seat total) and completes Course A activity.
        license_activation_usecase::confirm_course_access($licenseid, (int)$user1->id, (int)$coursea->id);
        license_activation_usecase::confirm_course_access($licenseid, (int)$user1->id, (int)$courseb->id);
        $cma = get_coursemodule_from_instance('page', $pagea->id);
        $completion = new \completion_info($coursea);
        $completion->update_state($cma, COMPLETION_COMPLETE, (int)$user1->id);

        // 6. Detail reflects seat holders, nested course progress, and binding lists.
        $detail = seat_licenses::get_detail($licenseid, 0, 20);
        $cleandetail = external_api::clean_returnvalue(seat_licenses::get_detail_returns(), $detail);
        $this->assertSame($licenseid, $cleandetail['license']['id']);
        $this->assertSame(1, $cleandetail['license']['inuseseats']);
        $this->assertSame(1, $cleandetail['license']['pendingusers']);
        $this->assertSame(7, $cleandetail['license']['availableseats']);
        $this->assertCount(2, $cleandetail['courses']);
        $this->assertCount(1, $cleandetail['users']);
        $this->assertCount(1, $cleandetail['cohorts']);
        $this->assertSame(2, $cleandetail['total']);

        $byuserid = [];
        foreach ($cleandetail['seats'] as $holder) {
            $byuserid[$holder['userid']] = $holder;
        }
        $this->assertSame('in_use', $byuserid[$user1->id]['seatstate']);
        $this->assertSame(2, $byuserid[$user1->id]['inusecourses']);
        $this->assertSame(50, $byuserid[$user1->id]['progress']);
        $this->assertCount(2, $byuserid[$user1->id]['courses']);
        $this->assertSame('pending', $byuserid[$user2->id]['seatstate']);
        $this->assertSame('Gateway Cohort', $byuserid[$user2->id]['source']);

        // Filtered detail by seatstate=in_use returns only User 1.
        $inusedetail = seat_licenses::get_detail($licenseid, 0, 20, 'in_use');
        $this->assertSame(1, $inusedetail['total']);
        $this->assertSame((int)$user1->id, $inusedetail['seats'][0]['userid']);

        // 7. Revoke single course keeps seat active; full revoke releases reusable seat.
        $revokesingle = seat_licenses::revoke_seat($licenseid, (int)$user1->id, (int)$coursea->id);
        $cleanrevsingle = external_api::clean_returnvalue(seat_licenses::revoke_seat_returns(), $revokesingle);
        $this->assertTrue($cleanrevsingle['success']);
        $this->assertFalse($cleanrevsingle['releasedseat']);

        $revokefull = seat_licenses::revoke_seat($licenseid, (int)$user1->id, 0);
        $cleanrevfull = external_api::clean_returnvalue(seat_licenses::revoke_seat_returns(), $revokefull);
        $this->assertTrue($cleanrevfull['success']);
        $this->assertTrue($cleanrevfull['releasedseat']);

        $afterrevoke = seat_licenses::get_detail($licenseid);
        $this->assertSame(0, $afterrevoke['license']['inuseseats']);
        $this->assertSame(8, $afterrevoke['license']['availableseats']);

        // 8. Unbind and delete unused license.
        $unbind = seat_licenses::bind('unbind', 'cohorts', $licenseid, [$cohort->id]);
        $this->assertTrue($unbind['success']);

        $unused = seat_licenses::license_action('create', 0, 'Disposable License', 'GW-DEL-01', 0, 2);
        $deleted = seat_licenses::license_action('delete', (int)$unused['licenseid']);
        $cleandeleted = external_api::clean_returnvalue(seat_licenses::license_action_returns(), $deleted);
        $this->assertTrue($cleandeleted['success']);
        $this->assertSame((int)$unused['licenseid'], $cleandeleted['licenseid']);
    }

    /**
     * Verify write endpoints enforce tool_management_console active license validation.
     *
     * @return void
     */
    public function test_gateway_enforces_active_console_license_for_mutations(): void {
        $this->resetAfterTest(true);
        $this->enable_seatlicense_plugin();
        $this->setAdminUser();

        $created = seat_licenses::license_action('create', 0, 'Before Lock License', '', 0, 3);
        $licenseid = (int)$created['licenseid'];
        $user = $this->getDataGenerator()->create_user();

        set_config('license_key', 'TMC-invalid.signature', 'tool_management_console');

        $operations = [
            static fn(): array => seat_licenses::license_action('create', 0, 'Blocked Create', '', 0, 2),
            static fn(): array => seat_licenses::bind('bind', 'users', $licenseid, [$user->id]),
            static fn(): array => seat_licenses::revoke_seat($licenseid, (int)$user->id),
        ];

        foreach ($operations as $op) {
            try {
                $op();
                $this->fail('Expected license_required_for_actions moodle_exception');
            } catch (\moodle_exception $e) {
                $this->assertSame('license_required_for_actions', $e->errorcode);
            }
        }
    }
}
