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
use auth_integracao\local\field_catalogue;
use auth_integracao\local\institutional_actions;
use auth_integracao\local\partner_login;
use auth_integracao\local\partner_origin;
use auth_integracao\local\profile_mapping;
use auth_integracao\local\review;
use core\output\notification;
use html_table;
use html_writer;
use moodle_url;
use plugin_renderer_base;

/**
 * Renderer of the institutional configuration page and the consent screen.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends plugin_renderer_base {
    /**
     * Renders the whole institutional configuration page content.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    public function institutional_page(\stdClass $p): string {
        $status = new integration_status($p);
        $o = $this->render_from_template('auth_integracao/integration_status', $status->export_for_template($this));
        if ($p->errormessage !== null) {
            $o .= $this->output->notification($p->errormessage, notification::NOTIFY_ERROR);
        }
        if ($p->successmessage !== null) {
            $o .= $this->output->notification($p->successmessage, notification::NOTIFY_SUCCESS);
        }
        if ($p->side === 'source') {
            $o .= $this->publication_section($p);
        } else if ($p->side === 'destination') {
            $o .= $this->output->heading(get_string('institutionalconsultation', 'auth_integracao'), 3);
            $pending = !empty($p->link->requestverifier) && ($p->link->challengeuntil ?? 0) > time();
            $paired = !empty($p->link->remotetoken);
            $o .= $this->steps('destination', [
                $paired || $pending,
                $paired,
                isset($p->link->remotecatalogue),
                !empty($p->link->fieldmapping),
            ]);
            $o .= $this->pairing_block($p);
            if (isset($p->link->remotecatalogue)) {
                $o .= $this->catalogue_table($p);
                $o .= $this->mapping_table($p);
                $o .= $this->field_mapping_block($p);
                $o .= $this->profile_mapping_block($p);
            }
        } else {
            $o .= html_writer::tag('p', s(get_string('institutionaloff', 'auth_integracao')));
        }
        return $o;
    }

    /**
     * Renders the introduction and numbered steps of one role, marking what is done and what comes next.
     *
     * @param string $side 'source' or 'destination'.
     * @param bool[] $done Whether each step is complete.
     * @return string
     */
    protected function steps(string $side, array $done): string {
        if (!in_array(false, $done, true)) {
            return html_writer::tag('p', s(get_string('stepsdone', 'auth_integracao')), ['class' => 'text-success fw-semibold']);
        }
        $items = '';
        $next = array_search(false, $done, true);
        foreach ($done as $index => $complete) {
            $state = $complete ? 'done' : ($index === $next ? 'current' : 'waiting');
            $label = $state === 'waiting' ? '' : html_writer::span(
                s(get_string('step' . $state, 'auth_integracao')),
                'badge ms-1 ' . ($complete ? 'text-bg-success' : 'text-bg-primary'),
            );
            $items .= html_writer::tag(
                'li',
                s(get_string($side . 'step' . ($index + 1), 'auth_integracao')) . $label,
                ['class' => 'auth-integracao-step-' . $state, 'aria-current' => $state === 'current' ? 'step' : null],
            );
        }
        return html_writer::div(
            html_writer::tag('p', s(get_string($side . 'intro', 'auth_integracao')), ['class' => 'mb-2'])
                . html_writer::tag('ol', $items, ['class' => 'mb-0 ps-4']),
            'auth-integracao-panel mb-4',
        );
    }

    /**
     * Renders a code to hand to the other administrator, with a copy button.
     *
     * @param string $id Element id.
     * @param string $label String identifier of the label.
     * @param string $code Code to copy.
     * @param string $help String identifier of the instructions.
     * @return string
     */
    protected function code_box(string $id, string $label, string $code, string $help): string {
        $this->page->requires->js_call_amd('core/copy_to_clipboard');
        return html_writer::div(
            $this->form_label(get_string($label, 'auth_integracao'), $id)
                . html_writer::tag('textarea', s($code), [
                    'id' => $id,
                    'class' => 'form-control font-monospace mb-2',
                    'rows' => 3,
                    'readonly' => 'readonly',
                    'aria-describedby' => $id . '-help',
                ])
                . html_writer::tag('button', s(get_string('copycode', 'auth_integracao')), [
                    'type' => 'button',
                    'class' => 'btn btn-primary mb-2',
                    'data-action' => 'copytoclipboard',
                    'data-clipboard-target' => '#' . $id,
                ])
                . html_writer::tag('p', s(get_string($help, 'auth_integracao')), ['id' => $id . '-help', 'class' => 'mb-0']),
            'auth-integracao-panel my-3',
        );
    }

    /**
     * Renders the result of a connection test in plain words, with the technical report folded below.
     *
     * @param array $report Redacted diagnostic.
     * @return string
     */
    public function diagnostic_report(array $report): string {
        $manager = get_string_manager();
        if (!empty($report['ok'])) {
            $o = $this->output->notification(
                get_string('testok', 'auth_integracao', (int) ($report['published_field_count'] ?? 0)),
                notification::NOTIFY_SUCCESS,
                false,
            );
            if (empty($report['enabled_for_login'])) {
                $o .= $this->output->notification(
                    get_string('connectionrepairequired', 'auth_integracao'),
                    notification::NOTIFY_WARNING,
                    false,
                );
            }
        } else {
            $code = (string) ($report['error_code'] ?? '');
            $transport = $report['requests']['catalogue'] ?? [];
            $detail = $code === 'connectionhttpstatus' ? ($transport['http_status'] ?? '') : ($transport['curl_errno'] ?? '');
            $o = $this->output->notification(
                $manager->string_exists($code, 'auth_integracao')
                    ? get_string($code, 'auth_integracao', $detail)
                    : get_string('connectionremote', 'auth_integracao'),
                notification::NOTIFY_ERROR,
                false,
            );
        }
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        return $o . html_writer::tag(
            'details',
            html_writer::tag('summary', s(get_string('testdetails', 'auth_integracao')))
                . html_writer::tag('pre', s($json), [
                    'id' => 'auth-integracao-diagnostic',
                    'class' => 'border rounded p-3 mt-2 text-wrap text-break',
                ]),
            ['class' => 'mb-3'],
        );
    }

    /**
     * Renders a one-button form of the linked accounts page.
     *
     * @param moodle_url $url Page to return to.
     * @param string $action Action name.
     * @param int $item Record the action applies to.
     * @param string $class Button CSS class.
     * @param string $person Name used in the accessible label.
     * @return string
     */
    protected function account_action(moodle_url $url, string $action, int $item, string $class, string $person): string {
        $label = get_string('account' . $action, 'auth_integracao');
        $o = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'd-inline-block']);
        foreach (['sesskey' => sesskey(), 'action' => $action, 'item' => $item] as $name => $value) {
            $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        return $o . html_writer::tag('button', s($label), [
            'type' => 'submit',
            'class' => 'btn btn-sm ' . $class,
            'aria-label' => $label . ': ' . $person,
        ]) . html_writer::end_tag('form');
    }

    /**
     * Renders the refused sign-ins that wait for the administrator.
     *
     * @param \stdClass[] $reviews Pending entries.
     * @param moodle_url $url Page the actions return to.
     * @return string
     */
    public function pending_reviews(array $reviews, moodle_url $url): string {
        if (!$reviews) {
            return '';
        }
        $o = $this->output->heading(get_string('reviewheading', 'auth_integracao'), 3);
        $o .= html_writer::tag('p', s(get_string('reviewintro', 'auth_integracao')));
        foreach ($reviews as $review) {
            $user = \core_user::get_user($review->userid);
            if (!$user) {
                continue;
            }
            $name = fullname($user);
            $links = [html_writer::link(
                new moodle_url('/user/editadvanced.php', ['id' => $user->id]),
                s(get_string('reviewprofile', 'auth_integracao', $name)),
            )];
            $other = $review->otheruserid ? \core_user::get_user($review->otheruserid) : false;
            if ($other) {
                $links[] = html_writer::link(
                    new moodle_url('/user/editadvanced.php', ['id' => $other->id]),
                    s(get_string('reviewprofile', 'auth_integracao', fullname($other) . ' (' . $other->email . ')')),
                );
            }
            $actions = '';
            if (in_array($review->reason, review::RELINKABLE, true)) {
                $actions .= $this->account_action($url, 'relink', (int) $review->id, 'btn-primary', $name);
            }
            $actions .= $this->account_action($url, 'dismiss', (int) $review->id, 'btn-outline-secondary', $name);
            $o .= html_writer::div(
                html_writer::div(
                    html_writer::span(s($name), 'fw-semibold') . ' ' . html_writer::span(s($user->email), 'text-muted'),
                    'text-break',
                )
                . html_writer::div(s(get_string('reviewreason_' . $review->reason, 'auth_integracao')), 'fw-semibold mt-1')
                . html_writer::div(s(get_string('reviewhelp_' . $review->reason, 'auth_integracao')))
                . html_writer::div(s(get_string('reviewattempts', 'auth_integracao', (object) [
                    'attempts' => $review->attempts,
                    'time' => userdate($review->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
                ])), 'small text-muted mb-2')
                . html_writer::alist($links, ['class' => 'list-unstyled mb-2'])
                . html_writer::div($actions, 'd-flex flex-wrap gap-2'),
                'auth-integracao-panel auth-integracao-attention mb-3',
            );
        }
        return $o;
    }

    /**
     * Renders the search and the table of linked accounts.
     *
     * @param \stdClass[] $accounts Accounts of this page.
     * @param int $total Accounts found.
     * @param string $search Current search.
     * @param moodle_url $url Page the actions return to.
     * @return string
     */
    public function linked_accounts(array $accounts, int $total, string $search, moodle_url $url): string {
        $o = $this->output->heading(get_string('tabaccounts', 'auth_integracao'), 3, 'mt-4');
        if (!$total && $search === '') {
            return $o . html_writer::tag('p', s(get_string('accountsnone', 'auth_integracao')));
        }
        $o .= html_writer::start_tag('form', [
            'method' => 'get',
            'action' => $url->out_omit_querystring(),
            'class' => 'auth-integracao-search d-flex gap-2 mb-3',
            'role' => 'search',
        ]);
        $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $url->get_param('id')]);
        $o .= html_writer::empty_tag('input', [
            'type' => 'search',
            'name' => 'search',
            'value' => $search,
            'class' => 'form-control flex-grow-1',
            'placeholder' => get_string('accountssearch', 'auth_integracao'),
            'aria-label' => get_string('accountssearch', 'auth_integracao'),
        ]);
        $o .= html_writer::tag('button', s(get_string('search')), ['type' => 'submit', 'class' => 'btn btn-secondary']);
        $o .= html_writer::end_tag('form');
        $o .= html_writer::tag('p', s(get_string('accountscount', 'auth_integracao', $total)), ['class' => 'text-muted']);
        if (!$accounts) {
            return $o;
        }

        $table = new html_table();
        $table->caption = get_string('tabaccounts', 'auth_integracao');
        $table->captionhide = true;
        $table->attributes['class'] = 'generaltable auth-integracao-stack';
        $table->head = [
            get_string('accountsperson', 'auth_integracao'),
            get_string('accountsstatus', 'auth_integracao'),
            get_string('accountsconfirmed', 'auth_integracao'),
            get_string('actions'),
        ];
        foreach ($accounts as $account) {
            [$status, $class] = match (true) {
                !empty($account->suspended) => ['accountslocal', 'text-bg-secondary'],
                !empty($account->originsuspended) => ['accountsblocked', 'text-bg-danger'],
                !empty($account->recheck) => ['accountsrecheck', 'text-bg-warning'],
                default => ['accountsactive', 'text-bg-success'],
            };
            $name = s(fullname($account));
            $profile = new moodle_url('/user/profile.php', ['id' => $account->userid]);
            $table->data[] = [
                html_writer::link($profile, $name, ['class' => 'fw-semibold'])
                    . html_writer::div(s($account->email), 'small text-muted text-break'),
                html_writer::span(s(get_string($status, 'auth_integracao')), 'badge ' . $class),
                $account->statusconfirmed
                    ? userdate($account->statusconfirmed, get_string('strftimedatetimeshort', 'langconfig'))
                    : get_string('never'),
                $this->account_action($url, 'unlink', (int) $account->id, 'btn-outline-danger', $name),
            ];
        }
        self::label_cells($table);
        return $o . html_writer::div(html_writer::table($table), 'table-responsive', [
            'role' => 'region', 'aria-label' => $table->caption, 'tabindex' => '0',
        ]);
    }

    /**
     * Renders the consent screen shown to the user being authorised.
     *
     * @param consent $consent Consent data.
     * @return string
     */
    public function render_consent(consent $consent): string {
        return $this->render_from_template('auth_integracao/consent', $consent->export_for_template($this));
    }

    /**
     * Choices of a field definition list, keyed by id.
     *
     * @param array $definitions Field definitions.
     * @return array
     */
    protected static function field_choices(array $definitions): array {
        $choices = [];
        foreach ($definitions as $field) {
            $choices[$field['id']] = $field['label'] . ' (' . $field['shortname'] . ')';
        }
        return $choices;
    }

    /**
     * Opens a POST form carrying sesskey and the action name.
     *
     * @param string $formaction Action name.
     * @param string $class CSS class.
     * @return string
     */
    protected function begin_form(string $formaction, string $class = 'mb-3'): string {
        $url = new moodle_url('/auth/integracao/institutional.php', array_filter([
            'id' => $this->page->url->get_param('id'),
            'side' => $this->page->url->get_param('side'),
        ]));
        return html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => $class])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => $formaction]);
    }

    /**
     * Closes a form with its submit button.
     *
     * @param string $label String identifier of the button.
     * @param string $btnclass Button CSS class.
     * @return string
     */
    protected function end_form(string $label, string $btnclass = 'btn btn-secondary'): string {
        return html_writer::tag('button', s(get_string($label, 'auth_integracao')), ['type' => 'submit', 'class' => $btnclass])
            . html_writer::end_tag('form');
    }

    /**
     * Renders a form label.
     *
     * @param string $label Label text.
     * @param string $elementid Control id.
     * @return string
     */
    protected function form_label(string $label, string $elementid): string {
        return html_writer::label(s($label), $elementid, false, ['class' => 'form-label']);
    }

    /**
     * Renders a labelled select.
     *
     * @param string $label Label text.
     * @param string $name Field name.
     * @param array $choices Options.
     * @param mixed $value Selected value(s).
     * @param bool $multiple Whether multiple values are allowed.
     * @param string|null $emptyoption Text of the empty option, '' for none.
     * @return string
     */
    protected function select_field(
        string $label,
        string $name,
        array $choices,
        mixed $value,
        bool $multiple = false,
        ?string $emptyoption = null,
    ): string {
        $elementid = 'institutional-' . preg_replace('/[^a-z0-9]+/', '-', $name);
        $nothing = $multiple || $emptyoption === '' ? false : [0 => $emptyoption ?? get_string('none')];
        return html_writer::start_div('mb-3 auth-integracao-field')
            . $this->form_label($label, $elementid)
            . html_writer::select(array_map('s', $choices), $name, $value, $nothing, [
                'id' => $elementid,
                'class' => 'w-100 mw-100',
                'multiple' => $multiple ? 'multiple' : null,
            ])
            . html_writer::end_div();
    }

    /**
     * Renders the publication (origin) section.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function publication_section(\stdClass $p): string {
        global $DB;

        $id = $p->id;
        $record = $p->record;
        $link = $p->link;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $url = $p->url;
        $localfields = $p->localfields;
        $action = $p->action;
        $publication = $p->publication;
        $invitation = $p->invitation;
        $o = '';
        // SECTION 1: Publishing data (when this Moodle acts as Origin).
        $o .= $this->output->heading(get_string('institutionalpublication', 'auth_integracao'), 3);
        $paired = connection::is_published($link);
        $invited = !empty($link->invitationhash) && ($link->invitationuntil ?? 0) > time();
        $o .= $this->steps('source', [!empty($publication['cohorts']), $paired || $invited, $paired]);
        if (!$record->allowquery) {
            $o .= html_writer::tag('p', s(get_string('institutionaloff', 'auth_integracao')));
        } else {
            $blocker = connection::publication_blocker();
            if ($blocker !== null && $action !== 'issue') {
                $o .= $this->output->notification(get_string($blocker, 'auth_integracao'), notification::NOTIFY_WARNING);
            }
            if ($blocker === 'connectionrestrequired') {
                $o .= html_writer::tag('p', s(get_string('connectionrestconsent', 'auth_integracao')));
                $o .= $this->begin_form('enablerest');
                $o .= $this->end_form('connectionrestenable', 'btn btn-secondary');
            }
            $serviceuserid = (int) ($link->serviceuserid ?? 0);
            if ($serviceuserid && connection::technical_profile_incomplete($serviceuserid)) {
                if ($action !== 'issue') {
                    $o .= $this->output->notification(
                        get_string('connectionlocalprofile', 'auth_integracao'),
                        notification::NOTIFY_WARNING,
                    );
                }
                if (has_capability('moodle/user:update', \context_system::instance())) {
                    $o .= html_writer::tag('p', html_writer::link(
                        new moodle_url('/user/editadvanced.php', ['id' => $serviceuserid]),
                        get_string('connectioneditserviceuser', 'auth_integracao'),
                    ));
                }
            }
            $cohorts = $DB->get_records_menu('cohort', [], 'name ASC, id ASC', 'id, name');
            if (!$cohorts) {
                $o .= $this->output->notification(get_string('nocohortsavailable', 'auth_integracao'), notification::NOTIFY_INFO);
            }
            $form = new \auth_integracao\form\institutional_publication($p->url->out(false), [
                'fieldchoices' => self::field_choices($localfields),
                'selectedfields' => $publication['fields'] ?? [],
                'cohorts' => $cohorts,
                'selectedcohorts' => $publication['cohorts'] ?? [],
            ]);
            $o .= $form->render();

            $published = connection::is_published($link);
            $o .= html_writer::start_div('border-top pt-4 mt-4');
            $o .= $this->output->heading(get_string('institutionalpairinginvite', 'auth_integracao'), 4);
            if ($published && !connection::is_profile_published($link)) {
                $o .= $this->output->notification(
                    get_string('connectionrepairequired', 'auth_integracao'),
                    notification::NOTIFY_WARNING,
                );
            }
            $o .= html_writer::tag(
                'p',
                s(get_string('pkceorigininstructions', 'auth_integracao')),
                ['id' => 'pairing-origin-help'],
            );

            $form = new \auth_integracao\form\institutional_issue($p->url->out(false));
            $o .= $form->render();

            if ($invitation !== null) {
                $o .= $this->code_box('issued-connection-code', 'connectioncode', $invitation, 'connectioncodeinfo');
            }
            if ($published || !empty($link->invitationhash)) {
                $o .= $this->begin_form('revoke', 'mt-3');
                $o .= $this->end_form('connectionrevoke', 'btn btn-outline-danger');
            }
            $o .= html_writer::end_div();
        }
        return $o;
    }

    /**
     * Renders pairing controls of the consulting (destination) side.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function pairing_block(\stdClass $p): string {
        $id = $p->id;
        $record = $p->record;
        $link = $p->link;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $url = $p->url;
        $localfields = $p->localfields;
        $action = $p->action;
        $requestcode = $p->requestcode;
        $o = '';
        $paired = !empty($link->remotetoken);
        if ($paired && empty($link->profileenabled)) {
            $o .= $this->output->notification(
                get_string('connectionrepairequired', 'auth_integracao'),
                notification::NOTIFY_WARNING,
            );
        }
        $pendingrequest = !empty($link->requestverifier) && ($link->challengeuntil ?? 0) > time();
        $o .= html_writer::start_tag('details', [
            'class' => 'mb-4',
            'open' => (!$paired || $pendingrequest || empty($link->profileenabled)) ? 'open' : null,
        ]);
        $o .= html_writer::tag(
            'summary',
            s(get_string('institutionalpairingdetails', 'auth_integracao')),
            ['class' => 'fw-semibold mb-3'],
        );
        $o .= html_writer::tag(
            'p',
            s(get_string('pkcedestinationinstructions', 'auth_integracao')),
            ['id' => 'pairing-destination-help'],
        );

        // Step 1 on destination: Generate request code.
        $o .= $this->begin_form('request');
        $o .= $this->end_form('connectionrequestgenerate', 'btn btn-secondary');
        if ($requestcode !== null) {
            $o .= $this->code_box('generated-request-code', 'connectionrequestcode', $requestcode, 'connectionrequestinfo');
        }

        // Step 3 on destination: Redeem invitation code from origin.
        if ($pendingrequest) {
            $form = new \auth_integracao\form\institutional_pair($p->url->out(false));
            $o .= $form->render();
        }
        $o .= html_writer::end_tag('details');

        if ($paired) {
            $o .= $this->output->heading(get_string('institutionalcataloguefields', 'auth_integracao'), 4, 'mt-4');
            $o .= html_writer::start_div('d-flex flex-wrap gap-2 mb-3');
            $o .= $this->begin_form('refresh', 'mb-0');
            $o .= $this->end_form('connectionrefresh', 'btn btn-primary');
            $o .= $this->begin_form('disconnect', 'mb-0');
            $o .= $this->end_form('connectiondisconnect', 'btn btn-outline-danger');
            $o .= html_writer::end_div();
        }

        if (
            isset($link->remotecatalogue)
            && field_catalogue::needs_review(
                $mapping,
                $catalogue,
                $localfields,
                $record->targetcpfformat,
                $record->identifiertype ?? 'br_cpf',
            )
        ) {
            $o .= $this->output->notification(get_string('mappingreview', 'auth_integracao'), notification::NOTIFY_WARNING);
        }
        return $o;
    }

    /**
     * Renders the partner catalogue table.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function catalogue_table(\stdClass $p): string {
        $id = $p->id;
        $record = $p->record;
        $link = $p->link;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $url = $p->url;
        $localfields = $p->localfields;
        $action = $p->action;
        $o = '';
        if (!$catalogue) {
            $o .= html_writer::tag('p', s(get_string('institutionalnofields', 'auth_integracao')));
        } else {
            $table = new html_table();
            $table->caption = get_string('institutionalcataloguefields', 'auth_integracao');
            $table->captionhide = true;
            $table->head = [
                get_string('cataloguefieldname', 'auth_integracao'),
                get_string('cataloguefieldtype', 'auth_integracao'),
                get_string('cataloguefieldoptions', 'auth_integracao'),
            ];
            foreach ($catalogue as $field) {
                $table->data[] = [
                    s($field['label'] . ' (' . $field['shortname'] . ')'),
                    s($field['type']),
                    s(implode(', ', $field['options'])),
                ];
            }
            $o .= html_writer::tag(
                'details',
                html_writer::tag('summary', s(get_string('cataloguecount', 'auth_integracao', count($catalogue))), [
                    'class' => 'fw-semibold mb-2',
                ])
                . html_writer::div(html_writer::table($table), 'table-responsive', [
                    'role' => 'region',
                    'aria-label' => $table->caption,
                    'tabindex' => '0',
                ]),
                ['class' => 'mb-3'],
            );
        }
        return $o;
    }

    /**
     * Labels every cell with its column heading, so the table can stack on narrow screens.
     *
     * @param html_table $table Table whose rows are plain strings.
     */
    protected static function label_cells(html_table $table): void {
        foreach ($table->data as $r => $row) {
            foreach ($row as $c => $content) {
                $cell = $content instanceof \html_table_cell ? $content : new \html_table_cell($content);
                $cell->attributes['data-label'] = $table->head[$c] ?? '';
                if ($cell->text === html_writer::span('—', 'text-muted')) {
                    $cell->attributes['class'] = 'auth-integracao-empty';
                }
                $table->data[$r][$c] = $cell;
            }
        }
    }

    /**
     * Renders a compact select used inside the mapping table.
     *
     * @param string $name Field name.
     * @param array $choices Options, already labelled.
     * @param mixed $value Selected value.
     * @param string $label Accessible label.
     * @return string
     */
    protected function table_select(string $name, array $choices, mixed $value, string $label): string {
        return html_writer::select(array_map('s', $choices), $name, $value, false, [
            'id' => 'institutional-' . preg_replace('/[^a-z0-9]+/', '-', $name),
            'class' => 'form-select w-100',
            'aria-label' => $label,
        ]);
    }

    /**
     * Renders the single equivalence table of the destination: one row per field of this Moodle.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function mapping_table(\stdClass $p): string {
        $record = $p->record;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $localfields = $p->localfields;
        $profiletargets = $p->profiletargets;
        $rules = $mapping['profile'] ?? [];
        $revision = hash('sha256', serialize([$p->link->remotecatalogue, $p->link->fieldmapping ?? null]));
        $notsent = [0 => get_string('mappingnotsent', 'auth_integracao')];
        $dash = html_writer::span('—', 'text-muted');

        $o = $this->output->heading(get_string('profilemapping', 'auth_integracao'), 4, 'mt-4');
        $o .= html_writer::tag('p', s(get_string('mappingtableintro', 'auth_integracao')));
        if (!partner_origin::target($record)) {
            $o .= $this->output->notification(get_string('mappingoriginrequired', 'auth_integracao'), notification::NOTIFY_INFO);
        }

        $table = new html_table();
        $table->caption = get_string('profilemapping', 'auth_integracao');
        $table->captionhide = true;
        $table->attributes['class'] = 'generaltable auth-integracao-mapping auth-integracao-stack';
        $table->head = [
            get_string('mappingcolumnlocal', 'auth_integracao'),
            get_string('mappingcolumnsource', 'auth_integracao'),
            get_string('mappingcolumnfallback', 'auth_integracao'),
            get_string('mappingcolumndefault', 'auth_integracao'),
        ];

        foreach (['firstname', 'lastname', 'email'] as $name) {
            $table->data[] = [
                html_writer::span(s(get_string($name)), 'fw-semibold') . ' '
                    . html_writer::span(s(get_string('mappingrequired', 'auth_integracao')), 'badge text-bg-secondary'),
                s(get_string('mappingalwayssent', 'auth_integracao')),
                $dash,
                $dash,
            ];
        }

        // Any custom text field, whatever its name, can also recognise the person; saving checks it is eligible.
        $identifierid = (int) ($mapping['fields']['targetcpf']['id'] ?? 0);
        $identifiers = [];
        foreach ($localfields as $field) {
            if ($field['type'] === 'text' && $field['id'] > 0) {
                $identifiers[(int) $field['id']] = true;
            }
        }

        // Every other field of this Moodle.
        $reserved = [
            (int) ($mapping['fields']['targetaffiliation']['id'] ?? 0),
            (int) ($record->originfieldid ?? 0),
        ];
        $targets = array_filter($profiletargets, static fn($f) => !in_array((int) $f['id'], $reserved, true));
        uasort($targets, static fn($a, $b) => [empty($a['required']), $a['label']] <=> [empty($b['required']), $b['label']]);
        foreach ($targets as $targetid => $target) {
            $rule = $rules[$targetid] ?? null;
            $label = $target['label'];
            $isidentifier = (int) $targetid === $identifierid;
            if ($isidentifier) {
                // The identifier keeps its dedicated storage; show it as an ordinary row.
                $rule = [
                    'source' => $mapping['fields']['sourcecpf'] ?? null,
                    'fallback' => 'declare',
                ];
            }
            // A text field accepts any origin field; a list only accepts a list, matched option by option.
            $sources = $target['type'] === 'menu'
                ? array_filter($catalogue, static fn($f) => $f['type'] === 'menu')
                : $catalogue;
            $fallbacks = [
                'ignore' => get_string('profilefallbackignore', 'auth_integracao'),
                'default' => get_string('profilefallbackdefault', 'auth_integracao'),
                'declare' => get_string('profilefallbackdeclare', 'auth_integracao'),
            ];
            if (!empty($target['required']) || $isidentifier) {
                unset($fallbacks['ignore']);
            }
            if ($isidentifier) {
                unset($fallbacks['default']);
            }
            // A row not configured yet starts blank, so the administrator chooses it deliberately.
            $fallback = $rule['fallback'] ?? '';
            if ($rule === null) {
                $fallbacks = ['' => get_string('choosedots')] + $fallbacks;
            }
            if ($target['type'] === 'menu') {
                $indexed = [];
                foreach ($target['options'] as $index => $option) {
                    $indexed[$index + 1] = $option;
                }
                $selected = array_search($rule['default'] ?? null, $indexed, true);
                $defaultcell = $this->table_select(
                    "rowdefault[$targetid]",
                    [0 => get_string('none')] + $indexed,
                    $selected === false ? 0 : $selected,
                    get_string('mappingcolumndefault', 'auth_integracao') . ': ' . $label,
                );
            } else {
                $defaultcell = html_writer::empty_tag('input', [
                    'type' => 'text',
                    'name' => "rowdefault[$targetid]",
                    'id' => 'institutional-rowdefault-' . $targetid,
                    'class' => 'form-control',
                    'value' => $rule['default'] ?? '',
                    'maxlength' => !empty($target['maxlen']) ? $target['maxlen'] : null,
                    'aria-label' => get_string('mappingcolumndefault', 'auth_integracao') . ': ' . $label,
                ]);
            }
            $sourcecell = $this->table_select(
                "rowsource[$targetid]",
                $notsent + self::field_choices($sources),
                $rule['source']['id'] ?? 0,
                get_string('mappingcolumnsource', 'auth_integracao') . ': ' . $label,
            );
            if ($target['type'] === 'menu' && !empty($rule['source'])) {
                // Stand out while some origin value still has no option of this Moodle.
                $sourceoptions = $catalogue[$rule['source']['id']]['options'] ?? [];
                $pending = (bool) array_diff($sourceoptions, array_column($rule['options'] ?? [], 'source'));
                $sourcecell .= html_writer::div(html_writer::link(
                    new moodle_url($p->url, ['profiletarget' => $targetid]),
                    get_string($pending ? 'mappingequivalencespending' : 'mappingequivalencesdone', 'auth_integracao'),
                    ['class' => $pending ? 'btn btn-sm btn-warning' : 'btn btn-sm btn-outline-secondary'],
                ), 'mt-2');
            }
            $name = html_writer::span(s($label), 'fw-semibold') . ' '
                . html_writer::span(s($target['shortname']), 'text-muted small');
            if (!empty($target['required'])) {
                $name .= ' ' . html_writer::span(s(get_string('mappingrequired', 'auth_integracao')), 'badge text-bg-secondary');
            }
            if (isset($identifiers[(int) $targetid])) {
                $checkboxid = 'institutional-rowidentifier-' . $targetid;
                $name .= html_writer::div(
                    html_writer::checkbox(
                        "rowidentifier[$targetid]",
                        1,
                        $isidentifier,
                        get_string('mappingidentifiercheckbox', 'auth_integracao'),
                        ['id' => $checkboxid, 'class' => 'form-check-input me-1'],
                        ['class' => 'form-check-label small'],
                    ),
                    'form-check mt-1',
                );
            }
            if ($isidentifier) {
                $defaultcell = $dash;
            }
            if ($isidentifier && !empty($rule['source'])) {
                // An identifier sent by the origin is required: sign-in is refused when it is missing or invalid.
                $fallbackcell = html_writer::span(s(get_string('mappingidentifierrefuse', 'auth_integracao')))
                    . html_writer::empty_tag('input', [
                        'type' => 'hidden',
                        'name' => "rowfallback[$targetid]",
                        'value' => 'declare',
                    ])
                    . html_writer::div(s(get_string('mappingidentifierfallback', 'auth_integracao')), 'form-text');
            } else {
                $fallbackcell = $this->table_select(
                    "rowfallback[$targetid]",
                    $fallbacks,
                    $fallback,
                    get_string('mappingcolumnfallback', 'auth_integracao') . ': ' . $label,
                );
            }
            $table->data[] = [$name, $sourcecell, $fallbackcell, $defaultcell];
        }

        self::label_cells($table);
        $o .= $this->begin_form('mapping');
        $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'catalogue', 'value' => $revision]);
        $o .= html_writer::div(html_writer::table($table), 'table-responsive mb-3', [
            'role' => 'region',
            'aria-label' => $table->caption,
            'tabindex' => '0',
        ]);
        $o .= $this->end_form('mappingsave', 'btn btn-primary');
        return $o;
    }

    /**
     * Renders the profile mapping controls.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function profile_mapping_block(\stdClass $p): string {
        $id = $p->id;
        $record = $p->record;
        $link = $p->link;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $url = $p->url;
        $localfields = $p->localfields;
        $action = $p->action;
        $profiletargets = $p->profiletargets;
        $profiletarget = $p->profiletarget;
        $o = '';
        $revision = hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null]));
        $profilerules = $mapping['profile'] ?? [];
        $fallbacklabels = [
            'ignore' => get_string('profilefallbackignore', 'auth_integracao'),
            'default' => get_string('profilefallbackdefault', 'auth_integracao'),
            'declare' => get_string('profilefallbackdeclare', 'auth_integracao'),
        ];
        if (($profiletargets[$profiletarget]['type'] ?? '') === 'menu') {
            $target = $profiletargets[$profiletarget];
            $rule = $profilerules[$profiletarget] ?? [];
            $sourceid = $rule['source']['id'] ?? 0;
            $sources = array_filter($catalogue, static fn($field) => $field['type'] === $target['type']);
            $ruleoptions = array_column($rule['options'] ?? [], 'target', 'source');
            $targetoptions = $target['options'] ?? [];
            $o .= $this->output->heading(get_string('mappingequivalencesof', 'auth_integracao', s($target['label'])), 4, 'mt-4');
            $o .= $this->begin_form('profilerule');
            $inputs = [
                'catalogue' => $revision,
                'profiletarget' => $profiletarget,
                'profilerevision' => institutional_actions::profile_revision($profiletargets, $profiletarget),
                'profileoptionssource' => $sourceid,
            ];
            foreach ($inputs as $name => $value) {
                $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
            $o .= $this->select_field(
                get_string('profilesource', 'auth_integracao'),
                'profilesource',
                self::field_choices($sources),
                $sourceid,
            );
            $o .= $this->select_field(
                get_string('profilefallback', 'auth_integracao'),
                'profilefallback',
                $fallbacklabels,
                $rule['fallback'] ?? 'ignore',
                false,
                '',
            );
            if ($target['type'] === 'menu') {
                $indexedoptions = [];
                foreach ($targetoptions as $index => $option) {
                    $indexedoptions[$index + 1] = $option;
                }
                $defaultindex = array_search($rule['default'] ?? null, $indexedoptions, true);
                $o .= $this->select_field(
                    get_string('profiledefaultvalue', 'auth_integracao'),
                    'profiledefault',
                    $indexedoptions,
                    $defaultindex === false ? 0 : $defaultindex,
                );
                if (!empty($sources[$sourceid]['options'])) {
                    $o .= $this->output->heading(get_string('profilematchheading', 'auth_integracao'), 6);
                    $o .= html_writer::tag('p', s(get_string('profilematchintro', 'auth_integracao')));
                    if (array_diff($sources[$sourceid]['options'], array_keys($ruleoptions))) {
                        $o .= $this->output->notification(
                            get_string('profileunmappedvalues', 'auth_integracao'),
                            notification::NOTIFY_WARNING,
                        );
                    }
                    // One group per option of this Moodle, listing the origin values that fall into it.
                    foreach ($indexedoptions as $targetindex => $targetoption) {
                        $o .= html_writer::start_tag('fieldset', ['class' => 'mb-3 auth-integracao-field']);
                        $o .= html_writer::tag('legend', s($targetoption), ['class' => 'fs-6 fw-semibold mb-1']);
                        foreach ($sources[$sourceid]['options'] as $sourceindex => $sourceoption) {
                            $checkboxid = "institutional-profilematch-$targetindex-$sourceindex";
                            $o .= html_writer::div(
                                html_writer::empty_tag('input', [
                                    'type' => 'checkbox',
                                    'name' => "profilematch[$targetindex][$sourceindex]",
                                    'id' => $checkboxid,
                                    'value' => 1,
                                    'class' => 'form-check-input',
                                    'checked' => ($ruleoptions[$sourceoption] ?? null) === $targetoption ? 'checked' : null,
                                ]) . html_writer::label(s($sourceoption), $checkboxid, false, ['class' => 'form-check-label']),
                                'form-check',
                            );
                        }
                        $o .= html_writer::end_tag('fieldset');
                    }
                }
            } else {
                $o .= $this->form_label(get_string('profiledefaultvalue', 'auth_integracao'), 'institutional-profiledefault');
                $o .= html_writer::empty_tag('input', [
                    'type' => 'text',
                    'name' => 'profiledefault',
                    'id' => 'institutional-profiledefault',
                    'class' => 'form-control mb-3',
                    'value' => $rule['default'] ?? '',
                    'maxlength' => $target['maxlen'] ?? null,
                ]);
                $o .= html_writer::start_div('form-check mb-3');
                $o .= html_writer::empty_tag('input', [
                    'type' => 'checkbox',
                    'name' => 'profilecpf',
                    'id' => 'institutional-profilecpf',
                    'class' => 'form-check-input',
                    'value' => 1,
                    'checked' => empty($rule['cpf']) ? null : 'checked',
                ]);
                $o .= html_writer::label(
                    s(get_string('profilecpfidentifier', 'auth_integracao')),
                    'institutional-profilecpf',
                    false,
                    ['class' => 'form-check-label'],
                );
                $o .= html_writer::end_div();
            }
            $o .= $this->end_form('profilemappingsave', 'btn btn-primary');
        }
        return $o;
    }

    /**
     * Renders identifier and affiliation field mapping controls.
     *
     * @param \stdClass $p Page data.
     * @return string
     */
    protected function field_mapping_block(\stdClass $p): string {
        $id = $p->id;
        $record = $p->record;
        $link = $p->link;
        $catalogue = $p->catalogue;
        $mapping = $p->mapping;
        $url = $p->url;
        $localfields = $p->localfields;
        $action = $p->action;
        $revision = hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null]));
        $o = '';
        $targetfield = $localfields[$mapping['fields']['targetaffiliation']['id'] ?? 0] ?? null;
        if (!empty($mapping['localaffiliation']) && $targetfield && $targetfield['options']) {
            $o .= $this->output->heading(get_string('localaffiliationconfig', 'auth_integracao'), 4);
            $targetoptions = $targetfield['options'];
            $snapshot = hash('sha256', serialize([$mapping['fields'] ?? [], 'local', $targetoptions]));
            $targets = array_combine(range(1, count($targetoptions)), $targetoptions);
            $saveddefault = $mapping['defaultaffiliation'] ?? '';
            $localindex = array_search($saveddefault, $targets, true);
            $o .= $this->begin_form('options');
            $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'catalogue', 'value' => $revision]);
            $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'snapshot', 'value' => $snapshot]);
            $o .= $this->select_field(
                get_string('defaultlocalaffiliation', 'auth_integracao'),
                'defaultaffiliation',
                $targets,
                $localindex === false ? 0 : $localindex,
                false,
                get_string('promptuserfirstlogin', 'auth_integracao'),
            );
            $o .= $this->end_form('institutionaloptionssave', 'btn btn-primary');
        } else {
            $sourcefield = $catalogue[$mapping['fields']['sourceaffiliation']['id'] ?? 0] ?? null;
            if ($sourcefield && $sourcefield['options'] && $targetfield && $targetfield['options']) {
                $o .= $this->output->heading(get_string('institutionaloptions', 'auth_integracao'), 4, 'mt-4');
                $sourceoptions = $sourcefield['options'];
                $targetoptions = $targetfield['options'];
                $snapshot = hash('sha256', serialize([$mapping['fields'], $sourceoptions, $targetoptions]));
                $targets = array_combine(range(1, count($targetoptions)), $targetoptions);
                $saved = array_column($mapping['options'] ?? [], 'target', 'source');
                $o .= $this->begin_form('options');
                $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'catalogue', 'value' => $revision]);
                $o .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'snapshot', 'value' => $snapshot]);
                $o .= html_writer::start_div('row mx-0');
                foreach ($sourceoptions as $index => $value) {
                    $localindex = array_search($saved[$value] ?? null, $targets, true);
                    $o .= html_writer::start_div('col-md-6');
                    $o .= $this->select_field($value, "options[$index]", $targets, $localindex === false ? 0 : $localindex);
                    $o .= html_writer::end_div();
                }
                $o .= html_writer::end_div();
                $o .= $this->end_form('institutionaloptionssave', 'btn btn-primary');
            }
        }
        return $o;
    }
}
