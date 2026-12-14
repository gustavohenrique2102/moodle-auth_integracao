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
 * Inspect profile field definitions and validate partner mappings, including local collection modes.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Inspect profile field definitions and validate partner mappings.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class field_catalogue {
    /** @var array<string, string> Supported mappings and their required Moodle custom field datatypes. */
    public const MAPPINGS = ['cpf' => 'text', 'affiliation' => 'menu'];

    /** @var string[] Profile field datatypes from add-on plugins that store plain text and map like text fields. */
    private const TEXT_DATATYPES = ['brcpf'];

    /** @var int Sentinel ID indicating that the origin does not collect this field and it will be filled locally. */
    public const LOCAL_COLLECTION_ID = -1;

    /** @var string Marker stored on partner summary columns when a field is collected locally at the destination. */
    public const LOCAL_COLLECTION_MARKER = '__local__';

    /** @var array<int, array{string, string, int}> Stable IDs and Moodle columns for eligible native profile fields. */
    private const NATIVE_FIELDS = [
        -101 => ['idnumber', 'text', 255],
        -102 => ['institution', 'text', 255],
        -103 => ['department', 'text', 255],
        -104 => ['city', 'text', 120],
        -105 => ['country', 'menu', 2],
    ];

    /**
     * Type used to match fields between platforms; add-on datatypes that store plain text match text fields.
     *
     * @param string $datatype Moodle custom profile field datatype.
     * @return string
     */
    public static function mapping_type(string $datatype): string {
        return in_array($datatype, self::TEXT_DATATYPES, true) ? 'text' : $datatype;
    }

    /**
     * Resolve a native field ID without allowing arbitrary Moodle user columns.
     *
     * @param int $id Catalogue field ID.
     * @return string|null Moodle user record property for eligible native fields.
     */
    public static function native_name(int $id): ?string {
        return self::NATIVE_FIELDS[$id][0] ?? null;
    }

    /**
     * Check a wire alias without conflating native and custom field names.
     *
     * @param string $alias Native alias or legacy custom field shortname.
     * @return bool
     */
    public static function is_profile_alias(string $alias): bool {
        if (str_starts_with($alias, 'native:')) {
            return in_array(substr($alias, strlen('native:')), array_column(self::NATIVE_FIELDS, 0), true);
        }
        return (bool) preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $alias);
    }

    /**
     * Determine if the origin authentication method forbids a user editing a native field.
     *
     * @param int $id Native field ID.
     * @param string $auth Authentication method from the origin user's database record.
     * @return bool
     */
    public static function native_value_locked(int $id, string $auth): bool {
        $field = self::native_name($id);
        return $field !== null && get_config('auth_' . $auth, 'field_lock_' . $field) === 'locked';
    }

    /**
     * Read profile field metadata without reading any user profile values.
     *
     * @param int[]|null $ids Selected fields, or null for local administration.
     * @param bool $includenative Whether to include eligible native profile fields.
     * @return array
     */
    public static function definitions(?array $ids = null, bool $includenative = false): array {
        global $DB;

        $customids = $ids === null ? null : array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
        $records = match (true) {
            $customids === null => $DB->get_records('user_info_field', [], 'shortname ASC, id ASC'),
            $customids !== [] => $DB->get_records_list('user_info_field', 'id', $customids, 'shortname ASC, id ASC'),
            default => [],
        };
        $fields = [];
        foreach ($records as $field) {
            $options = $field->datatype === 'menu' ? preg_split('/\r\n|\r|\n/', (string) $field->param1) : [];
            $fields[(int) $field->id] = [
                'id' => (int) $field->id,
                'label' => $field->name,
                'shortname' => $field->shortname,
                'type' => self::mapping_type($field->datatype),
                'options' => array_values(array_unique(array_filter($options, fn($option) => $option !== ''))),
            ];
        }
        if ($includenative) {
            foreach (self::NATIVE_FIELDS as $id => [$name, $type, $maxlen]) {
                if ($ids !== null && !in_array($id, $ids, true)) {
                    continue;
                }
                $fields[$id] = [
                    'id' => $id,
                    'label' => get_string($name),
                    'shortname' => 'native:' . $name,
                    'type' => $type,
                    'options' => $type === 'menu' ? array_keys(get_string_manager()->get_list_of_countries()) : [],
                    'required' => false,
                    'unique' => false,
                    'maxlen' => $maxlen,
                ];
            }
        }
        return $fields;
    }

    /**
     * Validate the source and local field selections, supporting local collection when the source omits a field.
     *
     * @param array $selections Submitted field IDs (may use LOCAL_COLLECTION_ID for source fields).
     * @param array $source Current source field definitions.
     * @param array $target Current local field definitions.
     * @param string $cpfformat Local identifier storage format.
     * @param string $identifiertype Identifier type of the integration.
     * @return array Structured result with keys 'fields', 'localcpf' and 'localaffiliation'.
     */
    public static function select_fields(
        array $selections,
        array $source,
        array $target,
        string $cpfformat = 'formatted',
        string $identifiertype = 'br_cpf',
    ): array {
        $fields = [];
        $localcpf = false;
        $localaffiliation = false;

        foreach (self::MAPPINGS as $purpose => $type) {
            $remoteid = (int) ($selections['source' . $purpose] ?? 0);
            $localid = (int) ($selections['target' . $purpose] ?? 0);
            if (!$remoteid && !$localid) {
                continue;
            }
            $local = $target[$localid] ?? null;
            if (($local['type'] ?? null) !== $type) {
                throw new \moodle_exception('mappinginvalid', 'auth_integracao');
            }
            $valid = $purpose === 'cpf'
                ? partner_login::target_cpf_field($local['shortname'], $cpfformat, $identifiertype)
                : affiliation_mapping::target_field($local['shortname']);
            if (!$valid || (int) $valid->id !== $localid) {
                throw new \moodle_exception('mappinginvalid', 'auth_integracao');
            }

            $fields['target' . $purpose] = array_intersect_key($local, array_flip(['id', 'shortname', 'type']));

            if ($remoteid === self::LOCAL_COLLECTION_ID) {
                if ($purpose === 'cpf') {
                    $localcpf = true;
                } else {
                    $localaffiliation = true;
                }
                continue;
            }

            $remote = $source[$remoteid] ?? null;
            // Any origin field can fill the identifier, whatever add-on stores it; a list is matched as a list.
            if (!$remote || ($type === 'menu' && $remote['type'] !== 'menu')) {
                throw new \moodle_exception('mappinginvalid', 'auth_integracao');
            }
            $fields['source' . $purpose] = array_intersect_key($remote, array_flip(['id', 'shortname', 'type']));
        }

        return [
            'fields' => $fields,
            'localcpf' => $localcpf,
            'localaffiliation' => $localaffiliation,
        ];
    }

    /**
     * Resolve the submitted option indexes against current definitions.
     *
     * @param array $choices Destination option indexes, with zero for unmapped.
     * @param array $source Source menu options.
     * @param array $target Local menu options.
     * @return array Canonical equivalences.
     */
    public static function select_options(array $choices, array $source, array $target): array {
        if (array_diff_key($source, $choices) || array_diff_key($choices, $source)) {
            throw new \moodle_exception('mappinginvalid', 'auth_integracao');
        }
        $rules = [];
        foreach ($choices as $index => $choice) {
            if (!$choice) {
                continue;
            }
            if (!isset($source[$index], $target[$choice - 1])) {
                throw new \moodle_exception('mappinginvalid', 'auth_integracao');
            }
            $rules[] = ['source' => $source[$index], 'target' => $target[$choice - 1]];
        }
        return $rules;
    }

    /**
     * Validate an optional default local affiliation when the origin does not collect affiliation.
     *
     * @param int $choice Selected index (1-based) or 0 for user selection on first sign-in.
     * @param array $targetoptions Local menu options.
     * @return string Selected target option, or empty string for user prompt on first sign-in.
     */
    public static function select_default_affiliation(int $choice, array $targetoptions): string {
        if ($choice === 0) {
            return '';
        }
        if (!isset($targetoptions[$choice - 1])) {
            throw new \moodle_exception('mappinginvalid', 'auth_integracao');
        }
        return $targetoptions[$choice - 1];
    }

    /**
     * Identify an obsolete selection or an option removed from either side.
     *
     * @param array $mapping Saved field and option selections.
     * @param array $source Current source catalogue.
     * @param array $target Current local definitions.
     * @param string $cpfformat Local identifier storage format.
     * @param string $identifiertype Identifier type of the integration.
     * @return bool
     */
    public static function needs_review(
        array $mapping,
        array $source,
        array $target,
        string $cpfformat = 'formatted',
        string $identifiertype = 'br_cpf',
    ): bool {
        foreach ($mapping['fields'] ?? [] as $key => $selected) {
            $current = (str_starts_with($key, 'source') ? $source : $target)[$selected['id']] ?? null;
            if (!$current || $current['shortname'] !== $selected['shortname'] || $current['type'] !== $selected['type']) {
                return true;
            }
            if (
                ($key === 'targetcpf' && !partner_login::target_cpf_field($current['shortname'], $cpfformat, $identifiertype))
                || ($key === 'targetaffiliation' && !affiliation_mapping::target_field($current['shortname']))
            ) {
                return true;
            }
        }
        if (!empty($mapping['localaffiliation']) && isset($mapping['fields']['targetaffiliation'])) {
            $targetfield = $target[$mapping['fields']['targetaffiliation']['id']] ?? null;
            $defaultval = $mapping['defaultaffiliation'] ?? '';
            if (!$targetfield || ($defaultval !== '' && !in_array($defaultval, $targetfield['options'], true))) {
                return true;
            }
        } else if (isset($mapping['fields']['sourceaffiliation'], $mapping['fields']['targetaffiliation'])) {
            $sourcefield = $source[$mapping['fields']['sourceaffiliation']['id']];
            $targetfield = $target[$mapping['fields']['targetaffiliation']['id']];
            foreach ($mapping['options'] ?? [] as $rule) {
                if (
                    !in_array($rule['source'], $sourcefield['options'], true)
                    || !in_array($rule['target'], $targetfield['options'], true)
                ) {
                    return true;
                }
            }
            if (array_diff($sourcefield['options'], array_column($mapping['options'] ?? [], 'source'))) {
                return true;
            }
        }
        return false;
    }
}
