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
 * Resolve which local account a verified origin account belongs to.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Resolve which local account a verified origin account belongs to.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class account_resolver {
    /**
     * Locate the local account and identity link for a verified origin account.
     *
     * Throws when the account needs review or local confirmation and fills $pending for the latter.
     *
     * @param \stdClass $account Account data from the origin.
     * @param string $originkey Stable hash of the origin subject.
     * @param string $legacykey Previous username-based identity, for migration only.
     * @param string|null $cpf Canonical identifier received from the origin, if any.
     * @param bool $lockedcpf Whether the origin locks the identifier field.
     * @param \stdClass $partner Local integration settings.
     * @param array|null $diagnostic Optional redacted report.
     * @param array|null $pending Receives the local confirmation request.
     * @param int|null $confirmeduserid Local account whose control was proven.
     * @param array $remoteprofile Profile values returned by the origin.
     * @param int|null $proofuserid Account being confirmed by an existing identity.
     * @return \stdClass With link, user, legacyaccount, conversion, cpf, cpffield, deletedlink and profileconfig.
     */
    public static function resolve(
        \stdClass $account,
        string $originkey,
        string $legacykey,
        ?string $cpf,
        bool $lockedcpf,
        \stdClass $partner,
        ?array &$diagnostic,
        ?array &$pending,
        ?int $confirmeduserid,
        array $remoteprofile,
        ?int $proofuserid,
    ): \stdClass {
        global $CFG, $DB;

        require_once($CFG->libdir . '/authlib.php');

        $cpffield = partner_login::target_cpf_field(
            $partner->targetcpf ?? '',
            $partner->targetcpfformat,
            partner_login::identifier_type($partner),
        );
        if (!empty($partner->targetcpf) && !$cpffield) {
            throw new \moodle_exception('invalidtargetcpf', 'auth_integracao');
        }

        $link = $DB->get_record('auth_integracao_identity', ['originkey' => $originkey]);
        $legacyaccount = false;
        if ($link) {
            $user = $DB->get_record('user', ['id' => $link->userid, 'deleted' => 0]);
        } else {
            $link = $DB->get_record('auth_integracao_identity', ['originkey' => $legacykey]);
            $user = $link
                ? $DB->get_record('user', ['id' => $link->userid, 'deleted' => 0])
                : $DB->get_record('user', [
                    'username' => 'partner_' . $legacykey, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0,
                ]);
            if (!$link && $user && $DB->record_exists('auth_integracao_identity', ['userid' => $user->id])) {
                throw new review_exception('otheroriginaccount', (int) $user->id);
            }
            $legacyaccount = (bool) $user;
        }
        $deletedlink = $user ? null : $link;
        if ($deletedlink) {
            $link = null;
        }

        if ($proofuserid !== null && (!$user || (int) $user->id !== $proofuserid || !$link || $legacyaccount)) {
            throw new review_exception('otheroriginaccount', $proofuserid, $user ? (int) $user->id : null);
        }

        $conversion = false;
        $profileconfig = connection::decode($partner->integrationmapping ?? null);
        if (empty($profileconfig['profilemode'])) {
            unset($profileconfig['profile']);
        }
        $candidates = array_unique(array_merge(
            partner_login::find_local_candidates($account->email, $cpffield, $cpf),
            profile_mapping::mapped_candidates($profileconfig, $remoteprofile),
        ));
        if ($user) {
            $others = array_diff($candidates, [(int) $user->id]);
            if ($others || ($confirmeduserid !== null && (int) $user->id !== $confirmeduserid)) {
                throw new review_exception('accountconflict', (int) $user->id, $others ? (int) reset($others) : $confirmeduserid);
            }
            if ($link && !empty($link->recheck) && !in_array((int) $user->id, $candidates, true)) {
                // The origin moved to another address: its account numbers must still mean the same people.
                throw new review_exception('movedmismatch', (int) $user->id);
            }
        } else if ($candidates) {
            if (count($candidates) !== 1) {
                $candidates = array_values($candidates);
                throw new review_exception('severalaccounts', (int) $candidates[0], (int) $candidates[1]);
            }
            $user = $DB->get_record('user', ['id' => reset($candidates)], '*', MUST_EXIST);
            if ($user->deleted || $user->suspended || !$user->confirmed || login_is_lockedout($user)) {
                throw new review_exception('accountinactive', (int) $user->id);
            }
            if (
                !in_array($user->auth, ['manual', 'email', 'integracao'], true)
                || is_siteadmin($user) || isguestuser($user)
                || (int) $user->mnethostid !== (int) $CFG->mnet_localhost_id
                || str_starts_with($user->username, 'integracao_service_')
            ) {
                throw new review_exception('authmethod', (int) $user->id);
            }
            if ($DB->record_exists('auth_integracao_identity', ['userid' => $user->id, 'partnerid' => $partner->id])) {
                throw new review_exception('otheroriginaccount', (int) $user->id);
            }
            $conversion = $user->auth !== 'integracao';
            if ($confirmeduserid === null) {
                $pending = ['candidateid' => (int) $user->id, 'conversion' => $conversion];
                throw new \moodle_exception('localaccountconfirmationrequired', 'auth_integracao');
            }
            if ((int) $user->id !== $confirmeduserid) {
                throw new review_exception('accountconflict', (int) $user->id, $confirmeduserid);
            }
        } else if ($confirmeduserid !== null) {
            throw new review_exception('other', $confirmeduserid);
        }

        if ($user) {
            $storedcpf = $cpffield ? (string) $DB->get_field('user_info_data', 'data', [
                'userid' => $user->id,
                'fieldid' => $cpffield->id,
            ]) : '';
            $normalisedstoredcpf = partner_login::normalise_identifier($storedcpf, partner_login::identifier_type($partner));
            if ($legacyaccount && (!$lockedcpf || $cpf === null || $cpf !== $normalisedstoredcpf)) {
                throw new review_exception('identifierchanged', (int) $user->id);
            }
            if ($user->suspended) {
                if ($diagnostic !== null) {
                    $diagnostic['local_account'] = 'administratively_suspended';
                }
                throw new review_exception('accountinactive', (int) $user->id);
            }
            if ($cpf === null && $normalisedstoredcpf !== null) {
                // Origin does not collect CPF, reuse the verified CPF already stored on the local account.
                $cpf = $normalisedstoredcpf;
            }
            $reason = match (true) {
                ($user->auth !== 'integracao' && !$conversion) || is_siteadmin($user) => 'authmethod',
                $user->deleted || !$user->confirmed || login_is_lockedout($user) => 'accountinactive',
                $cpf !== null && $normalisedstoredcpf !== null && $normalisedstoredcpf !== $cpf => 'identifierchanged',
                default => null,
            };
            if ($reason !== null) {
                if ($diagnostic !== null) {
                    $diagnostic['local_account'] = 'account_requires_review';
                }
                throw new review_exception($reason, (int) $user->id);
            }
        }

        return (object) compact(
            'link',
            'user',
            'legacyaccount',
            'conversion',
            'cpf',
            'cpffield',
            'deletedlink',
            'profileconfig',
        );
    }

    /**
     * Refuse an account whose email or username already belongs to another local user.
     *
     * @param \stdClass $account Account data from the origin.
     * @param \stdClass|null $user Matched local user, if any.
     * @param array|null $diagnostic Optional redacted report.
     */
    public static function assert_no_collisions(\stdClass $account, ?\stdClass $user, ?array &$diagnostic): void {
        global $CFG, $DB;

        // Check email and username collisions before prompting for local fields or writing.
        $emailmatch = $DB->sql_equal('email', ':email', false);
        $emailparams = ['email' => $account->email, 'id' => $user->id ?? 0];
        $other = self::first_user("$emailmatch AND deleted = 0 AND id <> :id", $emailparams);
        if ($other) {
            if ($diagnostic !== null) {
                $diagnostic['local_account'] = 'email_already_exists';
            }
            throw self::conflict($user, $other);
        }
        $usernamefilter = 'mnethostid = :host AND username = :username AND id <> :userid';
        $usernameparams = [
            'host' => $CFG->mnet_localhost_id,
            'username' => $account->username,
            'userid' => $user->id ?? 0,
        ];
        $other = self::first_user($usernamefilter, $usernameparams);
        if ($other) {
            if ($diagnostic !== null) {
                $diagnostic['local_account'] = 'username_already_exists';
            }
            throw self::conflict($user, $other);
        }
    }

    /**
     * First account matching a condition.
     *
     * @param string $select SQL condition.
     * @param array $params Condition parameters.
     * @return int Account ID, or zero.
     */
    private static function first_user(string $select, array $params): int {
        global $DB;

        return (int) array_key_first($DB->get_records_select('user', $select, $params, 'id', 'id', 0, 1));
    }

    /**
     * Refusal caused by another account that already uses the email, username or identifier.
     *
     * @param \stdClass|null $user Matched local user, if any.
     * @param int $other Account already using the value.
     * @return review_exception
     */
    public static function conflict(?\stdClass $user, int $other): review_exception {
        return new review_exception('accountconflict', $user ? (int) $user->id : $other, $user ? $other : null);
    }
}
