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
 * Contract for personal-identifier validators.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local\identifier;

/**
 * Validate, canonicalise and format one kind of national or institutional identifier.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface validator {
    /**
     * Stable code stored on each integration.
     *
     * @return string
     */
    public function type(): string;

    /**
     * Validate a value and return its canonical form.
     *
     * @param string $value Raw value in any accepted notation.
     * @return string|null Canonical value, or null when invalid.
     */
    public function normalise(string $value): ?string;

    /**
     * Render a canonical value for storage.
     *
     * @param string $canonical Value returned by normalise().
     * @param string $format One of formats().
     * @return string
     */
    public function format(string $canonical, string $format): string;

    /**
     * Storage formats this validator can write.
     *
     * @return string[]
     */
    public function formats(): array;

    /**
     * Minimum length a local text field needs to hold a formatted value.
     *
     * @param string $format One of formats().
     * @return int
     */
    public function min_length(string $format): int;
}
