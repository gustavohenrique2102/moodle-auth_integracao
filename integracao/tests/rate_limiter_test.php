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
 * Tests for the sign-in start limiter.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\rate_limiter;

/**
 * Test the sliding-window limiter and configured overrides.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rate_limiter_test extends \advanced_testcase {
    /**
     * The eleventh hit inside the window is refused, other keys are unaffected.
     */
    public function test_ip_limit_blocks_eleventh_start(): void {
        $this->resetAfterTest();
        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue(rate_limiter::hit('start_ip', '192.0.2.1', 10, 300));
        }
        $this->assertFalse(rate_limiter::hit('start_ip', '192.0.2.1', 10, 300));
        $this->assertTrue(rate_limiter::hit('start_ip', '192.0.2.2', 10, 300));
        $this->assertTrue(rate_limiter::hit('start_partner', '192.0.2.1', 10, 300));
    }

    /**
     * A limit of zero disables throttling.
     */
    public function test_zero_limit_disables_throttling(): void {
        $this->resetAfterTest();
        for ($i = 0; $i < 50; $i++) {
            $this->assertTrue(rate_limiter::hit('start_ip', '192.0.2.9', 0, 300));
        }
    }

    /**
     * Plugin configuration overrides the default and an unset value keeps it.
     */
    public function test_configured_limit_overrides_default(): void {
        $this->resetAfterTest();
        $this->assertSame(10, rate_limiter::configured('startlimitip', 10));
        set_config('startlimitip', 3, 'auth_integracao');
        $this->assertSame(3, rate_limiter::configured('startlimitip', 10));
    }
}
