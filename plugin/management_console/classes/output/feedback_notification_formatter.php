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
 * Pure presentation formatter for feedback notifications in tool_management_console.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_management_console\output;

/**
 * Formats plain-text and HTML payloads for feedback notifications without DB access.
 *
 * @package    tool_management_console
 * @copyright  2026 Hector Teran
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feedback_notification_formatter {
    /**
     * Formats notification payload for the support team when a ticket is submitted.
     *
     * @param int $feedbackid Ticket ID.
     * @param \stdClass $feedback Feedback record.
     * @param \stdClass $submitter Submitter user record.
     * @param string|null $screenshoturl URL to the stored screenshot.
     * @return array{subject: string, text: string, html: string, smallmessage: string}
     */
    public static function format_support_notification(
        int $feedbackid,
        \stdClass $feedback,
        \stdClass $submitter,
        ?string $screenshoturl = null
    ): array {
        $rawtype = isset($feedback->type) ? (string)$feedback->type : 'issue';
        $type = ucfirst($rawtype);
        $subject = "[Consola de Gestión] Nuevo reporte #{$feedbackid}: {$type}";
        $text = self::build_support_text($feedbackid, $type, $feedback, $submitter, $screenshoturl);
        $html = self::build_support_html($feedbackid, $type, $feedback, $submitter, $screenshoturl);

        return [
            'subject'      => $subject,
            'text'         => $text,
            'html'         => $html,
            'smallmessage' => substr(strip_tags($text), 0, 250),
        ];
    }

    /**
     * Formats notification payload for the reporting user when a ticket is updated or resolved.
     *
     * @param int $feedbackid Ticket ID.
     * @param string $newstatus New status string.
     * @param string $admincomment Resolution or response notes.
     * @param \stdClass $resolver Admin user record.
     * @return array{subject: string, text: string, html: string, smallmessage: string}
     */
    public static function format_resolution_notification(
        int $feedbackid,
        string $newstatus,
        string $admincomment,
        \stdClass $resolver
    ): array {
        $statuslabel = self::resolve_status_label($newstatus);
        $subject = "[Consola de Gestión] Actualización de tu reporte #{$feedbackid} ({$statuslabel})";
        $text = self::build_resolution_text($feedbackid, $statuslabel, $admincomment, $resolver);
        $html = self::build_resolution_html($feedbackid, $statuslabel, $admincomment, $resolver);

        return [
            'subject'      => $subject,
            'text'         => $text,
            'html'         => $html,
            'smallmessage' => substr(strip_tags($text), 0, 250),
        ];
    }

    /**
     * Builds the plain-text body for a support notification.
     *
     * @param int $feedbackid Ticket ID.
     * @param string $type Formatted feedback type.
     * @param \stdClass $feedback Feedback record.
     * @param \stdClass $submitter Submitter user record.
     * @param string|null $screenshoturl Optional screenshot URL.
     * @return string
     */
    private static function build_support_text(
        int $feedbackid,
        string $type,
        \stdClass $feedback,
        \stdClass $submitter,
        ?string $screenshoturl
    ): string {
        $text = "Nuevo reporte enviado desde la Consola de Gestión:\n\n";
        $text .= "Ticket ID: #{$feedbackid}\n";
        $text .= "Tipo: {$type}\n";
        $text .= "Usuario: " . fullname($submitter) . " ({$submitter->email})\n";
        $text .= "Página / Ruta: {$feedback->pageurl}\n";
        $text .= "Navegador: {$feedback->useragent}\n";
        $text .= "Resolución: {$feedback->resolution}\n\n";
        $text .= "Descripción:\n{$feedback->description}\n\n";
        if ($screenshoturl) {
            $text .= "Captura de pantalla: {$screenshoturl}\n";
        }

        return $text;
    }

    /**
     * Builds the HTML body for a support notification.
     *
     * @param int $feedbackid Ticket ID.
     * @param string $type Formatted feedback type.
     * @param \stdClass $feedback Feedback record.
     * @param \stdClass $submitter Submitter user record.
     * @param string|null $screenshoturl Optional screenshot URL.
     * @return string
     */
    private static function build_support_html(
        int $feedbackid,
        string $type,
        \stdClass $feedback,
        \stdClass $submitter,
        ?string $screenshoturl
    ): string {
        $html = "<div style=\"font-family: sans-serif; font-size: 14px; line-height: 1.5;\">";
        $html .= "<h3 style=\"color: #0f172a; margin-bottom: 8px;\">Nuevo reporte #{$feedbackid} ({$type})</h3>";
        $html .= "<p><strong>Usuario:</strong> " . s(fullname($submitter)) . " (" . s($submitter->email) . ")<br>";
        $html .= "<strong>Ruta:</strong> <code>" . s($feedback->pageurl) . "</code><br>";
        $html .= "<strong>Resolución:</strong> " . s($feedback->resolution) . "</p>";
        $html .= "<div style=\"background: #f8fafc; border-left: 4px solid #3b82f6; padding: 12px; margin: 12px 0;\">";
        $html .= nl2br(s($feedback->description));
        $html .= "</div>";
        if ($screenshoturl) {
            $html .= "<p><a href=\"" . s($screenshoturl) . "\" target=\"_blank\" " .
                     "style=\"color: #2563eb; font-weight: bold;\">Ver captura de pantalla adjunta</a></p>";
        }
        $html .= "</div>";

        return $html;
    }

    /**
     * Maps internal feedback status code to human-readable label.
     *
     * @param string $status Status code.
     * @return string
     */
    private static function resolve_status_label(string $status): string {
        $statuslabels = [
            'in_review' => 'En revisión',
            'resolved'  => 'Resuelto',
            'rejected'  => 'Desestimado',
        ];

        return isset($statuslabels[$status]) ? $statuslabels[$status] : ucfirst($status);
    }

    /**
     * Builds the plain-text body for a resolution notification.
     *
     * @param int $feedbackid Ticket ID.
     * @param string $statuslabel Human-readable status label.
     * @param string $admincomment Admin response notes.
     * @param \stdClass $resolver Admin user record.
     * @return string
     */
    private static function build_resolution_text(
        int $feedbackid,
        string $statuslabel,
        string $admincomment,
        \stdClass $resolver
    ): string {
        $text = "Tu reporte #{$feedbackid} ha sido actualizado a: {$statuslabel}\n\n";
        if (!empty($admincomment)) {
            $text .= "Respuesta del equipo de soporte:\n{$admincomment}\n\n";
        }
        $text .= "Atendido por: " . fullname($resolver) . "\n";

        return $text;
    }

    /**
     * Builds the HTML body for a resolution notification.
     *
     * @param int $feedbackid Ticket ID.
     * @param string $statuslabel Human-readable status label.
     * @param string $admincomment Admin response notes.
     * @param \stdClass $resolver Admin user record.
     * @return string
     */
    private static function build_resolution_html(
        int $feedbackid,
        string $statuslabel,
        string $admincomment,
        \stdClass $resolver
    ): string {
        $html = "<div style=\"font-family: sans-serif; font-size: 14px; line-height: 1.5;\">";
        $html .= "<h3 style=\"color: #0f172a;\">Tu reporte #{$feedbackid} ha sido actualizado</h3>";
        $badge = "<span style=\"background: #dbeafe; color: #1e40af; padding: 2px 8px; " .
                 "border-radius: 4px; font-weight: bold;\">" . s($statuslabel) . "</span>";
        $html .= "<p><strong>Nuevo estado:</strong> {$badge}</p>";
        if (!empty($admincomment)) {
            $html .= "<div style=\"background: #f1f5f9; border-left: 4px solid #10b981; padding: 12px; margin: 12px 0;\">";
            $html .= "<strong>Respuesta de soporte:</strong><br>" . nl2br(s($admincomment));
            $html .= "</div>";
        }
        $html .= "<p style=\"color: #64748b; font-size: 12px;\">Atendido por: " . s(fullname($resolver)) . "</p>";
        $html .= "</div>";

        return $html;
    }
}
