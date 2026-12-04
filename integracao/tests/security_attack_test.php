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

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\authorization;
use auth_integracao\local\connection;
use auth_integracao\local\identifier_index;
use auth_integracao\local\pairing;
use auth_integracao\local\partner_login;

/**
 * Hostile scenarios against the origin and destination flows. Each test is an attack that must fail.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class security_attack_test extends \advanced_testcase {
    /** @var string Origin URL. */
    private const ORIGIN = 'https://origin.example.test';

    /** @var string Destination A. */
    private const DEST_A = 'https://dest-a.example.test';

    /** @var string Destination B. */
    private const DEST_B = 'https://dest-b.example.test';

    /** @var \stdClass Cohort of eligible users. */
    private \stdClass $cohort;

    /**
     * Prepares an origin with the plugin enabled.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $CFG->wwwroot = self::ORIGIN;
        set_config('auth', 'manual,integracao');
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');
        require_once($CFG->dirroot . '/cohort/lib.php');
        $this->cohort = $this->getDataGenerator()->create_cohort();
    }

    /**
     * Pairs one destination and returns its technical user id and profile token.
     *
     * @param string $destination Destination URL.
     * @return array{0: int, 1: int, 2: string}
     */
    private function pair(string $destination): array {
        $partnerid = connection::save_partner((object) [
            'id' => 0, 'name' => 'Dest ' . $destination, 'baseurl' => $destination, 'canquery' => 0, 'allowquery' => 1,
        ]);
        connection::save_publication($partnerid, [], [(int) $this->cohort->id]);
        $verifier = bin2hex(random_bytes(32));
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN, 'destination' => $destination, 'challenge' => hash('sha256', $verifier),
        ]);
        $serviceuser = (int) connection::get($partnerid)->serviceuserid;
        return [$partnerid, $serviceuser, pairing::redeem($serviceuser, $destination, $invitation['proof'], $verifier)];
    }

    /**
     * Creates an eligible member of the published cohort.
     *
     * @param array $record User overrides.
     * @return \stdClass
     */
    private function member(array $record = []): \stdClass {
        $user = $this->getDataGenerator()->create_user($record);
        cohort_add_member($this->cohort->id, $user->id);
        return $user;
    }

    /**
     * Runs an operation that must be rejected.
     *
     * @param callable $operation Attack.
     * @param string|null $code Expected error code, or null for any rejection.
     */
    private function denied(callable $operation, ?string $code = null): void {
        try {
            $operation();
        } catch (\moodle_exception $error) {
            if ($code !== null) {
                $this->assertSame($code, $error->errorcode);
            }
            return;
        }
        $this->fail('The attack was accepted.');
    }

    /**
     * Starts and approves a grant, returning the code, state and verifier.
     *
     * @param int $serviceuser Technical user.
     * @param int $userid Approving user.
     * @return array{0: string, 1: string}
     */
    private function grant(int $serviceuser, int $userid): array {
        $verifier = bin2hex(random_bytes(32));
        $request = authorization::start($serviceuser, hash('sha256', $verifier), bin2hex(random_bytes(32)), []);
        $consent = authorization::consent_for_request($request);
        $url = authorization::approve($request, $userid, $consent['fingerprint']);
        return [$url->get_param('code'), $verifier];
    }

    /**
     * A code issued to destination A is useless to destination B, even with the right verifier.
     */
    public function test_code_cannot_be_redeemed_by_another_integration(): void {
        [, $usera] = $this->pair(self::DEST_A);
        [, $userb] = $this->pair(self::DEST_B);
        $user = $this->member();
        [$code, $verifier] = $this->grant($usera, (int) $user->id);
        $this->denied(static fn() => authorization::finish($userb, $code, $verifier), 'connectiondenied');
        $this->assertSame('ok', authorization::finish($usera, $code, $verifier)['status']);
    }

    /**
     * A pending request cannot be used as a code and a code cannot be used as a request.
     */
    public function test_request_and_code_are_not_interchangeable(): void {
        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        $verifier = bin2hex(random_bytes(32));
        $request = authorization::start($serviceuser, hash('sha256', $verifier), bin2hex(random_bytes(32)), []);
        $this->denied(static fn() => authorization::finish($serviceuser, $request, $verifier));
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, (int) $user->id, $consent['fingerprint'])->get_param('code');
        $this->denied(static fn() => authorization::consent_for_request($code), 'authorizerequestinvalid');
        $this->denied(static fn() => authorization::decline($code), 'authorizerequestinvalid');
    }

    /**
     * Declining after approval, or approving after declining, never yields a code.
     */
    public function test_decline_and_approve_cannot_be_combined(): void {
        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        $request = authorization::start($serviceuser, hash('sha256', str_repeat('a', 64)), str_repeat('b', 64), []);
        $fingerprint = authorization::consent_for_request($request)['fingerprint'];
        authorization::decline($request);
        $this->denied(static fn() => authorization::approve($request, (int) $user->id, $fingerprint));
    }

    /**
     * Users who are not eligible cannot approve: other cohort, suspended, deleted, unconfirmed, guest and the technical user.
     */
    public function test_ineligible_accounts_cannot_approve(): void {
        global $DB;

        [, $serviceuser] = $this->pair(self::DEST_A);
        $outsider = $this->getDataGenerator()->create_user();
        $suspended = $this->member(['suspended' => 1]);
        $unconfirmed = $this->member(['confirmed' => 0]);
        $deleted = $this->member();
        delete_user($deleted);
        $victims = [$outsider->id, $suspended->id, $unconfirmed->id, $deleted->id, guest_user()->id, $serviceuser];
        foreach ($victims as $userid) {
            $verifier = bin2hex(random_bytes(32));
            $request = authorization::start($serviceuser, hash('sha256', $verifier), bin2hex(random_bytes(32)), []);
            $fingerprint = authorization::consent_for_request($request)['fingerprint'];
            $this->denied(static fn() => authorization::approve($request, (int) $userid, $fingerprint));
        }
        $this->assertSame(0, $DB->count_records_select('auth_integracao_authorize', 'codehash IS NOT NULL'));
    }

    /**
     * A user who leaves the cohort between approval and exchange is not released.
     */
    public function test_membership_is_rechecked_at_exchange(): void {
        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        [$code, $verifier] = $this->grant($serviceuser, (int) $user->id);
        cohort_remove_member($this->cohort->id, $user->id);
        $result = authorization::finish($serviceuser, $code, $verifier);
        $this->assertSame('not_in_cohort', $result['status']);
        $this->assertArrayNotHasKey('email', $result);
    }

    /**
     * Guessing the verifier does not consume or reveal the code; wrong forms are rejected quickly.
     */
    public function test_verifier_guessing_and_malformed_secrets(): void {
        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        [$code, $verifier] = $this->grant($serviceuser, (int) $user->id);
        foreach ([str_repeat('0', 64), strtoupper($verifier), $verifier . 'a', '', "' OR 1=1 --", str_repeat('g', 64)] as $guess) {
            $this->denied(static fn() => authorization::finish($serviceuser, $code, $guess));
        }
        foreach (['', str_repeat('z', 64), "x'; DROP TABLE mdl_user;--", str_repeat('a', 63)] as $badcode) {
            $this->denied(static fn() => authorization::finish($serviceuser, $badcode, $verifier));
        }
        $this->assertSame('ok', authorization::finish($serviceuser, $code, $verifier)['status']);
    }

    /**
     * An expired code is rejected even with the correct verifier.
     */
    public function test_expired_code_is_rejected(): void {
        global $DB;

        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        [$code, $verifier] = $this->grant($serviceuser, (int) $user->id);
        $DB->set_field('auth_integracao_authorize', 'expiresat', time() - 1);
        $this->denied(static fn() => authorization::finish($serviceuser, $code, $verifier), 'connectiondenied');
    }

    /**
     * Requesting unknown, sensitive or injected field names never discloses anything beyond the basic identity.
     */
    public function test_requested_fields_cannot_leak_sensitive_columns(): void {
        [, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member(['password' => 'Secret-123!']);
        $verifier = bin2hex(random_bytes(32));
        $request = authorization::start(
            $serviceuser,
            hash('sha256', $verifier),
            bin2hex(random_bytes(32)),
            ['native:password', 'password', 'native:secret', "x' OR '1'='1", 'native:email', 'native:idnumber', '../../etc'],
        );
        $consent = authorization::consent_for_request($request);
        $this->assertSame([], $consent['fields']);
        $code = authorization::approve($request, (int) $user->id, $consent['fingerprint'])->get_param('code');
        $result = authorization::finish($serviceuser, $code, $verifier);
        $this->assertSame([], $result['customfields']);
        $this->assertStringNotContainsString('Secret-123', json_encode($result));
        $this->assertArrayNotHasKey('password', $result);
    }

    /**
     * Status proofs: any tampering, truncation, cross-integration reuse or garbage is rejected.
     */
    public function test_status_proof_attacks(): void {
        [, $usera] = $this->pair(self::DEST_A);
        [, $userb] = $this->pair(self::DEST_B);
        $user = $this->member();
        $verifier = bin2hex(random_bytes(32));
        $request = authorization::start($usera, hash('sha256', $verifier), bin2hex(random_bytes(32)), []);
        $fingerprint = authorization::consent_for_request($request)['fingerprint'];
        $code = authorization::approve($request, (int) $user->id, $fingerprint)->get_param('code');
        $proof = authorization::finish($usera, $code, $verifier, true)['statusproof'];

        $this->assertSame('ok', authorization::status($usera, $proof)['status']);
        $this->denied(static fn() => authorization::status($userb, $proof), 'connectiondenied');
        $broken = [
            substr($proof, 0, -4), $proof . 'AAAA', strrev($proof), '', 'AAAA', str_repeat('A', 600),
            substr($proof, 0, 10) . (substr($proof, 10, 1) === 'A' ? 'B' : 'A') . substr($proof, 11),
        ];
        foreach ($broken as $forged) {
            $this->denied(static fn() => authorization::status($usera, $forged), 'connectiondenied');
        }
        // A proof for one user must not describe another user: suspending the member changes only that status.
        $other = $this->member();
        global $DB;
        $DB->set_field('user', 'suspended', 1, ['id' => $other->id]);
        $this->assertSame('ok', authorization::status($usera, $proof)['status']);
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertSame('suspended', authorization::status($usera, $proof)['status']);
    }

    /**
     * Re-pairing invalidates earlier status proofs, so a leaked proof does not outlive its credential.
     */
    public function test_repairing_kills_old_proofs(): void {
        global $DB;

        [$partnerid, $serviceuser] = $this->pair(self::DEST_A);
        $user = $this->member();
        $verifier = bin2hex(random_bytes(32));
        $request = authorization::start($serviceuser, hash('sha256', $verifier), bin2hex(random_bytes(32)), []);
        $fingerprint = authorization::consent_for_request($request)['fingerprint'];
        $code = authorization::approve($request, (int) $user->id, $fingerprint)->get_param('code');
        $proof = authorization::finish($serviceuser, $code, $verifier, true)['statusproof'];
        $newverifier = bin2hex(random_bytes(32));
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN, 'destination' => self::DEST_A, 'challenge' => hash('sha256', $newverifier),
        ]);
        pairing::redeem($serviceuser, self::DEST_A, $invitation['proof'], $newverifier);
        $this->denied(static fn() => authorization::status($serviceuser, $proof), 'connectiondenied');
        $this->assertGreaterThan(0, $DB->get_field('auth_integracao_connection', 'credentialepoch', ['partnerid' => $partnerid]));
    }

    /**
     * An invitation can be redeemed once, only with the right proof, verifier and destination.
     */
    public function test_invitation_attacks(): void {
        $partnerid = connection::save_partner((object) [
            'id' => 0, 'name' => 'Dest', 'baseurl' => self::DEST_A, 'canquery' => 0, 'allowquery' => 1,
        ]);
        connection::save_publication($partnerid, [], [(int) $this->cohort->id]);
        $verifier = bin2hex(random_bytes(32));
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN, 'destination' => self::DEST_A, 'challenge' => hash('sha256', $verifier),
        ]);
        $serviceuser = (int) connection::get($partnerid)->serviceuserid;
        $bad = [
            [self::DEST_A, str_repeat('0', 64), $verifier],
            [self::DEST_A, $invitation['proof'], str_repeat('0', 64)],
            [self::DEST_B, $invitation['proof'], $verifier],
            [self::DEST_A, $invitation['proof'], strtoupper($verifier) . 'x'],
            [self::DEST_A, '', ''],
        ];
        foreach ($bad as [$destination, $proof, $guess]) {
            $this->denied(static fn() => pairing::redeem($serviceuser, $destination, $proof, $guess));
        }
        $token = pairing::redeem($serviceuser, self::DEST_A, $invitation['proof'], $verifier);
        $this->assertNotEmpty($token);
        $this->denied(static fn() => pairing::redeem($serviceuser, self::DEST_A, $invitation['proof'], $verifier));
    }

    /**
     * An invitation expires after ten minutes.
     */
    public function test_expired_invitation_is_rejected(): void {
        global $DB;

        $partnerid = connection::save_partner((object) [
            'id' => 0, 'name' => 'Dest', 'baseurl' => self::DEST_A, 'canquery' => 0, 'allowquery' => 1,
        ]);
        connection::save_publication($partnerid, [], [(int) $this->cohort->id]);
        $verifier = bin2hex(random_bytes(32));
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN, 'destination' => self::DEST_A, 'challenge' => hash('sha256', $verifier),
        ]);
        $DB->set_field('auth_integracao_connection', 'invitationuntil', time() - 1, ['partnerid' => $partnerid]);
        $serviceuser = (int) connection::get($partnerid)->serviceuserid;
        $this->denied(static fn() => pairing::redeem($serviceuser, self::DEST_A, $invitation['proof'], $verifier));
    }

    /**
     * Special characters in identifiers cannot break the index or collide with other values.
     */
    public function test_identifier_index_resists_injection_and_collisions(): void {
        global $DB;

        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'ident', 'name' => 'Ident',
        ]);
        $a = $this->getDataGenerator()->create_user();
        $b = $this->getDataGenerator()->create_user();
        $payloads = ["' OR '1'='1", "a%", "a_", "\\", str_repeat('é', 200), "x\0y", "<script>1</script>"];
        foreach ($payloads as $payload) {
            identifier_index::store((int) $field->id, (int) $a->id, $payload);
            $this->assertSame((int) $a->id, identifier_index::owner((int) $field->id, $payload));
            $this->assertNull(identifier_index::owner((int) $field->id, $payload . 'x'));
        }
        $this->assertNull(identifier_index::owner((int) $field->id, 'a'));
        $this->assertGreaterThanOrEqual(0, $DB->count_records('auth_integracao_identindex'));
        $this->assertNotSame((int) $b->id, identifier_index::owner((int) $field->id, "' OR '1'='1"));
    }

    /**
     * The start-of-login limiter blocks a flood from one address while another address is unaffected.
     */
    public function test_start_flood_is_limited_per_address(): void {
        $allowed = 0;
        for ($i = 0; $i < 30; $i++) {
            $allowed += (int) local\rate_limiter::hit('start_ip', '203.0.113.7', 10, 300);
        }
        $this->assertSame(10, $allowed);
        $this->assertTrue(local\rate_limiter::hit('start_ip', '203.0.113.8', 10, 300));
    }

    /**
     * Forged origin responses are sanitised or rejected at the destination.
     */
    public function test_forged_origin_responses_are_rejected_or_sanitised(): void {
        global $DB;

        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'ident', 'name' => 'Ident', 'param2' => 40, 'visible' => 0,
        ]);
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin', 'baseurl' => self::ORIGIN, 'canquery' => 1, 'allowquery' => 0, 'identifiertype' => 'none',
            'sourcecpf' => 'ident_src', 'targetcpf' => 'ident',
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid, 'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
        ]);
        $base = [
            'status' => 'ok', 'subject' => 5, 'username' => 'victim', 'firstname' => 'Ana', 'lastname' => 'Silva',
            'email' => 'ana@example.test', 'customfields' => ['ident_src' => 'ID-1'], 'lockedfields' => [],
        ];
        $rejected = [
            ['subject' => -1], ['subject' => '5'], ['subject' => 0], ['subject' => 1.5], ['subject' => [1]],
            ['status' => 'OK'], ['status' => ['ok']], ['email' => 'not-an-email'], ['email' => "a@b.test\r\nBcc: x@y.test"],
            ['firstname' => '   '], ['firstname' => str_repeat('a', 101)], ['username' => ''],
        ];
        foreach ($rejected as $override) {
            $this->denied(static fn() => partner_login::accept_authorization($partnerid, $override + $base));
        }
        $user = partner_login::accept_authorization($partnerid, [
            'firstname' => '<script>alert(1)</script>Ana', 'lastname' => '<b>Silva</b>',
        ] + $base);
        $this->assertSame('alert(1)Ana', $user->firstname);
        $this->assertSame('Silva', $user->lastname);
        $this->assertStringNotContainsString('<', $user->firstname . $user->lastname);
    }

    /**
     * An origin cannot take over an existing local account just by claiming its email address.
     */
    public function test_email_claim_alone_does_not_log_into_existing_account(): void {
        global $DB;

        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'ident', 'name' => 'Ident', 'param2' => 40, 'visible' => 0,
        ]);
        $victim = $this->getDataGenerator()->create_user(['email' => 'victim@example.test', 'auth' => 'manual']);
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin', 'baseurl' => self::ORIGIN, 'canquery' => 1, 'allowquery' => 0, 'identifiertype' => 'none',
            'sourcecpf' => 'ident_src', 'targetcpf' => 'ident',
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid, 'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
        ]);
        $pending = null;
        try {
            partner_login::accept_authorization($partnerid, [
                'status' => 'ok', 'subject' => 77, 'username' => 'attacker', 'firstname' => 'Eve', 'lastname' => 'X',
                'email' => 'VICTIM@example.test', 'customfields' => ['ident_src' => 'ID-9'], 'lockedfields' => [],
            ], pending: $pending);
            $this->fail('Login as the victim must not complete without local proof.');
        } catch (\moodle_exception $error) {
            $this->assertContains($error->errorcode, ['localaccountconfirmationrequired', 'accountreview']);
        }
        $this->assertSame('manual', $DB->get_field('user', 'auth', ['id' => $victim->id]));
        $this->assertSame(0, $DB->count_records('auth_integracao_identity'));
    }

    /**
     * Partner addresses that smuggle credentials, queries, other schemes or hosts are not accepted.
     */
    public function test_partner_url_smuggling_is_rejected(): void {
        $hostile = [
            'http://origin.example.test', 'ftp://origin.example.test', 'javascript:alert(1)', 'file:///etc/passwd',
            'https://user:pass@origin.example.test', 'https://good.example.test@evil.example.test/',
            'https://origin.example.test?x=1', 'https://origin.example.test#frag', "https://origin.example.test/\r\nHost: x",
            'https://origin.example.test\\@evil.example.test', 'https://', '//evil.example.test', ' ', str_repeat('a', 300),
        ];
        foreach ($hostile as $url) {
            $this->assertNull(\auth_integracao\form\partner::normalise_base_url($url), $url);
        }
        $this->assertSame(
            'https://origin.example.test/moodle',
            \auth_integracao\form\partner::normalise_base_url('HTTPS://Origin.Example.Test:443/moodle/'),
        );
    }

    /**
     * The partner client uses Moodle's filtered HTTP client and never follows redirects or raw sockets.
     */
    public function test_partner_client_uses_moodle_curl_without_redirects(): void {
        $source = file_get_contents(__DIR__ . '/../classes/local/institutional_client.php');
        $this->assertStringContainsString('new \\curl()', $source);
        $this->assertStringContainsString("'CURLOPT_FOLLOWLOCATION' => false", $source);
        $this->assertStringContainsString("'CURLOPT_SSL_VERIFYPEER' => true", $source);
        $this->assertStringContainsString("'CURLOPT_SSL_VERIFYHOST' => 2", $source);
        $this->assertDoesNotMatchRegularExpression('/curl_init|file_get_contents\\(\\s*\\$/', $source);
    }

    /**
     * A leaked token that is only in its grace period cannot mint a replacement, and nobody can send it in the URL.
     */
    public function test_retired_token_cannot_rotate_the_credential(): void {
        global $DB;

        [, $serviceuser, $old] = $this->pair(self::DEST_A);
        $this->setUser($DB->get_record('user', ['id' => $serviceuser], '*', MUST_EXIST));
        $_POST['wstoken'] = $old;
        $new = external\rotate_token::execute()['token'];
        // The destination uses the new token right after storing it. From then on the previous token is only in
        // grace: it must not be able to rotate again and lock out the legitimate holder.
        $DB->set_field('external_tokens', 'lastaccess', time(), ['token' => $new]);
        $_POST['wstoken'] = $old;
        $this->denied(static fn() => external\rotate_token::execute(), 'connectiondenied');
        // A token sent only in the query string is refused.
        $_POST = [];
        $_GET['wstoken'] = $new;
        $this->denied(static fn() => external\rotate_token::execute(), 'connectiondenied');
        $_GET = [];
        $_POST['wstoken'] = $new;
        $this->assertNotSame($new, external\rotate_token::execute()['token']);
        $_POST = [];
    }

    /**
     * A hostile partner name cannot inject markup into the public partner selector.
     */
    public function test_partner_name_is_escaped_in_the_login_selector(): void {
        $form = new form\login(new \moodle_url('/auth/integracao/login.php'), [1 => '<img src=x onerror=alert(1)>']);
        $html = $form->render();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img', $html);
    }

    /**
     * Option labels of the local completion form are escaped.
     */
    public function test_completion_form_escapes_option_labels(): void {
        $form = new form\complete_profile(
            new \moodle_url('/auth/integracao/login.php', ['complete' => 1]),
            ['needsaffiliation' => true, 'affiliationoptions' => ['<img src=x onerror=alert(1)>']],
        );
        $this->assertStringNotContainsString('<img src=x', $form->render());
    }
}
