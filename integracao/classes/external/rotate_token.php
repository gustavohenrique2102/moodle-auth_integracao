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
 * Issue a replacement profile credential.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\external;

use auth_integracao\local\connection;
use auth_integracao\local\credentials;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Let a paired destination replace its profile credential before it expires.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rotate_token extends external_api {
    /**
     * This function takes no parameters: the caller is identified by its current token.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Issue a new token for the authenticated technical profile account.
     *
     * @return array New token and its expiry.
     */
    public static function execute(): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), []);
        self::validate_context(\context_system::instance());
        // Only the newest token may rotate (see may_rotate_profile_token), sent in the POST body to keep it out of logs.
        $presented = $_POST['wstoken'] ?? null;
        if (!is_string($presented)) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        $serviceuserid = (int) $USER->id;
        return connection::with_authorized_service(
            $serviceuserid,
            static function () use ($serviceuserid, $presented): array {
                if (!credentials::may_rotate_profile_token($serviceuserid, $presented)) {
                    throw new \moodle_exception('connectiondenied', 'auth_integracao');
                }
                return credentials::rotate_profile_token($serviceuserid);
            },
        );
    }

    /**
     * Describe the replacement credential.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'token' => new external_value(PARAM_ALPHANUM, 'Replacement profile token'),
            'validuntil' => new external_value(PARAM_INT, 'Expiry timestamp, zero when permanent'),
        ]);
    }
}
