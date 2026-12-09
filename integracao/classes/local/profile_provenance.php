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
 * Provenance of values stored by an institutional integration.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Track metadata needed to apply later rule changes.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class profile_provenance {
    /** @var string Profile provenance table. */
    private const TABLE = 'auth_integracao_field_state';

    /**
     * Describe a planned profile write without storing a duplicate of the value.
     *
     * @param array $rule Saved mapping rule.
     * @param string $method remote, default or declared.
     * @param string $value Canonical value written to the profile.
     * @return array
     */
    public static function describe(array $rule, string $method, string $value): array {
        return [
            'method' => $method,
            'rulehash' => hash('sha256', json_encode($rule, JSON_THROW_ON_ERROR)),
            'valueproof' => $method === 'default' ? \core\encryption::encrypt(hash('sha256', $value)) : null,
        ];
    }

    /**
     * Save provenance in the same transaction as the actual profile writes.
     *
     * @param int $userid Destination account.
     * @param int $partnerid Integration that performed the writes.
     * @param array $provenance Metadata keyed by native or custom field ID.
     */
    public static function record(int $userid, int $partnerid, array $provenance): void {
        global $DB;

        foreach ($provenance as $fieldid => $value) {
            $conditions = ['userid' => $userid, 'fieldid' => $fieldid];
            $record = (object) ($conditions + [
                'partnerid' => $partnerid,
                'method' => $value['method'],
                'rulehash' => $value['rulehash'],
                'valueproof' => $value['valueproof'],
                'pending' => 0,
                'notified' => 0,
                'nextattempt' => 0,
                'timemodified' => time(),
            ]);
            $id = $DB->get_field(self::TABLE, 'id', $conditions);
            if ($id) {
                $record->id = $id;
                $DB->update_record(self::TABLE, $record);
            } else {
                $DB->insert_record(self::TABLE, $record);
            }
        }
    }

    /**
     * Update pending metadata when changing the fallback, without editing user profiles.
     *
     * @param int $partnerid Integration whose rule changed.
     * @param int $fieldid Target field identifier.
     * @param array|null $previous Previous saved rule.
     * @param array|null $current New saved rule.
     */
    public static function change_rule(int $partnerid, int $fieldid, ?array $previous, ?array $current): void {
        global $DB;

        $before = $previous['fallback'] ?? null;
        $after = $current['fallback'] ?? null;
        if ($before === $after) {
            return;
        }
        $params = ['partnerid' => $partnerid, 'fieldid' => $fieldid, 'method' => 'default', 'time' => time()];
        $where = 'partnerid = :partnerid AND fieldid = :fieldid AND method = :method';
        if ($after === 'declare' && $before === 'default') {
            $DB->execute(
                'UPDATE {' . self::TABLE . "} SET pending = 1, notified = 0, nextattempt = 0, timemodified = :time WHERE $where",
                $params,
            );
        } else if ($after !== 'declare') {
            $DB->execute(
                'UPDATE {' . self::TABLE . '} SET pending = 0, notified = 0, nextattempt = 0, timemodified = :time'
                    . " WHERE $where AND pending = 1",
                $params,
            );
        }
    }

    /**
     * Check current profile data before sending a pending declaration notification.
     *
     * @param int $userid Destination account.
     * @param int $partnerid Integration whose provenance was marked pending.
     * @param int $fieldid Native or custom destination field ID.
     * @return bool
     */
    public static function has_current_default(int $userid, int $partnerid, int $fieldid): bool {
        global $DB;

        $native = field_catalogue::native_name($fieldid);
        $value = $native
            ? $DB->get_field('user', $native, ['id' => $userid, 'deleted' => 0])
            : $DB->get_field('user_info_data', 'data', ['userid' => $userid, 'fieldid' => $fieldid]);
        return is_string($value) && self::needs_declaration($userid, $partnerid, $fieldid, $value);
    }

    /**
     * Verify that the existing value was written as a default by this integration.
     *
     * @param int $userid Destination account.
     * @param int $partnerid Current integration.
     * @param int $fieldid Native or custom target field ID.
     * @param string $existing Value currently on the Moodle profile.
     * @return bool
     */
    public static function needs_declaration(int $userid, int $partnerid, int $fieldid, string $existing): bool {
        global $DB;

        $proof = $DB->get_field(self::TABLE, 'valueproof', [
            'userid' => $userid,
            'fieldid' => $fieldid,
            'partnerid' => $partnerid,
            'method' => 'default',
        ]);
        if (!$proof) {
            return false;
        }
        try {
            return hash_equals(\core\encryption::decrypt($proof), hash('sha256', $existing));
        } catch (\Exception) {
            // If the installation cannot verify an older proof, retain the current value.
            return false;
        }
    }
}
