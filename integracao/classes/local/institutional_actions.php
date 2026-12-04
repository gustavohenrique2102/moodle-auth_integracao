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

use moodle_exception;

/**
 * Executes the actions posted by the institutional configuration page.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class institutional_actions {
    /**
     * Loads the data shown by the institutional page.
     *
     * @param int $id Partner id.
     * @param int $profiletarget Selected profile target id.
     * @param string $side Requested role of this Moodle: 'source' or 'destination'.
     * @return \stdClass
     */
    public static function page_data(int $id, int $profiletarget, string $side = ''): \stdClass {
        global $DB;

        $link = connection::get($id);
        $page = new \stdClass();
        $page->id = $id;
        $page->record = $DB->get_record('auth_integracao_partner', ['id' => $id], '*', MUST_EXIST);
        $page->side = self::resolve_side($page->record, $side);
        $page->url = new \moodle_url('/auth/integracao/institutional.php', array_filter(['id' => $id, 'side' => $page->side]));
        $page->link = $link;
        $page->localfields = field_catalogue::definitions(null, true);
        $page->catalogue = connection::decode($link->remotecatalogue ?? null);
        $page->mapping = connection::decode($link->fieldmapping ?? null);
        $page->publication = connection::decode($link->publication ?? null);
        $page->profiletargets = profile_mapping::definitions();
        $page->profiletarget = $profiletarget;
        $page->errormessage = null;
        $page->successmessage = null;
        $page->invitation = null;
        $page->requestcode = null;
        $page->action = '';
        return $page;
    }

    /**
     * Roles this Moodle plays in a partnership, in display order.
     *
     * @param \stdClass $record Partner record.
     * @return string[] 'source' when it publishes users, 'destination' when it consults the partner.
     */
    public static function sides(\stdClass $record): array {
        return array_keys(array_filter([
            'source' => !empty($record->allowquery),
            'destination' => !empty($record->canquery),
        ]));
    }

    /**
     * The requested role when it is enabled, otherwise the first enabled one.
     *
     * @param \stdClass $record Partner record.
     * @param string $requested Requested role.
     * @return string Role, or '' when no direction is enabled.
     */
    public static function resolve_side(\stdClass $record, string $requested): string {
        $sides = self::sides($record);
        return in_array($requested, $sides, true) ? $requested : ($sides[0] ?? '');
    }

    /**
     * Runs one posted action for a partner.
     *
     * @param int $id Partner id.
     * @param string $action Action name.
     * @param int $profiletarget Selected profile target id.
     * @return array{invitation: ?string, requestcode: ?string} Codes to display after the action.
     */
    public static function run(int $id, string $action, int $profiletarget): array {
        global $DB;

        $record = $DB->get_record('auth_integracao_partner', ['id' => $id], '*', MUST_EXIST);
        $localfields = field_catalogue::definitions(null, true);
        $link = connection::get($id);
        $catalogue = connection::decode($link->remotecatalogue ?? null);
        $mapping = connection::decode($link->fieldmapping ?? null);
        $profiletargets = profile_mapping::definitions();
        $profilerevision = static function (int $targetid) use ($profiletargets): string {
            return self::profile_revision($profiletargets, $targetid);
        };
        $currentselection = [];
        foreach ($mapping['fields'] ?? [] as $key => $field) {
            $currentselection[$key] = (int) $field['id'];
        }
        if (!empty($mapping['localcpf'])) {
            $currentselection['sourcecpf'] = field_catalogue::LOCAL_COLLECTION_ID;
        }
        if (!empty($mapping['localaffiliation'])) {
            $currentselection['sourceaffiliation'] = field_catalogue::LOCAL_COLLECTION_ID;
        }
        $invitation = null;
        $requestcode = null;

        switch ($action) {
            case 'enablerest':
                connection::enable_origin_rest($id);
                break;

            case 'publication':
                // An empty autocomplete posts a placeholder string instead of an array.
                $submitted = data_submitted() ?: new \stdClass();
                $list = static fn(mixed $value): array => is_array($value) ? clean_param_array($value, PARAM_INT) : [];
                connection::save_publication($id, $list($submitted->fields ?? []), $list($submitted->cohorts ?? []));
                break;

            case 'request':
                $requestcode = institutional_client::encode(pairing::create_pairing_request($id));
                break;

            case 'issue':
                $req = institutional_client::decode_request(required_param('requestcode', PARAM_RAW_TRIMMED));
                $invitation = institutional_client::encode(pairing::issue($id, $req));
                break;

            case 'revoke':
                connection::revoke($id);
                break;

            case 'pair':
                institutional_client::pair($id, required_param('invitation', PARAM_RAW_TRIMMED));
                break;

            case 'disconnect':
                connection::disconnect($id);
                break;

            case 'refresh':
                institutional_client::refresh($id);
                break;

            case 'profilerule':
            case 'profilemode':
                if (
                    !isset($link->remotecatalogue)
                    || !hash_equals(
                        hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null])),
                        required_param('catalogue', PARAM_ALPHANUM),
                    )
                ) {
                    throw new moodle_exception('mappingchanged', 'auth_integracao');
                }
                if ($action === 'profilemode') {
                    mapping_store::enable_profile_mapping($id, $link->remotecatalogue, $link->fieldmapping ?? null);
                    break;
                }

                $sourceid = optional_param('profilesource', 0, PARAM_INT);
                if (!hash_equals($profilerevision($profiletarget), required_param('profilerevision', PARAM_ALPHANUM))) {
                    throw new moodle_exception('mappingchanged', 'auth_integracao');
                }
                // Option indexes belong to the previously displayed menus only.
                $options = $sourceid === optional_param('profileoptionssource', 0, PARAM_INT)
                    ? optional_param_array('profileoptions', [], PARAM_INT)
                    : [];
                $default = optional_param('profiledefault', '', PARAM_RAW);
                $target = $profiletargets[$profiletarget] ?? [];
                if (($target['type'] ?? '') === 'menu') {
                    $index = optional_param('profiledefault', 0, PARAM_INT);
                    if ($index && !isset($target['options'][$index - 1])) {
                        throw new moodle_exception('mappinginvalid', 'auth_integracao');
                    }
                    $default = $target['options'][$index - 1] ?? '';
                }
                $rule = profile_mapping::select_rule([
                    'target' => $profiletarget,
                    'source' => $sourceid,
                    'fallback' => required_param('profilefallback', PARAM_ALPHA),
                    'default' => $default,
                    'options' => $options,
                    'cpf' => optional_param('profilecpf', 0, PARAM_BOOL),
                ], $catalogue, $profiletargets);
                mapping_store::save_profile_rule($id, $link->remotecatalogue, $link->fieldmapping ?? null, $profiletarget, $rule);
                break;

            case 'mapping':
                if (
                    !isset($link->remotecatalogue)
                    || !hash_equals(
                        hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null])),
                        required_param('catalogue', PARAM_ALPHANUM),
                    )
                ) {
                    throw new moodle_exception('mappingchanged', 'auth_integracao');
                }
                mapping_store::save_mapping(
                    $id,
                    $link->remotecatalogue,
                    $link->fieldmapping ?? null,
                    self::table_mapping($record, $catalogue, $mapping, $localfields, $profiletargets, [
                        'identifiersource' => optional_param('identifiersource', 0, PARAM_INT),
                        'identifiertarget' => optional_param('identifiertarget', 0, PARAM_INT),
                        'affiliationsource' => optional_param('affiliationsource', 0, PARAM_INT),
                        'affiliationtarget' => optional_param('affiliationtarget', 0, PARAM_INT),
                        'rowsource' => optional_param_array('rowsource', [], PARAM_INT),
                        'rowfallback' => optional_param_array('rowfallback', [], PARAM_ALPHA),
                        'rowdefault' => optional_param_array('rowdefault', [], PARAM_RAW),
                    ]),
                );
                break;

            case 'fields':
            case 'options':
                if (
                    !isset($link->remotecatalogue)
                    || !hash_equals(
                        hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null])),
                        required_param('catalogue', PARAM_ALPHANUM),
                    )
                ) {
                    throw new moodle_exception('mappingchanged', 'auth_integracao');
                }

                $submittedselection = $action === 'fields'
                    ? optional_param_array('selection', [], PARAM_INT)
                    : $currentselection;
                $parsed = field_catalogue::select_fields(
                    $submittedselection,
                    $catalogue,
                    $localfields,
                    $record->targetcpfformat,
                    $record->identifiertype ?? 'br_cpf',
                );
                $fields = $parsed['fields'];
                $localcpf = $parsed['localcpf'];
                $localaffiliation = $parsed['localaffiliation'];

                $sourcematch = ($fields['sourceaffiliation']['id'] ?? null) ===
                    ($mapping['fields']['sourceaffiliation']['id'] ?? null)
                    && $localaffiliation === !empty($mapping['localaffiliation']);
                $targetmatch = ($fields['targetaffiliation']['id'] ?? null) ===
                    ($mapping['fields']['targetaffiliation']['id'] ?? null);

                $rules = ($sourcematch && $targetmatch && !$localaffiliation) ? ($mapping['options'] ?? []) : [];
                $defaultaffiliation = ($sourcematch && $targetmatch && $localaffiliation)
                    ? ($mapping['defaultaffiliation'] ?? '')
                    : '';

                if ($action === 'options') {
                    $targetoptions = $localfields[$fields['targetaffiliation']['id'] ?? 0]['options'] ?? [];
                    if ($localaffiliation) {
                        $snapshot = hash('sha256', serialize([$mapping['fields'] ?? [], 'local', $targetoptions]));
                        if (!hash_equals($snapshot, required_param('snapshot', PARAM_ALPHANUM))) {
                            throw new moodle_exception('mappingchanged', 'auth_integracao');
                        }
                        $defaultaffiliation = field_catalogue::select_default_affiliation(
                            optional_param('defaultaffiliation', 0, PARAM_INT),
                            $targetoptions,
                        );
                    } else {
                        $sourceoptions = $catalogue[$fields['sourceaffiliation']['id'] ?? 0]['options'] ?? [];
                        $snapshot = hash('sha256', serialize([$mapping['fields'] ?? [], $sourceoptions, $targetoptions]));
                        if (!hash_equals($snapshot, required_param('snapshot', PARAM_ALPHANUM))) {
                            throw new moodle_exception('mappingchanged', 'auth_integracao');
                        }
                        $rules = field_catalogue::select_options(
                            optional_param_array('options', [], PARAM_INT),
                            $sourceoptions,
                            $targetoptions,
                        );
                    }
                }

                mapping_store::save_mapping(
                    $id,
                    $link->remotecatalogue,
                    $link->fieldmapping ?? null,
                    [
                        'fields' => $fields,
                        'localcpf' => $localcpf,
                        'localaffiliation' => $localaffiliation,
                        'defaultaffiliation' => $defaultaffiliation,
                        'options' => $rules,
                    ] + array_intersect_key($mapping, array_flip(['profile', 'profilemode'])),
                );
                break;

            default:
                throw new moodle_exception('connectiondenied', 'auth_integracao');
        }

        return ['invitation' => $invitation, 'requestcode' => $requestcode];
    }

    /**
     * Builds a complete mapping from the single equivalence table.
     *
     * The identifier and affiliation rows keep their dedicated storage; every other destination field becomes a
     * profile rule. Saved menu equivalences survive while the chosen origin field stays the same.
     *
     * @param \stdClass $record Partner record.
     * @param array $catalogue Fields published by the origin.
     * @param array $mapping Mapping currently stored.
     * @param array $localfields Local field definitions.
     * @param array $profiletargets Destination fields that accept profile rules.
     * @param array $input Submitted table values.
     * @return array Mapping ready for {@see mapping_store::save_mapping()}.
     */
    public static function table_mapping(
        \stdClass $record,
        array $catalogue,
        array $mapping,
        array $localfields,
        array $profiletargets,
        array $input,
    ): array {
        foreach (['identifier' => 'cpf', 'affiliation' => 'affiliation'] as $row => $purpose) {
            $source = (int) $input[$row . 'source'];
            $target = (int) $input[$row . 'target'];
            if ($source && !$target) {
                throw new moodle_exception($row . 'targetmissing', 'auth_integracao');
            }
            if ($target && !$source) {
                throw new moodle_exception($row . 'sourcemissing', 'auth_integracao');
            }
        }
        $parsed = field_catalogue::select_fields(
            [
                'sourcecpf' => (int) $input['identifiersource'],
                'targetcpf' => (int) $input['identifiertarget'],
                'sourceaffiliation' => (int) $input['affiliationsource'],
                'targetaffiliation' => (int) $input['affiliationtarget'],
            ],
            $catalogue,
            $localfields,
            $record->targetcpfformat,
            $record->identifiertype ?? 'br_cpf',
        );
        $fields = $parsed['fields'];
        $sameaffiliation = ($fields['sourceaffiliation']['id'] ?? null) === ($mapping['fields']['sourceaffiliation']['id'] ?? null)
            && ($fields['targetaffiliation']['id'] ?? null) === ($mapping['fields']['targetaffiliation']['id'] ?? null)
            && $parsed['localaffiliation'] === !empty($mapping['localaffiliation']);

        $rules = [];
        $previous = $mapping['profile'] ?? [];
        $reserved = [
            (int) ($fields['targetcpf']['id'] ?? 0),
            (int) ($fields['targetaffiliation']['id'] ?? 0),
            (int) ($record->originfieldid ?? 0),
        ];
        foreach ($profiletargets as $targetid => $target) {
            if (in_array((int) $targetid, $reserved, true)) {
                continue;
            }
            $sourceid = (int) ($input['rowsource'][$targetid] ?? 0);
            $fallback = (string) ($input['rowfallback'][$targetid] ?? 'ignore');
            $default = trim((string) ($input['rowdefault'][$targetid] ?? ''));
            if ($target['type'] === 'menu') {
                $index = (int) $default;
                $default = $index > 0 ? ($target['options'][$index - 1] ?? "\0") : '';
            }
            $old = $previous[$targetid] ?? null;
            try {
                $rule = profile_mapping::select_rule([
                    'target' => $targetid,
                    'source' => $sourceid,
                    'fallback' => $fallback,
                    'default' => $default,
                    'options' => [],
                    'cpf' => !empty($old['cpf']),
                ], $catalogue, $profiletargets);
            } catch (moodle_exception $error) {
                throw new moodle_exception('mappingrowinvalid', 'auth_integracao', '', $target['label']);
            }
            if ($rule === null) {
                continue;
            }
            if ($old && $rule['source'] !== null && ($old['source']['id'] ?? null) === $rule['source']['id']) {
                $sourceoptions = $catalogue[$sourceid]['options'] ?? [];
                $rule['options'] = array_values(array_filter(
                    $old['options'] ?? [],
                    static fn(array $pair): bool => in_array($pair['source'], $sourceoptions, true)
                        && in_array($pair['target'], $target['options'], true),
                ));
            }
            $rules[$targetid] = $rule;
        }

        $identifierset = isset($fields['targetcpf']);
        if ($rules || !$identifierset || !empty($mapping['profilemode'])) {
            if (!partner_origin::target($record)) {
                throw new moodle_exception('mappingoriginrequired', 'auth_integracao');
            }
        }
        return [
            'fields' => $fields,
            'localcpf' => $parsed['localcpf'],
            'localaffiliation' => $parsed['localaffiliation'],
            'defaultaffiliation' => $sameaffiliation && $parsed['localaffiliation'] ? ($mapping['defaultaffiliation'] ?? '') : '',
            'options' => $sameaffiliation && !$parsed['localaffiliation'] ? ($mapping['options'] ?? []) : [],
            'profile' => $rules,
            'profilemode' => $rules || !$identifierset || !empty($mapping['profilemode']),
        ];
    }

    /**
     * Revision hash of a profile target definition, used to detect concurrent changes.
     *
     * @param array $profiletargets Target definitions.
     * @param int $targetid Target id.
     * @return string
     */
    public static function profile_revision(array $profiletargets, int $targetid): string {
        return hash('sha256', serialize($profiletargets[$targetid] ?? null));
    }

    /**
     * Success message string identifier for an action, or null when a code is shown instead.
     *
     * @param string $action Action name.
     * @return string|null
     */
    public static function success_string(string $action): ?string {
        if (in_array($action, ['issue', 'request'], true)) {
            return null;
        }
        return match ($action) {
            'enablerest' => 'connectionrestenabled',
            'refresh' => 'institutionalcatalogueready',
            default => 'institutionalsaved',
        };
    }

    /**
     * Converts an exception into a message safe for the administrator.
     *
     * @param moodle_exception $error Exception raised by an action.
     * @param string $action Action name, for the server log.
     * @return string
     */
    public static function error_message(moodle_exception $error, string $action): string {
        if ($error->module === 'auth_integracao') {
            $param = match ($error->errorcode) {
                'connectionnetwork', 'connectionhttpstatus' => (int) $error->a,
                'profilemappingrequired', 'mappingrowinvalid' => (string) $error->a,
                default => null,
            };
            return get_string($error->errorcode, 'auth_integracao', $param);
        }
        $localcode = clean_param($error->module . ':' . $error->errorcode, PARAM_NOTAGS);
        // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative -- Keep diagnostics in server log.
        error_log("[auth_integracao] local_error action=$action code=$localcode");
        return get_string('connectionlocal', 'auth_integracao', s($localcode));
    }
}
