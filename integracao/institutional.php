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
 * Configure unidirectional PKCE pairing, publication, source field discovery and equivalences.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_integracao\local\institutional_actions;
use auth_integracao\output\partner_tabs;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$side = optional_param('side', '', PARAM_ALPHA);
admin_externalpage_setup(
    'authsettingintegracao',
    '',
    array_filter(['id' => $id, 'side' => $side]),
    new moodle_url('/auth/integracao/institutional.php'),
);
$PAGE->set_cacheable(false);

$partnersurl = new moodle_url('/auth/integracao/partners.php');
$profiletarget = optional_param('profiletarget', 0, PARAM_INT);

$outcome = [];
if (data_submitted()) {
    require_sesskey();
    $outcome['action'] = required_param('action', PARAM_ALPHA);
    if (in_array($outcome['action'], ['revoke', 'disconnect'], true) && !optional_param('confirm', false, PARAM_BOOL)) {
        // Both end the access of everyone who uses the partnership, so ask first.
        $record = $DB->get_record('auth_integracao_partner', ['id' => $id], '*', MUST_EXIST);
        $label = $outcome['action'] === 'revoke' ? 'connectionrevoke' : 'connectiondisconnect';
        $backurl = new moodle_url('/auth/integracao/institutional.php', array_filter(['id' => $id, 'side' => $side]));
        echo $OUTPUT->header();
        echo $OUTPUT->heading(s($record->name), 2, 'text-break');
        echo $OUTPUT->confirm(
            get_string($label . 'confirm', 'auth_integracao', s($record->name)),
            new \core\output\single_button(
                new moodle_url($backurl, ['action' => $outcome['action'], 'confirm' => 1]),
                get_string($label, 'auth_integracao'),
                'post',
                \core\output\single_button::BUTTON_DANGER,
            ),
            $backurl,
        );
        echo $OUTPUT->footer();
        exit;
    }
    try {
        $outcome += institutional_actions::run($id, $outcome['action'], $profiletarget);
        $success = institutional_actions::success_string($outcome['action']);
        $outcome['successmessage'] = $success === null ? null : get_string($success, 'auth_integracao');
        if ($outcome['action'] === 'profilerule') {
            // Saved equivalences close their panel and return to the mapping table.
            $profiletarget = 0;
        }
    } catch (moodle_exception $error) {
        $outcome['errormessage'] = institutional_actions::error_message($error, $outcome['action']);
    }
}

// Load after the action so the page shows the stored state.
$page = institutional_actions::page_data($id, $profiletarget, $side);
foreach ($outcome as $name => $value) {
    $page->$name = $value;
}
$record = $page->record;

$renderer = $PAGE->get_renderer('auth_integracao');
echo $OUTPUT->header();
echo html_writer::link($partnersurl, get_string('backtopartners', 'auth_integracao'), ['class' => 'd-inline-block mb-3']);
echo $OUTPUT->heading(s($record->name), 2, 'text-break');
echo $OUTPUT->tabtree(partner_tabs::tabs($record), $page->side ?: 'general');
echo $renderer->institutional_page($page);
echo $OUTPUT->footer();
