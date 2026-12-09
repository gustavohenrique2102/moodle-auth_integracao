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
 * Status-only service for a previously approved institutional identity.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\external;

use auth_integracao\local\authorization;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Check identity eligibility or revocation through the native REST service.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status extends external_api {
    /**
     * Describe the opaque proof required by the status check.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'statusproof' => new external_value(PARAM_RAW, 'Opaque proof for a previously approved identity', VALUE_DEFAULT, ''),
            'proofs' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Opaque proof for one identity'),
                'Up to 50 proofs in request order',
                VALUE_DEFAULT,
                [],
            ),
        ]);
    }

    /**
     * Check status using the same permanent credential validated by Moodle REST.
     *
     * @param string $statusproof Opaque proof for a previously approved identity.
     * @param string[] $proofs Proofs for a batch request.
     * @return array Identity-free status.
     */
    public static function execute(string $statusproof = '', array $proofs = []): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'statusproof' => $statusproof,
            'proofs' => $proofs,
        ]);
        if (!defined('WS_SERVER') || !WS_SERVER) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        self::validate_context(\context_system::instance());

        // Status proofs are credentials: accept the token only in the POST body so it never reaches access logs.
        $token = $_POST['wstoken'] ?? null;
        if (!is_string($token)) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        if ($params['proofs']) {
            if ($params['statusproof'] !== '') {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            return ['statuses' => authorization::batch_status_by_token((int) $USER->id, $token, $params['proofs'])];
        }
        return authorization::status_by_token((int) $USER->id, $token, $params['statusproof']);
    }

    /**
     * Describe the single and batch responses, which expose no profile data.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHAEXT, 'Current eligibility or revocation status', VALUE_OPTIONAL),
            'statuses' => new external_multiple_structure(
                new external_value(PARAM_ALPHAEXT, 'Eligibility or revocation status'),
                'Statuses in request order',
                VALUE_OPTIONAL,
            ),
        ]);
    }
}
