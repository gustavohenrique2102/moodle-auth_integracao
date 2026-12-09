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
 * Event observers keeping the identifier index current.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao;

use auth_integracao\local\identifier_index;

/**
 * Update the identifier index when profiles change outside this plugin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * Record an actual login in the current session for account-link confirmation.
     *
     * @param \core\event\user_loggedin $event Moodle login event.
     */
    public static function user_loggedin(\core\event\user_loggedin $event): void {
        global $SESSION, $USER;

        if ((int) $event->userid === (int) $USER->id && session_id() !== '') {
            $SESSION->auth_integracao_verified_login = [
                'userid' => (int) $USER->id,
                'time' => time(),
            ];
        }
    }

    /**
     * Re-index a user after the profile was created or updated.
     *
     * @param \core\event\base $event User created or updated event.
     */
    public static function user_changed(\core\event\base $event): void {
        identifier_index::sync_user((int) $event->objectid);
    }

    /**
     * Drop a deleted user from the index.
     *
     * @param \core\event\user_deleted $event User deleted event.
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        identifier_index::forget_user((int) $event->objectid);
    }
}
