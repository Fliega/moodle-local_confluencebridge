<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Confluence Bridge, beta. A rule turns teachers, assistants and students of a Moodle course into edit, comment and view permissions of a Confluence space. A student who left loses access. Permissions set by hand stay untouched."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_confluencebridge/releases"><img src="docs/images/button-download.svg" width="172" alt="Download the beta"></a>
<a href="docs/getting-started.md"><img src="docs/images/button-start.svg" width="154" alt="Getting started"></a>
<a href="docs/development.md#unverified-parts"><img src="docs/images/button-unverified.svg" width="178" alt="What is not verified"></a>
</p>

> [!WARNING]
> **No real Confluence site has been used in the tests**, only a stand-in that answers like the documented interface. Start with a
> separate site and *Dry run*: Moodle then reads from Confluence, writes nothing, and logs what it would do.

Every term somebody creates course spaces in Confluence, adds the teachers, adds the students, and forgets to remove those who
left. Confluence Bridge does it from Moodle. This is a whole rule for the permissions:

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-assistants
student:view:moodle-{shortname}-students
```

Role, level, Confluence group. If the rule is set to people instead of groups, leave out the last part, and Moodle gives access to
each person.

<table>
<tr>
<td width="50%" valign="top"><b>Moodle writes</b><br>a space for each course or a page in a shared one, with the description and, if you want, activities, announcements and the number of participants. No grades, no names of students.</td>
<td width="50%" valign="top"><b>Moodle never touches</b><br>permissions it did not give, and the members of Confluence groups. It never deletes a space or a page, and takes over an existing space only if a rule names it.</td>
</tr>
</table>

<details>
<summary><b>Groups or people?</b> Groups, if your identity provider fills them</summary>

<br>

Then nobody has to be matched. But Moodle does not manage who is in a group: when a student leaves a course, the identity provider
has to remove them there.

For single people Moodle needs their Atlassian account. Atlassian hides e-mail addresses by default, so a profile field with the
account id is the reliable way. [How people are matched](docs/identity-mapping.md)

</details>

<details>
<summary><b>When does access end?</b> With the next sync after somebody leaves, at the latest at night</summary>

<br>

The same goes for a deleted course or rule. If Confluence cannot be reached, Moodle keeps its list and tries again every night. In
dry run, or while a site is switched off, nothing is taken back. [Details](docs/permissions-and-scope.md#when-access-ends)

</details>

<details>
<summary><b>Who can read Confluence pages in Moodle?</b> People in the course, even without access in Confluence</summary>

<br>

Moodle reads with its own service account. Teachers can link only pages from the space of the course and from spaces that the
rule lists. Do not list a space that holds confidential pages.

</details>

### Your first course

1. Install the [ZIP](https://github.com/Fliega/moodle-local_confluencebridge/releases) on Moodle 4.5 to 5.3 (folder
   `local/confluencebridge`, below `public/` from 5.1 on). You need Confluence **Cloud**; Data Center and Server are not supported.
2. [Connect the site](docs/connect-confluence.md) with an API token, and switch on *Dry run*.
3. Add a rule for one test course, press *Sync now* in that course, and run cron.
4. Read the activity log. If it says what you expect, switch dry run off.

More: [example rules](docs/rules-cookbook.md) | [permissions](docs/permissions-and-scope.md) |
[error messages](docs/troubleshooting.md) | [why it is built like this](docs/design-choices.md)

## Quality

<details>
<summary>219 unit tests, and 72 runs with random failures in which nobody who stayed lost access. All with a stand-in for Confluence.</summary>

<br>

| What | How much (version 0.2.2; the rows marked * were measured with 0.1.5) |
|---|---|
| Unit tests | 219 tests with 1,387 checks, on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 13 scenarios with 170 steps in Chrome on Moodle 4.5 and 5.3; in Firefox with version 0.2.1 |
| Large course * | 300 students with access for each person: 404 requests and 3 seconds for the first sync, 4 requests without changes |
| Many courses * | 128 courses connected in one cron run of 23 seconds, with 2,442 permissions |
| Failures * | wrong token, no rights, request limit, outage, hanging server, unreadable answers, redirects to other servers |
| Random failures * | 72 runs with 120 students, 1,025 times somebody joined or left, 12 courses deleted during their sync: one run without failures made all permissions right |
| Security (0.2.0) | pages with scripts, frames and event handlers; requests to internal addresses; token searched in all tables, pages and logs |
| Update * | 100,000 connections of 0.1.4 in less than a second |

Not tested: a real Confluence site, and a site that uses OAuth 2.0 for the sync. Connecting one's own account was tried with a
stand-in for the sign-in of Atlassian. The [test plan](docs/TEST_PLAN.md) has all cases and the stand-in, so you can repeat them.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Development](docs/development.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
