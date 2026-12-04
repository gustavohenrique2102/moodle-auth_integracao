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
 * Exchange a native origin login for an institutional profile, without transmitting passwords.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\external;

use auth_integracao\local\authorization;
use auth_integracao\local\field_catalogue;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Start a native origin login request or redeem its authorised profile.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class authenticate extends external_api {
    /**
     * Describe native-login grant actions and their parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHA, 'Start or finish authorization, or check an approved identity status'),
            'challenge' => new external_value(PARAM_ALPHANUM, 'S256 destination verifier challenge', VALUE_DEFAULT, ''),
            'state' => new external_value(PARAM_ALPHANUM, 'Destination session binding', VALUE_DEFAULT, ''),
            'fields' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Requested custom field short name or namespaced native alias'),
                'Requested source profile fields',
                VALUE_DEFAULT,
                [],
            ),
            'code' => new external_value(PARAM_ALPHANUM, 'Opaque origin authorization code', VALUE_DEFAULT, ''),
            'verifier' => new external_value(PARAM_ALPHANUM, 'Destination verifier secret', VALUE_DEFAULT, ''),
            'includestatusproof' => new external_value(PARAM_BOOL, 'Return a proof for future status checks', VALUE_DEFAULT, false),
            'statusproof' => new external_value(PARAM_RAW, 'Opaque proof for a previously authorised identity', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Exchange profiles and check authorised identities as a restricted native REST service user.
     *
     * @param string $action Action name.
     * @param string $challenge SHA-256 hex challenge.
     * @param string $state Destination session binding.
     * @param array $fields Requested source profile field short names.
     * @param string $code Single-use origin code.
     * @param string $verifier Destination verifier.
     * @param bool $includestatusproof Return a proof for status checks on completion.
     * @param string $statusproof Opaque proof for the identity status action.
     * @return array Pending browser request, authorised profile or identity-free status.
     */
    public static function execute(
        string $action,
        string $challenge = '',
        string $state = '',
        array $fields = [],
        string $code = '',
        string $verifier = '',
        bool $includestatusproof = false,
        string $statusproof = '',
    ): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'action' => $action,
            'challenge' => $challenge,
            'state' => $state,
            'fields' => $fields,
            'code' => $code,
            'verifier' => $verifier,
            'includestatusproof' => $includestatusproof,
            'statusproof' => $statusproof,
        ]);

        self::validate_context(\context_system::instance());
        foreach ($params['fields'] as $alias) {
            if (!field_catalogue::is_profile_alias($alias)) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
        }
        $serviceuserid = (int) $USER->id;
        return match ($params['action']) {
            'start' => [
                'status' => 'pending',
                'request' => authorization::start($serviceuserid, $params['challenge'], $params['state'], $params['fields']),
            ],
            'finish' => authorization::finish(
                $serviceuserid,
                $params['code'],
                $params['verifier'],
                $params['includestatusproof'],
            ),
            'status' => authorization::status($serviceuserid, $params['statusproof']),
            default => throw new \moodle_exception('connectiondenied', 'auth_integracao'),
        };
    }

    /**
     * Describe the authorization result, including user data only after successful approval.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHAEXT, 'Authorization status'),
            'request' => new external_value(PARAM_ALPHANUM, 'Opaque pending request', VALUE_OPTIONAL),
            'statusproof' => new external_value(PARAM_RAW, 'Opaque proof for future identity status checks', VALUE_OPTIONAL),
            'subject' => new external_value(PARAM_INT, 'Stable Moodle origin account ID', VALUE_OPTIONAL),
            'username' => new external_value(PARAM_RAW, 'Canonical origin username', VALUE_OPTIONAL),
            'firstname' => new external_value(PARAM_RAW, 'First name when active and eligible', VALUE_OPTIONAL),
            'lastname' => new external_value(PARAM_RAW, 'Last name when active and eligible', VALUE_OPTIONAL),
            'email' => new external_value(PARAM_RAW, 'Email when active and eligible', VALUE_OPTIONAL),
            'customfields' => new external_multiple_structure(
                new external_single_structure([
                    'shortname' => new external_value(PARAM_RAW, 'Authorised custom field short name or namespaced native alias'),
                    'value' => new external_value(PARAM_RAW, 'Field value'),
                    'locked' => new external_value(PARAM_BOOL, 'Field locked against user edits at the origin'),
                ]),
                'Requested and authorised custom profile fields',
                VALUE_OPTIONAL,
            ),
        ]);
    }
}
