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

// Coverage is measured across the whole plugin, so tests deliberately declare no narrower coverage target.
// phpcs:disable moodle.PHPUnit.TestCaseCovers.Missing

namespace auth_integracao;

use auth_integracao\local\institutional_actions;
use auth_integracao\output\consent;

/**
 * Tests for the institutional page renderer and templates.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class institutional_page_test extends \advanced_testcase {
    /**
     * Creates a partner that publishes and consults profiles.
     *
     * @return int Partner id.
     */
    private function partner(): int {
        global $DB;

        $this->resetAfterTest();
        $partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Institution <b>B</b>', 'baseurl' => 'https://partner.example.test', 'canquery' => 1, 'allowquery' => 1,
        ]);
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $partnerid,
            'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
            'remotecatalogue' => json_encode([]),
        ]);
        return $partnerid;
    }

    /**
     * Each role has its own tab, with only its own forms, and names are escaped.
     */
    public function test_page_renders_one_role_per_tab_and_escapes_values(): void {
        global $PAGE;

        $this->setAdminUser();
        $partnerid = $this->partner();
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $partnerid]);
        $renderer = $PAGE->get_renderer('auth_integracao');

        $page = institutional_actions::page_data($partnerid, 0, 'source');
        $page->successmessage = 'Saved';
        $source = $renderer->institutional_page($page);
        $this->assertSame('source', $page->side);
        $this->assertStringContainsString('https://partner.example.test', $source);
        $this->assertStringContainsString('Saved', $source);
        $this->assertStringContainsString('institutional-requestcode', $source);
        $this->assertStringContainsString('name="action" type="hidden" value="issue"', $source);
        $this->assertStringContainsString('name="action" type="hidden" value="publication"', $source);
        $this->assertStringContainsString(get_string('sourcestep1', 'auth_integracao'), $source);
        $this->assertStringNotContainsString('name="action" value="request"', $source);
        $this->assertStringNotContainsString('<b>B</b>', $source);

        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $partnerid, 'side' => 'destination']);
        $destination = $renderer->institutional_page(institutional_actions::page_data($partnerid, 0, 'destination'));
        $this->assertStringContainsString('name="action" value="request"', $destination);
        $this->assertStringContainsString(get_string('destinationstep4', 'auth_integracao'), $destination);
        $this->assertStringNotContainsString('value="publication"', $destination);
        $this->assertStringContainsString('side=destination', $destination);
    }

    /**
     * Role tabs follow the enabled directions, and an unknown role falls back to an enabled one.
     */
    public function test_role_tabs_follow_enabled_directions(): void {
        global $DB;

        $this->setAdminUser();
        $partnerid = $this->partner();
        $record = $DB->get_record('auth_integracao_partner', ['id' => $partnerid]);
        $tabids = static fn(\stdClass $record): array => array_map(
            static fn(\tabobject $tab): string => $tab->id,
            \auth_integracao\output\partner_tabs::tabs($record),
        );
        $this->assertSame(['general', 'source', 'destination', 'accounts', 'test'], $tabids($record));
        $this->assertSame('destination', institutional_actions::resolve_side($record, 'destination'));
        $this->assertSame('source', institutional_actions::resolve_side($record, 'bogus'));

        $record->allowquery = 0;
        $this->assertSame(['general', 'destination', 'accounts', 'test'], $tabids($record));
        $this->assertSame('destination', institutional_actions::resolve_side($record, 'source'));

        $record->allowquery = 1;
        $record->canquery = 0;
        $this->assertSame(['general', 'source'], $tabids($record));
        $this->assertSame('source', institutional_actions::resolve_side($record, 'destination'));

        $record->allowquery = 0;
        $this->assertSame(['general'], $tabids($record));
        $this->assertSame('', institutional_actions::resolve_side($record, 'source'));
    }

    /**
     * An incomplete technical account shows a warning and a link to complete it.
     */
    public function test_incomplete_technical_account_links_to_its_profile(): void {
        global $DB, $PAGE;

        $this->setAdminUser();
        $partnerid = $this->partner();
        $serviceuser = $this->getDataGenerator()->create_user(['auth' => 'integracao']);
        $DB->set_field('user', 'email', '', ['id' => $serviceuser->id]);
        $DB->set_field('auth_integracao_connection', 'serviceuserid', $serviceuser->id, ['partnerid' => $partnerid]);
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $partnerid]);

        $html = $PAGE->get_renderer('auth_integracao')
            ->institutional_page(institutional_actions::page_data($partnerid, 0, 'source'));

        $this->assertStringContainsString(get_string('connectionlocalprofile', 'auth_integracao'), $html);
        $this->assertStringContainsString('/user/editadvanced.php?id=' . $serviceuser->id, $html);
    }

    /**
     * Only the consulting side is shown when publication is off.
     */
    public function test_publication_off_shows_notice_only(): void {
        global $DB, $PAGE;

        $this->setAdminUser();
        $partnerid = $this->partner();
        $DB->set_field('auth_integracao_partner', 'allowquery', 0, ['id' => $partnerid]);
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $partnerid]);

        $html = $PAGE->get_renderer('auth_integracao')
            ->institutional_page(institutional_actions::page_data($partnerid, 0));

        $this->assertStringNotContainsString('value="publication"', $html);
        $this->assertStringContainsString('name="action" value="request"', $html);
    }

    /**
     * The consent screen lists every field and escapes the partner name.
     */
    public function test_consent_template(): void {
        global $PAGE;

        $this->resetAfterTest();
        $PAGE->set_url('/auth/integracao/authorize.php');
        $partner = (object) ['name' => 'Inst <i>A</i>', 'baseurl' => 'https://partner.example.test'];
        $consent = new consent(
            $partner,
            [['name' => 'Username', 'value' => '0'], ['name' => 'Email <script>', 'value' => '']],
            new \moodle_url('/auth/integracao/authorize.php', ['request' => 'abc']),
            'fingerprint1',
            'Alex <b>Smith</b>',
            'alex@example.test',
        );

        $html = $PAGE->get_renderer('auth_integracao')->render_consent($consent);

        $this->assertStringContainsString('Username', $html);
        $this->assertStringContainsString('Email &lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('name="intent" value="approve"', $html);
        $this->assertStringContainsString('fingerprint1', $html);
        $this->assertStringContainsString('Alex &lt;b&gt;Smith&lt;/b&gt;', $html);
        $this->assertStringContainsString('alex@example.test', $html);
        $this->assertStringContainsString('<dd>0</dd>', $html);
        $this->assertStringContainsString(get_string('authorizeempty', 'auth_integracao'), $html);
        $this->assertStringContainsString('name="intent" value="switch"', $html);
        $this->assertStringContainsString('name="intent" value="decline"', $html);
    }

    /**
     * Success strings are skipped for actions that display a code.
     */
    public function test_success_strings(): void {
        $this->assertNull(institutional_actions::success_string('issue'));
        $this->assertNull(institutional_actions::success_string('request'));
        $this->assertSame('connectionrestenabled', institutional_actions::success_string('enablerest'));
        $this->assertSame('institutionalsaved', institutional_actions::success_string('fields'));
    }

    /**
     * Unknown actions are rejected.
     */
    public function test_unknown_action_is_rejected(): void {
        $this->setAdminUser();
        $partnerid = $this->partner();
        $this->expectException(\moodle_exception::class);
        institutional_actions::run($partnerid, 'nothing', 0);
    }
}
