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
 * Audit event for a change in the integration used for login.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\event;

/**
 * Retain only the institution transition and native Moodle event metadata.
 *
 * @package auth_integracao
 * @copyright 2026 Gustavo Soares
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class origin_changed extends \core\event\base {
    /**
     * Declare the event as an update outside course participation.
     */
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    /**
     * Return the translated event name.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('eventoriginchanged', 'auth_integracao');
    }

    /**
     * Describe the transition with local identifiers only.
     *
     * @return string
     */
    public function get_description(): string {
        return "Institutional login changed from integration '{$this->other['fromintegrationid']}' "
            . "to '{$this->other['tointegrationid']}'.";
    }
}
