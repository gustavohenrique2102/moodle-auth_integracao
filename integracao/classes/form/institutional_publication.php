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
 * Publication settings of this platform as the profile source.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class institutional_publication extends \moodleform {
    /**
     * Defines the form.
     */
    protected function definition(): void {
        $form = $this->_form;
        $data = $this->_customdata;
        $form->addElement('hidden', 'action', 'publication');
        $form->setType('action', PARAM_ALPHA);

        $options = [
            'multiple' => true,
            'noselectionstring' => get_string('publicationnone', 'auth_integracao'),
        ];
        $form->addElement(
            'autocomplete',
            'fields',
            get_string('publicationfields', 'auth_integracao'),
            $data['fieldchoices'],
            $options,
        );
        $form->setDefault('fields', $data['selectedfields']);
        $form->addHelpButton('fields', 'publicationfields', 'auth_integracao');

        $form->addElement(
            'autocomplete',
            'cohorts',
            get_string('publicationcohorts', 'auth_integracao'),
            $data['cohorts'],
            $options,
        );
        $form->setDefault('cohorts', $data['selectedcohorts']);
        $form->addHelpButton('cohorts', 'publicationcohorts', 'auth_integracao');

        $this->add_action_buttons(false, get_string('publicationsave', 'auth_integracao'));
    }
}
