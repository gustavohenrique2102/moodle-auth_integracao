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
 * Tests for integration health tracking and audit events.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\health;

/**
 * Test failure counting, single notification and event contents.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class health_test extends \advanced_testcase {
    /**
     * Four failures stay silent and the fifth warns the administrators exactly once.
     */
    public function test_five_failures_notify_admins_once(): void {
        $this->preventResetByRollback();
        $this->resetAfterTest();
        set_config('auth', 'manual,integracao');
        $sink = $this->redirectMessages();
        for ($i = 0; $i < health::THRESHOLD - 1; $i++) {
            $this->assertFalse(health::record(7, false));
        }
        $this->assertCount(0, $sink->get_messages());
        $this->assertTrue(health::record(7, false));
        $this->assertFalse(health::record(7, false));
        $messages = $sink->get_messages();
        $this->assertCount(count(get_admins()), $messages);
        $this->assertSame('integrationhealth', $messages[0]->eventtype);
    }

    /**
     * One success clears the failure streak.
     */
    public function test_success_resets_failure_count(): void {
        $this->resetAfterTest();
        health::record(7, false);
        health::record(7, false);
        $this->assertSame(2, health::failures(7));
        health::record(7, true);
        $this->assertSame(0, health::failures(7));
    }

    /**
     * A new warning is allowed once the notification interval has passed.
     */
    public function test_notification_repeats_after_interval(): void {
        $this->preventResetByRollback();
        $this->resetAfterTest();
        set_config('auth', 'manual,integracao');
        $sink = $this->redirectMessages();
        for ($i = 0; $i < health::THRESHOLD; $i++) {
            health::record(7, false);
        }
        set_config('healthnotified_7', time() - health::NOTIFY_INTERVAL - 1, 'auth_integracao');
        $this->assertTrue(health::record(7, false));
        $this->assertCount(2 * count(get_admins()), $sink->get_messages());
    }

    /**
     * Forgetting an integration removes both counters.
     */
    public function test_forget_removes_counters(): void {
        $this->resetAfterTest();
        set_config('auth', 'manual,integracao');
        for ($i = 0; $i < health::THRESHOLD; $i++) {
            health::record(7, false);
        }
        health::forget(7);
        $this->assertSame(0, health::failures(7));
        $this->assertFalse(get_config('auth_integracao', 'healthnotified_7'));
    }

    /**
     * Audit events carry identifiers and counts only.
     */
    public function test_audit_events_have_no_personal_data(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEvents();
        \auth_integracao\event\integration_revoked::create(['other' => ['integrationid' => 3]])->trigger();
        \auth_integracao\event\sessions_revoked::create(['other' => ['integrationid' => 3, 'count' => 2]])->trigger();
        $events = $sink->get_events();
        $this->assertCount(2, $events);
        foreach ($events as $event) {
            $this->assertSame([], array_diff_key($event->other, ['integrationid' => 1, 'count' => 1]));
            $this->assertSame(\context_system::instance()->id, $event->contextid);
            $this->assertNotEmpty($event->get_description());
        }
    }
}
