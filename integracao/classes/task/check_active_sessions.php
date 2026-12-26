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

use auth_integracao\local\app_access;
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
    /** @var int Identities verified per run. */
    private const BATCH = 250;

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
        // An app left unused needs no check; one used since the last check is verified at most once an hour.
        $recent = 'AND (t.lastaccess > i.statuschecked OR t.timecreated > i.statuschecked)';
        $identities = $DB->get_records_sql(
            'SELECT i.id, i.partnerid, i.statusproof, c.remotetoken
               FROM {auth_integracao_identity} i
               JOIN {auth_integracao_partner} p ON p.id = i.partnerid
               JOIN {auth_integracao_connection} c ON c.partnerid = i.partnerid
              WHERE p.canquery = 1 AND c.profileenabled = 1 AND c.remotetoken IS NOT NULL
                AND i.statusproof IS NOT NULL AND i.statuschecked <= :due
                AND (
                    EXISTS (SELECT 1 FROM {auth_integracao_session} s WHERE s.identityid = i.id)
                    OR (i.statuschecked <= :appdue AND ' . app_access::condition($recent) . ')
                )
           ORDER BY i.statuschecked, i.id',
            ['due' => $now - 5 * MINSECS, 'appdue' => $now - HOURSECS],
            0,
            self::BATCH,
        );
        $client = new institutional_client();
        $unreachable = [];
        $answered = [];
        $refused = [];
        foreach ($identities as $identity) {
            // A slow origin must not hold the cron: stop after the time budget and retry the rest next run.
            if (time() - $now >= self::TIME_BUDGET) {
                break;
            }
            $id = (int) $identity->id;
            if (!integration_sessions::has_active($id) && !app_access::exists($id)) {
                continue;
            }
            // After a failure, leave the other identities of that origin for the next run.
            if (isset($unreachable[(int) $identity->partnerid])) {
                integration_sessions::end_unconfirmed($id);
                continue;
            }
            $partner = $DB->get_record('auth_integracao_partner', ['id' => $identity->partnerid]);
            if (!$partner) {
                continue;
            }
            $DB->set_field('auth_integracao_identity', 'statuschecked', $now, ['id' => $id]);
            try {
                $status = $client->check_status(
                    $partner,
                    $identity->remotetoken,
                    \core\encryption::decrypt($identity->statusproof),
                );
                if ($status === 'refused') {
                    // Only this proof is stale, for example after a new pairing; the origin itself is answering.
                    $refused[(int) $partner->id] = true;
                    integration_sessions::end_unconfirmed($id);
                    continue;
                }
                $answered[(int) $partner->id] = true;
                if ($status === 'revoked') {
                    \auth_integracao\local\connection::disconnect((int) $partner->id, $identity->remotetoken);
                } else {
                    integration_sessions::apply_status($id, $identity->statusproof, $identity->remotetoken, $status);
                }
            } catch (\moodle_exception $error) {
                $unreachable[(int) $partner->id] = true;
                integration_sessions::end_unconfirmed($id);
                mtrace(get_string('taskcheckstatusunavailable', 'auth_integracao'));
            }
        }
        // One result per origin and run: failing to reach it wins, then any valid answer, then refusals alone.
        foreach (array_keys($unreachable + $answered + $refused) as $partnerid) {
            health::record($partnerid, !isset($unreachable[$partnerid]) && isset($answered[$partnerid]));
        }
    }
}
