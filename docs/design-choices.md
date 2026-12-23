# Design choices

This page records the four decisions behind the plugin, the alternatives, and the options that remain configurable.

## 1. Supported Confluence products

**Chosen: Confluence Cloud, several sites.**

Each site (tenant) has its own address, its own credentials and its own users. The plugin stores them as separate
*sites* and a rule points at one of them. This suits organisations that run more than one Atlassian site, for example
one per faculty.

| Option | Status |
|---|---|
| Cloud, several sites | Built |
| Cloud, one site | Supported, with a single entry in the list |
| Data Center / Server | Not built. Different authentication (personal access tokens), different API paths. A site type could be added later. |

## 2. Automations

**Chosen: all four.**

| Automation | What it does | Where to configure |
|---|---|---|
| Course to space or page | Creates a space per course, or a page in a shared space, and remembers the link | Rule, "Space and page" |
| Embed and link pages | Shows the course page inside Moodle, lets teachers link extra pages within the allowed scope | Course panel, rule field "Extra spaces" |
| Permission sync | Grants space permissions based on Moodle roles, by group or by person | Rule, "Permissions" |
| Publish Moodle content | Writes description, activities, announcements, participant count to the course page | Rule, "What Moodle writes" |

Not built, but possible within the current structure: labels from course categories, attachments, a course-end archive
step, grade summaries (with privacy implications), comment mirroring.

## 3. Plugin shape

**Chosen: one `local_` plugin.**

A local plugin installs once, owns its tables and can be configured under the admin menu. The alternative was a suite:
the local plugin plus a text filter (embed a page anywhere with a tag) and a block. A suite takes more effort to install
and to maintain across Moodle versions. A filter could be added as a second plugin that uses the same classes.

## 4. How people are matched

**Chosen: matching by a configurable field, plus an optional personal connection.**

Permissions go to Atlassian accounts, not to e-mail addresses, so Moodle needs each person's account id. There are three
ways to get it:

1. The person connects their own Atlassian account (OAuth). Most reliable; each person has to do this once.
2. A Moodle field holds the account id. Reliable, needs the id to get into Moodle (SSO claim, CSV import, API).
3. A Moodle field holds an e-mail address and Moodle searches Confluence for the account. This works only where
   Atlassian shows that address to the connected account.

The field can be e-mail, username, ID number, phone, institution, department, or any custom profile field. See [identity
mapping](identity-mapping.md).

Alternatively, access can be given to Confluence groups that the identity provider keeps in sync. Then no matching of
people is needed. This is the recommended option where such groups exist.

## Configuration options

| Where | Option | Values | Default |
|---|---|---|---|
| Site | Sign-in method | API token, OAuth 2.0 | API token |
| Site | Identify people by | e-mail, username, ID number, phone 1/2, institution, department, any profile field | e-mail |
| Site | The field contains | e-mail, account id | e-mail |
| Rule | Applies to | whole site, category and below, one course | whole site |
| Rule | What to create | own space, page in shared space, existing space | own space |
| Rule | Space key | template with `{shortname}` `{idnumber}` `{id}` `{category}` | `M{id}` |
| Rule | Create automatically (visible courses) | on, off | off |
| Rule | Extra spaces courses may link to | list of space keys | none |
| Rule | Publish | activities, announcements, participant count | activities |
| Rule | Space permissions | off, groups, users | off |
| Rule | Role map | `role:level` or `role:level:group` per line | empty |
| Global | Dry run | on, off | off |
| Global | Look up accounts by e-mail | on, off | on |
| Global | Log lifetime | days | 90 |
