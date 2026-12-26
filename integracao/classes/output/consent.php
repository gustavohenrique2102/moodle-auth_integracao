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

use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * Consent screen data shown to the user who is being authorised.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class consent implements renderable, templatable {
    /** @var \stdClass Partner record. */
    private \stdClass $partner;
    /** @var array[] Names and values of the shared data. */
    private array $fields;
    /** @var moodle_url Authorise page URL. */
    private moodle_url $url;
    /** @var string Consent fingerprint. */
    private string $fingerprint;
    /** @var string Full name of the signed-in account. */
    private string $accountname;
    /** @var string Email of the signed-in account. */
    private string $accountemail;

    /**
     * Constructor.
     *
     * @param \stdClass $partner Partner record.
     * @param array[] $fields Names and values of the shared data.
     * @param moodle_url $url Authorise page URL.
     * @param string $fingerprint Consent fingerprint.
     * @param string $accountname Full name of the signed-in account.
     * @param string $accountemail Email of the signed-in account.
     */
    public function __construct(
        \stdClass $partner,
        array $fields,
        moodle_url $url,
        string $fingerprint,
        string $accountname,
        string $accountemail,
    ) {
        $this->accountname = $accountname;
        $this->accountemail = $accountemail;
        $this->partner = $partner;
        $this->fields = $fields;
        $this->url = $url;
        $this->fingerprint = $fingerprint;
    }

    /**
     * Exports the template context.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $approve = new \core\output\single_button(
            new moodle_url($this->url, ['intent' => 'approve', 'consent' => $this->fingerprint]),
            get_string('authorizecontinue', 'auth_integracao'),
            'post',
            \core\output\single_button::BUTTON_PRIMARY,
        );
        $decline = new \core\output\single_button(
            new moodle_url($this->url, ['intent' => 'decline']),
            get_string('authorizedecline', 'auth_integracao'),
            'post',
        );
        return [
            'intro' => get_string('authorizeconsent', 'auth_integracao', s($this->partner->name)),
            'partnerurl' => $this->partner->baseurl,
            'accountname' => $this->accountname,
            'accountemail' => $this->accountemail,
            'fields' => array_map(static fn(array $field): array => [
                'name' => $field['name'],
                'value' => \core_text::strlen($field['value']) > 200
                    ? \core_text::substr($field['value'], 0, 200) . '…'
                    : $field['value'],
                'hasvalue' => trim($field['value']) !== '',
            ], $this->fields),
            'switchurl' => $this->url->out(false),
            'sesskey' => sesskey(),
            'approve' => $output->render($approve),
            'decline' => $output->render($decline),
        ];
    }
}
