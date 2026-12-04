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
 * Privacy lifecycle tests for institutional integrations.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\privacy\provider;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use core_privacy\tests\request\approved_contextlist;

/**
 * Verify that privacy operations are scoped to an integration's technical account.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class privacy_provider_test extends provider_testcase {
    /**
     * Set up a technical account and preserve unrelated connection settings in the fixture.
     *
     * @return array
     */
    private function technical_account(): array {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user([
            'username' => 'integracao_service_' . str_repeat('a', 32),
            'auth' => 'integracao',
        ]);
        $partnerid = $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Privacy fixture',
            'baseurl' => 'https://privacy.example.test',
            'allowquery' => 1,
            'canquery' => 1,
        ]);
        $connectionid = $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid,
            'serviceuserid' => $user->id,
            'publication' => '{"cohorts":[1],"fields":[]}',
            'invitationhash' => str_repeat('b', 64),
            'invitationchallenge' => str_repeat('c', 64),
            'invitationuntil' => time() + MINSECS,
            'remotetoken' => 'opaque-encrypted-fixture',
        ]);

        return [$user, $partnerid, $connectionid];
    }

    /**
     * The provider finds and exports an association even when no authorizations are pending.
     */
    public function test_exports_dormant_technical_account_association(): void {
        [$user, $partnerid] = $this->technical_account();
        $context = \context_user::instance($user->id);
        $contexts = provider::get_contexts_for_userid($user->id);
        $this->assertContains((int) $context->id, array_map('intval', $contexts->get_contextids()));

        $users = new userlist($context, 'auth_integracao');
        provider::get_users_in_context($users);
        $this->assertContains((int) $user->id, array_map('intval', $users->get_userids()));

        $approved = new approved_contextlist($user, 'auth_integracao', [$context->id]);
        provider::export_user_data($approved);
        $location = [get_string('pluginname', 'auth_integracao'), get_string('privacy:metadata:connection', 'auth_integracao')];
        $data = writer::with_context($context)->get_data($location);
        $this->assertEquals($partnerid, $data->partnerid);
        $this->assertEquals($user->id, $data->serviceuserid);
        $this->assertEquals(['partnerid', 'serviceuserid'], array_keys((array) $data));
    }

    /**
     * A data request includes all origin identities and erasure preserves other accounts.
     */
    public function test_exports_and_erases_all_approved_origin_identities(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $otheruser = $this->getDataGenerator()->create_user();
        $keys = [];
        $partners = [];
        $identities = [];
        for ($i = 1; $i <= 3; $i++) {
            $partnerid = $DB->insert_record('auth_integracao_partner', (object) [
                'name' => "Privacy origin $i",
                'baseurl' => "https://privacy-origin-$i.example.test",
            ]);
            $partners[$i] = $partnerid;
            $keys[$i] = hash('sha256', "privacy-origin-$i");
            $identities[$i] = $DB->insert_record('auth_integracao_identity', (object) [
                'userid' => $i === 3 ? $otheruser->id : $user->id,
                'partnerid' => $partnerid,
                'originkey' => $keys[$i],
                'statusproof' => 'opaque-status-proof',
            ]);
        }
        foreach ([1, 3] as $i) {
            $DB->insert_record('auth_integracao_session', (object) [
                'identityid' => $identities[$i],
                'sessionhash' => hash('sha256', "synthetic-session-$i"),
                'timecreated' => time(),
            ]);
        }
        $context = \context_user::instance($user->id);
        $approved = new approved_contextlist($user, 'auth_integracao', [$context->id]);

        provider::export_user_data($approved);
        $plugin = get_string('pluginname', 'auth_integracao');
        $data = writer::with_context($context)->get_data([$plugin]);
        $this->assertSame([$partners[1], $partners[2]], array_map('intval', array_column($data->identities, 'partnerid')));
        $this->assertObjectNotHasProperty('originkey', $data->identities[0]);
        $this->assertObjectNotHasProperty('statusproof', $data->identities[0]);
        $sessions = writer::with_context($context)->get_data([$plugin, get_string('privacy:metadata:session', 'auth_integracao')]);
        $this->assertCount(1, $sessions->sessions);
        $this->assertObjectNotHasProperty('sessionhash', $sessions->sessions[0]);

        provider::delete_data_for_user($approved);
        $this->assertFalse($DB->record_exists('auth_integracao_identity', ['userid' => $user->id]));
        $this->assertTrue($DB->record_exists('auth_integracao_identity', ['userid' => $otheruser->id, 'originkey' => $keys[3]]));
        $this->assertFalse($DB->record_exists('auth_integracao_session', ['identityid' => $identities[1]]));
        $this->assertTrue($DB->record_exists('auth_integracao_session', ['identityid' => $identities[3]]));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $user->id], MUST_EXIST));
    }

    /**
     * An approved privacy deletion revokes only the integration's scopes and preserves configuration.
     */
    public function test_approved_erasure_retires_only_the_technical_association(): void {
        global $DB;

        [$user, $partnerid, $connectionid] = $this->technical_account();
        $context = \context_user::instance($user->id);
        $serviceid = $DB->get_field('external_services', 'id', ['shortname' => 'auth_integracao_profile'], MUST_EXIST);
        $retiredserviceid = $DB->get_field('external_services', 'id', ['shortname' => 'auth_integracao_retired']);
        if (!$retiredserviceid) {
            $retiredserviceid = $DB->insert_record('external_services', (object) [
                'name' => 'Retired integration service',
                'shortname' => 'auth_integracao_retired',
                'enabled' => 0,
                'restrictedusers' => 1,
                'timecreated' => time(),
            ]);
        }
        $otherserviceid = $DB->insert_record('external_services', (object) [
            'name' => 'Other privacy fixture service',
            'enabled' => 1,
            'restrictedusers' => 1,
            'timecreated' => time(),
        ]);
        foreach ([$serviceid, $retiredserviceid, $otherserviceid] as $scope) {
            $DB->insert_record('external_services_users', (object) ['userid' => $user->id, 'externalserviceid' => $scope]);
            $DB->insert_record('external_tokens', (object) [
                'token' => bin2hex(random_bytes(16)),
                'tokentype' => 0,
                'userid' => $user->id,
                'externalserviceid' => $scope,
                'contextid' => \context_system::instance()->id,
                'timecreated' => time(),
            ]);
        }

        provider::delete_data_for_user(new approved_contextlist($user, 'auth_integracao', [$context->id]));

        $link = $DB->get_record('auth_integracao_connection', ['id' => $connectionid], '*', MUST_EXIST);
        $this->assertEquals($partnerid, $link->partnerid);
        $this->assertNull($link->serviceuserid);
        $this->assertNull($link->invitationhash);
        $this->assertNull($link->invitationchallenge);
        $this->assertNull($link->invitationuntil);
        $this->assertSame('{"cohorts":[1],"fields":[]}', $link->publication);
        $this->assertSame('opaque-encrypted-fixture', $link->remotetoken);
        $this->assertEquals(1, $DB->get_field('user', 'suspended', ['id' => $user->id], MUST_EXIST));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $user->id], MUST_EXIST));
        foreach (['external_tokens', 'external_services_users'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['userid' => $user->id, 'externalserviceid' => $serviceid]));
            $this->assertFalse($DB->record_exists($table, ['userid' => $user->id, 'externalserviceid' => $retiredserviceid]));
            $this->assertTrue($DB->record_exists($table, ['userid' => $user->id, 'externalserviceid' => $otherserviceid]));
        }
    }

    /**
     * Metadata must declare every install.xml table holding user references and the linked session table.
     */
    public function test_metadata_declares_every_user_table(): void {
        global $CFG;

        $xml = simplexml_load_file($CFG->dirroot . '/auth/integracao/db/install.xml');
        $this->assertNotFalse($xml);

        $expected = ['auth_integracao_session'];
        foreach ($xml->TABLES->TABLE as $table) {
            $tablename = (string) $table['NAME'];
            foreach ($table->FIELDS->FIELD as $field) {
                $fieldname = (string) $field['NAME'];
                if ($fieldname === 'userid' || $fieldname === 'serviceuserid') {
                    $expected[] = $tablename;
                    break;
                }
            }
        }
        $expected = array_values(array_unique($expected));

        $collection = provider::get_metadata(new collection('auth_integracao'));
        $declared = [];
        foreach ($collection->get_collection() as $item) {
            if ($item instanceof database_table) {
                $declared[] = $item->get_name();
            }
        }

        foreach ($expected as $tablename) {
            $this->assertContains($tablename, $declared);
        }
    }

    /**
     * Export must write identity, tracked sessions, field provenance, last origin and authorize grants.
     */
    public function test_export_includes_every_user_table(): void {
        $this->resetAfterTest();
        $fixture = $this->create_full_user_fixture('export1');
        $user = $fixture['user'];
        $context = \context_user::instance($user->id);

        $approved = new approved_contextlist($user, 'auth_integracao', [$context->id]);
        provider::export_user_data($approved);

        $plugin = get_string('pluginname', 'auth_integracao');
        $identitydata = writer::with_context($context)->get_data([$plugin]);
        $this->assertNotEmpty($identitydata->identities);
        $this->assertEquals($fixture['partnerid'], $identitydata->identities[0]->partnerid);

        $sessiondata = writer::with_context($context)->get_data(
            [$plugin, get_string('privacy:metadata:session', 'auth_integracao')],
        );
        $this->assertNotEmpty($sessiondata->sessions);
        $this->assertEquals($fixture['partnerid'], $sessiondata->sessions[0]->partnerid);

        $fieldstatedata = writer::with_context($context)->get_data(
            [$plugin, get_string('privacy:metadata:fieldstate', 'auth_integracao')],
        );
        $this->assertNotEmpty($fieldstatedata->fields);
        $this->assertEquals($fixture['fieldid'], $fieldstatedata->fields[0]->fieldid);

        $lastorigindata = writer::with_context($context)->get_data(
            [$plugin, get_string('privacy:metadata:lastorigin', 'auth_integracao')],
        );
        $this->assertEquals($fixture['partnerid'], $lastorigindata->partnerid);

        $grantsdata = writer::with_context($context)->get_data(
            [$plugin, get_string('authorizeheading', 'auth_integracao')],
        );
        $this->assertNotEmpty($grantsdata->grants);
        $this->assertEquals($fixture['partnerid'], $grantsdata->grants[0]->partnerid);

        $connectiondata = writer::with_context($context)->get_data(
            [$plugin, get_string('privacy:metadata:connection', 'auth_integracao')],
        );
        $this->assertEquals($fixture['connpartnerid'], $connectiondata->partnerid);
        $this->assertEquals($user->id, $connectiondata->serviceuserid);
    }

    /**
     * Deleting data for an approved user removes all linked rows across every table while preserving other users.
     */
    public function test_delete_for_user_removes_every_user_table(): void {
        $this->resetAfterTest();
        $target = $this->create_full_user_fixture('deluser1');
        $other = $this->create_full_user_fixture('deluser2');

        $context = \context_user::instance($target['user']->id);
        $approved = new approved_contextlist($target['user'], 'auth_integracao', [$context->id]);
        provider::delete_data_for_user($approved);

        $this->assert_user_data_erased($target);
        $this->assert_user_data_present($other);
    }

    /**
     * Deleting via approved_userlist or whole user context removes all linked rows while preserving other users.
     */
    public function test_delete_for_users_and_all_users_in_context(): void {
        $this->resetAfterTest();
        $first = $this->create_full_user_fixture('delusers1');
        $second = $this->create_full_user_fixture('delusers2');
        $untouched = $this->create_full_user_fixture('delusers3');

        $firstcontext = \context_user::instance($first['user']->id);
        $userlist = new approved_userlist($firstcontext, 'auth_integracao', [$first['user']->id]);
        provider::delete_data_for_users($userlist);

        $this->assert_user_data_erased($first);
        $this->assert_user_data_present($second);
        $this->assert_user_data_present($untouched);

        $secondcontext = \context_user::instance($second['user']->id);
        provider::delete_data_for_all_users_in_context($secondcontext);

        $this->assert_user_data_erased($second);
        $this->assert_user_data_present($untouched);
    }

    /**
     * Users with records solely in _last_origin or solely in _field_state are discovered by context and user queries.
     */
    public function test_get_contexts_and_users_find_every_table(): void {
        global $DB;

        $this->resetAfterTest();
        $partnerid = $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Discovery fixture',
            'baseurl' => 'https://discovery.example.test',
        ]);
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'discfield',
            'name' => 'Discovery field',
        ]);

        $originonlyuser = $this->getDataGenerator()->create_user();
        $DB->insert_record('auth_integracao_last_origin', (object) [
            'userid' => $originonlyuser->id,
            'partnerid' => $partnerid,
            'timemodified' => time(),
        ]);

        $fieldonlyuser = $this->getDataGenerator()->create_user();
        $DB->insert_record('auth_integracao_field_state', (object) [
            'userid' => $fieldonlyuser->id,
            'partnerid' => $partnerid,
            'fieldid' => $field->id,
            'method' => 'origin',
            'rulehash' => hash('sha256', 'rule-discovery'),
            'timemodified' => time(),
        ]);

        foreach ([$originonlyuser, $fieldonlyuser] as $candidate) {
            $usercontext = \context_user::instance($candidate->id);
            $contexts = provider::get_contexts_for_userid($candidate->id);
            $this->assertContains((int) $usercontext->id, array_map('intval', $contexts->get_contextids()));

            $users = new userlist($usercontext, 'auth_integracao');
            provider::get_users_in_context($users);
            $this->assertContains((int) $candidate->id, array_map('intval', $users->get_userids()));
        }
    }

    /**
     * Populate one user with linked rows in every user-scoped plugin table.
     *
     * @param string $tag Unique tag for synthetic URLs and hashes.
     * @return array{user: \stdClass, partnerid: int, connpartnerid: int, connectionid: int, identityid: int, fieldid: int}
     */
    private function create_full_user_fixture(string $tag): array {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $servicepeer = $this->getDataGenerator()->create_user();
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => "Partner $tag",
            'baseurl' => "https://partner-$tag.example.test",
            'canquery' => 1,
            'allowquery' => 1,
        ]);
        $connpartnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => "Connection $tag",
            'baseurl' => "https://conn-$tag.example.test",
            'canquery' => 0,
            'allowquery' => 1,
        ]);
        $connectionid = (int) $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $connpartnerid,
            'serviceuserid' => $user->id,
        ]);
        $identityid = (int) $DB->insert_record('auth_integracao_identity', (object) [
            'userid' => $user->id,
            'partnerid' => $partnerid,
            'originkey' => hash('sha256', "identity-$tag"),
            'statusproof' => 'opaque-proof',
        ]);
        $DB->insert_record('auth_integracao_session', (object) [
            'identityid' => $identityid,
            'sessionhash' => hash('sha256', "session-$tag"),
            'timecreated' => time(),
        ]);
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => "f_$tag",
            'name' => "Field $tag",
        ]);
        $DB->insert_record('auth_integracao_field_state', (object) [
            'userid' => $user->id,
            'partnerid' => $partnerid,
            'fieldid' => $field->id,
            'method' => 'origin',
            'rulehash' => hash('sha256', "rule-$tag"),
            'timemodified' => time(),
        ]);
        $DB->insert_record('auth_integracao_identindex', (object) [
            'fieldid' => $field->id,
            'userid' => $user->id,
            'hash' => hash('sha256', "ident-$tag"),
        ]);
        $DB->insert_record('auth_integracao_last_origin', (object) [
            'userid' => $user->id,
            'partnerid' => $partnerid,
            'timemodified' => time(),
        ]);
        $DB->insert_record('auth_integracao_authorize', (object) [
            'serviceuserid' => $servicepeer->id,
            'partnerid' => $partnerid,
            'tokenid' => 1,
            'userid' => $user->id,
            'requesthash' => hash('sha256', "req-user-$tag"),
            'challenge' => hash('sha256', "chal-user-$tag"),
            'state' => 'state-fixture',
            'fields' => '[]',
            'expiresat' => time() + MINSECS,
        ]);
        $DB->insert_record('auth_integracao_authorize', (object) [
            'serviceuserid' => $user->id,
            'partnerid' => $connpartnerid,
            'tokenid' => 1,
            'userid' => $servicepeer->id,
            'requesthash' => hash('sha256', "req-svc-$tag"),
            'challenge' => hash('sha256', "chal-svc-$tag"),
            'state' => 'state-fixture',
            'fields' => '[]',
            'expiresat' => time() + MINSECS,
        ]);

        return [
            'user' => $user,
            'partnerid' => $partnerid,
            'connpartnerid' => $connpartnerid,
            'connectionid' => $connectionid,
            'identityid' => $identityid,
            'fieldid' => (int) $field->id,
        ];
    }

    /**
     * Assert that no row linked to the fixture user remains in any plugin table.
     *
     * @param array $fixture Fixture created by create_full_user_fixture().
     */
    private function assert_user_data_erased(array $fixture): void {
        global $DB;

        $userid = $fixture['user']->id;
        $this->assertFalse($DB->record_exists('auth_integracao_identity', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('auth_integracao_session', ['identityid' => $fixture['identityid']]));
        $this->assertFalse($DB->record_exists('auth_integracao_field_state', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('auth_integracao_identindex', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists('auth_integracao_last_origin', ['userid' => $userid]));
        $this->assertFalse($DB->record_exists_select(
            'auth_integracao_authorize',
            'userid = :userid OR serviceuserid = :serviceuserid',
            ['userid' => $userid, 'serviceuserid' => $userid],
        ));
        $this->assertFalse($DB->record_exists('auth_integracao_connection', ['serviceuserid' => $userid]));
    }

    /**
     * Assert that all rows linked to the fixture user remain intact across plugin tables.
     *
     * @param array $fixture Fixture created by create_full_user_fixture().
     */
    private function assert_user_data_present(array $fixture): void {
        global $DB;

        $userid = $fixture['user']->id;
        $this->assertTrue($DB->record_exists('auth_integracao_identity', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_session', ['identityid' => $fixture['identityid']]));
        $this->assertTrue($DB->record_exists('auth_integracao_field_state', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_identindex', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_last_origin', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_authorize', ['userid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_authorize', ['serviceuserid' => $userid]));
        $this->assertTrue($DB->record_exists('auth_integracao_connection', ['serviceuserid' => $userid]));
    }
}
