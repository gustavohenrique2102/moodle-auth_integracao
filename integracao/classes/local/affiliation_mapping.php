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
 * Validate institutional affiliation equivalences configured for a partner.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Validate institutional affiliation equivalences configured for a partner.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class affiliation_mapping {
    /**
     * Find a locked menu field for institutional values (or editable menu when local selection is used).
     *
     * @param string $shortname Configured local profile field.
     * @return \stdClass|null Valid field or null.
     */
    public static function target_field(string $shortname): ?\stdClass {
        global $DB;

        $field = $DB->get_record('user_info_field', [
            'shortname' => $shortname,
            'datatype' => 'menu',
            'forceunique' => 0,
        ]);
        return $field && $field->shortname === $shortname ? $field : null;
    }

    /**
     * Parse one exact source-to-target equivalence per line.
     *
     * @param string $rules Configured text.
     * @return array|null Equivalences, or null for empty, malformed or duplicate rules.
     */
    public static function parse(string $rules): ?array {
        $map = [];
        foreach (preg_split('/\r\n|\r|\n/', $rules) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode('=>', $line, 2);
            $source = trim($parts[0]);
            $target = trim($parts[1] ?? '');
            if ($source === '' || $target === '' || isset($map[$source])) {
                return null;
            }
            $map[$source] = $target;
        }
        return $map ?: null;
    }

    /**
     * Verify a value against the menu options stored by Moodle.
     *
     * @param \stdClass $field Target menu field.
     * @param string $value Proposed local value.
     * @return bool Whether the option exists.
     */
    public static function has_option(\stdClass $field, string $value): bool {
        $options = preg_split('/\r\n|\r|\n/', (string) $field->param1);
        return in_array($value, $options, true);
    }

    /**
     * List all menu options configured on the target field.
     *
     * @param \stdClass $field Target menu field.
     * @return string[]
     */
    public static function options(\stdClass $field): array {
        $options = preg_split('/\r\n|\r|\n/', (string) $field->param1);
        return array_values(array_unique(array_filter($options, fn($opt) => $opt !== '')));
    }
}
