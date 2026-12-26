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
 * Validate a partner login, preserve the IDs of accounts from earlier versions, handle CPF formatting and local completion.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Institutional partner sign-in and account lifecycle manager.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class partner_login {
    /**
     * Find paired origins with a profile mapping enabled on the destination.
     *
     * @return array Partner records keyed by ID.
     */
    public static function available_partners(): array {
        global $DB;

        $partners = $DB->get_records_sql(
            "SELECT p.*, c.fieldmapping AS integrationmapping
               FROM {auth_integracao_partner} p
               JOIN {auth_integracao_connection} c ON c.partnerid = p.id
              WHERE p.canquery = 1
                AND c.profileenabled = 1
                AND c.remotetoken IS NOT NULL
           ORDER BY p.name ASC, p.id ASC"
        );
        return array_filter($partners, static fn($partner): bool =>
            ($partner->sourcecpf !== null && $partner->targetcpf !== null)
            || !empty(connection::decode($partner->integrationmapping)['profilemode']));
    }

    /**
     * Find a local text field that can safely store a document number (11 to 14+ characters).
     *
     * @param string $shortname Configured Moodle profile field.
     * @param string $format Identifier storage format for the partnership.
     * @param string $type Identifier type of the partnership.
     * @return \stdClass|null Valid field or null.
     */
    public static function target_cpf_field(
        string $shortname,
        string $format = 'formatted',
        string $type = 'br_cpf',
    ): ?\stdClass {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/user/profile/lib.php');

        $field = $DB->get_record('user_info_field', ['shortname' => $shortname, 'datatype' => 'text']);
        if (
            !$field
            || $field->shortname !== $shortname
            || (int) $field->param2 < identifier\registry::get($type)->min_length($format)
            || !in_array((string) $field->visible, [PROFILE_VISIBLE_NONE, PROFILE_VISIBLE_PRIVATE], true)
        ) {
            return null;
        }

        return $field;
    }

    /**
     * Validate and normalise a Brazilian CPF to 11 digits, verifying its two check digits.
     *
     * @param string $value Raw CPF string (formatted or digits-only).
     * @return string|null Canonical 11-digit CPF if valid, or null when invalid.
     */
    public static function normalise_cpf(string $value): ?string {
        return self::normalise_identifier($value, 'br_cpf');
    }

    /**
     * Validate and canonicalise a personal identifier with the validator of an integration.
     *
     * @param string $value Raw value.
     * @param string $type Identifier type stored on the integration.
     * @return string|null Canonical value, or null when invalid.
     */
    public static function normalise_identifier(string $value, string $type): ?string {
        return identifier\registry::get($type)->normalise($value);
    }

    /**
     * Identifier type of an integration, tolerating records created before the setting existed.
     *
     * @param \stdClass $partner Local partner settings.
     * @return string
     */
    public static function identifier_type(\stdClass $partner): string {
        $type = (string) ($partner->identifiertype ?? 'br_cpf');
        return identifier\registry::exists($type) ? $type : 'br_cpf';
    }

    /**
     * Format a validated identifier for storage in the destination.
     *
     * @param string $canonical Validated canonical value.
     * @param \stdClass $partner Local partner settings.
     * @return string
     */
    private static function format_identifier(string $canonical, \stdClass $partner): string {
        $validator = identifier\registry::get(self::identifier_type($partner));
        $format = in_array($partner->targetcpfformat, $validator->formats(), true)
            ? $partner->targetcpfformat
            : $validator->formats()[0];
        return $validator->format($canonical, $format);
    }

    /**
     * Return the origin profile fields configured for this partner.
     *
     * @param \stdClass $partner Local partner settings.
     * @return string[]
     */
    public static function requested_fields(\stdClass $partner): array {
        $config = connection::decode($partner->integrationmapping ?? null);
        return array_values(array_unique(array_filter(
            [
                $partner->sourcecpf,
                $partner->sourceaffiliation,
                ...array_map(
                    static fn(array $rule): ?string => $rule['source']['shortname'] ?? null,
                    !empty($config['profilemode']) ? ($config['profile'] ?? []) : [],
                ),
            ],
            static fn($field) => $field !== null && $field !== '' && $field !== field_catalogue::LOCAL_COLLECTION_MARKER,
        )));
    }

    /**
     * Bind pending sign-in to the credential and mapping in use when consent was requested.
     *
     * @param \stdClass $partner Local partner settings.
     * @param string $encryptedtoken Stored encrypted credential.
     * @return string
     */
    public static function authorization_binding(\stdClass $partner, string $encryptedtoken): string {
        return hash('sha256', serialize([
            $encryptedtoken,
            $partner->sourcecpf,
            $partner->targetcpf,
            $partner->sourceaffiliation,
            $partner->targetaffiliation,
            $partner->affiliationmap,
            $partner->sourcecpfformat,
            $partner->targetcpfformat,
            $partner->originfieldid ?? null,
            $partner->originvalue ?? null,
            $partner->integrationmapping ?? (connection::get((int) $partner->id)->fieldmapping ?? null),
        ]));
    }

    /**
     * Apply a profile returned after exchanging the origin's one-time authorization.
     *
     * @param int $partnerid Selected origin partner ID.
     * @param array $remote Profile returned by the institutional service.
     * @param array|null $diagnostic Optional redacted report (enables read-only checks).
     * @param array|null $pending Output array populated when local field completion is needed.
     * @param string|null $expectedurl Origin address at the start of the authorization.
     * @param string|null $expectedbinding Credential and mapping at the start of the authorization.
     * @param int|null $confirmeduserid Local account proved in the current browser session.
     * @param int|null $proofuserid Require an existing identity for this local account when proving control.
     * @return \stdClass|null Verified local user, or null after diagnostic checks.
     */
    public static function accept_authorization(
        int $partnerid,
        array $remote,
        ?array &$diagnostic = null,
        ?array &$pending = null,
        ?string $expectedurl = null,
        ?string $expectedbinding = null,
        ?int $confirmeduserid = null,
        ?int $proofuserid = null,
    ): ?\stdClass {
        $partner = self::available_partners()[$partnerid] ?? null;
        $link = connection::get($partnerid);
        if (
            !$partner || empty($link->profileenabled) || empty($link->remotetoken)
            || ($expectedurl !== null && $partner->baseurl !== $expectedurl)
        ) {
            throw new \moodle_exception('partnerdisabled', 'auth_integracao');
        }
        $binding = self::authorization_binding($partner, $link->remotetoken);
        if ($expectedbinding !== null && !hash_equals($expectedbinding, $binding)) {
            throw new \moodle_exception('partnerdisabled', 'auth_integracao');
        }
        $localcpfmode = $partner->sourcecpf === field_catalogue::LOCAL_COLLECTION_MARKER;
        $localaffmode = $partner->sourceaffiliation === field_catalogue::LOCAL_COLLECTION_MARKER;

        if ($diagnostic !== null) {
            $diagnostic['stage'] = 'profile_validation';
        }

        $status = $remote['status'] ?? '';
        $originuser = $remote['username'] ?? '';

        if ($status === 'invalid_login') {
            throw new \moodle_exception('originloginrejected', 'auth_integracao');
        }
        if ($status === 'unconfirmed') {
            throw new \moodle_exception('originprofileincomplete', 'auth_integracao');
        }
        if ($status === 'suspended' || $status === 'not_in_cohort') {
            $code = $status === 'suspended' ? 'originsuspended' : 'originnotincohort';
            throw new \moodle_exception($code, 'auth_integracao');
        }
        if ($status !== 'ok') {
            throw new \moodle_exception('origininvalidresponse', 'auth_integracao');
        }
        $subject = $remote['subject'] ?? null;
        if (!is_int($subject) || $subject <= 0) {
            throw new \moodle_exception('origininvalidresponse', 'auth_integracao');
        }
        // Links survive a change of address because they stay bound to the address of the first pairing.
        $origin = $partnerid . ':' . (($partner->identityurl ?? null) ?: $partner->baseurl);
        $originkey = hash('sha256', 'auth_integracao:subject:v1:' . $origin . ':' . $subject);
        $legacykey = hash('sha256', $origin . ':' . $originuser);

        $email = \core_text::strtolower(trim($remote['email'] ?? ''));
        $firstname = clean_param($remote['firstname'] ?? '', PARAM_NOTAGS);
        $lastname = clean_param($remote['lastname'] ?? '', PARAM_NOTAGS);
        if (
            !validate_email($email) || \core_text::strlen($email) > 100
            || !trim($firstname) || !trim($lastname)
            || \core_text::strlen($firstname) > 100 || \core_text::strlen($lastname) > 100
            || $originuser === ''
        ) {
            throw new \moodle_exception('originprofileincomplete', 'auth_integracao');
        }

        $cpf = null;
        $lockedcpf = in_array($partner->sourcecpf, $remote['lockedfields'] ?? [], true);
        if (!$localcpfmode && !empty($partner->sourcecpf)) {
            $rawcpf = $remote['customfields'][$partner->sourcecpf ?? ''] ?? '';
            if ($diagnostic !== null) {
                $diagnostic['profile']['configured_cpf_field_present'] = array_key_exists(
                    $partner->sourcecpf ?? '',
                    $remote['customfields'] ?? [],
                );
            }
            $value = trim($rawcpf);
            $digits = preg_match('/\A[0-9]{11}\z/', $value);
            $formatted = preg_match('/\A[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2}\z/', $value);
            // The digits/mask restriction describes CPF notation; other identifier types are checked by their validator.
            $accepted = self::identifier_type($partner) !== 'br_cpf' || match ($partner->sourcecpfformat) {
                'digits' => $digits,
                'formatted' => $formatted,
                default => $digits || $formatted,
            };
            $cpf = $accepted ? self::normalise_identifier($value, self::identifier_type($partner)) : null;
            if (!$cpf) {
                throw new \moodle_exception('origincpfmissing', 'auth_integracao');
            }
        } else if ($localcpfmode && $diagnostic !== null) {
            $diagnostic['profile']['cpf_mode'] = 'local_collection';
        }

        $remoteaffiliation = (!$localaffmode && $partner->sourceaffiliation)
            ? ($remote['customfields'][$partner->sourceaffiliation] ?? '')
            : '';

        $account = (object) [
            'username' => clean_param($email, PARAM_USERNAME) === $email ? $email : 'partner_' . $originkey,
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $email,
        ];

        if ($diagnostic !== null) {
            $diagnostic['stage'] = 'local_account';
        }

        $factory = \core\lock\lock_config::get_lock_factory('auth_integracao');
        $lock = $factory->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('originunavailable', 'auth_integracao');
        }
        try {
            $current = self::available_partners()[$partnerid] ?? null;
            $link = connection::get($partnerid);
            if (
                !$current || $current->baseurl !== $partner->baseurl || empty($link->remotetoken)
                || !hash_equals($binding, self::authorization_binding($current, $link->remotetoken))
            ) {
                throw new \moodle_exception('partnerdisabled', 'auth_integracao');
            }
            try {
                return self::save_account(
                    $account,
                    $originkey,
                    $legacykey,
                    $cpf,
                    $lockedcpf,
                    $current,
                    $remoteaffiliation,
                    null,
                    $diagnostic,
                    $pending,
                    $confirmeduserid,
                    remoteprofile: $remote['customfields'] ?? [],
                    proofuserid: $proofuserid,
                    statusproof: $remote['statusproof'] ?? null,
                );
            } catch (\moodle_exception $error) {
                if ($error->errorcode === 'localaccountconfirmationrequired' && $pending !== null) {
                    $pending += [
                        'authorization' => $remote,
                        'partnerid' => $partnerid,
                        'baseurl' => $partner->baseurl,
                        'binding' => $binding,
                        'expires' => time() + 10 * MINSECS,
                    ];
                } else if ($error->errorcode === 'localcompletionrequired' && $pending !== null) {
                    $pending['binding'] = $binding;
                    $pending['confirmeduserid'] = $confirmeduserid;
                }
                if ($diagnostic === null) {
                    review::record($partnerid, $originkey, $error);
                }
                throw $error;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Complete a pending first-time sign-in after the user provides locally collected fields (CPF / affiliation).
     *
     * @param array $state Verified session state created during authorization.
     * @param string|null $submittedcpf CPF entered by the user when localcpf is enabled.
     * @param string|null $submittedaffiliation Affiliation chosen by the user when local selection is enabled.
     * @param array $completion Values declared for additional destination fields.
     * @return \stdClass Provisioned local Moodle user.
     */
    public static function complete_local_fields(
        array $state,
        ?string $submittedcpf,
        ?string $submittedaffiliation,
        array $completion = [],
    ): \stdClass {
        if (($state['expires'] ?? 0) < time() || !isset($state['legacykey'])) {
            throw new \moodle_exception('localcompletionexpired', 'auth_integracao');
        }
        $partnerid = (int) ($state['partnerid'] ?? 0);
        $partner = self::available_partners()[$partnerid] ?? null;
        if (!$partner || $partner->baseurl !== ($state['baseurl'] ?? '')) {
            throw new \moodle_exception('partnerdisabled', 'auth_integracao');
        }

        $cpf = $state['cpf'] ?? null;
        if (!empty($state['needscpf'])) {
            $cpf = self::normalise_identifier((string) $submittedcpf, self::identifier_type($partner));
            if (!$cpf) {
                throw new \moodle_exception('invalidlocalcpf', 'auth_integracao');
            }
        }

        $localaffoverride = null;
        if (!empty($state['needsaffiliation'])) {
            $localaffoverride = trim((string) $submittedaffiliation);
            if ($localaffoverride === '') {
                throw new \moodle_exception('invalidlocalaffiliation', 'auth_integracao');
            }
        }

        $account = (object) [
            'username' => $state['username'],
            'firstname' => $state['firstname'],
            'lastname' => $state['lastname'],
            'email' => $state['email'],
        ];

        $factory = \core\lock\lock_config::get_lock_factory('auth_integracao');
        $lock = $factory->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('originunavailable', 'auth_integracao');
        }
        try {
            $current = self::available_partners()[$partnerid] ?? null;
            $link = connection::get($partnerid);
            if (
                !$current || $current->baseurl !== $partner->baseurl || empty($link->remotetoken)
                || !hash_equals($state['binding'] ?? '', self::authorization_binding($current, $link->remotetoken))
            ) {
                throw new \moodle_exception('partnerdisabled', 'auth_integracao');
            }
            $diagnostic = null;
            $pending = null;
            return self::save_account(
                $account,
                $state['originkey'],
                $state['legacykey'],
                $cpf,
                !empty($state['lockedcpf']),
                $current,
                $state['remoteaffiliation'] ?? '',
                $localaffoverride,
                $diagnostic,
                $pending,
                confirmeduserid: empty($state['confirmeduserid']) ? null : (int) $state['confirmeduserid'],
                remoteprofile: $state['remoteprofile'] ?? [],
                completion: $completion,
                statusproof: $state['statusproof'] ?? null,
            );
        } catch (review_exception $error) {
            review::record($partnerid, $state['originkey'], $error);
            throw $error;
        } finally {
            $lock->release();
        }
    }

    /**
     * Create an account or refresh an account previously created by this plugin, preserving its user ID.
     *
     * @param \stdClass $account Desired local username and new profile.
     * @param string $originkey Stable hash identifying the verified partner account.
     * @param string $legacykey Previous username-based identity, for migration only.
     * @param string|null $cpf Validated 11-digit CPF from origin or local form, or null if awaiting local entry.
     * @param bool $lockedcpf Whether the origin protects this CPF field from user edits.
     * @param \stdClass $partner Partner configuration.
     * @param string $remoteaffiliation Affiliation returned by origin.
     * @param string|null $localaffoverride Affiliation chosen locally on first sign-in.
     * @param array|null $diagnostic Optional redacted report.
     * @param array|null $pending Output pending state when local completion is required.
     * @param int|null $confirmeduserid Local account proved through the local native login.
     * @param array $remoteprofile Additional authorised profile values.
     * @param array $completion Values supplied through local completion.
     * @param int|null $proofuserid Account being confirmed by an existing identity.
     * @param string|null $statusproof Opaque status proof issued by the origin.
     * @return \stdClass|null Complete Moodle account, or null after diagnostic checks.
     */
    private static function save_account(
        \stdClass $account,
        string $originkey,
        string $legacykey,
        ?string $cpf,
        bool $lockedcpf,
        \stdClass $partner,
        string $remoteaffiliation,
        ?string $localaffoverride,
        ?array &$diagnostic,
        ?array &$pending,
        ?int $confirmeduserid = null,
        array $remoteprofile = [],
        array $completion = [],
        ?int $proofuserid = null,
        ?string $statusproof = null,
    ): ?\stdClass {
        global $CFG, $DB;

        require_once($CFG->libdir . '/authlib.php');
        require_once($CFG->dirroot . '/user/lib.php');

        $resolution = account_resolver::resolve(
            $account,
            $originkey,
            $legacykey,
            $cpf,
            $lockedcpf,
            $partner,
            $diagnostic,
            $pending,
            $confirmeduserid,
            $remoteprofile,
            $proofuserid,
        );
        $link = $resolution->link ?: null;
        $user = $resolution->user ?: null;
        $conversion = $resolution->conversion;
        $cpf = $resolution->cpf;
        $cpffield = $resolution->cpffield;
        $deletedlink = $resolution->deletedlink ?: null;
        $profileconfig = $resolution->profileconfig;

        // Using an existing institutional identity as local proof must not create or update any account.
        if ($proofuserid !== null) {
            return get_complete_user_data('id', $proofuserid);
        }

        account_resolver::assert_no_collisions($account, $user, $diagnostic);

        $affiliation = affiliation_resolver::resolve($partner, $user, $remoteaffiliation, $localaffoverride, $diagnostic);
        $mapping = $affiliation->mapping;
        $affiliationdeclared = $affiliation->declared;
        $needsaffiliation = $affiliation->needs;
        $afffield = $affiliation->field;

        [$native, $custom, $profileprompts, $provenance] = profile_mapping::prepare(
            $profileconfig,
            $remoteprofile,
            $user ?: null,
            $completion,
            (int) $partner->id,
        );
        $needscpf = $cpffield !== null && $cpf === null;
        if (($needscpf || $needsaffiliation || $profileprompts) && $diagnostic === null) {
            $pending = [
                'partnerid' => (int) $partner->id,
                'baseurl' => $partner->baseurl,
                'originkey' => $originkey,
                'legacykey' => $legacykey,
                'lockedcpf' => $lockedcpf,
                'username' => $account->username,
                'firstname' => $account->firstname,
                'lastname' => $account->lastname,
                'email' => $account->email,
                'cpf' => $cpf,
                'remoteaffiliation' => $remoteaffiliation,
                'needscpf' => $needscpf,
                'identifiertype' => self::identifier_type($partner),
                'needsaffiliation' => $needsaffiliation,
                'profileprompts' => $profileprompts,
                'remoteprofile' => $remoteprofile,
                'conversion' => $conversion,
                'statusproof' => $statusproof,
                'affiliationoptions' => ($needsaffiliation && $afffield) ? affiliation_mapping::options($afffield) : [],
                'expires' => time() + 10 * MINSECS,
            ];
            throw new \moodle_exception('localcompletionrequired', 'auth_integracao');
        }

        $existingusercpf = $user && $cpffield ? (string) $DB->get_field('user_info_data', 'data', [
            'userid' => $user->id,
            'fieldid' => $cpffield->id,
        ]) : '';
        if ($cpffield && $cpf !== null && (!$user || $existingusercpf === '')) {
            self::ensure_unique_cpf($cpffield->id, $cpf, (int) ($user->id ?? 0), $diagnostic, self::identifier_type($partner));
        }

        if ($diagnostic !== null) {
            if ($needscpf || $needsaffiliation || $profileprompts) {
                $diagnostic['local_account'] = 'awaiting_local_completion';
            } else {
                $diagnostic['local_account'] = $user ? 'existing_partner_account' : 'ready_to_create';
            }
            $diagnostic['stage'] = 'complete';
            return null;
        }

        $formattedcpf = $cpf === null ? null : self::format_identifier($cpf, $partner);
        foreach ($native as $field => $value) {
            $account->{$field} = $value;
        }

        return account_writer::write(
            $account,
            $user,
            $link,
            $deletedlink,
            $conversion,
            $cpffield,
            $formattedcpf,
            $custom,
            $native,
            $mapping,
            $affiliationdeclared,
            $partner,
            $originkey,
            $statusproof,
            $provenance,
        );
    }

    /**
     * Locate candidates from the incoming account email or mapped legacy CPF.
     *
     * @param string $email Incoming account email.
     * @param \stdClass|null $cpffield Configured CPF field.
     * @param string|null $cpf Normalised source CPF.
     * @return int[] Candidate IDs.
     */
    public static function find_local_candidates(string $email, ?\stdClass $cpffield, ?string $cpf): array {
        global $CFG, $DB;
        $emailmatch = $DB->sql_equal('email', ':email', false);
        $candidates = array_map('intval', $DB->get_fieldset_select(
            'user',
            'id',
            "$emailmatch AND deleted = 0 AND mnethostid = :host",
            ['email' => $email, 'host' => $CFG->mnet_localhost_id],
        ));
        if ($cpffield && $cpf !== null) {
            $owner = identifier_index::owner((int) $cpffield->id, $cpf);
            if ($owner !== null) {
                $candidates[] = $owner;
            }
        }
        return array_values(array_unique($candidates));
    }

    /**
     * Reject duplicate CPF values across active users, regardless of punctuation formatting.
     *
     * @param int $fieldid ID of the mapped local custom field.
     * @param string $cpf Validated 11-digit CPF being provisioned.
     * @param int $excludeuserid User ID to exclude when updating the same user.
     * @param array|null $diagnostic Optional redacted report.
     * @param string $type Identifier type of the integration.
     */
    private static function ensure_unique_cpf(
        int $fieldid,
        string $cpf,
        int $excludeuserid,
        ?array &$diagnostic,
        string $type = 'br_cpf',
    ): void {
        $owner = identifier_index::owner($fieldid, $cpf);
        if ($owner !== null && $owner !== $excludeuserid) {
            if ($diagnostic !== null) {
                $diagnostic['local_account'] = 'cpf_already_exists';
            }
            throw account_resolver::conflict($excludeuserid ? (object) ['id' => $excludeuserid] : null, $owner);
        }
    }
}
