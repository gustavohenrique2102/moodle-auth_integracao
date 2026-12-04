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
 * Tests for the destination side of credential rotation.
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
 * Test storing a rotated credential without clobbering a newer pairing.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class token_rotation_test extends \advanced_testcase {
    /**
     * Create an integration that queries an origin and holds a credential for it.
     *
     * @return array Integration ID and the stored encrypted credential.
     */
    private function destination_fixture(): array {
        global $DB;

        $this->resetAfterTest();
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin', 'baseurl' => 'https://origin.example.test', 'canquery' => 1, 'allowquery' => 0,
        ]);
        $encrypted = \core\encryption::encrypt(str_repeat('a', 32));
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid, 'profileenabled' => 1, 'remotetoken' => $encrypted,
        ]);
        return [$partnerid, $encrypted];
    }

    /**
     * The replacement is stored encrypted and stamped.
     */
    public function test_store_rotated_token_replaces_credential(): void {
        [$partnerid, $encrypted] = $this->destination_fixture();
        $this->assertTrue(connection::store_rotated_token($partnerid, $encrypted, str_repeat('b', 32)));
        $link = connection::get($partnerid);
        $this->assertSame(str_repeat('b', 32), \core\encryption::decrypt($link->remotetoken));
        $this->assertEqualsWithDelta(time(), (int) $link->remoterotated, 5);
    }

    /**
     * A rotation answered after a new pairing must not overwrite the newer credential.
     */
    public function test_stale_rotation_does_not_replace_newer_credential(): void {
        [$partnerid, $encrypted] = $this->destination_fixture();
        $this->assertTrue(connection::store_rotated_token($partnerid, $encrypted, str_repeat('b', 32)));
        $this->assertFalse(connection::store_rotated_token($partnerid, $encrypted, str_repeat('c', 32)));
        $this->assertSame(str_repeat('b', 32), \core\encryption::decrypt(connection::get($partnerid)->remotetoken));
    }

    /**
     * Disconnecting forgets the rotation stamp together with the credential.
     */
    public function test_disconnect_clears_rotation_stamp(): void {
        [$partnerid, $encrypted] = $this->destination_fixture();
        connection::store_rotated_token($partnerid, $encrypted, str_repeat('b', 32));
        connection::disconnect($partnerid);
        $link = connection::get($partnerid);
        $this->assertNull($link->remotetoken);
        $this->assertNull($link->remoterotated);
    }
}
