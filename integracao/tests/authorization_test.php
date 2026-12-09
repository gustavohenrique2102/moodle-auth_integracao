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
 * Tests for native authorization grants issued to an institutional partnership.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\external\authenticate;
use auth_integracao\external\rotate_token;
use auth_integracao\local\credentials;
use auth_integracao\local\authorization;
use auth_integracao\local\connection;
use auth_integracao\local\pairing;
use core_external\external_api;

/**
 * Verify grant binding, single use, disclosure limits and cleanup at the origin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class authorization_test extends \advanced_testcase {
    /** @var string Configured origin URL. */
    private const ORIGIN = 'https://origin.example.test';

    /** @var string Configured destination URL including a Moodle subdirectory. */
    private const DESTINATION = 'https://destination.example.test/moodle';

    /**
     * Initialise an isolated Moodle origin.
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
    }

    /**
     * Moodle REST keeps a paired profile credential within its native function allowlist.
     */
    public function test_profile_credential_cannot_access_moodle_user_listing(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/webservice/rest/locallib.php');
        [, $serviceuserid, , , $profiletoken] = $this->create_origin_fixture();
        $service = $DB->get_record('external_services', ['shortname' => 'auth_integracao_profile'], '*', MUST_EXIST);
        $definitions = (new \webservice())->get_external_functions([$service->id]);
        $this->assertSame(
            [
                'auth_integracao_authenticate',
                'auth_integracao_catalogue',
                'auth_integracao_rotate_token',
                'auth_integracao_status',
            ],
            array_column($definitions, 'name'),
        );
        $retired = $DB->get_record('external_services', ['shortname' => 'auth_integracao_retired'], '*', MUST_EXIST);
        $functions = (new \webservice())->get_external_functions([$retired->id]);
        $this->assertSame(['auth_integracao_status'], array_column($functions, 'name'));
        $this->assertEquals(1, $retired->restrictedusers);
        $this->assertEquals(0, $retired->downloadfiles);
        $this->assertEquals(0, $retired->uploadfiles);
        $this->assertEquals(1, $service->restrictedusers);
        $this->assertEquals(0, $service->downloadfiles);
        $this->assertEquals(0, $service->uploadfiles);
        $this->assertFalse(is_siteadmin($serviceuserid));

        // Check the native dispatch authorization without executing or returning any external function data.
        $rest = new class (WEBSERVICE_AUTHMETHOD_PERMANENT_TOKEN) extends \webservice_rest_server {
            /**
             * Check access through Moodle's real token and function checks.
             *
             * @param string $token Moodle credential from the local test fixture.
             * @param string $functionname Requested Moodle function.
             */
            public function check_access(string $token, string $functionname): void {
                $this->token = $token;
                \core\session\manager::set_user($this->authenticate_by_token(EXTERNAL_TOKEN_PERMANENT));
                $this->functionname = $functionname;
                $this->load_function_info();
            }
        };
        $rest->check_access($profiletoken, 'auth_integracao_catalogue');
        $rest->check_access($profiletoken, 'auth_integracao_status');
        $this->assert_moodle_error(
            'accessexception',
            static fn() => $rest->check_access($profiletoken, 'core_user_get_users'),
        );
        $this->assert_moodle_error(
            'accessexception',
            static fn() => $rest->check_access($profiletoken, 'auth_integracao_redeem'),
        );
    }

    /**
     * A partner receives only requested and published fields after a one-time exchange.
     */
    public function test_verified_grant_releases_only_requested_and_published_fields(): void {
        [$partnerid, $serviceuserid, $cohort, $user] = $this->create_origin_fixture();
        $verifier = str_repeat('a', 64);
        $state = str_repeat('b', 64);
        $request = authorization::start($serviceuserid, hash('sha256', $verifier), $state, ['cpf_origem', 'privateid']);
        $consent = authorization::consent_for_request($request);
        $this->assertSame($partnerid, (int) $consent['partner']->id);
        $this->assertSame(['cpf_origem'], $consent['fields']);

        $approve = static fn() => authorization::approve($request, $user->id, $consent['fingerprint']);
        $this->assert_moodle_error('authorizeineligible', $approve);
        cohort_add_member($cohort->id, $user->id);

        $destination = $approve();
        $this->assertSame(self::DESTINATION . '/auth/integracao/login.php', $destination->out_omit_querystring());
        $this->assertSame($state, $destination->get_param('state'));
        $code = $destination->get_param('code');
        $this->assert_moodle_error('authorizerequestinvalid', $approve);
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::finish($serviceuserid, $code, str_repeat('c', 64)),
        );

        $profile = authorization::finish($serviceuserid, $code, $verifier);
        $this->assertSame([
            'status' => 'ok',
            'subject' => (int) $user->id,
            'username' => $user->username,
            'firstname' => $user->firstname,
            'lastname' => $user->lastname,
            'email' => $user->email,
            'customfields' => [['shortname' => 'cpf_origem', 'value' => 'synthetic-id', 'locked' => true]],
        ], external_api::clean_returnvalue(authenticate::execute_returns(), $profile));
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::finish($serviceuserid, $code, $verifier),
        );
    }

    /**
     * A native profile value must pass the same publication and approval gates as custom fields.
     */
    public function test_native_profile_value_requires_explicit_publication(): void {
        global $DB;
        [$partnerid, $technical, $cohort, $user] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $DB->set_field('user', 'idnumber', 'synthetic-number', ['id' => $user->id]);
        connection::save_publication($partnerid, [-101], [$cohort->id]);
        $verifier = str_repeat('a', 64);
        $request = authorization::start(
            $technical,
            hash('sha256', $verifier),
            str_repeat('b', 64),
            ['native:idnumber', 'native:department'],
        );
        $consent = authorization::consent_for_request($request);
        $this->assertSame([get_string('idnumber')], $consent['fields']);
        $redirect = authorization::approve($request, $user->id, $consent['fingerprint']);
        $profile = authorization::finish($technical, $redirect->get_param('code'), $verifier);
        $this->assertSame(
            [['shortname' => 'native:idnumber', 'value' => 'synthetic-number', 'locked' => false]],
            external_api::clean_returnvalue(authenticate::execute_returns(), $profile)['customfields'],
        );
    }

    /**
     * Refusing disclosure returns only the destination's session binding and consumes the request.
     */
    public function test_declining_disclosure_never_issues_a_code(): void {
        global $USER;

        [, $serviceuserid, , $user] = $this->create_origin_fixture();
        $this->setUser($user);
        $state = str_repeat('b', 64);
        $request = authorization::start($serviceuserid, str_repeat('a', 64), $state, ['cpf_origem']);
        $callback = authorization::decline($request);

        $this->assertSame(self::DESTINATION . '/auth/integracao/login.php', $callback->out_omit_querystring());
        $this->assertEquals(['declined' => 1, 'state' => $state], $callback->params());
        $this->assertSame($user->id, $USER->id);
        $this->assert_moodle_error(
            'authorizerequestinvalid',
            static fn() => authorization::consent_for_request($request),
        );
    }

    /**
     * Approval requires a refreshed list after publication changes.
     */
    public function test_consent_tracks_publication_and_bounds_disclosure(): void {
        global $DB;

        [$partnerid, $serviceuserid, $cohort, $user] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $verifier = str_repeat('a', 64);
        $request = authorization::start($serviceuserid, hash('sha256', $verifier), str_repeat('b', 64), ['cpf_origem']);
        $consent = authorization::consent_for_request($request);
        connection::save_publication($partnerid, [], [(int) $cohort->id]);
        $this->assert_moodle_error(
            'authorizechanged',
            static fn() => authorization::approve($request, $user->id, $consent['fingerprint']),
        );
        $updated = authorization::consent_for_request($request);
        $this->assertSame([], $updated['fields']);
        $code = authorization::approve($request, $user->id, $updated['fingerprint'])->get_param('code');

        $fieldid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf_origem'], MUST_EXIST);
        connection::save_publication($partnerid, [$fieldid], [(int) $cohort->id]);
        $profile = authorization::finish($serviceuserid, $code, $verifier);
        $this->assertSame('ok', $profile['status']);
        $this->assertSame([], $profile['customfields']);
    }

    /**
     * A grant cannot release personal data after loss of cohort eligibility or credential revocation.
     */
    public function test_disclosure_rechecks_cohort_and_valid_credential(): void {
        [$partnerid, $serviceuserid, $cohort, $user] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $verifier = str_repeat('a', 64);
        $challenge = hash('sha256', $verifier);
        $state = str_repeat('b', 64);
        $request = authorization::start($serviceuserid, $challenge, $state, ['cpf_origem']);
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, $user->id, $consent['fingerprint'])->get_param('code');

        cohort_remove_member($cohort->id, $user->id);
        $this->assertSame(['status' => 'not_in_cohort'], authorization::finish($serviceuserid, $code, $verifier));

        cohort_add_member($cohort->id, $user->id);
        $request = authorization::start($serviceuserid, $challenge, $state, []);
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, $user->id, $consent['fingerprint'])->get_param('code');
        connection::revoke($partnerid);
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::finish($serviceuserid, $code, $verifier),
        );
    }

    /**
     * Expired grants cannot be issued and are purged without another sign-in attempt.
     */
    public function test_expired_requests_are_purged(): void {
        global $DB;

        [, $serviceuserid, $cohort, $user] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $request = authorization::start($serviceuserid, str_repeat('a', 64), str_repeat('b', 64), []);
        $criteria = ['requesthash' => hash('sha256', $request)];
        $DB->set_field('auth_integracao_authorize', 'expiresat', time() - 1, $criteria);

        $this->assert_moodle_error('authorizerequestinvalid', static fn() => authorization::consent_for_request($request));
        authorization::cleanup_expired();
        $this->assertFalse($DB->record_exists('auth_integracao_authorize', $criteria));
    }

    /**
     * A full pending queue blocks only its own integration and frees capacity at expiry.
     */
    public function test_pending_request_limit_is_isolated_by_integration(): void {
        global $DB;

        [, $serviceuserid, $cohort] = $this->create_origin_fixture();
        [, $otherserviceuserid] = $this->pair_origin([], (int) $cohort->id, 'https://another.example.test');
        $challenge = str_repeat('a', 64);
        $state = str_repeat('b', 64);
        $request = authorization::start($serviceuserid, $challenge, $state, []);
        $table = 'auth_integracao_authorize';
        $criteria = ['requesthash' => hash('sha256', $request)];
        $original = $DB->get_record($table, $criteria, '*', MUST_EXIST);
        unset($original->id);
        $records = [];
        for ($i = 0; $i < 99; $i++) {
            $record = clone $original;
            $record->requesthash = hash('sha256', 'local-fixture-' . $i);
            $records[] = $record;
        }
        $DB->insert_records($table, $records);

        $this->assert_moodle_error(
            'authorizationlimit',
            static fn() => authorization::start($serviceuserid, $challenge, $state, []),
        );
        $this->assertNotEmpty(authorization::start($otherserviceuserid, $challenge, $state, []));
        $DB->set_field($table, 'expiresat', time() - 1, $criteria);
        $this->assertNotEmpty(authorization::start($serviceuserid, $challenge, $state, []));
    }

    /**
     * Opening a request records the first visit and extends its validity only once.
     */
    public function test_open_extends_an_unopened_request_only_once(): void {
        global $DB;

        [, $serviceuserid] = $this->create_origin_fixture();
        $request = authorization::start($serviceuserid, str_repeat('a', 64), str_repeat('b', 64), []);
        $criteria = ['requesthash' => hash('sha256', $request)];
        $initial = (int) $DB->get_field('auth_integracao_authorize', 'expiresat', $criteria);
        $this->assertLessThanOrEqual(time() + 10 * MINSECS, $initial);

        authorization::open($request);
        $extended = (int) $DB->get_field('auth_integracao_authorize', 'expiresat', $criteria);
        $this->assertGreaterThan(time() + 9 * MINSECS, $extended);

        $DB->set_field('auth_integracao_authorize', 'expiresat', time() + 30, $criteria);
        authorization::open($request);
        $this->assertLessThanOrEqual(time() + 30, (int) $DB->get_field('auth_integracao_authorize', 'expiresat', $criteria));
    }

    /**
     * Opening an unknown request is silent and creates nothing.
     */
    public function test_open_ignores_unknown_request(): void {
        global $DB;

        authorization::open(str_repeat('c', 64));
        $this->assertSame(0, $DB->count_records('auth_integracao_authorize'));
    }

    /**
     * Rotation issues a limited token and lets the previous one expire after the grace period.
     */
    public function test_rotation_limits_new_token_and_expires_old_after_grace(): void {
        global $DB;

        [, $serviceuserid, , , $oldtoken] = $this->create_origin_fixture();
        $rotated = credentials::rotate_profile_token($serviceuserid);
        $this->assertNotSame($oldtoken, $rotated['token']);
        $this->assertGreaterThan(time() + 80 * DAYSECS, $rotated['validuntil']);
        $stored = (int) $DB->get_field('external_tokens', 'validuntil', ['token' => $rotated['token']]);
        $this->assertSame($rotated['validuntil'], $stored);
        $old = (int) $DB->get_field('external_tokens', 'validuntil', ['token' => $oldtoken]);
        $this->assertGreaterThan(time(), $old);
        $this->assertLessThanOrEqual(time() + credentials::ROTATION_GRACE, $old);
    }

    /**
     * A status proof keeps working after the token it was issued under was rotated.
     */
    public function test_status_proof_survives_rotation(): void {
        global $DB;

        [, $serviceuserid, $cohort, $user, $oldtoken] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $verifier = str_repeat('a', 64);
        $request = authorization::start($serviceuserid, hash('sha256', $verifier), str_repeat('b', 64), []);
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, $user->id, $consent['fingerprint'])->get_param('code');
        $this->setUser($DB->get_record('user', ['id' => $serviceuserid], '*', MUST_EXIST));
        $profile = authenticate::execute('finish', code: $code, verifier: $verifier, includestatusproof: true);
        $proof = $profile['statusproof'];

        $rotated = credentials::rotate_profile_token($serviceuserid);
        $this->assertSame(['status' => 'ok'], authorization::status_by_token($serviceuserid, $rotated['token'], $proof));
        $this->assertSame(['status' => 'ok'], authorization::status_by_token($serviceuserid, $oldtoken, $proof));
    }

    /**
     * Pairing again invalidates the proofs issued before, even though the service account is the same.
     */
    public function test_repairing_invalidates_old_status_proofs(): void {
        global $DB;

        [$partnerid, $serviceuserid, $cohort, $user, $token] = $this->create_origin_fixture();
        cohort_add_member($cohort->id, $user->id);
        $verifier = str_repeat('a', 64);
        $request = authorization::start($serviceuserid, hash('sha256', $verifier), str_repeat('b', 64), []);
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, $user->id, $consent['fingerprint'])->get_param('code');
        $this->setUser($DB->get_record('user', ['id' => $serviceuserid], '*', MUST_EXIST));
        $proof = authenticate::execute('finish', code: $code, verifier: $verifier, includestatusproof: true)['statusproof'];

        $this->assertSame(
            ['ok', 'unverified', 'ok'],
            authorization::batch_status_by_token($serviceuserid, $token, [$proof, 'invalid-proof', $proof]),
        );

        $newverifier = str_repeat('e', 64);
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN,
            'destination' => self::DESTINATION,
            'challenge' => hash('sha256', $newverifier),
        ]);
        $newtoken = pairing::redeem($serviceuserid, self::DESTINATION, $invitation['proof'], $newverifier);
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::status_by_token($serviceuserid, $newtoken, $proof),
        );
    }

    /**
     * Only the paired technical account may rotate; any other user is denied.
     */
    public function test_rotation_function_requires_the_technical_account(): void {
        global $DB;

        [, $serviceuserid, , , $token] = $this->create_origin_fixture();
        $this->setUser($DB->get_record('user', ['id' => $serviceuserid], '*', MUST_EXIST));
        $_POST['wstoken'] = $token;
        $result = rotate_token::execute();
        $this->assertSame(32, strlen($result['token']));
        $_POST['wstoken'] = $result['token'];
        $this->setAdminUser();
        $this->expectException(\moodle_exception::class);
        rotate_token::execute();
    }

    /**
     * A rotation whose answer never reached the destination can be retried with the previous token,
     * but only while the replacement has never been used.
     */
    public function test_interrupted_rotation_can_be_retried_until_the_new_token_is_used(): void {
        global $DB;

        [, $serviceuserid, , , $token] = $this->create_origin_fixture();
        $this->setUser($DB->get_record('user', ['id' => $serviceuserid], '*', MUST_EXIST));
        $_POST['wstoken'] = $token;
        $lost = rotate_token::execute()['token'];

        // The destination never stored the answer and asks again with the token it still has.
        $retry = rotate_token::execute()['token'];
        $this->assertNotSame($lost, $retry);
        $this->assertFalse($DB->record_exists('external_tokens', ['token' => $lost]));

        // Once the replacement has been used, the previous token can no longer mint another one.
        $DB->set_field('external_tokens', 'lastaccess', time(), ['token' => $retry]);
        try {
            rotate_token::execute();
            $this->fail('A token in its grace period minted a replacement.');
        } catch (\moodle_exception $error) {
            $this->assertSame('connectiondenied', $error->errorcode);
        } finally {
            unset($_POST['wstoken']);
        }
        $this->assertTrue(credentials::may_rotate_profile_token($serviceuserid, $retry));
    }

    /**
     * Previously approved identities can be checked by their own integration without getting profile data again.
     */
    public function test_status_proof_reports_only_the_previously_authorised_identity_status(): void {
        global $DB;

        [$partnerid, $serviceuserid, $cohort, $user, $profiletoken] = $this->create_origin_fixture();
        [, $otherserviceuserid] = $this->pair_origin([], (int) $cohort->id, 'https://another.example.test');
        cohort_add_member($cohort->id, $user->id);
        $verifier = str_repeat('a', 64);
        $state = str_repeat('b', 64);
        $request = authorization::start($serviceuserid, hash('sha256', $verifier), $state, []);
        $consent = authorization::consent_for_request($request);
        $code = authorization::approve($request, $user->id, $consent['fingerprint'])->get_param('code');

        $this->setUser($DB->get_record('user', ['id' => $serviceuserid], '*', MUST_EXIST));
        $profile = external_api::clean_returnvalue(
            authenticate::execute_returns(),
            authenticate::execute('finish', code: $code, verifier: $verifier, includestatusproof: true),
        );
        $this->assertArrayHasKey('statusproof', $profile);
        $proof = $profile['statusproof'];
        $this->assertNotEmpty($proof);
        $this->assertSame(['status' => 'ok'], authorization::status_by_token($serviceuserid, $profiletoken, $proof));
        $this->assertSame(['status' => 'ok'], external_api::clean_returnvalue(
            authenticate::execute_returns(),
            authenticate::execute('status', statusproof: $proof),
        ));
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::status($otherserviceuserid, $proof),
        );
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::status($serviceuserid, (string) $user->id),
        );

        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $this->assertSame(['status' => 'suspended'], authorization::status($serviceuserid, $proof));
        $DB->set_field('user', 'suspended', 0, ['id' => $user->id]);
        cohort_remove_member($cohort->id, $user->id);
        $this->assertSame(['status' => 'not_in_cohort'], authorization::status($serviceuserid, $proof));
        cohort_add_member($cohort->id, $user->id);
        $this->assertSame(['status' => 'ok'], authorization::status($serviceuserid, $proof));

        connection::revoke($partnerid);
        $this->assertSame(['status' => 'revoked'], authorization::status_by_token($serviceuserid, $profiletoken, $proof));
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::status_by_token($serviceuserid, $profiletoken, (string) $user->id),
        );
        $this->assert_moodle_error(
            'connectiondenied',
            static fn() => authorization::status_by_token($otherserviceuserid, $profiletoken, $proof),
        );
        $this->assert_moodle_error('connectiondenied', static fn() => authorization::status($serviceuserid, $proof));
    }

    /**
     * Create a paired origin and a synthetic user with distinct requested, published and private fields.
     *
     * @return array Origin partner ID, service user ID, eligible cohort, test user and paired profile token.
     */
    private function create_origin_fixture(): array {
        $fieldids = [];
        foreach (['cpf_origem', 'otherid', 'privateid'] as $shortname) {
            $field = $this->getDataGenerator()->create_custom_profile_field([
                'datatype' => 'text',
                'shortname' => $shortname,
                'name' => $shortname,
                'visible' => 1,
                'locked' => $shortname === 'cpf_origem' ? 1 : 0,
            ]);
            $fieldids[$shortname] = (int) $field->id;
        }
        $cohort = $this->getDataGenerator()->create_cohort();
        [$partnerid, $serviceuserid, $profiletoken] = $this->pair_origin(
            [$fieldids['cpf_origem'], $fieldids['otherid']],
            (int) $cohort->id,
            self::DESTINATION,
        );
        $user = $this->getDataGenerator()->create_user([
            'profile_field_cpf_origem' => 'synthetic-id',
            'profile_field_otherid' => 'unrequested',
            'profile_field_privateid' => 'unpublished',
        ]);
        return [$partnerid, $serviceuserid, $cohort, $user, $profiletoken];
    }

    /**
     * Pair a destination to a dedicated Moodle profile service.
     *
     * @param int[] $fields Published profile fields.
     * @param int $cohortid Eligible origin cohort ID.
     * @param string $destination Destination Moodle URL.
     * @return array Origin partner ID, service user ID and paired profile token.
     */
    private function pair_origin(array $fields, int $cohortid, string $destination): array {
        $partnerid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Destination Site',
            'baseurl' => $destination,
            'canquery' => 0,
            'allowquery' => 1,
        ]);
        connection::save_publication($partnerid, $fields, [$cohortid]);
        $pairverifier = str_repeat('d', 64);
        $invitation = pairing::issue($partnerid, [
            'origin' => self::ORIGIN,
            'destination' => $destination,
            'challenge' => hash('sha256', $pairverifier),
        ]);
        $serviceuserid = (int) connection::get($partnerid)->serviceuserid;
        $profiletoken = pairing::redeem($serviceuserid, $destination, $invitation['proof'], $pairverifier);
        return [$partnerid, $serviceuserid, $profiletoken];
    }

    /**
     * Assert the exception code of a denied authorization operation.
     *
     * @param string $errorcode Expected Moodle error code.
     * @param callable $operation Operation under test.
     */
    private function assert_moodle_error(string $errorcode, callable $operation): void {
        try {
            $operation();
            $this->fail('Authorization operation was unexpectedly accepted.');
        } catch (\moodle_exception $error) {
            $this->assertSame($errorcode, $error->errorcode);
        }
    }
}
