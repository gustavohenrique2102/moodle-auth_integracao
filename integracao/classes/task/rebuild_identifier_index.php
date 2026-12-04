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
 * Daily repair of the identifier index.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\task;

use auth_integracao\local\identifier_index;

/**
 * Rebuild the identifier index from profile data to catch writes that raised no user event.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rebuild_identifier_index extends \core\task\scheduled_task {
    /**
     * Return the localised scheduled task name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('taskrebuildidentifierindex', 'auth_integracao');
    }

    /**
     * Rebuild the index.
     */
    public function execute(): void {
        mtrace('Identifiers indexed: ' . identifier_index::rebuild());
    }
}
