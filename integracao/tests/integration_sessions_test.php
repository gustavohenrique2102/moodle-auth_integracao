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
 * Tests for selective termination of institutional login sessions.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\connection;
use auth_integracao\local\integration_sessions;
use auth_integracao\local\partner_login;
use core\session\manager;
use core\tests\session\mock_handler;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test selective session tracking and termination with Moodle's session test handler.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
final class integration_sessions_test extends \advanced_testcase {
    /**
     * Revoking an identity leaves other institutional and personal sessions on the same account intact.
     */
    public function test_revokes_only_sessions_bound_to_the_identity(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $userid = (int) $user->id;
        [$identitya, $bindinga] = $this->identity_fixture($userid, 'a');
        [$identityb, $bindingb] = $this->identity_fixture($userid, 'b');
        $handler = new mock_handler();

        $sid = session_id();
        try {
            foreach (['session-a1', 'session-a2', 'session-b1', 'session-local'] as $fixture) {
                $handler->add_test_session((object) ['userid' => $userid, 'sid' => $fixture]);
            }
            session_id('session-a1');
            integration_sessions::track($identitya, $userid, $bindinga);
            session_id('session-a2');
            integration_sessions::track($identitya, $userid, $bindinga);
            session_id('session-b1');
            integration_sessions::track($identityb, $userid, $bindingb);
        } finally {
            session_id($sid);
        }

        $this->assertCount(3, $DB->get_records('auth_integracao_session'));
        $this->assertSame(2, integration_sessions::revoke_identity($identitya));
        $this->assertFalse(manager::session_exists('session-a1'));
        $this->assertFalse(manager::session_exists('session-a2'));
        $this->assertTrue(manager::session_exists('session-b1'));
        $this->assertTrue(manager::session_exists('session-local'));
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $userid]));
    }

    /**
     * A replaced credential cannot create a new binding, and integration revocation reaches every linked account.
     */
    public function test_revokes_the_integration_and_rejects_a_replaced_binding(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $userid = (int) $user->id;
        $otherid = (int) $other->id;
        [$identity, $binding, $partnerid] = $this->identity_fixture($userid, 'a');
        $otheridentity = $this->insert_identity($otherid, $partnerid);
        $handler = new mock_handler();
        $handler->add_test_session((object) ['userid' => $userid, 'sid' => 'first-account']);
        $handler->add_test_session((object) ['userid' => $otherid, 'sid' => 'second-account']);
        $handler->add_test_session((object) ['userid' => $userid, 'sid' => 'local-account']);

        $sid = session_id();
        try {
            $this->setUser($user);
            session_id('first-account');
            integration_sessions::track($identity, $userid, $binding);
            $this->setUser($other);
            session_id('second-account');
            integration_sessions::track($otheridentity, $otherid, $binding);
            $DB->set_field('auth_integracao_connection', 'remotetoken', 'replaced', ['partnerid' => $partnerid]);
            try {
                integration_sessions::track($otheridentity, $otherid, $binding);
                $this->fail('An expired credential unexpectedly accepted a session binding.');
            } catch (\moodle_exception $exception) {
                $this->assertSame('authorizationexpired', $exception->errorcode);
            }
        } finally {
            session_id($sid);
        }

        // Revocation is queued durably, so a session-store failure is retried by the task.
        $this->assertGreaterThan(0, integration_sessions::queue_integration_revocation($partnerid));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\auth_integracao\task\revoke_sessions::class));
        $this->runAdhocTasks(\auth_integracao\task\revoke_sessions::class);
        $this->assertFalse(manager::session_exists('first-account'));
        $this->assertFalse(manager::session_exists('second-account'));
        $this->assertTrue(manager::session_exists('local-account'));
        $this->assertCount(0, $DB->get_records('auth_integracao_session'));
    }

    /**
     * Status confirmations reject stale snapshots and only change the institutional identity.
     */
    public function test_origin_status_applies_only_to_the_current_proof(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $userid = (int) $user->id;
        [$identityid, $binding, $partnerid] = $this->identity_fixture($userid, 'a');
        $token = connection::get($partnerid)->remotetoken;
        $proof = \core\encryption::encrypt('synthetic-origin-proof');
        $DB->set_field('auth_integracao_identity', 'statusproof', $proof, ['id' => $identityid]);
        $handler = new mock_handler();
        $handler->add_test_session((object) ['userid' => $userid, 'sid' => 'tracked']);
        $handler->add_test_session((object) ['userid' => $userid, 'sid' => 'expired']);
        $handler->add_test_session((object) ['userid' => $userid, 'sid' => 'local']);

        $sid = session_id();
        try {
            foreach (['tracked', 'expired'] as $fixture) {
                session_id($fixture);
                integration_sessions::track($identityid, $userid, $binding);
            }
        } finally {
            session_id($sid);
        }

        manager::destroy('expired');
        $this->assertTrue(integration_sessions::has_active($identityid));
        $this->assertEquals(1, $DB->count_records('auth_integracao_session', ['identityid' => $identityid]));
        $this->assertFalse(integration_sessions::apply_status($identityid, 'stale-proof', $token, 'suspended'));
        $this->assertFalse(integration_sessions::apply_status($identityid, $proof, 'stale-token', 'suspended'));
        $this->assertFalse(integration_sessions::apply_status($identityid, $proof, $token, 'invalidtoken'));
        $this->assertTrue(manager::session_exists('tracked'));

        $this->assertTrue(integration_sessions::apply_status($identityid, $proof, $token, 'suspended'));
        $this->assertFalse(integration_sessions::has_active($identityid));
        $this->assertFalse(manager::session_exists('tracked'));
        $this->assertTrue(manager::session_exists('local'));
        $this->assertEquals(1, $DB->get_field('auth_integracao_identity', 'originsuspended', ['id' => $identityid]));
        $this->assertGreaterThan(0, $DB->get_field('auth_integracao_identity', 'statuschecked', ['id' => $identityid]));
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $userid]));

        $DB->set_field('user', 'suspended', 1, ['id' => $userid]);
        $this->assertTrue(integration_sessions::apply_status($identityid, $proof, $token, 'ok'));
        $this->assertEquals(0, $DB->get_field('auth_integracao_identity', 'originsuspended', ['id' => $identityid]));
        $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $userid]));
    }

    /**
     * Create a paired integration and a local identity bound to its current credential.
     *
     * @param int $userid Local Moodle user.
     * @param string $origin Distinct fixture hostname prefix.
     * @return array{int, string, int} Identity ID, authorization binding, partner ID.
     */
    private function identity_fixture(int $userid, string $origin): array {
        global $DB;

        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Institution ' . $origin,
            'baseurl' => 'https://' . $origin . '.example.test',
            'canquery' => 1,
        ]);
        $token = \core\encryption::encrypt(str_repeat('f', 32));
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid,
            'remotetoken' => $token,
            'profileenabled' => 1,
        ]);
        $partner = connection::require_direction($partnerid, 'canquery');
        return [
            $this->insert_identity($userid, $partnerid),
            partner_login::authorization_binding($partner, $token),
            $partnerid,
        ];
    }

    /**
     * Link an existing account to an integration.
     *
     * @param int $userid Existing destination account.
     * @param int $partnerid Authorised source platform.
     * @return int Inserted identity ID.
     */
    private function insert_identity(int $userid, int $partnerid): int {
        global $DB;

        return (int) $DB->insert_record('auth_integracao_identity', (object) [
            'userid' => $userid,
            'partnerid' => $partnerid,
            'originkey' => hash('sha256', $partnerid . ':' . $userid),
        ]);
    }
}
