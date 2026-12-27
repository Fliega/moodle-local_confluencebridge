<?php
// This file is part of Moodle - https://moodle.org/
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
 * Strings for component 'local_confluencebridge', language 'en'.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['account_field'] = 'Without your own connection, Moodle looks for your account by the field "{$a}" of your profile. If it finds one, that account gets the access.';
$string['account_manual'] = 'An administrator has assigned an Atlassian account to you. Your own connection replaces it.';
$string['accountemail'] = 'Atlassian account e-mail';
$string['addrule'] = 'Add rule';
$string['addsite'] = 'Add Confluence site';
$string['addsitefirst'] = 'Add a Confluence site first. Rules need a site to talk to.';
$string['allowedspaces'] = 'Extra spaces courses may link to';
$string['allowedspaces_help'] = 'Comma-separated space keys, for example `POLICY, HANDBOOK`. Teachers can link pages from the course\'s own space and from the spaces listed here, and from nowhere else. Leave empty to allow only the course\'s own space.';
$string['api_401'] = 'Confluence rejected the credentials (401). Check the e-mail and API token or reconnect OAuth.';
$string['api_403'] = 'The connected account may not do this (403). Check its Confluence permissions.';
$string['api_404'] = 'Not found, or the connected account cannot see it (404).';
$string['api_429'] = 'Confluence limits the number of requests (429). The sync goes on later by itself.';
$string['api_5xx'] = 'Confluence had a problem on its side ({$a}).';
$string['api_network'] = 'Network error: {$a}';
$string['api_nopermissions'] = 'The connected account may not see the permissions of the space {$a}. It has to be an administrator of the space.';
$string['api_notjson'] = 'The address does not answer like Confluence. A proxy, a login page or a maintenance page may be in the way.';
$string['api_other'] = 'Unexpected answer ({$a}).';
$string['apierror'] = 'Confluence API error: {$a}';
$string['apitoken'] = 'API token';
$string['apitoken_help'] = 'Create it at id.atlassian.com under Security, API tokens. The token acts as the account above, so use a dedicated service account. It is stored encrypted. Leave the field empty when editing to keep the stored token. A new site address needs the token again.';
$string['auth_apitoken'] = 'E-mail and API token';
$string['auth_oauth'] = 'OAuth 2.0 (3LO) through a Moodle OAuth 2 service';
$string['authtype'] = 'Sign-in method';
$string['authtype_help'] = '**E-mail and API token** is the quickest way to start. **OAuth 2.0** needs an app in the Atlassian developer console and an OAuth 2 service in Moodle, but tokens expire and can be revoked per app. See docs/connect-confluence.md.';
$string['autocreate'] = 'Create automatically';
$string['autocreate_help'] = 'When ticked, the space and page are created as soon as a course in scope is created. When not ticked, only courses that already have a link, or that a teacher syncs by hand, are handled.';
$string['backtocourse'] = 'Back to the Confluence panel';
$string['cachedef_pagecontent'] = 'Content of Confluence pages shown in Moodle';
$string['cloudid'] = 'Cloud ID';
$string['cloudid_help'] = 'The id of the site, needed for OAuth. Open https://YOUR-SITE.atlassian.net/_edge/tenant_info in a browser and copy the cloudId value.';
$string['confirmdeletesite'] = 'Delete the site "{$a}"? Courses already linked to it keep their Confluence content, but Moodle will stop updating it.';
$string['confirmdeletesite_grants'] = 'Moodle still has a record of {$a} permission(s) it gave there. Once the site is deleted, Moodle cannot take them back any more. Wait until the next nightly sync has removed them, or remove them in Confluence.';
$string['confluencebridge:connectaccount'] = 'Connect one\'s own Atlassian account';
$string['confluencebridge:linkpages'] = 'Link Confluence pages to a course';
$string['confluencebridge:manage'] = 'Manage Confluence sites, rules and the activity log';
$string['confluencebridge:synccourse'] = 'Sync a course with Confluence';
$string['confluencebridge:viewpages'] = 'See the Confluence panel of a course and read linked pages';
$string['connectaccount'] = 'Connect my Atlassian account';
$string['connectaccount_intro'] = 'Connect your Atlassian account so that your access to Confluence spaces for your courses on {$a} matches your roles in Moodle.';
$string['connected'] = 'Your Atlassian account is connected to {$a}.';
$string['connectnow'] = 'Connect with Atlassian';
$string['courseid'] = 'Course ID';
$string['coursenav'] = 'Confluence';
$string['deleted'] = 'Deleted.';
$string['disconnect'] = 'Disconnect';
$string['disconnect_end'] = 'After you disconnect, Moodle takes back the access that this account got for your courses.';
$string['disconnect_field'] = 'After you disconnect, Moodle takes back the access that this account got for your courses. It then looks for your account by the field "{$a}" of your profile again, and the account it finds gets the access, even if it is the same one. If you do not want this, ask your administrator.';
$string['disconnected'] = 'Your Atlassian account was disconnected. Its access to the spaces of your courses is taken back soon.';
$string['dryrun'] = 'Dry run';
$string['dryrun_desc'] = 'Read from Confluence but change nothing there. The activity log shows what would have happened. Switch this on when you try a new rule.';
$string['editrule'] = 'Edit rule';
$string['editsite'] = 'Edit Confluence site';
$string['enabled'] = 'Enabled';
$string['error_badurl'] = 'That does not look like a link to a Confluence page. Open the page in Confluence and copy the address from the browser bar. Short links (/wiki/x/...) are not supported.';
$string['error_connectdeclined'] = 'Your account was not connected, because the sign-in at Atlassian was cancelled or refused.';
$string['error_connectfailed'] = 'Atlassian did not tell us who you are. Try again, or ask your administrator to check the OAuth service.';
$string['error_email'] = 'Enter the e-mail address of the Atlassian account that owns the API token.';
$string['error_https'] = 'The site address must start with https:// and include the host name.';
$string['error_identityfield'] = 'Choose one of the listed fields.';
$string['error_newaddress'] = 'Enter the API token. A stored token is used only for the address it was entered for.';
$string['error_nocourse'] = 'There is no course with this id.';
$string['error_nolink'] = 'This course is not linked to Confluence yet. Ask someone with the right to sync it.';
$string['error_nooauthsite'] = 'No Confluence site is set up for personal account connections.';
$string['error_norole'] = 'There is no role with the short name "{$a}".';
$string['error_otherhost'] = 'That page is on a different Confluence site. This course is linked to {$a}.';
$string['error_outofscope'] = 'The space {$a} is outside what this course may link to. Ask an administrator to add it to the rule\'s extra spaces.';
$string['error_pageid'] = 'A page id contains digits only.';
$string['error_pagenotlinked'] = 'This page is not linked to the course.';
$string['error_pagenotreadable'] = 'The page could not be read from Confluence: {$a}';
$string['error_pageoutofscope'] = 'This page is no longer in a space that this course may use.';
$string['error_siteinuse'] = 'This site is still used by one or more rules. Delete or change those rules first.';
$string['identity'] = 'Matching people to Atlassian accounts';
$string['identity_profilefield'] = 'Profile field: {$a}';
$string['identityfield'] = 'Identify people by';
$string['identityfield_help'] = 'Which Moodle user field tells Confluence who a person is. Besides e-mail, username and ID number you can pick any custom profile field, for example a field called "Atlassian ID" or "Work e-mail" that your SSO or an import fills in.';
$string['identitymode'] = 'The field contains';
$string['identitymode_accountid'] = 'The Atlassian account id itself (most reliable)';
$string['identitymode_email'] = 'An e-mail address (Confluence is asked who has it)';
$string['identitymode_help'] = '**Account id**: the value is used as is, no lookup is made. This is the most reliable option and works even when Atlassian hides e-mail addresses. **E-mail**: Moodle asks Confluence for the account with that address; this only works when the address is visible to the connected account. If you pick username or ID number, the value must be an account id.';
$string['issuer'] = 'OAuth 2 service';
$string['laststatus'] = 'Last sync';
$string['linkanotherpage'] = 'Link another Confluence page';
$string['linkedpages'] = 'Linked pages';
$string['linkedspace'] = 'Connected Confluence space';
$string['linkmode'] = 'What to create';
$string['linkmode_existing'] = 'Link to an existing space, publish nothing';
$string['linkmode_help'] = '**Own space per course**: every course gets its own Confluence space. **Page in a shared space**: every course gets a page under a parent page in a space that already exists. **Existing space**: Moodle only manages permissions on a space you point it to.';
$string['linkmode_ownspace'] = 'Own space per course';
$string['linkmode_sharedspace'] = 'Page in a shared space';
$string['linkpage'] = 'Link page';
$string['loglifetime'] = 'Keep the log for (days)';
$string['loglifetime_desc'] = 'Older rows in the activity log are deleted by a nightly task.';
$string['message'] = 'Message';
$string['nologs'] = 'Nothing logged yet.';
$string['norules'] = 'No rules yet. Without a rule nothing happens.';
$string['nosites'] = 'No Confluence sites yet.';
$string['notlinked'] = 'This course is not connected to Confluence.';
$string['oauthnotconnected'] = 'The OAuth 2 service for this site has no system account connected. An administrator has to connect it in Site administration, Server, OAuth 2 services.';
$string['openinconfluence'] = 'Open in Confluence';
$string['page_logs'] = 'Activity log';
$string['page_rules'] = 'Rules';
$string['page_sites'] = 'Confluence sites';
$string['pagelinked'] = 'The page is linked.';
$string['pagenotice'] = 'This page is written by Moodle and overwritten on every sync. To add your own material, create child pages below it.';
$string['pagetitletemplate'] = 'Page title';
$string['pageurl'] = 'Confluence page address';
$string['pageurl_help'] = 'Open the page in Confluence and copy the full address from the browser bar, for example `https://acme.atlassian.net/wiki/spaces/ANALYSIS1/pages/12345/Exam+rules`.';
$string['parentpageid'] = 'Parent page id';
$string['permmode'] = 'Space permissions';
$string['permmode_groups'] = 'Give Confluence groups access';
$string['permmode_help'] = '**Off**: Moodle gives no permissions, and takes back those it gave before. **Groups**: Moodle grants the levels in the role map to Confluence groups you manage (works well with SSO and SCIM). **Users**: Moodle grants levels to individual people it can match to an Atlassian account. Moodle only ever removes permissions it granted itself.';
$string['permmode_none'] = 'Off, Moodle gives no permissions';
$string['permmode_users'] = 'Give individual users access';
$string['pluginname'] = 'Confluence Bridge';
$string['priority'] = 'Priority';
$string['priority_help'] = 'If two rules are equally specific, the higher number wins.';
$string['privacy:metadata:account'] = 'Maps a Moodle user to an Atlassian account.';
$string['privacy:metadata:account:accountid'] = 'The Atlassian account id.';
$string['privacy:metadata:account:source'] = 'How the match was made (oauth, email, profile field or manual).';
$string['privacy:metadata:account:sourcehash'] = 'A fingerprint of the field value the match was made from.';
$string['privacy:metadata:account:timecreated'] = 'When the mapping was stored.';
$string['privacy:metadata:account:userid'] = 'The Moodle user id.';
$string['privacy:metadata:confluence'] = 'To create pages and set permissions the plugin sends data to Confluence.';
$string['privacy:metadata:confluence:accountid'] = 'The Atlassian account id, to grant space permissions.';
$string['privacy:metadata:confluence:coursedata'] = 'Course name, summary, activity names and, if switched on, the number of participants.';
$string['privacy:metadata:confluence:fullname'] = 'The full name, as a search term when the Atlassian account is looked up by e-mail address. The address itself is compared in Moodle and not sent.';
$string['privacy:metadata:grant'] = 'Space permissions in Confluence that Moodle gave.';
$string['privacy:metadata:grant:identifier'] = 'The Atlassian account id.';
$string['privacy:metadata:grant:operation'] = 'What the permission allows.';
$string['privacy:metadata:grant:spacekey'] = 'The space in Confluence.';
$string['privacy:metadata:grant:target'] = 'What the permission applies to.';
$string['privacy:metadata:grant:timecreated'] = 'When the permission was given.';
$string['privacy:metadata:grant:timereleased'] = 'When the permission was given up. The record is deleted once Confluence has removed it.';
$string['privacy:metadata:grant:userid'] = 'The Moodle user id.';
$string['privacy:metadata:log'] = 'The activity log shown to administrators.';
$string['privacy:metadata:log:message'] = 'What happened.';
$string['privacy:metadata:log:timecreated'] = 'When it happened.';
$string['privacy:metadata:log:userid'] = 'The user who caused it.';
$string['privacy:metadata:page'] = 'Confluence pages that a teacher linked to a course.';
$string['privacy:metadata:page:addedby'] = 'The user who linked the page.';
$string['privacy:metadata:page:timecreated'] = 'When the page was linked.';
$string['privacy:metadata:page:title'] = 'The page title.';
$string['publish_activities'] = 'List the course activities';
$string['publish_announcements'] = 'List the latest announcements';
$string['publish_participants'] = 'Show the number of participants';
$string['readcoursepage'] = 'Read the course page';
$string['resolveemail'] = 'Look up accounts by e-mail';
$string['resolveemail_desc'] = 'When the identity field holds an e-mail address, ask Confluence which account owns it. Atlassian only shows e-mail addresses that the owner or the organisation has made visible, so unmatched people are normal. Switch off if you only use groups, account ids or personal connections.';
$string['rolemap'] = 'Role map';
$string['rolemap_group'] = 'Line {$a}: users mode does not use a group name; remove the third part.';
$string['rolemap_help'] = 'One line per role. **Users mode**: `role:level`, for example `editingteacher:edit` and `student:view`. **Groups mode**: `role:level:group`, for example `student:view:moodle-{shortname}-students`. Levels: view, comment, edit, admin. Placeholders in group names: {shortname}, {fullname}, {idnumber}, {id}, {category}. Lines starting with # are ignored.';
$string['rolemap_level'] = 'Line {$a->line}: the level must be one of: {$a->levels}.';
$string['rolemap_nogroup'] = 'Line {$a}: groups mode needs a group name as third part (role:level:group).';
$string['rolemap_role'] = 'Line {$a}: the role must be a role short name such as editingteacher or student.';
$string['rule_permissions'] = 'Permissions';
$string['rule_publish'] = 'What Moodle writes on the course page';
$string['rule_space'] = 'Space and page';
$string['rule_where'] = 'Where the rule applies';
$string['rulename'] = 'Rule name';
$string['rules_intro'] = 'A rule says what happens for a course: which Confluence site, which space or page, who gets which access. The most specific rule wins: a course rule beats a category rule, a deeper category beats a higher one, and the site-wide rule is the fallback.';
$string['saved'] = 'Saved.';
$string['scope'] = 'Applies to';
$string['scope_category'] = 'Category (and below)';
$string['scope_course'] = 'One course';
$string['scope_help'] = 'Pick how far the rule reaches. If several rules match a course, the most specific one is used.';
$string['scope_system'] = 'Whole site';
$string['settings'] = 'Settings';
$string['sharedspacekey'] = 'Space key';
$string['site'] = 'Confluence site';
$string['sitename'] = 'Name';
$string['sites_intro'] = 'A site is one Confluence Cloud tenant. Add several if different parts of your organisation use different Confluence sites, then choose the site per rule.';
$string['siteurl'] = 'Site address';
$string['siteurl_help'] = 'For example `https://acme.atlassian.net`, without /wiki at the end.';
$string['space'] = 'Space';
$string['spacekeytemplate'] = 'Space key';
$string['spacekeytemplate_help'] = 'Template for the key of the new space. Placeholders: {shortname}, {idnumber}, {id}, {category}. Letters and digits only, upper case, at most 25 characters. The course id is kept at the end when the key has to be shortened. If a space with this key already exists, the course is not connected to it; use the option for an existing space for that.';
$string['spacenametemplate'] = 'Space name';
$string['sync_createpagedry'] = 'Dry run: would create the page "{$a}".';
$string['sync_createspacedry'] = 'Dry run: would create the space {$a->key} ({$a->name}).';
$string['sync_grantfailed'] = 'Could not grant {$a->permission} to {$a->subject}: {$a->problem}';
$string['sync_groupsunknown'] = 'The groups in Confluence could not be read: {$a} Permissions given to groups earlier stay.';
$string['sync_hiddenpage'] = 'The course is hidden, so its page is not written.';
$string['sync_lookupfailed'] = 'Confluence could not be asked for all accounts: {$a} These people keep what they have and are looked up later.';
$string['sync_lookuplater'] = 'The accounts of {$a} more people are looked up in the next run, in about a minute.';
$string['sync_nocourse'] = 'Course not found.';
$string['sync_nogroup'] = 'The Confluence group "{$a}" does not exist yet, so nothing was granted to it.';
$string['sync_norule'] = 'No rule applies to this course.';
$string['sync_nospace'] = 'The space {$a} named in the rule does not exist, or the connected account cannot see it.';
$string['sync_pagecreated'] = 'Created page "{$a}".';
$string['sync_pageexists'] = 'A page titled "{$a}" already exists in the space. The plugin never overwrites pages it did not create. Rename that page or change the page title template in the rule.';
$string['sync_pagegone'] = 'The page was deleted in Confluence and is written again.';
$string['sync_pagelinked'] = 'Linked page {$a->id} ({$a->title})';
$string['sync_pagesame'] = 'Page is up to date.';
$string['sync_pageupdated'] = 'Updated page "{$a}".';
$string['sync_permissions'] = 'Changed permissions: +{$a->added} / -{$a->removed}, {$a->kept} already fine.';
$string['sync_permissionsdry'] = 'Dry run: would change permissions: +{$a->added} / -{$a->removed}, {$a->kept} already fine.';
$string['sync_permissionsfailed'] = 'Failed: {$a}.';
$string['sync_permissionslater'] = 'Dry run: permissions are checked after the link exists.';
$string['sync_removefailed'] = 'Could not remove a permission: {$a}';
$string['sync_revoked'] = 'Removed {$a->count} permission(s) from the space {$a->space}.';
$string['sync_revokedry'] = 'Dry run: would remove {$a->count} permission(s) from the space {$a->space}.';
$string['sync_revokeerror'] = 'Could not remove permissions from the space {$a->space}: {$a->problem}';
$string['sync_revokefailed'] = '{$a} failed and will be tried again.';
$string['sync_revokegiveup'] = 'The space was not found for 30 days, so Moodle stops trying. If it still exists, remove the permissions there by hand.';
$string['sync_siteoff'] = 'The site "{$a}" is switched off.';
$string['sync_spacecreated'] = 'Created space {$a}.';
$string['sync_spaceexists'] = 'A space with the key {$a} already exists and was not created for this course. The plugin never takes over a space. Change the space key template, or, to connect that space on purpose, let an administrator add a rule for this course that links to an existing space.';
$string['sync_spacelost'] = 'The space {$a} was created, but Confluence does not return it.';
$string['sync_stopped'] = 'Stopped, because further requests would fail as well. {$a} change(s) are left for a later run.';
$string['sync_takeback'] = '{$a} permission(s) given earlier will be taken back.';
$string['sync_takebackdry'] = 'Dry run: would take back {$a} permission(s) given earlier.';
$string['sync_unmatched'] = '{$a} user(s) could not be matched to an Atlassian account and got no access. They can connect their account from their profile menu, or an admin can add the mapping.';
$string['sync_updatepagedry'] = 'Dry run: would update the page "{$a}".';
$string['sync_waiting'] = 'The course is hidden, so {$a} user(s) or group(s) get access once it is visible.';
$string['syncnow'] = 'Sync now';
$string['syncqueued'] = 'Sync queued. It runs with the next cron run.';
$string['task_cleanlog'] = 'Delete old Confluence Bridge log entries';
$string['task_syncall'] = 'Sync courses with Confluence';
$string['testconnection'] = 'Test connection';
$string['testfailed'] = 'The connection failed: {$a}';
$string['testok'] = 'Connection works.';
