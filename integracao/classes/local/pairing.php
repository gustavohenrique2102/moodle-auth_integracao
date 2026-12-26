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
 * Issue, redeem and verify PKCE pairing invitations between two platforms.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace auth_integracao\local;

use core_external\util;

/**
 * Issue, redeem and verify PKCE pairing invitations between two platforms.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pairing {
    /**
     * Step 1 of PKCE pairing (run on Destination): generate a pairing request and store its secret verifier.
     *
     * @param int $partnerid Local partner record with canquery enabled.
     * @return array Request payload containing origin, destination and SHA-256 challenge.
     */
    public static function create_pairing_request(int $partnerid): array {
        global $CFG;

        $destination = connection::local_base_url($CFG->wwwroot);
        if (!$destination) {
            throw new \moodle_exception('connectionhttpsrequired', 'auth_integracao');
        }

        return connection::locked(function () use ($partnerid, $destination): array {
            $partner = connection::require_direction($partnerid, 'canquery');
            $verifier = bin2hex(random_bytes(32));
            $challenge = hash('sha256', $verifier);

            $link = connection::get($partnerid);
            $link->requestverifier = \core\encryption::encrypt($verifier);
            $link->challengehash = $challenge;
            $link->challengeuntil = time() + HOURSECS;
            connection::save($link);

            return [
                'origin' => $partner->baseurl,
                'destination' => $destination,
                'challenge' => $challenge,
            ];
        });
    }

    /**
     * Step 2 of PKCE pairing (run on Origin): issue a 10-minute invitation bound to the destination's PKCE challenge.
     *
     * @param int $partnerid Local partner record with allowquery enabled.
     * @param array $request Decoded pairing request from the destination administrator.
     * @return array Invitation payload for out-of-band delivery back to the destination.
     */
    public static function issue(int $partnerid, array $request): array {
        global $CFG, $DB;

        $invitation = connection::locked(function () use ($CFG, $DB, $partnerid, $request): ?array {
            $partner = connection::require_direction($partnerid, 'allowquery');
            $blocker = connection::publication_blocker();
            if ($blocker !== null) {
                throw new \moodle_exception($blocker, 'auth_integracao');
            }
            $origin = connection::local_base_url($CFG->wwwroot);
            if (!$origin) {
                throw new \moodle_exception('connectionhttpsrequired', 'auth_integracao');
            }

            $reqorigin = $request['origin'] ?? null;
            $reqdestination = $request['destination'] ?? null;
            $challenge = $request['challenge'] ?? null;
            if (
                !is_string($reqorigin) || !is_string($reqdestination)
                || !is_string($challenge) || strlen($challenge) !== 64 || !ctype_xdigit($challenge)
            ) {
                throw new \moodle_exception('requestcodeinvalid', 'auth_integracao');
            }
            if ($reqorigin !== $origin) {
                throw new \moodle_exception('requestoriginmismatch', 'auth_integracao');
            }
            if ($reqdestination !== $partner->baseurl) {
                throw new \moodle_exception('requestdestinationmismatch', 'auth_integracao');
            }

            $link = connection::get($partnerid);
            $publication = connection::decode($link->publication ?? null);
            if (
                empty($publication['cohorts'])
                || !$DB->get_records_list('cohort', 'id', $publication['cohorts'], '', 'id')
            ) {
                throw new \moodle_exception('publicationrequired', 'auth_integracao');
            }
            if (
                !empty($publication['fields'])
                && count(field_catalogue::definitions($publication['fields'], true)) !== count($publication['fields'])
            ) {
                throw new \moodle_exception('publicationinvalid', 'auth_integracao');
            }

            $link->serviceuserid = credentials::prepare_service_user((int) ($link->serviceuserid ?? 0));
            if (connection::technical_profile_incomplete((int) $link->serviceuserid)) {
                connection::save($link);
                return null;
            }
            $service = credentials::service(connection::PAIRING);
            $DB->delete_records('external_tokens', [
                'userid' => $link->serviceuserid,
                'externalserviceid' => $service->id,
            ]);
            $proof = bin2hex(random_bytes(32));
            $link->invitationhash = hash('sha256', $proof);
            $link->invitationchallenge = strtolower($challenge);
            $link->invitationuntil = time() + 10 * MINSECS;
            $token = util::generate_token(
                EXTERNAL_TOKEN_PERMANENT,
                $service,
                $link->serviceuserid,
                \context_system::instance(),
                $link->invitationuntil,
            );
            connection::save($link);

            return [
                'origin' => $origin,
                'destination' => $partner->baseurl,
                'challenge' => strtolower($challenge),
                'token' => $token,
                'proof' => $proof,
            ];
        });
        if ($invitation === null) {
            throw new \moodle_exception('connectionlocalprofile', 'auth_integracao');
        }
        return $invitation;
    }

    /**
     * Step 3 of PKCE pairing (run on Origin via REST): verify invitation + PKCE verifier and return permanent token.
     *
     * @param int $userid Native Moodle web service account.
     * @param string $destination Configured partner URL.
     * @param string $proof One-time proof included in the invitation.
     * @param string $verifier Secret PKCE verifier held only by the destination.
     * @return string Native credential restricted to the partner service.
     */
    public static function redeem(int $userid, string $destination, string $proof, string $verifier): string {
        global $DB;

        return connection::locked(function () use ($DB, $userid, $destination, $proof, $verifier): string {
            if (strlen($verifier) !== 64 || !ctype_xdigit($verifier)) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $link = credentials::for_service_user($userid);
            $partner = connection::require_direction((int) $link->partnerid, 'allowquery');
            if (($blocker = connection::publication_blocker()) !== null) {
                throw new \moodle_exception($blocker, 'auth_integracao');
            }
            $computedchallenge = hash('sha256', strtolower($verifier));
            if (
                $partner->baseurl !== $destination
                || ($link->invitationuntil ?? 0) <= time()
                || empty($link->invitationhash)
                || empty($link->invitationchallenge)
                || !hash_equals($link->invitationhash, hash('sha256', $proof))
                || !hash_equals($link->invitationchallenge, $computedchallenge)
            ) {
                throw new \moodle_exception('connectiondenied', 'auth_integracao');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                credentials::revoke_credentials($link);
                // A new pairing invalidates every status proof issued under the previous credentials.
                $link->credentialepoch = (int) ($link->credentialepoch ?? 0) + 1;
                $token = util::generate_token(
                    EXTERNAL_TOKEN_PERMANENT,
                    credentials::service(connection::PROFILE),
                    $userid,
                    \context_system::instance(),
                );
                connection::save($link);
                \auth_integracao\event\integration_paired::raise((int) $partner->id, ['role' => 'origin']);
                $transaction->allow_commit();
                return $token;
            } catch (\Throwable $error) {
                $transaction->rollback($error);
            }
        }, false);
    }

    /**
     * Read and decrypt the pending PKCE verifier stored on the destination before redeeming.
     *
     * @param int $partnerid Local partner record.
     * @param string $expectedchallenge Challenge embedded in the invitation.
     * @return string Hex verifier.
     */
    public static function pending_verifier(int $partnerid, string $expectedchallenge): string {
        $link = connection::get($partnerid);
        if (
            empty($link->requestverifier)
            || empty($link->challengehash)
            || ($link->challengeuntil ?? 0) <= time()
        ) {
            throw new \moodle_exception('requestmissingorexpired', 'auth_integracao');
        }
        if (!hash_equals($link->challengehash, strtolower($expectedchallenge))) {
            throw new \moodle_exception('invitationchallengemismatch', 'auth_integracao');
        }
        $verifier = \core\encryption::decrypt($link->requestverifier);
        if (!is_string($verifier) || strlen($verifier) !== 64 || !ctype_xdigit($verifier)) {
            throw new \moodle_exception('requestmissingorexpired', 'auth_integracao');
        }
        return $verifier;
    }
}
