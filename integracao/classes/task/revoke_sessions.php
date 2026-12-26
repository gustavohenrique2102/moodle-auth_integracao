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

namespace auth_integracao\task;

use auth_integracao\local\integration_sessions;

/**
 * Retry session revocation after disconnecting an institutional integration.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class revoke_sessions extends \core\task\adhoc_task {
    /**
     * End the sessions captured before the connection was disabled.
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        integration_sessions::revoke_integration((int) $data->partnerid, (int) $data->cutoff, (int) ($data->before ?? time()));
    }
}
