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
 * Return field definitions permitted for the authenticated technical account.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\external;

use auth_integracao\local\connection;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Return authorised profile field metadata without inspecting personal profiles.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class catalogue extends external_api {
    /**
     * Describe the catalogue request.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'includenative' => new external_value(PARAM_BOOL, 'Include eligible native profile fields', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * Return authorised metadata without inspecting profiles.
     *
     * @param bool $includenative Whether to include native fields in the catalogue.
     * @return array
     */
    public static function execute(bool $includenative = false): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), ['includenative' => $includenative]);
        self::validate_context(\context_system::instance());
        return ['fields' => connection::catalogue((int) $USER->id, $params['includenative'])];
    }

    /**
     * Describe the catalogue response.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'fields' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Field ID at source'),
                'label' => new external_value(PARAM_RAW, 'Field label'),
                'shortname' => new external_value(PARAM_RAW, 'Custom field short name or namespaced native alias'),
                'type' => new external_value(PARAM_ALPHANUMEXT, 'Field type'),
                'options' => new external_multiple_structure(new external_value(PARAM_RAW, 'Configured menu option')),
                'required' => new external_value(PARAM_BOOL, 'Whether the profile requires this field', VALUE_OPTIONAL),
                'unique' => new external_value(PARAM_BOOL, 'Whether the profile enforces uniqueness', VALUE_OPTIONAL),
                'maxlen' => new external_value(PARAM_INT, 'Maximum permitted characters', VALUE_OPTIONAL),
            ])),
        ]);
    }
}
