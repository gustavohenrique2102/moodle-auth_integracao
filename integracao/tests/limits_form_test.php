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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\form\limits;

/**
 * Tests for the limits tab of the partner platforms page.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class limits_form_test extends \advanced_testcase {
    /**
     * Defaults apply until something is saved.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $this->assertSame([
            'startlimitip' => 300,
            'startlimitpartner' => 600,
            'maxpending' => 1000,
            'maxunconfirmed' => 24,
            'tokenlifetime' => 90,
        ], limits::current());
    }

    /**
     * Saved values are read back, including zero (limit disabled).
     */
    public function test_save_and_read_back(): void {
        $this->resetAfterTest();
        limits::save((object) [
            'startlimitip' => '0',
            'startlimitpartner' => '25',
            'maxpending' => '50',
            'maxunconfirmed' => '0',
            'tokenlifetime' => '120',
        ]);
        $this->assertSame([
            'startlimitip' => 0,
            'startlimitpartner' => 25,
            'maxpending' => 50,
            'maxunconfirmed' => 0,
            'tokenlifetime' => 120,
        ], limits::current());
        $this->assertSame('120', get_config('auth_integracao', 'tokenlifetime'));
    }

    /**
     * Only the documented values are accepted.
     */
    public function test_validation_accepts_only_documented_values(): void {
        $this->resetAfterTest();
        $form = new limits();
        $errors = static fn(array $data): array => array_keys($form->validation($data + [
            'startlimitip' => '10',
            'startlimitpartner' => '60',
            'maxpending' => '100',
            'maxunconfirmed' => '24',
            'tokenlifetime' => '90',
        ], []));
        $this->assertSame([], $errors([]));
        $this->assertSame([], $errors(['startlimitip' => '0', 'tokenlifetime' => '-1']));
        $this->assertSame([], $errors(['tokenlifetime' => '3650']));
        $this->assertSame(['startlimitip'], $errors(['startlimitip' => '-5']));
        $this->assertSame(['startlimitpartner'], $errors(['startlimitpartner' => '10001']));
        $this->assertSame([], $errors(['maxunconfirmed' => '0']));
        $this->assertSame(['maxpending'], $errors(['maxpending' => '9']));
        $this->assertSame(['maxunconfirmed'], $errors(['maxunconfirmed' => '8761']));
        $this->assertSame(['tokenlifetime'], $errors(['tokenlifetime' => '30']));
        $this->assertSame(['tokenlifetime'], $errors(['tokenlifetime' => '0']));
        $this->assertSame(['tokenlifetime'], $errors(['tokenlifetime' => '-7']));
    }

    /**
     * The limits are a tab of the partners page, not a separate admin page.
     */
    public function test_limits_are_not_a_separate_admin_page(): void {
        global $CFG;
        $this->resetAfterTest();
        require_once($CFG->libdir . '/adminlib.php');
        $root = admin_get_root(true, true);
        $this->assertNull($root->locate('auth_integracao_limits'));
    }
}
