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
 * Tests for unidirectional PKCE pairing, catalogue discovery and cohort-gated origin authentication.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\connection;
use auth_integracao\local\pairing;
use auth_integracao\local\field_catalogue;
use auth_integracao\local\institutional_client;

/**
 * Verify PKCE pairing, origin cohort gating before reading personal fields, and protected partner deletion.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class connection_test extends \advanced_testcase {
    /**
     * Enable HTTPS wwwroot and auth_integracao for pairing tests.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();

        $CFG->wwwroot = 'https://origin.example.test';
        set_config('auth', 'manual,integracao');
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');
    }

    /**
     * Test the full 3-step unidirectional PKCE pairing handshake without reverse HTTP callbacks.
     */
    public function test_unidirectional_pkce_pairing_and_wrong_verifier_rejection(): void {
        global $CFG, $DB;

        $cpffield = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'cpf',
            'name' => 'CPF',
            'param2' => 14,
            'visible' => 1,
        ]);
        $cohort = $this->getDataGenerator()->create_cohort(['name' => 'Eligible Members']);

        // Create partner record representing the bidirectional test setup on simulated URLs.
        $originpartnerid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Destination Site',
            'baseurl' => 'https://destination.example.test',
            'canquery' => 0,
            'allowquery' => 1,
        ]);
        connection::save_publication($originpartnerid, [(int) $cpffield->id], [(int) $cohort->id]);
        $originlink = connection::get($originpartnerid);
        $legacyservice = $DB->get_record('external_services', ['shortname' => 'auth_integracao_catalogue'], '*', MUST_EXIST);
        $this->assertSame(['auth_integracao_catalogue'], $DB->get_fieldset_select(
            'external_services_functions',
            'functionname',
            'externalserviceid = ?',
            [$legacyservice->id],
        ));
        $legacytoken = \core_external\util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $legacyservice,
            (int) $originlink->serviceuserid,
            \context_system::instance(),
        );
        $this->assertTrue(connection::is_published($originlink));
        $this->assertFalse(connection::is_profile_published($originlink));

        // Simulate Destination generating Step 1 PKCE pairing request.
        $CFG->wwwroot = 'https://destination.example.test';
        $destpartnerid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Origin Site',
            'baseurl' => 'https://origin.example.test',
            'canquery' => 1,
            'allowquery' => 0,
        ]);
        $request = pairing::create_pairing_request($destpartnerid);
        $requestcode = institutional_client::encode($request);

        // Simulate Origin issuing Step 2 one-time invitation bound to the PKCE challenge.
        $CFG->wwwroot = 'https://origin.example.test';
        $decodedrequest = institutional_client::decode_request($requestcode);
        $invitation = pairing::issue($originpartnerid, $decodedrequest);
        $originlink = connection::get($originpartnerid);

        // Attempt redemption with a wrong verifier must fail and keep invitation unredeemed or denied.
        try {
            pairing::redeem(
                (int) $originlink->serviceuserid,
                'https://destination.example.test',
                $invitation['proof'],
                str_repeat('a', 64),
            );
            $this->fail('Redemption succeeded with an invalid PKCE verifier.');
        } catch (\moodle_exception $e) {
            $this->assertSame('connectiondenied', $e->errorcode);
        }

        // Redeem with the genuine secret verifier stored only at the destination.
        $CFG->wwwroot = 'https://destination.example.test';
        $verifier = pairing::pending_verifier($destpartnerid, $invitation['challenge']);
        $CFG->wwwroot = 'https://origin.example.test';
        $permanenttoken = pairing::redeem(
            (int) $originlink->serviceuserid,
            'https://destination.example.test',
            $invitation['proof'],
            $verifier,
        );
        $this->assertSame(32, strlen($permanenttoken));
        $this->assertTrue(ctype_xdigit($permanenttoken));
        $profileservice = $DB->get_record('external_services', ['shortname' => 'auth_integracao_profile'], '*', MUST_EXIST);
        $this->assertTrue($DB->record_exists('external_tokens', [
            'token' => $permanenttoken,
            'externalserviceid' => $profileservice->id,
        ]));
        $this->assertTrue(connection::is_profile_published($originlink));
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $legacytoken]));
        connection::store_remote($destpartnerid, 'https://origin.example.test', $permanenttoken, $invitation['challenge'], true);
        $this->assertEquals(1, connection::get($destpartnerid)->profileenabled);

        // Reusing the one-time proof must be rejected immediately.
        try {
            pairing::redeem(
                (int) $originlink->serviceuserid,
                'https://destination.example.test',
                $invitation['proof'],
                $verifier,
            );
            $this->fail('One-time invitation proof was accepted twice.');
        } catch (\moodle_exception $e) {
            $this->assertSame('connectiondenied', $e->errorcode);
        }

        // Provisioning does not accept site policies on behalf of the service account.
        $this->assertEquals(0, $DB->get_field('user', 'policyagreed', ['id' => $originlink->serviceuserid]));

        // Catalogue returns the published CPF definition.
        $catalogue = connection::catalogue((int) $originlink->serviceuserid);
        $this->assertCount(1, $catalogue);
        $this->assertSame('cpf', $catalogue[0]['shortname']);

        $token = $DB->get_record('external_tokens', ['token' => $permanenttoken], '*', MUST_EXIST);
        $earlierexpiry = time() + HOURSECS;
        $DB->set_field('external_tokens', 'validuntil', $earlierexpiry, ['id' => $token->id]);
        connection::revoke($originpartnerid);
        $this->assertFalse(connection::is_published($originlink));
        $retiredservice = $DB->get_record('external_services', ['shortname' => 'auth_integracao_retired'], '*', MUST_EXIST);
        $retiredtoken = $DB->get_record('external_tokens', ['token' => $permanenttoken], '*', MUST_EXIST);
        $this->assertEquals($token->id, $retiredtoken->id);
        $this->assertEquals($retiredservice->id, $retiredtoken->externalserviceid);
        $this->assertEquals($earlierexpiry, $retiredtoken->validuntil);
        $this->assertTrue($DB->record_exists('external_services_users', [
            'externalserviceid' => $retiredservice->id,
            'userid' => $originlink->serviceuserid,
        ]));

        $replacementverifier = str_repeat('d', 64);
        $decodedrequest['challenge'] = hash('sha256', $replacementverifier);
        $replacementinvitation = pairing::issue($originpartnerid, $decodedrequest);
        $replacement = pairing::redeem(
            (int) $originlink->serviceuserid,
            'https://destination.example.test',
            $replacementinvitation['proof'],
            $replacementverifier,
        );
        $this->assertTrue(connection::is_profile_published($originlink));
        $originpartner = $DB->get_record('auth_integracao_partner', ['id' => $originpartnerid], '*', MUST_EXIST);
        $originpartner->allowquery = 0;
        $before = time();
        connection::save_partner($originpartner);
        $this->assertFalse(connection::is_profile_published($originlink));
        $replacement = $DB->get_record('external_tokens', ['token' => $replacement], '*', MUST_EXIST);
        $this->assertEquals($retiredservice->id, $replacement->externalserviceid);
        $this->assertGreaterThanOrEqual($before + 7 * DAYSECS, (int) $replacement->validuntil);
        $this->assertLessThanOrEqual(time() + 7 * DAYSECS, (int) $replacement->validuntil);

        connection::delete_partner($originpartnerid);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $retiredtoken->id]));
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $replacement->id]));
        connection::disconnect($destpartnerid);
        $this->assertEquals(0, connection::get($destpartnerid)->profileenabled);
    }

    /**
     * Protected deletion allows deleting unused partners and blocks deletion once an account is linked.
     */
    public function test_protected_partner_deletion(): void {
        global $DB;

        $partnerid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Temporary Partner',
            'baseurl' => 'https://temp.example.test',
            'canquery' => 1,
            'allowquery' => 0,
        ]);
        $this->assertFalse(connection::has_linked_users($partnerid));
        connection::delete_partner($partnerid);
        $this->assertFalse($DB->record_exists('auth_integracao_partner', ['id' => $partnerid]));

        $activeid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Active Partner',
            'baseurl' => 'https://active.example.test',
            'canquery' => 1,
            'allowquery' => 0,
        ]);
        $user = $this->getDataGenerator()->create_user(['auth' => 'integracao']);
        $DB->insert_record('auth_integracao_identity', (object) [
            'userid' => $user->id,
            'partnerid' => $activeid,
            'originkey' => hash('sha256', 'active-key'),
            'originsuspended' => 0,
        ]);
        $this->assertTrue(connection::has_linked_users($activeid));

        $this->expectException(\moodle_exception::class);
        connection::delete_partner($activeid);
    }
}
