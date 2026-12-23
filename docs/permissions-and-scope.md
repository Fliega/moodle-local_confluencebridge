# Permissions and scope

Two separate questions come up in every installation: *who gets access to what in Confluence*, and *what may Moodle users reach through Moodle*. The plugin handles both and keeps them apart.

![Rule scope and levels](images/scope.svg)

## Who gets what in Confluence

You choose a mode per rule.

**Off.** Moodle gives no permissions. You manage them in Confluence. Fine if you only want the pages. If the rule gave permissions before, Moodle takes those back.

**Groups.** Each line of the role map names a Confluence group. Moodle grants that group the line's level on the space. Group membership is not Moodle's business. This is the mode to use when you have SSO provisioning, because there is nothing to match and nothing to look up.

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-teachers
student:view:moodle-{shortname}-students
```

**Users.** Moodle looks at who is enrolled with which role, finds each person's Atlassian account ([how](identity-mapping.md)) and grants the level directly. Needs more care: people without a matched account get nothing, and the log tells you how many.

```
editingteacher:edit
student:view
```

### The four levels

| Level | Confluence operations granted |
|---|---|
| view | read space |
| comment | view, add comments |
| edit | comment, add pages, add attachments |
| admin | edit, delete pages, comments and attachments, archive pages, administer the space |

If a person holds two roles, the stronger level applies. A student who is also a teaching assistant on the same course gets the assistant's level.

### What Moodle will not touch

Moodle records every permission it grants. On each sync it compares three things: what the roles say should exist, what exists in Confluence, and what Moodle granted earlier. It adds what's missing and removes only what it granted before and no longer wants. A group your admins added by hand, a colleague you made space admin, an anonymous-access setting: none of those are in Moodle's record, so none of them are changed.

The flip side: if someone granted the same permission by hand before Moodle did, Moodle treats it as already there and will not remove it later.

### When access ends

Unenrol a student, or suspend the account, or end the enrolment date. The next sync (triggered by the event, or at the latest the nightly one) removes the grants Moodle made. This includes hidden courses. Access also starts with the enrolment, not before. In groups mode nothing changes in the space, because the student left the *Moodle role*, and group membership is managed elsewhere. Make sure your provisioning removes people from the group too. This is the single most common surprise.

Moodle also takes back everything it gave to a course in a space when

- the course is deleted,
- the rule is deleted, switched off, set to *Off*, or no longer covers the course,
- the course moves to another space or another Confluence site.

A deleted course is handled with the next cron run, a changed rule with the next sync of the course, at the latest the nightly one. If Confluence can't be reached, Moodle keeps its record and tries again every night. If a space can't be found for 30 days, Moodle takes it as deleted and stops. When several courses share a space, a permission stays until the last course that needs it gives it up.

Two things stop this. While a site is switched off, or dry run is on, nothing is taken back. And once you delete a site in Moodle, its record is gone, so Moodle asks you first and says how many permissions are still recorded.

## A course never takes over a space

With *Own space per course*, Moodle creates the space. If a space with that key already exists, the sync stops with an error and changes nothing, because teachers can change the short name and the ID number the key may be made of. Once a course has its space, it keeps it, whatever the course is called later.

To connect a space that already exists, an administrator adds a rule for the course with *Existing space* or *Page in a shared space*.

## What Moodle users can reach through Moodle

Moodle reads Confluence pages with the service account, then shows them to Moodle users. That means Moodle itself must decide who may see which page. It does so in three layers:

1. The user needs the capability `local/confluencebridge:viewpages` in the course. By default students, teachers, non-editing teachers and managers have it.
2. Only pages **linked to that course** can be shown: the course's own page and the extra pages a teacher linked. The address `page.php?id=5&pageid=9` doesn't work for a page that isn't linked to course 5.
3. A teacher can only link pages from the course's own space and from spaces listed in the rule under *Extra spaces courses may link to*. The plugin checks that the page really lives in that space, because a URL can claim anything. It checks the space again when the page is shown, so a page is no longer shown after it has moved elsewhere or after you shorten the list.

Because the service account is the one reading, a Moodle user can see a page through Moodle even if their own Confluence account couldn't. That is a deliberate trade-off, and the reason layer 3 exists. If a space holds material that only some people should see, don't list it in *Extra spaces*.

## Capabilities

| Capability | Default roles | Meaning |
|---|---|---|
| `local/confluencebridge:manage` | none (site admins) | Sites, rules, logs |
| `local/confluencebridge:viewpages` | student, teacher, editing teacher, manager | See the Confluence panel, read linked pages |
| `local/confluencebridge:linkpages` | editing teacher, manager | Link extra pages |
| `local/confluencebridge:synccourse` | editing teacher, manager | Press Sync now |
| `local/confluencebridge:connectaccount` | authenticated user | Connect one's own Atlassian account |

Override them per course or per category with Moodle's normal permission tools.

## Personal data

What goes to Confluence: course name, summary, activity names, announcement subjects, optionally the number of participants, and, in users mode, Atlassian account ids with the access level. Only activities and announcements that everybody in the course can see are listed: nothing hidden, restricted, for a group or scheduled for later. While a course is hidden, its page is not written. No grades, no names of students, no e-mail addresses are written into pages. What stays in Moodle: the mapping from user to account id, a fingerprint of the field it came from, the permissions given, and the activity log. All of it is covered by Moodle's privacy API: export, delete, and the "user was deleted" cleanup.
