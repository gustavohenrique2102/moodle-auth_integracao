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
 * Test the rules for mapped profile fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\profile_mapping;

/**
 * Test the rules for mapped profile fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_mapping_test extends \advanced_testcase {
    /**
     * Test differing source and destination list labels and preservation of a saved value.
     */
    public function test_menu_mapping_and_missing_value(): void {
        $source = [5 => ['id' => 5, 'shortname' => 'role', 'type' => 'menu', 'options' => ['Teacher']]];
        $target = [7 => ['id' => 7, 'shortname' => 'rolelocal', 'type' => 'menu', 'options' => ['Docente', 'Outro']]];
        $rule = profile_mapping::select_rule(
            ['target' => 7, 'source' => 5, 'fallback' => 'default', 'default' => 'Outro', 'options' => [0 => 1]],
            $source,
            $target,
        );
        $rule['target'] = $target[7];
        $this->assertSame('Docente', profile_mapping::resolve_value($rule, ['role' => 'Teacher'], ''));
        $this->assertSame('Outro', profile_mapping::resolve_value($rule, ['role' => 'Unknown'], ''));
        $this->assertNull(profile_mapping::resolve_value($rule, ['role' => 'Unknown'], 'Docente'));
    }

    /**
     * A required field needs a usable local policy.
     */
    public function test_cannot_ignore_required_field(): void {
        $target = [7 => ['id' => 7, 'shortname' => 'number', 'type' => 'text', 'required' => true]];
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('mappinginvalid', 'auth_integracao'));
        profile_mapping::select_rule(['target' => 7, 'source' => 0, 'fallback' => 'ignore'], [], $target);
    }
}
