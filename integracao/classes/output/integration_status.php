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

namespace auth_integracao\output;

use auth_integracao\local\connection;
use renderable;
use renderer_base;
use templatable;

/**
 * Header of the institutional page: partner name, the two platform URLs.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class integration_status implements renderable, templatable {
    /** @var \stdClass Page data. */
    private \stdClass $page;

    /**
     * Constructor.
     *
     * @param \stdClass $page Page data with the partner record.
     */
    public function __construct(\stdClass $page) {
        $this->page = $page;
    }

    /**
     * Exports the template context.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        global $CFG, $SITE;

        $local = [
            'name' => format_string($SITE->fullname, true, ['context' => \context_system::instance(), 'escape' => false]),
            'url' => $CFG->wwwroot,
            'local' => true,
        ];
        $partner = ['name' => $this->page->record->name, 'url' => $this->page->record->baseurl, 'local' => false];
        $issource = $this->page->side === 'source';
        return [
            'source' => $issource ? $local : $partner,
            'destination' => $issource ? $partner : $local,
            'paired' => $issource ? connection::is_published($this->page->link) : !empty($this->page->link->remotetoken),
        ];
    }
}
