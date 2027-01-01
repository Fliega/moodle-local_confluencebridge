# Test plan

Tester: ______  Date: ______  Version: ______  Browser: ______  Site: ______

Tick the boxes in your own copy. "Auto" names the automatic test that covers the case as well.

## Setup

- Moodle 4.5 to 5.3 with PostgreSQL or MariaDB. Debugging level DEVELOPER, as the scripts below need it.
- **Never on a production system.** The cases delete courses and people.
- Confluence: either a separate Confluence Cloud site that holds nothing else, or the stand-in below. The stand-in answers like the
  documented interface. It cannot show whether Atlassian changed something, so repeat the cases marked "real site" there.
- People: a site administrator, a teacher and students. The script creates the last two.

The stand-in needs `https`, a certificate that PHP trusts, and an address that Moodle may call:

```bash
openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj /CN=confluence.test \
    -addext subjectAltName=DNS:confluence.test -keyout key.pem -out cert.pem
cat cert.pem key.pem > both.pem
```

1. Let `confluence.test` point to the machine of the stand-in (`/etc/hosts`), as seen from the Moodle server.
2. Set `curl.cainfo` to the path of `cert.pem` in the `php.ini` of the web server and of the command line.
3. *Site administration > General > Security > HTTP security*: add port 8444 to the allowed ports and take the network of the stand-in off the
   blocked hosts. Put both back after the test.
4. Create the data and start the stand-in from the Moodle root (from Moodle 5.1 on, the path starts with `public/local`):

```bash
php local/confluencebridge/tests/fixtures/real_site.php --learners=300 --groups=5000 --password=...
php local/confluencebridge/tests/fixtures/confluence_server.php --port=8444 --cert=/path/to/both.pem
```

The stand-in accepts everybody who sends any token, so it listens on 127.0.0.1 only. If it runs on another machine or in another container than
Moodle, add `--host=` with an address of a closed test network.

`real_site.php --remove` takes everything away again. Both use the folder `confluence` in the temporary folder of Moodle: `data.json` is what
is in Confluence, `requests.log` lists what Moodle asked for, and `fail.json` makes requests go wrong, see "Failures".

After every *Sync now*, run cron or `php admin/cli/adhoc_task.php --execute`.

## Test data

| What | Name | For |
|---|---|---|
| Course with 300 learners | "Cells & Tissue: p<0.05" (`cbreal`) | page, access |
| People | `cbrealteacher`, `cbreal1` to `cbreal300`; every fourth is called Zoë "4" Müller & Søn | names in the search |
| Learners without an account | `cbreal296` to `cbreal300` | "could not be matched" |
| Activities | "Reading: membranes & walls", "Laboratory report"; "HIDDEN solutions"; "GROUP notes" only for a group | what is published |
| Announcements | "Room changed"; "LATER exam date" appears in a week | what is published |
| Course with a name of 215 characters | `cbreallong` | limits of Confluence |
| Space HANDBOOK in Confluence | page 501 "Safety <b>rules</b> & p<0.05" with a script, a frame and event handlers; page 502 with 2.7 MB | linked pages |
| Space STAFF in Confluence | page 503 "Salaries" | what must not be linked |
| 5,000 groups in Confluence | `moodle-group-1` to `moodle-group-5000` | search for a group |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_confluencebridge_testsuite` | no failures |
| Browser tests | `vendor/bin/behat --config <behat.yml> --tags=@local_confluencebridge` | "13 scenarios (13 passed)" |
| One test | `vendor/bin/phpunit --filter test_rate_limit` | OK |
| Tests without Moodle | `php dev/run_pure_tests.php` in the repository | "0 failed" |
| Code | `moodle-plugin-ci phpcs --max-warnings 0`, also `phplint`, `phpmd`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt` | no error, no warning |

## Short round

- [ ] TP-01 *Site administration > Plugins > Local plugins > Confluence Bridge > Confluence sites*: add "Test & wiki p<0.05" with the address of the
  stand-in, any e-mail address and any token. The name is kept in full.
- [ ] TP-02 *Test connection*: "Connection works."
- [ ] TP-03 Edit the site. The token field is empty; the page source does not contain it.
- [ ] TP-04 *Settings*: switch on *Dry run*. Add a rule for the course `cbreal`: own space, activities, announcements, access for individual people,
  role map `editingteacher:edit` and `student:view`, extra space `HANDBOOK`.
- [ ] TP-05 As `cbrealteacher`, open *Confluence* in the menu of the course and press *Sync now*. The log says what would be done, and `requests.log`
  has only GET requests.
- [ ] TP-06 Dry run off, *Sync now*. The panel shows the space, and the log tells of a new space, a page and permissions.
- [ ] TP-07 The page in Confluence lists "Reading: membranes & walls" and "Room changed". It does not contain HIDDEN, GROUP or LATER.
- [ ] TP-08 Link page 501. As `cbreal4`, open it: "Safety <b>rules</b> & p<0.05" as text, no message window, and *Next page* leads to Confluence.
- [ ] TP-09 As the teacher, try to link page 503. It is refused.
- [ ] TP-10 As the student, the panel has no button to sync and no field to link a page.
- [ ] TP-11 As the teacher and the student, open `sites.php`, `rules.php` and `logs.php` of the plugin directly. All are refused.
- [ ] TP-12 Unenrol `cbreal4` and run cron. The permission is gone in Confluence.

## Sites and rules (administrator)

- [ ] TP-20 A site address with `http://`, without a server name, or with a user name in it is refused.
- [ ] TP-21 Change the address of a site without typing the token again. The form asks for it. Auto: `test_token_stays_with_its_address`
- [ ] TP-22 Wrong token (`fail.json` with 401): *Test connection* reports it with the answer of Confluence. HTML in that answer is shown as text.
- [ ] TP-23 A rule for the whole site, one for a category and one for a course: the course uses its own. Delete it, and it uses the one of the
  category. Auto: `rule_matcher_test`
- [ ] TP-24 A role map with an unknown role, an unknown level or a missing group in groups mode is refused with the number of the line.
  Auto: `rolemap_parser_test`
- [ ] TP-25 Open a rule and save it unchanged. All values stay, also those of hidden fields.
- [ ] TP-26 Delete the site. The panel of the course says that it is not connected, for teachers and students. Auto: `test_delete`
- [ ] TP-27 A second site, and the rule changed to it. After a sync, the panel shows the new site. Auto: `test_current_link`
- [ ] TP-28 Activity log: filter by status. The page shows the newest 200 entries. Entries older than the setting go with the task
  *clean_log*.
- [ ] TP-29 The short round on Moodle 4.5, which sets `arg_separator.output` of PHP to `&amp;`. In `requests.log`, the addresses with several values have
  a plain `&` between them, and long lists are read to the end. Auto: `test_query_separator`
- [ ] TP-81 As the administrator, open the site and then the rule for editing. End the session each time (log out in a second tab), press *Save changes*
  and log in again. The form shows the same site or rule, not an empty one. Auto: `confluence.feature`
- [ ] TP-82 Role map `teaching-assistant:comment` for a role with this short name: it is saved. Auto: `test_role_with_a_hyphen`
- [ ] TP-83 A rule name of 256 characters and a space key of 101 are refused beside the field. Auto: `test_long_values`
- [ ] TP-84 Take the certificate of the stand-in out of `curl.cainfo`. *Test connection* names the certificate, and `requests.log` has no new line.
  Auto: `test_unknown_certificate`
- [ ] TP-80 Activity log with a course named "A & B" and a deleted course: the first shows its name with a link, the second its number.

## The course page

- [ ] TP-30 Sync twice without a change. The second time nothing is written: "Page is up to date."
- [ ] TP-31 Rename the course and an activity, then sync. The page has a new version with the new names.
- [ ] TP-32 Hide the course and sync. The page is not written, and only people who can open hidden courses get access.
- [ ] TP-33 A description with a vertical tab (character 11, common after copying from a word processor). The page is written.
  Auto: `test_control_characters`
- [ ] TP-34 The course `cbreallong` gets a space with a shortened name, and its short name is still in the title of the page. Auto: `test_long_names`
- [ ] TP-35 Delete the course page in Confluence, or set its status to `trashed` in `data.json`. The next sync writes it again and says so.
  Auto: `test_deleted_page_is_written_again`
- [ ] TP-36 A space with the key of the rule exists already. Moodle does not touch it and reports an error.
- [ ] TP-38 Change the rule to a page in the shared space HANDBOOK and sync. The log names the space with the old page, a new page is in
  HANDBOOK, and the old one gets no new version when the course is renamed. Auto: `test_page_in_another_space`
- [ ] TP-39 Switch on the filter *Multi-language content* for headings. Give the course, an activity and an announcement a name in two languages, and sync as a
  person with the second one. The page has the first language and no tags. Auto: `test_names`, `test_title_in_several_languages`
- [ ] TP-37 The page in Confluence was edited by hand at the moment of the sync (409). The log has the error, and the next sync writes the page.

## Access

- [ ] TP-40 Give a permission by hand in Confluence, then sync, unenrol people and delete the rule. It stays. Auto: `permission_planner_test`
- [ ] TP-41 A person with two roles gets the higher level. Remove one role: the level goes down.
- [ ] TP-42 Suspend an enrolment, let one end, delete a person, delete the course. The access is gone after the next cron run each time.
- [ ] TP-43 First sync of the course with 300 learners: the log names the number of people for the next run, and this run follows within minutes.
  Afterwards only `cbreal296` to `cbreal300` are unmatched. Auto: `test_lookups_go_on`
- [ ] TP-48 Two courses in groups mode with the same group. Create two new groups in Confluence, enter them in the rule of the second course besides
  the old one, and let both courses synchronise in one cron run. All three groups have access to the second space.
  Auto: `test_new_groups_after_a_shared_list`
- [ ] TP-44 Groups mode with `student:view:moodle-group-4990`: the group is found. With a group that does not exist, the log names it.
  Auto: `test_many_groups`
- [ ] TP-45 Delete the data of a person with *Data requests*. The account is gone, the permission in Confluence is taken back, and the activity log
  no longer contains the account id. Auto: `test_delete_cleans_messages`
- [ ] TP-78 A learner of a course in a rule connects their own account under *Preferences > Connect my Atlassian account*, opens the page again,
  disconnects, opens it twice more and connects another account. Opening the page changes nothing. After *Disconnect* no account is stored, a sync
  of the course is waiting, and the page offers *Connect with Atlassian*. With *Identify people by* e-mail, the page says before and after that
  Moodle looks for the account by this field; with *Look up accounts by e-mail* off it does not say so. Auto: `account_connector_test`
- [ ] TP-79 Refuse the consent at Atlassian, let the token endpoint answer 500, and let `/me` answer without an account id. Each time a message
  says that nothing was connected, and the account from before stays. Auto: `test_unusable_answer`
- [ ] TP-49 *Identify people by* the ID number, which holds the account id; one learner has 120 letters there. The others get access, and this one is
  counted as unmatched. Auto: `test_too_long_account_id`
- [ ] TP-46 (real site) Three people with a visible e-mail address, a hidden one, and a field with the account id. The log is right about each.
- [ ] TP-47 (real site) Open the space as a person of each level: view, comment, edit, admin.

## Pages in Moodle

- [ ] TP-50 Link addresses of the kinds `/wiki/spaces/KEY/pages/1/Title`, `/wiki/pages/viewpage.action?pageId=1` and one of another server. The last is
  refused. Auto: `page_linker_test`
- [ ] TP-51 Page 502 (2.7 MB) opens within 3 seconds.
- [ ] TP-52 Move a linked page to another space. It is no longer shown.
- [ ] TP-53 Take HANDBOOK off the rule. Page 501 is no longer shown, although it is still linked.
- [ ] TP-54 `page.php?id=<course>&pageid=503` as a student is refused, also with the id of another course.
- [ ] TP-55 A person who is not enrolled is led to the enrolment page.
- [ ] TP-59 Set the status of page 501 to `trashed` in `data.json` and wait five minutes, or purge the caches. `cbreal4` reads that the page cannot
  be shown, the teacher that it is in the trash. With `archived` both can read it. Auto: `test_unpublished_pages`
- [ ] TP-85 As the teacher, type an address into *Link another Confluence page*, end the session in a second tab, press *Link page* and log in. The
  Confluence page of the course opens. Auto: `confluence.feature`
- [ ] TP-86 Stop the stand-in. `cbreal4` opens page 501 and reads one plain sentence without a server name; the teacher sees the reason.
  Auto: `confluence.feature`
- [ ] TP-56 Panel and page 501 at a width of 390 and 1366 pixels, light and dark. Wide tables scroll inside the page.

- [ ] TP-57 As the teacher, press *Remove link* beside page 501. It is gone from the list, `cbreal4` cannot open it any more by its address, the
  log names the teacher, and `requests.log` has no new line. The page can be linked again. Auto: `test_unlink`, `confluence.feature`
- [ ] TP-58 Install a second language and choose it as the teacher. *Sync now*, then let the nightly task run. The page in Confluence has one
  language, that of the site, and no new version. Force the other language in the course settings and sync: now the page is in this language.
  Auto: `test_page_does_not_depend_on_the_person`

## Failures

`fail.json` holds a list of rules, for example:

```json
[{"method": "POST", "path": "/permission", "do": 429, "retry": 120, "after": 10}]
```

`do` is a status, `hang`, `html`, `broken`, `cut` or `lost` (the request is carried out, but the answer is 504). `after` lets that many requests pass first, and with `"chance": 20` only 20 of 100
matching requests go wrong.

- [ ] TP-60 429 after ten permissions: the sync stops at once and is queued again for the time asked for (at least a minute, at most an hour).
  Without the rule it finishes. Auto: `test_rate_limit`
- [ ] TP-61 500 for every request: at most five requests, an error in the log and in the panel of the teacher, nothing for students.
- [ ] TP-62 `hang`: the task ends after 20 seconds. Meanwhile, `cbreal4` opens page 501 and in a second tab the course. The course opens at once.
- [ ] TP-63 `html` for `GET /wiki/rest/api/space/` while people are unenrolled: the permissions stay in the table and are removed by the next run
  that works. Auto: `test_unreadable_answers`
- [ ] TP-68 `html`, 404 or 503 for `DELETE` while a person leaves: the log has a warning, and the permission stays in the table `_grant` and is
  removed by the next run without the rule. Auto: `test_removal_that_did_not_happen`
- [ ] TP-69 500 for `POST` on `/permission`, or for `GET` on `search/user`, while one person leaves and another comes: the one who left loses access
  in the same run. Auto: `test_access_ends_whatever_fails`
- [ ] TP-72 Change the e-mail address of three learners with access and let `search/user` fail with 500. They keep access. Without the rule, those
  whose new address belongs to nobody in Confluence lose it. Auto: `test_waiting_people_keep_access`
- [ ] TP-73 Start two cron processes while a course with 300 learners is synchronised for the first time, and enrol somebody meanwhile. One sync
  runs at a time, and the new person has access after the next cron run. Auto: `test_one_sync_per_course`
- [ ] TP-75 Delete a course while its first sync gives access to 100 learners. After the nightly task and cron, its space in `data.json` has no
  permission of these learners. A request whose answer got lost is looked at again for an hour, so repeat this after an hour if one is
  left. Auto: `test_course_deleted_during_its_sync`, `test_late_permission_of_a_deleted_course`
- [ ] TP-76 Set `attemptsavailable` of a waiting `sync_course` task to 0 in the table `task_adhoc` and press *Sync now*. The sync runs. The
  same with `revoke_access` before a course is deleted: the access is taken back with the next cron run. Auto:
  `test_failed_task_does_not_block`, `test_failed_task_does_not_keep_access`
- [ ] TP-77 403 for every request to `search/user` in a course with 300 new learners: each is asked for once, in two runs. Auto:
  `test_refused_searches_are_not_repeated`
- [ ] TP-74 Every second to fifth request fails at random, over many runs in which people come and leave: nobody who belongs to the course loses
  access, and afterwards, without failures, the permissions are exactly right. Auto: `random_failures_test`; for a long trial, set the variable
  `CONFLUENCEBRIDGE_ROUNDS` to 1000 or more.
- [ ] TP-87 `{"method": "POST", "path": "/rest/api/space", "do": "lost"}` in `fail.json` while a new course is synchronised, then the same with
  `/api/v2/pages` and another course: the course uses what was created, and the next sync reports no error. Auto: `test_lost_answer_when_the_space_is_created`,
  `test_lost_answer_when_the_page_is_created`
- [ ] TP-64 `cut` and `broken`: an error that says the address does not answer like Confluence, and no request that writes.
- [ ] TP-65 A redirect to another server: the token is not sent there. Auto: `test_redirect_to_another_server`
- [ ] TP-66 A site address that points to the own network (127.0.0.1, 10.0.0.0/8), with the blocked hosts of Moodle unchanged: refused, and no request
  arrives. *Test connection* says that the address is blocked. Auto: `test_blocked_address`
- [ ] TP-67 After all this, search for the token in a dump of the database, in the error log of PHP and in the output of cron. It is nowhere.

## Update and removal

- [ ] TP-70 Install the version before, connect the course, update. Sites, rules, connections, accounts and permissions are the same; the first
  sync afterwards sends nothing new. Auto: `upgrade_test`
- [ ] TP-71 Uninstall the plugin. No tables, tasks, settings or capabilities are left. Spaces and permissions in Confluence stay.

## Real test

Course with 300 learners, 5,000 groups in Confluence, stand-in on the same machine. Then a rule for the whole site with 128 courses.

1. Administrator: site, rule, dry run, first sync (TP-01 to TP-06).
2. Teacher: links page 501 and 502. Student: opens both.
3. A tenth of the learners leaves, ten new ones come. Cron runs.
4. During a sync: 429 after 60 requests, then no answer, then normal again. In the end, everybody has the right access.
5. Random failures over many runs (TP-74), then one run without: the list of permissions is compared with the list of people.

| What is measured | Version 0.1.5, 26 and 27 December 2026 | Pass |
|---|---|---|
| First sync, 300 learners, all accounts known to be found | 404 requests, 3.0 s in two runs | below 60 s |
| Sync without a change | 4 requests, 0.1 s | below 10 requests |
| 306 permissions with a limit of 150 requests each run | complete after 5 runs without help | complete |
| 111 learners leave | 111 permissions removed, no other | exact |
| 128 courses in one cron run | 22.5 s, 2,442 permissions, 52 MB | below 5 min, 128 MB |
| Random failures (TP-74, TP-75): 72 runs with 120 learners, 505 joined, 520 left, 12 courses deleted during their sync | nobody who stayed lost access; after one run without failures no permission missing, none too many, none left of the deleted courses | exact |
| Page of 2.8 MB | 0.6 s | below 3 s |
| Second tab while Confluence hangs for 20 s | 0.2 s | below 1 s |
| Update with 100,000 connections | 0.4 s | below 1 min |

Measured on a laptop with PHP 8.3 and PostgreSQL. A real Confluence is slower: count on about 0.2 seconds for each request.

## Tracing a bug

- *Activity log* of the plugin: what was tried, and the request that failed. The panel of the course shows the last error to teachers.
- Output of `php admin/cli/adhoc_task.php --execute`, and *Server > Tasks > Task logs*.
- Tables: `local_confluencebridge_link` (space, page and last status of a course), `_grant` (permissions Moodle gave; `timereleased` is set when they
  wait for removal), `_account` (who is who in Confluence).
- Common causes: cron does not run, *Dry run* is on, the course is hidden, a proxy answers instead of Confluence, the account of Moodle is not
  administrator of the space.
- A report needs the versions of plugin and Moodle, the settings of the rule and the line of the log. Leave out tokens and account ids.
