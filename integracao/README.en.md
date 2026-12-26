# Partner platforms for Moodle (`auth_integracao`)

**Version 0.4.0 RC · Moodle 5.0 to 5.3 · GPL v3**

An authentication plugin that lets people sign in to a partner Moodle **with the account they already have on their own institution's Moodle**. They do not need a new password, and their password never leaves the source institution.

## How it works

The plugin is installed on both Moodle sites.

- The **source platform** is the Moodle where the person already has an account. It signs them in with its own rules and MFA, decides who is eligible through cohorts, and chooses which profile fields it publishes.
- The **destination platform** is the Moodle the person wants to use. It shows a **Partner platforms** button on the standard login page, creates or links the local account, and decides how each of its profile fields is filled.

Before any data is shared, the source shows whose account is signed in and the exact data that will go to the destination, and lets the person decline or switch account. If the person is later suspended or loses eligibility at the source, the destination closes their open sessions and their Moodle app access.

There is no central server and no external account: only the two Moodle sites.

## Requirements

- Moodle 5.0 to 5.3 with this plugin on both sites.
- PHP 8.2 to 8.4, as supported by your Moodle release.
- HTTPS with a valid certificate. The destination must reach `https://<source>/webservice/rest/server.php`.
- Moodle cron running on both sites.

## Installation

1. Install the plugin under **Site administration → Plugins → Install plugins**, or copy the `integracao` folder to `auth/integracao` and visit **Site administration → Notifications**.
2. Enable it under **Site administration → Plugins → Authentication → Manage authentication**.

## Configuration

Everything is under **Site administration → Plugins → Authentication → Partner platforms**.

1. **Add the partner on both sites.** Enter its name and HTTPS URL, and tick **This Moodle is the source**, **This Moodle is the destination**, or both. On the destination, choose the personal identifier type: *Brazilian CPF* checks the check digits, and *Any text* accepts a student number or any other ID.
2. **Source, "As source" tab.** Choose the shared fields and the eligible cohorts, and save. Paste the pairing request code from the destination administrator, then generate the invitation. The invitation is valid for 10 minutes and works once.
3. **Destination, "As destination" tab.** Generate the pairing request and send it to the source administrator. Paste the invitation, confirm the pairing and fetch the source fields. In the mapping table, choose the matching source field for each field of this Moodle, and what to do when the source sends nothing: keep the value, apply a default, or ask the person at first sign-in. A text field accepts any source field; a list field accepts a source list, with option equivalences, or a default value. Mark "Recognise the person by this field" on a field such as CPF to also find existing accounts by it.
4. **Test.** Use the **Test connection** tab on the destination, then sign in with a test account that belongs to an eligible cohort.

The **Limits and credential lifetime** tab sets the sign-in start limits per IP address and per integration, how many authorisations of one partner can be pending, how long access lasts when the source stops answering, and the lifetime of the technical credential. The credential is rotated every 30 days.

### Looking after linked accounts

- **Linked accounts** tab (destination): search the people who sign in through the partner, see when the source last confirmed them, and unlink an account. An unlinked account keeps its courses and returns to manual sign-in. The tab also lists refused sign-ins that need a decision, with the reason; when the source recreated a person's account, you can link the new one there.
- **Change the address of this platform** (partner settings): use it when a partner moves to another domain. Accounts and mapping are kept, the platforms are paired again, and each person is checked by email or identifier at the next sign-in.
- **Site administration → Reports → Logs** records pairings, configuration changes, authorised sharing, refused sign-ins and withdrawn access. The entries carry no profile values.

## Accounts

The destination uses the email as the username when Moodle's rules allow it. To link to an existing local account, the person must prove they control it. Ambiguous matches, such as an email and an identifier that point to different accounts, stop at administrative review instead of choosing an account.

## More documentation

- [Architecture](../docs/ARCHITECTURE.md)
- [Upgrading and removing the plugin](../docs/UPGRADING.md)
- [Security policy](../docs/SECURITY.md)
- [Changelog (Portuguese)](CHANGELOG.md)

## Licence

GNU General Public License, version 3 or later. See [LICENSE](LICENSE).
