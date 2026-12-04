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
 * Clean up technical accounts, tokens and roles on plugin uninstall.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Remove technical REST identities and role created by auth_integracao.
 *
 * @return bool True on completion.
 */
function xmldb_auth_integracao_uninstall(): bool {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/user/lib.php');

    if ($DB->get_manager()->table_exists('auth_integracao_connection')) {
        $userids = $DB->get_fieldset_select(
            'auth_integracao_connection',
            'serviceuserid',
            'serviceuserid IS NOT NULL',
        );
        foreach ($userids as $userid) {
            $DB->delete_records('external_tokens', ['userid' => $userid]);
            $DB->delete_records('external_services_users', ['userid' => $userid]);
            $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0]);
            if ($user && str_starts_with((string) $user->username, 'integracao_service_')) {
                delete_user($user);
            }
        }
    }

    $serviceusers = $DB->get_records_select(
        'user',
        "deleted = 0 AND auth = :auth AND " . $DB->sql_like('username', ':prefix', false, false),
        ['auth' => 'integracao', 'prefix' => $DB->sql_like_escape('integracao_service_') . '%'],
    );
    foreach ($serviceusers as $serviceuser) {
        if (!is_siteadmin($serviceuser) && str_starts_with((string) $serviceuser->username, 'integracao_service_')) {
            $DB->delete_records('external_tokens', ['userid' => $serviceuser->id]);
            $DB->delete_records('external_services_users', ['userid' => $serviceuser->id]);
            delete_user($serviceuser);
        }
    }

    $role = $DB->get_record('role', ['shortname' => 'auth_integracao_service']);
    if ($role) {
        delete_role($role->id);
    }

    return true;
}
