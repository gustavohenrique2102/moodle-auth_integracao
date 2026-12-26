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

namespace auth_integracao\local;

/**
 * Site-wide limits of the plugin, with their defaults.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings {
    /** @var array<string, int> Setting name => default value. */
    public const DEFAULTS = [
        'startlimitip' => 300,
        'startlimitpartner' => 600,
        'maxpending' => 1000,
        'maxunconfirmed' => 24,
        'tokenlifetime' => 90,
    ];

    /** @var array<string, int> Sign-in limits of earlier versions, too low for an institution behind one address. */
    private const FORMER_LIMITS = ['startlimitip' => 10, 'startlimitpartner' => 60];

    /**
     * Current value of a setting.
     *
     * @param string $name Setting name.
     * @return int
     */
    public static function get(string $name): int {
        return rate_limiter::configured($name, self::DEFAULTS[$name]);
    }

    /**
     * Drop stored copies of the former defaults, so the site follows the current ones.
     */
    public static function release_former_limits(): void {
        foreach (self::FORMER_LIMITS as $name => $former) {
            if ((string) get_config('auth_integracao', $name) === (string) $former) {
                unset_config($name, 'auth_integracao');
            }
        }
    }
}
