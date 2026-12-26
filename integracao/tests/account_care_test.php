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
 * Tests for linked accounts, refused sign-ins, app access, unconfirmed access and partners that moved.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\event\access_withdrawn;
use auth_integracao\event\integration_event;
use auth_integracao\local\connection;
use auth_integracao\local\health;
use auth_integracao\local\integration_sessions;
use auth_integracao\local\linked_accounts;
use auth_integracao\local\partner_login;
use auth_integracao\local\review;
use auth_integracao\local\settings;
use auth_integracao\task\check_active_sessions;

/**
 * Cover the accounts an administrator has to look after once people already sign in through a partner.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class account_care_test extends \advanced_testcase {
    /** @var string Valid synthetic CPF #1 (passes check digits). */
    private const VALID_CPF_1 = '529.982.247-25';

    /** @var int Partner record ID. */
    private int $partnerid;

    /**
     * Configure local CPF and affiliation fields and a paired partner.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();

        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text',
            'shortname' => 'cpf',
            'name' => 'CPF',
            'locked' => 0,
            'visible' => 1,
            'param2' => 14,
        ]);
        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'menu',
            'shortname' => 'vinculo',
            'name' => 'Vínculo',
            'locked' => 1,
            'visible' => 1,
            'forceunique' => 0,
            'param1' => "Membro(a)\nServidor(a)\nEstagiário(a)",
        ]);

        $this->partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Origin Institution',
            'baseurl' => 'https://origin.example.test',
            'canquery' => 1,
            'allowquery' => 0,
            'sourcecpf' => 'partnercpf',
            'targetcpf' => 'cpf',
            'sourceaffiliation' => 'cargo',
            'targetaffiliation' => 'vinculo',
            'affiliationmap' => "Defensor => Membro(a)\nServidor => Servidor(a)",
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $this->partnerid,
            'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
        ]);
    }

    /**
     * Return a simulated verified origin response.
     *
     * @return array
     */
    private function origin_response(): array {
        return [
            'status' => 'ok',
            'subject' => 103,
            'username' => 'partneruser',
            'firstname' => 'First',
            'lastname' => 'Last',
            'email' => 'first@example.test',
            'lockedfields' => ['partnercpf'],
            'customfields' => [
                'partnercpf' => '52998224725',
                'cargo' => 'Servidor',
            ],
        ];
    }

    /**
     * Error code of a refused operation, or 'ok'.
     *
     * @param callable $operation Operation.
     * @return string
     */
    private function code(callable $operation): string {
        try {
            $operation();
            return 'ok';
        } catch (\moodle_exception $error) {
            return $error->errorcode;
        }
    }

    /**
     * Sign in with a response from the origin.
     *
     * @param array $response Origin response.
     * @param int|null $partnerid Integration.
     * @return \stdClass
     */
    private function sign_in(array $response, ?int $partnerid = null): \stdClass {
        return partner_login::accept_authorization($partnerid ?? $this->partnerid, $response + ['statusproof' => 'proof']);
    }

    /**
     * Give an account a token of the Moodle app, as a browser launch does.
     *
     * @param \stdClass $user Account.
     * @param int|null $creatorid Account that created the token.
     * @return int Token ID.
     */
    private function app_token(\stdClass $user, ?int $creatorid = null): int {
        global $DB;

        return (int) $DB->insert_record('external_tokens', (object) [
            'token' => md5(random_string()),
            'tokentype' => EXTERNAL_TOKEN_PERMANENT,
            'userid' => $user->id,
            'creatorid' => $creatorid ?? $user->id,
            'externalserviceid' => $DB->get_field('external_services', 'id', ['shortname' => 'moodle_mobile_app']),
            'contextid' => \context_system::instance()->id,
            'timecreated' => time(),
            'validuntil' => time() + 84 * DAYSECS,
        ]);
    }

    /**
     * Link of an account with the integration of the fixture.
     *
     * @param \stdClass $user Account.
     * @return \stdClass
     */
    private function identity(\stdClass $user): \stdClass {
        global $DB;

        return $DB->get_record(
            'auth_integracao_identity',
            ['userid' => $user->id, 'partnerid' => $this->partnerid],
            '*',
            MUST_EXIST,
        );
    }

    /**
     * Register a tracked browser session.
     *
     * @param \core\tests\session\mock_handler $handler Session store.
     * @param int $identityid Link.
     * @param int $userid Account.
     * @param string $sid Session.
     * @param int|null $time Start of the session.
     */
    private function browser(
        \core\tests\session\mock_handler $handler,
        int $identityid,
        int $userid,
        string $sid,
        ?int $time = null,
    ): void {
        global $DB;

        $handler->add_test_session((object) ['userid' => $userid, 'sid' => $sid]);
        $DB->insert_record('auth_integracao_session', (object) [
            'identityid' => $identityid, 'sessionhash' => hash('sha256', $sid), 'timecreated' => $time ?? time(),
        ]);
    }

    /**
     * Blocking at the origin also removes the app token, its keys and the sessions it opened.
     */
    public function test_blocked_account_loses_the_app(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $identity = $this->identity($user);
        $own = $this->app_token($user);
        $admin = $this->app_token($user, (int) get_admin()->id);
        $key = create_user_key('tool_mobile', $user->id);
        $handler = new \core\tests\session\mock_handler();
        $this->browser($handler, (int) $identity->id, (int) $user->id, 'tracked');
        $handler->add_test_session((object) ['userid' => $user->id, 'sid' => 'openedbyapp']);

        $sink = $this->redirectEvents();
        $token = connection::get($this->partnerid)->remotetoken;
        $this->assertTrue(integration_sessions::apply_status((int) $identity->id, $identity->statusproof, $token, 'suspended'));

        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $own]));
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $admin]));
        $this->assertFalse($DB->record_exists('user_private_key', ['value' => $key]));
        $this->assertFalse(\core\session\manager::session_exists('tracked'));
        $this->assertFalse(\core\session\manager::session_exists('openedbyapp'));
        $events = array_filter($sink->get_events(), static fn($e) => $e instanceof access_withdrawn);
        $this->assertCount(1, $events);
        $this->assertSame('suspended', reset($events)->other['reason']);
    }

    /**
     * The token belongs to the partner used last; another partner of the same account does not remove it.
     */
    public function test_app_follows_the_last_partner(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $identity = $this->identity($user);
        $other = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Other', 'baseurl' => 'https://other.example.test', 'canquery' => 1,
        ]);
        $DB->insert_record('auth_integracao_last_origin', (object) [
            'userid' => $user->id, 'partnerid' => $other, 'timemodified' => time(),
        ]);
        $token = $this->app_token($user);

        integration_sessions::revoke_identity((int) $identity->id);
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $token]));

        $DB->set_field('auth_integracao_last_origin', 'partnerid', $this->partnerid, ['userid' => $user->id]);
        integration_sessions::revoke_integration($this->partnerid, null, time() - HOURSECS);
        $this->assertTrue($DB->record_exists('external_tokens', ['id' => $token]));
        connection::disconnect($this->partnerid);
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $token]));
    }

    /**
     * Someone who only uses the app is also checked with the origin.
     */
    public function test_app_only_account_is_checked(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $token = $this->app_token($user);
        $DB->set_field('auth_integracao_identity', 'statuschecked', time() - 2 * HOURSECS, ['userid' => $user->id]);
        \curl::mock_response(json_encode(['status' => 'not_in_cohort']));
        (new check_active_sessions())->execute();
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $token]));
        $this->assertSame(1, (int) $this->identity($user)->originsuspended);
    }

    /**
     * A proof refused for one person does not stop the checks of the others nor count as an outage.
     */
    public function test_refused_proof_does_not_stop_the_queue(): void {
        global $DB;

        $handler = new \core\tests\session\mock_handler();
        for ($n = 1; $n <= 5; $n++) {
            $user = $this->getDataGenerator()->create_user();
            $id = (int) $DB->insert_record('auth_integracao_identity', (object) [
                'partnerid' => $this->partnerid, 'userid' => $user->id, 'originkey' => hash('sha256', (string) $n),
                'statusproof' => \core\encryption::encrypt('proof' . $n), 'statusconfirmed' => 1,
            ]);
            $this->browser($handler, $id, (int) $user->id, 'session' . $n);
        }
        // Served last in, first out.
        for ($n = 2; $n <= 5; $n++) {
            \curl::mock_response(json_encode(['status' => 'ok']));
        }
        \curl::mock_response(json_encode(['exception' => 'moodle_exception', 'errorcode' => 'connectiondenied']));
        (new check_active_sessions())->execute();
        $this->assertSame(4, $DB->count_records_select('auth_integracao_identity', 'statusconfirmed > 1'));
        $this->assertSame(0, health::failures($this->partnerid));
        $this->assertTrue(\core\session\manager::session_exists('session1'));
    }

    /**
     * Access ends only when the origin fails and the last confirmation is older than the configured time.
     */
    public function test_unconfirmed_access_ends_after_the_time_limit(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $identity = $this->identity($user);
        $handler = new \core\tests\session\mock_handler();
        $old = time() - 25 * HOURSECS;
        $this->browser($handler, (int) $identity->id, (int) $user->id, 'old', $old);
        $recent = $this->getDataGenerator()->create_user();
        $recentid = (int) $DB->insert_record('auth_integracao_identity', (object) [
            'partnerid' => $this->partnerid, 'userid' => $recent->id, 'originkey' => hash('sha256', 'recent'),
            'statusproof' => \core\encryption::encrypt('x'), 'statusconfirmed' => time() - HOURSECS,
        ]);
        $this->browser($handler, $recentid, (int) $recent->id, 'recent', $old);
        $this->expectOutputRegex('/./');

        $run = static function () use ($DB, $identity, $old): void {
            $DB->set_field('auth_integracao_identity', 'statuschecked', 0);
            $DB->set_field('auth_integracao_identity', 'statusconfirmed', $old, ['id' => $identity->id]);
            \curl::mock_response('');
            (new check_active_sessions())->execute();
        };
        set_config('maxunconfirmed', 0, 'auth_integracao');
        $run();
        $this->assertTrue(\core\session\manager::session_exists('old'));

        set_config('maxunconfirmed', 24, 'auth_integracao');
        $run();
        $this->assertFalse(\core\session\manager::session_exists('old'));
        $this->assertTrue(\core\session\manager::session_exists('recent'));
        $this->assertSame(0, (int) $this->identity($user)->originsuspended);
    }

    /**
     * An account recreated at the origin is listed, relinked by the administrator, and signs in again.
     */
    public function test_recreated_origin_account_can_be_relinked(): void {
        // Refusals roll back, which the test's own outer transaction would not survive.
        $this->preventResetByRollback();
        $user = $this->sign_in($this->origin_response());
        $response = ['subject' => 999] + $this->origin_response();
        $this->assertSame('accountreview', $this->code(fn() => $this->sign_in($response)));
        $this->assertSame('accountreview', $this->code(fn() => $this->sign_in($response)));

        $pending = review::pending($this->partnerid);
        $this->assertCount(1, $pending);
        $entry = reset($pending);
        $this->assertSame('otheroriginaccount', $entry->reason);
        $this->assertSame((int) $user->id, (int) $entry->userid);
        $this->assertSame(2, (int) $entry->attempts);

        $this->assertSame('reviewgone', $this->code(fn() => linked_accounts::relink($this->partnerid + 1, (int) $entry->id)));
        linked_accounts::relink($this->partnerid, (int) $entry->id);
        $this->assertSame(0, review::count($this->partnerid));
        $this->assertSame((int) $user->id, (int) $this->sign_in($response)->id);
        // The replaced origin account no longer opens it.
        $this->assertSame('accountreview', $this->code(fn() => $this->sign_in($this->origin_response())));
    }

    /**
     * A corrected identifier is explained, cannot be relinked, and leaves the list after the profile is updated.
     */
    public function test_changed_identifier_is_listed_until_corrected(): void {
        // Refusals roll back, which the test's own outer transaction would not survive.
        $this->preventResetByRollback();
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $response = $this->origin_response();
        $response['customfields']['partnercpf'] = '11144477735';
        $this->assertSame('accountreview', $this->code(fn() => $this->sign_in($response)));
        $pending = review::pending($this->partnerid);
        $entry = reset($pending);
        $this->assertSame('identifierchanged', $entry->reason);
        $this->assertSame('reviewgone', $this->code(fn() => linked_accounts::relink($this->partnerid, (int) $entry->id)));

        $fieldid = $DB->get_field('user_info_field', 'id', ['shortname' => 'cpf']);
        $DB->set_field('user_info_data', 'data', '111.444.777-35', ['userid' => $user->id, 'fieldid' => $fieldid]);
        \core\event\user_updated::create_from_userid($user->id)->trigger();
        $this->assertSame((int) $user->id, (int) $this->sign_in($response)->id);
        $this->assertSame(0, review::count($this->partnerid));
    }

    /**
     * Unlinking keeps the account and returns it to manual sign-in, so it is not left unusable.
     */
    public function test_unlink_keeps_a_usable_account(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $token = $this->app_token($user);
        [$found, $total] = linked_accounts::search($this->partnerid, 'FIRST@', 0);
        $this->assertSame(1, $total);
        $this->assertSame(0, linked_accounts::search($this->partnerid, '%', 0)[1]);

        $this->assertTrue(linked_accounts::unlink($this->partnerid, (int) reset($found)->id));
        $this->assertSame('manual', $DB->get_field('user', 'auth', ['id' => $user->id]));
        $this->assertFalse($DB->record_exists('external_tokens', ['id' => $token]));
        $this->assertFalse(connection::has_linked_users($this->partnerid));
        $this->assertSame('localaccountconfirmationrequired', $this->code(fn() => $this->sign_in($this->origin_response())));
    }

    /**
     * A partner that moved keeps its accounts, but an account number that now means someone else is refused.
     */
    public function test_moved_partner_keeps_accounts_and_checks_them(): void {
        global $DB;

        $user = $this->sign_in($this->origin_response());
        $mapping = connection::get($this->partnerid)->fieldmapping ?? null;
        connection::move_partner($this->partnerid, 'https://new.example.test/');
        $partner = $DB->get_record('auth_integracao_partner', ['id' => $this->partnerid]);
        $this->assertSame('https://new.example.test', $partner->baseurl);
        $this->assertSame('https://origin.example.test', $partner->identityurl);
        $link = connection::get($this->partnerid);
        $this->assertNull($link->remotetoken);
        $this->assertSame($mapping, $link->fieldmapping);
        $this->assertNull($this->identity($user)->statusproof);

        // Pair again.
        $link->remotetoken = \core\encryption::encrypt(str_repeat('c', 32));
        $link->profileenabled = 1;
        connection::save($link);

        $stranger = $this->origin_response();
        $stranger['email'] = 'stranger@example.test';
        $stranger['username'] = 'stranger';
        $stranger['customfields']['partnercpf'] = '11144477735';
        $this->assertSame('accountreview', $this->code(fn() => $this->sign_in($stranger)));
        $pending = review::pending($this->partnerid);
        $this->assertSame('movedmismatch', reset($pending)->reason);

        $this->assertSame((int) $user->id, (int) $this->sign_in($this->origin_response())->id);
        $this->assertSame(0, (int) $this->identity($user)->recheck);

        // A second move keeps the same accounts.
        connection::move_partner($this->partnerid, 'https://newer.example.test');
        $partner = $DB->get_record('auth_integracao_partner', ['id' => $this->partnerid]);
        $this->assertSame('https://origin.example.test', $partner->identityurl);
    }

    /**
     * An address already used by another partner, or invalid, is refused.
     */
    public function test_move_refuses_unusable_addresses(): void {
        // Refusals roll back, which the test's own outer transaction would not survive.
        $this->preventResetByRollback();
        global $DB;

        $DB->insert_record('auth_integracao_partner', (object) ['name' => 'Other', 'baseurl' => 'https://other.example.test']);
        $move = fn(string $url): string => $this->code(fn() => connection::move_partner($this->partnerid, $url));
        $this->assertSame('duplicateurl', $move('https://other.example.test'));
        $this->assertSame('invalidbaseurl', $move('http://plain.example.test'));
    }

    /**
     * Pages show the reviews and accounts with escaped names and an action for each.
     */
    public function test_accounts_page_output(): void {
        global $DB, $PAGE;

        $this->setAdminUser();
        $user = $this->sign_in($this->origin_response());
        $this->code(fn() => $this->sign_in(['subject' => 999] + $this->origin_response()));
        $DB->set_field('user', 'lastname', '<b>X</b>', ['id' => $user->id]);
        $url = new \moodle_url('/auth/integracao/accounts.php', ['id' => $this->partnerid]);
        $PAGE->set_url($url);
        $renderer = $PAGE->get_renderer('auth_integracao');

        $html = $renderer->pending_reviews(review::pending($this->partnerid), $url);
        $this->assertStringContainsString(get_string('reviewhelp_otheroriginaccount', 'auth_integracao'), $html);
        $this->assertStringContainsString('value="relink"', $html);
        [$accounts, $total] = linked_accounts::search($this->partnerid, '', 0);
        $html .= $renderer->linked_accounts($accounts, $total, '"><i>', $url);
        $this->assertStringContainsString('value="unlink"', $html);
        $this->assertStringNotContainsString('<b>X</b>', $html);
        $this->assertStringNotContainsString('"><i>', $html);

        $ok = $renderer->diagnostic_report(['ok' => true, 'published_field_count' => 3, 'enabled_for_login' => true]);
        $this->assertStringContainsString(get_string('testok', 'auth_integracao', 3), $ok);
        $failed = $renderer->diagnostic_report(['ok' => false, 'error_code' => 'partnernotpaired']);
        $this->assertStringContainsString(get_string('partnernotpaired', 'auth_integracao'), $failed);
    }

    /**
     * Every review reason and audit event has its texts, and events carry no profile values.
     */
    public function test_texts_exist_for_reasons_and_events(): void {
        global $CFG;

        foreach (review::REASONS as $reason) {
            $this->assertTrue(get_string_manager()->string_exists('reviewreason_' . $reason, 'auth_integracao'));
            $this->assertTrue(get_string_manager()->string_exists('reviewhelp_' . $reason, 'auth_integracao'));
        }
        foreach (glob($CFG->dirroot . '/auth/integracao/classes/event/*.php') as $file) {
            $class = '\\auth_integracao\\event\\' . basename($file, '.php');
            if (!is_subclass_of($class, integration_event::class)) {
                continue;
            }
            $sink = $this->redirectEvents();
            $class::raise(7, ['fields' => ['one', 'two']], 5);
            $events = $sink->get_events();
            $event = reset($events);
            $this->assertStringContainsString("'7'", $event->get_description());
            $this->assertStringContainsString('one, two', $event->get_description());
            $this->assertStringNotContainsString('[[', $class::get_name());
            $sink->close();
        }
    }

    /**
     * The upgrade replaces only the former default limits.
     */
    public function test_former_default_limits_are_released(): void {
        set_config('startlimitip', 10, 'auth_integracao');
        set_config('startlimitpartner', 45, 'auth_integracao');
        settings::release_former_limits();
        $this->assertSame(300, settings::get('startlimitip'));
        $this->assertSame(45, settings::get('startlimitpartner'));
    }
}
