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

use auth_integracao\local\connection;
use auth_integracao\local\field_catalogue;
use auth_integracao\local\institutional_actions;
use auth_integracao\local\profile_mapping;

/**
 * Tests the actions posted by the institutional page and the markup they produce.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class institutional_actions_test extends \advanced_testcase {
    /** @var int Partner id. */
    private int $partnerid;

    /** @var int Local identifier field id. */
    private int $docfield;

    /** @var int Local affiliation field id. */
    private int $afilfield;

    /** @var int Cohort id. */
    private int $cohortid;

    /**
     * Creates a partner that both publishes and consults, with a stored origin catalogue.
     */
    protected function setUp(): void {
        global $DB, $CFG;

        parent::setUp();
        require_once($CFG->dirroot . '/user/profile/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->wwwroot = 'https://lms.example.test';
        $generator = $this->getDataGenerator();
        $this->docfield = (int) $generator->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'docid', 'name' => 'Document', 'param2' => 30, 'visible' => PROFILE_VISIBLE_NONE,
        ])->id;
        $this->afilfield = (int) $generator->create_custom_profile_field([
            'datatype' => 'menu', 'shortname' => 'afil', 'name' => 'Role', 'param1' => "Student\nTeacher",
        ])->id;
        $originfield = (int) $generator->create_custom_profile_field([
            'datatype' => 'menu', 'shortname' => 'origem', 'name' => 'Origin', 'param1' => "Partner", 'locked' => 1,
        ])->id;
        $this->cohortid = (int) $generator->create_cohort()->id;
        $this->partnerid = (int) $DB->insert_record('auth_integracao_partner', (object) [
            'name' => 'Partner', 'baseurl' => 'https://origin.example.test', 'canquery' => 1, 'allowquery' => 1,
            'identifiertype' => 'none', 'originfieldid' => $originfield, 'originvalue' => 'Partner',
        ]);
        $catalogue = [
            201 => ['id' => 201, 'shortname' => 'doc', 'label' => 'Doc', 'type' => 'text', 'options' => []],
            202 => [
                'id' => 202, 'shortname' => 'role', 'label' => 'Origin role', 'type' => 'menu',
                'options' => ['Aluno', 'Professor'],
            ],
        ];
        $DB->insert_record('auth_integracao_connection', (object) [
            'partnerid' => $this->partnerid,
            'profileenabled' => 1,
            'remotetoken' => \core\encryption::encrypt(str_repeat('a', 32)),
            'remotecatalogue' => json_encode($catalogue),
        ]);
    }

    /**
     * Runs an action with the given request parameters.
     *
     * @param string $action Action.
     * @param array $params Request parameters.
     * @param int $profiletarget Selected profile target.
     * @return array
     */
    private function act(string $action, array $params = [], int $profiletarget = 0): array {
        $_POST = $params;
        try {
            return institutional_actions::run($this->partnerid, $action, $profiletarget);
        } finally {
            $_POST = [];
        }
    }

    /**
     * Hash of the displayed catalogue and mapping, as posted by the forms.
     *
     * @return string
     */
    private function revision(): string {
        $link = connection::get($this->partnerid);
        return hash('sha256', serialize([$link->remotecatalogue, $link->fieldmapping ?? null]));
    }

    /**
     * Saves the identifier and affiliation selection.
     *
     * @param int $sourceaffiliation Origin affiliation field id, or the local-collection marker.
     */
    private function save_fields(int $sourceaffiliation = 202): void {
        $this->act('fields', ['catalogue' => $this->revision(), 'selection' => [
            'sourcecpf' => 201, 'targetcpf' => $this->docfield,
            'sourceaffiliation' => $sourceaffiliation, 'targetaffiliation' => $this->afilfield,
        ]]);
    }

    /**
     * Publication, pairing request and revocation work through the action dispatcher.
     */
    public function test_publication_request_and_revocation(): void {
        $this->act('publication', ['fields' => [$this->docfield], 'cohorts' => [$this->cohortid]]);
        $publication = connection::decode(connection::get($this->partnerid)->publication);
        $this->assertSame([$this->cohortid], $publication['cohorts']);

        // An autocomplete left empty posts a placeholder string, which clears the list.
        $this->act('publication', ['fields' => '_qf__force_multiselect_submission', 'cohorts' => [$this->cohortid]]);
        $publication = connection::decode(connection::get($this->partnerid)->publication);
        $this->assertSame([], $publication['fields']);
        $this->assertSame([$this->cohortid], $publication['cohorts']);

        $result = $this->act('request');
        $this->assertNotEmpty($result['requestcode']);
        $this->assertNull($result['invitation']);

        $this->act('revoke');
        $this->act('disconnect');
        $this->assertEmpty(connection::get($this->partnerid)->remotetoken);
    }

    /**
     * Mapping of identifier, affiliation values and the local-collection variant.
     */
    public function test_field_and_option_mapping(): void {
        $this->save_fields();
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame(202, $mapping['fields']['sourceaffiliation']['id']);

        $snapshot = hash('sha256', serialize([$mapping['fields'], ['Aluno', 'Professor'], ['Student', 'Teacher']]));
        $this->act('options', [
            'catalogue' => $this->revision(), 'snapshot' => $snapshot, 'options' => [0 => 1, 1 => 2],
        ]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertCount(2, $mapping['options']);

        $this->save_fields(-1);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertTrue($mapping['localaffiliation']);
        $snapshot = hash('sha256', serialize([$mapping['fields'], 'local', ['Student', 'Teacher']]));
        $this->act('options', [
            'catalogue' => $this->revision(), 'snapshot' => $snapshot, 'defaultaffiliation' => 2,
        ]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame('Teacher', $mapping['defaultaffiliation']);
    }

    /**
     * A stale form is rejected.
     */
    public function test_stale_mapping_is_rejected(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('mappingchanged', 'auth_integracao'));
        $this->act('fields', ['catalogue' => str_repeat('0', 64)]);
    }

    /**
     * Profile mapping can be enabled and rules saved, then everything renders.
     */
    public function test_profile_rules_and_page_rendering(): void {
        global $PAGE;

        $this->save_fields();
        $this->act('profilemode', ['catalogue' => $this->revision()]);
        $targets = profile_mapping::definitions();
        $institution = -102;
        $this->assertArrayHasKey($institution, $targets);
        $this->act('profilerule', [
            'catalogue' => $this->revision(),
            'profiletarget' => $institution,
            'profilerevision' => institutional_actions::profile_revision($targets, $institution),
            'profilesource' => 201,
            'profileoptionssource' => 201,
            'profilefallback' => 'declare',
        ], $institution);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertArrayHasKey($institution, $mapping['profile']);

        $menutarget = array_key_first(array_filter($targets, static fn($target) => $target['type'] === 'menu'));
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $renderer = $PAGE->get_renderer('auth_integracao');
        foreach ([$institution, $menutarget, 0] as $selected) {
            $page = institutional_actions::page_data($this->partnerid, $selected, 'destination');
            $html = $renderer->institutional_page($page);
            $this->assertStringContainsString('name="rowidentifier[' . $this->docfield . ']"', $html);
            $this->assertStringContainsString('name="rowsource[' . $institution . ']"', $html);
            if ($selected === $menutarget) {
                $this->assertStringContainsString('name="profilesource"', $html);
            } else {
                $this->assertStringNotContainsString('name="profilesource"', $html);
            }
        }
        $this->assertStringContainsString('Origin role', $html);
    }

    /**
     * Posts the single mapping table.
     *
     * @param array $values Table values.
     */
    private function save_table(array $values): void {
        $this->act('mapping', ['catalogue' => $this->revision()] + $values);
    }

    /**
     * The row marked to recognise the person keeps the identifier storage; the list row becomes a profile rule.
     */
    public function test_table_collects_identifier_locally(): void {
        $this->save_table([
            'rowidentifier' => [$this->docfield => 1],
            'rowsource' => [$this->docfield => 0, $this->afilfield => 202],
            'rowfallback' => [$this->docfield => 'declare', $this->afilfield => 'declare'],
        ]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertTrue($mapping['localcpf']);
        $this->assertSame($this->docfield, $mapping['fields']['targetcpf']['id']);
        $this->assertArrayNotHasKey('sourcecpf', $mapping['fields']);
        $this->assertArrayNotHasKey($this->docfield, $mapping['profile']);
        $this->assertSame(202, $mapping['profile'][$this->afilfield]['source']['id']);
        $this->assertArrayNotHasKey('targetaffiliation', $mapping['fields']);
    }

    /**
     * The identifier can come from an origin field of any type, and the row shows it.
     */
    public function test_table_takes_identifier_from_origin(): void {
        global $PAGE;

        $this->save_table([
            'rowidentifier' => [$this->docfield => 1],
            'rowsource' => [$this->docfield => 202],
            'rowfallback' => [$this->docfield => 'declare'],
        ]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame(202, $mapping['fields']['sourcecpf']['id']);
        $this->assertFalse($mapping['localcpf']);

        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $html = $PAGE->get_renderer('auth_integracao')->institutional_page(
            institutional_actions::page_data($this->partnerid, 0, 'destination'),
        );
        $this->assertMatchesRegularExpression(
            '/name="rowidentifier\[' . $this->docfield . '\]"[^>]*checked/',
            $html,
        );
        $this->assertStringContainsString(get_string('mappingidentifierrefuse', 'auth_integracao'), $html);
        $this->assertStringContainsString('name="rowfallback[' . $this->docfield . ']" value="declare"', $html);
        $this->assertMatchesRegularExpression(
            '/name="rowsource\[' . $this->docfield . '\]">(<option [^>]*>[^<]*<\/option>)*'
                . '<option selected="selected" value="202">/',
            $html,
        );
    }

    /**
     * A row not configured yet starts blank and must be chosen when the origin fills it.
     */
    public function test_table_requires_a_deliberate_fallback(): void {
        global $PAGE;

        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $html = $PAGE->get_renderer('auth_integracao')->institutional_page(
            institutional_actions::page_data($this->partnerid, 0, 'destination'),
        );
        $this->assertMatchesRegularExpression(
            '/name="rowfallback\[' . $this->afilfield . '\]"><option selected="selected" value="">/',
            $html,
        );

        try {
            $this->save_table(['rowsource' => [$this->afilfield => 202], 'rowfallback' => [$this->afilfield => '']]);
            $this->fail('A row filled by the origin needs a choice for when the origin sends nothing.');
        } catch (\moodle_exception $error) {
            $this->assertSame('mappingfallbackmissing', $error->errorcode);
            $this->assertStringContainsString('"Role"', institutional_actions::error_message($error, 'mapping'));
        }

        // An optional row left blank and not filled by the origin is simply not used.
        $this->save_table(['rowsource' => [$this->afilfield => 0], 'rowfallback' => [$this->afilfield => '']]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertArrayNotHasKey($this->afilfield, $mapping['profile']);
    }

    /**
     * Only one row can recognise the person.
     */
    public function test_table_accepts_one_identifier_row(): void {
        $other = (int) $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'otherdoc', 'name' => 'Other', 'param2' => 30, 'visible' => PROFILE_VISIBLE_NONE,
        ])->id;
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('mappingidentifiermultiple', 'auth_integracao'));
        $this->save_table([
            'rowidentifier' => [$this->docfield => 1, $other => 1],
            'rowsource' => [$this->docfield => 201, $other => 201],
            'rowfallback' => [$this->docfield => 'declare', $other => 'declare'],
        ]);
    }

    /**
     * A row marked to recognise the person needs an origin field or collection on this Moodle.
     */
    public function test_table_requires_identifier_source(): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('identifiersourcemissing', 'auth_integracao'));
        $this->save_table([
            'rowidentifier' => [$this->docfield => 1],
            'rowsource' => [$this->docfield => 0],
            'rowfallback' => [$this->docfield => 'ignore'],
        ]);
    }

    /**
     * A text field accepts any origin field; a list field only accepts a list.
     */
    public function test_table_matches_text_with_any_origin_field(): void {
        $this->save_table(['rowsource' => [$this->docfield => 202], 'rowfallback' => [$this->docfield => 'ignore']]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame(202, $mapping['profile'][$this->docfield]['source']['id']);

        try {
            $this->save_table(['rowsource' => [$this->afilfield => 201], 'rowfallback' => [$this->afilfield => 'ignore']]);
            $this->fail('A list field must not take a text field from the origin.');
        } catch (\moodle_exception $error) {
            $this->assertSame('mappingrowinvalid', $error->errorcode);
        }
    }

    /**
     * The affiliation row of earlier versions becomes an ordinary profile rule on upgrade.
     */
    public function test_upgrade_turns_affiliation_into_a_profile_rule(): void {
        global $DB;

        $mapping = [
            'fields' => [
                'targetaffiliation' => ['id' => $this->afilfield, 'shortname' => 'afil', 'type' => 'menu'],
                'sourceaffiliation' => ['id' => 202, 'shortname' => 'role', 'type' => 'menu'],
            ],
            'localcpf' => false,
            'localaffiliation' => false,
            'defaultaffiliation' => '',
            'options' => [['source' => 'Professor', 'target' => 'Teacher']],
        ];
        $DB->set_field('auth_integracao_connection', 'fieldmapping', json_encode($mapping), ['partnerid' => $this->partnerid]);
        $DB->set_field('auth_integracao_partner', 'targetaffiliation', 'afil', ['id' => $this->partnerid]);

        \auth_integracao\local\mapping_store::migrate_affiliation_rules();

        $saved = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $rule = $saved['profile'][$this->afilfield];
        $this->assertSame(202, $rule['source']['id']);
        $this->assertSame('declare', $rule['fallback']);
        $this->assertSame([['source' => 'Professor', 'target' => 'Teacher']], $rule['options']);
        $this->assertArrayNotHasKey('targetaffiliation', $saved['fields']);
        $this->assertTrue($saved['profilemode']);
        $this->assertNull($DB->get_field('auth_integracao_partner', 'targetaffiliation', ['id' => $this->partnerid]));
    }

    /**
     * Required fields need a value strategy and the error names the row.
     */
    public function test_table_names_the_invalid_row(): void {
        $field = $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'school', 'name' => 'School', 'required' => 1, 'visible' => 2,
        ]);
        try {
            $this->save_table(['rowsource' => [$field->id => 0], 'rowfallback' => [$field->id => 'ignore']]);
            $this->fail('A required field without a strategy must be rejected.');
        } catch (\moodle_exception $error) {
            $this->assertSame('mappingrowinvalid', $error->errorcode);
            $this->assertSame('School', $error->a);
            $this->assertStringContainsString('"School"', institutional_actions::error_message($error, 'mapping'));
        }
        $this->save_table([
            'rowsource' => [$field->id => 0],
            'rowfallback' => [$field->id => 'default'],
            'rowdefault' => [$field->id => 'Central school'],
        ]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame('default', $mapping['profile'][$field->id]['fallback']);
        $this->assertSame('Central school', $mapping['profile'][$field->id]['default']);
        $this->assertTrue($mapping['profilemode']);
    }

    /**
     * Saving the table again keeps the option equivalences of an unchanged menu row.
     */
    public function test_table_keeps_menu_equivalences(): void {
        $field = (int) $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'menu', 'shortname' => 'level', 'name' => 'Level', 'param1' => "Basic\nAdvanced",
        ])->id;
        $row = ['rowsource' => [$field => 202], 'rowfallback' => [$field => 'ignore']];
        $this->save_table($row);
        $targets = profile_mapping::definitions();
        $this->act('profilerule', [
            'catalogue' => $this->revision(),
            'profiletarget' => $field,
            'profilerevision' => institutional_actions::profile_revision($targets, $field),
            'profilesource' => 202,
            'profileoptionssource' => 202,
            'profilefallback' => 'ignore',
            'profileoptions' => [0 => 1, 1 => 2],
        ], $field);
        $this->save_table($row);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame(
            [['source' => 'Aluno', 'target' => 'Basic'], ['source' => 'Professor', 'target' => 'Advanced']],
            $mapping['profile'][$field]['options'],
        );
    }

    /**
     * Equivalences are ticked under each option of this Moodle, and several origin values can share one option.
     */
    public function test_equivalences_are_listed_by_destination_option(): void {
        global $PAGE;

        $field = (int) $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'menu', 'shortname' => 'level', 'name' => 'Level', 'param1' => "Basic\nAdvanced",
        ])->id;
        $this->save_table(['rowsource' => [$field => 202], 'rowfallback' => [$field => 'ignore']]);
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $table = fn(): string => $PAGE->get_renderer('auth_integracao')->institutional_page(
            institutional_actions::page_data($this->partnerid, 0, 'destination'),
        );
        $this->assertStringContainsString(get_string('mappingequivalencespending', 'auth_integracao'), $table());
        $targets = profile_mapping::definitions();
        $post = fn(array $match): array => $this->act('profilerule', [
            'catalogue' => $this->revision(),
            'profiletarget' => $field,
            'profilerevision' => institutional_actions::profile_revision($targets, $field),
            'profilesource' => 202,
            'profileoptionssource' => 202,
            'profilefallback' => 'ignore',
            'profilematch' => $match,
        ], $field);

        try {
            $post([1 => [0 => 1], 2 => [0 => 1]]);
            $this->fail('An origin value must belong to only one option.');
        } catch (\moodle_exception $error) {
            $this->assertSame('profileoptionduplicate', $error->errorcode);
        }

        $post([1 => [0 => 1, 1 => 1]]);
        $mapping = connection::decode(connection::get($this->partnerid)->fieldmapping);
        $this->assertSame(
            [['source' => 'Aluno', 'target' => 'Basic'], ['source' => 'Professor', 'target' => 'Basic']],
            $mapping['profile'][$field]['options'],
        );
        $this->assertStringContainsString(get_string('mappingequivalencesdone', 'auth_integracao'), $table());

        $html = $PAGE->get_renderer('auth_integracao')->institutional_page(
            institutional_actions::page_data($this->partnerid, $field, 'destination'),
        );
        $this->assertStringContainsString('<legend class="fs-6 fw-semibold mb-1">Advanced</legend>', $html);
        $this->assertMatchesRegularExpression('/name="profilematch\[1\]\[1\]"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="profilematch\[2\]\[1\]"[^>]*checked/', $html);
    }

    /**
     * Every text field offers the checkbox, and a field visible to other people is refused with the reason.
     */
    public function test_table_explains_ineligible_identifier_field(): void {
        global $PAGE;

        $public = (int) $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'publicdoc', 'name' => 'Public document', 'param2' => 30, 'visible' => 2,
        ])->id;
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $html = $PAGE->get_renderer('auth_integracao')->institutional_page(
            institutional_actions::page_data($this->partnerid, 0, 'destination'),
        );
        $this->assertStringContainsString('Public document', $html);
        $this->assertStringContainsString('name="rowidentifier[' . $public . ']"', $html);
        $this->assertStringContainsString('name="rowidentifier[' . $this->docfield . ']"', $html);

        try {
            $this->save_table([
                'rowidentifier' => [$public => 1],
                'rowsource' => [$public => 201],
                'rowfallback' => [$public => 'declare'],
            ]);
            $this->fail('A field visible to other people must not recognise the person.');
        } catch (\moodle_exception $error) {
            $this->assertSame('mappingidentifierineligible', $error->errorcode);
            $this->assertStringContainsString(
                '"Public document"',
                institutional_actions::error_message($error, 'mapping'),
            );
        }
        $this->assertStringContainsString(get_string('mappingalwayssent', 'auth_integracao'), $html);
        $this->assertStringContainsString('name="rowsource[-102]"', $html);
    }

    /**
     * An invalid request code is reported and the page still renders its forms.
     */
    public function test_invalid_request_code_renders_page_with_message(): void {
        global $PAGE;

        $_POST = [
            'sesskey' => sesskey(), 'action' => 'issue', 'requestcode' => 'not-a-valid-code',
            '_qf__auth_integracao_form_institutional_issue' => 1,
        ];
        $_REQUEST = $_POST;
        try {
            $this->act('issue', $_POST);
            $this->fail('The request code must be rejected.');
        } catch (\moodle_exception $error) {
            $message = institutional_actions::error_message($error, 'issue');
        }
        $PAGE->set_url('/auth/integracao/institutional.php', ['id' => $this->partnerid]);
        $_POST = [
            'sesskey' => sesskey(), 'action' => 'issue', 'requestcode' => 'not-a-valid-code',
            '_qf__auth_integracao_form_institutional_issue' => 1,
        ];
        $page = institutional_actions::page_data($this->partnerid, 0);
        $page->errormessage = $message;
        $html = $PAGE->get_renderer('auth_integracao')->institutional_page($page);
        $_POST = [];
        $this->assertStringContainsString($message, $html);
        $this->assertStringNotContainsString('Stack trace', $html);
    }

    /**
     * Unknown actions and exceptions are mapped to safe messages.
     */
    public function test_errors_are_translated(): void {
        $message = institutional_actions::error_message(
            new \moodle_exception('mappingchanged', 'auth_integracao'),
            'fields',
        );
        $this->assertSame(get_string('mappingchanged', 'auth_integracao'), $message);

        $this->assertStringContainsString('error:nopermissions', institutional_actions::error_message(
            new \moodle_exception('nopermissions', 'error'),
            'fields',
        ));
    }
}
