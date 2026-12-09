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
 * Tests for institutional partner sign-in, CPF formatting, legacy ID preservation, affiliation updates and local completion.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\connection;
use auth_integracao\local\mapping_store;
use auth_integracao\local\field_catalogue;
use auth_integracao\local\partner_login;

/**
 * Verify account provisioning, legacy ID preservation, CPF check-digits & formatting, affiliation sync and local completion.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partner_login_test extends \advanced_testcase {
    /** @var string Valid synthetic CPF #1 (passes check digits). */
    private const VALID_CPF_1 = '529.982.247-25';

    /** @var string Valid synthetic CPF #2 (passes check digits). */
    private const VALID_CPF_2 = '111.444.777-35';

    /** @var int Partner record ID. */
    private int $partnerid;

    /**
     * Configure local CPF and affiliation fields and a paired partner.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'cpf',
            'name' => 'CPF',
            'locked' => 0,
            'visible' => 1,
            'param2' => 14,
        ]);
        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'menu',
            'shortname' => 'vinculo',
            'name' => 'Vínculo',
            'locked' => 1,
            'visible' => 1,
            'forceunique' => 0,
            'param1' => "Membro(a)\nServidor(a)\nEstagiário(a)",
        ]);

        $this->partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin Institution',
            'baseurl' => 'https://origin.example.test',
            'canquery' => 1,
            'allowquery' => 0,
            'sourcecpf' => 'partnercpf',
            'targetcpf' => 'cpf',
            'sourceaffiliation' => 'cargo',
            'targetaffiliation' => 'vinculo',
            'affiliationmap' => "Defensor => Membro(a)\nServidor => Servidor(a)",
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $this->partnerid,
            'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
        ]);
    }

    /**
     * CPF check-digit validation accepts valid formatted/unformatted CPFs and rejects invalid or repeated digits.
     */
    public function test_cpf_check_digit_validation_and_field_capacity(): void {
        global $DB;

        $this->assertSame('52998224725', partner_login::normalise_cpf(self::VALID_CPF_1));
        $this->assertSame('52998224725', partner_login::normalise_cpf('52998224725'));
        $this->assertNull(partner_login::normalise_cpf('111.111.111-11'));
        $this->assertNull(partner_login::normalise_cpf('529.982.247-00'));

        $field = partner_login::target_cpf_field('cpf');
        $this->assertNotNull($field);
        $DB->set_field('user_info_field', 'param2', 11, ['id' => $field->id]);
        $this->assertNotNull(partner_login::target_cpf_field('cpf', 'digits'));
        $this->assertNull(partner_login::target_cpf_field('cpf', 'formatted'));
    }

    /**
     * Return a simulated verified origin response.
     *
     * @return array
     */
    private function origin_response(): array {
        return [
            'status' => 'ok',
            'subject' => 103,
            'username' => 'partneruser',
            'firstname' => 'First',
            'lastname' => 'Last',
            'email' => 'first@example.test',
            'lockedfields' => ['partnercpf'],
            'customfields' => [
                'partnercpf' => '52998224725',
                'cargo' => 'Servidor',
            ],
        ];
    }

    /**
     * CPF format is enforced on input and chosen independently for storage.
     */
    public function test_partner_cpf_format_is_used_for_input_and_storage(): void {
        global $DB;

        $DB->set_field('auth_integracao_partner', 'sourcecpfformat', 'formatted', ['id' => $this->partnerid]);
        $DB->set_field('auth_integracao_partner', 'targetcpfformat', 'digits', ['id' => $this->partnerid]);
        try {
            $profile = $this->origin_response();
            $profile['lockedfields'] = [];
            partner_login::accept_authorization($this->partnerid, $profile);
            $this->fail('A digits-only CPF must not be accepted when the origin requires a mask.');
        } catch (\moodle_exception $error) {
            $this->assertSame('origincpfmissing', $error->errorcode);
        }
        $profile = $this->origin_response();
        $profile['customfields']['partnercpf'] = self::VALID_CPF_1;
        $user = partner_login::accept_authorization($this->partnerid, $profile);
        $this->assertSame('52998224725', $DB->get_field('user_info_data', 'data', [
            'userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf']),
        ]));
    }

    /**
     * An integration with the opaque identifier type accepts and stores values that are not CPFs.
     */
    public function test_opaque_identifier_is_stored_as_typed(): void {
        global $DB;

        $DB->set_field('auth_integracao_partner', 'identifiertype', 'none', ['id' => $this->partnerid]);
        $profile = $this->origin_response();
        $profile['lockedfields'] = [];
        $profile['customfields']['partnercpf'] = 'EMP-77/9';
        $user = partner_login::accept_authorization($this->partnerid, $profile);
        $this->assertSame('EMP-77/9', $DB->get_field('user_info_data', 'data', [
            'userid' => $user->id,
            'fieldid' => $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf']),
        ]));
    }

    /**
     * A duplicate opaque identifier is refused for another account.
     */
    public function test_opaque_identifier_must_be_unique(): void {
        $DB = $GLOBALS['DB'];

        $DB->set_field('auth_integracao_partner', 'identifiertype', 'none', ['id' => $this->partnerid]);
        $profile = $this->origin_response();
        $profile['lockedfields'] = [];
        $profile['customfields']['partnercpf'] = 'EMP-77/9';
        partner_login::accept_authorization($this->partnerid, $profile);
        $other = $profile;
        $other['subject'] = 999;
        $other['username'] = 'someoneelse';
        $other['email'] = 'other@example.test';
        try {
            partner_login::accept_authorization($this->partnerid, $other);
            $this->fail('The same identifier must not be shared by two local accounts.');
        } catch (\moodle_exception $error) {
            $this->assertSame('accountreview', $error->errorcode);
        }
    }

    /**
     * Account creation stores formatted CPF (000.000.000-00), maps affiliation, and updates affiliation on next sign-in.
     */
    public function test_first_login_formats_cpf_and_updates_affiliation_on_return(): void {
        global $DB;

        $firstresp = $this->origin_response();
        $secondresp = array_replace($firstresp, [
            'username' => 'renamed-partneruser',
            'firstname' => 'Updated',
            'email' => 'updated@example.test',
            'customfields' => [
                'partnercpf' => self::VALID_CPF_1,
                'cargo' => 'Defensor',
            ],
        ]);

        $cpffieldid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf']);
        $afffieldid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'vinculo']);

        $first = partner_login::accept_authorization($this->partnerid, $firstresp);
        $this->assertSame('integracao', $first->auth);
        $this->assertSame('first@example.test', $first->username);
        $this->assertSame(AUTH_PASSWORD_NOT_CACHED, $DB->get_field('user', 'password', ['id' => $first->id]));
        $this->assertSame('529.982.247-25', $DB->get_field('user_info_data', 'data', [
            'userid' => $first->id,
            'fieldid' => $cpffieldid,
        ]));
        $this->assertSame('Servidor(a)', $DB->get_field('user_info_data', 'data', [
            'userid' => $first->id,
            'fieldid' => $afffieldid,
        ]));

        $second = partner_login::accept_authorization($this->partnerid, $secondresp);
        $this->assertSame($first->id, $second->id);
        $this->assertSame('Updated', $second->firstname);
        $this->assertSame('updated@example.test', $second->email);
        $this->assertSame('updated@example.test', $second->username);
        $this->assertSame('Membro(a)', $DB->get_field('user_info_data', 'data', [
            'userid' => $second->id,
            'fieldid' => $afffieldid,
        ]));
    }

    /**
     * Accounts created by earlier versions preserve their exact Moodle user ID and upgrade unformatted CPF.
     */
    public function test_preserves_legacy_user_id_and_migrates_legacy_username(): void {
        global $DB;

        $key = hash('sha256', $this->partnerid . ':https://origin.example.test:partneruser');
        $legacyuser = $this->getDataGenerator()->create_user([
            'auth' => 'integracao',
            'username' => 'partner_' . $key,
            'email' => 'first@example.test',
            'profile_field_cpf' => '52998224725',
        ]);

        $pending = null;
        $diagnostic = null;
        try {
            partner_login::accept_authorization($this->partnerid, $this->origin_response(), $diagnostic, $pending);
            $this->fail('Legacy accounts must prove local control before migration.');
        } catch (\moodle_exception $error) {
            $this->assertSame('localaccountconfirmationrequired', $error->errorcode);
        }
        $this->assertSame((int) $legacyuser->id, $pending['candidateid']);
        $user = partner_login::accept_authorization(
            $this->partnerid,
            $this->origin_response(),
            confirmeduserid: (int) $legacyuser->id,
        );

        $this->assertSame($legacyuser->id, $user->id);
        $this->assertSame('first@example.test', $user->username);
        $cpffieldid = (int) $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf']);
        $this->assertSame('529.982.247-25', $DB->get_field('user_info_data', 'data', [
            'userid' => $user->id,
            'fieldid' => $cpffieldid,
        ]));
    }

    /**
     * When the origin does not collect CPF or affiliation, first sign-in requests local completion and reuses it afterwards.
     */
    public function test_local_completion_when_origin_does_not_collect_cpf_or_affiliation(): void {
        global $DB;

        $DB->update_record('auth_integracao_partner', (object) [
            'id' => $this->partnerid,
            'sourcecpf' => field_catalogue::LOCAL_COLLECTION_MARKER,
            'sourceaffiliation' => field_catalogue::LOCAL_COLLECTION_MARKER,
            'affiliationmap' => null,
        ]);

        $profile = [
            'status' => 'ok',
            'subject' => 104,
            'username' => 'nocpfuser',
            'firstname' => 'Carlos',
            'lastname' => 'Pereira',
            'email' => 'carlos@example.test',
            'customfields' => [],
        ];

        $diagnostic = null;
        $pending = null;
        try {
            partner_login::accept_authorization($this->partnerid, $profile, $diagnostic, $pending);
            $this->fail('Expected localcompletionrequired exception.');
        } catch (\moodle_exception $e) {
            $this->assertSame('localcompletionrequired', $e->errorcode);
        }
        $this->assertIsArray($pending);
        $this->assertTrue($pending['needscpf']);
        $this->assertTrue($pending['needsaffiliation']);

        $provisioned = partner_login::complete_local_fields($pending, self::VALID_CPF_2, 'Estagiário(a)');
        $this->assertSame('carlos@example.test', $provisioned->username);

        // Next sign-in succeeds directly without prompting again and preserves the same ID!
        $nextdiagnostic = null;
        $nextpending = null;
        $returning = partner_login::accept_authorization(
            $this->partnerid,
            $profile,
            $nextdiagnostic,
            $nextpending,
        );
        $this->assertNull($nextpending);
        $this->assertSame($provisioned->id, $returning->id);
    }

    /**
     * Refused origin authorizations cannot change local suspension or clear an administrator's decision.
     */
    public function test_refused_authorization_does_not_change_local_suspension(): void {
        global $DB;

        $profile = $this->origin_response();
        $user = partner_login::accept_authorization($this->partnerid, $profile);
        try {
            partner_login::accept_authorization($this->partnerid, ['status' => 'suspended']);
            $this->fail('A suspended origin account must not sign in.');
        } catch (\moodle_exception $error) {
            $this->assertSame('originsuspended', $error->errorcode);
        }
        $this->assertEquals(0, $DB->get_field('user', 'suspended', ['id' => $user->id]));
        $DB->set_field('user', 'suspended', 1, ['id' => $user->id]);
        $DB->set_field('auth_integracao_identity', 'originsuspended', 1, ['userid' => $user->id]);
        $this->expectExceptionMessage(get_string('accountreview', 'auth_integracao'));
        partner_login::accept_authorization($this->partnerid, $profile);
    }

    /**
     * Existing catalogue credentials must not enable institutional sign-in.
     */
    public function test_catalogue_only_connection_cannot_accept_a_profile(): void {
        global $DB;

        $DB->set_field('auth_integracao_connection', 'profileenabled', 0, ['partnerid' => $this->partnerid]);
        $this->assertArrayNotHasKey($this->partnerid, partner_login::available_partners());
        $this->expectExceptionMessage(get_string('partnerdisabled', 'auth_integracao'));
        partner_login::accept_authorization($this->partnerid, $this->origin_response());
    }

    /**
     * Upgrade older identity links only when the origin confirms the already stored CPF.
     */
    public function test_legacy_link_requires_an_authoritative_cpf(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user([
            'auth' => 'integracao', 'profile_field_cpf' => '52998224725', 'email' => 'first@example.test',
        ]);
        $legacykey = hash('sha256', $this->partnerid . ':https://origin.example.test:partneruser');
        $DB->insert_record('auth_integracao_identity', (object) [
            'userid' => $user->id, 'partnerid' => $this->partnerid, 'originkey' => $legacykey,
        ]);
        $DB->set_field(
            'auth_integracao_partner',
            'sourcecpf',
            field_catalogue::LOCAL_COLLECTION_MARKER,
            ['id' => $this->partnerid],
        );
        try {
            partner_login::accept_authorization($this->partnerid, $this->origin_response());
            $this->fail('A legacy username and a locally supplied CPF must not establish a permanent identity.');
        } catch (\moodle_exception $error) {
            $this->assertSame('accountreview', $error->errorcode);
        }
        $this->assertSame($legacykey, $DB->get_field('auth_integracao_identity', 'originkey', ['userid' => $user->id]));

        $DB->set_field('auth_integracao_partner', 'sourcecpf', 'partnercpf', ['id' => $this->partnerid]);
        $migrated = partner_login::accept_authorization(
            $this->partnerid,
            $this->origin_response(),
            confirmeduserid: (int) $user->id,
        );
        $this->assertEquals($user->id, $migrated->id);
        $this->assertNotSame($legacykey, $DB->get_field('auth_integracao_identity', 'originkey', ['userid' => $user->id]));
    }

    /**
     * Recover legacy catalogue mappings without expanding the scope of the previous credential.
     */
    public function test_migrates_dev19_partner_mapping(): void {
        global $DB;

        $DB->update_record('auth_integracao_partner', (object) [
            'id' => $this->partnerid,
            'sourcecpf' => null,
            'targetcpf' => null,
            'sourceaffiliation' => null,
            'targetaffiliation' => null,
            'affiliationmap' => null,
        ]);
        $link = connection::get($this->partnerid);
        $link->profileenabled = 0;
        $link->fieldmapping = json_encode([
            'fields' => [
                'sourcecpf' => ['shortname' => 'partnercpf'],
                'targetcpf' => ['shortname' => 'cpf'],
                'sourceaffiliation' => ['shortname' => 'cargo'],
                'targetaffiliation' => ['shortname' => 'vinculo'],
            ],
            'options' => [['source' => 'Servidor', 'target' => 'Servidor(a)']],
        ], JSON_THROW_ON_ERROR);
        $DB->update_record('auth_integracao_connection', $link);

        mapping_store::migrate_partner_mappings();

        $partner = $DB->get_record('auth_integracao_partner', ['id' => $this->partnerid], '*', MUST_EXIST);
        $this->assertSame('cpf', $partner->targetcpf);
        $this->assertSame('Servidor => Servidor(a)', $partner->affiliationmap);
        $this->assertSame($link->remotetoken, connection::get($this->partnerid)->remotetoken);
        $this->assertArrayNotHasKey($this->partnerid, partner_login::available_partners());
    }

    /**
     * A matching CPF finds an account but requires proof before converting it.
     */
    public function test_existing_cpf_match_requires_local_confirmation(): void {
        global $DB;
        $manual = $this->getDataGenerator()->create_user(['profile_field_cpf' => '52998224725']);
        $diagnostic = null;
        $pending = null;

        try {
            partner_login::accept_authorization($this->partnerid, $this->origin_response(), $diagnostic, $pending);
            $this->fail('The account must be confirmed before conversion.');
        } catch (\moodle_exception $error) {
            $this->assertSame('localaccountconfirmationrequired', $error->errorcode);
        }
        $this->assertSame((int) $manual->id, $pending['candidateid']);
        $this->assertSame($manual->auth, $DB->get_field('user', 'auth', ['id' => $manual->id]));
        $updated = partner_login::accept_authorization(
            $this->partnerid,
            $this->origin_response(),
            confirmeduserid: (int) $manual->id,
        );
        $this->assertEquals($manual->id, $updated->id);
        $this->assertSame('integracao', $updated->auth);
    }

    /**
     * An explicitly configured integration can create a user without a national identifier.
     */
    public function test_explicit_profile_mapping_allows_login_without_cpf(): void {
        global $DB;
        $DB->update_record('auth_integracao_partner', (object) [
            'id' => $this->partnerid, 'sourcecpf' => null, 'targetcpf' => null,
        ]);
        $DB->set_field(
            'auth_integracao_connection',
            'fieldmapping',
            json_encode(['profilemode' => true]),
            ['partnerid' => $this->partnerid],
        );
        $profile = $this->origin_response();
        unset($profile['customfields']['partnercpf']);
        $account = partner_login::accept_authorization($this->partnerid, $profile);
        $this->assertSame($profile['email'], $account->username);
        $this->assertSame($account->id, partner_login::accept_authorization($this->partnerid, $profile)->id);
    }

    /**
     * Changing the address cannot orphan an identity bound to the current origin.
     */
    public function test_cannot_change_address_with_linked_accounts(): void {
        global $DB;
        $this->preventResetByRollback();
        $user = partner_login::accept_authorization($this->partnerid, $this->origin_response());
        $partner = $DB->get_record('auth_integracao_partner', ['id' => $this->partnerid], '*', MUST_EXIST);
        $original = $partner->baseurl;
        $partner->baseurl = 'https://new-origin.example.test';
        try {
            connection::save_partner($partner);
            $this->fail('Changing the address would orphan the existing binding.');
        } catch (\moodle_exception $error) {
            $this->assertSame('partnerurlhasusers', $error->errorcode);
        }
        $this->assertSame($original, $DB->get_field('auth_integracao_partner', 'baseurl', ['id' => $this->partnerid]));
        $this->assertSame($user->id, partner_login::accept_authorization($this->partnerid, $this->origin_response())->id);
    }

    /**
     * A deleted destination account is never restored implicitly when a user starts over.
     */
    public function test_deleted_local_account_can_be_provisioned_again(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');
        $user = partner_login::accept_authorization($this->partnerid, $this->origin_response());
        $stored = $DB->get_record('user', ['id' => $user->id], '*', MUST_EXIST);
        $this->assertTrue(delete_user($stored));
        $this->assertFalse(connection::has_linked_users($this->partnerid));

        $replacement = partner_login::accept_authorization($this->partnerid, $this->origin_response());
        $this->assertNotEquals($user->id, $replacement->id);
        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $user->id]));
        $this->assertSame(1, $DB->count_records('auth_integracao_identity', ['partnerid' => $this->partnerid]));
    }

    /**
     * The locally selected option is written when the mapped account signs in.
     */
    public function test_institutional_origin_is_selected_by_the_destination(): void {
        global $DB;

        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'menu', 'shortname' => 'institutionalorigin', 'name' => 'Origin',
            'locked' => 1, 'param1' => "Instituição A\nInstituição B",
        ]);
        $DB->update_record('auth_integracao_partner', (object) [
            'id' => $this->partnerid, 'originfieldid' => $field->id, 'originvalue' => 'Instituição A',
        ]);
        $profile = $this->origin_response();
        $profile['customfields']['institutionalorigin'] = 'Instituição B';
        $user = partner_login::accept_authorization($this->partnerid, $profile);
        $conditions = ['userid' => $user->id, 'fieldid' => $field->id];
        $this->assertSame('Instituição A', $DB->get_field('user_info_data', 'data', $conditions));

        $DB->set_field('auth_integracao_partner', 'originvalue', 'Instituição B', ['id' => $this->partnerid]);
        $this->assertEquals($user->id, partner_login::accept_authorization($this->partnerid, $profile)->id);
        $this->assertSame('Instituição B', $DB->get_field('user_info_data', 'data', $conditions));

        $DB->set_field('user_info_field', 'locked', 0, ['id' => $field->id]);
        $DB->set_field('auth_integracao_partner', 'originvalue', 'Instituição A', ['id' => $this->partnerid]);
        $this->assertEquals($user->id, partner_login::accept_authorization($this->partnerid, $profile)->id);
        $this->assertSame('Instituição B', $DB->get_field('user_info_data', 'data', $conditions));
    }
}
