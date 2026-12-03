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
 * Use case handling seat license CRUD lifecycle and invariant validation.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace enrol_seatlicense\application;

use enrol_seatlicense\repository\allocation_repository;
use enrol_seatlicense\repository\binding_repository;
use enrol_seatlicense\repository\license_repository;

/**
 * Application use case for creating, updating, and deleting seat licenses.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_crud_usecase {
    /**
     * Create a new seat license and optionally bind initial courses transactionally.
     *
     * @param array $data License payload (name, reference, licensetype, allocations, dates, status, courseids).
     * @param int $actorid Acting user ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function create(array $data, int $actorid): array {
        $record = self::build_validated_create_record($data, $actorid);
        $courseids = self::extract_course_ids($data);

        $licenseid = (int)self::run_in_transaction(function () use ($record, $courseids): int {
            $id = license_repository::create($record);
            if (!empty($courseids)) {
                license_binding_usecase::bind_courses($id, $courseids);
            }
            return $id;
        });

        return [
            'success'   => true,
            'licenseid' => $licenseid,
            'message'   => get_string('licensecreated', 'enrol_seatlicense'),
        ];
    }

    /**
     * Modify an existing seat license after validating capacity, type immutability, and dates.
     *
     * @param int $licenseid License ID.
     * @param array $data Updated license fields.
     * @param int $actorid Acting user ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function update(int $licenseid, array $data, int $actorid): array {
        $existing = license_repository::get_by_id($licenseid);
        if ($existing === null) {
            throw new \moodle_exception('error_licensenotfound', 'enrol_seatlicense');
        }

        $record = self::build_validated_update_record($existing, $data, $actorid);
        license_repository::update($record);

        return [
            'success'   => true,
            'licenseid' => $licenseid,
            'message'   => get_string('licenseupdated', 'enrol_seatlicense'),
        ];
    }

    /**
     * Delete a seat license only when no seat is active or consumed.
     *
     * @param int $licenseid License ID.
     * @return array Result payload with success, licenseid, and message.
     */
    public static function delete(int $licenseid): array {
        $existing = license_repository::get_by_id($licenseid);
        if ($existing === null) {
            throw new \moodle_exception('error_licensenotfound', 'enrol_seatlicense');
        }

        if (allocation_repository::has_any_in_use_or_consumed($licenseid)) {
            throw new \moodle_exception('licenseinuse', 'enrol_seatlicense');
        }

        self::run_in_transaction(function () use ($licenseid): void {
            allocation_repository::delete_by_license($licenseid);
            binding_repository::delete_all_for_license($licenseid);
            license_repository::delete($licenseid);
        });

        return [
            'success'   => true,
            'licenseid' => $licenseid,
            'message'   => get_string('licensedeleted', 'enrol_seatlicense'),
        ];
    }

    /**
     * Execute a callback inside a Moodle delegated database transaction.
     *
     * @param callable $operation Transactional callback.
     * @return mixed Callback return value.
     */
    private static function run_in_transaction(callable $operation): mixed {
        global $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            $result = $operation();
            $transaction->allow_commit();
            return $result;
        } catch (\Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    }

    /**
     * Validate and build a normalized creation record from raw input.
     *
     * @param array $data Input payload.
     * @param int $actorid Acting user ID.
     * @return \stdClass Record ready for license_repository::create.
     */
    private static function build_validated_create_record(array $data, int $actorid): \stdClass {
        $name = self::validate_name(array_key_exists('name', $data) ? (string)$data['name'] : '');
        $reference = array_key_exists('reference', $data) ? self::normalize_reference($data['reference']) : null;
        $licensetype = array_key_exists('licensetype', $data)
            ? self::validate_licensetype($data['licensetype'])
            : license_repository::TYPE_STANDARD;
        $allocations = self::validate_positive_allocations(
            array_key_exists('allocations', $data) ? $data['allocations'] : 0
        );

        $validfrom = self::validate_non_negative_int($data, 'validfrom', 0);
        $expiresafter = self::validate_non_negative_int($data, 'expiresafter', 0);
        $validlengthdays = self::validate_non_negative_int($data, 'validlengthdays', 0);
        $cutoffdate = self::validate_non_negative_int($data, 'cutoffdate', 0);
        self::validate_date_window($validfrom, $expiresafter, $cutoffdate);

        $status = array_key_exists('status', $data)
            ? self::validate_status($data['status'])
            : license_repository::STATUS_ACTIVE;

        return (object)[
            'name'            => $name,
            'reference'       => $reference,
            'licensetype'     => $licensetype,
            'allocations'     => $allocations,
            'validfrom'       => $validfrom,
            'expiresafter'    => $expiresafter,
            'validlengthdays' => $validlengthdays,
            'cutoffdate'      => $cutoffdate,
            'status'          => $status,
            'usermodified'    => max(0, $actorid),
        ];
    }

    /**
     * Validate and build a normalized modification payload against existing license state.
     *
     * @param \stdClass $existing Existing license record.
     * @param array $data Updated fields.
     * @param int $actorid Acting user ID.
     * @return \stdClass Record ready for license_repository::update.
     */
    private static function build_validated_update_record(
        \stdClass $existing,
        array $data,
        int $actorid
    ): \stdClass {
        $record = (object)[
            'id'           => (int)$existing->id,
            'usermodified' => max(0, $actorid),
        ];

        self::apply_text_updates($record, $data);
        self::apply_type_and_capacity_updates($record, $existing, $data);
        self::apply_date_and_status_updates($record, $existing, $data);

        return $record;
    }

    /**
     * Apply validated name and reference updates if present in payload.
     *
     * @param \stdClass $record Mutable modification payload.
     * @param array $data Input payload.
     * @return void
     */
    private static function apply_text_updates(\stdClass $record, array $data): void {
        if (array_key_exists('name', $data)) {
            $record->name = self::validate_name((string)$data['name']);
        }
        if (array_key_exists('reference', $data)) {
            $record->reference = self::normalize_reference($data['reference']);
        }
    }

    /**
     * Apply validated licensetype and allocations updates enforcing consumed seat invariants.
     *
     * @param \stdClass $record Mutable modification payload.
     * @param \stdClass $existing Existing license record.
     * @param array $data Input payload.
     * @return void
     */
    private static function apply_type_and_capacity_updates(
        \stdClass $record,
        \stdClass $existing,
        array $data
    ): void {
        if (array_key_exists('licensetype', $data)) {
            $newtype = self::validate_licensetype($data['licensetype']);
            $changed = ($newtype !== (int)$existing->licensetype);
            if ($changed && allocation_repository::has_any_in_use_or_consumed((int)$existing->id)) {
                throw new \moodle_exception('error_invalidlicensetype', 'enrol_seatlicense');
            }
            $record->licensetype = $newtype;
        }

        if (array_key_exists('allocations', $data)) {
            $newallocations = self::validate_positive_allocations($data['allocations']);
            $metrics = license_repository::get_license_seat_metrics((int)$existing->id);
            if ($newallocations < (int)$metrics['consumedseats']) {
                throw new \moodle_exception('error_invalidallocations', 'enrol_seatlicense');
            }
            $record->allocations = $newallocations;
        }
    }

    /**
     * Apply validated validity dates and status updates against effective values.
     *
     * @param \stdClass $record Mutable modification payload.
     * @param \stdClass $existing Existing license record.
     * @param array $data Input payload.
     * @return void
     */
    private static function apply_date_and_status_updates(
        \stdClass $record,
        \stdClass $existing,
        array $data
    ): void {
        $validfrom = self::validate_non_negative_int($data, 'validfrom', (int)$existing->validfrom);
        $expiresafter = self::validate_non_negative_int($data, 'expiresafter', (int)$existing->expiresafter);
        $validlengthdays = self::validate_non_negative_int($data, 'validlengthdays', (int)$existing->validlengthdays);
        $cutoffdate = self::validate_non_negative_int($data, 'cutoffdate', (int)$existing->cutoffdate);
        self::validate_date_window($validfrom, $expiresafter, $cutoffdate);

        $datefields = [
            'validfrom'       => $validfrom,
            'expiresafter'    => $expiresafter,
            'validlengthdays' => $validlengthdays,
            'cutoffdate'      => $cutoffdate,
        ];
        foreach ($datefields as $field => $val) {
            if (array_key_exists($field, $data)) {
                $record->{$field} = $val;
            }
        }

        if (array_key_exists('status', $data)) {
            $record->status = self::validate_status($data['status']);
        }
    }

    /**
     * Validate non-empty license name within schema length constraints.
     *
     * @param string $rawname Raw name value.
     * @return string Trimmed license name.
     */
    private static function validate_name(string $rawname): string {
        $name = trim($rawname);
        if ($name === '' || \core_text::strlen($name) > 255) {
            throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense');
        }
        return $name;
    }

    /**
     * Normalize optional reference string to trimmed text or null.
     *
     * @param mixed $rawref Raw reference input.
     * @return string|null Normalized reference.
     */
    private static function normalize_reference(mixed $rawref): ?string {
        if ($rawref === null) {
            return null;
        }
        $trimmed = trim((string)$rawref);
        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Validate license type is either Standard (0) or Reusable (1).
     *
     * @param mixed $rawtype Raw license type input.
     * @return int Validated license type constant.
     */
    private static function validate_licensetype(mixed $rawtype): int {
        if (!is_numeric($rawtype)) {
            throw new \moodle_exception('error_invalidlicensetype', 'enrol_seatlicense');
        }
        $type = (int)$rawtype;
        $allowed = [license_repository::TYPE_STANDARD, license_repository::TYPE_REUSABLE];
        if (!in_array($type, $allowed, true)) {
            throw new \moodle_exception('error_invalidlicensetype', 'enrol_seatlicense');
        }
        return $type;
    }

    /**
     * Validate seat allocations capacity is at least 1.
     *
     * @param mixed $rawallocations Raw capacity value.
     * @return int Positive seat count.
     */
    private static function validate_positive_allocations(mixed $rawallocations): int {
        if (!is_numeric($rawallocations) || (int)$rawallocations < 1) {
            throw new \moodle_exception('error_invalidallocations', 'enrol_seatlicense');
        }
        return (int)$rawallocations;
    }

    /**
     * Validate license status is either disabled (0) or active (1).
     *
     * @param mixed $rawstatus Raw status value.
     * @return int Validated status constant.
     */
    private static function validate_status(mixed $rawstatus): int {
        if (!is_numeric($rawstatus)) {
            throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense');
        }
        $status = (int)$rawstatus;
        $allowed = [license_repository::STATUS_DISABLED, license_repository::STATUS_ACTIVE];
        if (!in_array($status, $allowed, true)) {
            throw new \moodle_exception('error_invalidaction', 'enrol_seatlicense');
        }
        return $status;
    }

    /**
     * Extract and validate a non-negative integer field from payload or return default.
     *
     * @param array $data Input payload.
     * @param string $key Field key.
     * @param int $default Fallback value when key is absent.
     * @return int Non-negative integer.
     */
    private static function validate_non_negative_int(array $data, string $key, int $default): int {
        if (!array_key_exists($key, $data)) {
            return $default;
        }
        if (!is_numeric($data[$key]) || (int)$data[$key] < 0) {
            throw new \moodle_exception('error_invaliddatewindow', 'enrol_seatlicense');
        }
        return (int)$data[$key];
    }

    /**
     * Validate date ordering constraints across validfrom, expiresafter, and cutoffdate.
     *
     * @param int $validfrom Start timestamp (0 if immediate).
     * @param int $expiresafter Activation deadline (0 if unlimited).
     * @param int $cutoffdate Hard expiry cutoff (0 if unlimited).
     * @return void
     */
    private static function validate_date_window(int $validfrom, int $expiresafter, int $cutoffdate): void {
        if ($expiresafter !== 0 && $expiresafter < $validfrom) {
            throw new \moodle_exception('error_invaliddatewindow', 'enrol_seatlicense');
        }
        if ($cutoffdate !== 0 && $cutoffdate < $validfrom) {
            throw new \moodle_exception('error_invaliddatewindow', 'enrol_seatlicense');
        }
    }

    /**
     * Extract clean positive integer course IDs from payload if provided.
     *
     * @param array $data Input payload.
     * @return int[] Normalized course IDs.
     */
    private static function extract_course_ids(array $data): array {
        if (!isset($data['courseids']) || !is_array($data['courseids'])) {
            return [];
        }

        $clean = [];
        foreach ($data['courseids'] as $rawid) {
            $cid = (int)$rawid;
            if ($cid > 0) {
                $clean[$cid] = $cid;
            }
        }
        return array_values($clean);
    }
}
