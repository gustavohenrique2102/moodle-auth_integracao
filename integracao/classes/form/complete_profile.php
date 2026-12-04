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
 * Complete locally required profile information after institutional authentication.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\form;

use auth_integracao\local\partner_login;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Prompt an authenticated partner user for locally required fields not collected by the origin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class complete_profile extends \moodleform {
    /**
     * Build the local completion form.
     */
    protected function definition(): void {
        $form = $this->_form;
        $state = $this->_customdata;

        $form->addElement('hidden', 'complete', 1);
        $form->setType('complete', PARAM_INT);

        if (!empty($state['needscpf'])) {
            $form->addElement('text', 'cpf', get_string('localcpffield', 'auth_integracao'), [
                'maxlength' => 14,
                'placeholder' => '000.000.000-00',
                'autocomplete' => 'off',
            ]);
            $form->setType('cpf', PARAM_RAW_TRIMMED);
            $form->addRule('cpf', get_string('required'), 'required');
        }

        if (!empty($state['needsaffiliation'])) {
            $choices = ['' => get_string('choosedots')];
            foreach ($state['affiliationoptions'] ?? [] as $option) {
                $choices[$option] = s($option);
            }
            $form->addElement('select', 'affiliation', get_string('localaffiliationfield', 'auth_integracao'), $choices);
            $form->setType('affiliation', PARAM_RAW_TRIMMED);
            $form->addRule('affiliation', get_string('required'), 'required');
        }

        foreach ($state['profileprompts'] ?? [] as $id => $prompt) {
            $name = "completion[$id]";
            $label = s($prompt['label'] ?? $prompt['name']);
            if ($prompt['type'] === 'menu') {
                $choices = ['' => get_string('choosedots')];
                foreach ($prompt['options'] as $option) {
                    $choices[$option] = s($option);
                }
                $form->addElement('select', $name, $label, $choices);
                $form->setType($name, PARAM_RAW);
            } else {
                $attributes = ['autocomplete' => 'off'];
                if (!empty($prompt['cpf'])) {
                    $attributes['inputmode'] = 'numeric';
                    $attributes['maxlength'] = 14;
                } else if (!empty($prompt['maxlen'])) {
                    $attributes['maxlength'] = $prompt['maxlen'];
                }
                $form->addElement('text', $name, $label, $attributes);
                $form->setType($name, PARAM_RAW_TRIMMED);
            }
            $form->addRule($name, get_string('required'), 'required');
        }

        $this->add_action_buttons(true, get_string('continue'));
    }

    /**
     * Validate CPF check digits and affiliation selection before provisioning the account.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Validation errors keyed by form field.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $state = $this->_customdata;

        if (!empty($state['needscpf'])) {
            if (partner_login::normalise_identifier($data['cpf'] ?? '', $state['identifiertype'] ?? 'br_cpf') === null) {
                $errors['cpf'] = get_string('invalidlocalcpf', 'auth_integracao');
            }
        }
        if (!empty($state['needsaffiliation'])) {
            $selected = $data['affiliation'] ?? '';
            if (!in_array($selected, $state['affiliationoptions'] ?? [], true)) {
                $errors['affiliation'] = get_string('invalidlocalaffiliation', 'auth_integracao');
            }
        }

        foreach ($state['profileprompts'] ?? [] as $id => $prompt) {
            $name = "completion[$id]";
            $value = $data['completion'][$id] ?? '';
            if (!is_string($value) || trim($value) === '') {
                $errors[$name] = get_string('required');
            } else if ($prompt['type'] === 'menu' && !in_array($value, $prompt['options'], true)) {
                $errors[$name] = get_string('profilecompletioninvalid', 'auth_integracao');
            } else if (!empty($prompt['cpf']) && partner_login::normalise_cpf($value) === null) {
                $errors[$name] = get_string('invalidlocalcpf', 'auth_integracao');
            } else if (
                $prompt['type'] === 'text' && !empty($prompt['maxlen'])
                && \core_text::strlen($value) > $prompt['maxlen']
            ) {
                $errors[$name] = get_string('profilecompletioninvalid', 'auth_integracao');
            }
        }

        return $errors;
    }
}
