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
 * Partner platform administration form.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for managing a partner platform's identity and independent direction permissions.
 *
 * Catalogue discovery, PKCE pairing and field equivalences are managed directly in the
 * Partnerships configuration tabs once the partner record is saved.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class partner extends \moodleform {
    /**
     * Add the partner identification and independent direction settings.
     */
    protected function definition(): void {
        $form = $this->_form;
        $form->addElement('text', 'name', get_string('partnername', 'auth_integracao'), ['maxlength' => 255, 'size' => 50]);
        $form->setType('name', PARAM_TEXT);
        $form->addRule('name', get_string('required'), 'required', null, 'client');

        $form->addElement('text', 'baseurl', get_string('baseurl', 'auth_integracao'), ['maxlength' => 255, 'size' => 50]);
        $form->setType('baseurl', PARAM_RAW_TRIMMED);
        $form->addRule('baseurl', get_string('required'), 'required', null, 'client');

        if (!empty($this->_customdata['moveurl'])) {
            $form->addElement('static', 'movehint', '', \html_writer::link(
                $this->_customdata['moveurl'],
                get_string('movelink', 'auth_integracao'),
            ));
        }

        $form->addElement('selectyesno', 'allowquery', get_string('allowquery', 'auth_integracao'));
        $form->addHelpButton('allowquery', 'allowquery', 'auth_integracao');
        $form->setDefault('allowquery', 0);
        $form->addElement('selectyesno', 'canquery', get_string('canquery', 'auth_integracao'));
        $form->addHelpButton('canquery', 'canquery', 'auth_integracao');
        $form->setDefault('canquery', 0);
        $formats = [
            'digits' => get_string('cpfformatdigits', 'auth_integracao'),
            'formatted' => get_string('cpfformatformatted', 'auth_integracao'),
        ];
        $form->addElement(
            'select',
            'identifiertype',
            get_string('identifiertype', 'auth_integracao'),
            \auth_integracao\local\identifier\registry::options(),
        );
        $form->addHelpButton('identifiertype', 'identifiertype', 'auth_integracao');
        $form->setDefault('identifiertype', 'none');
        $form->addElement('select', 'sourcecpfformat', get_string('sourcecpfformat', 'auth_integracao'), [
            'both' => get_string('cpfformatboth', 'auth_integracao'),
        ] + $formats);
        $form->setDefault('sourcecpfformat', 'both');
        $form->addElement('select', 'targetcpfformat', get_string('targetcpfformat', 'auth_integracao'), $formats);
        $form->setDefault('targetcpfformat', 'formatted');

        $originoptions = ['' => get_string('none')];
        foreach ($this->_customdata['originchoices'] as $key => [$field, $value]) {
            $originoptions[$key] = s($field->name . ' — ' . $value);
        }
        $form->addElement('select', 'originchoice', get_string('originprofilechoice', 'auth_integracao'), $originoptions);
        $form->addHelpButton('originchoice', 'originprofilechoice', 'auth_integracao');

        foreach (['identifiertype', 'sourcecpfformat', 'targetcpfformat', 'originchoice'] as $name) {
            $form->hideIf($name, 'canquery', 'eq', 0);
        }
        $form->hideIf('sourcecpfformat', 'identifiertype', 'eq', 'none');
        $form->hideIf('targetcpfformat', 'identifiertype', 'eq', 'none');

        $form->addElement('static', 'pairinghint', '', get_string('pairingflowhint', 'auth_integracao'));

        $this->add_action_buttons();
    }

    /**
     * Check the form data before saving a partner.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array Validation errors keyed by form field.
     */
    public function validation($data, $files): array {
        global $DB;

        $errors = parent::validation($data, $files);
        if (!empty($data['originchoice']) && !isset($this->_customdata['originchoices'][$data['originchoice']])) {
            $errors['originchoice'] = get_string('originprofileinvalid', 'auth_integracao');
        }
        $name = trim($data['name']);
        if ($name === '' || \core_text::strlen($name) > 255) {
            $errors['name'] = get_string('invalidname', 'auth_integracao');
        }

        $baseurl = self::normalise_base_url($data['baseurl']);
        if ($baseurl === null) {
            $errors['baseurl'] = get_string('invalidbaseurl', 'auth_integracao');
        } else if (
            $DB->record_exists_select(
                'auth_integracao_partner',
                'baseurl = :baseurl AND id <> :id',
                ['baseurl' => $baseurl, 'id' => $this->_customdata['partnerid']],
            )
        ) {
            $errors['baseurl'] = get_string('duplicateurl', 'auth_integracao');
        }

        return $errors;
    }

    /**
     * Normalise an HTTPS installation URL without making any network request.
     *
     * @param string $url Submitted installation URL.
     * @return string|null Canonical URL or null when invalid.
     */
    public static function normalise_base_url(string $url): ?string {
        $url = trim($url);
        if (strlen($url) > 255 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($url);
        if (
            strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }

        $port = isset($parts['port']) && $parts['port'] !== 443 ? ':' . $parts['port'] : '';
        return 'https://' . strtolower($parts['host']) . $port . rtrim($parts['path'] ?? '', '/');
    }
}
