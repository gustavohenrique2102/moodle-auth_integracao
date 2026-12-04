# Upgrading

## 0.2.x to 0.3.0

Back up the database, then update the plugin files and run the Moodle upgrade. The upgrade creates the new tables and columns, rebuilds the identifier index and keeps existing integrations working without manual changes. After the upgrade, run cron so the new tasks register.

| Change | Upgrade notes |
| --- | --- |
| Personal identifier type | Existing integrations keep validating Brazilian CPF. New integrations default to "Any text" and can be changed on the integration form. Column names that contain `cpf` were kept for compatibility. |
| Identifier index | The upgrade adds a hash index of identifiers and fills it. The daily task `rebuild_identifier_index` repairs it if profile data was changed outside Moodle, and choosing another identifier field or type queues a rebuild that runs at the next cron. When two existing accounts already hold the same identifier, sign-in for that identifier stops at "account review" instead of choosing one of them: fix the duplicate profile values before enabling the integration. |
| Attempt limits | Starting a sign-in is limited per IP address (10 per 5 minutes) and per integration (60 per minute). Change the limits with `startlimitip` and `startlimitpartner`; zero disables a limit. Authorisation requests that are never opened now expire after 2 minutes. |
| Token rotation | The Destination Platform replaces the Source Platform credential every 30 days. A Source Platform on an older version keeps its permanent token and is retried every 7 days. If the answer to a rotation is lost, the next run asks again with the previous credential; this works while the replacement has never been used. If both are lost, pair the platforms again. Status proofs issued before 0.3.0 stop working after the first rotation until the user signs in again. |
| Status endpoint | The status operation accepts the token only in the POST body. Update any custom client that sent it in the URL. |
| Health notifications | Administrators receive an alert when session checks for an integration fail five times in a row, at most once per hour. Users can change this in their message preferences. |
| Administration screen | The configuration page was rebuilt with Moodle forms and templates. No setting was removed. |

To downgrade, restore the backup taken before the upgrade. Moodle does not support downgrading plugin versions.

## Removing the plugin

Accounts created or converted by the plugin use the `integracao` authentication method and have no local password. Uninstalling removes the technical accounts, tokens and the plugin tables, but it keeps these user accounts, their courses and their grades. Before uninstalling:

1. In *Site administration > Users > Browse list of users*, filter by authentication "Partner platforms" and select the accounts.
2. Use *Bulk user actions* to change their authentication method, for example to *Manual accounts*, or to the method that replaces this plugin.
3. Ask those users to set a password with *Forgot password*, or set passwords with *Bulk user actions*.

Disable the plugin in *Manage authentication* first if you want to test the change before uninstalling.

See the [installation instructions](../README.md#installation) for the current plugin.
