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
 * Tests for the unidirectional institutional REST client.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\connection;
use auth_integracao\local\institutional_client;
use auth_integracao\local\partner_login;

/**
 * Verify transport handling, diagnostic redaction and response filtering in institutional_client.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class institutional_client_test extends \advanced_testcase {
    /**
     * Create a paired partner fixture with mocked in-memory REST responses.
     *
     * @param array $responses Fixture responses in order.
     * @param bool $canquery Whether outbound queries are enabled.
     * @return array{0: institutional_client, 1: int}
     */
    private function fixture(array $responses, bool $canquery = true): array {
        global $DB;

        $this->resetAfterTest();
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Partner Origin',
            'baseurl' => 'https://origin.example.test',
            'canquery' => (int) $canquery,
            'allowquery' => 0,
            'sourcecpf' => 'cpf_origem',
            'targetcpf' => 'cpf',
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid,
            'remotetoken' => \core\encryption::encrypt(str_repeat('f', 32)),
            'profileenabled' => 1,
        ]);

        $client = new class ($responses) extends institutional_client {
            /** @var array Captured requests. */
            public array $requests = [];

            /** @var array Queued responses. */
            private array $responses;

            /**
             * Initialise queued responses.
             *
             * @param array $responses Responses.
             */
            public function __construct(array $responses) {
                $this->responses = $responses;
            }

            /**
             * Intercept outbound POST calls in memory.
             *
             * @param string $baseurl Partner base URL.
             * @param string $path Endpoint path.
             * @param array $parameters Form parameters.
             * @param array|null $transport Transport trace.
             * @return array
             */
            protected function post(string $baseurl, string $path, array $parameters, ?array &$transport = null): array {
                $this->requests[] = [$baseurl . $path, $parameters];
                $transport = [
                    'endpoint' => $parameters['wsfunction'] ?? $path,
                    'http_status' => 200,
                    'curl_errno' => 0,
                    'accepted' => false,
                ];
                if (!$this->responses) {
                    throw new \coding_exception('Unexpected institutional REST call in test.');
                }
                return array_shift($this->responses);
            }
        };

        return [$client, $partnerid];
    }

    /**
     * Start and finish on the same REST service without sending a password or the verifier at the start.
     */
    public function test_authorization_requests_only_mapped_fields_and_filters_the_result(): void {
        global $DB;

        $request = str_repeat('a', 64);
        $state = str_repeat('b', 64);
        $verifier = str_repeat('c', 64);
        $code = str_repeat('d', 64);
        $challenge = hash('sha256', $verifier);
        [$client, $partnerid] = $this->fixture([['status' => 'pending', 'request' => $request], [
            'status' => 'ok',
            'subject' => 17,
            'statusproof' => 'opaque-proof',
            'username' => 'originuser',
            'firstname' => 'Maria',
            'lastname' => 'Souza',
            'email' => 'maria@example.test',
            'customfields' => [
                ['shortname' => 'cpf_origem', 'value' => '529.982.247-25', 'locked' => true],
                ['shortname' => 'unrequested', 'value' => 'should_be_ignored'],
            ],
        ]]);

        $origin = 'https://origin.example.test';
        $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid], '*', MUST_EXIST);
        $binding = partner_login::authorization_binding($partner, connection::get($partnerid)->remotetoken);
        $start = $client->start_authorization($partnerid, $challenge, $state, ['cpf_origem'], $origin, $binding);
        $result = $client->finish_authorization(
            $partnerid,
            $code,
            $verifier,
            ['cpf_origem'],
            $origin,
            $binding,
        );

        $this->assertSame($request, $start);
        $this->assertCount(2, $client->requests);
        foreach ($client->requests as [$url, $params]) {
            $this->assertSame($origin . '/webservice/rest/server.php', $url);
            $this->assertSame('auth_integracao_authenticate', $params['wsfunction']);
            $this->assertArrayNotHasKey('username', $params);
            $this->assertArrayNotHasKey('password', $params);
        }
        $this->assertSame('start', $client->requests[0][1]['action']);
        $this->assertSame($challenge, $client->requests[0][1]['challenge']);
        $this->assertSame($state, $client->requests[0][1]['state']);
        $this->assertSame(['cpf_origem'], $client->requests[0][1]['fields']);
        $this->assertArrayNotHasKey('verifier', $client->requests[0][1]);
        $this->assertSame('finish', $client->requests[1][1]['action']);
        $this->assertSame($code, $client->requests[1][1]['code']);
        $this->assertSame($verifier, $client->requests[1][1]['verifier']);
        $this->assertSame(17, $result['subject']);
        $this->assertSame(['cpf_origem'], $result['lockedfields']);
        $this->assertSame(['cpf_origem' => '529.982.247-25'], $result['customfields']);
    }

    /**
     * Administrative diagnostics fetch catalogue metadata without changing the cached catalogue.
     */
    public function test_diagnostic_reads_metadata_without_updating_the_cached_catalogue(): void {
        [$client, $partnerid] = $this->fixture([['fields' => []]]);
        $report = [];
        $client->diagnose($partnerid, $report);

        $this->assertSame('complete', $report['stage']);
        $this->assertTrue($report['paired']);
        $this->assertTrue($report['requests']['catalogue']['accepted']);
        $this->assertNull(connection::get($partnerid)->remotecatalogue);
        $json = json_encode($report, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString(str_repeat('f', 32), $json);
    }

    /**
     * A destination requests namespaced native definitions from a compatible origin.
     */
    public function test_refresh_preserves_native_field_metadata(): void {
        $native = ['id' => -101, 'shortname' => 'native:idnumber', 'label' => 'ID number', 'type' => 'text', 'options' => []];
        [$client, $partnerid] = $this->fixture([['fields' => [$native]]]);
        $client->refresh_catalogue($partnerid);
        $this->assertSame(1, $client->requests[0][1]['includenative']);
        $this->assertSame(
            [-101 => $native],
            connection::decode(connection::get($partnerid)->remotecatalogue),
        );
    }

    /**
     * Unpaired or outbound-disabled partners are rejected before making network calls.
     */
    public function test_rejects_disabled_or_unpaired_partner(): void {
        global $DB;
        [$client, $partnerid] = $this->fixture([], false);
        try {
            $client->start_authorization($partnerid, str_repeat('a', 64), str_repeat('b', 64), [], '', '');
            $this->fail('Disabled partner should be rejected.');
        } catch (\moodle_exception $e) {
            $this->assertSame('partnerdisabled', $e->errorcode);
        }

        connection::disconnect($partnerid);
        $DB->set_field('auth_integracao_partner', 'canquery', 1, ['id' => $partnerid]);
        $report = [];
        $this->expectException(\moodle_exception::class);
        $client->diagnose($partnerid, $report);
    }

    /**
     * A replaced mapping invalidates an in-progress browser authorization before sending any secrets.
     */
    public function test_rejects_a_changed_authorization_binding(): void {
        global $DB;

        [$client, $partnerid] = $this->fixture([]);
        $partner = $DB->get_record('auth_integracao_partner', ['id' => $partnerid], '*', MUST_EXIST);
        $binding = partner_login::authorization_binding($partner, connection::get($partnerid)->remotetoken);
        $DB->set_field('auth_integracao_partner', 'sourcecpf', 'cpf_novo', ['id' => $partnerid]);

        $this->expectExceptionMessage(get_string('authorizationexpired', 'auth_integracao'));
        $client->finish_authorization($partnerid, str_repeat('a', 64), str_repeat('b', 64), [], $partner->baseurl, $binding);
    }
}
