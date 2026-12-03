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
 * External web service definitions for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'enrol_seatlicense_get_overview' => [
        'classname'    => 'enrol_seatlicense\external\licenses',
        'methodname'   => 'get_overview',
        'description'  => 'Get global seat license KPIs and paginated license inventory',
        'type'         => 'read',
        'capabilities' => 'enrol/seatlicense:viewreports',
        'ajax'         => true,
    ],
    'enrol_seatlicense_get_detail' => [
        'classname'    => 'enrol_seatlicense\external\licenses',
        'methodname'   => 'get_detail',
        'description'  => 'Get detailed license metadata, bindings, and paginated seat holders',
        'type'         => 'read',
        'capabilities' => 'enrol/seatlicense:viewreports',
        'ajax'         => true,
    ],
    'enrol_seatlicense_license_action' => [
        'classname'    => 'enrol_seatlicense\external\licenses',
        'methodname'   => 'license_action',
        'description'  => 'Create, update, or delete a seat license',
        'type'         => 'write',
        'capabilities' => 'enrol/seatlicense:manage',
        'ajax'         => true,
    ],
    'enrol_seatlicense_bind' => [
        'classname'    => 'enrol_seatlicense\external\licenses',
        'methodname'   => 'bind',
        'description'  => 'Bind or unbind courses, direct users, or cohorts on a seat license',
        'type'         => 'write',
        'capabilities' => 'enrol/seatlicense:manage',
        'ajax'         => true,
    ],
    'enrol_seatlicense_revoke_seat' => [
        'classname'    => 'enrol_seatlicense\external\licenses',
        'methodname'   => 'revoke_seat',
        'description'  => 'Revoke a single course allocation or full user seat on a license',
        'type'         => 'write',
        'capabilities' => 'enrol/seatlicense:manage',
        'ajax'         => true,
    ],
];
