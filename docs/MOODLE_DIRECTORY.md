# Listing for the Moodle plugins directory

## Name

Atlassian Confluence Bridge: course spaces and access

## Short summary

Confluence Cloud integration for Moodle 4.5 to 5.3: create a Confluence space or page for each course, set space permissions from Moodle roles and enrolments, and link wiki pages in courses. Alpha release.

## Description

Many departments run their project wikis in Confluence and their courses in Moodle. At the start of term somebody creates a space for each course, copies the list of participants and sets the permissions. In the middle of term the list is out of date, and people who left the course can still open the space.

Atlassian Confluence Bridge lets Moodle do this work by rule. In the administration menu it is called Confluence Bridge.

### Rules decide what happens to a course

A rule applies to the whole site, a category or one course, and the most specific rule is used. It defines:

- which Confluence site the course belongs to, if you have more than one
- whether the course gets its own space, a page in a shared space, or only permissions in a space that already exists
- what Moodle writes on the course page: the description and, if you want, the list of activities, the latest announcements and the number of participants
- which Moodle role gets which level in Confluence: view, comment, edit or admin
- whether new courses are connected automatically once they are visible

### Access follows enrolment

When somebody joins or leaves a course, a sync of this course is queued and runs with cron. A nightly task catches what was missed. Moodle removes only permissions it has given itself. Permissions set by hand in Confluence stay, and Moodle never deletes a space or a page there.

Permissions can go to individual people or to Confluence groups. With groups, your identity provider has to keep the membership up to date, because the plugin does not manage it.

### Roles in Moodle

- Site administrators manage Confluence sites, rules and the activity log. No other role can do this by default.
- Editing teachers and managers can start a sync of their course and link more Confluence pages, limited to the spaces the rule allows.
- Students and teachers see the Confluence panel of the course and can read linked pages inside Moodle.
- Everybody can connect their own Atlassian account if the site uses OAuth 2.0.

Moodle reads linked pages with its service account. Students can therefore read a linked page in Moodle even if they have no access to it in Confluence.

### Data that leaves your site

This plugin sends data to Confluence Cloud, a service of Atlassian. Course pages carry the course name and description and the parts chosen in the rule. Moodle adds no grades, participant names or email addresses to them. If people get access individually, their Atlassian account ids are sent. If accounts are looked up by email, the full name is sent as a search term, and the address is compared in Moodle.

In Moodle, the plugin stores account matches, permissions given to a person, linked pages and the activity log. API tokens are encrypted. The Moodle Privacy API is implemented for export and deletion. Check your agreement with Atlassian before you connect real courses.

### What you need at Atlassian

- A Confluence Cloud site and a service account with a Confluence licence and the right to create spaces.
- For sign-in with an API token: the email address of the service account and a token created in its Atlassian account settings.
- For sign-in with OAuth 2.0: an OAuth 2.0 app of your own in the Atlassian developer console. Enter its client id and secret as a custom service under Site administration > Server > OAuth 2 services. The steps are described in docs/connect-confluence.md of the plugin.

### First sync with a test course

1. Create a service account and an API token at Atlassian. The account needs a Confluence licence and the right to create spaces.
2. Add the site under Site administration > Plugins > Local plugins > Confluence Bridge > Confluence sites and select Test connection.
3. Turn on Dry run in the settings. Moodle then reads from Confluence and writes nothing.
4. Add a rule for one course, open Confluence in the course menu, select Sync now and let cron run.
5. Read the activity log. If the planned actions are right, turn off Dry run and sync again.

### State of development

This is an alpha release for testing with a separate Confluence site. The automated tests use a simulated Confluence. The account lookup by email, the setting and removal of space permissions, and sign-in with OAuth 2.0 have not been verified against a live site, so check these first.

- Confluence Data Center and Server are not supported.
- Only roles assigned in the course count, not those assigned in a category.
- Atlassian hides most email addresses. A profile field with the Atlassian account id is the reliable way to match people.
- Images in linked pages are not shown in Moodle.
- The links to Confluence are not part of course backups.

## Tags

Confluence, Atlassian, wiki, integration, course spaces, permissions, enrolment sync, documentation

## Links

- Source code: https://github.com/Fliega/moodle-local_confluencebridge
- Documentation: https://github.com/Fliega/moodle-local_confluencebridge#readme
- Issue tracker: https://github.com/Fliega/moodle-local_confluencebridge/issues
