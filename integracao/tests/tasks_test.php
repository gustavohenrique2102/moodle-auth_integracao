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

use auth_integracao\local\connection;
use auth_integracao\task\check_active_sessions;
use auth_integracao\task\cleanup_authorizations;
use auth_integracao\task\rebuild_identifier_index;
use auth_integracao\task\rotate_credentials;

/**
 * Tests the scheduled tasks of the plugin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tasks_test extends \advanced_testcase {
    /**
     * Creates a paired destination.
     *
     * @return int Partner id.
     */
    private function destination(): int {
        global $DB;

        $this->resetAfterTest();
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin', 'baseurl' => 'https://origin.example.test', 'canquery' => 1, 'allowquery' => 0,
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid,
            'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
        ]);
        return $partnerid;
    }

    /**
     * Every task has a readable name.
     */
    public function test_task_names(): void {
        $classes = [
            check_active_sessions::class,
            cleanup_authorizations::class,
            rebuild_identifier_index::class,
            rotate_credentials::class,
        ];
        foreach ($classes as $class) {
            $this->assertNotEmpty((new $class())->get_name());
        }
    }

    /**
     * The identifier index is rebuilt and expired authorisations are removed without errors.
     */
    public function test_maintenance_tasks_run(): void {
        $this->resetAfterTest();
        $this->expectOutputRegex('/Identifiers indexed/');
        (new rebuild_identifier_index())->execute();
        (new cleanup_authorizations())->execute();
        $this->assertTrue(true);
    }

    /**
     * A pending rotation retry window skips the partner; an unreachable origin is counted as a failure.
     */
    public function test_rotation_skips_waiting_partners_and_reports_failures(): void {
        $partnerid = $this->destination();
        set_config('rotationretry_' . $partnerid, time() + HOURSECS, 'auth_integracao');
        $before = connection::get($partnerid)->remotetoken;
        (new rotate_credentials())->execute();
        $this->assertSame($before, connection::get($partnerid)->remotetoken);

        unset_config('rotationretry_' . $partnerid, 'auth_integracao');
        \curl::mock_response('');
        $this->expectOutputRegex('/./');
        (new rotate_credentials())->execute();
        $this->assertSame($before, connection::get($partnerid)->remotetoken);
        $this->assertSame(1, \auth_integracao\local\health::failures($partnerid));
    }

    /**
     * A valid replacement is stored.
     */
    public function test_rotation_stores_the_new_credential(): void {
        $partnerid = $this->destination();
        // Responses are served last in, first out: the rotation, then the catalogue read that uses the new token.
        \curl::mock_response(json_encode(['fields' => []]));
        \curl::mock_response(json_encode(['token' => str_repeat('b', 32), 'validuntil' => time() + 90 * DAYSECS]));
        (new rotate_credentials())->execute();
        $this->assertSame(
            str_repeat('b', 32),
            \core\encryption::decrypt(connection::get($partnerid)->remotetoken),
        );
    }

    /**
     * After a failed status check, the other identities of the same origin wait for the next run.
     */
    public function test_status_task_skips_an_unreachable_origin(): void {
        global $DB;

        $partnerid = $this->destination();
        $handler = new \core\tests\session\mock_handler();
        foreach ([1, 2] as $n) {
            $user = $this->getDataGenerator()->create_user();
            $handler->add_test_session((object) ['userid' => $user->id, 'sid' => 'session-' . $n]);
            $identityid = (int) $DB->insert_record('auth_integracao_identity', (object) [
                'partnerid' => $partnerid, 'userid' => $user->id, 'originkey' => str_repeat((string) $n, 64),
                'statusproof' => \core\encryption::encrypt('proof' . $n), 'statuschecked' => 0,
            ]);
            $DB->insert_record('auth_integracao_session', (object) [
                'identityid' => $identityid, 'sessionhash' => hash('sha256', 'session-' . $n), 'timecreated' => time(),
            ]);
        }
        \curl::mock_response('');
        $this->expectOutputRegex('/./');
        (new check_active_sessions())->execute();
        $checked = $DB->get_records_menu('auth_integracao_identity', null, 'id', 'id, statuschecked');
        $this->assertSame(0, count(array_filter($checked)));
        $this->assertGreaterThan(time(), (int) get_config('auth_integracao', 'statusretry_' . $partnerid));
        $this->assertSame(1, \auth_integracao\local\health::failures($partnerid));
    }

    /**
     * Without tracked sessions the status task has nothing to check.
     */
    public function test_status_task_without_sessions(): void {
        $this->destination();
        (new check_active_sessions())->execute();
        $this->assertTrue(true);
    }
}
