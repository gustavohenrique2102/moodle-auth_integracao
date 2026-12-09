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
 * Notify users affected by profile completion rules.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\task;

use auth_integracao\local\profile_provenance;

/**
 * Notify users affected by profile rules that now require their input.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_profile_completion extends \core\task\scheduled_task {
    /**
     * Return the localised scheduled task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('tasknotifyprofilecompletion', 'auth_integracao');
    }

    /**
     * Send at most one reminder per user and integration in a run.
     */
    public function execute(): void {
        global $DB;
        if (!is_enabled_auth('integracao')) {
            return;
        }
        $pending = $DB->get_records_sql(
            'SELECT f.id, f.userid, f.partnerid, f.fieldid, f.rulehash, f.timemodified
               FROM {auth_integracao_field_state} f
               JOIN {user} u ON u.id = f.userid AND u.deleted = 0 AND u.suspended = 0
              WHERE f.pending = 1 AND f.notified = 0 AND f.nextattempt <= :now
           ORDER BY f.nextattempt, f.id',
            ['now' => time()],
            0,
            100,
        );
        $sent = [];
        foreach ($pending as $field) {
            if (!profile_provenance::has_current_default((int) $field->userid, (int) $field->partnerid, (int) $field->fieldid)) {
                $DB->set_field('auth_integracao_field_state', 'notified', 1, [
                    'id' => $field->id, 'rulehash' => $field->rulehash, 'timemodified' => $field->timemodified,
                ]);
                continue;
            }
            $key = $field->userid . ':' . $field->partnerid;
            if (!isset($sent[$key])) {
                $user = $DB->get_record('user', ['id' => $field->userid, 'deleted' => 0]);
                if (!$user) {
                    continue;
                }
                $subject = get_string_manager()->get_string('profilependingsubject', 'auth_integracao', null, $user->lang);
                $body = get_string_manager()->get_string('profilependingbody', 'auth_integracao', null, $user->lang);
                $notification = new \core\message\message();
                $notification->component = 'auth_integracao';
                $notification->name = 'profilecompletion';
                $notification->userfrom = \core_user::get_noreply_user();
                $notification->userto = $user;
                $notification->subject = $subject;
                $notification->fullmessage = $body;
                $notification->fullmessageformat = FORMAT_PLAIN;
                $notification->fullmessagehtml = '';
                $notification->smallmessage = $body;
                $notification->notification = 1;
                $notification->contexturl = (new \moodle_url('/auth/integracao/login.php'))->out(false);
                $sent[$key] = message_send($notification) !== false;
            }
            $current = [
                'id' => $field->id,
                'pending' => 1,
                'rulehash' => $field->rulehash,
                'timemodified' => $field->timemodified,
            ];
            if ($sent[$key]) {
                $DB->set_field('auth_integracao_field_state', 'notified', 1, $current);
            } else {
                $DB->set_field('auth_integracao_field_state', 'nextattempt', time() + HOURSECS, $current);
            }
        }
    }
}
