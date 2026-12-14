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
 * Tests the distinction between native and custom published profile fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\field_catalogue;

/**
 * Ensure profile metadata is opt-in and native identifiers stay in their own namespace.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class field_catalogue_test extends \advanced_testcase {
    /**
     * Native catalogue entries require opt-in and cannot collide with legacy or local collection IDs.
     */
    public function test_native_metadata_has_distinct_stable_ids(): void {
        $this->resetAfterTest();
        $customfield = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'department_note',
            'name' => 'Department note',
        ]);
        $id = (int) $customfield->id;
        $legacy = field_catalogue::definitions([$id, -101]);
        $this->assertSame([$id], array_keys($legacy));
        $this->assertSame('department_note', $legacy[$id]['shortname']);

        $fields = field_catalogue::definitions([$id, -101, -105, field_catalogue::LOCAL_COLLECTION_ID], true);
        $this->assertSame([$id, -101, -105], array_keys($fields));
        $this->assertSame('native:idnumber', $fields[-101]['shortname']);
        $this->assertSame('text', $fields[-101]['type']);
        $this->assertSame(255, $fields[-101]['maxlen']);
        $this->assertFalse($fields[-101]['unique']);
        $this->assertSame('menu', $fields[-105]['type']);
        $this->assertContains('BR', $fields[-105]['options']);
        $this->assertNull(field_catalogue::native_name(field_catalogue::LOCAL_COLLECTION_ID));
        $this->assertFalse(field_catalogue::is_profile_alias('native:password'));
        $this->assertFalse(field_catalogue::is_profile_alias('native:auth'));
        $this->assertTrue(field_catalogue::is_profile_alias($fields[-101]['shortname']));
    }

    /**
     * An ID number can be trusted as locked only if Moodle prohibits self-editing it.
     */
    public function test_native_lock_follows_the_origin_users_authentication_settings(): void {
        $this->resetAfterTest();
        $this->assertFalse(field_catalogue::native_value_locked(-101, 'manual'));
        set_config('field_lock_idnumber', 'unlockedifempty', 'auth_manual');
        $this->assertFalse(field_catalogue::native_value_locked(-101, 'manual'));
        set_config('field_lock_idnumber', 'locked', 'auth_manual');
        $this->assertTrue(field_catalogue::native_value_locked(-101, 'manual'));
        $this->assertFalse(field_catalogue::native_value_locked(-101, 'oauth2'));
    }

    /**
     * Add-on CPF fields that store plain text map like text fields.
     */
    public function test_text_addon_datatype_maps_as_text(): void {
        global $DB;

        $this->resetAfterTest();
        $id = (int) $DB->insert_record('user_info_field', (object) [
            'shortname' => 'CPF', 'name' => 'CPF', 'datatype' => 'brcpf', 'categoryid' => 1, 'sortorder' => 1,
        ]);

        $this->assertSame('text', field_catalogue::definitions([$id])[$id]['type']);
        $this->assertSame('text', field_catalogue::mapping_type('brcpf'));
        $this->assertSame('menu', field_catalogue::mapping_type('menu'));
        $this->assertSame('textarea', field_catalogue::mapping_type('textarea'));
    }
}
