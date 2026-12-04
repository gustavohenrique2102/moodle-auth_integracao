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
 * Tests for the status external function's token transport.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\external\status;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Test that a status proof credential is never accepted from the query string.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[RunTestsInSeparateProcesses]
final class status_test extends \advanced_testcase {
    /**
     * A token sent only in the URL is rejected before any credential lookup.
     */
    public function test_rejects_token_in_query_string(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        if (!defined('WS_SERVER')) {
            define('WS_SERVER', true);
        }
        $_GET['wstoken'] = str_repeat('a', 32);
        unset($_POST['wstoken']);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('connectiondenied', 'auth_integracao'));
        status::execute(str_repeat('b', 64));
    }
}
