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

namespace auth_integracao\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Change the address of a partner without losing its linked accounts.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class partner_move extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('static', 'currenturl', get_string('movecurrent', 'auth_integracao'), s($this->_customdata['baseurl']));
        $form->addElement('text', 'newurl', get_string('movenew', 'auth_integracao'), ['maxlength' => 255, 'size' => 50]);
        $form->setType('newurl', PARAM_RAW_TRIMMED);
        $form->addRule('newurl', get_string('required'), 'required', null, 'client');
        $form->addElement('checkbox', 'samesite', '', get_string('movesamesite', 'auth_integracao'));
        $this->add_action_buttons(true, get_string('movesubmit', 'auth_integracao'));
    }

    /**
     * Requires a new, valid address and the statement that it is the same Moodle.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array<string, string> Errors keyed by element name.
     */
    public function validation($data, $files): array {
        global $DB;

        $errors = parent::validation($data, $files);
        $url = partner::normalise_base_url((string) ($data['newurl'] ?? ''));
        if ($url === null) {
            $errors['newurl'] = get_string('invalidbaseurl', 'auth_integracao');
        } else if ($DB->record_exists('auth_integracao_partner', ['baseurl' => $url])) {
            $errors['newurl'] = get_string('duplicateurl', 'auth_integracao');
        }
        if (empty($data['samesite'])) {
            $errors['samesite'] = get_string('movesamesiterequired', 'auth_integracao');
        }
        return $errors;
    }
}
