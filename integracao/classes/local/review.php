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

/**
 * Refused sign-ins of existing accounts, kept until an administrator settles them.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review {
    /** @var string Table of pending reviews. */
    private const TABLE = 'auth_integracao_review';

    /** @var int Seconds a refusal nobody repeated stays listed. */
    private const KEEP = 90 * DAYSECS;

    /** @var string[] Reason codes; each has a "reviewreason_" and a "reviewhelp_" string. */
    public const REASONS = [
        'identifierchanged',
        'otheroriginaccount',
        'severalaccounts',
        'accountconflict',
        'authmethod',
        'accountinactive',
        'movedmismatch',
        'other',
    ];

    /** @var string[] Reasons that an administrator can settle by linking the refused origin account. */
    public const RELINKABLE = ['otheroriginaccount', 'movedmismatch'];

    /**
     * Audit a refused sign-in and, when it involves a local account, list it for the administrator.
     *
     * @param int $partnerid Local integration.
     * @param string $originkey Hash of the origin account that tried to sign in.
     * @param \moodle_exception $error Refusal.
     */
    public static function record(int $partnerid, string $originkey, \moodle_exception $error): void {
        global $DB;

        if (!$error instanceof review_exception || !$error->userid) {
            return;
        }
        $previous = $DB->get_record(self::TABLE, ['partnerid' => $partnerid, 'originkey' => $originkey]);
        $record = (object) [
            'partnerid' => $partnerid,
            'originkey' => $originkey,
            'userid' => $error->userid,
            'otheruserid' => $error->otheruserid,
            'reason' => $error->reason,
            'attempts' => ($previous->attempts ?? 0) + 1,
            'timemodified' => time(),
        ];
        if ($previous) {
            $record->id = $previous->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $DB->insert_record(self::TABLE, $record);
        }
    }

    /**
     * Forget the refusals of an origin account that has just signed in.
     *
     * @param int $partnerid Local integration.
     * @param string $originkey Hash of the origin account.
     */
    public static function settle(int $partnerid, string $originkey): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['partnerid' => $partnerid, 'originkey' => $originkey]);
    }

    /**
     * Remove one entry from the list.
     *
     * @param int $partnerid Local integration.
     * @param int $id Review entry.
     */
    public static function dismiss(int $partnerid, int $id): void {
        global $DB;

        $DB->delete_records(self::TABLE, ['id' => $id, 'partnerid' => $partnerid]);
    }

    /**
     * Pending entries of an integration, most recent first.
     *
     * @param int $partnerid Local integration.
     * @param int $limit Most entries to return.
     * @return \stdClass[]
     */
    public static function pending(int $partnerid, int $limit = 100): array {
        global $DB;

        return $DB->get_records(self::TABLE, ['partnerid' => $partnerid], 'timemodified DESC, id DESC', '*', 0, $limit);
    }

    /**
     * Number of pending entries of an integration.
     *
     * @param int $partnerid Local integration.
     * @return int
     */
    public static function count(int $partnerid): int {
        global $DB;

        return $DB->count_records(self::TABLE, ['partnerid' => $partnerid]);
    }

    /**
     * Remove entries that nobody repeated for a long time.
     */
    public static function cleanup(): void {
        global $DB;

        $DB->delete_records_select(self::TABLE, 'timemodified < ?', [time() - self::KEEP]);
    }
}
