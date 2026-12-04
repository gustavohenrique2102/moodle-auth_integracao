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
 * Best-effort sliding-window request limiter.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Count recent hits per bucket and key in the shared application cache.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rate_limiter {
    /**
     * Register one hit unless the key already used its allowance in the window.
     *
     * If the lock cannot be taken within a second the hit is allowed: this is abuse mitigation,
     * and a stuck lock must not lock every user out.
     *
     * @param string $bucket Counter family, for example "start_ip".
     * @param string $key Subject of the limit, for example an IP address.
     * @param int $limit Hits allowed inside the window; zero or less disables the limit.
     * @param int $window Window length in seconds.
     * @return bool True when the hit is allowed.
     */
    public static function hit(string $bucket, string $key, int $limit, int $window): bool {
        if ($limit <= 0) {
            return true;
        }
        $name = hash('sha256', $bucket . ':' . $key);
        $lock = \core\lock\lock_config::get_lock_factory('auth_integracao')->get_lock('ratelimit_' . $name, 1);
        if (!$lock) {
            return true;
        }
        try {
            $cache = \cache::make('auth_integracao', 'ratelimit');
            $now = time();
            $hits = $cache->get($name);
            $hits = is_array($hits) ? array_values(array_filter($hits, static fn($t) => $t > $now - $window)) : [];
            if (count($hits) >= $limit) {
                $cache->set($name, $hits);
                return false;
            }
            $hits[] = $now;
            $cache->set($name, $hits);
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Read a configured limit, falling back to a default.
     *
     * @param string $name Plugin configuration name.
     * @param int $default Default value.
     * @return int
     */
    public static function configured(string $name, int $default): int {
        $value = get_config('auth_integracao', $name);
        return $value === false || $value === null || $value === '' ? $default : (int) $value;
    }
}
