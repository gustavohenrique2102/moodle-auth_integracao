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

namespace auth_integracao\local;

/**
 * Access through the Moodle app or other personal tokens, obtained after a partner sign-in.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class app_access {
    /** @var string[] Personal keys that open a session or a file without a password. */
    private const KEY_SCRIPTS = ['tool_mobile', 'tool_mobile/qrlogin', 'core_files'];

    /**
     * SQL condition for identities that answer for the personal tokens of their account.
     *
     * Only accounts that sign in exclusively through partners count. When an account is linked to several partners,
     * its tokens belong to the one used last. Tokens created by an administrator are never included.
     *
     * @param string $extra Further conditions on the token (t) or identity (i).
     * @return string
     */
    public static function condition(string $extra = ''): string {
        return "EXISTS (
            SELECT 1
              FROM {external_tokens} t
              JOIN {user} u ON u.id = t.userid
             WHERE t.userid = i.userid AND t.creatorid = i.userid AND u.auth = 'integracao'
                   AND NOT EXISTS (
                       SELECT 1
                         FROM {auth_integracao_last_origin} lo
                        WHERE lo.userid = i.userid AND lo.partnerid <> i.partnerid
                   )
                   $extra
        )";
    }

    /**
     * Whether the account of an identity still holds personal tokens obtained through it.
     *
     * @param int $identityid Local identity.
     * @return bool
     */
    public static function exists(int $identityid): bool {
        global $DB;

        return $DB->record_exists_sql(
            'SELECT 1 FROM {auth_integracao_identity} i WHERE i.id = :id AND ' . self::condition(),
            ['id' => $identityid],
        );
    }

    /**
     * Remove the personal tokens and keys obtained through the given identities.
     *
     * A token can open browser sessions that the plugin does not track, so those sessions end too.
     *
     * @param string $column Fixed identity column: i.id or i.partnerid.
     * @param int $id Identity or integration.
     * @param int $before Tokens created later belong to a new sign-in and are kept.
     * @return int Number of accounts affected.
     */
    public static function revoke(string $column, int $id, int $before): int {
        global $DB;

        $userids = $DB->get_fieldset_sql(
            "SELECT i.userid FROM {auth_integracao_identity} i
              WHERE $column = :id AND " . self::condition('AND t.timecreated <= :before'),
            ['id' => $id, 'before' => $before],
        );
        foreach ($userids as $userid) {
            $DB->delete_records_select(
                'external_tokens',
                'userid = :userid AND creatorid = :creatorid AND timecreated <= :before',
                ['userid' => $userid, 'creatorid' => $userid, 'before' => $before],
            );
            foreach (self::KEY_SCRIPTS as $script) {
                delete_user_key($script, $userid);
            }
            self::end_untracked_sessions((int) $userid, $before);
        }
        return count($userids);
    }

    /**
     * End browser sessions of an account that no partner sign-in accounts for.
     *
     * @param int $userid Local account.
     * @param int $before Sessions created later are kept.
     */
    private static function end_untracked_sessions(int $userid, int $before): void {
        global $DB;

        $tracked = $DB->get_records_sql_menu(
            'SELECT s.sessionhash, s.id
               FROM {auth_integracao_session} s
               JOIN {auth_integracao_identity} i ON i.id = s.identityid
              WHERE i.userid = :userid',
            ['userid' => $userid],
        );
        foreach (\core\session\manager::get_sessions_by_userid($userid) as $session) {
            if (!isset($tracked[hash('sha256', $session->sid)]) && (int) ($session->timecreated ?? 0) <= $before) {
                \core\session\manager::destroy($session->sid);
            }
        }
    }
}
