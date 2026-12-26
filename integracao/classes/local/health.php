<?php
// This file is part of Moodle - http://moodle.org/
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
 * Track repeated failures when verifying an integration and warn administrators once.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Consecutive-failure counter per integration, kept in plugin configuration.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class health {
    /** @var int Consecutive failures that trigger an administrator notification. */
    public const THRESHOLD = 5;

    /** @var int Minimum seconds between two notifications for the same integration. */
    public const NOTIFY_INTERVAL = HOURSECS;

    /**
     * Record the outcome of one verification attempt.
     *
     * @param int $partnerid Integration identifier.
     * @param bool $ok Whether the origin answered with a valid status.
     * @return bool True when this call sent an administrator notification.
     */
    public static function record(int $partnerid, bool $ok): bool {
        $failkey = 'healthfails_' . $partnerid;
        if ($ok) {
            if ((int) get_config('auth_integracao', $failkey) !== 0) {
                set_config($failkey, 0, 'auth_integracao');
            }
            return false;
        }
        $fails = (int) get_config('auth_integracao', $failkey) + 1;
        set_config($failkey, $fails, 'auth_integracao');
        if ($fails < self::THRESHOLD) {
            return false;
        }
        if (!is_enabled_auth('integracao')) {
            // Moodle only delivers messages from enabled plugins.
            return false;
        }
        $notifykey = 'healthnotified_' . $partnerid;
        $now = time();
        if ($now - (int) get_config('auth_integracao', $notifykey) < self::NOTIFY_INTERVAL) {
            return false;
        }
        set_config($notifykey, $now, 'auth_integracao');
        self::notify_admins($partnerid, $fails);
        return true;
    }

    /**
     * Current consecutive failure count.
     *
     * @param int $partnerid Integration identifier.
     * @return int
     */
    public static function failures(int $partnerid): int {
        return (int) get_config('auth_integracao', 'healthfails_' . $partnerid);
    }

    /**
     * Forget the counters of a deleted integration.
     *
     * @param int $partnerid Integration identifier.
     */
    public static function forget(int $partnerid): void {
        unset_config('healthfails_' . $partnerid, 'auth_integracao');
        unset_config('healthnotified_' . $partnerid, 'auth_integracao');
    }

    /**
     * Send the warning to every site administrator.
     *
     * @param int $partnerid Integration identifier.
     * @param int $fails Consecutive failures.
     */
    private static function notify_admins(int $partnerid, int $fails): void {
        global $DB;

        $name = $DB->get_field('auth_integracao_partner', 'name', ['id' => $partnerid]) ?: $partnerid;
        $a = (object) ['name' => format_string($name, true, ['context' => \context_system::instance()]), 'fails' => $fails];
        foreach (get_admins() as $admin) {
            $subject = get_string_manager()->get_string('healthsubject', 'auth_integracao', $a, $admin->lang);
            $body = get_string_manager()->get_string('healthbody', 'auth_integracao', $a, $admin->lang);
            $message = new \core\message\message();
            $message->component = 'auth_integracao';
            $message->name = 'integrationhealth';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $admin;
            $message->subject = $subject;
            $message->fullmessage = $body;
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $subject;
            $message->notification = 1;
            $message->contexturl = (new \moodle_url('/auth/integracao/partners.php'))->out(false);
            message_send($message);
        }
    }
}
