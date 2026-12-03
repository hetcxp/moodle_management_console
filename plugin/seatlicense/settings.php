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
 * Global administration settings and instance defaults for enrol_seatlicense.
 *
 * @package    enrol_seatlicense
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'enrol_seatlicense_settings',
        '',
        get_string('pluginname_desc', 'enrol_seatlicense')
    ));

    $settings->add(new admin_setting_heading(
        'enrol_seatlicense_defaults',
        get_string('enrolinstancedefaults', 'admin'),
        get_string('enrolinstancedefaults_desc', 'admin')
    ));

    $statusoptions = [
        ENROL_INSTANCE_ENABLED  => get_string('yes'),
        ENROL_INSTANCE_DISABLED => get_string('no'),
    ];
    $settings->add(new admin_setting_configselect(
        'enrol_seatlicense/status',
        get_string('status', 'enrol_seatlicense'),
        get_string('status_desc', 'enrol_seatlicense'),
        ENROL_INSTANCE_ENABLED,
        $statusoptions
    ));

    if (!during_initial_install()) {
        $roleoptions = get_default_enrol_roles(context_system::instance());
        $studentroles = get_archetype_roles('student');
        $student = reset($studentroles);
        $settings->add(new admin_setting_configselect(
            'enrol_seatlicense/roleid',
            get_string('defaultrole', 'enrol_seatlicense'),
            get_string('defaultrole_desc', 'enrol_seatlicense'),
            $student ? $student->id : null,
            $roleoptions
        ));
    }
}
