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
 * Upgrade and uninstall lifecycle tests for auth_integracao.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\connection;

/**
 * Verify schema upgrades from legacy versions and cleanup on plugin uninstall.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * Upgrading from 2026120302 preserves legacy originkey rows and adds statusproof and statuschecked.
     */
    public function test_upgrade_from_2026120302_preserves_data(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/auth/integracao/db/upgrade.php');

        $originalversion = get_config('auth_integracao', 'version');
        $dbman = $DB->get_manager();

        try {
            $extratables = [
                'auth_integracao_session',
                'auth_integracao_field_state',
                'auth_integracao_identindex',
                'auth_integracao_last_origin',
            ];
            foreach ($extratables as $tablename) {
                $extra = new \xmldb_table($tablename);
                if ($dbman->table_exists($extra)) {
                    $dbman->drop_table($extra);
                }
            }

            $identitytable = new \xmldb_table('auth_integracao_identity');
            $userpartner = new \xmldb_index('userpartner', XMLDB_INDEX_UNIQUE, ['userid', 'partnerid']);
            if ($dbman->index_exists($identitytable, $userpartner)) {
                $dbman->drop_index($identitytable, $userpartner);
            }
            $currentkey = new \xmldb_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $dbman->drop_key($identitytable, $currentkey);
            $legacyfk = new \xmldb_key('userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
            $dbman->add_key($identitytable, $legacyfk);

            $statusindex = new \xmldb_index('partner_statuschecked', XMLDB_INDEX_NOTUNIQUE, ['partnerid', 'statuschecked', 'id']);
            if ($dbman->index_exists($identitytable, $statusindex)) {
                $dbman->drop_index($identitytable, $statusindex);
            }
            foreach (['statuschecked', 'statusproof'] as $fieldname) {
                $field = new \xmldb_field($fieldname);
                if ($dbman->field_exists($identitytable, $field)) {
                    $dbman->drop_field($identitytable, $field);
                }
            }

            $authorizetable = new \xmldb_table('auth_integracao_authorize');
            $openedatfield = new \xmldb_field('openedat');
            if ($dbman->field_exists($authorizetable, $openedatfield)) {
                $dbman->drop_field($authorizetable, $openedatfield);
            }

            $partnertable = new \xmldb_table('auth_integracao_partner');
            $identifiertypefield = new \xmldb_field('identifiertype');
            if ($dbman->field_exists($partnertable, $identifiertypefield)) {
                $dbman->drop_field($partnertable, $identifiertypefield);
            }

            $connectiontable = new \xmldb_table('auth_integracao_connection');
            foreach (['remoterotated', 'credentialepoch'] as $fieldname) {
                $field = new \xmldb_field($fieldname);
                if ($dbman->field_exists($connectiontable, $field)) {
                    $dbman->drop_field($connectiontable, $field);
                }
            }

            $fieldstatetable = new \xmldb_table('auth_integracao_field_state');
            $this->assertFalse($dbman->table_exists($fieldstatetable));

            $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
                'name' => 'Legacy Origin',
                'baseurl' => 'https://legacy-origin.example.test',
            ]);
            $user1 = $this->getDataGenerator()->create_user();
            $user2 = $this->getDataGenerator()->create_user();
            $legacykey1 = hash('sha256', 'https://legacy-origin.example.test:student1');
            $legacykey2 = hash('sha256', 'https://legacy-origin.example.test:student2');

            $id1 = (int) $DB->insert_record('auth_integracao_identity', (object) [
                'userid' => $user1->id,
                'partnerid' => $partnerid,
                'originkey' => $legacykey1,
            ]);
            $id2 = (int) $DB->insert_record('auth_integracao_identity', (object) [
                'userid' => $user2->id,
                'partnerid' => $partnerid,
                'originkey' => $legacykey2,
            ]);

            set_config('version', 2026120302, 'auth_integracao');
            $this->assertTrue(xmldb_auth_integracao_upgrade(2026120302));

            $this->assertTrue($dbman->field_exists($identitytable, new \xmldb_field('statusproof')));
            $this->assertTrue($dbman->field_exists($identitytable, new \xmldb_field('statuschecked')));
            $this->assertTrue($dbman->table_exists(new \xmldb_table('auth_integracao_session')));
            $this->assertTrue($dbman->table_exists(new \xmldb_table('auth_integracao_field_state')));
            $this->assertTrue($dbman->field_exists($fieldstatetable, new \xmldb_field('notified')));
            $this->assertTrue($dbman->table_exists(new \xmldb_table('auth_integracao_identindex')));
            $this->assertTrue($dbman->table_exists(new \xmldb_table('auth_integracao_last_origin')));
            $this->assertTrue($dbman->field_exists($authorizetable, $openedatfield));
            $this->assertTrue($dbman->field_exists($partnertable, $identifiertypefield));
            $this->assertTrue($dbman->field_exists($connectiontable, new \xmldb_field('credentialepoch')));
            $this->assertTrue($dbman->field_exists($connectiontable, new \xmldb_field('remoterotated')));

            $this->assertSame(2, $DB->count_records('auth_integracao_identity'));
            $saved1 = $DB->get_record('auth_integracao_identity', ['id' => $id1], '*', MUST_EXIST);
            $saved2 = $DB->get_record('auth_integracao_identity', ['id' => $id2], '*', MUST_EXIST);
            $this->assertSame($legacykey1, $saved1->originkey);
            $this->assertSame($legacykey2, $saved2->originkey);
            $this->assertEquals(0, $saved1->statuschecked);
            $this->assertNull($saved1->statusproof);
        } finally {
            set_config('version', $originalversion, 'auth_integracao');
        }
    }

    /**
     * Uninstalling the plugin removes all integracao_service_* accounts and the auth_integracao_service role.
     */
    public function test_uninstall_removes_service_users_and_role(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/auth/integracao/db/uninstall.php');

        $CFG->wwwroot = 'https://origin-uninstall.example.test';
        set_config('auth', 'manual,integracao');
        set_config('enablewebservices', 1);
        set_config('webserviceprotocols', 'rest');

        $cohort = $this->getDataGenerator()->create_cohort();
        $activepartnerid = connection::save_partner((object) [
            'id' => 0,
            'name' => 'Active Partner',
            'baseurl' => 'https://active-uninstall.example.test',
            'canquery' => 0,
            'allowquery' => 1,
        ]);
        connection::save_publication($activepartnerid, [], [(int) $cohort->id]);
        $activeserviceuserid = (int) connection::get($activepartnerid)->serviceuserid;
        $this->assertGreaterThan(0, $activeserviceuserid);

        $detachedserviceuser = $this->getDataGenerator()->create_user([
            'username' => 'integracao_service_' . str_repeat('d', 32),
            'auth' => 'integracao',
        ]);
        $regularuser = $this->getDataGenerator()->create_user([
            'username' => 'regular_student_account',
            'auth' => 'integracao',
        ]);

        $this->assertTrue($DB->record_exists('role', ['shortname' => 'auth_integracao_service']));
        $this->assertTrue($DB->record_exists_select(
            'user',
            "deleted = 0 AND username LIKE 'integracao_service_%'",
            [],
        ));

        $this->assertTrue(xmldb_auth_integracao_uninstall());

        $this->assertFalse($DB->record_exists('role', ['shortname' => 'auth_integracao_service']));
        $this->assertFalse($DB->record_exists_select(
            'user',
            "deleted = 0 AND username LIKE 'integracao_service_%'",
            [],
        ));
        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $activeserviceuserid], MUST_EXIST));
        $this->assertEquals(1, $DB->get_field('user', 'deleted', ['id' => $detachedserviceuser->id], MUST_EXIST));
        $this->assertEquals(0, $DB->get_field('user', 'deleted', ['id' => $regularuser->id], MUST_EXIST));
    }
}
