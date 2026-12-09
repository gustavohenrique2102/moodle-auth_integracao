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
 * Native origin login grants for an approved institutional partnership.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Bind a native Moodle session to a single-use profile disclosure.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class authorization {
    /** @var string Pending profile authorization table. */
    private const TABLE = 'auth_integracao_authorize';

    /** @var int Maximum number of unexpired authorizations per integration. */
    private const MAX_PENDING_PER_INTEGRATION = 100;

    /** @var int Seconds an unopened request stays pending, so abandoned starts free their slot quickly. */
    private const UNOPENED_TTL = 10 * MINSECS;

    /** @var int Seconds a request stays valid once its authorization page was opened. */
    private const OPENED_TTL = 10 * MINSECS;

    /** @var string Type and version marker for an encrypted identity status proof. */
    private const STATUS_PROOF_TYPE = 'auth_integracao_status_v1';

    /** @var int Maximum wire size of a supported identity status proof. */
    private const MAX_STATUS_PROOF_LENGTH = 512;

    /**
     * Create a pending native-login request and bind it to the partner credential and requested fields.
     *
     * @param int $serviceuserid Profile service account authenticated by Moodle REST.
     * @param string $challenge SHA-256 of the verifier retained by the destination.
     * @param string $state Destination session binding.
     * @param string[] $requested Requested source profile short names.
     * @return string Opaque browser request.
     */
    public static function start(int $serviceuserid, string $challenge, string $state, array $requested): string {
        global $DB;

        self::require_secret($challenge);
        self::require_secret($state);
        return connection::with_authorized_service($serviceuserid, function (
            $partner,
            $publication,
            $tokenid
        ) use (
            $DB,
            $serviceuserid,
            $challenge,
            $state,
            $requested,
        ): string {
            $now = time();
            $pending = $DB->count_records_select(
                self::TABLE,
                'partnerid = :partnerid AND expiresat > :now',
                ['partnerid' => $partner->id, 'now' => $now],
            );
            if ($pending >= self::MAX_PENDING_PER_INTEGRATION) {
                throw new \moodle_exception('authorizationlimit', 'auth_integracao');
            }
            $request = bin2hex(random_bytes(32));
            $fields = self::allowed_fields($publication, array_fill_keys($requested, true));
            $DB->insert_record(self::TABLE, (object) [
                'serviceuserid' => $serviceuserid,
                'partnerid' => $partner->id,
                'tokenid' => $tokenid,
                'requesthash' => hash('sha256', $request),
                'challenge' => $challenge,
                'state' => \core\encryption::encrypt($state),
                'fields' => json_encode(array_column($fields, 'shortname', 'id'), JSON_THROW_ON_ERROR),
                'expiresat' => $now + self::UNOPENED_TTL,
            ]);
            return $request;
        });
    }

    /**
     * Describe exactly which optional fields the user will be asked to share.
     *
     * @param string $request Pending opaque request.
     * @return array Configured partner, field labels and the consent fingerprint.
     */
    public static function consent_for_request(string $request): array {
        return self::with_request($request, static function ($grant, $partner, $publication): array {
            $fields = self::grant_fields($grant, $publication);
            return [
                'partner' => $partner,
                'fields' => array_column($fields, 'label'),
                'fingerprint' => self::consent_fingerprint($partner, $fields),
            ];
        });
    }

    /**
     * Extend a pending request once the authenticated user reaches the authorization page.
     *
     * Only the first visit extends the request, so repeated visits cannot hold a slot open. Silent for unknown,
     * expired or already approved requests: the page itself reports those.
     *
     * @param string $request Opaque browser request.
     */
    public static function open(string $request): void {
        global $DB;

        if (!self::is_secret($request)) {
            return;
        }
        $now = time();
        $DB->execute(
            'UPDATE {' . self::TABLE . '}
                SET openedat = :opened, expiresat = :expires
              WHERE requesthash = :hash AND openedat IS NULL AND userid IS NULL AND expiresat > :now',
            ['opened' => $now, 'expires' => $now + self::OPENED_TTL, 'hash' => hash('sha256', $request), 'now' => $now],
        );
    }

    /**
     * Bind an authenticated, eligible account to a short-lived code after explicit approval.
     *
     * @param string $request Opaque browser request.
     * @param int $userid Authenticated origin account.
     * @param string $fingerprint Disclosure last displayed to that account.
     * @return \moodle_url Destination callback with a code and session binding.
     */
    public static function approve(string $request, int $userid, string $fingerprint): \moodle_url {
        global $DB;

        return self::with_request($request, function ($grant, $partner, $publication) use ($DB, $userid, $fingerprint) {
            $fields = self::grant_fields($grant, $publication);
            if (!hash_equals(self::consent_fingerprint($partner, $fields), $fingerprint)) {
                throw new \moodle_exception('authorizechanged', 'auth_integracao');
            }
            if (self::eligibility($userid, $publication) !== 'ok') {
                throw new \moodle_exception('authorizeineligible', 'auth_integracao');
            }
            $code = bin2hex(random_bytes(32));
            $grant->userid = $userid;
            $grant->codehash = hash('sha256', $code);
            $grant->fields = json_encode(array_column($fields, 'shortname', 'id'), JSON_THROW_ON_ERROR);
            $grant->expiresat = min((int) $grant->expiresat, time() + 2 * MINSECS);
            $DB->update_record(self::TABLE, $grant);
            return new \moodle_url($partner->baseurl . '/auth/integracao/login.php', [
                'code' => $code,
                'state' => \core\encryption::decrypt($grant->state),
            ]);
        });
    }

    /**
     * Consume an unapproved request and return without a code or profile.
     *
     * @param string $request Pending opaque request.
     * @return \moodle_url Destination callback with the refusal and session binding.
     */
    public static function decline(string $request): \moodle_url {
        global $DB;

        return self::with_request($request, static function ($grant, $partner) use ($DB): \moodle_url {
            $state = \core\encryption::decrypt($grant->state);
            $DB->delete_records(self::TABLE, ['id' => $grant->id]);
            return new \moodle_url($partner->baseurl . '/auth/integracao/login.php', [
                'declined' => true,
                'state' => $state,
            ]);
        });
    }

    /**
     * Exchange an unused, session-bound code for the authorised subset of an eligible account's profile.
     *
     * @param int $serviceuserid Profile service account authenticated by Moodle REST.
     * @param string $code Short-lived code returned to the browser.
     * @param string $verifier Secret retained by the destination.
     * @param bool $includestatusproof Whether the destination can check status for this identity later.
     * @return array Profile on success or an identity-free status.
     */
    public static function finish(int $serviceuserid, string $code, string $verifier, bool $includestatusproof = false): array {
        global $DB;

        self::require_secret($code);
        self::require_secret($verifier);
        return connection::with_authorized_service($serviceuserid, function (
            $partner,
            $publication,
            $tokenid
        ) use (
            $DB,
            $code,
            $verifier,
            $serviceuserid,
            $includestatusproof,
        ): array {
            $grant = $DB->get_record(self::TABLE, [
                'codehash' => hash('sha256', $code),
                'serviceuserid' => $serviceuserid,
                'partnerid' => $partner->id,
                'tokenid' => $tokenid,
            ]);
            if (
                !$grant || empty($grant->userid) || (int) $grant->expiresat <= time()
                || !hash_equals($grant->challenge, hash('sha256', $verifier))
            ) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }

            $DB->delete_records(self::TABLE, ['id' => $grant->id]);
            $status = self::eligibility((int) $grant->userid, $publication);
            if ($status !== 'ok') {
                return ['status' => $status];
            }

            $fields = array_column(self::grant_fields($grant, $publication), 'shortname', 'id');
            $native = [];
            foreach ($fields as $fieldid => $shortname) {
                if ($fieldid < 0) {
                    $native[$fieldid] = field_catalogue::native_name($fieldid);
                }
            }
            $custom = array_diff_key($fields, $native);
            $basic = ['id', 'username', 'firstname', 'lastname', 'email', 'auth'];
            $columns = implode(',', array_merge($basic, array_values($native)));
            $user = $DB->get_record('user', ['id' => $grant->userid], $columns, MUST_EXIST);
            $customfields = [];
            if ($custom) {
                $definitions = $DB->get_records_list('user_info_field', 'id', array_keys($custom), '', 'id, locked');
                [$insql, $params] = $DB->get_in_or_equal(array_keys($custom), SQL_PARAMS_NAMED, 'field');
                $values = $DB->get_records_select(
                    'user_info_data',
                    "userid = :userid AND fieldid $insql",
                    ['userid' => $grant->userid] + $params,
                    '',
                    'fieldid, data',
                );
                foreach ($custom as $fieldid => $shortname) {
                    $customfields[] = [
                        'shortname' => $shortname,
                        'value' => $values[$fieldid]->data ?? '',
                        'locked' => !empty($definitions[$fieldid]->locked),
                    ];
                }
            }
            foreach ($native as $fieldid => $column) {
                $customfields[] = [
                    'shortname' => $fields[$fieldid],
                    'value' => (string) ($user->{$column} ?? ''),
                    'locked' => field_catalogue::native_value_locked($fieldid, $user->auth),
                ];
            }
            $result = [
                'status' => 'ok',
                'subject' => (int) $user->id,
                'username' => $user->username,
                'firstname' => $user->firstname,
                'lastname' => $user->lastname,
                'email' => $user->email,
                'customfields' => $customfields,
            ];
            if ($includestatusproof) {
                $result['statusproof'] = \core\encryption::encrypt(json_encode([
                    'type' => self::STATUS_PROOF_TYPE,
                    'partnerid' => (int) $partner->id,
                    'serviceuserid' => $serviceuserid,
                    'tokenid' => $tokenid,
                    'epoch' => self::credential_epoch((int) $partner->id),
                    'userid' => (int) $user->id,
                ], JSON_THROW_ON_ERROR));
            }
            return $result;
        });
    }

    /**
     * Recheck a previously authorised identity using only the active credential and its proof.
     *
     * @param int $serviceuserid Profile service account authenticated by Moodle REST.
     * @param string $proof Opaque proof issued after a successful native authorisation.
     * @return array Identity-free status, with no user or profile fields.
     */
    public static function status(int $serviceuserid, string $proof): array {
        if ($proof === '' || strlen($proof) > self::MAX_STATUS_PROOF_LENGTH) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return connection::with_authorized_service(
            $serviceuserid,
            static function ($partner, $publication, $tokenid) use ($serviceuserid, $proof): array {
                $userid = self::verified_status_user($proof, (int) $partner->id, $serviceuserid, $tokenid);
                return ['status' => self::eligibility($userid, $publication)];
            },
        );
    }

    /**
     * Check status with an exact native credential, including explicit revocation.
     *
     * @param int $serviceuserid Authenticated native service user.
     * @param string $token Token already accepted by Moodle REST.
     * @param string $proof Opaque proof issued for the paired credential.
     * @return array Identity-free status.
     */
    public static function status_by_token(int $serviceuserid, string $token, string $proof): array {
        return credentials::with_status_service(
            $serviceuserid,
            $token,
            static function ($partner, $publication, $tokenid, $withdrawn) use ($serviceuserid, $proof): array {
                $userid = self::verified_status_user($proof, (int) $partner->id, $serviceuserid, $tokenid);
                return ['status' => $withdrawn ? 'revoked' : self::eligibility($userid, $publication)];
            },
        );
    }

    /**
     * Resolve a bounded batch using one exact credential check.
     *
     * @param int $serviceuserid Authenticated technical account.
     * @param string $token Credential presented through REST.
     * @param string[] $proofs Previously issued proofs, in request order.
     * @return string[] Identity-free statuses in request order.
     */
    public static function batch_status_by_token(int $serviceuserid, string $token, array $proofs): array {
        if (!$proofs || count($proofs) > 50) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return credentials::with_status_service(
            $serviceuserid,
            $token,
            static function ($partner, $publication, $tokenid, $withdrawn) use ($serviceuserid, $proofs): array {
                $statuses = [];
                foreach ($proofs as $proof) {
                    try {
                        $userid = self::verified_status_user($proof, (int) $partner->id, $serviceuserid, $tokenid);
                    } catch (\moodle_exception $error) {
                        if ($error->errorcode !== 'connectiondenied' || $error->module !== 'auth_integracao') {
                            throw $error;
                        }
                        $statuses[] = 'unverified';
                        continue;
                    }
                    $statuses[] = $withdrawn ? 'revoked' : self::eligibility($userid, $publication);
                }
                return $statuses;
            },
        );
    }

    /**
     * Current pairing generation of an integration; rotating a token does not change it, re-pairing does.
     *
     * @param int $partnerid Local integration.
     * @return int
     */
    private static function credential_epoch(int $partnerid): int {
        global $DB;

        return (int) $DB->get_field('auth_integracao_connection', 'credentialepoch', ['partnerid' => $partnerid]);
    }

    /**
     * Whether a status proof belongs to the credential presented now.
     *
     * Proofs issued before token rotation existed carry only the token ID and stop matching once it rotates.
     *
     * @param array $identity Decoded proof.
     * @param int $partnerid Local integration.
     * @param int $tokenid Token presented now.
     * @return bool
     */
    private static function proof_matches_credential(array $identity, int $partnerid, int $tokenid): bool {
        if (($identity['tokenid'] ?? null) === $tokenid) {
            return true;
        }
        $epoch = $identity['epoch'] ?? null;
        return is_int($epoch) && $epoch > 0 && $epoch === self::credential_epoch($partnerid);
    }

    /**
     * Check a status proof and return the local user it names.
     *
     * @param string $proof Opaque proof.
     * @param int $partnerid Local integration.
     * @param int $serviceuserid Profile service account.
     * @param int $tokenid Token presented now.
     * @return int Local user ID.
     */
    private static function verified_status_user(string $proof, int $partnerid, int $serviceuserid, int $tokenid): int {
        if ($proof === '' || strlen($proof) > self::MAX_STATUS_PROOF_LENGTH) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        try {
            $identity = json_decode(\core\encryption::decrypt($proof), true, flags: JSON_THROW_ON_ERROR);
        } catch (\moodle_exception | \JsonException) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        if (
            ($identity['type'] ?? null) !== self::STATUS_PROOF_TYPE
            || ($identity['partnerid'] ?? null) !== $partnerid
            || ($identity['serviceuserid'] ?? null) !== $serviceuserid
            || !self::proof_matches_credential($identity, $partnerid, $tokenid)
            || !is_int($identity['userid'] ?? null)
            || $identity['userid'] <= 0
        ) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return $identity['userid'];
    }

    /**
     * Delete expired authorizations, including grants that are never exchanged.
     */
    public static function cleanup_expired(): void {
        global $DB;

        $DB->delete_records_select(self::TABLE, 'expiresat <= ?', [time()]);
    }

    /**
     * Read an unclaimed request under its active partner credential's authorization lock.
     *
     * @param string $request Opaque browser request.
     * @param callable $operation Work depending on the pending request.
     * @return mixed
     */
    private static function with_request(string $request, callable $operation): mixed {
        global $DB;

        if (!self::is_secret($request)) {
            throw new \moodle_exception('authorizerequestinvalid', 'auth_integracao');
        }
        $hash = hash('sha256', $request);
        $serviceuserid = $DB->get_field(self::TABLE, 'serviceuserid', ['requesthash' => $hash]);
        if (!$serviceuserid) {
            throw new \moodle_exception('authorizerequestinvalid', 'auth_integracao');
        }
        return connection::with_authorized_service((int) $serviceuserid, function (
            $partner,
            $publication,
            $tokenid
        ) use (
            $DB,
            $hash,
            $operation,
            $serviceuserid,
        ): mixed {
            $grant = $DB->get_record(self::TABLE, [
                'requesthash' => $hash,
                'serviceuserid' => $serviceuserid,
                'partnerid' => $partner->id,
                'tokenid' => $tokenid,
            ]);
            if (!$grant || !empty($grant->userid) || (int) $grant->expiresat <= time()) {
                throw new \moodle_exception('authorizerequestinvalid', 'auth_integracao');
            }
            return $operation($grant, $partner, $publication);
        });
    }

    /**
     * Check current origin eligibility before reading any requested profile values.
     *
     * @param int $userid Origin account.
     * @param array $publication Current authorised publication.
     * @return string Eligibility status.
     */
    private static function eligibility(int $userid, array $publication): string {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid], 'id,username,auth,deleted,suspended,confirmed');
        if (!$user || $user->deleted || isguestuser($user) || str_starts_with($user->username, 'integracao_service_')) {
            return 'invalid_login';
        }
        if ($user->suspended || $user->auth === 'nologin' || !is_enabled_auth($user->auth)) {
            return 'suspended';
        }
        if (!$user->confirmed) {
            return 'unconfirmed';
        }
        $cohorts = $publication['cohorts'] ?? [];
        if (!$cohorts) {
            return 'not_in_cohort';
        }
        [$insql, $params] = $DB->get_in_or_equal($cohorts, SQL_PARAMS_NAMED, 'cohort');
        return $DB->record_exists_select('cohort_members', "userid = :userid AND cohortid $insql", ['userid' => $userid] + $params)
            ? 'ok'
            : 'not_in_cohort';
    }

    /**
     * Resolve only the intersection of requested short names and the current publication.
     *
     * @param array $publication Current authorised publication.
     * @param array $requested Requested source short names as keys.
     * @return array Authorised field definitions keyed by field ID.
     */
    private static function allowed_fields(array $publication, array $requested): array {
        $fields = [];
        foreach (field_catalogue::definitions($publication['fields'] ?? [], true) as $id => $definition) {
            if (isset($requested[$definition['shortname']])) {
                $fields[$id] = $definition;
            }
        }
        return $fields;
    }

    /**
     * Keep only fields that retain the exact ID and short name saved with the grant.
     *
     * @param \stdClass $grant Pending or approved request.
     * @param array $publication Current authorised publication.
     * @return array Authorised field definitions keyed by field ID.
     */
    private static function grant_fields(\stdClass $grant, array $publication): array {
        $original = json_decode($grant->fields, true, flags: JSON_THROW_ON_ERROR);
        $allowed = self::allowed_fields($publication, array_fill_keys($original, true));
        return array_filter(
            $allowed,
            static fn(array $field, int $id): bool => ($original[$id] ?? null) === $field['shortname'],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Bind approval to the destination and disclosure labels rendered on the consent page.
     *
     * @param \stdClass $partner Authorised destination.
     * @param array $fields Authorised field definitions.
     * @return string Consent fingerprint.
     */
    private static function consent_fingerprint(\stdClass $partner, array $fields): string {
        return hash('sha256', json_encode([$partner->name, $partner->baseurl, $fields], JSON_THROW_ON_ERROR));
    }

    /**
     * Require canonical 256-bit hexadecimal input in the service protocol.
     *
     * @param string $value Credential or binding value.
     */
    private static function require_secret(string $value): void {
        if (!self::is_secret($value)) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
    }

    /**
     * Check canonical 256-bit hexadecimal input.
     *
     * @param string $value Credential or binding value.
     * @return bool
     */
    private static function is_secret(string $value): bool {
        return preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
