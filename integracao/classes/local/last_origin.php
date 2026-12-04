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
 * Last successful institutional login per local account.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

use auth_integracao\event\origin_changed;

/**
 * Audit changes of institution without including profile values.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class last_origin {
    /**
     * Record the last successful institutional login and audit a change of integration.
     *
     * @param int $userid Destination account.
     * @param int $partnerid Integration used for authentication.
     */
    public static function record(int $userid, int $partnerid): void {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if (!$DB->record_exists('auth_integracao_identity', ['userid' => $userid, 'partnerid' => $partnerid])) {
                return;
            }
            $last = $DB->get_record('auth_integracao_last_origin', ['userid' => $userid]);
            $previous = (int) ($last->partnerid ?? 0);
            if ($previous === $partnerid) {
                $DB->set_field('auth_integracao_last_origin', 'timemodified', time(), ['id' => $last->id]);
                return;
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $current = (object) ['userid' => $userid, 'partnerid' => $partnerid, 'timemodified' => time()];
                if ($last) {
                    $current->id = $last->id;
                    $DB->update_record('auth_integracao_last_origin', $current);
                } else {
                    $DB->insert_record('auth_integracao_last_origin', $current);
                }
                origin_changed::create([
                    'context' => \context_user::instance($userid),
                    'userid' => $userid,
                    'relateduserid' => $userid,
                    'other' => ['fromintegrationid' => $previous, 'tointegrationid' => $partnerid],
                ])->trigger();
                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
    }
}
