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
 * English strings for the Partner platforms authentication plugin.
 *
 * @package    auth_integracao
 * @copyright  2026 Gustavo Soares
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['accountdismiss'] = 'Dismiss';
$string['accountrelink'] = 'Link the new source account';
$string['accountrelinkconfirm'] = 'Link the source account that tried to sign in to {$a}? It gains access to this account, its courses and its grades. Before confirming, check with the source platform that it belongs to the same person.';
$string['accountrelinked'] = 'Account linked. The person can sign in again.';
$string['accountreview'] = 'Your account on this Moodle needs to be reviewed before you can sign in. Contact the support of this site.';
$string['accountsactive'] = 'Active';
$string['accountsblocked'] = 'Blocked by the source';
$string['accountsconfirmed'] = 'Last confirmed by the source';
$string['accountscount'] = 'Accounts: {$a}';
$string['accountslocal'] = 'Suspended on this Moodle';
$string['accountsnone'] = 'Nobody has signed in through this partnership yet.';
$string['accountsperson'] = 'Person';
$string['accountsrecheck'] = 'Check at next sign-in';
$string['accountssearch'] = 'Search by name, email or username';
$string['accountsstatus'] = 'Status';
$string['accountunlink'] = 'Unlink';
$string['accountunlinkconfirm'] = 'Unlink {$a} from this partnership? Current access through the partnership ends. The account, its courses and its grades stay. If this is the last partnership of the account, it returns to manual sign-in and the person can set a password with "Forgotten password".';
$string['accountunlinked'] = 'Account unlinked.';
$string['accountunlinkedmanual'] = 'Account unlinked. It now uses manual sign-in: the person needs to set a password, and you can suspend the account if it should have no access.';
$string['addpartner'] = 'Add partner platform';
$string['affiliationrequired'] = 'Your institutional affiliation could not be mapped for first-time access.';
$string['allowquery'] = 'This Moodle is the source';
$string['allowquery_help'] = 'Users of this Moodle sign in to this partner with the account they have here. Enables the "As source" tab.';
$string['authorizationcontinue'] = 'Continue to partner sign-in';
$string['authorizationdeclined'] = 'You declined to share your data.';
$string['authorizationexpired'] = 'The sign-in request is invalid or has expired. Start again from this Moodle.';
$string['authorizationlimit'] = 'This integration has too many pending sign-in requests. Try again shortly.';
$string['authorizationretry'] = 'Wait a moment before starting another sign-in request.';
$string['authorizeaccount'] = 'You are signed in as';
$string['authorizeaccountid'] = 'Identifier of your account on the source platform';
$string['authorizechanged'] = 'The data to share has changed. Review the updated list.';
$string['authorizeconsent'] = '{$a} requested the data authorised by this partnership to complete your sign-in.';
$string['authorizecontinue'] = 'Authorise and continue';
$string['authorizedecline'] = 'Decline and return';
$string['authorizeempty'] = 'Not filled in';
$string['authorizefields'] = 'Data to share';
$string['authorizeheading'] = 'Authorise partner sign-in';
$string['authorizeineligible'] = 'Your account is not eligible to sign in through this partnership.';
$string['authorizerequestinvalid'] = 'The sign-in request is invalid or has expired. Start again from the partner Moodle site.';
$string['authorizestatuschecks'] = 'The destination can check whether this account remains eligible to keep its institutional session active.';
$string['authorizeswitch'] = 'Not you? Use another account';
$string['backtopartners'] = 'Back to partner platforms';
$string['baseurl'] = 'Moodle base URL';
$string['canquery'] = 'This Moodle is the destination';
$string['canquery_help'] = 'Users of this partner sign in to this Moodle with the account they have there. Enables the "As destination" tab and the options below.';
$string['cataloguecount'] = 'Show the fields published by the source ({$a})';
$string['cataloguefieldname'] = 'Field';
$string['cataloguefieldoptions'] = 'Configured options';
$string['cataloguefieldtype'] = 'Type';
$string['completeprofileheading'] = 'Complete your registration';
$string['completeprofileintro'] = 'Your partner credentials were verified. Complete the fields below to finish signing in on '
    . 'this Moodle.';
$string['connectionauthrequired'] = 'Enable Partner platforms in Manage authentication before issuing an invitation.';
$string['connectioncode'] = 'One-time invitation code';
$string['connectioncodeinfo'] = 'Send this invitation code securely to the destination administrator. It is valid for 10 '
    . 'minutes, single-use, and bound to the pairing request.';
$string['connectiondenied'] = 'This institutional connection is unavailable or unauthorised.';
$string['connectiondisconnect'] = 'Remove saved connection to the origin';
$string['connectiondisconnectconfirm'] = 'Remove the connection to {$a}? Everyone who signed in through this partnership loses access now, on the site and in the app. To use it again, the two platforms must be paired again.';
$string['connectioneditserviceuser'] = 'Edit technical account profile';
$string['connectionhttpsrequired'] = 'Set this Moodle\'s base URL to HTTPS before pairing.';
$string['connectionhttpstatus'] = 'The source REST endpoint returned HTTP {$a}. Check the partner URL and REST availability.';
$string['connectioninvalidtoken'] = 'The source rejected the REST credential. Generate a new pairing request and invitation '
    . 'if it expired, was used, or was revoked.';
$string['connectionissue'] = 'Generate invitation code';
$string['connectionlocal'] = 'This Moodle did not complete the operation (code {$a}). Check the server log.';
$string['connectionlocalprofile'] = 'The technical account profile on this Moodle site is incomplete. Complete the required '
    . 'fields before issuing an invitation.';
$string['connectionlocalurl'] = 'This Moodle\'s base URL';
$string['connectionnetwork'] = 'HTTPS communication with the source failed (cURL error {$a}). Check DNS, firewall rules and '
    . 'TLS certificates.';
$string['connectionpair'] = 'Confirm pairing';
$string['connectionpaired'] = 'Paired';
$string['connectionpartnerurl'] = 'Saved partner URL';
$string['connectionrefresh'] = 'Fetch source fields';
$string['connectionremote'] = 'The source did not complete the request. Check the address, authorisation and REST settings.';
$string['connectionremoteaccess'] = 'The source refused access to the service. Check the pairing authorisation and technical '
    . 'account.';
$string['connectionremotepolicy'] = 'The source rejected the technical account due to its site policy (sitepolicynotagreed).';
$string['connectionremoteprofile'] = 'The source requires a complete technical account profile (usernotfullysetup).';
$string['connectionrepairequired'] = 'This connection can read the field catalogue. Pair the sites again to enable '
    . 'institutional sign-in.';
$string['connectionrequestcode'] = 'Pairing request code';
$string['connectionrequestgenerate'] = 'Generate pairing request';
$string['connectionrequestinfo'] = 'Copy this request code and send it to the origin platform administrator so they can '
    . 'issue the matching invitation.';
$string['connectionrestconsent'] = 'This changes the global settings of this Moodle site. The plugin can then provision the '
    . 'restricted service and technical account for the integration.';
$string['connectionrestenable'] = 'Enable Web services and REST on this site';
$string['connectionrestenabled'] = 'Web services and REST are active on this site.';
$string['connectionrestlocked'] = 'Web services or REST is disabled by config.php. Ask the server administrator to review '
    . 'the global settings before publishing data.';
$string['connectionrestrequired'] = 'The source platform requires Web services and REST to publish data.';
$string['connectionrevoke'] = 'Revoke access at this origin';
$string['connectionrevokeconfirm'] = 'Revoke the access of {$a}? People of this Moodle can no longer sign in there with their account. To use it again, the two platforms must be paired again.';
$string['connectionservicesinvalid'] = 'Check the plugin update in Notifications. The restricted pairing and catalogue '
    . 'services must be enabled.';
$string['connectionunpaired'] = 'Awaiting pairing';
$string['copycode'] = 'Copy code';
$string['cpfformatboth'] = 'With or without punctuation';
$string['cpfformatdigits'] = '11 digits only';
$string['cpfformatformatted'] = 'With punctuation (000.000.000-00)';
$string['defaultlocalaffiliation'] = 'Affiliation assignment rule';
$string['deletepartner'] = 'Delete partner platform';
$string['deletepartnerconfirm'] = 'Are you sure you want to delete the partner platform "{$a}" and revoke its credentials?';
$string['destinationintro'] = 'In this partnership this Moodle is the destination: users of the partner platform sign in here with the account they have there. Steps:';
$string['destinationstep1'] = 'Generate the pairing request and send the code to the source administrator.';
$string['destinationstep2'] = 'Paste the invitation received from the source and confirm the pairing.';
$string['destinationstep3'] = 'Fetch the fields published by the source.';
$string['destinationstep4'] = 'In the mapping table, choose what fills each field of this Moodle and save.';
$string['duplicateurl'] = 'A partner with this Moodle URL already exists.';
$string['eventaccesswithdrawn'] = 'Institutional access ended';
$string['eventaccountlinked'] = 'Account linked to a partner';
$string['eventaccountrelinked'] = 'Account linked to another source account';
$string['eventaccountunlinked'] = 'Account unlinked from a partner';
$string['eventintegrationdeleted'] = 'Partner platform deleted';
$string['eventintegrationmoved'] = 'Partner platform address changed';
$string['eventintegrationpaired'] = 'Partner platforms paired';
$string['eventintegrationrevoked'] = 'Institutional integration revoked';
$string['eventintegrationsaved'] = 'Partner platform saved';
$string['eventloginrefused'] = 'Partner sign-in refused';
$string['eventmappingupdated'] = 'Partner field mapping changed';
$string['eventoriginchanged'] = 'Institutional origin changed';
$string['eventprofileshared'] = 'Profile data shared with a partner';
$string['eventpublicationupdated'] = 'Published fields and cohorts changed';
$string['eventsessionsrevoked'] = 'Institutional sessions ended';
$string['flowdestination'] = 'People enter';
$string['flowlocal'] = 'This Moodle';
$string['flowsource'] = 'People come from';
$string['healthbody'] = 'The check of the sessions opened through {$a->name} has failed {$a->fails} times in a row. People keep their access until the source answers again or the time limit set in the Limits tab is reached. Check the connection and the credential of this partnership.';
$string['healthsubject'] = 'The partner platform {$a->name} is not answering';
$string['identifiersourcemissing'] = 'In the row marked to recognise the person, choose the origin field or "Ask the person at first sign-in".';
$string['identifiertype'] = 'Personal identifier type';
$string['identifiertype_br_cpf'] = 'CPF (Brazil)';
$string['identifiertype_help'] = 'How the personal identifier exchanged by this integration is validated. "Any text" accepts the value as typed. "CPF (Brazil)" checks the two CPF check digits. Existing integrations keep CPF validation.';
$string['identifiertype_none'] = 'Any text (no validation)';
$string['institutionalcataloguefields'] = 'Fields published by the origin';
$string['institutionalcatalogueready'] = 'Origin field catalogue updated.';
$string['institutionalconsultation'] = 'Consult origin catalogue and equivalences';
$string['institutionalnofields'] = 'The origin published no custom profile fields. You can configure local collection below.';
$string['institutionaloff'] = 'Enable this direction in the Partner settings tab to configure it here.';
$string['institutionaloptions'] = 'Affiliation equivalences';
$string['institutionaloptionssave'] = 'Save equivalences';
$string['institutionalpairingdetails'] = 'Set up or renew pairing';
$string['institutionalpairinginvite'] = 'Issue a pairing invitation';
$string['institutionalpublication'] = 'Publish fields and eligible cohorts';
$string['institutionalsaved'] = 'Partnership configuration saved.';
$string['invalidbaseurl'] = 'Enter the Moodle base URL over HTTPS, without credentials, query parameters or fragments.';
$string['invalidlocalaffiliation'] = 'Select a valid affiliation option to continue.';
$string['invalidlocalcpf'] = 'Enter a valid 11-digit CPF (with valid check digits).';
$string['invalidname'] = 'Enter a platform name up to 255 characters.';
$string['invalidtargetaffiliation'] = 'Choose a local menu profile field that allows the same option across multiple users.';
$string['invalidtargetcpf'] = 'Choose a short-text profile field with capacity for the partnership CPF format and hidden '
    . 'or visible only to the user.';
$string['invitationchallengemismatch'] = 'This invitation does not match the latest pairing request generated on this '
    . 'Moodle. Generate a fresh request and invitation.';
$string['invitationdestinationmismatch'] = 'This invitation was issued for a different destination URL. Register this '
    . 'Moodle\'s exact base URL at the origin.';
$string['invitationinvalid'] = 'The invitation code is incomplete or invalid. Copy the entire code issued at the origin.';
$string['invitationoriginmismatch'] = 'This invitation comes from another Moodle URL. Use an invitation from the partner '
    . 'registered here.';
$string['limitsrange'] = 'Enter a whole number from 0 to {$a}. Zero disables the limit.';
$string['limitssaved'] = 'Limits saved.';
$string['localaccountconfirmationheading'] = 'Confirm your existing account';
$string['localaccountconfirmationinfo'] = 'Continue to link your existing account to the institution. If your account uses a local password, future sign-in will be through the institution.';
$string['localaccountconfirmationrequired'] = 'Confirm the existing account before linking this institution.';
$string['localaffiliationconfig'] = 'Local affiliation rule';
$string['localaffiliationfield'] = 'Affiliation on this platform';
$string['localcompletionexpired'] = 'Your sign-in session expired before completion. Please sign in again.';
$string['localcompletionrequired'] = 'Additional profile information is required to finish signing in.';
$string['localcpffield'] = 'CPF';
$string['mappingalwayssent'] = 'Always sent by the origin';
$string['mappingchanged'] = 'The field definitions changed while you were editing. Reload the page and review your selections.';
$string['mappingcolumndefault'] = 'Default value';
$string['mappingcolumnfallback'] = 'If the origin sends nothing';
$string['mappingcolumnlocal'] = 'Field on this Moodle';
$string['mappingcolumnsource'] = 'Origin field';
$string['mappingequivalencesdone'] = 'Review option equivalences';
$string['mappingequivalencesof'] = 'Equivalences: {$a}';
$string['mappingequivalencespending'] = 'Set option equivalences (pending)';
$string['mappingfallbackmissing'] = 'In the row "{$a}", choose what to do when the origin sends nothing.';
$string['mappingidentifiercheckbox'] = 'Recognise the person by this field';
$string['mappingidentifierfallback'] = 'Sign-in is refused if the origin sends this field empty or invalid. To ask the person instead, choose "Not sent by the origin".';
$string['mappingidentifierineligible'] = 'The field "{$a->field}" cannot recognise the person. In the profile field settings, make it hidden or visible only to the user, and let it hold at least {$a->min} characters.';
$string['mappingidentifiermultiple'] = 'Mark only one field to recognise the person.';
$string['mappingidentifierrefuse'] = 'Refuse sign-in';
$string['mappinginvalid'] = 'Select valid source and local fields and review the option equivalences.';
$string['mappingnotsent'] = 'Not sent by the origin';
$string['mappingoriginrequired'] = 'Before saving the mapping, choose "Institutional origin on this Moodle" in the Partner settings tab.';
$string['mappingrequired'] = 'Required';
$string['mappingreview'] = 'Review the equivalences: a mapped field or option changed or remains unmapped.';
$string['mappingrowinvalid'] = 'Check the row "{$a}": a list field needs a list from the origin, the default value must be valid, and a required field needs an origin field, a default value or collection on this Moodle.';
$string['mappingsave'] = 'Save mapping';
$string['mappingtableintro'] = 'For each field of this Moodle, choose the matching field sent by the origin. A text field accepts any origin field. A list field accepts a list from the origin, matched option by option under "Set option equivalences", or a default value for everyone. When the origin sends nothing, use a default value or ask the person to fill it in on this Moodle at first sign-in. First name, last name and email are always sent by the origin. The person is recognised by their origin account and, at first sign-in, by email. Mark "Recognise the person by this field" on a field such as CPF to also find an existing account by it and refuse duplicates.';
$string['maxpendingrange'] = 'Enter a whole number from {$a->min} to {$a->max}.';
$string['maxunconfirmedrange'] = 'Enter a number of hours from 0 to {$a}. Zero keeps access without a time limit.';
$string['messageprovider:integrationhealth'] = 'Institutional integration health alerts';
$string['messageprovider:profilecompletion'] = 'Institutional profile updates';
$string['movecurrent'] = 'Current address';
$string['movedone'] = 'Address changed. Pair the platforms again to reopen sign-in.';
$string['moveintro'] = 'Use this when the partner platform moved to another address. The linked accounts, published fields and mapping are kept.';
$string['movelink'] = 'Change the address of this platform';
$string['movenew'] = 'New address';
$string['movesamesite'] = 'The new address is the same Moodle, with the same user accounts';
$string['movesamesiterequired'] = 'Confirm that it is the same Moodle. For a different Moodle, add another partner platform.';
$string['movesubmit'] = 'Change address';
$string['movewarning'] = 'Current sessions end and the platforms must be paired again. At the next sign-in, each person must have the same email or identifier as the linked account; otherwise the sign-in waits for your review.';
$string['nocohortsavailable'] = 'Create at least one cohort on this Moodle to define which users are authorised for this '
    . 'partnership.';
$string['nopartners'] = 'No partner platforms have been registered yet.';
$string['origincpfmissing'] = 'The origin profile did not return a valid CPF in the configured field.';
$string['originidentifierinvalid'] = 'The source platform sent your personal identifier empty or invalid. Ask your source platform to correct your profile.';
$string['origininvalidresponse'] = 'The origin platform returned an invalid REST response.';
$string['originloginrejected'] = 'The origin platform rejected the credentials.';
$string['originnotincohort'] = 'Your account at the origin platform is not part of an eligible group for this partnership.';
$string['originpassword'] = 'Password at the partner platform';
$string['originprofilechoice'] = 'Institutional origin on this Moodle';
$string['originprofilechoice_help'] = 'Select a locked profile menu and the option to store after a successful sign-in '
    . 'through this partnership. Leave blank to skip this field.';
$string['originprofileincomplete'] = 'The origin did not return a confirmed, active account with the required profile fields.';
$string['originprofileinvalid'] = 'Choose a valid option in a locked profile menu distinct from the affiliation field.';
$string['originsuspended'] = 'Access denied: your account is not active at your origin platform. Contact your origin '
    . 'platform administration.';
$string['originunavailable'] = 'The origin platform is temporarily unavailable.';
$string['originusername'] = 'Email or username at the partner platform';
$string['pairingflowhint'] = 'After saving, use the "As source" and "As destination" tabs to pair the platforms and choose the shared fields.';
$string['partnerdeleted'] = 'Partner platform deleted.';
$string['partnerdeletehasusers'] = 'This partner platform cannot be deleted because accounts are linked to it. To preserve academic history, turn off "This Moodle is the destination" in the Partner settings tab.';
$string['partnerdisabled'] = 'Consultation with this partner platform is disabled.';
$string['partnerloginfailed'] = 'Could not sign in. Try again; if it repeats, contact the support of this site.';
$string['partnerloginhttps'] = 'Partner platform sign-in requires HTTPS on this Moodle.';
$string['partnername'] = 'Platform name';
$string['partnernorole'] = 'No role enabled';
$string['partnernotpaired'] = 'This partner platform has not completed REST pairing yet.';
$string['partnerroles'] = 'Role of this Moodle and status';
$string['partnersaved'] = 'Platform saved.';
$string['partnerurlhasusers'] = 'This partnership has linked accounts. Use this page to change the address and keep them.';
$string['pkcedestinationinstructions'] = '1) Click "Generate pairing request" and send the request code to the origin '
    . 'administrator. 2) Paste the one-time invitation code returned by the origin and click "Confirm pairing". All HTTPS '
    . 'calls run strictly from this Moodle to the origin.';
$string['pkceorigininstructions'] = 'Paste the pairing request code received from the destination administrator to generate a single-use invitation valid for 10 minutes.';
$string['pluginname'] = 'Partner platforms';
$string['privacy:metadata:authorize'] = 'Short-lived partner sign-in authorisations.';
$string['privacy:metadata:authorize:expiresat'] = 'Sign-in authorisation expiry.';
$string['privacy:metadata:authorize:partnerid'] = 'Partnership that requested the authorisation.';
$string['privacy:metadata:authorize:serviceuserid'] = 'Technical account for the partnership.';
$string['privacy:metadata:authorize:userid'] = 'Account that confirmed the sign-in authorisation.';
$string['privacy:metadata:connection'] = 'Technical REST service identity provisioned per partner platform.';
$string['privacy:metadata:connection:serviceuserid'] = 'User ID of the restricted technical REST service account.';
$string['privacy:metadata:fieldstate'] = 'Source and revision of a profile field set by an integration.';
$string['privacy:metadata:fieldstate:fieldid'] = 'The destination profile field.';
$string['privacy:metadata:fieldstate:method'] = 'How the profile field value was obtained.';
$string['privacy:metadata:fieldstate:notified'] = 'Whether Moodle sent a profile completion reminder.';
$string['privacy:metadata:fieldstate:pending'] = 'Whether the user must complete the field again.';
$string['privacy:metadata:fieldstate:rulehash'] = 'The revision of the field rule.';
$string['privacy:metadata:fieldstate:timemodified'] = 'When the field status last changed.';
$string['privacy:metadata:fieldstate:valueproof'] = 'Protected proof that the field value came from the configured default.';
$string['privacy:metadata:identindex'] = 'A one-way hash of the personal identifier held by each user, used only to refuse duplicate identifiers.';
$string['privacy:metadata:identindex:fieldid'] = 'The local profile field holding the identifier.';
$string['privacy:metadata:identindex:hash'] = 'A SHA-256 hash of the identifier; the identifier itself is not stored here.';
$string['privacy:metadata:identity'] = 'Link between the local Moodle account and the verified identity at the partner platform.';
$string['privacy:metadata:identity:affiliationautodeclared'] = 'Whether the user reported their own affiliation.';
$string['privacy:metadata:identity:originkey'] = 'Cryptographic hash used to recognise the verified partner identity across '
    . 'sign-ins.';
$string['privacy:metadata:identity:originsuspended'] = 'Whether the local suspension was triggered by inactivity reported by '
    . 'the origin platform.';
$string['privacy:metadata:identity:partnerid'] = 'Partner platform record ID associated with this account.';
$string['privacy:metadata:identity:recheck'] = 'Whether the account must be matched again at the next sign-in.';
$string['privacy:metadata:identity:statuschecked'] = 'Time of the most recent attempt to check the origin account status.';
$string['privacy:metadata:identity:statusconfirmed'] = 'Time the source platform last confirmed the account.';
$string['privacy:metadata:identity:statusproof'] = 'Protected proof for rechecking the origin account status.';
$string['privacy:metadata:identity:userid'] = 'Local Moodle user ID.';
$string['privacy:metadata:lastorigin'] = 'The institution used for the most recent successful institutional sign-in.';
$string['privacy:metadata:lastorigin:timemodified'] = 'Time of the most recent institutional sign-in recorded.';
$string['privacy:metadata:partner'] = 'Profile data delivered to the partner platform after the person approves the sign-in.';
$string['privacy:metadata:partner:customfields'] = 'Profile fields requested and authorised for the partnership.';
$string['privacy:metadata:partner:email'] = 'Email used to create or update an account at the partner.';
$string['privacy:metadata:partner:firstname'] = 'First name used to create or update an account at the partner.';
$string['privacy:metadata:partner:lastname'] = 'Last name used to create or update an account at the partner.';
$string['privacy:metadata:partner:subject'] = 'Stable account ID used at the partner to recognise an existing account.';
$string['privacy:metadata:partner:username'] = 'Username of the account.';
$string['privacy:metadata:review'] = 'Refused sign-ins that wait for an administrator.';
$string['privacy:metadata:review:attempts'] = 'Number of refused attempts.';
$string['privacy:metadata:review:otheruserid'] = 'Another account in conflict with the sign-in.';
$string['privacy:metadata:review:reason'] = 'Reason of the refusal.';
$string['privacy:metadata:review:timemodified'] = 'Time of the last attempt.';
$string['privacy:metadata:review:userid'] = 'Account the sign-in would use.';
$string['privacy:metadata:session'] = 'References used to close sessions started through an integration.';
$string['privacy:metadata:session:identityid'] = 'The origin identity linked to the session.';
$string['privacy:metadata:session:sessionhash'] = 'A protected reference for the session.';
$string['privacy:metadata:session:timecreated'] = 'Time the associated session was created.';
$string['privacy:metadata:user'] = 'The Moodle user account and custom profile fields configured for CPF and affiliation.';
$string['profilecompletioninvalid'] = 'Enter a valid value for this field.';
$string['profilecpfidentifier'] = 'Validate as a Brazilian CPF';
$string['profiledefaultvalue'] = 'Default value';
$string['profilefallback'] = 'When the source has no usable value';
$string['profilefallbackdeclare'] = 'Ask the person at first sign-in';
$string['profilefallbackdefault'] = 'Use a default value';
$string['profilefallbackignore'] = 'Keep the field as it is';
$string['profilemapping'] = 'Field mapping';
$string['profilemappingrequired'] = 'Configure a rule for the required field {$a} before activating this integration.';
$string['profilemappingsave'] = 'Save field rule';
$string['profilematchheading'] = 'Options of this Moodle';
$string['profilematchintro'] = 'Under each option of this Moodle, tick the origin values that mean it. Each origin value can be ticked under only one option.';
$string['profileoptionduplicate'] = 'Each origin value can be ticked under only one option of this Moodle.';
$string['profilependingbody'] = 'Your institution has updated its profile rules. At your next institutional sign-in, Moodle may ask you to complete some fields.';
$string['profilependingsubject'] = 'Institutional profile update';
$string['profilesource'] = 'Source field';
$string['profiletarget'] = 'Destination field';
$string['profileunmappedvalues'] = 'Some source options are missing a matching destination option.';
$string['promptuserfirstlogin'] = 'Ask the user on first sign-in';
$string['publicationcohortrequired'] = 'Select at least one eligible cohort to authorise user sign-ins from this origin.';
$string['publicationcohorts'] = 'Eligible cohorts';
$string['publicationcohorts_help'] = 'Only members of these cohorts can sign in to the partner platform with the account they have here. Type to search.';
$string['publicationfields'] = 'Fields shared with the partner (optional)';
$string['publicationfields_help'] = 'Besides first name, last name and email, which are always sent, the partner receives only the fields chosen here. Type to search.';
$string['publicationinvalid'] = 'One of the selected fields or cohorts no longer exists.';
$string['publicationnone'] = 'Nothing selected';
$string['publicationrequired'] = 'Save at least one eligible cohort before generating an invitation code.';
$string['publicationsave'] = 'Save publication';
$string['requestcodeinvalid'] = 'The pairing request code is incomplete or invalid. Copy the full request code generated at '
    . 'the destination.';
$string['requestdestinationmismatch'] = 'This request code comes from a different destination URL than the partner URL saved '
    . 'here.';
$string['requestmissingorexpired'] = 'Generate a pairing request on this Moodle first (requests expire after 60 minutes).';
$string['requestoriginmismatch'] = 'This request code targets a different origin URL than this Moodle\'s base URL.';
$string['reviewattempts'] = 'Attempts: {$a->attempts}. Last one: {$a->time}';
$string['reviewcount'] = 'To review: {$a}';
$string['reviewdismissed'] = 'Entry removed from the list. It returns if the person is refused again.';
$string['reviewgone'] = 'This entry has changed or no longer exists. Check the updated list.';
$string['reviewheading'] = 'Refused sign-ins to review';
$string['reviewhelp_accountconflict'] = 'Another account already uses the same email, username or identifier. Correct or suspend the duplicate account.';
$string['reviewhelp_accountinactive'] = 'The account is suspended, unconfirmed or locked after wrong passwords. Reactivate it if the person should have access.';
$string['reviewhelp_authmethod'] = 'Site administrators and accounts that use another sign-in method, such as LDAP or OAuth 2, cannot be linked. Change the method only if the account should use the partnership.';
$string['reviewhelp_identifierchanged'] = 'The source sent an identifier different from the one stored here. If the source corrected it, update the field in the person\'s profile; otherwise ask the source to correct it.';
$string['reviewhelp_movedmismatch'] = 'After the address changed, the source account no longer has the email or identifier of this account. Link it only if you confirm that it is the same person.';
$string['reviewhelp_other'] = 'The sign-in did not match the expected account. Ask the person to start again and check the profile if it repeats.';
$string['reviewhelp_otheroriginaccount'] = 'This account is already linked to another source account. This happens when the source deletes and recreates the account of the same person.';
$string['reviewhelp_severalaccounts'] = 'The email points to one account and the identifier or a unique field points to another. Correct the profiles so that only one matches.';
$string['reviewintro'] = 'These people were refused because their account needs a decision. An entry leaves the list when the person signs in.';
$string['reviewprofile'] = 'Open profile: {$a}';
$string['reviewreason_accountconflict'] = 'Another account uses the same data';
$string['reviewreason_accountinactive'] = 'The account is not active on this Moodle';
$string['reviewreason_authmethod'] = 'The account cannot be linked to a partnership';
$string['reviewreason_identifierchanged'] = 'The identifier changed';
$string['reviewreason_movedmismatch'] = 'The account does not match after the address change';
$string['reviewreason_other'] = 'The sign-in did not match the account';
$string['reviewreason_otheroriginaccount'] = 'A new source account tried to use this account';
$string['reviewreason_severalaccounts'] = 'More than one account matches the person';
$string['selectpartner'] = 'Select a partner platform to continue.';
$string['servicerolename'] = 'Institutional REST account';
$string['sessionterminationfailed'] = 'Moodle could not close all sessions for this integration. Try again.';
$string['settingmaxpending'] = 'Pending authorisations per integration';
$string['settingmaxpending_desc'] = 'Used when this Moodle is the source: how many sign-ins of one partner can wait for approval at the same time.';
$string['settingmaxunconfirmed'] = 'Longest access without confirmation (hours)';
$string['settingmaxunconfirmed_desc'] = 'Used when this Moodle is the destination: if the source stops answering, access through the partnership ends after this time without confirmation. Zero keeps access without a time limit.';
$string['settingstartlimitip'] = 'Sign-in starts per address';
$string['settingstartlimitip_desc'] = 'Maximum number of institutional sign-in starts from one IP address in five minutes. Zero disables the limit.';
$string['settingstartlimitpartner'] = 'Sign-in starts per integration';
$string['settingstartlimitpartner_desc'] = 'Maximum number of institutional sign-in starts for one integration in one minute. Zero disables the limit.';
$string['settingtokenlifetime'] = 'Credential lifetime (days)';
$string['settingtokenlifetime_desc'] = 'Lifetime, in days, of the replacement credential issued at each rotation: from 60 to 3650, or -1 for credentials that never expire.';
$string['sourceaffiliation'] = 'Origin affiliation field';
$string['sourcecpf'] = 'Origin CPF field';
$string['sourcecpfformat'] = 'CPF format accepted from the origin';
$string['sourceintro'] = 'In this partnership this Moodle is the source: its users sign in to the partner platform with the account they have here. Steps:';
$string['sourcestep1'] = 'Choose the fields and the eligible cohorts, then save the publication.';
$string['sourcestep2'] = 'Paste the pairing request code sent by the destination administrator and generate the invitation.';
$string['sourcestep3'] = 'Send the invitation to the destination administrator. It is valid for 10 minutes and works once.';
$string['startratelimited'] = 'Too many sign-in attempts. Wait a few minutes and try again.';
$string['statusfailing'] = 'Checks failing';
$string['statuspairedquery'] = 'Destination: paired';
$string['statuspublished'] = 'Source: paired';
$string['statusunpairedpublish'] = 'Source: awaiting pairing';
$string['statusunpairedquery'] = 'Destination: awaiting pairing';
$string['stepcurrent'] = 'Next step';
$string['stepdone'] = 'Done';
$string['stepsdone'] = 'Setup complete.';
$string['tabaccounts'] = 'Linked accounts';
$string['tabdestination'] = 'As destination';
$string['tabgeneral'] = 'Partner settings';
$string['tablimits'] = 'Limits and credential lifetime';
$string['tabplatforms'] = 'Platforms';
$string['tabsource'] = 'As source';
$string['targetcpfformat'] = 'CPF format stored on this Moodle site';
$string['taskcheckactivesessions'] = 'Check active institutional sessions';
$string['taskcheckstatusunavailable'] = 'Unable to verify an institutional session with its source platform.';
$string['taskclearauthorize'] = 'Remove expired sign-in authorisations';
$string['tasknotifyprofilecompletion'] = 'Notify users of pending institutional profile completion';
$string['taskrebuildidentifierindex'] = 'Rebuild the personal identifier index';
$string['taskrotatecredentials'] = 'Rotate credentials held for origin platforms';
$string['taskrotationfailed'] = 'Unable to rotate the credential of an origin platform.';
$string['taskrotationunsupported'] = 'An origin platform does not support credential rotation yet.';
$string['testagain'] = 'Test again';
$string['testdetails'] = 'Technical details';
$string['testok'] = 'Connected. Fields published by the source: {$a}.';
$string['testpartner'] = 'Test connection';
$string['testpartnerintro'] = 'Checks whether this Moodle can read the partner catalogue. It uses no user credentials '
    . 'and leaves the saved catalogue and accounts unchanged.';
$string['tokenlifetimerange'] = 'Enter a number of days from 60 to {$a}, or -1 for credentials that never expire.';
