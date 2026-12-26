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
 * Log in through a configured partner Moodle, supporting local completion when the origin omits fields.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use auth_integracao\event\login_refused;
use auth_integracao\form\complete_profile;
use auth_integracao\form\login;
use auth_integracao\local\connection;
use auth_integracao\local\integration_sessions;
use auth_integracao\local\institutional_client;
use auth_integracao\local\last_origin;
use auth_integracao\local\partner_login;
use auth_integracao\local\rate_limiter;
use auth_integracao\local\review_exception;
use auth_integracao\local\settings;

// phpcs:ignore moodle.Files.RequireLogin.Missing -- This page authenticates users before creating a session.
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/login/lib.php');

// Audit every refusal at the end of the flow; the reason is a fixed code, never a profile value.
$refused = static function (int $partnerid, moodle_exception $error): void {
    login_refused::raise($partnerid, [
        'reason' => $error instanceof review_exception
            ? $error->reason
            : ($error->module === 'auth_integracao' ? $error->errorcode : 'unexpected'),
    ], $error->userid ?? null);
};

$confirmaccount = optional_param('confirmaccount', false, PARAM_BOOL);
$complete = optional_param('complete', false, PARAM_BOOL);
$alreadyloggedin = isloggedin() && !isguestuser();
$confirmedcompletion = $complete && $alreadyloggedin
    && (int) ($SESSION->auth_integracao_pending['confirmeduserid'] ?? 0) === (int) $USER->id;
if (!is_enabled_auth('integracao') || ($alreadyloggedin && !$confirmaccount && !$confirmedcompletion)) {
    redirect(get_login_url());
}
$partners = partner_login::available_partners();
if (!$partners) {
    redirect(get_login_url());
}

if (!str_starts_with($CFG->wwwroot, 'https://') && !(defined('BEHAT_SITE_RUNNING') && BEHAT_SITE_RUNNING)) {
    throw new moodle_exception('partnerloginhttps', 'auth_integracao');
}

$PAGE->set_url('/auth/integracao/login.php', $complete ? ['complete' => 1] : ($confirmaccount ? ['confirmaccount' => 1] : []));
$PAGE->set_context(context_system::instance());
$PAGE->set_pagelayout('login');
$PAGE->set_cacheable(false);
$PAGE->set_title(get_string('pluginname', 'auth_integracao'));
$PAGE->set_heading(format_string($SITE->fullname));
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: frame-ancestors 'none'", false);

$finishlogin = static function (stdClass $user, int $partnerid, string $binding, bool $proof = false) use ($DB): void {
    $identityid = (int) $DB->get_field('auth_integracao_identity', 'id', [
        'userid' => $user->id,
        'partnerid' => $partnerid,
    ], MUST_EXIST);
    complete_user_login($user);
    try {
        integration_sessions::track($identityid, (int) $user->id, $binding);
        if (!$proof) {
            last_origin::record((int) $user->id, $partnerid);
        }
    } catch (moodle_exception $error) {
        \core\session\manager::terminate_current();
        throw $error;
    }
    \core\session\manager::apply_concurrent_login_limit($user->id, session_id());
};

if ($confirmaccount) {
    $confirmation = $SESSION->auth_integracao_confirmation ?? null;
    if (!is_array($confirmation) || ($confirmation['expires'] ?? 0) <= time()) {
        unset($SESSION->auth_integracao_confirmation);
        redirect(get_login_url());
    }
    require_login(null, false);
    if (
        \core\session\manager::is_loggedinas() || isguestuser() || is_siteadmin()
        || (int) $USER->id !== $confirmation['candidateid']
    ) {
        unset($SESSION->auth_integracao_confirmation);
        throw new moodle_exception('accountreview', 'auth_integracao');
    }
    if (data_submitted()) {
        require_sesskey();
        unset($SESSION->auth_integracao_confirmation);
        $diagnostic = null;
        $pending = null;
        try {
            $user = partner_login::accept_authorization(
                $confirmation['partnerid'],
                $confirmation['authorization'],
                $diagnostic,
                $pending,
                $confirmation['baseurl'],
                $confirmation['binding'],
                (int) $USER->id,
            );
        } catch (moodle_exception $error) {
            if ($error->module === 'auth_integracao' && $error->errorcode === 'localcompletionrequired' && $pending) {
                $SESSION->auth_integracao_pending = $pending;
                redirect(new moodle_url('/auth/integracao/login.php', ['complete' => 1]));
            }
            $refused((int) $confirmation['partnerid'], $error);
            throw $error;
        }
        // The former local sign-in method no longer governs the converted account.
        if (!empty($confirmation['conversion'])) {
            \core\session\manager::kill_user_sessions($user->id, session_id());
        }
        $finishlogin($user, (int) $confirmation['partnerid'], $confirmation['binding']);
        redirect(core_login_get_return_url());
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('localaccountconfirmationheading', 'auth_integracao'), 2);
    echo html_writer::tag('p', s(get_string('localaccountconfirmationinfo', 'auth_integracao')));
    echo $OUTPUT->single_button($PAGE->url, get_string('continue'), 'post');
    echo $OUTPUT->footer();
    exit;
}

$code = optional_param('code', null, PARAM_RAW);
$state = optional_param('state', null, PARAM_RAW);
if (optional_param('declined', false, PARAM_BOOL) && $code === null) {
    $flow = $SESSION->auth_integracao_authorization ?? null;
    if (is_array($flow) && $flow['expires'] > time() && $state !== null && hash_equals($flow['state'], $state)) {
        unset($SESSION->auth_integracao_authorization);
        $SESSION->auth_integracao_loginerror = 'authorizationdeclined';
    }
    redirect(new moodle_url('/auth/integracao/login.php'));
}
if ($code !== null || $state !== null) {
    $flow = $SESSION->auth_integracao_authorization ?? null;
    if (
        !is_array($flow) || $flow['expires'] <= time()
        || $state === null || !hash_equals($flow['state'], $state)
        || $code === null || strlen($code) !== 64 || !ctype_xdigit($code)
    ) {
        $SESSION->auth_integracao_loginerror = 'authorizationexpired';
        redirect(new moodle_url('/auth/integracao/login.php'));
    }

    // Consume only the request for this session. Do not let an unrelated callback discard an active request.
    unset($SESSION->auth_integracao_authorization);
    $confirmation = $SESSION->auth_integracao_confirmation ?? null;
    $isproof = is_array($confirmation) && ($confirmation['expires'] ?? 0) > time();
    $diagnostic = null;
    $pending = null;
    try {
        $result = (new institutional_client())->finish_authorization(
            $flow['partnerid'],
            $code,
            $flow['verifier'],
            $flow['fields'],
            $flow['url'],
            $flow['binding'],
        );
        $user = partner_login::accept_authorization(
            $flow['partnerid'],
            $result,
            $diagnostic,
            $pending,
            $flow['url'],
            $flow['binding'],
            proofuserid: $isproof ? (int) $confirmation['candidateid'] : null,
        );
    } catch (moodle_exception $error) {
        $reason = $error->module === 'auth_integracao' ? $error->errorcode : 'unexpected';
        if ($reason === 'localaccountconfirmationrequired' && is_array($pending)) {
            $SESSION->auth_integracao_confirmation = $pending;
            redirect(new moodle_url('/auth/integracao/login.php', ['confirmaccount' => 1]));
        }
        if ($reason === 'localcompletionrequired' && is_array($pending)) {
            $SESSION->auth_integracao_pending = $pending;
            redirect(new moodle_url('/auth/integracao/login.php', ['complete' => 1]));
        }
        $refused((int) $flow['partnerid'], $error);
        $publicerrors = [
            'accountreview', 'authorizationexpired', 'originidentifierinvalid', 'originsuspended', 'originnotincohort',
        ];
        if ($reason === 'origincpfmissing') {
            $reason = 'originidentifierinvalid';
        }
        $SESSION->auth_integracao_loginerror = in_array($reason, $publicerrors, true) ? $reason : 'partnerloginfailed';
        redirect(new moodle_url('/auth/integracao/login.php'));
    }

    $finishlogin($user, (int) $flow['partnerid'], $flow['binding'], $isproof);
    if ($isproof) {
        redirect(new moodle_url('/auth/integracao/login.php', ['confirmaccount' => 1]));
    }
    redirect(core_login_get_return_url());
}

// Step 2 (optional): Complete locally required fields when the origin institution does not collect them.
if ($complete) {
    $pending = $SESSION->auth_integracao_pending ?? null;
    if (!is_array($pending) || ($pending['expires'] ?? 0) < time()) {
        unset($SESSION->auth_integracao_pending);
        $SESSION->auth_integracao_loginerror = 'localcompletionexpired';
        redirect(new moodle_url('/auth/integracao/login.php'));
    }

    $completionform = new complete_profile(new moodle_url('/auth/integracao/login.php', ['complete' => 1]), $pending);
    if ($completionform->is_cancelled()) {
        unset($SESSION->auth_integracao_pending);
        redirect(new moodle_url('/auth/integracao/login.php'));
    }
    $completionerror = null;
    if ($data = $completionform->get_data()) {
        try {
            $user = partner_login::complete_local_fields(
                $pending,
                $data->cpf ?? null,
                $data->affiliation ?? null,
                (array) ($data->completion ?? []),
            );
            unset($SESSION->auth_integracao_pending);
            if (!empty($pending['conversion'])) {
                \core\session\manager::kill_user_sessions($user->id, session_id());
            }
            $finishlogin($user, (int) $pending['partnerid'], $pending['binding']);
            redirect(core_login_get_return_url());
        } catch (moodle_exception $error) {
            $reason = $error->module === 'auth_integracao' ? $error->errorcode : 'unexpected';
            // phpcs:ignore moodle.PHP.ForbiddenFunctions.FoundWithAlternative -- Keep details out of browser debugging output.
            error_log("[auth_integracao] Local completion failed: $reason");
            $refused((int) $pending['partnerid'], $error);
            if (in_array($reason, ['invalidlocalcpf', 'invalidlocalaffiliation', 'accountreview', 'mappinginvalid'], true)) {
                $completionerror = get_string($reason, 'auth_integracao');
            } else {
                unset($SESSION->auth_integracao_pending);
                $SESSION->auth_integracao_loginerror = 'partnerloginfailed';
                redirect(new moodle_url('/auth/integracao/login.php'));
            }
        }
    }

    echo $OUTPUT->header();
    echo html_writer::start_div('w-100', ['id' => 'auth-integracao-login']);
    echo $OUTPUT->heading(get_string('completeprofileheading', 'auth_integracao'), 2, 'mb-3');
    echo html_writer::tag('p', s(get_string('completeprofileintro', 'auth_integracao')), ['class' => 'mb-4']);
    if ($completionerror !== null) {
        echo html_writer::div(
            s($completionerror),
            'alert alert-danger position-static',
            ['id' => 'auth-integracao-login-error', 'role' => 'alert'],
        );
    }
    $completionform->display();
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

$options = [];
foreach ($partners as $partner) {
    $options[$partner->id] = $partner->name;
}
$form = new login($PAGE->url, $options);
if ($form->is_cancelled()) {
    redirect(get_login_url());
}
if ($data = $form->get_data()) {
    require_sesskey();
    $partnerid = (int) ($data->partnerid ?? 0);
    if (!isset($partners[$partnerid])) {
        $SESSION->auth_integracao_loginerror = 'partnerloginfailed';
        redirect($PAGE->url);
    }
    $now = time();
    if ($now < ($SESSION->auth_integracao_next_start ?? 0)) {
        $SESSION->auth_integracao_loginerror = 'authorizationretry';
        redirect($PAGE->url);
    }
    $SESSION->auth_integracao_next_start = $now + 2;
    if (
        !rate_limiter::hit('start_ip', getremoteaddr() ?: 'unknown', settings::get('startlimitip'), 5 * MINSECS)
        || !rate_limiter::hit('start_partner', (string) $partnerid, settings::get('startlimitpartner'), MINSECS)
    ) {
        $SESSION->auth_integracao_loginerror = 'startratelimited';
        redirect($PAGE->url);
    }

    unset($SESSION->auth_integracao_authorization, $SESSION->auth_integracao_pending);
    $partner = $partners[$partnerid];
    $link = connection::get($partnerid);
    $verifier = bin2hex(random_bytes(32));
    $state = bin2hex(random_bytes(32));
    $fields = partner_login::requested_fields($partner);
    $binding = partner_login::authorization_binding($partner, (string) ($link->remotetoken ?? ''));
    try {
        $request = (new institutional_client())->start_authorization(
            $partnerid,
            hash('sha256', $verifier),
            $state,
            $fields,
            $partner->baseurl,
            $binding,
        );
    } catch (moodle_exception $error) {
        $publicerrors = ['authorizationlimit', 'originunavailable'];
        $SESSION->auth_integracao_loginerror = $error->module === 'auth_integracao'
            && in_array($error->errorcode, $publicerrors, true) ? $error->errorcode : 'partnerloginfailed';
        redirect($PAGE->url);
    }

    $SESSION->auth_integracao_authorization = [
        'partnerid' => $partnerid,
        'url' => $partner->baseurl,
        'binding' => $binding,
        'fields' => $fields,
        'verifier' => $verifier,
        'state' => $state,
        'expires' => time() + 10 * MINSECS,
    ];
    redirect(new moodle_url($partner->baseurl . '/auth/integracao/authorize.php', ['request' => $request]));
}

$loginerror = $SESSION->auth_integracao_loginerror ?? null;
unset($SESSION->auth_integracao_loginerror);

echo $OUTPUT->header();
echo html_writer::start_div('w-100', ['id' => 'auth-integracao-login']);
echo $OUTPUT->heading(get_string('pluginname', 'auth_integracao'), 2, 'mb-3');
if ($loginerror !== null) {
    echo html_writer::div(
        s(get_string($loginerror, 'auth_integracao')),
        'alert alert-danger position-static',
        ['id' => 'auth-integracao-login-error', 'role' => 'alert'],
    );
}
$form->display();
echo html_writer::end_div();
echo $OUTPUT->footer();
