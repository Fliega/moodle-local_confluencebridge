# Listing for the Moodle Marketplace

## Name

Atlassian Confluence Bridge: course spaces and access

## Short summary

Confluence Cloud integration for Moodle 4.5 to 5.3: create a Confluence space or page for each course, give access by Moodle role and enrolment, and show linked wiki pages in the course. Beta version.

## Description

`Local plugin [local/confluencebridge]`

Moodle creates a Confluence space for each course and gives and takes back access as people join and leave. This is a beta version for Confluence Cloud, so start with a test course. It needs an account at Atlassian, but no other Moodle plugin.

**Highlights**

- **One rule**: choose a site, a category or a course, and new spaces are created by themselves
- **Access follows the course**: teachers may edit and students may read; whoever leaves loses access
- **People or groups**: give access to single accounts or to Confluence groups
- **Pages in the course**: show a linked Confluence page inside of Moodle
- **Dry run**: see what would happen before anything is changed in Confluence
- **Activity log**: every sync with its result and the reason for a warning
- **Careful with your work**: the plugin never deletes a space, and access given by hand stays
- **What goes to Atlassian**: the course description and account ids, and the full name if you search by email. Never grades

*Limits: Beta: tested against a simulated Confluence, not yet against a real site. Confluence Data Center and Server do not work. Everybody in a course can read the pages linked there.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Confluence Bridge, beta. A rule turns teachers, assistants and students of a Moodle course into edit, comment and view permissions of a Confluence space. A student who left loses access. Permissions set by hand stay untouched.
2. The Confluence page of a course in Moodle: the connected space BIO101 with the time of the last sync, three linked wiki pages, the button Sync now and a field to link another page.
3. The form for a rule. It applies to all courses in the category Biology and gives access to single people: editing teachers may edit, students may view.
4. A wiki page with laboratory safety rules, opened by a student inside the Moodle course, with links to Confluence and back to the course panel.
5. The activity log from bottom to top: a dry run, two new spaces with a warning about a person without a matching account, three linked pages, and a later sync that gave and took back access.

## Tags

Confluence, Atlassian, wiki, integration, course spaces, permissions, enrolment sync, documentation

## Links

- Source code: https://github.com/Fliega/moodle-local_confluencebridge
- Documentation: https://github.com/Fliega/moodle-local_confluencebridge#readme
- Issue tracker: https://github.com/Fliega/moodle-local_confluencebridge/issues
