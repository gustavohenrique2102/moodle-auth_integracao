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

namespace auth_integracao\output;

use auth_integracao\local\institutional_actions;
use auth_integracao\local\review;
use moodle_url;
use tabobject;

/**
 * Tabs of one partnership: settings, each role of this Moodle, and the connection test.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class partner_tabs {
    /**
     * Builds the tab list; a role tab appears only when that direction is enabled.
     *
     * @param \stdClass $record Partner record.
     * @return tabobject[]
     */
    public static function tabs(\stdClass $record): array {
        $id = (int) $record->id;
        $partners = new moodle_url('/auth/integracao/partners.php');
        $tabs = [new tabobject('general', new moodle_url($partners, ['edit' => $id]), get_string('tabgeneral', 'auth_integracao'))];
        foreach (institutional_actions::sides($record) as $side) {
            $tabs[] = new tabobject(
                $side,
                new moodle_url('/auth/integracao/institutional.php', ['id' => $id, 'side' => $side]),
                get_string('tab' . $side, 'auth_integracao'),
            );
        }
        if (!empty($record->canquery)) {
            $waiting = review::count($id);
            $tabs[] = new tabobject(
                'accounts',
                new moodle_url('/auth/integracao/accounts.php', ['id' => $id]),
                get_string('tabaccounts', 'auth_integracao') . ($waiting ? " ($waiting)" : ''),
            );
            $tabs[] = new tabobject(
                'test',
                new moodle_url($partners, ['edit' => $id, 'test' => 1]),
                get_string('testpartner', 'auth_integracao'),
            );
        }
        return $tabs;
    }
}
