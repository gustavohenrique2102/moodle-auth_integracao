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
 * Manage independent publication and consultation settings for an institutional partner.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

use auth_integracao\form\partner;
use core_external\util;

/**
 * Persist integration settings and the institutional connection state, delegating pairing, mapping and credentials.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection {
    /** @var string Table with the institutional state. */
    public const TABLE = 'auth_integracao_connection';

    /** @var string Native Moodle service for exchanging invitations. */
    public const PAIRING = 'auth_integracao_pairing';

    /** @var string Native Moodle service for reading field definitions. */
    public const CATALOGUE = 'auth_integracao_catalogue';

    /** @var string Native Moodle service for current institutional connections. */
    public const PROFILE = 'auth_integracao_profile';

    /** @var string Native Moodle service for confirming explicit revocation. */
    public const RETIRED = 'auth_integracao_retired';

    /**
     * Enable global REST only after an explicit administrator action for a publishing integration.
     *
     * @param int $partnerid Publishing integration selected by the administrator.
     */
    public static function enable_origin_rest(int $partnerid): void {
        global $CFG;

        require_capability('moodle/site:config', \context_system::instance());
        self::require_direction($partnerid, 'allowquery');
        $blocker = self::publication_blocker();
        if ($blocker !== null && $blocker !== 'connectionrestrequired') {
            throw new \moodle_exception($blocker, 'auth_integracao');
        }
        $protocols = array_filter(explode(',', $CFG->webserviceprotocols ?? ''));
        if (!in_array('rest', $protocols, true)) {
            $protocols[] = 'rest';
            set_config('webserviceprotocols', implode(',', $protocols), null, true);
        }
        if (empty($CFG->enablewebservices)) {
            set_config('enablewebservices', 1, null, true);
        }
        self::locked(function () use ($partnerid): void {
            self::require_direction($partnerid, 'allowquery');
            $link = self::get($partnerid);
            $publication = self::decode($link->publication ?? null);
            if (!empty($publication['cohorts']) && self::publication_blocker() === null) {
                $link->serviceuserid = credentials::prepare_service_user((int) ($link->serviceuserid ?? 0));
                self::save($link);
            }
        });
    }

    /**
     * Read the institutional settings of a partner.
     *
     * @param int $partnerid Local partner record.
     * @return \stdClass
     */
    public static function get(int $partnerid): \stdClass {
        global $DB;

        return $DB->get_record(self::TABLE, ['partnerid' => $partnerid]) ?: (object) ['partnerid' => $partnerid];
    }

    /**
     * Save the main partner record. Revoke credentials when their original trust is withdrawn.
     *
     * @param \stdClass $record Partner settings.
     * @return int Saved partner ID.
     */
    public static function save_partner(\stdClass $record): int {
        global $DB;

        $cutoff = 0;
        $partnerid = self::locked(function () use ($DB, $record, &$cutoff): int {
            if (!empty($record->originfieldid) && !partner_origin::target($record)) {
                throw new \moodle_exception('originprofileinvalid', 'auth_integracao');
            }
            if (!$record->id) {
                return (int) $DB->insert_record('auth_integracao_partner', $record);
            }
            $previous = $DB->get_record('auth_integracao_partner', ['id' => $record->id], '*', MUST_EXIST);
            $urlchanged = $previous->baseurl !== $record->baseurl;
            if ($urlchanged && self::has_linked_users((int) $record->id)) {
                throw new \moodle_exception('partnerurlhasusers', 'auth_integracao');
            }
            $DB->update_record('auth_integracao_partner', $record);
            if (empty($record->canquery)) {
                $cutoff = integration_sessions::queue_integration_revocation((int) $record->id);
            }
            $link = self::get($record->id);
            if (!isset($link->id)) {
                return (int) $record->id;
            }
            if (!$record->allowquery || $urlchanged) {
                if (!$record->allowquery && !empty($previous->allowquery) && !$urlchanged) {
                    credentials::retire_profile_credential($link);
                }
                credentials::revoke_credentials($link);
            }
            if (!$record->canquery || $urlchanged) {
                self::forget_remote($link);
            }
            if ($urlchanged) {
                $DB->set_field('auth_integracao_partner', 'identityurl', null, ['id' => $record->id]);
                $link->publication = null;
                $link->fieldmapping = null;
            }
            self::save($link);
            return (int) $record->id;
        });
        if (empty($record->canquery)) {
            integration_sessions::revoke_integration($partnerid, $cutoff);
        }
        \auth_integracao\event\integration_saved::raise($partnerid);
        return $partnerid;
    }

    /**
     * Change the address of a partner that moved, keeping its linked accounts, publication and mapping.
     *
     * Credentials and sessions end, because they were issued to the previous address. Each account is matched again at
     * its next sign-in, in case the new address is not the same Moodle.
     *
     * @param int $partnerid Local partner record.
     * @param string $baseurl New address.
     */
    public static function move_partner(int $partnerid, string $baseurl): void {
        $baseurl = partner::normalise_base_url($baseurl);
        if ($baseurl === null) {
            throw new \moodle_exception('invalidbaseurl', 'auth_integracao');
        }
        $cutoff = self::locked(function () use ($partnerid, $baseurl): ?int {
            global $DB;

            $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid], '*', MUST_EXIST);
            if ($partner->baseurl === $baseurl) {
                return null;
            }
            if ($DB->record_exists('auth_integracao_partner', ['baseurl' => $baseurl])) {
                throw new \moodle_exception('duplicateurl', 'auth_integracao');
            }
            $DB->update_record('auth_integracao_partner', (object) [
                'id' => $partnerid,
                'baseurl' => $baseurl,
                'identityurl' => $partner->identityurl ?: $partner->baseurl,
            ]);
            $cutoff = integration_sessions::queue_integration_revocation($partnerid);
            $DB->execute(
                'UPDATE {auth_integracao_identity} SET recheck = 1, statusproof = NULL WHERE partnerid = :partnerid',
                ['partnerid' => $partnerid],
            );
            $link = self::get($partnerid);
            if (isset($link->id)) {
                credentials::revoke_credentials($link);
                self::forget_remote($link);
                self::save($link);
            }
            \auth_integracao\event\integration_moved::raise($partnerid);
            return $cutoff;
        });
        if ($cutoff !== null) {
            integration_sessions::revoke_integration($partnerid, $cutoff);
        }
    }

    /**
     * Delete a partner only when no local user accounts are linked to it.
     *
     * @param int $partnerid Local partner record.
     */
    public static function delete_partner(int $partnerid): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/lib.php');

        if (self::has_linked_users($partnerid)) {
            throw new \moodle_exception('partnerdeletehasusers', 'auth_integracao');
        }
        self::locked(function () use ($DB, $partnerid): void {
            $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid], '*', MUST_EXIST);
            if (self::has_linked_users($partnerid)) {
                throw new \moodle_exception('partnerdeletehasusers', 'auth_integracao');
            }
            $identityids = $DB->get_fieldset_select('auth_integracao_identity', 'id', 'partnerid = ?', [$partnerid]);
            if ($identityids) {
                $DB->delete_records_list('auth_integracao_session', 'identityid', $identityids);
                $DB->delete_records_list('auth_integracao_identity', 'id', $identityids);
            }
            $DB->delete_records('auth_integracao_field_state', ['partnerid' => $partnerid]);
            $DB->delete_records('auth_integracao_last_origin', ['partnerid' => $partnerid]);
            $DB->delete_records('auth_integracao_review', ['partnerid' => $partnerid]);
            health::forget($partnerid);
            $link = self::get($partnerid);
            if (isset($link->id)) {
                credentials::revoke_credentials($link, true);
                $serviceuserid = (int) ($link->serviceuserid ?? 0);
                $DB->delete_records(self::TABLE, ['id' => $link->id]);
                if ($serviceuserid) {
                    $DB->delete_records('external_services_users', ['userid' => $serviceuserid]);
                    $user = $DB->get_record('user', ['id' => $serviceuserid, 'deleted' => 0]);
                    if ($user && str_starts_with((string) $user->username, 'integracao_service_')) {
                        delete_user($user);
                    }
                }
            }
            $DB->delete_records('auth_integracao_partner', ['id' => $partner->id]);
            \auth_integracao\event\integration_deleted::raise($partnerid);
        });
    }

    /**
     * Report whether any local accounts depend on this partner.
     *
     * @param int $partnerid Local partner record.
     * @return bool
     */
    public static function has_linked_users(int $partnerid): bool {
        global $DB;

        $hasactiveidentity = $DB->record_exists_sql(
            'SELECT 1
               FROM {auth_integracao_identity} i
               JOIN {user} u ON u.id = i.userid
              WHERE i.partnerid = :partnerid AND u.deleted = 0',
            ['partnerid' => $partnerid],
        );
        return $hasactiveidentity || self::has_unassigned_users();
    }

    /**
     * Detect legacy institutional accounts which cannot be attributed to a partner.
     *
     * @return bool Whether unassigned accounts prevent partner deletion.
     */
    public static function has_unassigned_users(): bool {
        global $DB;

        return $DB->record_exists_sql(
            "SELECT 1
               FROM {user} u
          LEFT JOIN {auth_integracao_identity} i ON i.userid = u.id
              WHERE u.auth = :auth AND u.deleted = 0
                AND u.username NOT LIKE :technicaluser
                AND (i.id IS NULL OR i.partnerid IS NULL)",
            ['auth' => 'integracao', 'technicaluser' => 'integracao_service_%'],
        );
    }

    /**
     * Save metadata and cohort IDs expressly authorised by the local administrator.
     *
     * @param int $partnerid Local partner record.
     * @param int[] $fields Profile field IDs (may be empty if the origin publishes only basic fields).
     * @param int[] $cohorts Cohort IDs required for user eligibility.
     */
    public static function save_publication(int $partnerid, array $fields, array $cohorts): void {
        global $DB;

        self::locked(function () use ($DB, $partnerid, $fields, $cohorts): void {
            self::require_direction($partnerid, 'allowquery');
            $fields = array_values(array_unique(array_filter(array_map('intval', $fields))));
            $cohorts = array_values(array_unique(array_filter(array_map('intval', $cohorts))));
            if (
                ($fields && count(field_catalogue::definitions($fields, true)) !== count($fields))
                || ($cohorts && count($DB->get_records_list('cohort', 'id', $cohorts)) !== count($cohorts))
            ) {
                throw new \moodle_exception('publicationinvalid', 'auth_integracao');
            }
            if (empty($cohorts)) {
                throw new \moodle_exception('publicationcohortrequired', 'auth_integracao');
            }
            $link = self::get($partnerid);
            $link->publication = json_encode(['fields' => $fields, 'cohorts' => $cohorts], JSON_THROW_ON_ERROR);
            if (self::publication_blocker() === null) {
                $link->serviceuserid = credentials::prepare_service_user((int) ($link->serviceuserid ?? 0));
            }
            self::save($link);
            \auth_integracao\event\publication_updated::raise($partnerid, ['fields' => $fields, 'cohorts' => $cohorts]);
        });
    }

    /**
     * Check the local prerequisites for issuing institutional invitations.
     *
     * @return string|null Language string key of the first unmet prerequisite, if any.
     */
    public static function publication_blocker(): ?string {
        global $CFG, $DB;

        if (!partner::normalise_base_url($CFG->wwwroot) && !(defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING)) {
            return 'connectionhttpsrequired';
        }
        if (!is_enabled_auth('integracao')) {
            return 'connectionauthrequired';
        }
        $webservicesenabled = !empty($CFG->enablewebservices);
        $restenabled = in_array('rest', explode(',', $CFG->webserviceprotocols ?? ''), true);
        if (!$webservicesenabled || !$restenabled) {
            if (
                (!$webservicesenabled && isset($CFG->config_php_settings['enablewebservices']))
                || (!$restenabled && isset($CFG->config_php_settings['webserviceprotocols']))
            ) {
                return 'connectionrestlocked';
            }
            return 'connectionrestrequired';
        }
        $expected = [
            self::PAIRING => ['auth_integracao_redeem'],
            self::CATALOGUE => ['auth_integracao_catalogue'],
            self::PROFILE => [
                'auth_integracao_catalogue',
                'auth_integracao_authenticate',
                'auth_integracao_status',
                'auth_integracao_rotate_token',
            ],
            self::RETIRED => ['auth_integracao_status'],
        ];
        foreach ($expected as $name => $functions) {
            $service = $DB->get_record('external_services', ['shortname' => $name]);
            if (!$service || !$service->restrictedusers || ($name !== self::CATALOGUE && !$service->enabled)) {
                return 'connectionservicesinvalid';
            }
            $actual = $DB->get_fieldset_select(
                'external_services_functions',
                'functionname',
                'externalserviceid = :id',
                ['id' => $service->id],
            );
            sort($actual);
            $sorted = $functions;
            sort($sorted);
            if ($actual !== $sorted) {
                return 'connectionservicesinvalid';
            }
        }
        return null;
    }

    /**
     * Check the technical account against Moodle's strict profile requirements.
     *
     * @param int $userid Provisioned service account ID.
     * @return bool Whether the existing service account has an incomplete profile.
     */
    public static function technical_profile_incomplete(int $userid): bool {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'auth' => 'integracao']);
        return $user && user_not_fully_set_up($user, true);
    }

    /**
     * Return only metadata of authorised profile fields.
     *
     * @param int $userid Native Moodle web service account.
     * @param bool $includenative Whether the destination supports native field aliases.
     * @return array
     */
    public static function catalogue(int $userid, bool $includenative = false): array {
        return self::locked(function () use ($userid, $includenative): array {
            $link = credentials::for_service_user($userid);
            self::require_direction((int) $link->partnerid, 'allowquery');
            if (!self::is_published($link)) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $publication = self::decode($link->publication);
            return array_values(field_catalogue::definitions($publication['fields'] ?? [], $includenative));
        });
    }

    /**
     * Run authorization state changes under the same lock used for credential rotation and revocation.
     *
     * @param int $serviceuserid Native Moodle profile service account.
     * @param callable $operation Operation using the active partner, publication and credential ID.
     * @return mixed
     */
    public static function with_authorized_service(int $serviceuserid, callable $operation): mixed {
        global $DB;

        return self::locked(function () use ($DB, $serviceuserid, $operation): mixed {
            $link = credentials::for_service_user($serviceuserid);
            $partner = self::require_direction((int) $link->partnerid, 'allowquery');
            if (!self::is_profile_published($link) || !partner::normalise_base_url($partner->baseurl)) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $service = credentials::service(self::PROFILE);
            $tokens = $DB->get_records_select(
                'external_tokens',
                'userid = :userid AND externalserviceid = :serviceid AND (validuntil = 0 OR validuntil > :now)',
                ['userid' => $serviceuserid, 'serviceid' => $service->id, 'now' => time()],
                'id DESC',
                'id',
                0,
                1,
            );
            if (
                !$service->enabled || !$service->restrictedusers || !$tokens
                || !$DB->record_exists('user', [
                    'id' => $serviceuserid,
                    'auth' => 'integracao',
                    'deleted' => 0,
                    'suspended' => 0,
                ])
            ) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            return $operation($partner, self::decode($link->publication), (int) array_key_first($tokens));
        });
    }

    /**
     * Withdraw this partner's access to this origin.
     *
     * @param int $partnerid Local partner record.
     */
    public static function revoke(int $partnerid): void {
        self::locked(function () use ($partnerid): void {
            $link = self::get($partnerid);
            if (isset($link->id)) {
                credentials::retire_profile_credential($link);
                credentials::revoke_credentials($link);
                self::save($link);
                \auth_integracao\event\integration_revoked::create(['other' => ['integrationid' => $partnerid]])->trigger();
            }
        });
    }

    /**
     * Report whether the origin has issued a live partner credential.
     *
     * @param \stdClass $link Institutional settings.
     * @return bool
     */
    public static function is_published(\stdClass $link): bool {
        return credentials::has_service_token($link, [self::CATALOGUE, self::PROFILE]);
    }

    /**
     * Report whether the origin has issued a credential for the current profile service.
     *
     * @param \stdClass $link Institutional settings.
     * @return bool
     */
    public static function is_profile_published(\stdClass $link): bool {
        return credentials::has_service_token($link, [self::PROFILE]);
    }

    /**
     * Store the new remote credential after PKCE verification succeeds.
     *
     * @param int $partnerid Local partner record.
     * @param string $baseurl URL used for the network request.
     * @param string $token Credential returned by the source.
     * @param string $challenge Expected PKCE challenge used in this exchange.
     * @param bool $profileenabled Whether the origin issued a credential for the profile service.
     */
    public static function store_remote(
        int $partnerid,
        string $baseurl,
        string $token,
        string $challenge,
        bool $profileenabled = false,
    ): void {
        self::locked(function () use ($partnerid, $baseurl, $token, $challenge, $profileenabled): void {
            $link = self::get($partnerid);
            if (
                self::require_direction($partnerid, 'canquery')->baseurl !== $baseurl
                || empty($link->challengehash)
                || ($link->challengeuntil ?? 0) <= time()
                || !hash_equals($link->challengehash, strtolower($challenge))
            ) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            self::forget_remote($link);
            $link->remotetoken = \core\encryption::encrypt($token);
            $link->profileenabled = (int) $profileenabled;
            self::save($link);
            \auth_integracao\event\integration_paired::raise($partnerid, ['role' => 'destination']);
        });
    }

    /**
     * Replace the stored origin credential after a successful rotation.
     *
     * @param int $partnerid Local partner record.
     * @param string $expectedtoken Encrypted credential that was used to ask for the replacement.
     * @param string $token Replacement credential.
     * @return bool False when the credential changed meanwhile, for example after a new pairing.
     */
    public static function store_rotated_token(int $partnerid, string $expectedtoken, string $token): bool {
        return self::locked(function () use ($partnerid, $expectedtoken, $token): bool {
            $link = self::get($partnerid);
            if (($link->remotetoken ?? null) !== $expectedtoken) {
                return false;
            }
            $link->remotetoken = \core\encryption::encrypt($token);
            $link->remoterotated = time();
            self::save($link);
            return true;
        });
    }

    /**
     * Forget the remotely issued credential and keep the equivalences for future review.
     *
     * @param int $partnerid Local partner record.
     * @param string|null $expectedtoken Encrypted credential when an origin confirmed revocation.
     */
    public static function disconnect(int $partnerid, ?string $expectedtoken = null): void {
        $cutoff = self::locked(function () use ($partnerid, $expectedtoken): ?int {
            $link = self::get($partnerid);
            if ($expectedtoken !== null && ($link->remotetoken ?? null) !== $expectedtoken) {
                return null;
            }
            if (isset($link->id)) {
                self::forget_remote($link);
                self::save($link);
            }
            return integration_sessions::queue_integration_revocation($partnerid);
        });
        if ($cutoff === null) {
            return;
        }
        integration_sessions::revoke_integration($partnerid, $cutoff);
        \auth_integracao\event\integration_revoked::create(['other' => ['integrationid' => $partnerid]])->trigger();
    }

    /**
     * Normalise this Moodle's own base URL, allowing HTTP only inside Behat test runs.
     *
     * @param string $wwwroot Configured $CFG->wwwroot.
     * @return string|null
     */
    public static function local_base_url(string $wwwroot): ?string {
        $normalised = partner::normalise_base_url($wwwroot);
        if ($normalised !== null) {
            return $normalised;
        }
        if (defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING) {
            $parts = parse_url(trim($wwwroot));
            if (!empty($parts['scheme']) && !empty($parts['host'])) {
                $port = isset($parts['port']) ? ':' . $parts['port'] : '';
                return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . $port . rtrim($parts['path'] ?? '', '/');
            }
        }
        return null;
    }

    /**
     * Clear state belonging to this installation's outgoing connection.
     *
     * @param \stdClass $link Locked connection.
     */
    private static function forget_remote(\stdClass $link): void {
        $link->requestverifier = null;
        $link->challengehash = null;
        $link->challengeuntil = null;
        $link->remotetoken = null;
        $link->remoterotated = null;
        $link->remotecatalogue = null;
        $link->profileenabled = 0;
    }

    /**
     * Get a partner with its requested direction enabled.
     *
     * @param int $partnerid Local partner record.
     * @param string $direction Direction field in the partner record.
     * @return \stdClass
     */
    public static function require_direction(int $partnerid, string $direction): \stdClass {
        global $DB;

        $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid]);
        if (!$partner || empty($partner->{$direction})) {
            throw new \moodle_exception('connectiondenied', 'auth_integracao');
        }
        return $partner;
    }

    /**
     * Decode a stored JSON object or list.
     *
     * @param string|null $json Stored value.
     * @return array
     */
    public static function decode(?string $json): array {
        return $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Serialize credential changes with existing partner updates.
     *
     * @param callable $operation Database work, with no network calls.
     * @param bool $transactional Whether to wrap the operation in a delegated transaction immediately.
     * @return mixed
     */
    public static function locked(callable $operation, bool $transactional = true): mixed {
        global $DB;

        $lock = \core\lock\lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            if (!$transactional) {
                return $operation();
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $result = $operation();
                $transaction->allow_commit();
                return $result;
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Save a connection row while the state is locked.
     *
     * @param \stdClass $link Institutional settings.
     */
    public static function save(\stdClass $link): void {
        global $DB;

        if (isset($link->id)) {
            $DB->update_record(self::TABLE, $link);
        } else {
            $link->id = $DB->insert_record(self::TABLE, $link);
        }
    }
}
