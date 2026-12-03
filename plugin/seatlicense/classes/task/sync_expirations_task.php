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
 * Scheduled task suspending expired seat license enrolments non-destructively.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\task;

use enrol_seatlicense\repository\allocation_repository;

/**
 * Scheduled task processing expired active and pending seat license allocations.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_expirations_task extends \core\task\scheduled_task {
    /**
     * Get the localized name of the scheduled task.
     *
     * @return string Localized task name.
     */
    #[\Override]
    public function get_name(): string {
        return get_string('syncexpirationstask', 'enrol_seatlicense');
    }

    /**
     * Execute seat license expiration synchronization without deleting user progress or grades.
     *
     * @return void
     */
    #[\Override]
    public function execute(): void {
        $now = time();
        $due = allocation_repository::get_due_expirations($now);
        if (empty($due)) {
            return;
        }

        $plugin = enrol_get_plugin('seatlicense');
        if (!$plugin instanceof \enrol_seatlicense_plugin) {
            return;
        }

        $instancesbycourse = [];
        foreach ($due as $row) {
            $this->process_due_row($row, $plugin, $instancesbycourse, $now);
        }
    }

    /**
     * Process a single due allocation expiration record.
     *
     * @param \stdClass $row Allocation expiration row.
     * @param \enrol_seatlicense_plugin $plugin Enrol plugin instance.
     * @param array $instancesbycourse Cached course enrol instances keyed by courseid.
     * @param int $now Current Unix timestamp.
     * @return void
     */
    private function process_due_row(
        \stdClass $row,
        \enrol_seatlicense_plugin $plugin,
        array &$instancesbycourse,
        int $now
    ): void {
        $allocid = (int)$row->id;
        if ($row->state === allocation_repository::STATE_ALLOCATED) {
            allocation_repository::mark_expired($allocid, $now);
            return;
        }

        if ($row->state !== allocation_repository::STATE_IN_USE) {
            return;
        }

        $courseid = (int)$row->courseid;
        if (!array_key_exists($courseid, $instancesbycourse)) {
            $instancesbycourse[$courseid] = $plugin->get_course_instance($courseid);
        }

        $instance = $instancesbycourse[$courseid];
        if ($instance !== null) {
            $plugin->suspend_user_enrolment($instance, (int)$row->userid);
        }

        allocation_repository::mark_expired($allocid, $now);
    }
}
