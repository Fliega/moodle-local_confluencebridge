# Development

## Layout

```
classes/api         HTTP client for Confluence (v2 pages and spaces, v1 permissions and groups)
classes/http        transport interface and the Moodle curl implementation
classes/local       the logic: rules, keys, planner, content, scope guard, identity, sync manager
classes/form        Moodle forms
classes/task        scheduled and ad hoc tasks
classes/event       observers
classes/privacy     privacy provider
db/                 tables, capabilities, events, tasks, caches
templates/          mustache
tests/              PHPUnit tests, tests/fixtures/fake_transport.php
tests/fixtures/     fake answers, a stand-in server for Confluence and test data
dev/                helper scripts, not part of the plugin runtime
```

## Tests

Most of the logic is plain PHP and testable without a database. A small runner executes those tests against stand-in
Moodle classes, so they run without a Moodle installation:

```
php dev/run_pure_tests.php
```

The tests that need Moodle (sync manager, page linker, observers, repository, privacy) extend `advanced_testcase`. Run
them in a Moodle checkout:

```
vendor/bin/phpunit --testsuite local_confluencebridge_testsuite
```

`tests/fixtures/fake_transport.php` plays back canned Confluence responses and records every request, so tests can
assert on what would have been sent.

`tests/fixtures/confluence_server.php` is a stand-in for Confluence Cloud that a test site can connect to. The
[test plan](TEST_PLAN.md) describes how to start it, how to create a large course, and all cases for a check by hand.

`tests/random_failures_test.php` lets people come and leave while requests fail at random, and compares the permissions in
the end with those that should exist.

## CI

`.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5 to 5.3
with PostgreSQL and MariaDB: phplint, phpcs (no warnings allowed), phpdoc, validate, savepoints, mustache, grunt and
phpunit. phpmd runs as an advisory check. The `dev` directory is excluded from the code checks.

## Unverified parts

The automated tests use a simulated Confluence. The following parts have not been verified against a live Confluence
site and should be checked first.

1. **E-mail to account lookup** relies on `/wiki/rest/api/search/user`. It searches by full name and accepts only an
   exact match with a visible e-mail address.
2. **Space permissions** use the v1 endpoint `/space/{key}/permission` with `subject` and `operation`. Whether OAuth 3LO
   tokens are allowed to call it with the scopes listed is unconfirmed.
3. **Removing a permission** assumes each permission entry has its own id.
4. **Group ids** are found through a name lookup. The permission subject needs the id.
5. **OAuth endpoint parameters** (`audience`, `prompt`, scopes) were taken from Atlassian's documentation, not tried
   with Atlassian. The personal connection was tried through Moodle's OAuth 2 service with a stand-in for the sign-in.
6. **Role assignments** are read from the course context only. Roles assigned in a category are not seen.

Reports from real installations, positive or negative, are welcome.

## Adding a feature

New logic goes in `classes/local` as a class with no database or HTTP in it, with a plain test. Wire it into
`sync_manager` last. New strings go in `dev/gen_lang.py`, which sorts and writes the language file. After adding PHP
files with the licence marker run `python3 build_headers.py`.
