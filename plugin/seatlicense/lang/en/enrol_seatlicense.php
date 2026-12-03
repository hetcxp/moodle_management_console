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
 * Strings for component 'enrol_seatlicense', language 'en'.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Core plugin & tasks.
$string['pluginname'] = 'Seat License';
$string['pluginname_desc'] = 'Manages seat-based course access via user or cohort license bindings with explicit student confirmation per course.';
$string['syncexpirationstask'] = 'Synchronize seat license expirations';

// Capabilities.
$string['seatlicense:config'] = 'Configure seat license enrolment instances and definitions';
$string['seatlicense:manage'] = 'Manage seat license user enrolments';
$string['seatlicense:unenrol'] = 'Unenrol users and revoke seat license allocations';
$string['seatlicense:viewreports'] = 'View seat license inventory and usage reports';

// Course confirmation hook & access messages.
$string['confirmuse_title'] = 'Activate Course Access with Seat License';
$string['confirmuse_desc'] = 'You have an eligible seat license assigned for this course. Confirm to activate your access. Only one seat per license is consumed across all courses linked to the same license.';
$string['confirmuse_button'] = 'Use Seat License and Enrol';
$string['confirmuse_licensename'] = 'License: {$a}';
$string['confirmuse_validuntil'] = 'Valid until: {$a}';
$string['confirmuse_existingseat'] = 'You already hold an active seat on this license; confirming this course consumes no additional seats.';
$string['confirmuse_reusableinfo'] = 'Reusable license: seat access can be released if revoked or expired.';
$string['seatconfirmed'] = 'Your seat license has been activated for this course.';
$string['licensenotyetvalid'] = 'This seat license is not valid yet.';
$string['licenseexpired'] = 'This seat license has expired and can no longer be activated.';
$string['licenseinactive'] = 'This seat license is currently inactive.';
$string['noseatsavailable'] = 'There are no seats available in this license.';
$string['nolicenseassigned'] = 'You do not have a seat license assigned for this course.';
$string['enrolnotpermitted'] = 'You are not permitted to enrol using a seat license in this course.';

// Plugin settings.
$string['status'] = 'Allow seat license enrolments';
$string['status_desc'] = 'Allow users with an assigned seat license to confirm and activate enrolment in linked courses.';
$string['defaultrole'] = 'Default role assignment';
$string['defaultrole_desc'] = 'Role assigned to learners when they confirm and activate a seat license in a course.';
$string['expirynotify'] = 'Expiration behaviour';
$string['expirynotify_desc'] = 'When a seat expires, enrolments are suspended non-destructively to preserve grades and completion data.';

// License types, statuses, sources & states.
$string['licensetype_standard'] = 'Standard';
$string['licensetype_reusable'] = 'Reusable';
$string['licensestatus_active'] = 'Active';
$string['licensestatus_inactive'] = 'Inactive';
$string['state_allocated'] = 'Pending confirmation';
$string['state_in_use'] = 'In use';
$string['state_expired'] = 'Expired';
$string['state_revoked'] = 'Revoked';
$string['allocsource_user'] = 'Direct user';
$string['allocsource_cohort'] = 'Cohort';

// Action feedback & domain errors.
$string['licensecreated'] = 'Seat license created successfully.';
$string['licenseupdated'] = 'Seat license updated successfully.';
$string['licensedeleted'] = 'Seat license deleted successfully.';
$string['bindingsupdated'] = 'License bindings synchronized successfully.';
$string['seatrevoked'] = 'Seat allocation revoked successfully.';
$string['error_licensenotfound'] = 'Seat license not found.';
$string['error_invalidlicensetype'] = 'Invalid seat license type.';
$string['error_invalidallocations'] = 'Total seat allocations cannot be negative or lower than currently consumed seats.';
$string['error_invalidaction'] = 'Invalid seat license action.';
$string['error_invalidtarget'] = 'Invalid binding target.';
$string['error_coursenotfound'] = 'Course not found.';
$string['error_usernotfound'] = 'User not found.';
$string['error_cohortnotfound'] = 'Cohort not found.';
$string['error_seatnotfound'] = 'Seat allocation not found.';
$string['error_seatnotrevokable'] = 'Only active seats on reusable licenses can be revoked to release a seat.';
$string['error_duplicatereference'] = 'A seat license with this reference already exists.';
$string['error_invaliddatewindow'] = 'The license validity window dates are invalid.';
$string['licenseinuse'] = 'This seat license cannot be deleted because seats have already been consumed or are currently in use.';
$string['cannotrevokestandardinuse'] = 'Active seats on a standard license cannot be revoked.';

// Privacy API.
$string['privacy:path:userbindings'] = 'Seat license user bindings';
$string['privacy:path:allocations'] = 'Seat license course allocations';
$string['privacy:metadata:enrol_seatlicense_user'] = 'Stores direct user assignments to seat licenses.';
$string['privacy:metadata:enrol_seatlicense_user:licenseid'] = 'The ID of the seat license assigned to the user.';
$string['privacy:metadata:enrol_seatlicense_user:userid'] = 'The ID of the user assigned to the seat license.';
$string['privacy:metadata:enrol_seatlicense_user:allocatedby'] = 'The ID of the administrator who assigned the user to the license.';
$string['privacy:metadata:enrol_seatlicense_user:timecreated'] = 'The time when the direct license binding was created.';
$string['privacy:metadata:enrol_seatlicense_alloc'] = 'Stores per-course seat allocation and activation state for each user.';
$string['privacy:metadata:enrol_seatlicense_alloc:licenseid'] = 'The ID of the seat license.';
$string['privacy:metadata:enrol_seatlicense_alloc:userid'] = 'The ID of the user holding or eligible for the seat.';
$string['privacy:metadata:enrol_seatlicense_alloc:courseid'] = 'The ID of the course associated with the allocation.';
$string['privacy:metadata:enrol_seatlicense_alloc:cohortid'] = 'The ID of the cohort through which the allocation was granted, if applicable.';
$string['privacy:metadata:enrol_seatlicense_alloc:allocsource'] = 'The source of the allocation (direct user or cohort).';
$string['privacy:metadata:enrol_seatlicense_alloc:state'] = 'The current lifecycle state of the course allocation (allocated, in_use, expired, or revoked).';
$string['privacy:metadata:enrol_seatlicense_alloc:userenrolmentid'] = 'The ID of the resulting Moodle user enrolment record once confirmed.';
$string['privacy:metadata:enrol_seatlicense_alloc:timeallocated'] = 'The time when the allocation became eligible for the user.';
$string['privacy:metadata:enrol_seatlicense_alloc:timestarted'] = 'The time when the user confirmed and started using the seat in the course.';
$string['privacy:metadata:enrol_seatlicense_alloc:timeexpires'] = 'The time when the seat access is scheduled to expire.';
$string['privacy:metadata:enrol_seatlicense_alloc:timeended'] = 'The time when the seat allocation expired or was revoked.';
$string['privacy:metadata:enrol_seatlicense_alloc:timemodified'] = 'The time when the allocation record was last updated.';
