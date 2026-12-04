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
 * Native Moodle external functions and restricted institutional services.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'auth_integracao_redeem' => [
        'classname' => 'auth_integracao\external\redeem',
        'description' => 'Redeem an institutional invitation using a PKCE verifier.',
        'type' => 'write',
    ],
    'auth_integracao_catalogue' => [
        'classname' => 'auth_integracao\external\catalogue',
        'description' => 'Read the authorised field definitions for the technical account.',
        'type' => 'read',
    ],
    'auth_integracao_authenticate' => [
        'classname' => 'auth_integracao\external\authenticate',
        'description' => 'Create and exchange short-lived user authorisations for an institutional partner.',
        'type' => 'write',
    ],
    'auth_integracao_rotate_token' => [
        'classname' => 'auth_integracao\external\rotate_token',
        'description' => 'Issue a replacement credential for the institutional profile service.',
        'type' => 'write',
    ],
    'auth_integracao_status' => [
        'classname' => 'auth_integracao\external\status',
        'description' => 'Check eligibility or revocation for a previously approved institutional identity.',
        'type' => 'read',
    ],
];

$services = [
    'Institutional pairing' => [
        'shortname' => 'auth_integracao_pairing',
        'functions' => ['auth_integracao_redeem'],
        'restrictedusers' => 1,
        'enabled' => 1,
    ],
    'Institutional field catalogue' => [
        'shortname' => 'auth_integracao_catalogue',
        'functions' => ['auth_integracao_catalogue'],
        'restrictedusers' => 1,
        'enabled' => 1,
    ],
    'Institutional profile authorisation' => [
        'shortname' => 'auth_integracao_profile',
        'functions' => [
            'auth_integracao_catalogue',
            'auth_integracao_authenticate',
            'auth_integracao_status',
            'auth_integracao_rotate_token',
        ],
        'restrictedusers' => 1,
        'enabled' => 1,
    ],
    'Institutional revocation status' => [
        'shortname' => 'auth_integracao_retired',
        'functions' => ['auth_integracao_status'],
        'restrictedusers' => 1,
        'enabled' => 1,
    ],
];
