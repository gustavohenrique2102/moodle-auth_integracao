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
 * Administration of the links between local accounts and origin accounts.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class linked_accounts {
    /** @var int Accounts listed per page. */
    public const PER_PAGE = 30;

    /**
     * One page of the accounts linked to an integration.
     *
     * @param int $partnerid Local integration.
     * @param string $search Part of the name, email or username.
     * @param int $page Page number, from zero.
     * @return array{0: \stdClass[], 1: int} Records and total.
     */
    public static function search(int $partnerid, string $search, int $page): array {
        global $DB;

        $where = 'i.partnerid = :partnerid AND u.deleted = 0';
        $params = ['partnerid' => $partnerid];
        $search = trim($search);
        if ($search !== '') {
            $like = [];
            $expressions = [$DB->sql_fullname('u.firstname', 'u.lastname'), 'u.email', 'u.username'];
            foreach ($expressions as $index => $expression) {
                $like[] = $DB->sql_like($expression, ':search' . $index, false, false);
                $params['search' . $index] = '%' . $DB->sql_like_escape($search) . '%';
            }
            $where .= ' AND (' . implode(' OR ', $like) . ')';
        }
        $from = "FROM {auth_integracao_identity} i JOIN {user} u ON u.id = i.userid WHERE $where";
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        return [
            $DB->get_records_sql(
                "SELECT i.id, i.userid, i.originsuspended, i.statusconfirmed, i.recheck, u.email, u.suspended, $names
                   $from ORDER BY u.lastname, u.firstname, i.id",
                $params,
                $page * self::PER_PAGE,
                self::PER_PAGE,
            ),
            $DB->count_records_sql("SELECT COUNT(1) $from", $params),
        ];
    }

    /**
     * Number of accounts linked to an integration.
     *
     * @param int $partnerid Local integration.
     * @return int
     */
    public static function count(int $partnerid): int {
        return self::search($partnerid, '', 0)[1];
    }

    /**
     * Remove a link and end the access obtained through it, keeping the account, its courses and its grades.
     *
     * An account left without any link returns to manual sign-in, or nobody could use it again.
     *
     * @param int $partnerid Local integration.
     * @param int $identityid Link to remove.
     * @return bool Whether the account returned to manual sign-in.
     */
    public static function unlink(int $partnerid, int $identityid): bool {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');

        return connection::locked(static function () use ($DB, $partnerid, $identityid): bool {
            $identity = self::require_identity($partnerid, $identityid);
            integration_sessions::revoke_identity($identityid);
            $DB->delete_records('auth_integracao_session', ['identityid' => $identityid]);
            $DB->delete_records('auth_integracao_identity', ['id' => $identityid]);
            $DB->delete_records('auth_integracao_last_origin', ['userid' => $identity->userid, 'partnerid' => $partnerid]);
            $user = $DB->get_record('user', ['id' => $identity->userid, 'deleted' => 0], 'id, auth');
            $manual = $user && $user->auth === 'integracao'
                && !$DB->record_exists('auth_integracao_identity', ['userid' => $user->id]);
            if ($manual) {
                $update = (object) ['id' => $user->id, 'auth' => 'manual'];
                if (method_exists(\core\user::class, 'update_user')) {
                    \core\user::update_user($update, false);
                } else {
                    user_update_user($update, false);
                }
            }
            \auth_integracao\event\account_unlinked::raise($partnerid, [], (int) $identity->userid);
            return $manual;
        });
    }

    /**
     * Replace the origin account linked to a local account with the one whose sign-in was refused.
     *
     * @param int $partnerid Local integration.
     * @param int $reviewid Refused sign-in that the administrator checked.
     */
    public static function relink(int $partnerid, int $reviewid): void {
        global $DB;

        connection::locked(static function () use ($DB, $partnerid, $reviewid): void {
            $review = $DB->get_record('auth_integracao_review', ['id' => $reviewid, 'partnerid' => $partnerid]);
            if (!$review || !in_array($review->reason, review::RELINKABLE, true)) {
                throw new \moodle_exception('reviewgone', 'auth_integracao');
            }
            $identity = $DB->get_record('auth_integracao_identity', [
                'partnerid' => $partnerid, 'userid' => $review->userid,
            ]);
            $owner = $DB->get_record('auth_integracao_identity', ['originkey' => $review->originkey]);
            if (!$identity || ($owner && (int) $owner->id !== (int) $identity->id)) {
                throw new \moodle_exception('reviewgone', 'auth_integracao');
            }
            integration_sessions::revoke_identity((int) $identity->id);
            $DB->update_record('auth_integracao_identity', (object) [
                'id' => $identity->id,
                'originkey' => $review->originkey,
                'statusproof' => null,
                'originsuspended' => 0,
                'recheck' => 0,
            ]);
            review::settle($partnerid, $review->originkey);
            \auth_integracao\event\account_relinked::raise($partnerid, [], (int) $review->userid);
        });
    }

    /**
     * Read a link that belongs to the given integration.
     *
     * @param int $partnerid Local integration.
     * @param int $identityid Link.
     * @return \stdClass
     */
    private static function require_identity(int $partnerid, int $identityid): \stdClass {
        global $DB;

        $identity = $DB->get_record('auth_integracao_identity', ['id' => $identityid, 'partnerid' => $partnerid]);
        if (!$identity) {
            throw new \moodle_exception('reviewgone', 'auth_integracao');
        }
        return $identity;
    }
}
