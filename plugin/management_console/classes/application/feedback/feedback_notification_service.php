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
 * Feedback notification service for tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\application\feedback;

use core\message\message;
use tool_management_console\output\feedback_notification_formatter;


/**
 * Dispatches notifications for feedback reports and resolutions.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback_notification_service {
    /**
     * Resolves the designated support user recipient (with fallback to site admin).
     *
     * @return \stdClass User record.
     */
    public static function resolve_support_user(): \stdClass {
        global $DB;

        $supportuserid = (int)get_config('tool_management_console', 'supportuserid');
        if ($supportuserid > 0) {
            $user = $DB->get_record('user', ['id' => $supportuserid, 'deleted' => 0, 'suspended' => 0]);
            if ($user && is_siteadmin($user->id)) {
                return $user;
            }
        }

        // Fallback: Primary site administrator.
        return get_admin();
    }

    /**
     * Dispatches notification to the support team for a newly submitted feedback.
     *
     * @param int $feedbackid Ticket ID.
     * @param \stdClass $feedback Feedback record.
     * @param \stdClass $submitter Submitter user record.
     * @param string|null $screenshoturl URL to the stored screenshot.
     * @return bool True if message dispatched.
     */
    public static function notify_support(
        int $feedbackid,
        \stdClass $feedback,
        \stdClass $submitter,
        ?string $screenshoturl = null
    ): bool {
        $recipient = self::resolve_support_user();
        if (!$recipient || empty($recipient->id)) {
            return false;
        }

        $payload = feedback_notification_formatter::format_support_notification(
            $feedbackid,
            $feedback,
            $submitter,
            $screenshoturl
        );

        return self::dispatch_notification($recipient, $payload);
    }

    /**
     * Notifies the reporting user that their ticket has been updated or resolved.
     *
     * @param int $feedbackid Ticket ID.
     * @param \stdClass $feedback Feedback record.
     * @param string $newstatus New status string.
     * @param string $admincomment Resolution or response notes.
     * @param \stdClass $resolver Admin user record.
     * @return bool True if message dispatched.
     */
    public static function notify_user_resolution(
        int $feedbackid,
        \stdClass $feedback,
        string $newstatus,
        string $admincomment,
        \stdClass $resolver
    ): bool {
        global $DB;

        $submitter = $DB->get_record('user', ['id' => $feedback->userid, 'deleted' => 0]);
        if (!$submitter) {
            return false;
        }

        $payload = feedback_notification_formatter::format_resolution_notification(
            $feedbackid,
            $newstatus,
            $admincomment,
            $resolver
        );

        return self::dispatch_notification($submitter, $payload);
    }

    /**
     * Builds and dispatches a Moodle instant message notification.
     *
     * @param \stdClass $recipient Recipient user record.
     * @param array $payload Formatted notification payload (subject, text, html, smallmessage).
     * @return bool True if message dispatched.
     */
    private static function dispatch_notification(\stdClass $recipient, array $payload): bool {
        $message = new message();
        $message->component         = 'moodle';
        $message->name              = 'instantmessage';
        $message->userfrom          = \core_user::get_noreply_user();
        $message->userto            = $recipient;
        $message->notification      = 1;
        $message->subject           = $payload['subject'];
        $message->fullmessage       = $payload['text'];
        $message->fullmessageformat = FORMAT_HTML;
        $message->fullmessagehtml   = $payload['html'];
        $message->smallmessage      = $payload['smallmessage'];

        try {
            message_send($message);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
