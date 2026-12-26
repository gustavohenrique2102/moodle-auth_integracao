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
 * Privacy Subsystem implementation for auth_integracao.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\privacy;

use auth_integracao\local\integration_sessions;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\plugin\provider as plugin_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Describe and manage personal data stored or exchanged by auth_integracao.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    core_userlist_provider,
    plugin_provider {
    /** @var string[] Tables scoped to a destination user ID. */
    private const PERSONAL_TABLES = [
        'auth_integracao_identity',
        'auth_integracao_field_state',
        'auth_integracao_last_origin',
        'auth_integracao_identindex',
        'auth_integracao_review',
    ];

    /**
     * Describe stored tables, core subsystems and external partner exchanges.
     *
     * @param collection $collection Metadata collection.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('auth_integracao_identity', [
            'userid' => 'privacy:metadata:identity:userid',
            'partnerid' => 'privacy:metadata:identity:partnerid',
            'originkey' => 'privacy:metadata:identity:originkey',
            'originsuspended' => 'privacy:metadata:identity:originsuspended',
            'statuschecked' => 'privacy:metadata:identity:statuschecked',
            'statusproof' => 'privacy:metadata:identity:statusproof',
            'affiliationautodeclared' => 'privacy:metadata:identity:affiliationautodeclared',
            'statusconfirmed' => 'privacy:metadata:identity:statusconfirmed',
            'recheck' => 'privacy:metadata:identity:recheck',
        ], 'privacy:metadata:identity');

        $collection->add_database_table('auth_integracao_connection', [
            'partnerid' => 'privacy:metadata:identity:partnerid',
            'serviceuserid' => 'privacy:metadata:connection:serviceuserid',
        ], 'privacy:metadata:connection');

        $collection->add_database_table('auth_integracao_authorize', [
            'userid' => 'privacy:metadata:authorize:userid',
            'serviceuserid' => 'privacy:metadata:authorize:serviceuserid',
            'partnerid' => 'privacy:metadata:authorize:partnerid',
            'expiresat' => 'privacy:metadata:authorize:expiresat',
        ], 'privacy:metadata:authorize');
        $collection->add_database_table('auth_integracao_session', [
            'identityid' => 'privacy:metadata:session:identityid',
            'sessionhash' => 'privacy:metadata:session:sessionhash',
            'timecreated' => 'privacy:metadata:session:timecreated',
        ], 'privacy:metadata:session');
        $collection->add_database_table('auth_integracao_field_state', [
            'userid' => 'privacy:metadata:identity:userid',
            'partnerid' => 'privacy:metadata:identity:partnerid',
            'fieldid' => 'privacy:metadata:fieldstate:fieldid',
            'method' => 'privacy:metadata:fieldstate:method',
            'rulehash' => 'privacy:metadata:fieldstate:rulehash',
            'valueproof' => 'privacy:metadata:fieldstate:valueproof',
            'pending' => 'privacy:metadata:fieldstate:pending',
            'notified' => 'privacy:metadata:fieldstate:notified',
            'timemodified' => 'privacy:metadata:fieldstate:timemodified',
        ], 'privacy:metadata:fieldstate');
        $collection->add_database_table('auth_integracao_last_origin', [
            'userid' => 'privacy:metadata:identity:userid',
            'partnerid' => 'privacy:metadata:identity:partnerid',
            'timemodified' => 'privacy:metadata:lastorigin:timemodified',
        ], 'privacy:metadata:lastorigin');

        $collection->add_database_table('auth_integracao_identindex', [
            'userid' => 'privacy:metadata:identity:userid',
            'fieldid' => 'privacy:metadata:identindex:fieldid',
            'hash' => 'privacy:metadata:identindex:hash',
        ], 'privacy:metadata:identindex');

        $collection->add_database_table('auth_integracao_review', [
            'userid' => 'privacy:metadata:review:userid',
            'otheruserid' => 'privacy:metadata:review:otheruserid',
            'partnerid' => 'privacy:metadata:identity:partnerid',
            'originkey' => 'privacy:metadata:identity:originkey',
            'reason' => 'privacy:metadata:review:reason',
            'attempts' => 'privacy:metadata:review:attempts',
            'timemodified' => 'privacy:metadata:review:timemodified',
        ], 'privacy:metadata:review');

        $collection->add_subsystem_link('core_user', [], 'privacy:metadata:user');

        $collection->add_external_location_link('partner', [
            'subject' => 'privacy:metadata:partner:subject',
            'username' => 'privacy:metadata:partner:username',
            'firstname' => 'privacy:metadata:partner:firstname',
            'lastname' => 'privacy:metadata:partner:lastname',
            'email' => 'privacy:metadata:partner:email',
            'customfields' => 'privacy:metadata:partner:customfields',
        ], 'privacy:metadata:partner');

        return $collection;
    }

    /**
     * Find contexts holding user data for the given user ID.
     *
     * @param int $userid Moodle user ID.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::PERSONAL_TABLES as $table) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                  WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid = :userid
                    AND EXISTS (SELECT 1 FROM {{$table}} i WHERE i.userid = ctx.instanceid)",
                ['contextlevel' => CONTEXT_USER, 'userid' => $userid],
            );
        }
        $contextlist->add_from_sql(
            'SELECT ctx.id FROM {context} ctx
              WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid = :userid
                AND EXISTS (SELECT 1 FROM {auth_integracao_review} r WHERE r.otheruserid = ctx.instanceid)',
            ['contextlevel' => CONTEXT_USER, 'userid' => $userid],
        );
        $contextlist->add_from_sql(
            'SELECT ctx.id FROM {context} ctx
              WHERE ctx.contextlevel = :contextlevel AND ctx.instanceid = :userid
                AND EXISTS (
                    SELECT 1 FROM {auth_integracao_authorize} a
                     WHERE a.userid = ctx.instanceid OR a.serviceuserid = ctx.instanceid
                )',
            ['contextlevel' => CONTEXT_USER, 'userid' => $userid],
        );
        $contextlist->add_from_sql(
            'SELECT ctx.id
               FROM {context} ctx
               JOIN {auth_integracao_connection} c ON c.serviceuserid = ctx.instanceid
              WHERE ctx.contextlevel = :contextlevel AND c.serviceuserid = :userid',
            ['contextlevel' => CONTEXT_USER, 'userid' => $userid],
        );
        return $contextlist;
    }

    /**
     * Find users with data in a specific context.
     *
     * @param userlist $userlist Context and user list.
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_user) {
            foreach (self::PERSONAL_TABLES as $table) {
                $userlist->add_from_sql(
                    'userid',
                    "SELECT userid FROM {{$table}} WHERE userid = :userid",
                    ['userid' => $context->instanceid],
                );
            }
            $userlist->add_from_sql(
                'otheruserid',
                'SELECT otheruserid FROM {auth_integracao_review} WHERE otheruserid = :userid',
                ['userid' => $context->instanceid],
            );
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {auth_integracao_authorize} WHERE userid = :userid',
                ['userid' => $context->instanceid],
            );
            $userlist->add_from_sql(
                'serviceuserid',
                'SELECT serviceuserid FROM {auth_integracao_authorize} WHERE serviceuserid = :serviceuserid',
                ['serviceuserid' => $context->instanceid],
            );
            $userlist->add_from_sql(
                'serviceuserid',
                'SELECT serviceuserid FROM {auth_integracao_connection} WHERE serviceuserid = :serviceuserid',
                ['serviceuserid' => $context->instanceid],
            );
        }
    }

    /**
     * Export the linked identity from the approved personal context.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_user && (int) $context->instanceid === (int) $contextlist->get_user()->id) {
                $identities = $DB->get_records(
                    'auth_integracao_identity',
                    ['userid' => $context->instanceid],
                    'id ASC',
                    'id, userid, partnerid, originsuspended, statuschecked, affiliationautodeclared, statusconfirmed, recheck',
                );
                if ($identities) {
                    foreach ($identities as $identity) {
                        unset($identity->id);
                    }
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'auth_integracao')],
                        (object) ['identities' => array_values($identities)],
                    );
                    self::export_tracked_sessions($context);
                }
                $technicalassociation = $DB->get_record(
                    'auth_integracao_connection',
                    ['serviceuserid' => $context->instanceid],
                    'partnerid, serviceuserid',
                );
                if ($technicalassociation) {
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'auth_integracao'), get_string('privacy:metadata:connection', 'auth_integracao')],
                        $technicalassociation,
                    );
                }
                $grants = $DB->get_records_select(
                    'auth_integracao_authorize',
                    'userid = :userid OR serviceuserid = :serviceuserid',
                    ['userid' => $context->instanceid, 'serviceuserid' => $context->instanceid],
                    'id ASC',
                    'id, partnerid, expiresat',
                );
                if ($grants) {
                    $data = array_map(static function ($grant): \stdClass {
                        return (object) ['partnerid' => $grant->partnerid, 'expiresat' => $grant->expiresat];
                    }, array_values($grants));
                    writer::with_context($context)->export_data(
                        [get_string('pluginname', 'auth_integracao'), get_string('authorizeheading', 'auth_integracao')],
                        (object) ['grants' => $data],
                    );
                }
                self::export_profile_history($context);
                self::export_reviews($context);
            }
        }
    }

    /**
     * Export only the integration and creation time for institutional session tracking.
     *
     * @param \context_user $context Approved personal context.
     */
    private static function export_tracked_sessions(\context_user $context): void {
        global $DB;

        $sessions = $DB->get_records_sql(
            'SELECT s.id, i.partnerid, s.timecreated
               FROM {auth_integracao_session} s
               JOIN {auth_integracao_identity} i ON i.id = s.identityid
              WHERE i.userid = :userid
           ORDER BY s.id',
            ['userid' => $context->instanceid],
        );
        if ($sessions) {
            foreach ($sessions as $session) {
                unset($session->id);
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'auth_integracao'), get_string('privacy:metadata:session', 'auth_integracao')],
                (object) ['sessions' => array_values($sessions)],
            );
        }
    }

    /**
     * Export a user's profile provenance and last integration without confidential proofs.
     *
     * @param \context_user $context Approved personal context.
     */
    private static function export_profile_history(\context_user $context): void {
        global $DB;

        $params = ['userid' => $context->instanceid];
        $state = $DB->get_records(
            'auth_integracao_field_state',
            $params,
            'fieldid ASC',
            'fieldid, partnerid, method, pending, notified, timemodified',
        );
        $path = [get_string('pluginname', 'auth_integracao')];
        if ($state) {
            writer::with_context($context)->export_data(
                [...$path, get_string('privacy:metadata:fieldstate', 'auth_integracao')],
                (object) ['fields' => array_values($state)],
            );
        }
        $origin = $DB->get_record('auth_integracao_last_origin', $params, 'partnerid, timemodified');
        if ($origin) {
            writer::with_context($context)->export_data(
                [...$path, get_string('privacy:metadata:lastorigin', 'auth_integracao')],
                $origin,
            );
        }
    }

    /**
     * Export the refused sign-ins that involve this account, without naming the other account.
     *
     * @param \context_user $context Approved personal context.
     */
    private static function export_reviews(\context_user $context): void {
        global $DB;

        $reviews = $DB->get_records_select(
            'auth_integracao_review',
            'userid = :userid OR otheruserid = :otheruserid',
            ['userid' => $context->instanceid, 'otheruserid' => $context->instanceid],
            'id ASC',
            'id, partnerid, reason, attempts, timemodified',
        );
        if ($reviews) {
            foreach ($reviews as $review) {
                unset($review->id);
            }
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'auth_integracao'), get_string('privacy:metadata:review', 'auth_integracao')],
                (object) ['reviews' => array_values($reviews)],
            );
        }
    }

    /**
     * Erase identity data and retire any technical association in the personal context.
     *
     * @param \context $context Context to erase.
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if (!$context instanceof \context_user) {
            return;
        }
        $userid = (int) $context->instanceid;
        $lock = \core\lock\lock_config::get_lock_factory('auth_integracao')->get_lock('accounts', 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                $identityids = $DB->get_fieldset_select(
                    'auth_integracao_identity',
                    'id',
                    'userid = :userid',
                    ['userid' => $userid],
                );
                foreach ($identityids as $identityid) {
                    integration_sessions::revoke_identity((int) $identityid);
                }
                foreach (self::PERSONAL_TABLES as $table) {
                    $DB->delete_records($table, ['userid' => $userid]);
                }
                $DB->delete_records('auth_integracao_review', ['otheruserid' => $userid]);
                $DB->delete_records_select(
                    'auth_integracao_authorize',
                    'userid = :userid OR serviceuserid = :serviceuserid',
                    ['userid' => $userid, 'serviceuserid' => $userid],
                );
                $retired = self::retire_technical_association($userid);
                $transaction->allow_commit();
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        } finally {
            $lock->release();
        }
        if ($retired) {
            \core\session\manager::destroy_user_sessions($userid);
        }
    }

    /**
     * Revoke the integration's credentials and detach the approved account under its lock.
     *
     * @param int $userid Approved user ID.
     * @return bool Whether this was a dedicated technical account whose sessions should be closed.
     */
    private static function retire_technical_association(int $userid): bool {
        global $CFG, $DB;

        $connectionid = $DB->get_field('auth_integracao_connection', 'id', ['serviceuserid' => $userid]);
        if (!$connectionid) {
            return false;
        }

        $services = $DB->get_fieldset_select(
            'external_services',
            'id',
            'component = :component OR shortname = :retired',
            ['component' => 'auth_integracao', 'retired' => 'auth_integracao_retired'],
        );
        if ($services) {
            [$in, $params] = $DB->get_in_or_equal($services, SQL_PARAMS_NAMED, 'service');
            $params['userid'] = $userid;
            foreach (['external_tokens', 'external_services_users'] as $table) {
                $DB->delete_records_select($table, "userid = :userid AND externalserviceid $in", $params);
            }
        }
        $DB->update_record('auth_integracao_connection', (object) [
            'id' => $connectionid,
            'serviceuserid' => null,
            'invitationhash' => null,
            'invitationchallenge' => null,
            'invitationuntil' => null,
        ]);

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0, 'auth' => 'integracao']);
        if (!$user || is_siteadmin($user) || !preg_match('/\Aintegracao_service_[a-f0-9]{32}\z/', $user->username)) {
            return false;
        }

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'auth_integracao_service']);
        if ($roleid) {
            role_unassign((int) $roleid, $userid, \context_system::instance()->id);
        }
        if (!$user->suspended) {
            require_once($CFG->dirroot . '/user/lib.php');
            $update = (object) ['id' => $userid, 'suspended' => 1];
            if (method_exists(\core\user::class, 'update_user')) {
                \core\user::update_user($update, false);
            } else {
                user_update_user($update, false);
            }
        }
        return true;
    }

    /**
     * Delete the user's identity from the approved context.
     *
     * @param approved_contextlist $contextlist Approved contexts.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        foreach ($contextlist->get_contexts() as $context) {
            if ((int) $context->instanceid === (int) $contextlist->get_user()->id) {
                self::delete_data_for_all_users_in_context($context);
            }
        }
    }

    /**
     * Delete an identity only if its user is approved.
     *
     * @param approved_userlist $userlist Context and approved users.
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (in_array((int) $context->instanceid, array_map('intval', $userlist->get_userids()), true)) {
            self::delete_data_for_all_users_in_context($context);
        }
    }
}
