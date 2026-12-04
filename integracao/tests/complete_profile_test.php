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
 * Regression coverage for local profile completion.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\form\complete_profile;

/**
 * Validate generic and legacy values entered on the destination Moodle.
 *
 */
final class complete_profile_test extends \advanced_testcase {
    /**
     * A form submits only the requested text, menu and CPF fields.
     */
    public function test_generic_fields_are_exported_to_completion(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $state = ['profileprompts' => [
            -3 => ['label' => 'Identifier', 'type' => 'text', 'maxlen' => 24],
            11 => ['label' => 'Unit', 'type' => 'menu', 'options' => ['Unit A', ' Unit B ']],
            12 => ['label' => 'CPF', 'type' => 'text', 'cpf' => true],
        ]];
        $submitted = [-3 => ' C-123 ', 11 => ' Unit B ', 12 => '529.982.247-25'];
        complete_profile::mock_submit(['complete' => 1, 'completion' => $submitted + [99 => 'Unexpected']]);

        $form = new complete_profile(new \moodle_url('/auth/integracao/login.php'), $state);
        $data = $form->get_data();
        $this->assertNotNull($data);
        $this->assertSame([-3 => 'C-123', 11 => ' Unit B ', 12 => '529.982.247-25'], $data->completion);
    }

    /**
     * The form rejects options and text outside the signed-in request's definitions.
     */
    public function test_generic_fields_validate_against_prompt_definitions(): void {
        $this->resetAfterTest();
        $form = new complete_profile(new \moodle_url('/auth/integracao/login.php'), [
            'profileprompts' => [
                -3 => ['label' => 'Identifier', 'type' => 'text', 'maxlen' => 3],
                11 => ['label' => 'Unit', 'type' => 'menu', 'options' => ['Unit A', 'Unit B']],
                12 => ['label' => 'CPF', 'type' => 'text', 'cpf' => true],
            ],
        ]);
        $errors = $form->validation(['completion' => [-3 => 'Too long', 11 => 'Unexpected', 12 => '11111111111']], []);
        $this->assertArrayHasKey('completion[-3]', $errors);
        $this->assertArrayHasKey('completion[11]', $errors);
        $this->assertSame(get_string('invalidlocalcpf', 'auth_integracao'), $errors['completion[12]']);
    }
}
