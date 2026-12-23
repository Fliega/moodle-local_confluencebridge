<p align="center"><img src="docs/images/hero.svg" alt="Confluence Bridge" width="100%"></p>

# Confluence Bridge for Moodle

`local_confluencebridge` connects Moodle to one or more Confluence Cloud sites and keeps the two in step.

A course gets created in Moodle. A few minutes later it has a Confluence space (or a page in a shared space), with the course description and activity list on it, and with the right people allowed in. Teachers edit, students read, nobody has to open a ticket. When someone is unenrolled, their access goes away on the next sync.


Maintained by [@Fliega](https://github.com/Fliega). GPL v3 or later, like Moodle.

![Moodle admin: the list of connected Confluence sites](docs/images/mock-sites.png)

> The screenshots in this README are mockups drawn to show the screens. They are not captures from a running site. See [Status](#status) for what has and has not been run.

## What it does

**Several Confluence sites at once.** Each site is a separate tenant with its own login. Your science faculty can be on one Confluence and the business school on another. A rule decides which course goes where.

**Rules, not switches.** You write a rule for the whole site, for a category, or for one course. The most specific rule wins, so Mathematics can behave differently from the rest of Science without touching the rest.

![Edit a rule: scope, space and role map](docs/images/mock-rule.png)

**Three ways to link a course.**
Its own space (`SCI42`, created on demand; a space that already exists is never taken over), a page under a parent page in a space that already exists, or an existing space that Moodle only manages permissions on.

**Permissions that follow roles.** Map Moodle roles to four levels (view, comment, edit, admin) and give them either to Confluence groups or to individual people. Moodle only removes permissions it granted itself, and takes them back when a course or rule is deleted. The group your Confluence admins set up by hand stays exactly as it was.

![The permission table of a space, with a human-set group left alone](docs/images/mock-permissions.png)

**Works with how you identify people.** Match by e-mail, username, ID number, or any custom profile field. If that field holds the Atlassian account id, no lookup is needed at all. See [identity mapping](docs/identity-mapping.md).

**Content from Moodle.** The course page lists activities, the latest announcements and optionally the number of participants. No grades, no student names.

![The page Moodle writes into Confluence](docs/images/mock-confluence.png)

**Linking more pages, inside a fence.** Teachers paste a Confluence URL and the page shows up in the course. They can only link pages from the course's own space and from spaces the rule lists. The plugin checks that the page really lives in that space, so a crafted URL doesn't get around it.

![The Confluence panel of a course](docs/images/mock-course.png)

**Nothing happens in the dark.** There is a dry run mode that reads but never writes, and an activity log that says what changed or why it didn't.

![Activity log with warnings and an error explained in plain words](docs/images/mock-logs.png)

## How it fits together

![Architecture](docs/images/architecture.svg)

Moodle events (course created, enrolment changed, role assigned) queue a sync for the affected course. A nightly task catches anything that was missed. A sync does at most four things: make sure the space exists, write the course page, set the permissions, log what happened. Each of those can be switched off per rule.

## How this was set up

Before the code was written, four decisions were made. They explain why the plugin looks the way it does, and what you can still change. The full list of options is in [docs/design-choices.md](docs/design-choices.md).

| Question | Chosen | Other options |
|---|---|---|
| Which Confluence? | Cloud, several sites | Single Cloud site; Data Center (not built) |
| Which automations? | Course to space/page, embed and link pages, permission sync, publish Moodle content | Roadmap: comments, labels, attachments, grade summaries |
| Plugin shape? | One `local_` plugin | A suite with a filter and a block (not built) |
| Who is who? | Match by field, optional personal OAuth connection | Email only (still possible, it is one setting) |

## Install in five steps

1. Copy the plugin to `local/confluencebridge` in your Moodle and run the upgrade (Site administration, Notifications).
2. Create a service account in Atlassian and an API token. [Step by step](docs/connect-confluence.md).
3. Add the site under *Site administration, Plugins, Local plugins, Confluence Bridge, Confluence sites* and press Test connection.
4. Add one rule. Start with a rule for a single test course and switch on **Dry run** in the settings.
5. Open the course, press Sync now, run cron, read the activity log. If it says what you expected, switch dry run off.

[Getting started](docs/getting-started.md) has the same in more detail.

## Documentation

| | |
|---|---|
| [Getting started](docs/getting-started.md) | Installing and the first sync |
| [Connect Confluence](docs/connect-confluence.md) | API token, OAuth, several tenants, groups |
| [Permissions and scope](docs/permissions-and-scope.md) | What the levels mean, what is never touched |
| [Identity mapping](docs/identity-mapping.md) | E-mail, profile fields, account ids |
| [Rules cookbook](docs/rules-cookbook.md) | Copy-and-adapt examples |
| [Design choices](docs/design-choices.md) | The questions behind the plugin and every option |
| [Troubleshooting](docs/troubleshooting.md) | The messages you will see and what to do |
| [Development](docs/development.md) | Tests, CI, how the code is laid out |

## Status

Version 0.1.1, alpha. Be straight with yourself about what that means.

The plain-PHP unit tests (65 checks covering levels, permission planning, rule matching, key generation, URL parsing, storage-format output, role maps, scope guard, identity helpers and the API client against a fake Confluence). All PHP files lint clean and no line is longer than 132 characters.

Need to be verified: Looking up an account by e-mail (Atlassian hides addresses by default, so account-id fields are the dependable way), removing individual space permissions, and OAuth through Moodle's OAuth 2 service. Run it against a test Confluence first. [docs/development.md](docs/development.md) lists the soft spots in full.

## Requirements

Moodle 4.5 to 5.3, PHP 8.1 or newer, a Confluence Cloud site, an Atlassian account for Moodle to act as.

## Contributing and support

Issues and pull requests are welcome at the repository. For anything involving credentials, never paste tokens in an issue. Copyright 2026 Fliega ([@Fliega](https://github.com/Fliega)), GPL v3 or later, see [LICENSE](LICENSE).
