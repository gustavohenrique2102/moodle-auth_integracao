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
 * Scheduled rotation of the credential held for each origin platform.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\task;

use auth_integracao\local\connection;
use auth_integracao\local\health;
use auth_integracao\local\institutional_client;

/**
 * Replace each origin credential that is older than the rotation interval.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rotate_credentials extends \core\task\scheduled_task {
    /** @var int Seconds after which a stored credential is replaced. */
    public const ROTATE_AFTER = 30 * DAYSECS;

    /** @var int Seconds before asking again an origin that does not support rotation. */
    public const UNSUPPORTED_RETRY = 7 * DAYSECS;

    /**
     * Return the localised scheduled task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskrotatecredentials', 'auth_integracao');
    }

    /**
     * Rotate every due credential.
     */
    public function execute(): void {
        global $DB;

        $now = time();
        $links = $DB->get_records_select(
            'auth_integracao_connection',
            'remotetoken IS NOT NULL AND profileenabled = 1 AND (remoterotated IS NULL OR remoterotated < :due)',
            ['due' => $now - self::ROTATE_AFTER],
        );
        $client = new institutional_client();
        foreach ($links as $link) {
            $partnerid = (int) $link->partnerid;
            if ($now < (int) get_config('auth_integracao', 'rotationretry_' . $partnerid)) {
                continue;
            }
            $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid, 'canquery' => 1]);
            if (!$partner) {
                continue;
            }
            try {
                $new = $client->rotate_token($partner, $link->remotetoken);
                if (connection::store_rotated_token($partnerid, $link->remotetoken, $new['token'])) {
                    unset_config('rotationretry_' . $partnerid, 'auth_integracao');
                    health::record($partnerid, true);
                    // Use the new token at once: the origin then stops accepting the previous one for rotation.
                    try {
                        $report = [];
                        $client->diagnose($partnerid, $report);
                    } catch (\moodle_exception $ignored) {
                        // Status checks and logins use the new token later anyway.
                        unset($ignored);
                    }
                }
            } catch (\moodle_exception $error) {
                if ($error->errorcode === 'connectionremoteaccess') {
                    // An origin running an older version has no rotation function and keeps its permanent token.
                    set_config('rotationretry_' . $partnerid, $now + self::UNSUPPORTED_RETRY, 'auth_integracao');
                    mtrace(get_string('taskrotationunsupported', 'auth_integracao'));
                } else {
                    health::record($partnerid, false);
                    mtrace(get_string('taskrotationfailed', 'auth_integracao'));
                }
            }
        }
    }
}
