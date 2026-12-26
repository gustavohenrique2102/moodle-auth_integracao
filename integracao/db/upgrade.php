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
 * Upgrade steps for auth_integracao.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the integration authentication plugin.
 *
 * @param int $oldversion Previously installed plugin version.
 * @return bool True on success.
 */
function xmldb_auth_integracao_upgrade($oldversion): bool {
    global $DB;

    if ($oldversion < 2026113002) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_partner');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('baseurl', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('canquery', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('allowquery', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('baseurl', XMLDB_INDEX_UNIQUE, ['baseurl']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026113002, 'auth', 'integracao');
    }

    if ($oldversion < 2026113005) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_partner');
        $sourcecpf = new xmldb_field('sourcecpf', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'allowquery');
        $targetcpf = new xmldb_field('targetcpf', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'sourcecpf');
        foreach ([$sourcecpf, $targetcpf] as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026113005, 'auth', 'integracao');
    }

    if ($oldversion < 2026120104) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_identity');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('originkey', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
        $table->add_index('originkey', XMLDB_INDEX_UNIQUE, ['originkey']);

        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120104, 'auth', 'integracao');
    }

    if ($oldversion < 2026120105) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_partner');
        $source = new xmldb_field('sourceaffiliation', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'targetcpf');
        $target = new xmldb_field('targetaffiliation', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'sourceaffiliation');
        $map = new xmldb_field('affiliationmap', XMLDB_TYPE_TEXT, null, null, null, null, null, 'targetaffiliation');
        foreach ([$source, $target, $map] as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026120105, 'auth', 'integracao');
    }

    if ($oldversion < 2026120107) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_connection');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('serviceuserid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('publication', XMLDB_TYPE_TEXT);
        $table->add_field('invitationhash', XMLDB_TYPE_CHAR, '64');
        $table->add_field('invitationuntil', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('challengehash', XMLDB_TYPE_CHAR, '64');
        $table->add_field('challengeuntil', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('remotetoken', XMLDB_TYPE_TEXT);
        $table->add_field('remotecatalogue', XMLDB_TYPE_TEXT);
        $table->add_field('fieldmapping', XMLDB_TYPE_TEXT);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('partnerid', XMLDB_KEY_FOREIGN_UNIQUE, ['partnerid'], 'auth_integracao_partner', ['id']);
        $table->add_key('serviceuserid', XMLDB_KEY_FOREIGN_UNIQUE, ['serviceuserid'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120107, 'auth', 'integracao');
    }

    if ($oldversion < 2026120110) {
        upgrade_plugin_savepoint(true, 2026120110, 'auth', 'integracao');
    }

    if ($oldversion < 2026120200) {
        $dbman = $DB->get_manager();

        $identity = new xmldb_table('auth_integracao_identity');
        $partnerid = new xmldb_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'userid');
        if (!$dbman->field_exists($identity, $partnerid)) {
            $dbman->add_field($identity, $partnerid);
            $key = new xmldb_key('partnerid', XMLDB_KEY_FOREIGN, ['partnerid'], 'auth_integracao_partner', ['id']);
            $dbman->add_key($identity, $key);
        }
        $originsuspended = new xmldb_field(
            'originsuspended',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'originkey',
        );
        if (!$dbman->field_exists($identity, $originsuspended)) {
            $dbman->add_field($identity, $originsuspended);
        }

        $connection = new xmldb_table('auth_integracao_connection');
        $invchallenge = new xmldb_field(
            'invitationchallenge',
            XMLDB_TYPE_CHAR,
            '64',
            null,
            null,
            null,
            null,
            'invitationhash',
        );
        if (!$dbman->field_exists($connection, $invchallenge)) {
            $dbman->add_field($connection, $invchallenge);
        }
        $verifier = new xmldb_field(
            'requestverifier',
            XMLDB_TYPE_TEXT,
            null,
            null,
            null,
            null,
            null,
            'invitationuntil',
        );
        if (!$dbman->field_exists($connection, $verifier)) {
            $dbman->add_field($connection, $verifier);
        }

        upgrade_plugin_savepoint(true, 2026120200, 'auth', 'integracao');
    }

    if ($oldversion < 2026120201) {
        $dbman = $DB->get_manager();
        $partners = new xmldb_table('auth_integracao_partner');
        $formats = [
            new xmldb_field('sourcecpfformat', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'both', 'affiliationmap'),
            new xmldb_field(
                'targetcpfformat',
                XMLDB_TYPE_CHAR,
                '10',
                null,
                XMLDB_NOTNULL,
                null,
                'formatted',
                'sourcecpfformat',
            ),
        ];
        foreach ($formats as $format) {
            if (!$dbman->field_exists($partners, $format)) {
                $dbman->add_field($partners, $format);
            }
        }
        $identity = new xmldb_table('auth_integracao_identity');
        $autodeclared = new xmldb_field(
            'affiliationautodeclared',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'originsuspended',
        );
        if (!$dbman->field_exists($identity, $autodeclared)) {
            $dbman->add_field($identity, $autodeclared);
        }

        $connection = new xmldb_table('auth_integracao_connection');
        $profileenabled = new xmldb_field(
            'profileenabled',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'publication',
        );
        if (!$dbman->field_exists($connection, $profileenabled)) {
            $dbman->add_field($connection, $profileenabled);
        }

        $grants = new xmldb_table('auth_integracao_authorize');
        $grants->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $grants->add_field('serviceuserid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $grants->add_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $grants->add_field('tokenid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $grants->add_field('userid', XMLDB_TYPE_INTEGER, '10');
        $grants->add_field('requesthash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $grants->add_field('codehash', XMLDB_TYPE_CHAR, '64');
        $grants->add_field('challenge', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $grants->add_field('state', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $grants->add_field('fields', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL);
        $grants->add_field('expiresat', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $grants->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $grants->add_key('serviceuserid', XMLDB_KEY_FOREIGN, ['serviceuserid'], 'user', ['id']);
        $grants->add_key('partnerid', XMLDB_KEY_FOREIGN, ['partnerid'], 'auth_integracao_partner', ['id']);
        $grants->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $grants->add_index('requesthash', XMLDB_INDEX_UNIQUE, ['requesthash']);
        $grants->add_index('codehash', XMLDB_INDEX_NOTUNIQUE, ['codehash']);
        $grants->add_index('expiresat', XMLDB_INDEX_NOTUNIQUE, ['expiresat']);
        if (!$dbman->table_exists($grants)) {
            $dbman->create_table($grants);
        }

        // A pending invitation issued for the previous service must never confer profile access.
        $DB->execute("UPDATE {auth_integracao_connection}
                         SET invitationhash = NULL, invitationchallenge = NULL, invitationuntil = NULL");
        $pairingserviceid = $DB->get_field('external_services', 'id', ['shortname' => 'auth_integracao_pairing']);
        if ($pairingserviceid) {
            $DB->delete_records('external_tokens', ['externalserviceid' => $pairingserviceid]);
        }
        \auth_integracao\local\mapping_store::migrate_partner_mappings();

        upgrade_plugin_savepoint(true, 2026120201, 'auth', 'integracao');
    }

    if ($oldversion < 2026120301) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_partner');
        $fields = [
            new xmldb_field('originfieldid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'targetcpfformat'),
            new xmldb_field('originvalue', XMLDB_TYPE_TEXT, null, null, null, null, null, 'originfieldid'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026120301, 'auth', 'integracao');
    }

    if ($oldversion < 2026120303) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_identity');
        $oldkey = new xmldb_key('userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
        $dbman->drop_key($table, $oldkey);
        $newkey = new xmldb_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $dbman->add_key($table, $newkey);
        $index = new xmldb_index('userpartner', XMLDB_INDEX_UNIQUE, ['userid', 'partnerid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026120303, 'auth', 'integracao');
    }

    if ($oldversion < 2026120304) {
        $dbman = $DB->get_manager();
        $identity = new xmldb_table('auth_integracao_identity');
        $fields = [
            new xmldb_field('statusproof', XMLDB_TYPE_TEXT, null, null, null, null, null, 'originkey'),
            new xmldb_field('statuschecked', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'statusproof'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($identity, $field)) {
                $dbman->add_field($identity, $field);
            }
        }

        $table = new xmldb_table('auth_integracao_session');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('identityid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('sessionhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('identityid', XMLDB_KEY_FOREIGN, ['identityid'], 'auth_integracao_identity', ['id']);
        $table->add_index('sessionhash', XMLDB_INDEX_UNIQUE, ['sessionhash']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('auth_integracao_field_state');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('fieldid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('method', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL);
        $table->add_field('rulehash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
        $table->add_field('valueproof', XMLDB_TYPE_TEXT);
        $table->add_field('pending', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('partnerid', XMLDB_KEY_FOREIGN, ['partnerid'], 'auth_integracao_partner', ['id']);
        $table->add_index('userfield', XMLDB_INDEX_UNIQUE, ['userid', 'fieldid']);
        $table->add_index('partnerfield', XMLDB_INDEX_NOTUNIQUE, ['partnerid', 'fieldid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('auth_integracao_last_origin');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
        $table->add_key('partnerid', XMLDB_KEY_FOREIGN, ['partnerid'], 'auth_integracao_partner', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026120304, 'auth', 'integracao');
    }

    if ($oldversion < 2026120305) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_field_state');
        $field = new xmldb_field('notified', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'pending');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120305, 'auth', 'integracao');
    }

    if ($oldversion < 2026120308) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_authorize');
        $field = new xmldb_field('openedat', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'expiresat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120308, 'auth', 'integracao');
    }

    if ($oldversion < 2026120309) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_partner');
        // Existing integrations keep validating the identifier as a CPF, as before.
        $field = new xmldb_field('identifiertype', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'br_cpf', 'targetcpfformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_plugin_savepoint(true, 2026120309, 'auth', 'integracao');
    }

    if ($oldversion < 2026120310) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_identindex');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('fieldid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('hash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_index('fieldhash', XMLDB_INDEX_UNIQUE, ['fieldid', 'hash']);
        $table->add_index('fielduser', XMLDB_INDEX_UNIQUE, ['fieldid', 'userid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        \auth_integracao\local\identifier_index::rebuild();
        upgrade_plugin_savepoint(true, 2026120310, 'auth', 'integracao');
    }

    if ($oldversion < 2026120311) {
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_connection');
        $epoch = new xmldb_field('credentialepoch', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'fieldmapping');
        if (!$dbman->field_exists($table, $epoch)) {
            $dbman->add_field($table, $epoch);
        }
        $rotated = new xmldb_field('remoterotated', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'credentialepoch');
        if (!$dbman->field_exists($table, $rotated)) {
            $dbman->add_field($table, $rotated);
        }
        upgrade_plugin_savepoint(true, 2026120311, 'auth', 'integracao');
    }

    if ($oldversion < 2026120900) {
        // Failed completion notices wait before the next attempt instead of blocking the queue.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('auth_integracao_field_state');
        $field = new xmldb_field('nextattempt', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'notified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('pending_due', XMLDB_INDEX_NOTUNIQUE, ['pending', 'notified', 'nextattempt', 'id']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_plugin_savepoint(true, 2026120900, 'auth', 'integracao');
    }

    if ($oldversion < 2026121400) {
        // The affiliation row of the mapping table became an ordinary profile rule.
        \auth_integracao\local\mapping_store::migrate_affiliation_rules();
        upgrade_plugin_savepoint(true, 2026121400, 'auth', 'integracao');
    }

    if ($oldversion < 2026122600) {
        $dbman = $DB->get_manager();
        $partner = new xmldb_table('auth_integracao_partner');
        $identityurl = new xmldb_field('identityurl', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'originvalue');
        if (!$dbman->field_exists($partner, $identityurl)) {
            $dbman->add_field($partner, $identityurl);
        }
        $identity = new xmldb_table('auth_integracao_identity');
        $fields = [
            new xmldb_field(
                'statusconfirmed',
                XMLDB_TYPE_INTEGER,
                '10',
                null,
                XMLDB_NOTNULL,
                null,
                '0',
                'affiliationautodeclared',
            ),
            new xmldb_field('recheck', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'statusconfirmed'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($identity, $field)) {
                $dbman->add_field($identity, $field);
            }
        }
        // Count the time without confirmation from the upgrade, so nobody is signed out because of it.
        $DB->set_field('auth_integracao_identity', 'statusconfirmed', time(), ['statusconfirmed' => 0]);

        $review = new xmldb_table('auth_integracao_review');
        $review->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $review->add_field('partnerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $review->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $review->add_field('otheruserid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $review->add_field('originkey', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $review->add_field('reason', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, null);
        $review->add_field('attempts', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '1');
        $review->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $review->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $review->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $review->add_key('otheruserid', XMLDB_KEY_FOREIGN, ['otheruserid'], 'user', ['id']);
        $review->add_index('partnerorigin', XMLDB_INDEX_UNIQUE, ['partnerid', 'originkey']);
        $review->add_index('timemodified', XMLDB_INDEX_NOTUNIQUE, ['timemodified']);
        if (!$dbman->table_exists($review)) {
            $dbman->create_table($review);
        }
        \auth_integracao\local\settings::release_former_limits();
        upgrade_plugin_savepoint(true, 2026122600, 'auth', 'integracao');
    }

    return true;
}
