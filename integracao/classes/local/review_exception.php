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
 * Refusal of a sign-in that an administrator has to look at, with the local accounts involved.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class review_exception extends \moodle_exception {
    /** @var string Reason code, one of the review::REASONS. */
    public readonly string $reason;

    /** @var int|null Local account the sign-in would use. */
    public readonly ?int $userid;

    /** @var int|null Another local account in conflict with it. */
    public readonly ?int $otheruserid;

    /**
     * Constructor.
     *
     * @param string $reason Reason code.
     * @param int|null $userid Local account the sign-in would use.
     * @param int|null $otheruserid Another local account in conflict with it.
     */
    public function __construct(string $reason, ?int $userid = null, ?int $otheruserid = null) {
        $this->reason = $reason;
        $this->userid = $userid;
        $this->otheruserid = $otheruserid;
        parent::__construct('accountreview', 'auth_integracao');
    }
}
