# Changelog

## 0.2.3 (beta) - 2027-01-01

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 0.2.2 (beta) - 2027-01-01

Security:

- Moodle did not check the certificate of Confluence, so that somebody between the two servers could have read the API token. A certificate
  that the server does not trust ends the connection now. Behind a proxy that opens encrypted connections, PHP has to know the certificate of
  this proxy, see *Troubleshooting*.
- A linked page that was put in the trash in Confluence, or taken back to a draft, was still shown in Moodle.
- Learners who opened a page while Confluence could not be reached read about server names and API tokens. They get a plain sentence now;
  people who may link pages still see the reason.
- After a person's data was deleted, messages in the activity log could still name their Atlassian account.

Sync:

- When the answer to the creation of a space or a page got lost, every later sync of the course refused with "already exists".
- After a rule was changed to another space, Moodle went on updating the page in the old space and never wrote one in the new space.
- One profile field with more than 100 characters in place of the account id stopped the sync of the whole course.
- If Confluence gives fewer groups at a time than Moodle asks for, groups behind the first ones were reported as missing and lost their access.
- Names in several languages were written to Confluence with their tags, and the title of the page followed the language of the person who
  started the sync. Names such as "p<0.05" were cut in the heading.
- A backslash in a person's name made the search for the account fail.

Pages in Moodle:

- When the login ended while a site or a rule was being edited, sending the form led to the list after logging in again, or to an empty form for a
  new one. Moodle returns to the same site or rule now.
- Role maps accept roles with a hyphen in their short name.
- Names, templates and keys that are too long are refused in the form. Before, saving ended in a database error.
- When the security settings of Moodle block the address of a site, *Test connection* says so instead of "Unexpected answer (0)".
- Opening a linked page lost what Moodle remembers about the menus of a person.

## 0.2.1 (beta) - 2026-12-31

- The activity log shows the names of the courses. It showed only their numbers.

## 0.2.0 (beta) - 2026-12-27

- Teachers can take a linked page off the course again, with *Remove link* on the Confluence page of the course. The page in Confluence stays
  as it is, and the activity log says who removed the link.
- The page that Moodle writes in Confluence is in the language of the course, or else of the site, and its dates follow the time zone of the
  site. Before, it took the language of whoever started the sync, so that the nightly sync wrote the page again in another language.
- The headings of this page, the last status in the course and the words in the activity log come from the language file and can be translated.
- First browser tests, in Chrome and Firefox.

## 0.1.5 (alpha) - 2026-12-27

Permissions and sync:

- An answer that is not from Confluence, such as the maintenance page of a proxy, counted as "nothing found". *Test connection* said that
  everything works, and when somebody left a course at that moment, their access stayed in Confluence for good, because Moodle forgot that it
  had given it. Such an answer is an error now, the permissions stay on the list and are taken back by the next run. The same applies when
  Confluence does not show the permissions of a space to the account.
- When such a page, a "not found" or an outage answered the request to take back a permission or to give one, Moodle lost track of the
  permission, and the person kept access for good. Moodle records a permission before it asks for it now, and forgets it only when Confluence
  no longer lists it.
- One lasting problem, for example with the search for a single account or with one new person, kept everybody in the space who had left,
  every night again. Access is taken back first now. Only wrong credentials, a request limit or three failures in a row stop the work.
- People whose account has to be looked up again, for example after a new e-mail address, lost their access until they were found. They keep
  what belongs to their role until there is an answer. The same applies to groups while the groups cannot be read.
- When a course was deleted while its sync was running, the permissions given after that moment stayed in Confluence. The nightly task takes
  them back now.
- A task that failed for good no longer keeps later syncs of the same course from running for weeks, or, on Moodle 4.5, permissions from
  being taken back.
- On Moodle 4.5, Confluence received only the first value of requests with several, such as the search for a space or the number of entries per
  page. The others were joined with `&amp;` and were not recognised.
- Two syncs of the same course no longer run at the same time, and a change during a running sync is no longer left to the nightly task.
- A group behind the first 4,000 groups was reported as missing, and its access was removed. Groups are read up to the one that is needed now, and
  not again for every course.
- When Confluence limits the number of requests or does not answer repeatedly, the sync stops instead of sending all other requests as well. It goes on by
  itself after the time Confluence asks for.
- In courses with more than 200 people without a known account, the later ones were reported as unmatched and never looked up. The next run,
  a minute later, goes on with them, also when the course page fails.
- Courses with very long names can be connected. Their sync always ended with an error.
- A course page that somebody deleted in Confluence is written again. Before, every later sync of the course failed.
- Control characters in a course description no longer make Confluence refuse the page.
- An error message with letters such as umlauts could stop the sync before the error was written to the log.

Pages in Moodle:

- *Connect my Atlassian account* sent people to a page that asked them to log out, and connected nothing. It works now.
- *Disconnect* only removed the entry and would have connected the same account again at once. An account is only connected after pressing the
  button now, the sign-in at Atlassian is not kept, and the courses of the person are synchronised soon, which takes the access back. The page
  says whether Moodle can still find an account by a profile field.
- The Confluence panel of a course no longer fails after its Confluence site was deleted, or after the course moved to another site. The
  upgrade removes connections that belong to deleted sites.
- Links between Confluence pages lead to Confluence, also in pages that are shown in Moodle.
- Addresses such as `/wiki/pages/viewpage.action?pageId=123` can be linked.
- While Confluence is slow, other Moodle pages of the same person no longer wait for it.
- Names of sites and rules such as "p<0.05" are kept.

## 0.1.4 (alpha)

- The cache of page contents has a name on the cache administration page of Moodle.
- Messages of the sync, of Confluence and about the role map come from the language file and can be translated.

## 0.1.3 (alpha)

- Rules can be saved again when fields are hidden for the chosen settings. The page ended with an error before.
- A sync without changes needs far fewer database queries in courses with many people.
- Names with characters such as `&` are written correctly to Confluence.
- Layout: wide tables of a Confluence page scroll inside the page, buttons keep a distance, and the status is easier to read.

## 0.1.2 (alpha)
Privacy and security release.

- Privacy: the full name, which the lookup of accounts by e-mail sends to Confluence as a search term, is declared in the privacy registry. The
  e-mail address is no longer listed there, because it is only compared in Moodle.
- Security: a sync of a hidden course gives new permissions only to people who can open hidden courses. Everybody else, and Confluence groups,
  get access once the course is visible. Permissions given while the course was visible stay.

Note on the upgrade: permissions that 0.1.1 gave for a hidden course are not taken back. Check hidden courses that were synchronised by hand.

## 0.1.1 (alpha)
Security release. Please update, and read the notes on the upgrade below.

- Security: a course no longer takes over a Confluence space that already exists when its key matches the space key template. The sync stops
  with an error instead. A linked course keeps its space when its name or ID number changes. To connect an existing space on purpose, add a
  rule that links to it.
- Security: Moodle takes back the space permissions it gave when a course is deleted, when a rule is deleted, switched off or no longer
  gives permissions, and when a course moves to another space. What fails is tried again every night.
- Security: people also lose access in hidden courses, and when the course page cannot be written.
- Security: nobody gets access before their enrolment starts.
- Security: announcements for a group, for later, that have ended or in a hidden or restricted forum are no longer published. The same goes
  for activities that are restricted or not shown on the course page.
- Security: no page is written while a course is hidden, and "Create automatically" waits until it is visible.
- Security: a linked page is shown only while its space is one the course may use.
- Security: a stored API token is used only for the address it was entered for. A new site address needs the token again.
- Privacy: the export contains all rows of the activity log and all linked pages. Permissions given to a person are declared, exported and
  taken back when the data is erased.
- The capabilities have names on the permission pages.
- The course panel escapes all text and addresses in the template, and the test runner in `dev` runs only on the command line.

Notes on the upgrade:

- Permissions recorded by 0.1.0 are completed with their course, site and space, so they can be taken back too.
- 0.1.0 did not record which spaces it created. Check once on the *Confluence* page of your courses that each one is linked to the right
  space, if your space key template uses `{shortname}` or `{idnumber}`.
- 0.1.0 forgot the permissions of deleted courses, and of spaces a course had moved away from. Check those spaces in Confluence by hand.

## 0.1.0 (alpha)
First public version.

- Several Confluence Cloud sites, API token or OAuth 2.0 (3LO)
- Rules by site, category or course, most specific wins
- Own space per course, page in a shared space, or link to an existing space
- Course page written by Moodle (activities, announcements, participant count)
- Space permissions by Confluence group or by individual user, Moodle only removes what it granted
- Identify people by e-mail, username, ID number or any custom profile field
- Teachers can link extra pages inside the scope the rule allows
- Dry run mode, activity log, privacy provider
