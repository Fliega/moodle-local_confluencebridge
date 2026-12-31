# Permissions and scope

This page describes two separate things: who receives access in Confluence, and which Confluence content Moodle users
can reach through Moodle.

![Rule scope and levels](images/scope.svg)

## Access in Confluence

The mode is chosen per rule.

**Off.** Moodle gives no permissions. They are managed in Confluence. This suits rules that only publish pages. If the
rule gave permissions before, Moodle takes those back.

**Groups.** Each line of the role map names a Confluence group. Moodle grants that group the line's level on the space.
Moodle does not manage group membership. This mode is recommended with SSO provisioning, because no matching of people
is needed.

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-assistants
student:view:moodle-{shortname}-students
```

Use a separate group for each level. Everybody in a group gets the strongest level that any line gives it, so assistants in
the teachers' group could edit as well.

**Users.** Moodle looks at who is enrolled with which role, finds each person's Atlassian account
([how](identity-mapping.md)) and grants the level directly. People without a matched account get no access, and the log
shows how many there are.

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

If a person holds two roles, the stronger level applies. A student who is also a teaching assistant on the same course
gets the assistant's level.

### What Moodle does not change

Moodle records every permission it grants. On each sync it compares three things: what the roles say should exist, what
exists in Confluence, and what Moodle granted earlier. It adds what is missing and removes only what it granted before
and no longer wants. Groups added by hand, space administrators appointed in Confluence and settings for anonymous
access are not in this record, so they are not changed.

If someone granted the same permission by hand before Moodle did, Moodle treats it as already there and will not remove
it later.

### When access ends

When a person is unenrolled, the account is suspended or the enrolment ends, the next sync (triggered by an event, or at
the latest the nightly one) removes the permissions Moodle granted. This includes hidden courses. Access also starts
with the enrolment, not before.

While a course is hidden, new permissions go only to people who can open hidden courses, usually the teachers. Everybody
else, and Confluence groups, get access when the course becomes visible. Permissions given earlier stay when a course is
hidden for a while.

**In groups mode nothing changes in the space**, because group membership is managed
outside Moodle. Make sure that the provisioning removes people from the group as well.

Moodle also takes back everything it gave to a course in a space when

- the course is deleted,
- the rule is deleted, switched off, set to *Off*, or no longer covers the course,
- the course moves to another space or another Confluence site.

A deleted course is handled with the next cron run, a changed rule with the next sync of the course, at the latest the
nightly one. If Confluence cannot be reached, Moodle keeps its record and tries again every night. If a space cannot be
found for 30 days, Moodle takes it as deleted and stops. When several courses share a space, a permission stays until
the last course that needs it gives it up.

Two things stop this. While a site is switched off, or dry run is on, nothing is taken back. When a site is deleted in
Moodle, its record is lost as well. Moodle therefore asks for confirmation and shows how many permissions are still
recorded.

Uninstalling the plugin leaves all permissions in Confluence and deletes the record of them. To take them back first, set
*Space permissions* of every rule to *Off*, and let the nightly sync and cron run until the activity log shows no more
removals.

## A course never takes over a space

With *Own space per course*, Moodle creates the space. If a space with that key already exists, the sync stops with an
error and changes nothing, because teachers can change the short name and the ID number the key may be made of. Once a
course has its space, it keeps it, whatever the course is called later.

To connect a space that already exists, an administrator adds a rule for the course with *Existing space* or *Page in a
shared space*.

## What Moodle users can reach through Moodle

Moodle reads Confluence pages with the service account, then shows them to Moodle users. That means Moodle itself must
decide who may see which page. It does so in three layers:

1. The user needs the capability `local/confluencebridge:viewpages` in the course. By default students, teachers,
   non-editing teachers and managers have it.
2. Only pages **linked to that course** can be shown: the course's own page and the extra pages a teacher linked. The
   address `page.php?id=5&pageid=9` does not work for a page that is not linked to course 5.
3. A teacher can only link pages from the course's own space and from spaces listed in the rule under *Extra spaces
   courses may link to*. The plugin checks that the page really lives in that space, because the address alone does not
   prove it. It checks the space again when the page is shown, so a page is no longer shown after it has moved elsewhere
   or after you shorten the list.

Because the service account is the one reading, a Moodle user can see a page through Moodle even if their own Confluence
account could not. This is a deliberate design decision, and the third layer limits its effect. If a space holds
material that only some people should see, do not list it in *Extra spaces*.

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

What goes to Confluence: course name, summary, activity names, announcement subjects, optionally the number of
participants, and, in users mode, Atlassian account ids with the access level. The lookup by e-mail sends the full name
of the person as a search term. Only activities and announcements that everybody in the course can see are listed:
nothing hidden, restricted, for a group or scheduled for later. While a course is hidden, its page is not written.
Moodle adds no grades, names of students or e-mail addresses to pages. What stays in Moodle: the mapping from user to
account id, a fingerprint of the field it came from, the permissions given, and the activity log. All of it is covered
by Moodle's privacy API: export and deletion.
