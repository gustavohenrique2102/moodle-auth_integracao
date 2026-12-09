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
 * Validate and resolve configurable profile field mappings.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Rules for configurable source and destination profile fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class profile_mapping {
    /**
     * Return compatible destination fields with local restrictions.
     *
     * @return array
     */
    public static function definitions(): array {
        global $DB;
        $fields = field_catalogue::definitions(null, true);
        foreach ($DB->get_records('user_info_field') as $field) {
            if (isset($fields[$field->id])) {
                $fields[$field->id]['required'] = (bool) $field->required;
                $fields[$field->id]['unique'] = (bool) $field->forceunique;
                $fields[$field->id]['maxlen'] = $field->datatype === 'text' ? (int) $field->param2 : 0;
                $fields[$field->id]['locked'] = (bool) $field->locked;
            }
        }
        return array_filter($fields, static fn(array $field): bool => in_array($field['type'], ['text', 'menu'], true));
    }

    /**
     * Validate a submitted rule against the current catalogues.
     *
     * @param array $input Submitted source, destination and fallback.
     * @param array $source Source definitions indexed by field ID.
     * @param array $target Destination definitions indexed by field ID.
     * @return array|null The canonical rule, or null to remove it.
     */
    public static function select_rule(array $input, array $source, array $target): ?array {
        $local = $target[(int) ($input['target'] ?? 0)] ?? null;
        $sourceid = (int) ($input['source'] ?? 0);
        $remote = $source[$sourceid] ?? null;
        $fallback = $input['fallback'] ?? '';
        $cpf = !empty($input['cpf']);
        if (
            !$local || !in_array($local['type'], ['text', 'menu'], true)
            || ($sourceid && (!$remote || $remote['type'] !== $local['type']))
            || !in_array($fallback, ['ignore', 'default', 'declare'], true)
            || ($fallback === 'ignore' && !empty($local['required']))
            || ($fallback === 'default' && ($cpf || !empty($local['unique'])))
            || ($cpf && ($local['type'] !== 'text' || (($local['maxlen'] ?? 0) > 0 && $local['maxlen'] < 11)))
            || ($cpf && !self::locked_cpf_target($local))
        ) {
            throw new \moodle_exception('mappinginvalid', 'auth_integracao');
        }
        if (!$sourceid && $fallback === 'ignore') {
            return null;
        }
        $default = $fallback === 'default' ? self::validate_value($local, (string) ($input['default'] ?? ''), false) : '';
        if ($fallback === 'default' && $default === null) {
            throw new \moodle_exception('mappinginvalid', 'auth_integracao');
        }
        $choices = $input['options'] ?? [];
        $options = [];
        if ($remote && $local['type'] === 'menu') {
            $options = field_catalogue::select_options(
                $choices + array_fill_keys(array_keys($remote['options']), 0),
                $remote['options'],
                $local['options'],
            );
        }
        $snapshot = array_flip(['id', 'shortname', 'type']);
        return [
            'target' => array_intersect_key($local, $snapshot),
            'source' => $remote ? array_intersect_key($remote, $snapshot) : null,
            'fallback' => $fallback,
            'default' => $default,
            'options' => $options,
            'cpf' => $cpf,
        ];
    }

    /**
     * Restrict identifiers to fields protected from direct profile editing.
     *
     * @param array $field Local field definition.
     * @return bool
     */
    private static function locked_cpf_target(array $field): bool {
        return $field['id'] > 0
            ? !empty($field['locked'])
            : field_catalogue::native_value_locked((int) $field['id'], 'integracao');
    }

    /**
     * Validate a value without silently truncating or rewriting user profile text.
     *
     * @param array $field Current target definition.
     * @param string $value Proposed value.
     * @param bool $cpf Use Brazilian CPF validation.
     * @return string|null Valid canonical value.
     */
    public static function validate_value(array $field, string $value, bool $cpf): ?string {
        $value = trim($value);
        if ($cpf) {
            $value = partner_login::normalise_cpf($value) ?? '';
        }
        if (
            $value === '' || $value !== clean_param($value, PARAM_NOTAGS)
            || (!empty($field['maxlen']) && \core_text::strlen($value) > $field['maxlen'])
            || ($field['type'] === 'menu' && !in_array($value, $field['options'], true))
        ) {
            return null;
        }
        return $value;
    }

    /**
     * Find the mapped or fallback value, leaving an existing valid value in place if the source is absent.
     *
     * @param array $rule Saved rule including its target definition.
     * @param array $remote Values disclosed by the source.
     * @param string $existing Current destination value.
     * @return string|null Value to write if available.
     */
    public static function resolve_value(array $rule, array $remote, string $existing): ?string {
        $target = $rule['target'];
        $mapped = self::mapped_value($rule, $remote);
        if ($mapped !== null) {
            return $mapped;
        }
        if (self::validate_value($target, $existing, $rule['cpf']) !== null) {
            return null;
        }
        return $rule['fallback'] === 'default' ? self::validate_value($target, $rule['default'], $rule['cpf']) : null;
    }

    /**
     * Resolve the authorised origin value independently of fallbacks.
     *
     * @param array $rule Saved rule including the current destination definition.
     * @param array $remote Values disclosed by the source.
     * @return string|null Canonical mapped value.
     */
    private static function mapped_value(array $rule, array $remote): ?string {
        $target = $rule['target'];
        $value = $remote[$rule['source']['shortname'] ?? ''] ?? '';
        if ($target['type'] === 'menu') {
            $value = array_column($rule['options'], 'target', 'source')[$value] ?? '';
        }
        return self::validate_value($target, $value, $rule['cpf']);
    }

    /**
     * Apply rules before saving accounts and identify fields requiring a user response.
     *
     * @param array $mapping Integration mapping.
     * @param array $remote Values disclosed by the source.
     * @param \stdClass|null $user Existing account.
     * @param array $completion Locally submitted values.
     * @param int|null $partnerid Integration whose provenance is available.
     * @return array Native changes, custom changes, requested fields and write provenance.
     */
    public static function prepare(
        array $mapping,
        array $remote,
        ?\stdClass $user,
        array $completion,
        ?int $partnerid = null,
    ): array {
        global $DB;
        $native = [];
        $custom = [];
        $prompts = [];
        $provenance = [];
        if (empty($mapping['profile'])) {
            return [$native, $custom, $prompts, $provenance];
        }
        $fields = self::definitions();
        foreach ($mapping['profile'] as $id => $rule) {
            $savedrule = $rule;
            $target = $fields[$id] ?? null;
            if (!$target || array_intersect_key($target, $rule['target']) != $rule['target']) {
                throw new \moodle_exception('mappingchanged', 'auth_integracao');
            }
            if ($rule['cpf'] && !self::locked_cpf_target($target)) {
                throw new \moodle_exception('mappingchanged', 'auth_integracao');
            }
            $rule['target'] = $target;
            $nativefield = field_catalogue::native_name((int) $id);
            $existing = $user ? ($nativefield ? ($user->{$nativefield} ?? '') : $DB->get_field('user_info_data', 'data', [
                'userid' => $user->id,
                'fieldid' => $id,
            ])) : '';
            $existing = (string) $existing;
            $validexisting = self::validate_value($target, $existing, $rule['cpf']) !== null;
            $value = self::mapped_value($rule, $remote);
            $method = 'remote';
            if (
                $value === null && $rule['fallback'] === 'declare' && (
                    !$validexisting || (
                        $user && $partnerid !== null
                        && profile_provenance::needs_declaration((int) $user->id, $partnerid, (int) $id, $existing)
                    )
                )
            ) {
                if (!array_key_exists($id, $completion)) {
                    $prompts[$id] = $target + ['name' => $target['label'], 'cpf' => $rule['cpf']];
                    continue;
                }
                $value = self::validate_value($target, (string) $completion[$id], $rule['cpf']);
                if ($value === null) {
                    throw new \moodle_exception('mappinginvalid', 'auth_integracao');
                }
                $method = 'declared';
            } else if ($value === null && !$validexisting && $rule['fallback'] === 'default') {
                $value = self::validate_value($target, $rule['default'], $rule['cpf']);
                $method = 'default';
            }
            if ($value === null) {
                if (!empty($target['required']) && !$validexisting) {
                    throw new \moodle_exception('mappinginvalid', 'auth_integracao');
                }
                continue;
            }
            if (!empty($target['unique']) || $rule['cpf']) {
                if (array_diff(self::unique_candidates((int) $id, $value, $rule['cpf']), [(int) ($user->id ?? 0)])) {
                    throw new \moodle_exception('accountreview', 'auth_integracao');
                }
            }
            if ($nativefield) {
                $native[$nativefield] = $value;
            } else {
                $custom['profile_field_' . $target['shortname']] = $value;
            }
            if ($partnerid !== null) {
                $provenance[$id] = profile_provenance::describe($savedrule, $method, $value);
            }
        }
        return [$native, $custom, $prompts, $provenance];
    }

    /**
     * Find local accounts with a matching unique field value.
     *
     * @param int $fieldid Destination field ID.
     * @param string $value Canonical value.
     * @param bool $cpf Compare canonical CPFs.
     * @return int[] Candidate IDs.
     */
    public static function unique_candidates(int $fieldid, string $value, bool $cpf): array {
        global $CFG, $DB;
        $candidates = [];
        $native = field_catalogue::native_name($fieldid);
        $conditions = ['host' => $CFG->mnet_localhost_id];
        $conditions['candidate'] = $value;
        $column = $native ?? 'd.data';
        $data = $DB->sql_compare_text($column, max(255, \core_text::strlen($value)));
        if ($cpf) {
            // Reduce the result set in SQL and retain PHP's exact canonical comparison below.
            foreach (['.', '-', ' ', '/', "\t", "\n", "\r", "\v"] as $i => $separator) {
                $key = 'separator' . $i;
                $data = "REPLACE($data, :$key, '')";
                $conditions[$key] = $separator;
            }
        }
        $values = $native
            ? $DB->get_recordset_select(
                'user',
                "deleted = 0 AND mnethostid = :host AND $data = :candidate",
                $conditions,
                '',
                "id AS userid, $native AS data",
            )
            : $DB->get_recordset_sql(
                "SELECT d.userid, d.data
                   FROM {user_info_data} d
                   JOIN {user} u ON u.id = d.userid
                  WHERE d.fieldid = :fieldid AND u.deleted = 0 AND u.mnethostid = :host AND $data = :candidate",
                ['fieldid' => $fieldid] + $conditions,
            );
        try {
            foreach ($values as $row) {
                $existing = $cpf ? partner_login::normalise_cpf((string) $row->data) : $row->data;
                if ($existing === $value) {
                    $candidates[] = (int) $row->userid;
                }
            }
        } finally {
            $values->close();
        }
        return $candidates;
    }

    /**
     * Find candidates based on trusted transport of a configured unique field.
     *
     * @param array $mapping Configurable profile mapping.
     * @param array $remote Values provided by the authorised source response.
     * @return int[]
     */
    public static function mapped_candidates(array $mapping, array $remote): array {
        if (empty($mapping['profile'])) {
            return [];
        }
        $targets = self::definitions();
        $matches = [];
        foreach ($mapping['profile'] as $id => $rule) {
            $target = $targets[$id] ?? null;
            if (!$target || (empty($target['unique']) && empty($rule['cpf'])) || !$rule['source']) {
                continue;
            }
            $rule['target'] = $target;
            $rule['fallback'] = 'ignore';
            $value = self::resolve_value($rule, $remote, '');
            if ($value !== null) {
                $matches = array_merge($matches, self::unique_candidates((int) $id, $value, (bool) $rule['cpf']));
            }
        }
        return $matches;
    }
}
