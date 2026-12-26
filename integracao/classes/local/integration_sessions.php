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
 * Track institutional login sessions and terminate only those affected by a revocation.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

use core\lock\lock_config;
use core\session\manager;

/**
 * Bind successful institutional logins to a single verified origin identity.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class integration_sessions {
    /** @var string Session identity bindings. */
    private const TABLE = 'auth_integracao_session';

    /**
     * Track the current regenerated Moodle session after native login completion.
     *
     * @param int $identityid Verified identity returned by account processing.
     * @param int $userid Authenticated local account.
     * @param string $expectedbinding Partner authorization consumed during this login.
     */
    public static function track(int $identityid, int $userid, string $expectedbinding): void {
        global $DB, $SESSION, $USER;

        $sid = session_id();
        if ($sid === '' || (int) $USER->id !== $userid || (int) (manager::get_session_by_sid($sid)->userid ?? 0) !== $userid) {
            throw new \moodle_exception('authorizationexpired', 'auth_integracao');
        }

        $lock = lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }

        try {
            $identity = $DB->get_record('auth_integracao_identity', ['id' => $identityid, 'userid' => $userid]);
            if (!$identity || empty($identity->partnerid) || !empty($identity->originsuspended)) {
                throw new \moodle_exception('authorizationexpired', 'auth_integracao');
            }
            $partnerid = (int) $identity->partnerid;
            $partner = connection::require_direction($partnerid, 'canquery');
            $connection = connection::get($partnerid);
            if (
                empty($connection->profileenabled) || empty($connection->remotetoken)
                || !hash_equals(partner_login::authorization_binding($partner, $connection->remotetoken), $expectedbinding)
            ) {
                throw new \moodle_exception('authorizationexpired', 'auth_integracao');
            }

            $hash = hash('sha256', $sid);
            $record = $DB->get_record(self::TABLE, ['sessionhash' => $hash], 'id, identityid');
            if (!$record) {
                $DB->insert_record(self::TABLE, (object) [
                    'identityid' => $identityid,
                    'sessionhash' => $hash,
                    'timecreated' => time(),
                ]);
            } else if ((int) $record->identityid !== $identityid) {
                throw new \moodle_exception('authorizationexpired', 'auth_integracao');
            }
            $DB->set_field('auth_integracao_identity', 'statusconfirmed', time(), ['id' => $identityid]);
            $SESSION->auth_integracao_identityid = $identityid;
        } finally {
            $lock->release();
        }
    }

    /**
     * Terminate sessions that used this identity, preserving all other authentications.
     *
     * @param int $identityid Local identity whose access was withdrawn.
     * @return int Number of sessions terminated.
     */
    public static function revoke_identity(int $identityid): int {
        $count = self::revoke('i.id', $identityid);
        app_access::revoke('i.id', $identityid, time());
        return $count;
    }

    /**
     * Terminate sessions that originated from this integration after local revocation is committed.
     *
     * @param int $partnerid Revoked integration.
     * @param int|null $cutoff Newer tracked sessions are outside the revocation.
     * @param int|null $before App tokens created later are outside the revocation; now by default.
     * @return int Number of sessions terminated.
     */
    public static function revoke_integration(int $partnerid, ?int $cutoff = null, ?int $before = null): int {
        $count = self::revoke('i.partnerid', $partnerid, $cutoff);
        app_access::revoke('i.partnerid', $partnerid, $before ?? time());
        if ($count > 0) {
            \auth_integracao\event\sessions_revoked::create(['other' => [
                'integrationid' => $partnerid,
                'count' => $count,
            ]])->trigger();
        }
        return $count;
    }

    /**
     * Queue durable cleanup under the same transaction as the connection change.
     *
     * @param int $partnerid Disabled integration.
     * @return int Latest tracked session ID before the connection change.
     */
    public static function queue_integration_revocation(int $partnerid): int {
        global $DB;
        $cutoff = (int) $DB->get_field_sql(
            'SELECT MAX(s.id) FROM {auth_integracao_session} s
               JOIN {auth_integracao_identity} i ON i.id = s.identityid
              WHERE i.partnerid = :partnerid',
            ['partnerid' => $partnerid],
        );
        $hasapp = $DB->record_exists_sql(
            'SELECT 1 FROM {auth_integracao_identity} i WHERE i.partnerid = :partnerid AND ' . app_access::condition(),
            ['partnerid' => $partnerid],
        );
        if ($cutoff > 0 || $hasapp) {
            $task = new \auth_integracao\task\revoke_sessions();
            $task->set_custom_data(['partnerid' => $partnerid, 'cutoff' => $cutoff, 'before' => time()]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        return $cutoff;
    }

    /**
     * Determine if any session for this identity still exists and remove expired bindings.
     *
     * @param int $identityid Verified local identity.
     * @return bool At least one tracked session is still live.
     */
    public static function has_active(int $identityid): bool {
        global $DB;

        $tracked = $DB->get_records(self::TABLE, ['identityid' => $identityid], '', 'id, sessionhash');
        if (!$tracked) {
            return false;
        }
        $userid = $DB->get_field('auth_integracao_identity', 'userid', ['id' => $identityid]);
        $sessions = $userid ? self::user_sessions((int) $userid) : [];
        $active = false;
        foreach ($tracked as $item) {
            if (isset($sessions[$item->sessionhash])) {
                $active = true;
            } else {
                $DB->delete_records(self::TABLE, ['id' => $item->id]);
            }
        }
        return $active;
    }

    /**
     * Apply a confirmed origin status to the exact identity and credential that were checked.
     *
     * @param int $identityid Local identity checked by the polling task.
     * @param string $expectedproof Encrypted proof snapshot.
     * @param string $expectedtoken Encrypted REST credential snapshot.
     * @param string $status Authenticated origin status.
     * @return bool Whether this result was applied to the current state.
     */
    public static function apply_status(int $identityid, string $expectedproof, string $expectedtoken, string $status): bool {
        global $DB;

        $blocked = ['suspended', 'not_in_cohort', 'invalid_login', 'unconfirmed'];
        if ($expectedproof === '' || $expectedtoken === '' || ($status !== 'ok' && !in_array($status, $blocked, true))) {
            return false;
        }
        $lock = lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $identity = $DB->get_record('auth_integracao_identity', ['id' => $identityid]);
            if (!$identity || empty($identity->partnerid) || ($identity->statusproof ?? null) !== $expectedproof) {
                return false;
            }
            $partnerid = (int) $identity->partnerid;
            $link = connection::get($partnerid);
            if (
                empty($link->profileenabled) || ($link->remotetoken ?? null) !== $expectedtoken
                || !$DB->record_exists('auth_integracao_partner', ['id' => $partnerid, 'canquery' => 1])
            ) {
                return false;
            }
            $update = ['id' => $identityid, 'originsuspended' => (int) ($status !== 'ok'), 'statuschecked' => time()];
            if ($status === 'ok') {
                $update['statusconfirmed'] = time();
            }
            $DB->update_record('auth_integracao_identity', (object) $update);
            if ($status !== 'ok') {
                self::revoke_identity($identityid);
                \auth_integracao\event\access_withdrawn::raise($partnerid, ['reason' => $status], (int) $identity->userid);
            }
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * End the access of an identity that the origin has not confirmed within the configured time.
     *
     * Call it only after a check of this identity, or of its origin, has just failed.
     *
     * @param int $identityid Local identity.
     * @return bool Whether the access was ended.
     */
    public static function end_unconfirmed(int $identityid): bool {
        global $DB;

        $hours = settings::get('maxunconfirmed');
        if ($hours <= 0) {
            return false;
        }
        $lock = lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            // Read under the lock: the person may have signed in again meanwhile.
            $identity = $DB->get_record('auth_integracao_identity', ['id' => $identityid]);
            if (!$identity) {
                return false;
            }
            // A sign-in is a confirmation too; this also covers sessions started before the time was recorded.
            $confirmed = max((int) $identity->statusconfirmed, (int) $DB->get_field(
                self::TABLE,
                'MAX(timecreated)',
                ['identityid' => $identityid],
            ));
            if ($confirmed === 0 || $confirmed > time() - $hours * HOURSECS) {
                return false;
            }
            self::revoke_identity($identityid);
            \auth_integracao\event\access_withdrawn::raise(
                (int) $identity->partnerid,
                ['reason' => 'unconfirmed_origin'],
                (int) $identity->userid,
            );
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Use the active Moodle session handler without copying session identifiers into plugin data.
     *
     * @param string $column Fixed identity or integration SQL column.
     * @param int $id Local identity or partner ID.
     * @param int|null $cutoff Newer tracked sessions are outside the revocation.
     * @return int Number of sessions terminated.
     */
    private static function revoke(string $column, int $id, ?int $cutoff = null): int {
        global $DB;

        $condition = $cutoff === null ? '' : 'AND s.id <= :cutoff';
        $params = $cutoff === null ? ['id' => $id] : ['id' => $id, 'cutoff' => $cutoff];
        $tracked = $DB->get_records_sql(
            "SELECT s.id, s.sessionhash, i.userid
               FROM {" . self::TABLE . "} s
               JOIN {auth_integracao_identity} i ON i.id = s.identityid
              WHERE $column = :id $condition
           ORDER BY i.userid, s.id",
            $params,
        );

        $destroyed = 0;
        $userid = null;
        $sessions = [];
        $failed = false;
        foreach ($tracked as $item) {
            if ($userid !== (int) $item->userid) {
                $userid = (int) $item->userid;
                $sessions = self::user_sessions($userid);
            }
            $sid = $sessions[$item->sessionhash] ?? null;
            if ($sid !== null) {
                if (manager::destroy($sid)) {
                    $destroyed++;
                } else if (manager::session_exists($sid)) {
                    $failed = true;
                    continue;
                }
            }
            $DB->delete_records(self::TABLE, ['id' => $item->id]);
        }
        if ($failed) {
            throw new \moodle_exception('sessionterminationfailed', 'auth_integracao');
        }
        return $destroyed;
    }

    /**
     * Resolve non-replayable session keys via the configured Moodle handler.
     *
     * @param int $userid Destination account.
     * @return array Session hashes mapped to native session IDs only in memory.
     */
    private static function user_sessions(int $userid): array {
        $sessions = [];
        foreach (manager::get_sessions_by_userid($userid) as $session) {
            $sessions[hash('sha256', $session->sid)] = $session->sid;
        }
        return $sessions;
    }
}
