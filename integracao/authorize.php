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
 * Ask an authenticated origin user to approve a partner sign-in.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use auth_integracao\local\authorization;

$request = required_param('request', PARAM_ALPHANUM);
$url = new moodle_url('/auth/integracao/authorize.php', ['request' => $request]);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_cacheable(false);
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: frame-ancestors 'none'", false);

// The request outlives the sign-in only if the user actually reached this page.
authorization::open($request);

// A guest session cannot approve anything: offer the sign-in page instead of a refusal at the end.
if (isguestuser()) {
    $SESSION->wantsurl = $url->out(false);
    redirect(get_login_url());
}

// Allow Moodle's normal authentication, policy and MFA checks to establish the user session.
require_login(null, false);
if (\core\session\manager::is_loggedinas()) {
    throw new moodle_exception('authorizeineligible', 'auth_integracao');
}
if (data_submitted()) {
    require_sesskey();
    $intent = required_param('intent', PARAM_ALPHA);
    if ($intent === 'decline') {
        redirect(authorization::decline($request));
    }
    if ($intent === 'switch') {
        // The same request is kept, so the right person signs in and continues from here.
        require_logout();
        redirect($url);
    }
    if ($intent !== 'approve') {
        throw new moodle_exception('authorizerequestinvalid', 'auth_integracao');
    }
    try {
        redirect(authorization::approve($request, (int) $USER->id, required_param('consent', PARAM_ALPHANUM)));
    } catch (moodle_exception $error) {
        if ($error->errorcode !== 'authorizechanged') {
            throw $error;
        }
        redirect($url, get_string('authorizechanged', 'auth_integracao'), null, \core\output\notification::NOTIFY_WARNING);
    }
}

$consent = authorization::consent_for_request($request, (int) $USER->id);
$fields = [
    ['name' => get_string('fullname'), 'value' => fullname($USER)],
    ['name' => get_string('email'), 'value' => $USER->email],
    ['name' => get_string('username'), 'value' => $USER->username],
    ['name' => get_string('authorizeaccountid', 'auth_integracao'), 'value' => (string) $USER->id],
];
foreach ($consent['fields'] as $index => $name) {
    $fields[] = ['name' => $name, 'value' => $consent['values'][$index]];
}
$heading = get_string('authorizeheading', 'auth_integracao');
$PAGE->set_title($heading);
$PAGE->set_heading($heading);
echo $OUTPUT->header();
echo $OUTPUT->heading($heading, 2, 'mb-3');
echo $PAGE->get_renderer('auth_integracao')->render_consent(new \auth_integracao\output\consent(
    $consent['partner'],
    $fields,
    $url,
    $consent['fingerprint'],
    fullname($USER),
    $USER->email,
));
echo $OUTPUT->footer();
