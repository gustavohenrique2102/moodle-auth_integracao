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
 * Resolve the destination profile field that records the institutional origin.
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Protect the locally configured origin label from user edits and affiliation mappings.
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class partner_origin {
    /**
     * List the valid field and option pairs for the administrator.
     *
     * @param string|null $affiliation Destination affiliation field short name.
     * @return array Choices keyed by the stable form value.
     */
    public static function choices(?string $affiliation): array {
        global $DB;

        $fields = $DB->get_records('user_info_field', ['datatype' => 'menu', 'locked' => 1, 'forceunique' => 0], 'name, id');
        $choices = [];
        foreach ($fields as $field) {
            if ($field->shortname === $affiliation) {
                continue;
            }
            foreach (affiliation_mapping::options($field) as $value) {
                $choices[self::key((int) $field->id, $value)] = [$field, $value];
            }
        }
        return $choices;
    }

    /**
     * Identify an exact option even when an administrator reorders the menu.
     *
     * @param int $fieldid Profile field ID.
     * @param string $value Menu option.
     * @return string
     */
    public static function key(int $fieldid, string $value): string {
        return $fieldid . ':' . hash('sha256', $value);
    }

    /**
     * Resolve a configured value when it is still valid and protected.
     *
     * @param \stdClass $partner Local partner settings.
     * @return \stdClass|null Destination menu field.
     */
    public static function target(\stdClass $partner): ?\stdClass {
        global $DB;

        if (empty($partner->originfieldid) || !isset($partner->originvalue)) {
            return null;
        }
        $field = $DB->get_record('user_info_field', [
            'id' => $partner->originfieldid, 'datatype' => 'menu', 'locked' => 1, 'forceunique' => 0,
        ]);
        if (
            !$field || $field->shortname === ($partner->targetaffiliation ?? null)
            || !affiliation_mapping::has_option($field, $partner->originvalue)
        ) {
            return null;
        }
        return $field;
    }
}
