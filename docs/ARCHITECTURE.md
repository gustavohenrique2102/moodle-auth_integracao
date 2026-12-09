# Architecture

In the examples below, Instituição A provides the Source Platform, and Instituição B operates the Destination Platform. Each platform runs Moodle with `auth_integracao` installed. An Integration can publish or consult profiles. A pair of platforms that uses both directions configures each direction separately.

## REST and pairing

Server-to-server requests travel over HTTPS from the Destination Platform to the Source Platform using Moodle's native REST endpoint, `/webservice/rest/server.php`. The user's browser opens both platforms during sign-in.

1. The Destination Platform generates a pairing request with a PKCE challenge and keeps the verifier locally.
2. The Source Platform administrator explicitly enables web services and REST when required, selects eligible cohorts and publishable profile fields, and generates a single-use invitation valid for ten minutes. The plugin provisions a dedicated technical user for the restricted service.
3. The Destination Platform submits the invitation and verifier to the Source Platform and receives the restricted credential in the HTTPS response. A platform that only consults profiles may keep its own inbound REST service disabled.

## Authorisation and accounts

The Destination Platform starts an authorisation request. The Source Platform handles native Moodle sign-in and its authentication policies, including MFA where configured. The consent screen lists the data to be shared and allows the user to decline.

After approval, the browser returns a single-use authorisation code to the Destination Platform. The Destination Platform exchanges it with the verifier. The Source Platform checks that the account is confirmed, active and in an eligible cohort before releasing the authorised profile. Optional values must be both published by the Source Platform and requested by the Destination Platform. A first link with an existing local account requires proof of control of both accounts and preserves the local Moodle user ID.

## Sessions and revocation

For eligible authorisations, the Source Platform can issue an opaque `statusproof`. The Destination Platform uses it with the paired credential to check the state of a previously authorised identity. The status operation returns a status without profile values. The technical user has restricted REST access.

The Destination Platform task checks up to 250 due identities per execution and spends at most 60 seconds on remote checks. After a failed check, the other identities of that Source Platform wait for the next execution, so one unreachable Source Platform does not hold the checks of the others. An identity is eligible for another check after five minutes. Cron scheduling, connectivity and backlog determine the actual delay. The Destination Platform closes tracked sessions when ineligibility or revocation is confirmed, or when the Integration is disconnected locally; a queued task repeats this closing if the session store was unavailable. A communication failure prevents a new institutional login and preserves existing sessions. Restoring eligibility at the Source Platform preserves a local administrative suspension.

After revocation at the Source Platform, the retired credential can only confirm revocation. That access lasts up to seven days and respects any earlier expiry. Sessions opened before the upgrade are tracked after a new institutional login.

See the [upgrade notes](UPGRADING.md) and [security policy](SECURITY.md).
