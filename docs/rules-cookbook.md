# Rules cookbook

This page contains example rules. The plugin keeps space keys to 25 characters of letters and digits, and when it has to
shorten one it keeps the course id at the end so keys stay unique. If a space with the key already exists, the course is
not linked to it and the log says so. A course that has its space keeps it when it is renamed.

Placeholders for keys, names and titles: `{shortname}`, `{fullname}`, `{idnumber}`, `{id}`, `{category}`.

## One space per course, students read

| Field | Value |
|---|---|
| Applies to | Whole site |
| What to create | Own space per course |
| Space key | `C{id}` |
| Space name | `{fullname}` |
| Space permissions | Give Confluence groups access |

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-assistants
student:view:moodle-{shortname}-students
```

## A shared handbook space, one page per course

Suitable when a faculty prefers one space to a separate space per course.

| Field | Value |
|---|---|
| Applies to | Category "Engineering" |
| What to create | Page in a shared space |
| Shared space key | `ENG` |
| Parent page id | the id of "Courses" (from the page URL) |
| Page title | `{shortname}: {fullname}` |
| Space permissions | Off |

Permissions stay with the space owners, so leave this off. Moodle only creates and updates the page, and refuses to
overwrite a page it did not create.

## One Confluence site per faculty

Create one site per Confluence. Then one rule per faculty category pointing at its own site. A final whole-site rule is
optional. Without it, courses outside these categories are not linked.

## A different rule for a subcategory

Example: a category rule exists for Science, and teachers in the subcategory Mathematics need admin rights. Add a rule
for the Mathematics category with a different role map. It wins for everything under Mathematics. Science's rule still
applies everywhere else.

When two rules apply at the same level, the higher priority wins, and after that the lower id.

## Courses may link to the department wiki

| Field | Value |
|---|---|
| Extra spaces courses may link to | `DEPT, POLICY` |

Teachers can now paste pages from those two spaces, besides the course's own space. Other spaces are refused.

## Existing space, permissions only

| Field | Value |
|---|---|
| What to create | Existing space |
| Shared space key | `PROJ` |
| Publish | All options off |
| Space permissions | Users |

```
editingteacher:admin
student:comment
```

## Teachers edit, students only read, assistants comment

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-assistants
student:view:moodle-{shortname}-students
manager:admin:moodle-admins
```

The line format is `role-shortname:level[:group]`. Lines starting with `#` are ignored. In users mode leave the group
out.

## Testing a rule

Switch on *Settings, Dry run*. Moodle then reads from Confluence but writes nothing, and the log shows what would
happen.
