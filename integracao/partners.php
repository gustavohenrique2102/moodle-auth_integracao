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
 * List, add, edit, test and delete partner Moodle platforms under a unified Partnerships navigation.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_integracao\form\limits;
use auth_integracao\form\partner;
use auth_integracao\form\partner_move;
use auth_integracao\form\partner_test;
use auth_integracao\local\connection;
use auth_integracao\local\health;
use auth_integracao\local\institutional_actions;
use auth_integracao\local\institutional_client;
use auth_integracao\local\linked_accounts;
use auth_integracao\local\partner_origin;
use auth_integracao\local\review;
use auth_integracao\output\partner_tabs;

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$edit = optional_param('edit', null, PARAM_INT);
$test = optional_param('test', false, PARAM_BOOL);
$move = optional_param('move', false, PARAM_BOOL);
$delete = optional_param('delete', 0, PARAM_INT);
$confirm = optional_param('confirm', false, PARAM_BOOL);
$view = optional_param('view', '', PARAM_ALPHA);
$returnurl = new moodle_url('/auth/integracao/partners.php');

$params = [];
if ($edit !== null) {
    $params['edit'] = $edit;
}
if ($test) {
    $params['test'] = 1;
}
if ($move) {
    $params['move'] = 1;
}
if ($delete) {
    $params['delete'] = $delete;
}
if ($view === 'limits') {
    $params['view'] = 'limits';
}
admin_externalpage_setup('authsettingintegracao', '', $params);

$rendertabs = static function (int $partnerid, string $current) use ($DB, $OUTPUT): string {
    $record = $DB->get_record('auth_integracao_partner', ['id' => $partnerid], '*', MUST_EXIST);
    return $OUTPUT->tabtree(partner_tabs::tabs($record), $current);
};

$listtabs = static function (string $current) use ($OUTPUT, $returnurl): string {
    return $OUTPUT->tabtree([
        new tabobject('platforms', $returnurl, get_string('tabplatforms', 'auth_integracao')),
        new tabobject(
            'limits',
            new moodle_url($returnurl, ['view' => 'limits']),
            get_string('tablimits', 'auth_integracao'),
        ),
    ], $current);
};

if ($view === 'limits' && $edit === null && !$delete) {
    $limitsurl = new moodle_url($returnurl, ['view' => 'limits']);
    $form = new limits($limitsurl);
    if ($data = $form->get_data()) {
        limits::save($data);
        redirect($limitsurl, get_string('limitssaved', 'auth_integracao'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('pluginname', 'auth_integracao'), 2);
    echo $listtabs('limits');
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($delete) {
    $record = $DB->get_record('auth_integracao_partner', ['id' => $delete], '*', MUST_EXIST);
    if (connection::has_linked_users($delete)) {
        redirect(
            $returnurl,
            get_string('partnerdeletehasusers', 'auth_integracao'),
            null,
            \core\output\notification::NOTIFY_ERROR,
        );
    }
    if ($confirm && data_submitted()) {
        require_sesskey();
        connection::delete_partner($delete);
        redirect(
            $returnurl,
            get_string('partnerdeleted', 'auth_integracao'),
            null,
            \core\output\notification::NOTIFY_SUCCESS,
        );
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('deletepartner', 'auth_integracao'));
    $continue = new \core\output\single_button(
        new moodle_url($returnurl, ['delete' => $delete, 'confirm' => 1]),
        get_string('continue'),
        'post',
        \core\output\single_button::BUTTON_DANGER,
    );
    echo $OUTPUT->confirm(
        get_string('deletepartnerconfirm', 'auth_integracao', s($record->name)),
        $continue,
        $returnurl,
    );
    echo $OUTPUT->footer();
    exit;
}

if ($edit !== null) {
    $record = $edit ? $DB->get_record('auth_integracao_partner', ['id' => $edit], '*', MUST_EXIST) : (object) ['id' => 0];
    if ($test && $edit && $record->canquery) {
        $testurl = new moodle_url($returnurl, ['edit' => $edit, 'test' => 1]);
        if (!str_starts_with($CFG->wwwroot, 'https://') && !(defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING)) {
            throw new moodle_exception('partnerloginhttps', 'auth_integracao');
        }

        $PAGE->set_cacheable(false);
        $form = new partner_test($testurl);
        $report = null;
        if ($form->get_data()) {
            $report = ['stage' => 'configuration', 'requests' => []];
            try {
                (new institutional_client())->diagnose($edit, $report);
                $report['ok'] = true;
            } catch (moodle_exception $e) {
                $report['ok'] = false;
                $report['error_code'] = $e->module === 'auth_integracao' ? $e->errorcode : 'unexpected';
            }
        }

        echo $OUTPUT->header();
        echo html_writer::link($returnurl, get_string('backtopartners', 'auth_integracao'), ['class' => 'd-inline-block mb-3']);
        echo $OUTPUT->heading(s($record->name), 2, 'text-break');
        echo $rendertabs($edit, 'test');
        if ($report === null) {
            echo html_writer::tag('p', get_string('testpartnerintro', 'auth_integracao'));
            $form->display();
        } else {
            echo $PAGE->get_renderer('auth_integracao')->diagnostic_report($report);
            echo $OUTPUT->single_button($testurl, get_string('testagain', 'auth_integracao'), 'get');
        }
        echo $OUTPUT->footer();
        exit;
    }

    if ($move && $edit) {
        $partnerurl = new moodle_url($returnurl, ['edit' => $edit]);
        $form = new partner_move(new moodle_url($partnerurl, ['move' => 1]), ['baseurl' => $record->baseurl]);
        if ($form->is_cancelled()) {
            redirect($partnerurl);
        }
        if ($data = $form->get_data()) {
            connection::move_partner($edit, $data->newurl);
            redirect(
                new moodle_url('/auth/integracao/institutional.php', ['id' => $edit]),
                get_string('movedone', 'auth_integracao'),
                null,
                \core\output\notification::NOTIFY_SUCCESS,
            );
        }
        echo $OUTPUT->header();
        echo html_writer::link($returnurl, get_string('backtopartners', 'auth_integracao'), ['class' => 'd-inline-block mb-3']);
        echo $OUTPUT->heading(s($record->name), 2, 'text-break');
        echo $rendertabs($edit, 'general');
        echo $OUTPUT->heading(get_string('movelink', 'auth_integracao'), 3);
        echo html_writer::tag('p', s(get_string('moveintro', 'auth_integracao')));
        echo $OUTPUT->notification(get_string('movewarning', 'auth_integracao'), \core\output\notification::NOTIFY_WARNING);
        $form->display();
        echo $OUTPUT->footer();
        exit;
    }

    $originchoices = partner_origin::choices($record->targetaffiliation ?? null);
    $form = new partner(new moodle_url($returnurl, ['edit' => $edit]), [
        'partnerid' => $edit,
        'originchoices' => $originchoices,
        'moveurl' => $edit ? new moodle_url($returnurl, ['edit' => $edit, 'move' => 1]) : null,
    ]);
    $formdata = clone $record;
    if (!empty($record->originfieldid) && isset($record->originvalue)) {
        $formdata->originchoice = partner_origin::key((int) $record->originfieldid, $record->originvalue);
    }
    $form->set_data($formdata);

    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $isnew = empty($record->id);
        $record->name = trim($data->name);
        $record->baseurl = partner::normalise_base_url($data->baseurl);
        $record->canquery = (int) $data->canquery;
        $record->allowquery = (int) $data->allowquery;
        $typechanged = !$isnew && ($record->identifiertype ?? null) !== $data->identifiertype;
        $record->identifiertype = $data->identifiertype;
        $record->sourcecpfformat = $data->sourcecpfformat;
        $record->targetcpfformat = $data->targetcpfformat;
        [$originfield, $originvalue] = $originchoices[$data->originchoice ?? ''] ?? [null, null];
        $record->originfieldid = $originfield->id ?? null;
        $record->originvalue = $originvalue;
        try {
            $savedid = connection::save_partner($record);
        } catch (dml_write_exception $e) {
            if (
                $DB->record_exists_select(
                    'auth_integracao_partner',
                    'baseurl = :baseurl AND id <> :id',
                    ['baseurl' => $record->baseurl, 'id' => (int) $record->id],
                )
            ) {
                redirect(
                    $returnurl,
                    get_string('duplicateurl', 'auth_integracao'),
                    null,
                    \core\output\notification::NOTIFY_ERROR,
                );
            }
            throw $e;
        } catch (moodle_exception $e) {
            if ($e->module === 'auth_integracao' && $e->errorcode === 'partnerurlhasusers') {
                redirect(
                    new moodle_url($returnurl, ['edit' => $edit, 'move' => 1]),
                    get_string('partnerurlhasusers', 'auth_integracao'),
                    null,
                    \core\output\notification::NOTIFY_ERROR,
                );
            }
            throw $e;
        }
        if ($typechanged && !empty($record->targetcpf)) {
            \auth_integracao\local\identifier_index::schedule_rebuild();
        }
        if ($isnew && ($record->canquery || $record->allowquery)) {
            redirect(
                new moodle_url('/auth/integracao/institutional.php', ['id' => $savedid]),
                get_string('partnersaved', 'auth_integracao'),
                null,
                \core\output\notification::NOTIFY_SUCCESS,
            );
        }
        redirect($returnurl, get_string('partnersaved', 'auth_integracao'), null, \core\output\notification::NOTIFY_SUCCESS);
    }

    echo $OUTPUT->header();
    echo html_writer::link($returnurl, get_string('backtopartners', 'auth_integracao'), ['class' => 'd-inline-block mb-3']);
    echo $OUTPUT->heading($edit ? s($record->name) : get_string('addpartner', 'auth_integracao'), 2, 'text-break');
    if ($edit) {
        echo $rendertabs($edit, 'general');
    }
    if (isset($formdata->originchoice) && !isset($originchoices[$formdata->originchoice])) {
        echo $OUTPUT->notification(
            get_string('originprofileinvalid', 'auth_integracao'),
            \core\output\notification::NOTIFY_WARNING,
        );
    }
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
$heading = get_string('pluginname', 'auth_integracao');
echo html_writer::start_div('d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3');
echo $OUTPUT->heading($heading, 2, 'mb-0');
echo $OUTPUT->render(new \core\output\single_button(
    new moodle_url($returnurl, ['edit' => 0]),
    get_string('addpartner', 'auth_integracao'),
    'get',
    \core\output\single_button::BUTTON_PRIMARY,
));
echo html_writer::end_div();
echo $listtabs('platforms');

$records = $DB->get_records('auth_integracao_partner', [], 'name ASC, id ASC');
if (!$records) {
    echo $OUTPUT->notification(get_string('nopartners', 'auth_integracao'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable auth-integracao-stack';
    $columns = [
        get_string('partnername', 'auth_integracao'),
        get_string('partnerroles', 'auth_integracao'),
        get_string('tabaccounts', 'auth_integracao'),
        get_string('actions'),
    ];
    $table->head = $columns;
    $cell = static function (int $column, string $content) use ($columns): html_table_cell {
        $cell = new html_table_cell($content);
        $cell->attributes['data-label'] = $columns[$column];
        return $cell;
    };
    $dash = html_writer::span('—', 'text-muted');
    foreach ($records as $record) {
        $link = connection::get((int) $record->id);
        $roles = [];
        if ($record->allowquery) {
            $paired = connection::is_published($link);
            $roles[] = [$paired ? 'statuspublished' : 'statusunpairedpublish', $paired];
        }
        if ($record->canquery) {
            $paired = !empty($link->remotetoken);
            $roles[] = [$paired ? 'statuspairedquery' : 'statusunpairedquery', $paired];
        }
        $badges = [];
        foreach ($roles as [$string, $paired]) {
            $badges[] = html_writer::span(
                s(get_string($string, 'auth_integracao')),
                'badge ' . ($paired ? 'text-bg-success' : 'text-bg-warning'),
            );
        }
        if ($record->canquery && health::failures((int) $record->id) >= health::THRESHOLD) {
            $badges[] = html_writer::span(s(get_string('statusfailing', 'auth_integracao')), 'badge text-bg-danger');
        }
        if (!$badges) {
            $badges[] = html_writer::span(s(get_string('partnernorole', 'auth_integracao')), 'text-muted');
        }

        $actions = [html_writer::link(new moodle_url($returnurl, ['edit' => $record->id]), get_string('edit'))];
        foreach (institutional_actions::sides($record) as $side) {
            $actions[] = html_writer::link(
                new moodle_url('/auth/integracao/institutional.php', ['id' => $record->id, 'side' => $side]),
                get_string('tab' . $side, 'auth_integracao'),
            );
        }
        if ($record->canquery) {
            $actions[] = html_writer::link(
                new moodle_url($returnurl, ['edit' => $record->id, 'test' => 1]),
                get_string('testpartner', 'auth_integracao'),
            );
        }
        $people = $dash;
        if ($record->canquery) {
            $accountsurl = new moodle_url('/auth/integracao/accounts.php', ['id' => $record->id]);
            $people = html_writer::link(
                $accountsurl,
                get_string('accountscount', 'auth_integracao', linked_accounts::count((int) $record->id)),
            );
            $waiting = review::count((int) $record->id);
            if ($waiting) {
                $people .= html_writer::div(html_writer::link(
                    $accountsurl,
                    s(get_string('reviewcount', 'auth_integracao', $waiting)),
                    ['class' => 'badge text-bg-warning'],
                ), 'mt-1');
            }
        }
        if (!connection::has_linked_users((int) $record->id)) {
            $actions[] = html_writer::link(
                new moodle_url($returnurl, ['delete' => $record->id]),
                get_string('delete'),
                ['class' => 'text-danger'],
            );
        }

        $table->data[] = [
            $cell(0, html_writer::div(s($record->name), 'fw-semibold text-break')
                . html_writer::div(s($record->baseurl), 'small text-muted text-break')),
            $cell(1, html_writer::div(implode(' ', $badges), 'd-flex flex-wrap gap-1')),
            $cell(2, $people),
            $cell(3, html_writer::alist($actions, ['class' => 'list-unstyled d-flex flex-wrap gap-3 mb-0'])),
        ];
    }
    echo html_writer::div(html_writer::table($table), 'table-responsive', [
        'role' => 'region',
        'aria-label' => $heading,
        'tabindex' => '0',
    ]);
}
echo $OUTPUT->footer();
