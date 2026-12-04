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
 * Tests for the personal identifier index.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\identifier_index;

/**
 * Test lookups, drift repair and the observers that keep the index current.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class identifier_index_test extends \advanced_testcase {
    /** @var int Local profile field holding the identifier. */
    private int $fieldid;

    /**
     * Create the identifier field and an integration that maps it.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'cpf', 'name' => 'CPF', 'locked' => 0, 'visible' => 1, 'param2' => 14,
        ]);
        $this->fieldid = (int) $field->id;
        $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin', 'baseurl' => 'https://origin.example.test', 'canquery' => 1, 'allowquery' => 0,
            'targetcpf' => 'cpf', 'identifiertype' => 'br_cpf',
        ]);
    }

    /**
     * Write a profile value the way an administrator edit would, then raise the update event.
     *
     * @param \stdClass $user User to edit.
     * @param string $value Raw field value.
     */
    private function admin_edit(\stdClass $user, string $value): void {
        global $CFG;

        require_once($CFG->dirroot . '/user/profile/lib.php');
        profile_save_data((object) ['id' => $user->id, 'profile_field_cpf' => $value]);
        \core\event\user_updated::create_from_userid($user->id)->trigger();
    }

    /**
     * An edit made outside the plugin is indexed and then found by its canonical value.
     */
    public function test_admin_edit_outside_plugin_updates_index(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->admin_edit($user, '529.982.247-25');
        $this->assertSame((int) $user->id, identifier_index::owner($this->fieldid, '52998224725'));
        $this->admin_edit($user, '111.444.777-35');
        $this->assertNull(identifier_index::owner($this->fieldid, '52998224725'));
        $this->assertSame((int) $user->id, identifier_index::owner($this->fieldid, '11144477735'));
    }

    /**
     * A value another user already holds keeps its original owner.
     */
    public function test_duplicate_identifier_keeps_first_owner(): void {
        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        $this->admin_edit($first, '529.982.247-25');
        $this->admin_edit($second, '52998224725');
        $this->assertSame((int) $first->id, identifier_index::owner($this->fieldid, '52998224725'));
    }

    /**
     * A deleted user stops owning the identifier.
     */
    public function test_deleted_user_frees_identifier(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->admin_edit($user, '529.982.247-25');
        delete_user($user);
        $this->assertNull(identifier_index::owner($this->fieldid, '52998224725'));
    }

    /**
     * Rebuild repairs entries missing because data was written without any event.
     */
    public function test_rebuild_reindexes_existing_rows(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('user_info_data', (object) [
            'userid' => $user->id, 'fieldid' => $this->fieldid, 'data' => '529.982.247-25', 'dataformat' => 0,
        ]);
        $this->assertNull(identifier_index::owner($this->fieldid, '52998224725'));
        $this->assertSame(1, identifier_index::rebuild());
        $this->assertSame((int) $user->id, identifier_index::owner($this->fieldid, '52998224725'));
    }

    /**
     * Choosing a new identifier field indexes it soon through a single queued task.
     */
    public function test_scheduled_rebuild_indexes_a_new_field_once(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('user_info_data', (object) [
            'userid' => $user->id, 'fieldid' => $this->fieldid, 'data' => '529.982.247-25', 'dataformat' => 0,
        ]);
        identifier_index::schedule_rebuild();
        identifier_index::schedule_rebuild();
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\auth_integracao\task\index_identifiers::class));
        $this->expectOutputRegex('/Identifiers indexed: 1/');
        $this->runAdhocTasks(\auth_integracao\task\index_identifiers::class);
        $this->assertSame((int) $user->id, identifier_index::owner($this->fieldid, '52998224725'));
    }

    /**
     * Only a hash of the identifier is stored.
     */
    public function test_index_stores_no_plain_identifier(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $this->admin_edit($user, '529.982.247-25');
        $hash = $DB->get_field('auth_integracao_identindex', 'hash', ['userid' => $user->id], MUST_EXIST);
        $this->assertSame(64, strlen($hash));
        $this->assertStringNotContainsString('52998224725', $hash);
    }
}
