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
 * Select a partner Moodle for native sign-in.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Select a partner and continue to its login page.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class login extends \moodleform {
    /**
     * Build the Moodle login form.
     */
    protected function definition(): void {
        $form = $this->_form;
        $options = [0 => get_string('choosedots')] + array_map('s', $this->_customdata);
        $form->addElement('select', 'partnerid', get_string('partnername', 'auth_integracao'), $options);
        $form->setType('partnerid', PARAM_INT);
        if (count($this->_customdata) === 1) {
            $form->setDefault('partnerid', array_key_first($this->_customdata));
        }
        $this->add_action_buttons(true, get_string('authorizationcontinue', 'auth_integracao'));
    }

    /**
     * Require a currently available partner before requesting native sign-in.
     *
     * @param array $data The submitted values.
     * @param array $files The submitted files.
     * @return array Field validation errors.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (!isset($this->_customdata[$data['partnerid'] ?? 0])) {
            $errors['partnerid'] = get_string('selectpartner', 'auth_integracao');
        }
        return $errors;
    }
}
