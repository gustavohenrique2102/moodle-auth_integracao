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
 * Registry of identifier validators.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local\identifier;

/**
 * Resolve validators by the code stored on each integration.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /** @var string[] Validator classes keyed by type code. */
    private const VALIDATORS = [
        'none' => none::class,
        'br_cpf' => br_cpf::class,
    ];

    /**
     * Get the validator for a type code.
     *
     * @param string $type Stored type code.
     * @return validator
     * @throws \coding_exception For an unknown type.
     */
    public static function get(string $type): validator {
        if (!isset(self::VALIDATORS[$type])) {
            throw new \coding_exception('Unknown identifier type: ' . $type);
        }
        $class = self::VALIDATORS[$type];
        return new $class();
    }

    /**
     * Whether a type code is known.
     *
     * @param string $type Stored type code.
     * @return bool
     */
    public static function exists(string $type): bool {
        return isset(self::VALIDATORS[$type]);
    }

    /**
     * Translated names keyed by type code, for selection menus.
     *
     * @return string[]
     */
    public static function options(): array {
        $options = [];
        foreach (array_keys(self::VALIDATORS) as $type) {
            $options[$type] = get_string('identifiertype_' . $type, 'auth_integracao');
        }
        return $options;
    }
}
