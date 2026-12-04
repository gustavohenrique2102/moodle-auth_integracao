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
 * Exchange a one-time invitation for a restricted institutional credential using PKCE.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\external;

use auth_integracao\local\pairing;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Redeem an institutional invitation on the same HTTPS connection without reverse callbacks.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class redeem extends external_api {
    /**
     * Describe the redemption request parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'destination' => new external_value(PARAM_URL, 'Configured destination URL'),
            'proof' => new external_value(PARAM_ALPHANUM, 'One-time invitation proof'),
            'verifier' => new external_value(PARAM_ALPHANUM, 'PKCE secret verifier held by the destination'),
        ]);
    }

    /**
     * Redeem as the restricted technical identity authenticated by Moodle REST.
     *
     * @param string $destination Configured destination URL.
     * @param string $proof One-time invitation proof.
     * @param string $verifier PKCE secret verifier held by the destination.
     * @return array
     */
    public static function execute(string $destination, string $proof, string $verifier): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'destination' => $destination,
            'proof' => $proof,
            'verifier' => $verifier,
        ]);
        self::validate_context(\context_system::instance());
        $token = pairing::redeem((int) $USER->id, $params['destination'], $params['proof'], $params['verifier']);
        return ['token' => $token, 'profile' => true];
    }

    /**
     * Describe the new credential returned to the destination.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'token' => new external_value(PARAM_ALPHANUM, 'Partner service token'),
            'profile' => new external_value(PARAM_BOOL, 'Whether the token authorises institutional profile requests'),
        ]);
    }
}
