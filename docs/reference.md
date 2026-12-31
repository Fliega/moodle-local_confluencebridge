# Confluence Bridge: reference

## Architecture

![Diagram of Moodle events and tasks, the sync, and the Confluence sites](images/architecture.svg)

A sync has up to four steps: make sure the space exists, write the course page, set the permissions and record the
result in the activity log. Publishing and permissions are switched on or off in each rule. The reasons for this design
and the alternatives are described in [Design choices](design-choices.md).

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

## Configuration

*Site administration > Plugins > Local plugins > Confluence Bridge > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Dry run | Off | Read from Confluence without changing anything; the log shows the planned actions |
| Look up accounts by e-mail | On | Search Confluence for the account that belongs to an e-mail address |
| Keep the log for (days) | 90 | Older log entries are deleted by a nightly task |

The options of sites and rules, with their defaults, are listed in
[Design choices](design-choices.md#configuration-options).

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
  [Development](development.md#unverified-parts) has the complete list.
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
