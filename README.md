# Confluence Bridge for Moodle

A local plugin that connects Moodle to one or more Confluence Cloud sites. It links courses to Confluence spaces or
pages and derives space permissions from Moodle roles.

[![CI](https://github.com/Fliega/moodle-local_confluencebridge/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_confluencebridge/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_confluencebridge?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_confluencebridge/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Documentation](#documentation) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Mockup of the administration page with the list of connected Confluence sites](docs/images/mock-sites.png)

## Overview

Institutions that use Confluence next to Moodle usually create course spaces and maintain access to them by hand.
Confluence Bridge does this from Moodle. A rule decides which Confluence site a course belongs to, whether it gets its
own space or a page in a shared space, what Moodle writes there and who receives access. With the rule option *Create
automatically*, new courses are connected without further action once they are visible.

Moodle events, such as a new course, a changed enrolment or a role assignment, queue a sync of the affected course. A
nightly task covers changes that were missed. Both run through Moodle cron. When an enrolment ends, the next sync
removes the space permissions that Moodle gave to that person.

> **Status:** This is a beta release. It was tested with a stand-in for Confluence, not yet with a real Confluence site. Try it
> with a separate site and in *Dry run* first.

## Features

### Sites and rules

- Several Confluence Cloud sites, each with its own credentials, account matching and permission records
- Sign-in with an API token or with OAuth 2.0 (3LO) through a Moodle OAuth 2 service
- Rules for the whole site, a category or one course; the most specific rule applies
- Dry run mode that reads from Confluence but writes nothing
- Activity log with the result of every sync and the reason for warnings and errors

### Spaces and pages

- Own space per course, created by Moodle; a space that already exists is never taken over
- Alternatively, a page under a parent page in a shared space, or an existing space in which Moodle manages only
  permissions
- Course page with the course description and, depending on the rule, the list of activities, the latest announcements
  and the number of participants
- Teachers can link further Confluence pages, limited to the course space and the spaces listed in the rule

### Permissions

- Moodle roles map to four levels: view, comment, edit and admin
- Access is granted to Confluence groups or to individual people
- Moodle removes only permissions it granted itself, also when a course or a rule is deleted
- People are matched by e-mail, username, ID number, another user field or a custom profile field, or by a personal
  connection to their Atlassian account

## Screenshots

The images are mockups drawn to show the screens. They are not captures of a running site.

**Rule with scope, space and role map**

![Mockup of the rule form with scope, space and role map](docs/images/mock-rule.png)

**Permissions of a space, including a group that was set by hand and is left unchanged**

![Mockup of the permission table of a Confluence space with a manually added group](docs/images/mock-permissions.png)

**Course page written by Moodle**

![Mockup of the page that Moodle writes into Confluence](docs/images/mock-confluence.png)

**Confluence panel of a course**

![Mockup of the Confluence panel in a Moodle course](docs/images/mock-course.png)

**Activity log**

![Mockup of the activity log with warnings and an error](docs/images/mock-logs.png)

## Architecture

![Diagram of Moodle events and tasks, the sync, and the Confluence sites](docs/images/architecture.svg)

A sync has up to four steps: make sure the space exists, write the course page, set the permissions and record the
result in the activity log. Publishing and permissions are switched on or off in each rule. The reasons for this design
and the alternatives are described in [Design choices](docs/design-choices.md).

## Compatibility

| | |
| --- | --- |
| Component | `local_confluencebridge` |
| Install path | `local/confluencebridge` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 0.2.0 (beta) |
| Dependencies | A Confluence Cloud site and an Atlassian account for Moodle. No other plugins. |

## Quality

Version 0.2.0, 27 December 2026. The trials with a large course, many courses, failures and the update were made with 0.1.5, which
talks to Confluence in the same way:

| What | How much |
| --- | --- |
| Unit tests | 189 tests with 1,298 checks on Moodle 5.3 (PostgreSQL and MariaDB) and Moodle 4.5 (PostgreSQL) |
| Browser tests | 6 scenarios with 69 steps in Chrome and in Firefox on Moodle 5.3, in Chrome on Moodle 4.5, with accessibility checks of the course panel |
| Large course | 300 students with access for each person: 404 requests and 3 seconds for the first sync, 4 requests without changes |
| Many courses | 128 courses connected in one cron run of 23 seconds, with 2,442 permissions |
| Failures | Wrong token, no rights, request limit, outage, hanging server, cut and unreadable answers, redirects to other servers |
| Random failures | 72 runs with 120 students in which requests failed at random, 1,025 times somebody joined or left, and 12 courses were deleted during their sync: nobody who stayed lost access, and one run without failures made all permissions right |
| Security | Pages with scripts, frames and event handlers; requests to internal addresses; token searched in all tables, pages and logs |
| Update | 100,000 connections of 0.1.4 updated in less than a second |

All trials used a stand-in for Confluence that answers like the documented interface. Nothing was tested with a real
Confluence site. Connecting one's own account with OAuth 2.0 was tried with a stand-in for the sign-in of Atlassian, and a site that
uses OAuth 2.0 for the synchronisation was not tested. These figures do not
replace a trial with your own site. The [test plan](docs/TEST_PLAN.md) has all cases, the test data and the stand-in.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_confluencebridge/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `local/confluencebridge` (`public/local/confluencebridge` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation. Moodle cron must be running.
3. Create a service account in Atlassian and an API token, see [Connecting Confluence](docs/connect-confluence.md).
4. Add the site under *Site administration > Plugins > Local plugins > Confluence Bridge > Confluence sites* and select
   *Test connection*.

## Quick start

1. Switch on *Dry run* in the settings.
2. Add a rule for a single test course.
3. Open *Confluence* in the course menu, select *Sync now* and run cron.
4. Check the activity log. If it shows the expected actions, switch off dry run and sync again.

[Getting started](docs/getting-started.md) describes these steps in detail.

## Configuration

*Site administration > Plugins > Local plugins > Confluence Bridge > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Dry run | Off | Read from Confluence without changing anything; the log shows the planned actions |
| Look up accounts by e-mail | On | Search Confluence for the account that belongs to an e-mail address |
| Keep the log for (days) | 90 | Older log entries are deleted by a nightly task |

The options of sites and rules, with their defaults, are listed in
[Design choices](docs/design-choices.md#configuration-options).

## Documentation

| Document | Content |
| --- | --- |
| [Getting started](docs/getting-started.md) | Installation and the first sync |
| [Connecting Confluence](docs/connect-confluence.md) | API token, OAuth, several sites, groups |
| [Permissions and scope](docs/permissions-and-scope.md) | Permission levels, end of access, what is never changed |
| [Identity mapping](docs/identity-mapping.md) | E-mail, profile fields, account ids |
| [Rules cookbook](docs/rules-cookbook.md) | Example rules |
| [Design choices](docs/design-choices.md) | Decisions, alternatives and all options |
| [Troubleshooting](docs/troubleshooting.md) | Messages, causes and solutions |
| [Development](docs/development.md) | Code layout, tests, unverified parts |
| [Test plan](docs/TEST_PLAN.md) | Cases for a check by hand, test data, real test |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `local/confluencebridge:manage` | None (site administrators) | Manage sites, rules and the activity log |
| `local/confluencebridge:viewpages` | Student, teachers, manager | See the Confluence panel of a course and read linked pages |
| `local/confluencebridge:linkpages` | Editing teacher, manager | Link further Confluence pages |
| `local/confluencebridge:synccourse` | Editing teacher, manager | Start a sync of a course |
| `local/confluencebridge:connectaccount` | Authenticated user | Connect one's own Atlassian account |

## Security and privacy

- API tokens are stored with Moodle's encryption and are used only for the site address they were entered for.
- Moodle reads Confluence pages with the service account. A user can therefore read a linked page in Moodle without
  having access to it in Confluence. Only pages in the course space and in the spaces listed in the rule can be linked,
  and this is checked again when a page is shown.
- Course pages contain the course name and description, activity names, announcement subjects and, if selected, the
  number of participants. Moodle adds no grades, names of students or e-mail addresses. Only activities and
  announcements that everybody in the course can see are listed, and no page is written while a course is hidden.
- When permissions are given to individual people, their Atlassian account ids are sent to Confluence. The lookup by
  e-mail searches Confluence for the full name of the person and compares the visible e-mail addresses.
- The Privacy API is implemented for account matches, linked pages, permissions given to a person and the activity log.
- The plugin provides no web services.

## Known limitations

- The following parts have not been verified against a live Confluence site: the lookup of accounts by e-mail, the
  removal of individual space permissions, and OAuth through the Moodle OAuth 2 service.
  [Development](docs/development.md#unverified-parts) has the complete list.
- Atlassian hides e-mail addresses by default. Fields that hold the Atlassian account id are the reliable way to match
  people.
- Confluence Data Center and Server are not supported.
- Moodle does not manage the membership of Confluence groups. When access is given to groups, the identity provider has
  to remove people who leave a course.
- Roles assigned in a category are not taken into account, only roles assigned in the course.
- A manual sync of a hidden course creates the space, but writes no page and gives access only to people who can open
  hidden courses. The others get access with the first sync after the course becomes visible.
- Attachments, such as images, are not shown in pages embedded in Moodle.
- Links between courses and Confluence are not part of course backups.
- Moodle never deletes a space or a page in Confluence.

## Roadmap

- Mirroring of comments
- Labels from course categories
- Attachments
- Grade summaries

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
