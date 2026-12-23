# Getting started

This guide covers the installation and the first sync of a test course. Most of the work is in the Atlassian settings.

## Before you begin

Requirements:

1. A Moodle 4.5 to 5.3 site with administrator access and cron running. Syncs run in cron only.
2. A Confluence Cloud site and an Atlassian account that Moodle can act as. Use a dedicated account, not a personal one.
   [How to set it up](connect-confluence.md).
3. A test course that may be linked to a Confluence space.

## 1. Install the plugin

Copy the folder so that this file exists: `local/confluencebridge/version.php`
(`public/local/confluencebridge/version.php` in Moodle 5.1 and later). From a zip, unpack it so the top folder is called
`confluencebridge`, not `moodle-local_confluencebridge-main`. Then open *Site administration, Notifications* and let
Moodle install it.

You should now see *Confluence Bridge* under *Site administration, Plugins, Local plugins*, with four pages: Confluence
sites, Rules, Activity log, Settings.

## 2. Add your Confluence site

*Confluence sites, Add Confluence site.*

| Field | What to enter |
|---|---|
| Name | Any name, for example "Science" |
| Site address | `https://your-site.atlassian.net`, no `/wiki` at the end |
| Sign-in method | E-mail and API token for the first test |
| Account e-mail / API token | From your service account |
| Identify people by | Keep e-mail for the first test. [More options](identity-mapping.md) |

Save, then press **Test connection** in the list. A success message means that Moodle can reach Confluence and the
credentials work. An error message states whether the token is wrong (401), a permission is missing (403) or the address
is wrong.

## 3. Switch on dry run

*Settings, Dry run.* In this mode Moodle reads from Confluence but writes nothing. Every action appears in the activity
log as "Dry run: would ...". Use it when testing new rules.

## 4. Add a rule

*Rules, Add rule.* For a first test:

| Field | Value |
|---|---|
| Rule name | Test |
| Applies to | One course, then the course id |
| What to create | Own space per course |
| Space key | `TEST{id}` |
| Publish | List the course activities |
| Space permissions | Off |

Save.

## 5. Run a sync

Open the test course. Under *More* (or in the course menu) there is a **Confluence** entry. It says the course is not
connected. Press **Sync now**, then run cron:

```
php admin/cli/cron.php
```

Open *Activity log*. You should see a line starting "Dry run: would create the space TEST42 ...". Then switch dry run
off and sync again. Now the space exists in Confluence, the course page is in it, and the Confluence entry in the course
shows the link.

## 6. Turn on permissions

Edit the rule: *Space permissions* to **Give Confluence groups access** (recommended) and fill the role map:

```
editingteacher:edit:moodle-{shortname}-teachers
student:view:moodle-{shortname}-students
```

Create those two groups in Confluence first (or have your identity provider create them). A missing group is not an
error. The log says "The Confluence group ... does not exist yet" and moves on. Details and the user-by-user
alternative: [permissions and scope](permissions-and-scope.md).

## 7. Extend the rule to more courses

Change the rule's scope from one course to a category or the whole site, and tick **Create automatically** if new
courses should get a space on their own. Hidden courses get theirs once they are visible. The nightly task and the
Moodle events keep the courses in sync.

## Removing rules and spaces

Moodle never deletes a space or a page. If you delete the rule, the courses stay linked and the content stays in
Confluence, but nothing is updated any more. The next nightly sync takes back the permissions Moodle gave. To remove a
space, delete it in Confluence.
