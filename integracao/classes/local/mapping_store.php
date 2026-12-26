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
 * Store the field mapping, profile rules and published catalogue of an integration.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Store the field mapping, profile rules and published catalogue of an integration.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mapping_store {
    /**
     * Save validated field and equivalence selections and synchronise partner login columns.
     *
     * @param int $partnerid Local partner record.
     * @param string $catalogue Snapshot used to validate these selections.
     * @param string|null $previous Mapping present when the page was submitted.
     * @param array $mapping Field, local collection mode, default affiliation and option selections.
     */
    public static function save_mapping(int $partnerid, string $catalogue, ?string $previous, array $mapping): void {
        global $DB;

        connection::locked(function () use ($DB, $partnerid, $catalogue, $previous, $mapping): void {
            $partner = connection::require_direction($partnerid, 'canquery');
            $link = connection::get($partnerid);
            if (($link->remotecatalogue ?? null) !== $catalogue || ($link->fieldmapping ?? null) !== $previous) {
                throw new \moodle_exception('mappingchanged', 'auth_integracao');
            }
            $affiliationid = (int) ($mapping['fields']['targetaffiliation']['id'] ?? 0);
            $cpfid = (int) ($mapping['fields']['targetcpf']['id'] ?? 0);
            $profiletargets = array_keys($mapping['profile'] ?? []);
            if (
                !empty($partner->originfieldid)
                && in_array((int) $partner->originfieldid, [$affiliationid, ...$profiletargets], true)
            ) {
                throw new \moodle_exception('originprofileinvalid', 'auth_integracao');
            }
            if (array_intersect([$affiliationid, $cpfid], $profiletargets)) {
                throw new \moodle_exception('mappinginvalid', 'auth_integracao');
            }
            if (!empty($mapping['profilemode'])) {
                $originfield = partner_origin::target($partner);
                if (!$originfield) {
                    throw new \moodle_exception('originprofileinvalid', 'auth_integracao');
                }
                $covered = [$affiliationid, $cpfid, (int) $originfield->id, ...$profiletargets];
                $required = $DB->get_records_select(
                    'user_info_field',
                    'required = 1 AND locked = 0 AND visible > 0',
                    [],
                    'id',
                    'id, name',
                );
                foreach ($required as $field) {
                    if (!in_array((int) $field->id, $covered, true)) {
                        throw new \moodle_exception('profilemappingrequired', 'auth_integracao', '', $field->name);
                    }
                }
            }
            $previousrules = connection::decode($previous)['profile'] ?? [];
            $nextrules = $mapping['profile'] ?? [];
            foreach (array_unique(array_merge(array_keys($previousrules), array_keys($nextrules))) as $fieldid) {
                $oldrule = $previousrules[$fieldid] ?? null;
                $newrule = $nextrules[$fieldid] ?? null;
                if ($oldrule !== $newrule) {
                    profile_provenance::change_rule($partnerid, (int) $fieldid, $oldrule, $newrule);
                }
            }
            $link->fieldmapping = json_encode($mapping, JSON_THROW_ON_ERROR);
            connection::save($link);
            \auth_integracao\event\mapping_updated::raise($partnerid);

            $previousfield = $partner->targetcpf ?? null;
            self::sync_partner_mapping($partner, $mapping);
            $DB->update_record('auth_integracao_partner', $partner);
            if ($partner->targetcpf !== $previousfield && $partner->targetcpf !== null) {
                identifier_index::schedule_rebuild();
            }
        });
    }

    /**
     * Activate configurable profile rules for an integration without legacy mappings if desired.
     *
     * @param int $partnerid Integration ID.
     * @param string $catalogue Source catalogue revision.
     * @param string|null $previous Current mapping revision.
     */
    public static function enable_profile_mapping(int $partnerid, string $catalogue, ?string $previous): void {
        $mapping = connection::decode($previous);
        $mapping['profilemode'] = true;
        self::save_mapping($partnerid, $catalogue, $previous, $mapping);
    }

    /**
     * Save one configurable destination field rule without changing concurrent edits.
     *
     * @param int $partnerid Integration ID.
     * @param string $catalogue Source catalogue revision.
     * @param string|null $previous Current mapping revision.
     * @param int $targetid Destination field ID.
     * @param array|null $rule Canonical rule or null to remove.
     */
    public static function save_profile_rule(
        int $partnerid,
        string $catalogue,
        ?string $previous,
        int $targetid,
        ?array $rule,
    ): void {
        $partner = connection::require_direction($partnerid, 'canquery');
        $mapping = connection::decode($previous);
        if (
            $rule !== null && (
                $targetid === (int) ($partner->originfieldid ?? 0)
                || $targetid === (int) ($mapping['fields']['targetcpf']['id'] ?? 0)
                || $targetid === (int) ($mapping['fields']['targetaffiliation']['id'] ?? 0)
            )
        ) {
            throw new \moodle_exception('mappinginvalid', 'auth_integracao');
        }
        if ($rule === null) {
            unset($mapping['profile'][$targetid]);
        } else {
            $mapping['profile'][$targetid] = $rule;
        }
        self::save_mapping($partnerid, $catalogue, $previous, $mapping);
    }

    /**
     * Recover partner field settings saved by earlier versions in the institutional catalogue.
     */
    public static function migrate_partner_mappings(): void {
        global $DB;

        $sql = "SELECT p.*, c.fieldmapping
                  FROM {auth_integracao_partner} p
                  JOIN {auth_integracao_connection} c ON c.partnerid = p.id
                 WHERE c.fieldmapping IS NOT NULL";
        $partners = $DB->get_recordset_sql($sql);
        try {
            foreach ($partners as $partner) {
                $mapping = connection::decode($partner->fieldmapping);
                unset($partner->fieldmapping);
                self::sync_partner_mapping($partner, $mapping);
                $DB->update_record('auth_integracao_partner', $partner);
            }
        } finally {
            $partners->close();
        }
    }

    /**
     * Turn the dedicated affiliation mapping of earlier versions into an ordinary profile rule.
     *
     * The rule keeps the same field, origin field and equivalences. Values the origin does not send, or that have no
     * equivalence, are asked of the person, or take the saved default when one was configured.
     */
    public static function migrate_affiliation_rules(): void {
        global $DB;

        $links = $DB->get_recordset_select('auth_integracao_connection', 'fieldmapping IS NOT NULL');
        try {
            foreach ($links as $link) {
                $mapping = connection::decode($link->fieldmapping);
                $target = $mapping['fields']['targetaffiliation'] ?? null;
                if (!$target) {
                    continue;
                }
                $partner = $DB->get_record('auth_integracao_partner', ['id' => $link->partnerid]);
                $default = !empty($mapping['localaffiliation']) ? (string) ($mapping['defaultaffiliation'] ?? '') : '';
                $mapping['profile'][(int) $target['id']] ??= [
                    'target' => $target,
                    'source' => empty($mapping['localaffiliation']) ? ($mapping['fields']['sourceaffiliation'] ?? null) : null,
                    'fallback' => $default !== '' ? 'default' : 'declare',
                    'default' => $default,
                    'options' => empty($mapping['localaffiliation']) ? ($mapping['options'] ?? []) : [],
                    'cpf' => false,
                ];
                unset($mapping['fields']['targetaffiliation'], $mapping['fields']['sourceaffiliation']);
                $mapping['localaffiliation'] = false;
                $mapping['defaultaffiliation'] = '';
                $mapping['options'] = [];
                $mapping['profilemode'] = true;
                $link->fieldmapping = json_encode($mapping, JSON_THROW_ON_ERROR);
                $DB->set_field('auth_integracao_connection', 'fieldmapping', $link->fieldmapping, ['id' => $link->id]);
                if ($partner) {
                    self::sync_partner_mapping($partner, $mapping);
                    $DB->update_record('auth_integracao_partner', $partner);
                }
            }
        } finally {
            $links->close();
        }
    }

    /**
     * Keep the login configuration in sync with the catalogue mappings.
     *
     * @param \stdClass $partner Partner settings to update.
     * @param array $mapping Catalogue mapping.
     */
    private static function sync_partner_mapping(\stdClass $partner, array $mapping): void {
        $fields = $mapping['fields'] ?? [];
        $partner->targetcpf = $fields['targetcpf']['shortname'] ?? null;
        if (!empty($mapping['localcpf'])) {
            $partner->sourcecpf = field_catalogue::LOCAL_COLLECTION_MARKER;
        } else {
            $partner->sourcecpf = $fields['sourcecpf']['shortname'] ?? null;
        }

        $partner->targetaffiliation = $fields['targetaffiliation']['shortname'] ?? null;
        if (!empty($mapping['localaffiliation'])) {
            $partner->sourceaffiliation = field_catalogue::LOCAL_COLLECTION_MARKER;
            $defaultval = $mapping['defaultaffiliation'] ?? '';
            $partner->affiliationmap = $defaultval !== '' ? ('* => ' . $defaultval) : null;
        } else {
            $partner->sourceaffiliation = $fields['sourceaffiliation']['shortname'] ?? null;
            $lines = [];
            foreach ($mapping['options'] ?? [] as $rule) {
                $lines[] = $rule['source'] . ' => ' . $rule['target'];
            }
            $partner->affiliationmap = $lines ? implode("\n", $lines) : null;
        }
    }

    /**
     * Save a catalogue read with the current remote credential.
     *
     * @param int $partnerid Local partner record.
     * @param string $credential Encrypted credential present when the request started.
     * @param array $fields Validated metadata, keyed by ID.
     */
    public static function store_catalogue(int $partnerid, string $credential, array $fields): void {
        connection::locked(function () use ($partnerid, $credential, $fields): void {
            connection::require_direction($partnerid, 'canquery');
            $link = connection::get($partnerid);
            if (($link->remotetoken ?? null) !== $credential) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $link->remotecatalogue = json_encode($fields, JSON_THROW_ON_ERROR);
            connection::save($link);
        });
    }
}
