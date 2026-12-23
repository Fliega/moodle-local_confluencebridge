# Getting started

About half an hour for the first course, most of it in Atlassian's settings.

## Before you begin

You need three things.

1. A Moodle 4.5, 5.0 or 5.1 site where you are an administrator, with cron running. The sync work happens in cron, so no cron, no sync.
2. A Confluence Cloud site and an Atlassian account that Moodle can act as. Use a dedicated account, not a person's. [How to set it up](connect-confluence.md).
3. A test course you don't mind filling with a Confluence space.

## 1. Install the plugin

Copy the folder so that this file exists: `local/confluencebridge/version.php`. From a zip, unpack it so the top folder is called `confluencebridge`, not `moodle-local_confluencebridge-main`. Then open *Site administration, Notifications* and let Moodle install it.

You should now see *Confluence Bridge* under *Site administration, Plugins, Local plugins*, with four pages: Confluence sites, Rules, Activity log, Settings.

## 2. Add your Confluence site

*Confluence sites, Add Confluence site.*

| Field | What to enter |
|---|---|
| Name | Anything that makes sense to you, for example "Science" |
| Site address | `https://your-site.atlassian.net`, no `/wiki` at the end |
| Sign-in method | E-mail and API token to start |
| Account e-mail / API token | From your service account |
| Identify people by | Leave on e-mail for now. [More options](identity-mapping.md) |

Save, then press **Test connection** in the list. Green means Moodle can reach Confluence and the credentials work. If it's red, the message tells you whether it was a wrong token (401), a missing permission (403) or a wrong address.

## 3. Switch on dry run

*Settings, Dry run.* In this mode Moodle reads from Confluence but writes nothing. Every action turns up in the activity log as "Dry run: would ...". Do this for your first rules. It costs nothing and it saves you from a space called `M7` in the wrong place.

## 4. Add a rule

*Rules, Add rule.* For a first test:

| Field | Value |
|---|---|
| Rule name | Test |
| Applies to | One course, then the course id |
| What to create | Own space per course |
| Space key | `TEST{id}` |
| Publish | List the course activities |
| Space permissions | Off, for now |

Save.

## 5. Run a sync

Open the test course. Under *More* (or in the course menu) there is a **Confluence** entry. It says the course is not connected. Press **Sync now**, then run cron:

```
php admin/cli/cron.php
```

Open *Activity log*. You should see a line starting "Dry run: would create the space TEST42 ...". If you do, switch dry run off and sync again. Now the space exists in Confluence, the course page is in it, and the Confluence entry in the course shows the link.

## 6. Turn on permissions

Edit the rule: *Space permissions* to **Give Confluence groups access** (recommended) and fill the role map:

```
editingteacher:edit:moodle-{shortname}-teachers
student:view:moodle-{shortname}-students
```

Create those two groups in Confluence first (or have your identity provider create them). A missing group is not an error. The log says "The Confluence group ... does not exist yet" and moves on. Details and the user-by-user alternative: [permissions and scope](permissions-and-scope.md).

## 7. Go wide

Change the rule's scope from one course to a category or the whole site, and tick **Create automatically** if new courses should get a space on their own. Hidden courses get theirs once they are visible. The nightly task and the Moodle events do the rest.

## Undoing things

Moodle never deletes a space or a page. If you delete the rule, the courses stay linked and the content stays in Confluence, but nothing is updated any more. The next nightly sync takes back the permissions Moodle gave. If you want a space gone, delete it in Confluence.
