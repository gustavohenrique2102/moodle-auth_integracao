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

namespace auth_integracao\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Sign-in rate limits and credential lifetime, shown as a tab of the partner platforms page.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class limits extends \moodleform {
    /** @var array<string, int> Setting name => default value. */
    public const DEFAULTS = \auth_integracao\local\settings::DEFAULTS;

    /** @var int Highest accepted number of sign-in starts in one window. */
    public const MAX_STARTS = 10000;

    /** @var int Lowest accepted number of pending authorisations; fewer would refuse ordinary use. */
    public const MIN_PENDING = 10;

    /** @var int Longest accepted time without confirmation from the origin, in hours. */
    public const MAX_UNCONFIRMED = 8760;

    /** @var int Highest accepted credential lifetime, in days. */
    public const MAX_LIFETIME = 3650;

    /**
     * Current values of the settings, with defaults applied.
     *
     * @return array<string, int>
     */
    public static function current(): array {
        $values = [];
        foreach (array_keys(self::DEFAULTS) as $name) {
            $values[$name] = \auth_integracao\local\settings::get($name);
        }
        return $values;
    }

    /**
     * Saves validated values.
     *
     * @param \stdClass $data Submitted data.
     */
    public static function save(\stdClass $data): void {
        foreach (array_keys(self::DEFAULTS) as $name) {
            set_config($name, (int) $data->{$name}, 'auth_integracao');
        }
    }

    /**
     * Defines the form.
     */
    protected function definition(): void {
        $form = $this->_form;
        foreach (array_keys(self::DEFAULTS) as $name) {
            $form->addElement('text', $name, get_string('setting' . $name, 'auth_integracao'), ['size' => 6]);
            $form->setType($name, PARAM_INT);
            $form->addRule($name, null, 'required', null, 'client');
            $form->addRule($name, null, 'numeric', null, 'client');
            $form->addElement('static', $name . 'desc', '', get_string('setting' . $name . '_desc', 'auth_integracao'));
        }
        $this->set_data(self::current());
        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Accepts only the documented values, so no setting changes meaning silently on the server.
     *
     * @param array $data Submitted values.
     * @param array $files Submitted files.
     * @return array<string, string> Errors keyed by element name.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        foreach (['startlimitip', 'startlimitpartner'] as $name) {
            $value = (string) ($data[$name] ?? '');
            if (!preg_match('/^\d+$/', $value) || (int) $value > self::MAX_STARTS) {
                $errors[$name] = get_string('limitsrange', 'auth_integracao', self::MAX_STARTS);
            }
        }
        $pending = (string) ($data['maxpending'] ?? '');
        if (!preg_match('/^\d+$/', $pending) || (int) $pending < self::MIN_PENDING || (int) $pending > self::MAX_STARTS) {
            $errors['maxpending'] = get_string('maxpendingrange', 'auth_integracao', (object) [
                'min' => self::MIN_PENDING, 'max' => self::MAX_STARTS,
            ]);
        }
        $unconfirmed = (string) ($data['maxunconfirmed'] ?? '');
        if (!preg_match('/^\d+$/', $unconfirmed) || (int) $unconfirmed > self::MAX_UNCONFIRMED) {
            $errors['maxunconfirmed'] = get_string('maxunconfirmedrange', 'auth_integracao', self::MAX_UNCONFIRMED);
        }
        $lifetime = (string) ($data['tokenlifetime'] ?? '');
        $days = (int) $lifetime;
        if (!preg_match('/^-?\d+$/', $lifetime) || ($days !== -1 && ($days < 60 || $days > self::MAX_LIFETIME))) {
            $errors['tokenlifetime'] = get_string('tokenlifetimerange', 'auth_integracao', self::MAX_LIFETIME);
        }
        return $errors;
    }
}
