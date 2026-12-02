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
 * Library functions and pluginfile handlers for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serves plugin files for tool_management_console.
 *
 * @param \stdClass $course Course object.
 * @param \stdClass $cm Course module object.
 * @param \context $context Context object.
 * @param string $filearea File area name.
 * @param array $args Extra arguments (itemid, filepath, filename).
 * @param bool $forcedownload Whether download is forced.
 * @param array $options Additional options.
 * @return bool False if file not found.
 */
function tool_management_console_pluginfile(
    $course,
    $cm,
    $context,
    $filearea,
    $args,
    $forcedownload,
    array $options = []
) {
    if ($context->contextlevel != CONTEXT_SYSTEM) {
        return false;
    }

    if (!tool_management_console_authenticate_pluginfile($context)) {
        return false;
    }

    if ($filearea !== 'feedback_screenshot') {
        return false;
    }

    $itemid = (int)array_shift($args);
    if (!tool_management_console_can_access_feedback($context, $itemid)) {
        return false;
    }

    $file = tool_management_console_resolve_feedback_file($context, $filearea, $itemid, $args);
    if (!$file) {
        return false;
    }

    send_stored_file($file, 86400, 0, $forcedownload, $options);
    return true;
}

/**
 * Authenticates the current user or webservice session and verifies base access capability.
 *
 * @param \context $context System context.
 * @return bool True when authenticated and authorized, false otherwise.
 */
function tool_management_console_authenticate_pluginfile(\context $context): bool {
    // When accessed via webservice token (NO_MOODLE_COOKIES / WS_SERVER), session cookies are absent.
    if (defined('WS_SERVER') || defined('NO_MOODLE_COOKIES')) {
        if (!isloggedin() || isguestuser()) {
            return false;
        }
    } else {
        require_login();
    }
    require_capability('tool/management_console:access', $context);
    return true;
}

/**
 * Checks whether the current user can access the feedback screenshot for the given ticket ID.
 *
 * @param \context $context System context.
 * @param int $itemid Feedback ticket ID.
 * @return bool True if the ticket exists and the user is authorized.
 */
function tool_management_console_can_access_feedback(\context $context, int $itemid): bool {
    global $USER;

    $feedback = \tool_management_console\repository\feedback_repository::get_by_id($itemid);
    if (!$feedback) {
        return false;
    }
    $canmanage = has_capability('tool/management_console:manage_feedback', $context) || is_siteadmin($USER);
    return (int)$feedback->userid === (int)$USER->id || $canmanage;
}

/**
 * Resolves the stored feedback screenshot file, falling back to the first file in the ticket area.
 *
 * @param \context $context System context.
 * @param string $filearea File area name.
 * @param int $itemid Feedback ticket ID.
 * @param array $args Remaining path and filename segments.
 * @return \stored_file|null Stored file or null if not found.
 */
function tool_management_console_resolve_feedback_file(
    \context $context,
    string $filearea,
    int $itemid,
    array $args
): ?\stored_file {
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'tool_management_console', $filearea, $itemid, $filepath, $filename);
    if ($file && !$file->is_directory()) {
        return $file;
    }

    // Fallback: look for any stored file in this feedback area for the ticket.
    $files = $fs->get_area_files($context->id, 'tool_management_console', $filearea, $itemid, 'itemid', false);
    if (empty($files)) {
        return null;
    }

    $fallback = reset($files);
    if (!$fallback || $fallback->is_directory()) {
        return null;
    }
    return $fallback;
}
