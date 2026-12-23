# Rules cookbook

Examples to copy. The plugin keeps space keys to 25 characters of letters and digits, and when it has to shorten one it keeps the course id at the end so keys stay unique. If a space with the key already exists, the course is not linked to it and the log says so. A course that has its space keeps it when it is renamed.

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
teacher:comment:moodle-{shortname}-teachers
student:view:moodle-{shortname}-students
```

## A shared handbook space, one page per course

Good when the faculty wants everything in one place and not 400 spaces.

| Field | Value |
|---|---|
| Applies to | Category "Engineering" |
| What to create | Page in a shared space |
| Shared space key | `ENG` |
| Parent page id | the id of "Courses" (from the page URL) |
| Page title | `{shortname}: {fullname}` |
| Space permissions | Off |

Permissions stay with the space owners, so leave this off. Moodle only creates and updates the page, and refuses to overwrite a page it did not create.

## Different faculties, different sites

Create one site per Confluence. Then one rule per faculty category pointing at its own site. A final whole-site rule is optional. Without it, courses outside these categories are simply not linked.

## Mathematics is different

You have a category rule for Science. Mathematics sits under it and wants teachers to have admin rights. Add a rule for the Mathematics category with a different role map. It wins for everything under Mathematics. Science's rule still applies everywhere else.

When two rules apply at the same level, the higher priority wins, and after that the lower id.

## Courses may link to the department wiki

| Field | Value |
|---|---|
| Extra spaces courses may link to | `DEPT, POLICY` |

Teachers can now paste pages from those two spaces, besides the course's own space. Everything else is refused.

## Existing space, Moodle only does permissions

| Field | Value |
|---|---|
| What to create | Existing space |
| Shared space key | `PROJ` |
| Publish | everything unticked |
| Space permissions | Users |

```
editingteacher:admin
student:comment
```

## Teachers edit, students only read, assistants comment

```
editingteacher:edit:moodle-{shortname}-teachers
teacher:comment:moodle-{shortname}-teachers
student:view:moodle-{shortname}-students
manager:admin:moodle-admins
```

The line format is `role-shortname:level[:group]`. Lines starting with `#` are ignored. In users mode leave the group out.

## Try it without risk

Settings, Dry run. Everything is read, nothing is written, and the log shows what would happen.
