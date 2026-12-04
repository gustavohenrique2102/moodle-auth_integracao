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
 * Opaque identifier: any non-empty text, kept as typed.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local\identifier;

/**
 * Accept a trimmed value of up to 100 characters without checking its structure.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class none implements validator {
    #[\Override]
    public function type(): string {
        return 'none';
    }

    #[\Override]
    public function normalise(string $value): ?string {
        $value = trim($value);
        return $value === '' || \core_text::strlen($value) > 100 ? null : $value;
    }

    #[\Override]
    public function format(string $canonical, string $format): string {
        return $canonical;
    }

    #[\Override]
    public function formats(): array {
        return ['raw'];
    }

    #[\Override]
    public function min_length(string $format): int {
        return 1;
    }
}
