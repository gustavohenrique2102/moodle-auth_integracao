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
 * Check the status of active institutional sessions.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\task;

use auth_integracao\local\connection;
use auth_integracao\local\health;
use auth_integracao\local\integration_sessions;
use auth_integracao\local\institutional_client;

/**
 * Check eligible origin identities associated with live destination sessions.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class check_active_sessions extends \core\task\scheduled_task {
    /** @var int Seconds one run may spend on remote checks. */
    private const TIME_BUDGET = 60;

    /**
     * Get the name displayed by the task manager.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskcheckactivesessions', 'auth_integracao');
    }

    /**
     * Refresh a bounded set of recently active identity bindings without treating transport errors as suspension.
     */
    public function execute(): void {
        global $DB;
        $now = time();
        $partners = $DB->get_records_sql(
            'SELECT p.id, p.baseurl, c.remotetoken, due.oldest
               FROM {auth_integracao_partner} p
               JOIN {auth_integracao_connection} c ON c.partnerid = p.id
               JOIN (
                   SELECT i.partnerid, MIN(i.statuschecked) AS oldest
                     FROM {auth_integracao_identity} i
                    WHERE i.statusproof IS NOT NULL AND i.statuschecked <= :due
                      AND EXISTS (SELECT 1 FROM {auth_integracao_session} s WHERE s.identityid = i.id)
                 GROUP BY i.partnerid
               ) due ON due.partnerid = p.id
              WHERE p.canquery = 1 AND c.profileenabled = 1 AND c.remotetoken IS NOT NULL
           ORDER BY due.oldest, p.id',
            ['due' => $now - 5 * MINSECS],
        );
        $client = new institutional_client();
        foreach ($partners as $partner) {
            if (time() - $now >= self::TIME_BUDGET) {
                break;
            }
            $partnerid = (int) $partner->id;
            $retrykey = 'statusretry_' . $partnerid;
            if ((int) get_config('auth_integracao', $retrykey) > time()) {
                continue;
            }
            $identities = $DB->get_records_sql(
                'SELECT i.id, i.statusproof
                   FROM {auth_integracao_identity} i
                  WHERE i.partnerid = :partnerid AND i.statusproof IS NOT NULL AND i.statuschecked <= :due
                    AND EXISTS (SELECT 1 FROM {auth_integracao_session} s WHERE s.identityid = i.id)
               ORDER BY i.statuschecked, i.id',
                ['partnerid' => $partnerid, 'due' => $now - 5 * MINSECS],
                0,
                250,
            );
            foreach (array_chunk($identities, 50) as $chunk) {
                if (time() - $now >= self::TIME_BUDGET) {
                    break 2;
                }
                $active = [];
                $proofs = [];
                foreach ($chunk as $identity) {
                    if (!integration_sessions::has_active((int) $identity->id)) {
                        continue;
                    }
                    try {
                        $proofs[] = \core\encryption::decrypt($identity->statusproof);
                        $active[] = $identity;
                    } catch (\moodle_exception $error) {
                        $DB->set_field('auth_integracao_identity', 'statuschecked', $now, ['id' => $identity->id]);
                        mtrace(get_string('taskcheckstatusunavailable', 'auth_integracao'));
                    }
                }
                if (!$proofs) {
                    continue;
                }
                try {
                    $statuses = $client->check_status_batch($partner, $partner->remotetoken, $proofs);
                    health::record($partnerid, true);
                    foreach ($statuses as $offset => $status) {
                        $identity = $active[$offset];
                        if ($status === 'revoked') {
                            connection::disconnect($partnerid, $partner->remotetoken);
                            continue 3;
                        }
                        if ($status === 'unverified') {
                            $DB->set_field('auth_integracao_identity', 'statuschecked', $now, ['id' => $identity->id]);
                            continue;
                        }
                        integration_sessions::apply_status(
                            (int) $identity->id,
                            $identity->statusproof,
                            $partner->remotetoken,
                            $status,
                        );
                    }
                } catch (\moodle_exception $error) {
                    health::record($partnerid, false);
                    set_config($retrykey, time() + 2 * MINSECS, 'auth_integracao');
                    mtrace(get_string('taskcheckstatusunavailable', 'auth_integracao'));
                    break;
                }
            }
        }
    }
}
