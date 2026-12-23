# Design choices

Four questions shaped this plugin before any code existed. They are written down here so you can see what was decided, what the alternatives were and where you can still steer.

## 1. Which Confluence?

**Chosen: Confluence Cloud, several sites.**

Each site (tenant) has its own address, its own credentials and its own users. The plugin stores them as separate *sites* and a rule points at one of them. This is what you want if an organisation runs more than one Atlassian site, or if different faculties pay for different ones.

| Option | Status |
|---|---|
| Cloud, several sites | Built |
| Cloud, one site | Works, it is just a single entry in the list |
| Data Center / Server | Not built. Different authentication (personal access tokens), different API paths. A site type could be added later. |

## 2. Which automations?

**Chosen: all four.**

| Automation | What it does | Where to configure |
|---|---|---|
| Course to space or page | Creates a space per course, or a page in a shared space, and remembers the link | Rule, "Space and page" |
| Embed and link pages | Shows the course page inside Moodle, lets teachers link extra pages within the allowed scope | Course panel, rule field "Extra spaces" |
| Permission sync | Grants space permissions based on Moodle roles, by group or by person | Rule, "Permissions" |
| Publish Moodle content | Writes description, activities, announcements, participant count to the course page | Rule, "What Moodle writes" |

Not built yet, but the structure leaves room: labels from course categories, attachments, a course-end archive step, grade summaries (careful with privacy), comment mirroring.

## 3. Plugin shape

**Chosen: one `local_` plugin.**

A local plugin installs once, owns its tables and can be configured under the admin menu. The alternative was a suite: the local plugin plus a text filter (embed a page anywhere with a tag) and a block. That is more to install and more to keep working across Moodle versions. If people ask for the filter, it can come as a second small plugin that uses the same classes.

## 4. How people are matched

**Chosen: match by a field you pick, plus an optional personal connection.**

Permissions go to Atlassian accounts, not to e-mail addresses, so Moodle needs each person's account id. There are three ways to get it:

1. The person connects their own Atlassian account (OAuth). Most reliable, needs the person to click once.
2. A Moodle field holds the account id. Reliable, needs the id to get into Moodle (SSO claim, CSV import, API).
3. A Moodle field holds an e-mail address and Moodle asks Confluence who owns it. Works only where Atlassian shows that address to the connected account.

The field can be e-mail, username, ID number, phone, institution, department, or any custom profile field. See [identity mapping](identity-mapping.md).

Or skip people altogether and give access to Confluence groups that your identity provider already keeps in sync. For most universities that is the better design, and the plugin supports it.

## Every option, in one place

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
