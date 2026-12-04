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
 * Decide the local affiliation for an origin account.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Decide the local affiliation for an origin account.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class affiliation_resolver {
    /**
     * Decide the local affiliation value, or whether the user must choose one.
     *
     * @param \stdClass $partner Local integration settings.
     * @param \stdClass|null $user Matched local user, if any.
     * @param string $remoteaffiliation Affiliation value returned by the origin.
     * @param string|null $localaffoverride Value the user declared locally.
     * @param array|null $diagnostic Optional redacted report.
     * @return \stdClass With mapping, declared, needs and field.
     */
    public static function resolve(
        \stdClass $partner,
        ?\stdClass $user,
        string $remoteaffiliation,
        ?string $localaffoverride,
        ?array &$diagnostic,
    ): \stdClass {
        global $DB;

        // Resolve affiliation mapping or local affiliation rules.
        $localaffmode = ($partner->sourceaffiliation ?? '') === field_catalogue::LOCAL_COLLECTION_MARKER;
        $mapping = null;
        $affiliationdeclared = null;
        $needsaffiliation = false;
        $afffield = null;
        if ($partner->targetaffiliation) {
            $afffield = affiliation_mapping::target_field($partner->targetaffiliation);
            if (!$afffield) {
                if ($diagnostic !== null) {
                    $diagnostic['affiliation'] = 'invalid_configuration';
                }
                throw new \moodle_exception('invalidtargetaffiliation', 'auth_integracao');
            }
            if ($localaffmode) {
                $map = affiliation_mapping::parse($partner->affiliationmap ?? '');
                $defaultval = $map['*'] ?? null;
                if ($localaffoverride !== null) {
                    if (!affiliation_mapping::has_option($afffield, $localaffoverride)) {
                        throw new \moodle_exception('invalidlocalaffiliation', 'auth_integracao');
                    }
                    $mapping = ['field' => $afffield, 'value' => $localaffoverride];
                    $affiliationdeclared = true;
                } else if ($defaultval !== null && affiliation_mapping::has_option($afffield, $defaultval)) {
                    $mapping = ['field' => $afffield, 'value' => $defaultval];
                    $affiliationdeclared = false;
                    if ($diagnostic !== null) {
                        $diagnostic['affiliation'] = 'default_local';
                    }
                } else {
                    // Check if existing user already has an affiliation stored locally.
                    $existingaff = $user ? (string) $DB->get_field('user_info_data', 'data', [
                        'userid' => $user->id,
                        'fieldid' => $afffield->id,
                    ]) : '';
                    if ($existingaff !== '' && affiliation_mapping::has_option($afffield, $existingaff)) {
                        $mapping = ['field' => $afffield, 'value' => $existingaff];
                    } else {
                        $needsaffiliation = true;
                        if ($diagnostic !== null) {
                            $diagnostic['affiliation'] = 'local_selection_required';
                        }
                    }
                }
            } else if ($partner->sourceaffiliation) {
                $mapping = self::mapped_affiliation($partner, trim($remoteaffiliation), $diagnostic);
                if ($mapping !== null) {
                    $affiliationdeclared = false;
                }
                if ($mapping === null && !$user) {
                    throw new \moodle_exception('affiliationrequired', 'auth_integracao');
                }
            }
        }

        return (object) [
            'mapping' => $mapping,
            'declared' => $affiliationdeclared,
            'needs' => $needsaffiliation,
            'field' => $afffield,
        ];
    }

    /**
     * Resolve the source value against the current local menu.
     *
     * @param \stdClass $partner Configured partner.
     * @param string $sourcevalue Value returned by the verified source profile.
     * @param array|null $diagnostic Optional redacted report.
     * @return array|null Validated menu field and option, or null if mapping cannot be completed.
     */
    private static function mapped_affiliation(\stdClass $partner, string $sourcevalue, ?array &$diagnostic): ?array {
        $field = affiliation_mapping::target_field($partner->targetaffiliation ?? '');
        $map = affiliation_mapping::parse($partner->affiliationmap ?? '');
        $value = $map[$sourcevalue] ?? null;
        if (!$field || !$map || ($value !== null && !affiliation_mapping::has_option($field, $value))) {
            $status = 'invalid_configuration';
            $value = null;
        } else if ($sourcevalue === '') {
            $status = 'missing';
        } else {
            $status = $value === null ? 'unmapped' : 'mapped';
        }

        if ($diagnostic !== null) {
            $diagnostic['affiliation'] = $status;
        }
        return $value === null ? null : ['field' => $field, 'value' => $value];
    }
}
