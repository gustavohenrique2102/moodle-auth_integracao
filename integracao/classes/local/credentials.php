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
 * Manage technical service users, tokens and the credentials kept after revocation.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

use core_external\util;

/**
 * Manage technical service users, tokens and the credentials kept after revocation.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class credentials {
    /**
     * Let a formerly paired destination confirm explicit revocation with its existing proof.
     *
     * @param \stdClass $link Locked connection.
     */
    public static function retire_profile_credential(\stdClass $link): void {
        global $DB;
        if (empty($link->serviceuserid)) {
            return;
        }
        $retired = self::service(connection::RETIRED);
        $functions = $DB->get_fieldset_select(
            'external_services_functions',
            'functionname',
            'externalserviceid = ?',
            [$retired->id],
        );
        if (
            empty($retired->enabled) || empty($retired->restrictedusers) || $retired->component !== 'auth_integracao'
            || $functions !== ['auth_integracao_status']
        ) {
            return;
        }
        $profile = self::service(connection::PROFILE);
        $userid = (int) $link->serviceuserid;
        $now = time();
        $tokens = $DB->get_records_select(
            'external_tokens',
            'externalserviceid = :service AND userid = :user AND (validuntil = 0 OR validuntil > :now)',
            ['service' => $profile->id, 'user' => $userid, 'now' => $now],
            'id DESC',
            'id, validuntil',
            0,
            1,
        );
        if (!$tokens) {
            return;
        }
        $token = reset($tokens);
        $profilemembership = $DB->get_record('external_services_users', ['externalserviceid' => $profile->id, 'userid' => $userid]);
        if (!$profilemembership || (!empty($profilemembership->validuntil) && $profilemembership->validuntil <= $now)) {
            return;
        }
        $retiredmembership = $DB->get_record('external_services_users', [
            'externalserviceid' => $retired->id,
            'userid' => $userid,
        ]);
        if (!$retiredmembership) {
            $DB->insert_record('external_services_users', (object) [
                'externalserviceid' => $retired->id,
                'userid' => $userid,
                'iprestriction' => $profilemembership->iprestriction,
                'timecreated' => $now,
            ]);
        } else if ((string) $retiredmembership->iprestriction !== (string) $profilemembership->iprestriction) {
            return;
        }
        $expiry = min(array_filter([$now + 7 * DAYSECS, (int) $token->validuntil, (int) $profilemembership->validuntil]));
        $token->externalserviceid = $retired->id;
        $token->validuntil = $expiry;
        $DB->update_record('external_tokens', $token);
    }

    /**
     * Resolve exactly the restricted REST credential presented by the status caller.
     *
     * @param int $userid Authenticated service user.
     * @param string $token Native REST credential.
     * @param callable $operation Receives the integration, publication, exact token ID and retirement flag.
     * @return mixed
     */
    public static function with_status_service(int $userid, string $token, callable $operation): mixed {
        global $DB;
        if (!preg_match('/\A[0-9a-f]{32}\z/D', $token)) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return connection::locked(static function () use ($DB, $userid, $token, $operation): mixed {
            $link = self::for_service_user($userid);
            $credential = $DB->get_record('external_tokens', ['userid' => $userid, 'token' => $token]);
            if (!$credential || (!empty($credential->validuntil) && $credential->validuntil <= time())) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $retired = self::service(connection::RETIRED);
            $profile = self::service(connection::PROFILE);
            $service = (int) $credential->externalserviceid === (int) $retired->id ? $retired : $profile;
            if ((int) $credential->externalserviceid !== (int) $service->id || !$service->enabled || !$service->restrictedusers) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $membership = $DB->get_record('external_services_users', ['externalserviceid' => $service->id, 'userid' => $userid]);
            if (!$membership || (!empty($membership->validuntil) && $membership->validuntil <= time())) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $withdrawn = $service->id === $retired->id;
            $partner = $withdrawn
                ? $DB->get_record('auth_integracao_partner', ['id' => $link->partnerid], '*', MUST_EXIST)
                : connection::require_direction((int) $link->partnerid, 'allowquery');
            return $operation($partner, connection::decode($link->publication), (int) $credential->id, $withdrawn);
        });
    }

    /**
     * Remove the native tokens belonging to the connection and cancel any pending invitation.
     *
     * @param \stdClass $link Locked connection.
     * @param bool $purge Whether to remove status-only credentials as well.
     */
    public static function revoke_credentials(\stdClass $link, bool $purge = false): void {
        global $DB;

        if (!empty($link->serviceuserid)) {
            $services = [connection::PAIRING, connection::CATALOGUE, connection::PROFILE];
            if ($purge) {
                $services[] = connection::RETIRED;
            }
            foreach ($services as $name) {
                $serviceid = $DB->get_field('external_services', 'id', ['shortname' => $name]);
                if ($serviceid) {
                    $DB->delete_records('external_tokens', [
                        'userid' => $link->serviceuserid,
                        'externalserviceid' => $serviceid,
                    ]);
                }
            }
        }
        $link->invitationhash = null;
        $link->invitationchallenge = null;
        $link->invitationuntil = null;
    }

    /** @var int Seconds the previous profile token keeps working after a rotation. */
    public const ROTATION_GRACE = 3 * DAYSECS;

    /**
     * Issue a new profile token and let the previous ones expire after a grace period.
     *
     * The previous token stays valid for ROTATION_GRACE so a destination that failed to store the new one
     * can ask again. Re-pairing, not rotation, is what invalidates status proofs.
     *
     * @param int $serviceuserid Technical profile account.
     * @return array{token: string, validuntil: int} New token and its expiry (zero when permanent).
     */
    public static function rotate_profile_token(int $serviceuserid): array {
        global $DB;

        $days = (int) (get_config('auth_integracao', 'tokenlifetime') ?: 90);
        $validuntil = $days < 0 ? 0 : time() + max(60, $days) * DAYSECS;
        $service = self::service(connection::PROFILE);
        $token = util::generate_token(
            EXTERNAL_TOKEN_PERMANENT,
            $service,
            $serviceuserid,
            \context_system::instance(),
            $validuntil,
        );
        $newid = (int) $DB->get_field('external_tokens', 'id', ['token' => $token], MUST_EXIST);
        $grace = time() + self::ROTATION_GRACE;
        $DB->execute(
            'UPDATE {external_tokens}
                SET validuntil = :grace
              WHERE userid = :userid AND externalserviceid = :serviceid AND id <> :newid
                AND (validuntil = 0 OR validuntil > :grace2)',
            [
                'grace' => $grace,
                'grace2' => $grace,
                'userid' => $serviceuserid,
                'serviceid' => $service->id,
                'newid' => $newid,
            ],
        );
        return ['token' => $token, 'validuntil' => $validuntil];
    }

    /**
     * Whether a token may ask for a replacement credential.
     *
     * Only the newest valid token may rotate, so a token in its grace period cannot mint another one. The one
     * exception recovers an interrupted rotation: when the newest token has never been used, the destination
     * never received it, so its predecessor may ask again and the unused token is discarded.
     *
     * @param int $serviceuserid Technical profile account.
     * @param string $token Plain token presented by the caller.
     * @return bool
     */
    public static function may_rotate_profile_token(int $serviceuserid, string $token): bool {
        global $DB;

        $service = self::service(connection::PROFILE);
        $valid = array_values($DB->get_records_select(
            'external_tokens',
            'userid = :userid AND externalserviceid = :serviceid AND (validuntil = 0 OR validuntil > :now)',
            ['userid' => $serviceuserid, 'serviceid' => $service->id, 'now' => time()],
            'id DESC',
            'id, token, lastaccess',
            0,
            2,
        ));
        if (!$valid) {
            return false;
        }
        if (hash_equals((string) $valid[0]->token, $token)) {
            return true;
        }
        if (isset($valid[1]) && empty($valid[0]->lastaccess) && hash_equals((string) $valid[1]->token, $token)) {
            $DB->delete_records('external_tokens', ['id' => $valid[0]->id]);
            return true;
        }
        return false;
    }

    /**
     * Provision a dedicated native REST identity with no interactive partner login.
     *
     * @param int $userid Previously provisioned identity, if available.
     * @return int
     */
    public static function prepare_service_user(int $userid): int {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');
        require_once($CFG->dirroot . '/webservice/lib.php');
        $context = \context_system::instance();
        $roleid = (int) get_config('auth_integracao', 'serviceroleid');
        if (!$roleid || !$DB->record_exists('role', ['id' => $roleid])) {
            $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'auth_integracao_service']);
            if (!$roleid) {
                $roleid = create_role(get_string('servicerolename', 'auth_integracao'), 'auth_integracao_service', '');
            }
            assign_capability('webservice/rest:use', CAP_ALLOW, $roleid, $context->id);
            if (get_capability_info('tool/mfa:mfaaccess')) {
                assign_capability('tool/mfa:mfaaccess', CAP_PROHIBIT, $roleid, $context->id);
            }
            set_config('serviceroleid', $roleid, 'auth_integracao');
        }
        if (!$userid || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0, 'auth' => 'integracao'])) {
            $username = 'integracao_service_' . bin2hex(random_bytes(16));
            $user = (object) [
                'username' => $username,
                'auth' => 'integracao',
                'password' => AUTH_PASSWORD_NOT_CACHED,
                'confirmed' => 1,
                'mnethostid' => $CFG->mnet_localhost_id,
                'firstname' => 'Institutional',
                'lastname' => 'REST',
                'email' => "$username@example.invalid",
                'emailstop' => 1,
            ];
            $userid = method_exists(\core\user::class, 'create_user')
                ? \core\user::create_user($user, false, false)
                : user_create_user($user, false, false);
        }
        role_assign($roleid, $userid, $context->id);
        $webservice = new \webservice();
        foreach ([connection::PAIRING, connection::CATALOGUE, connection::PROFILE] as $name) {
            $service = self::service($name);
            if (!$webservice->get_ws_authorised_user($service->id, $userid)) {
                $webservice->add_ws_authorised_user((object) ['externalserviceid' => $service->id, 'userid' => $userid]);
            }
        }
        return $userid;
    }

    /**
     * Check for a scoped credential issued to this connection.
     *
     * @param \stdClass $link Institutional settings.
     * @param string[] $services Native service short names.
     * @return bool
     */
    public static function has_service_token(\stdClass $link, array $services): bool {
        global $DB;

        if (empty($link->serviceuserid)) {
            return false;
        }
        [$includeservice, $params] = $DB->get_in_or_equal($services);
        return $DB->record_exists_sql(
            "SELECT 1
               FROM {external_tokens} t
               JOIN {external_services} s ON s.id = t.externalserviceid
              WHERE s.shortname $includeservice AND t.userid = ?",
            [...$params, $link->serviceuserid],
        );
    }

    /**
     * Read the connection assigned to the native web service account.
     *
     * @param int $userid Native Moodle web service account.
     * @return \stdClass
     */
    public static function for_service_user(int $userid): \stdClass {
        global $DB;

        $link = $DB->get_record(connection::TABLE, ['serviceuserid' => $userid]);
        if (!$link) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return $link;
    }

    /**
     * Load a native service registered by the plugin.
     *
     * @param string $shortname Service short name.
     * @return \stdClass
     */
    public static function service(string $shortname): \stdClass {
        global $DB;

        return $DB->get_record('external_services', ['shortname' => $shortname], '*', MUST_EXIST);
    }
}
