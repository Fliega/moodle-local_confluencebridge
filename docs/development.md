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
dev/                helper scripts, not part of the plugin runtime
```

## Tests

Most of the logic is plain PHP and testable without a database. A small runner executes those tests against stand-in Moodle classes, so you can try them without installing Moodle:

```
php dev/run_pure_tests.php
```

The tests that need Moodle (sync manager, page linker, observers, repository, privacy) extend `advanced_testcase`. Run them in a Moodle checkout:

```
vendor/bin/phpunit --testsuite local_confluencebridge_testsuite
```

`tests/fixtures/fake_transport.php` plays back canned Confluence responses and records every request, so tests can assert on what would have been sent.

## CI

`.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5, 5.0 and 5.1 with PostgreSQL and MariaDB: phplint, phpcs (no warnings allowed), phpdoc, validate, savepoints, mustache, grunt, phpunit. The `dev` directory is excluded from the code checks.

## Soft spots to check first against a real site

1. **E-mail to account lookup** relies on `/wiki/rest/api/search/user` and only accepts an exact visible e-mail match.
2. **Space permissions** use the v1 endpoint `/space/{key}/permission` with `subject` and `operation`. Whether OAuth 3LO tokens are allowed to call it with the scopes listed is unconfirmed.
3. **Removing a permission** assumes each permission entry has its own id.
4. **Group ids** are found through a name lookup. The permission subject needs the id.
5. **OAuth endpoint parameters** (`audience`, `prompt`, scopes) were taken from Atlassian's documentation, not tried through Moodle's OAuth 2 service.
6. **Role assignments** are read from the course context only. Roles assigned in a category aren't seen.

Reports from a real install, positive or negative, are the most useful contribution at the moment.

## Adding a feature

New logic goes in `classes/local` as a class with no database or HTTP in it, with a plain test. Wire it into `sync_manager` last. New strings go in `dev/gen_lang.py`, which sorts and writes the language file. After adding PHP files with the licence marker run `python3 build_headers.py`.
