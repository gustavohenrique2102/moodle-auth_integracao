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
 * Provenance and institution audit tests for auth_integracao.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\event\origin_changed;
use auth_integracao\local\last_origin;
use auth_integracao\local\profile_mapping;
use auth_integracao\local\profile_provenance;
use auth_integracao\task\notify_profile_completion;

/**
 * Protect known defaults and preserve identity-free event details.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_provenance_test extends \advanced_testcase {
    /**
     * Create a local integration.
     *
     * @param string $name Short fixture name.
     * @return int
     */
    private function add_integration(string $name): int {
        global $DB;

        return $DB->insert_record('auth_integracao_partner', (object) [
            'name' => $name,
            'baseurl' => "https://$name.example.test",
        ]);
    }

    /**
     * Default to declare prompts only for unchanged values assigned by that integration.
     */
    public function test_rule_transition_preserves_unknown_values_and_collects_confirmed_defaults(): void {
        global $DB;

        $this->resetAfterTest();
        $partnerid = $this->add_integration('training');
        $otherpartnerid = $this->add_integration('other');
        $user = $this->getDataGenerator()->create_user();
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'category',
            'name' => 'Category',
            'datatype' => 'menu',
            'param1' => "General\nSpecial",
        ]);
        $fieldid = (int) $field->id;
        $target = profile_mapping::definitions();
        $defaultinput = ['target' => $fieldid, 'fallback' => 'default', 'default' => 'General'];
        $default = profile_mapping::select_rule($defaultinput, [], $target);
        $declare = profile_mapping::select_rule(['target' => $fieldid, 'fallback' => 'declare'], [], $target);
        $defaultmapping = ['profile' => [$fieldid => $default]];
        [, $writes, $prompts, $metadata] = profile_mapping::prepare($defaultmapping, [], $user, [], $partnerid);
        $this->assertEmpty($prompts);
        $this->assertSame('General', $writes['profile_field_category']);
        $valueid = $DB->insert_record('user_info_data', (object) [
            'userid' => $user->id, 'fieldid' => $fieldid, 'data' => 'General',
        ]);
        profile_provenance::record((int) $user->id, $partnerid, $metadata);
        profile_provenance::change_rule($partnerid, $fieldid, $default, $declare);

        $state = $DB->get_record('auth_integracao_field_state', ['userid' => $user->id, 'fieldid' => $fieldid], '*', MUST_EXIST);
        $this->assertEquals(1, $state->pending);
        $this->assertNotSame('General', $state->valueproof);
        $mapping = ['profile' => [$fieldid => $declare]];
        [, , $prompts] = profile_mapping::prepare($mapping, [], $user, [], $otherpartnerid);
        $this->assertEmpty($prompts);

        $DB->set_field('user_info_data', 'data', 'Special', ['id' => $valueid]);
        [, $writes, $prompts] = profile_mapping::prepare($mapping, [], $user, [], $partnerid);
        $this->assertEmpty($writes);
        $this->assertEmpty($prompts);

        $DB->set_field('user_info_data', 'data', 'General', ['id' => $valueid]);
        [, , $prompts] = profile_mapping::prepare($mapping, [], $user, [], $partnerid);
        $this->assertArrayHasKey($fieldid, $prompts);

        [, $writes, $prompts, $metadata] = profile_mapping::prepare($mapping, [], $user, [$fieldid => 'Special'], $partnerid);
        $this->assertEmpty($prompts);
        $this->assertSame('Special', $writes['profile_field_category']);
        profile_provenance::record((int) $user->id, $partnerid, $metadata);
        $updated = $DB->get_record('auth_integracao_field_state', ['id' => $state->id], '*', MUST_EXIST);
        $this->assertEquals(0, $updated->pending);
        $this->assertSame('declared', $updated->method);
        $this->assertNull($updated->valueproof);
        $this->assertNotSame($state->rulehash, $updated->rulehash);
    }

    /**
     * Pending declarations send one Moodle notification across fields and repeated task runs.
     */
    public function test_pending_profile_notification_is_sent_once(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('messaging', 1);
        set_config('auth', 'manual,integracao');
        $partnerid = $this->add_integration('training-notification');
        $user = $this->getDataGenerator()->create_user();
        $default = ['fallback' => 'default'];
        $declare = ['fallback' => 'declare'];
        for ($i = 1; $i <= 2; $i++) {
            $field = $this->getDataGenerator()->create_custom_profile_field([
                'shortname' => 'area' . $i,
                'name' => 'Area ' . $i,
                'datatype' => 'text',
            ]);
            $fieldid = (int) $field->id;
            $DB->insert_record('user_info_data', (object) [
                'userid' => $user->id,
                'fieldid' => $fieldid,
                'data' => 'General',
            ]);
            $metadata = profile_provenance::describe($default, 'default', 'General');
            profile_provenance::record((int) $user->id, $partnerid, [$fieldid => $metadata]);
            profile_provenance::change_rule($partnerid, $fieldid, $default, $declare);
        }

        $sink = $this->redirectMessages();
        $task = new notify_profile_completion();
        $task->execute();
        $task->execute();
        $messages = $sink->get_messages();
        $sink->close();

        $this->assertCount(1, $messages);
        $this->assertEquals($user->id, $messages[0]->useridto);
        $this->assertSame('auth_integracao', $messages[0]->component);
        $this->assertEquals(2, $DB->count_records('auth_integracao_field_state', [
            'userid' => $user->id, 'partnerid' => $partnerid, 'pending' => 1, 'notified' => 1,
        ]));
    }

    /**
     * Suspended accounts and notices waiting for a retry do not hold the queue.
     */
    public function test_pending_notification_skips_suspended_and_deferred_accounts(): void {
        global $DB;

        $this->resetAfterTest();
        set_config('auth', 'manual,integracao');
        $partnerid = $this->add_integration('training-deferred');
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'shortname' => 'area', 'name' => 'Area', 'datatype' => 'text',
        ]);
        $users = [];
        foreach (['suspended' => 1, 'deferred' => 0] as $name => $suspended) {
            $users[$name] = $this->getDataGenerator()->create_user(['suspended' => $suspended]);
            $DB->insert_record('auth_integracao_field_state', (object) [
                'userid' => $users[$name]->id, 'partnerid' => $partnerid, 'fieldid' => $field->id,
                'method' => 'default', 'rulehash' => 'rule', 'pending' => 1, 'notified' => 0,
                'nextattempt' => $name === 'deferred' ? time() + HOURSECS : 0, 'timemodified' => time(),
            ]);
        }

        $sink = $this->redirectMessages();
        (new notify_profile_completion())->execute();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
        $this->assertSame(0, $DB->count_records('auth_integracao_field_state', ['notified' => 1]));
    }

    /**
     * The last authorised institution changes only when a different integration is used.
     */
    public function test_last_origin_records_transition_without_profile_values(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $first = $this->add_integration('first');
        $second = $this->add_integration('second');
        foreach ([$first, $second] as $partnerid) {
            $DB->insert_record('auth_integracao_identity', (object) [
                'userid' => $user->id, 'partnerid' => $partnerid, 'originkey' => hash('sha256', "origin-$partnerid"),
            ]);
        }

        $sink = $this->redirectEvents();
        last_origin::record((int) $user->id, $first);
        last_origin::record((int) $user->id, $first);
        last_origin::record((int) $user->id, $second);
        $events = $sink->get_events();
        $sink->close();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(origin_changed::class, $events[1]);
        $this->assertSame(['fromintegrationid' => $first, 'tointegrationid' => $second], $events[1]->get_data()['other']);
        $this->assertEquals($second, $DB->get_field('auth_integracao_last_origin', 'partnerid', ['userid' => $user->id]));
    }
}
