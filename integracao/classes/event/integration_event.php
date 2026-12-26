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

namespace auth_integracao\event;

/**
 * Base of the audit events: system context and local identifiers only, never profile values.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class integration_event extends \core\event\base {
    /** @var string Database operation: c, r, u or d. */
    protected const CRUD = 'u';

    /** @var string What happened, for the log description. */
    protected const SUMMARY = '';

    /**
     * Declare the event as an operation outside course participation.
     */
    protected function init(): void {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * Raise the event for an integration.
     *
     * @param int $partnerid Local integration.
     * @param array $other Further local identifiers, counts or codes.
     * @param int|null $userid Account the event is about.
     */
    public static function raise(int $partnerid, array $other = [], ?int $userid = null): void {
        $data = ['other' => ['integrationid' => $partnerid] + $other];
        if ($userid) {
            $data['relateduserid'] = $userid;
        }
        static::create($data)->trigger();
    }

    /**
     * Return the translated event name.
     *
     * @return string
     */
    public static function get_name(): string {
        $class = substr(static::class, strrpos(static::class, '\\') + 1);
        return get_string('event' . str_replace('_', '', $class), 'auth_integracao');
    }

    /**
     * Describe the event with local identifiers only.
     *
     * @return string
     */
    public function get_description(): string {
        $details = [];
        foreach ($this->other as $name => $value) {
            if ($name !== 'integrationid') {
                $details[] = $name . ': ' . (is_array($value) ? implode(', ', $value) : $value);
            }
        }
        return static::SUMMARY . " Integration '{$this->other['integrationid']}'"
            . ($this->relateduserid ? ", user '{$this->relateduserid}'" : '')
            . ($details ? ' (' . implode('; ', $details) . ').' : '.');
    }
}
