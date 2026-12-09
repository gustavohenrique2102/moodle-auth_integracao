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
 * Unique index of personal identifiers stored in local profile fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Keep a hash of each user's canonical identifier so duplicates are found by key lookup, not by scanning users.
 *
 * Store a keyed digest of the canonical value.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class identifier_index {
    /** @var string Index table. */
    private const TABLE = 'auth_integracao_identindex';

    /**
     * Hash of a canonical identifier within one profile field.
     *
     * @param int $fieldid Local profile field.
     * @param string $canonical Canonical identifier.
     * @return string
     */
    public static function hash(int $fieldid, string $canonical): string {
        static $key = null;
        if ($key === null) {
            // Let Core initialise its key using the site's configured key-generation policy.
            if (!\core\encryption::key_exists()) {
                \core\encryption::encrypt('auth_integracao');
            }
            $sitekey = file_get_contents(\core\encryption::get_key_file());
            if ($sitekey === false || strlen($sitekey) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new \moodle_exception('encryption_nokey', 'error');
            }
            $key = hash_hmac('sha256', 'auth_integracao:identifier:v2', $sitekey, true);
        }
        return hash_hmac('sha256', "$fieldid:$canonical", $key);
    }

    /**
     * Set or clear the identifier a user holds in a field.
     *
     * A value already held by another user is left out of the index: the original holder keeps the key.
     *
     * @param int $fieldid Local profile field.
     * @param int $userid User holding the value.
     * @param string|null $canonical Canonical identifier, or null to clear.
     */
    public static function store(int $fieldid, int $userid, ?string $canonical): void {
        global $DB;

        $hash = $canonical === null ? null : self::hash($fieldid, $canonical);
        $current = $DB->get_record(self::TABLE, ['fieldid' => $fieldid, 'userid' => $userid]);
        if ($current && $current->hash === $hash) {
            return;
        }
        if ($current) {
            $DB->delete_records(self::TABLE, ['id' => $current->id]);
        }
        if ($hash !== null && !$DB->record_exists(self::TABLE, ['fieldid' => $fieldid, 'hash' => $hash])) {
            $DB->insert_record(self::TABLE, (object) ['fieldid' => $fieldid, 'userid' => $userid, 'hash' => $hash]);
        }
    }

    /**
     * Find the active user holding an identifier.
     *
     * @param int $fieldid Local profile field.
     * @param string $canonical Canonical identifier.
     * @return int|null User ID, or null when nobody holds it.
     */
    public static function owner(int $fieldid, string $canonical): ?int {
        global $DB;

        $id = $DB->get_field_sql(
            'SELECT i.userid
               FROM {' . self::TABLE . '} i
               JOIN {user} u ON u.id = i.userid AND u.deleted = 0
              WHERE i.fieldid = :fieldid AND i.hash = :hash',
            ['fieldid' => $fieldid, 'hash' => self::hash($fieldid, $canonical)],
        );
        return $id === false ? null : (int) $id;
    }

    /**
     * Refresh the index entries of one user for every integration with a local identifier field.
     *
     * @param int $userid User whose profile changed.
     */
    public static function sync_user(int $userid): void {
        global $DB;

        foreach (self::configured_fields() as $fieldid => $type) {
            $data = $DB->get_field('user_info_data', 'data', ['userid' => $userid, 'fieldid' => $fieldid]);
            $canonical = $data === false ? null : partner_login::normalise_identifier((string) $data, $type);
            self::store($fieldid, $userid, $canonical);
        }
    }

    /**
     * Remove every entry of a user.
     *
     * @param int $userid Deleted user.
     */
    public static function forget_user(int $userid): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['userid' => $userid]);
    }

    /**
     * Rebuild the whole index from profile data, repairing drift caused by writes outside the plugin.
     *
     * @return int Number of identifiers indexed.
     */
    public static function rebuild(): int {
        global $DB;

        // One transaction, so concurrent sign-ins keep reading the previous index until the new one is complete.
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABLE);
        $count = 0;
        foreach (self::configured_fields() as $fieldid => $type) {
            $rows = $DB->get_recordset_sql(
                'SELECT d.userid, d.data
                   FROM {user_info_data} d
                   JOIN {user} u ON u.id = d.userid AND u.deleted = 0
                  WHERE d.fieldid = :fieldid
               ORDER BY d.userid',
                ['fieldid' => $fieldid],
            );
            foreach ($rows as $row) {
                $canonical = partner_login::normalise_identifier((string) $row->data, $type);
                if ($canonical !== null) {
                    self::store($fieldid, (int) $row->userid, $canonical);
                    $count++;
                }
            }
            $rows->close();
        }
        $transaction->allow_commit();
        return $count;
    }

    /**
     * Index again soon, after an integration changed its identifier field or type.
     */
    public static function schedule_rebuild(): void {
        \core\task\manager::queue_adhoc_task(new \auth_integracao\task\index_identifiers(), true);
    }

    /**
     * Local profile fields used as identifiers, with the type of the first integration using each.
     *
     * @return array<int, string> Identifier type keyed by profile field ID.
     */
    private static function configured_fields(): array {
        global $DB;

        $fields = [];
        $partners = $DB->get_records_sql(
            'SELECT p.*, f.id AS fieldid
               FROM {auth_integracao_partner} p
               JOIN {user_info_field} f ON f.shortname = p.targetcpf AND f.datatype = :type
           ORDER BY p.id',
            ['type' => 'text'],
        );
        foreach ($partners as $partner) {
            $fields[(int) $partner->fieldid] ??= partner_login::identifier_type($partner);
        }
        return $fields;
    }
}
