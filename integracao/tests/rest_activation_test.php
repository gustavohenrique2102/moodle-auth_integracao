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
 * Tests for explicit origin REST activation.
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

/**
 * Verify that configuring a partnership changes no global settings without explicit authorization.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rest_activation_test extends \advanced_testcase {
    /**
     * Use a disabled REST protocol and preserve an existing unrelated protocol.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->wwwroot = 'https://origin.example.test';
        set_config('auth', 'manual,integracao');
        set_config('enablewebservices', 0);
        set_config('webserviceprotocols', 'soap');
    }

    /**
     * Saving publication does not activate REST, and explicit activation provisions the pending integration.
     */
    public function test_explicit_activation_provisions_pending_origin(): void {
        global $DB;

        $partnerid = $this->create_partner(true);
        $cohort = $this->getDataGenerator()->create_cohort();
        connection::save_publication($partnerid, [], [(int) $cohort->id]);
        $this->assertEmpty(get_config('core', 'enablewebservices'));
        $this->assertSame('soap', get_config('core', 'webserviceprotocols'));
        $this->assertEmpty(connection::get($partnerid)->serviceuserid);
        $this->assertSame('connectionrestrequired', connection::publication_blocker());

        connection::enable_origin_rest($partnerid);
        $this->assertNotEmpty(get_config('core', 'enablewebservices'));
        $this->assertSame('soap,rest', get_config('core', 'webserviceprotocols'));
        $this->assertNull(connection::publication_blocker());
        $serviceuserid = connection::get($partnerid)->serviceuserid;
        $this->assertNotEmpty($serviceuserid);
        $this->assertTrue($DB->record_exists('user', ['id' => $serviceuserid, 'auth' => 'integracao']));
        $this->assertFalse($DB->record_exists('external_tokens', ['userid' => $serviceuserid]));
    }

    /**
     * A destination can generate a pairing request with local REST disabled and cannot opt in as an origin.
     */
    public function test_destination_can_pair_without_local_rest(): void {
        $partnerid = $this->create_partner(false);
        $this->assertNotEmpty(pairing::create_pairing_request($partnerid)['challenge']);

        try {
            connection::enable_origin_rest($partnerid);
            $this->fail('A destination-only integration activated global REST.');
        } catch (\moodle_exception $error) {
            $this->assertSame('connectiondenied', $error->errorcode);
        }
        $this->assertEmpty(get_config('core', 'enablewebservices'));
        $this->assertSame('soap', get_config('core', 'webserviceprotocols'));
    }

    /**
     * A config.php restriction must not be silently changed in the database.
     */
    public function test_respects_configuration_file_restrictions(): void {
        global $CFG;

        $partnerid = $this->create_partner(true);
        $CFG->config_php_settings['webserviceprotocols'] = 'soap';
        $this->assertSame('connectionrestlocked', connection::publication_blocker());
        try {
            connection::enable_origin_rest($partnerid);
            $this->fail('A locked Moodle configuration was changed.');
        } catch (\moodle_exception $error) {
            $this->assertSame('connectionrestlocked', $error->errorcode);
        }
        $this->assertEmpty(get_config('core', 'enablewebservices'));
        $this->assertSame('soap', get_config('core', 'webserviceprotocols'));
    }

    /**
     * Create an allowed origin or an outward-only destination.
     *
     * @param bool $origin Whether the integration is authorised to publish.
     * @return int Partner record ID.
     */
    private function create_partner(bool $origin): int {
        return connection::save_partner((object) [
            'id' => 0,
            'name' => 'Partner Site',
            'baseurl' => 'https://partner.example.test',
            'canquery' => (int) !$origin,
            'allowquery' => (int) $origin,
        ]);
    }
}
