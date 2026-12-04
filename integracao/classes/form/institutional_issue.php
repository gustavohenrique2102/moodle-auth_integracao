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
 * Issues a one-use invitation for a pairing request.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class institutional_issue extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('hidden', 'action', 'issue');
        $form->setType('action', PARAM_ALPHA);
        $form->addElement(
            'text',
            'requestcode',
            get_string('connectionrequestcode', 'auth_integracao'),
            [
                'id' => 'institutional-requestcode',
                'maxlength' => 2048,
                'size' => 60,
                'autocomplete' => 'off',
                'autocapitalize' => 'off',
                'spellcheck' => 'false',
            ],
        );
        $form->setType('requestcode', PARAM_RAW_TRIMMED);
        $form->addRule('requestcode', null, 'required', null, 'client');
        $this->add_action_buttons(false, get_string('connectionissue', 'auth_integracao'));
    }
}
