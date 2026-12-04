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
 * Tests for personal-identifier validators.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\identifier\br_cpf;
use auth_integracao\local\identifier\none;
use auth_integracao\local\identifier\registry;
use auth_integracao\local\partner_login;

/**
 * Test the validators, the registry and the legacy CPF entry point.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class identifier_test extends \advanced_testcase {
    /**
     * A CPF with wrong check digits or a repeated sequence is rejected.
     */
    public function test_br_cpf_rejects_invalid_check_digits(): void {
        $validator = new br_cpf();
        $this->assertSame('52998224725', $validator->normalise('529.982.247-25'));
        $this->assertNull($validator->normalise('529.982.247-26'));
        $this->assertNull($validator->normalise('11111111111'));
        $this->assertNull($validator->normalise('abc'));
    }

    /**
     * CPF storage formats and field lengths match the previous behaviour.
     */
    public function test_br_cpf_formats(): void {
        $validator = new br_cpf();
        $this->assertSame('529.982.247-25', $validator->format('52998224725', 'formatted'));
        $this->assertSame('52998224725', $validator->format('52998224725', 'digits'));
        $this->assertSame(14, $validator->min_length('formatted'));
        $this->assertSame(11, $validator->min_length('digits'));
    }

    /**
     * The opaque validator keeps the value as typed, trimmed, and refuses empty or oversized text.
     */
    public function test_none_keeps_value_trimmed(): void {
        $validator = new none();
        $this->assertSame('AB-123/9', $validator->normalise("  AB-123/9 \n"));
        $this->assertNull($validator->normalise('   '));
        $this->assertNull($validator->normalise(str_repeat('x', 101)));
        $this->assertSame('AB-123/9', $validator->format('AB-123/9', 'raw'));
    }

    /**
     * Unknown types are a programming error, known ones resolve and are listed for the admin menu.
     */
    public function test_registry_rejects_unknown_type(): void {
        $this->assertTrue(registry::exists('br_cpf'));
        $this->assertFalse(registry::exists('us_ssn'));
        $this->assertInstanceOf(none::class, registry::get('none'));
        $this->assertSame(['none', 'br_cpf'], array_keys(registry::options()));
        $this->expectException(\coding_exception::class);
        registry::get('us_ssn');
    }

    /**
     * The legacy entry point still validates CPFs, and the new one dispatches on the type.
     */
    public function test_partner_login_entry_points(): void {
        $this->assertSame('52998224725', partner_login::normalise_cpf('529.982.247-25'));
        $this->assertNull(partner_login::normalise_cpf('opaque-id'));
        $this->assertSame('opaque-id', partner_login::normalise_identifier('opaque-id', 'none'));
    }
}
