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
 * List the accounts linked to a partner and settle the sign-ins that were refused.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_integracao\local\linked_accounts;
use auth_integracao\local\review;
use auth_integracao\output\partner_tabs;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$search = optional_param('search', '', PARAM_TEXT);
$pagenumber = max(0, optional_param('page', 0, PARAM_INT));
$action = optional_param('action', '', PARAM_ALPHA);
$item = optional_param('item', 0, PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);

$baseurl = new moodle_url('/auth/integracao/accounts.php');
admin_externalpage_setup('authsettingintegracao', '', ['id' => $id], $baseurl);
$PAGE->set_cacheable(false);

$record = $DB->get_record('auth_integracao_partner', ['id' => $id], '*', MUST_EXIST);
$listurl = new moodle_url($baseurl, array_filter(['id' => $id, 'search' => $search, 'page' => $pagenumber]));
$renderer = $PAGE->get_renderer('auth_integracao');

$printheader = static function () use ($OUTPUT, $record): void {
    echo $OUTPUT->header();
    echo html_writer::link(
        new moodle_url('/auth/integracao/partners.php'),
        get_string('backtopartners', 'auth_integracao'),
        ['class' => 'd-inline-block mb-3'],
    );
    echo $OUTPUT->heading(s($record->name), 2, 'text-break');
    echo $OUTPUT->tabtree(partner_tabs::tabs($record), 'accounts');
};

if (in_array($action, ['unlink', 'relink', 'dismiss'], true) && data_submitted()) {
    require_sesskey();
    if ($confirm || $action === 'dismiss') {
        try {
            if ($action === 'unlink') {
                $message = linked_accounts::unlink($id, $item) ? 'accountunlinkedmanual' : 'accountunlinked';
            } else if ($action === 'relink') {
                linked_accounts::relink($id, $item);
                $message = 'accountrelinked';
            } else {
                review::dismiss($id, $item);
                $message = 'reviewdismissed';
            }
            $type = \core\output\notification::NOTIFY_SUCCESS;
        } catch (moodle_exception $error) {
            if ($error->module !== 'auth_integracao') {
                throw $error;
            }
            $message = $error->errorcode;
            $type = \core\output\notification::NOTIFY_ERROR;
        }
        redirect($listurl, get_string($message, 'auth_integracao'), null, $type);
    }
    $table = $action === 'unlink' ? 'auth_integracao_identity' : 'auth_integracao_review';
    $userid = $DB->get_field($table, 'userid', ['id' => $item, 'partnerid' => $id], MUST_EXIST);
    $user = core_user::get_user($userid, '*', MUST_EXIST);
    $printheader();
    echo $OUTPUT->confirm(
        get_string('account' . $action . 'confirm', 'auth_integracao', s(fullname($user) . ' (' . $user->email . ')')),
        new \core\output\single_button(
            new moodle_url($listurl, ['action' => $action, 'item' => $item, 'confirm' => 1]),
            get_string('account' . $action, 'auth_integracao'),
            'post',
            $action === 'unlink' ? \core\output\single_button::BUTTON_DANGER : \core\output\single_button::BUTTON_PRIMARY,
        ),
        $listurl,
    );
    echo $OUTPUT->footer();
    exit;
}

[$accounts, $total] = linked_accounts::search($id, $search, $pagenumber);
$printheader();
echo $renderer->pending_reviews(review::pending($id), $listurl);
echo $renderer->linked_accounts($accounts, $total, $search, $listurl);
echo $OUTPUT->paging_bar(
    $total,
    $pagenumber,
    linked_accounts::PER_PAGE,
    new moodle_url($baseurl, array_filter(['id' => $id, 'search' => $search])),
);
echo $OUTPUT->footer();
