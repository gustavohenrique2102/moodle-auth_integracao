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
 * Brazilian CPF validator.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local\identifier;

/**
 * Validate the two CPF check digits and store the number with or without punctuation.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class br_cpf implements validator {
    #[\Override]
    public function type(): string {
        return 'br_cpf';
    }

    #[\Override]
    public function normalise(string $value): ?string {
        $digits = str_replace(['.', '-', ' ', '/'], '', trim($value));
        if (!preg_match('/\A[0-9]{11}\z/', $digits)) {
            return null;
        }
        // Reject repeated-digit sequences such as 00000000000 or 11111111111.
        if (preg_match('/\A(\d)\1{10}\z/', $digits)) {
            return null;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($c = 0; $c < $t; $c++) {
                $sum += ((int) $digits[$c]) * (($t + 1) - $c);
            }
            $check = ((10 * $sum) % 11) % 10;
            if ((int) $digits[$t] !== $check) {
                return null;
            }
        }
        return $digits;
    }

    #[\Override]
    public function format(string $canonical, string $format): string {
        if ($format === 'formatted') {
            return substr($canonical, 0, 3) . '.'
                . substr($canonical, 3, 3) . '.'
                . substr($canonical, 6, 3) . '-'
                . substr($canonical, 9, 2);
        }
        return $canonical;
    }

    #[\Override]
    public function formats(): array {
        return ['digits', 'formatted'];
    }

    #[\Override]
    public function min_length(string $format): int {
        return $format === 'digits' ? 11 : 14;
    }
}
