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

namespace tool_management_console\admin;

use admin_setting;
use html_writer;
use moodle_url;
use tool_management_console\license_manager;

/**
 * Custom admin setting for Management Console license lifecycle management.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class license_setting extends admin_setting {
    /**
     * Constructor for the license setting control.
     *
     * @param string $name Setting identifier
     * @param string|null $visiblename Human readable title
     * @param string|null $description Setting description
     */
    public function __construct(
        $name = 'tool_management_console/license_panel',
        $visiblename = null,
        $description = null
    ) {
        $visiblename = $visiblename ?? get_string('license_management', 'tool_management_console');
        $description = $description ?? get_string('license_setting_desc', 'tool_management_console');
        parent::__construct($name, $visiblename, $description, '');
    }

    /**
     * Return current setting value.
     * Empty string by default so the activation textarea is not prefilled with existing key.
     *
     * @return string
     */
    public function get_setting() {
        return '';
    }

    /**
     * Validate and persist a submitted license key.
     * Empty input is treated as a no-op to allow other settings on the page to save safely.
     *
     * @param mixed $data Submitted license string
     * @return string Empty string on success, error message on failure
     */
    public function write_setting($data) {
        $trimmed = trim((string)$data);
        if ($trimmed === '') {
            return '';
        }

        $result = license_manager::save_license($trimmed);
        if (!empty($result['valid'])) {
            return '';
        }

        $statuskey = 'license_status_' . ($result['status'] ?? 'invalid_format');
        if (get_string_manager()->string_exists($statuskey, 'tool_management_console')) {
            return get_string($statuskey, 'tool_management_console');
        }

        return get_string('license_status_invalid_format', 'tool_management_console');
    }

    /**
     * Render the license management panel HTML inside the Moodle admin setting page.
     * Note: Form tags are strictly avoided because admin settings pages are already wrapped in a form.
     *
     * @param mixed $data Value passed from request/database
     * @param string $query Search query for highlighting
     * @return string HTML output
     */
    public function output_html($data, $query = '') {
        $siteid = license_manager::get_site_identifier();
        $license = license_manager::get_license_info();
        $hasstoredkey = !empty(get_config('tool_management_console', 'license_key'));
        $isvalid = !empty($license['valid']);

        $content = $this->render_site_identifier_card($siteid);
        $content .= $this->render_license_status_card($license);
        $content .= $this->render_activation_card($data, $isvalid);
        if ($hasstoredkey) {
            $content .= $this->render_remove_license_card();
        }

        return format_admin_setting(
            $this,
            $this->visiblename,
            $content,
            $this->description,
            false,
            '',
            null,
            $query
        );
    }

    /**
     * Render the site identifier card with copy-to-clipboard button.
     *
     * @param string $siteid Site identifier string.
     * @return string HTML output.
     */
    private function render_site_identifier_card(string $siteid): string {
        $content = html_writer::start_div('card mb-3');
        $content .= html_writer::start_div('card-header font-weight-bold');
        $content .= get_string('license_site_id', 'tool_management_console');
        $content .= html_writer::end_div();
        $content .= html_writer::start_div('card-body');
        $content .= html_writer::tag(
            'p',
            get_string('license_site_id_help', 'tool_management_console'),
            ['class' => 'text-muted mb-2']
        );
        $content .= html_writer::start_div('input-group mb-2');
        $content .= html_writer::empty_tag('input', [
            'type' => 'text',
            'id' => 'tmc-site-id-input',
            'class' => 'form-control font-monospace',
            'value' => $siteid,
            'readonly' => 'readonly',
        ]);
        $content .= html_writer::start_div('input-group-append');
        $copyjs = "navigator.clipboard.writeText(document.getElementById('tmc-site-id-input').value)" .
            ".then(function() { alert('" .
            addslashes_js(get_string('license_copied_clipboard', 'tool_management_console')) . "'); });";
        $content .= html_writer::tag('button', get_string('license_copy_site_id', 'tool_management_console'), [
            'class' => 'btn btn-outline-secondary',
            'type' => 'button',
            'onclick' => $copyjs,
        ]);
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        return $content;
    }

    /**
     * Render the current license status summary card.
     *
     * @param array $license Normalised license status dictionary.
     * @return string HTML output.
     */
    private function render_license_status_card(array $license): string {
        $isvalid = !empty($license['valid']);
        $content = html_writer::start_div('card mb-3');
        $content .= html_writer::start_div('card-header font-weight-bold d-flex justify-content-between align-items-center');
        $content .= html_writer::span(get_string('license_details', 'tool_management_console'));
        $content .= $this->render_status_badge($license, $isvalid);
        $content .= html_writer::end_div();
        $content .= html_writer::start_div('card-body');

        if ($isvalid) {
            $content .= $this->render_license_details_table($license);
        } else {
            $content .= html_writer::tag(
                'p',
                get_string('license_required_for_actions', 'tool_management_console'),
                ['class' => 'text-muted mb-0']
            );
        }
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        return $content;
    }

    /**
     * Render status badge span for active or inactive license states.
     *
     * @param array $license Normalised license dictionary.
     * @param bool $isvalid Whether the license is currently valid.
     * @return string HTML badge span.
     */
    private function render_status_badge(array $license, bool $isvalid): string {
        if ($isvalid) {
            return html_writer::span(
                get_string('license_status_active', 'tool_management_console'),
                'badge bg-success text-white'
            );
        }
        $status = isset($license['status']) ? $license['status'] : 'missing';
        $statuslabel = get_string('license_status_' . $status, 'tool_management_console');
        return html_writer::span($statuslabel, 'badge bg-warning text-dark');
    }

    /**
     * Render table rows for an active license.
     *
     * @param array $license Validated license details.
     * @return string HTML table markup.
     */
    private function render_license_details_table(array $license): string {
        $clientname = $this->read_string_field($license, 'client_name');
        $tier = strtoupper($this->read_string_field($license, 'tier'));
        $licenseid = $this->read_string_field($license, 'license_id');
        $expiresformatted = !empty($license['expires_at']) ? userdate($license['expires_at']) : '-';
        $daysvalue = isset($license['days_left']) ? $license['days_left'] : 0;
        $daysleft = $daysvalue . ' ' . get_string('license_days', 'tool_management_console');

        $rows = [
            ['key' => 'license_client', 'val' => s($clientname), 'thattrs' => ['style' => 'width:30%']],
            ['key' => 'license_tier', 'val' => s($tier), 'thattrs' => []],
            ['key' => 'license_id', 'val' => html_writer::tag('code', s($licenseid)), 'thattrs' => []],
            ['key' => 'license_expires', 'val' => $expiresformatted, 'thattrs' => []],
            ['key' => 'license_days_remaining', 'val' => $daysleft, 'thattrs' => []],
        ];

        $tbody = '';
        foreach ($rows as $row) {
            $th = html_writer::tag('th', get_string($row['key'], 'tool_management_console'), $row['thattrs']);
            $tbody .= html_writer::tag('tr', $th . html_writer::tag('td', $row['val']));
        }

        return html_writer::tag('table', html_writer::tag('tbody', $tbody), ['class' => 'table table-bordered mb-0']);
    }

    /**
     * Safely read an optional string field from an associative array.
     *
     * @param array $data Source map.
     * @param string $key Key to extract.
     * @return string String value or empty string.
     */
    private function read_string_field(array $data, string $key): string {
        return isset($data[$key]) ? (string)$data[$key] : '';
    }

    /**
     * Render the license activation or update textarea card.
     *
     * @param mixed $data Submitted setting value.
     * @param bool $isvalid Whether an active license is currently installed.
     * @return string HTML output.
     */
    private function render_activation_card($data, bool $isvalid): string {
        $cardtitle = $isvalid ?
            get_string('license_update_title', 'tool_management_console') :
            get_string('license_activate_title', 'tool_management_console');

        $content = html_writer::start_div('card mb-3');
        $content .= html_writer::start_div('card-header font-weight-bold');
        $content .= $cardtitle;
        $content .= html_writer::end_div();
        $content .= html_writer::start_div('card-body');
        $content .= html_writer::tag(
            'label',
            get_string('license_key_input', 'tool_management_console'),
            ['for' => $this->get_id(), 'class' => 'form-label']
        );
        $content .= html_writer::tag('textarea', s((string)$data), [
            'name' => $this->get_full_name(),
            'id' => $this->get_id(),
            'rows' => 4,
            'class' => 'form-control font-monospace mb-2',
            'placeholder' => 'TMC-eyJ...',
        ]);
        $content .= html_writer::tag(
            'small',
            get_string('license_setting_desc', 'tool_management_console'),
            ['class' => 'form-text text-muted']
        );
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        return $content;
    }

    /**
     * Render the remove license action card using formaction to license.php.
     *
     * @return string HTML output.
     */
    private function render_remove_license_card(): string {
        $removelicenseurl = new moodle_url('/admin/tool/management_console/license.php');
        $confirmremove = "return confirm('" .
            addslashes_js(get_string('license_remove_confirm', 'tool_management_console')) . "');";

        $content = html_writer::start_div('card border-danger mb-3');
        $content .= html_writer::start_div('card-header bg-danger text-white font-weight-bold');
        $content .= get_string('license_remove', 'tool_management_console');
        $content .= html_writer::end_div();
        $content .= html_writer::start_div('card-body');
        $content .= html_writer::tag(
            'p',
            get_string('license_remove_warning', 'tool_management_console'),
            ['class' => 'text-muted mb-3']
        );
        $content .= html_writer::empty_tag('input', [
            'type' => 'submit',
            'name' => 'action',
            'value' => 'remove',
            'formaction' => $removelicenseurl->out(false),
            'class' => 'btn btn-danger',
            'onclick' => $confirmremove,
        ]);
        $content .= html_writer::end_div();
        $content .= html_writer::end_div();
        return $content;
    }
}
