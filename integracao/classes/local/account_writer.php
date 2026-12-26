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
 * Persist an accepted origin account locally.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

/**
 * Persist an accepted origin account locally.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class account_writer {
    /**
     * Create or update the local account, identifier, affiliation, origin marker and identity link atomically.
     *
     * @param \stdClass $account Account data to store.
     * @param \stdClass|null $user Existing local user, if any.
     * @param \stdClass|null $link Existing identity link, if any.
     * @param \stdClass|null $deletedlink Link of a deleted account to replace.
     * @param bool $conversion Whether a manual account is being converted.
     * @param \stdClass|null $cpffield Local identifier profile field.
     * @param string|null $formattedcpf Identifier formatted for storage.
     * @param array $custom Custom profile values.
     * @param array $native Native profile values already applied to the account.
     * @param array|null $mapping Affiliation field and value.
     * @param bool|null $affiliationdeclared Whether the user declared the affiliation.
     * @param \stdClass $partner Local integration settings.
     * @param string $originkey Stable hash of the origin subject.
     * @param string|null $statusproof Opaque proof for later status checks.
     * @param array $provenance Provenance of written profile values.
     * @return \stdClass Complete user record.
     */
    public static function write(
        \stdClass $account,
        ?\stdClass $user,
        ?\stdClass $link,
        ?\stdClass $deletedlink,
        bool $conversion,
        ?\stdClass $cpffield,
        ?string $formattedcpf,
        array $custom,
        array $native,
        ?array $mapping,
        ?bool $affiliationdeclared,
        \stdClass $partner,
        string $originkey,
        ?string $statusproof,
        array $provenance,
    ): \stdClass {
        global $CFG, $DB;

        $transaction = $DB->start_delegated_transaction();
        try {
            if ($deletedlink) {
                $DB->delete_records('auth_integracao_session', ['identityid' => $deletedlink->id]);
                $DB->delete_records('auth_integracao_identity', ['id' => $deletedlink->id]);
            }
            if (!$user) {
                $account->auth = 'integracao';
                $account->password = AUTH_PASSWORD_NOT_CACHED;
                $account->confirmed = 1;
                $account->mnethostid = $CFG->mnet_localhost_id;
                $account->id = method_exists(\core\user::class, 'create_user')
                    ? \core\user::create_user($account, false, false)
                    : user_create_user($account, false, false);
            } else {
                $account->id = $user->id;
                if ($conversion) {
                    $account->auth = 'integracao';
                    $account->password = AUTH_PASSWORD_NOT_CACHED;
                    $DB->delete_records('user_password_resets', ['userid' => $user->id]);
                }
            }
            if ($cpffield && $formattedcpf !== null) {
                // Ensure CPF format stays canonical with destination field rules (e.g. 000.000.000-00).
                $currentcpfdata = $DB->get_record('user_info_data', [
                    'userid' => $account->id,
                    'fieldid' => $cpffield->id,
                ]);
                if (!$currentcpfdata) {
                    $DB->insert_record('user_info_data', (object) [
                        'userid' => $account->id,
                        'fieldid' => $cpffield->id,
                        'data' => $formattedcpf,
                        'dataformat' => 0,
                    ]);
                } else if ($currentcpfdata->data !== $formattedcpf) {
                    $DB->set_field('user_info_data', 'data', $formattedcpf, ['id' => $currentcpfdata->id]);
                }
            }

            if ($custom) {
                profile_save_data((object) (['id' => $account->id] + $custom));
            }
            identifier_index::sync_user((int) $account->id);
            $affiliationchanged = $mapping !== null
                && self::save_menu_value($account->id, $mapping['field'], $mapping['value']);
            $originfield = partner_origin::target($partner);
            $originchanged = $originfield !== null && self::save_menu_value($account->id, $originfield, $partner->originvalue);

            if (!$user) {
                \core\event\user_created::create_from_userid($account->id)->trigger();
            } else if (
                $conversion || $native || $custom || $affiliationchanged
                || $originchanged
                || $account->firstname !== $user->firstname
                || $account->lastname !== $user->lastname
                || $account->email !== $user->email
                || $account->username !== $user->username
            ) {
                if (method_exists(\core\user::class, 'update_user')) {
                    \core\user::update_user($account, false);
                } else {
                    user_update_user($account, false);
                }
            }

            $encryptedproof = $statusproof === null ? null : \core\encryption::encrypt($statusproof);
            if (!$link) {
                \auth_integracao\event\account_linked::raise((int) $partner->id, [], (int) $account->id);
                $DB->insert_record('auth_integracao_identity', (object) [
                    'userid' => $account->id,
                    'partnerid' => $partner->id,
                    'originkey' => $originkey,
                    'statusproof' => $encryptedproof,
                    'statuschecked' => time(),
                    'statusconfirmed' => time(),
                    'originsuspended' => 0,
                    'affiliationautodeclared' => (int) ($affiliationdeclared ?? false),
                ]);
            } else {
                $link->partnerid = $partner->id;
                $link->originkey = $originkey;
                $link->statusproof = $encryptedproof;
                $link->statuschecked = time();
                $link->statusconfirmed = time();
                $link->recheck = 0;
                $link->originsuspended = 0;
                if ($affiliationdeclared !== null) {
                    $link->affiliationautodeclared = (int) $affiliationdeclared;
                }
                $DB->update_record('auth_integracao_identity', $link);
            }

            review::settle((int) $partner->id, $originkey);
            if ($provenance) {
                profile_provenance::record((int) $account->id, (int) $partner->id, $provenance);
            }
            $transaction->allow_commit();
        } catch (\Throwable $error) {
            $transaction->rollback($error);
        }

        return get_complete_user_data('id', $account->id);
    }

    /**
     * Save the exact option using the same menu definition that validated it.
     *
     * @param int $userid Local user.
     * @param \stdClass $field Validated Moodle menu definition.
     * @param string $value Equivalent local option.
     * @return bool Whether the stored value changed.
     */
    private static function save_menu_value(int $userid, \stdClass $field, string $value): bool {
        global $DB;

        $params = ['userid' => $userid, 'fieldid' => $field->id];
        if ($DB->get_field('user_info_data', 'data', $params) === $value) {
            return false;
        }

        $input = 'profile_field_' . $field->shortname;
        $data = (object) ['id' => $userid, $input => $value];
        $profilefield = profile_get_user_field('menu', $field->id, $userid, $field);
        $profilefield->edit_save_data($data);
        $current = affiliation_mapping::target_field($field->shortname);
        if (
            !$current
            || $current->id !== $field->id
            || !affiliation_mapping::has_option($current, $value)
            || $data->{$input} !== $value
        ) {
            throw new \moodle_exception('originunavailable', 'auth_integracao');
        }

        return true;
    }
}
