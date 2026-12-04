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
 * Authentication plugin entry point.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/authlib.php');

/**
 * Authentication plugin entry point for partner sign-in.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auth_plugin_integracao extends auth_plugin_base {
    /**
     * Initialise the Moodle authentication plugin.
     */
    public function __construct() {
        $this->authtype = 'integracao';
        $this->config = get_config('auth_integracao');
    }

    /**
     * Require the partner sign-in form to select and verify the origin.
     *
     * @param string $username Moodle username
     * @param string $password Password presented to Moodle
     * @return bool
     */
    public function user_login($username, $password): bool {
        return false;
    }

    /**
     * Display partner sign-in on the standard Moodle login page.
     *
     * @param string $wantsurl Requested destination managed by Moodle.
     * @return array Sign-in button definition, if available.
     */
    public function loginpage_idp_list($wantsurl): array {
        if (!\auth_integracao\local\partner_login::available_partners()) {
            return [];
        }

        return [[
            'url' => new moodle_url('/auth/integracao/login.php'),
            'name' => get_string('pluginname', 'auth_integracao'),
            'iconurl' => null,
        ]];
    }

    /**
     * Report that the password is verified by an external service.
     *
     * @return bool
     */
    public function is_internal(): bool {
        return false;
    }

    /**
     * Return whether a password can be changed on this site.
     *
     * @return bool False because the partner manages the password.
     */
    public function can_change_password(): bool {
        return false;
    }

    /**
     * Return whether a password can be reset on this site.
     *
     * @return bool False because the partner manages the password.
     */
    public function can_reset_password(): bool {
        return false;
    }
}
