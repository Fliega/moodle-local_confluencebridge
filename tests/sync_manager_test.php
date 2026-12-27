<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_confluencebridge;

use local_confluencebridge\http\response;
use local_confluencebridge\local\site_repository;
use local_confluencebridge\local\sync_manager;
use local_confluencebridge\task\revoke_access;
use local_confluencebridge\task\sync_all;
use local_confluencebridge\task\sync_course;

/**
 * Tests for the sync manager. A fake Confluence plays the other side.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\sync_manager
 * @covers     \local_confluencebridge\local\grant_store
 * @covers     \local_confluencebridge\task\revoke_access
 * @covers     \local_confluencebridge\task\sync_all
 */
final class sync_manager_test extends \advanced_testcase {
    /** @var fake_transport The fake Confluence. */
    private fake_transport $fake;
    /** @var \stdClass The site row. */
    private \stdClass $site;
    /** @var array Space permissions the fake Confluence currently holds. */
    private array $permissions = [];
    /** @var bool Whether the space exists in the fake Confluence. */
    private bool $spaceexists = false;
    /** @var array Spaces that are not Moodle's in the fake Confluence, key => id. */
    private array $otherspaces = [];
    /** @var int Status the fake Confluence answers with when a permission is removed. */
    private int $removestatus = 204;
    /** @var response|null What the fake Confluence answers instead of the permissions of a space. */
    private ?response $listanswer = null;
    /** @var int|null After so many requests to add a permission, Confluence limits them. */
    private ?int $limit = null;
    /** @var string Status of the course page in the fake Confluence. */
    private string $pagestatus = 'current';
    /** @var int Status the fake Confluence answers with when a page is updated. */
    private int $updatestatus = 200;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        require_once(__DIR__ . '/fixtures/fake_transport.php');
        $this->resetAfterTest();
        $this->fake = new fake_transport();
        site_repository::set_transport($this->fake);
        $this->site = $this->make_site();
        $this->script_confluence();
    }

    #[\Override]
    protected function tearDown(): void {
        site_repository::set_transport(null);
        parent::tearDown();
    }

    /**
     * Insert a site (no secret, so no encryption key is needed).
     *
     * @return \stdClass
     */
    private function make_site(): \stdClass {
        global $DB;
        $id = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'Acme', 'siteurl' => 'https://acme.atlassian.net', 'authtype' => 'apitoken', 'email' => 'bot@acme.test',
            'secret' => '', 'cloudid' => '', 'issuerid' => null, 'enabled' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        return $DB->get_record('local_confluencebridge_site', ['id' => $id]);
    }

    /**
     * Insert a system-wide rule with the given overrides.
     *
     * @param array $overrides Column overrides.
     * @return int Rule id.
     */
    private function make_rule(array $overrides = []): int {
        global $DB;
        return $DB->insert_record('local_confluencebridge_rule', (object) ($overrides + [
            'siteid' => $this->site->id, 'name' => 'Test rule', 'scopetype' => 0, 'scopeid' => 0, 'enabled' => 1,
            'priority' => 0, 'linkmode' => 'ownspace', 'spacekeytemplate' => 'M{id}', 'spacenametemplate' => '{fullname}',
            'sharedspacekey' => '', 'parentpageid' => '', 'pagetitletemplate' => '{fullname} ({shortname})', 'autocreate' => 0,
            'publishoptions' => json_encode(['activities' => true]), 'permmode' => 'none', 'rolemap' => '[]',
            'allowedspaces' => '', 'timecreated' => time(), 'timemodified' => time(),
        ]));
    }

    /**
     * Teach the fake Confluence the calls the sync uses.
     */
    private function script_confluence(): void {
        $this->fake
            ->on('GET /wiki/api/v2/spaces?keys=', function (array $r) {
                parse_str(parse_url($r['url'], PHP_URL_QUERY), $q);
                $id = $this->otherspaces[$q['keys']] ?? ($this->spaceexists ? '900' : null);
                $found = $id ? [['id' => $id, 'key' => $q['keys']]] : [];
                return new response(200, json_encode(['results' => $found]));
            })
            ->on('POST /wiki/rest/api/space/', function (array $r) {
                if ($this->limit !== null && $this->limit-- <= 0) {
                    return new response(429, '{}', ['Retry-After' => '120']);
                }
                $body = json_decode($r['body'], true);
                $this->permissions[] = ['id' => (string) (count($this->fake->requests) + 100), 'subject' => $body['subject'],
                    'operation' => $body['operation'], 'space' => $this->space_in($r['url'])];
                return new response(200, '{}');
            })
            ->on('POST /wiki/rest/api/space', function (array $r) {
                $this->spaceexists = true;
                $key = json_decode($r['body'], true)['key'];
                return new response(200, json_encode(['id' => 900, 'key' => $key]));
            })
            ->json('GET /wiki/api/v2/spaces/900/pages', ['results' => []])
            ->json('POST /wiki/api/v2/pages', ['id' => '1234'])
            ->on('PUT /wiki/api/v2/pages/1234', fn() => new response($this->updatestatus, '{"id": "1234"}'))
            ->on('GET /wiki/api/v2/pages/1234', fn() => new response(200, json_encode(['id' => '1234',
                'status' => $this->pagestatus, 'version' => ['number' => 1]])))
            ->json('GET /wiki/rest/api/group', ['results' => [['id' => 'g-students', 'name' => 'moodle-C1-students']]])
            ->on('GET /wiki/rest/api/space/', function (array $r) {
                if ($this->listanswer) {
                    return $this->listanswer;
                }
                $out = [];
                foreach ($this->permissions as $p) {
                    if (isset($p['space']) && $p['space'] !== $this->space_in($r['url'])) {
                        continue;
                    }
                    $out[] = ['id' => $p['id'], 'operation' => ['operation' => $p['operation']['key'],
                        'targetType' => $p['operation']['target']],
                        'subjects' => [$p['subject']['type'] => ['results' => [$p['subject']['type'] === 'user' ?
                            ['accountId' => $p['subject']['identifier']] : ['id' => $p['subject']['identifier']]]]]];
                }
                return new response(200, json_encode(['permissions' => $out]));
            })
            ->on('DELETE /wiki/rest/api/space/', function (array $r) {
                if ($this->removestatus >= 400) {
                    return new response($this->removestatus, '{}');
                }
                $id = basename(parse_url($r['url'], PHP_URL_PATH));
                $this->permissions = array_values(array_filter($this->permissions, fn($p) => $p['id'] !== $id));
                return new response(204, '');
            });
    }

    /**
     * The space key in the address of a permission request.
     *
     * @param string $url Address.
     * @return string
     */
    private function space_in(string $url): string {
        return explode('/', parse_url($url, PHP_URL_PATH))[5];
    }

    /**
     * Insert a rule that gives students access as individual users.
     *
     * @param array $overrides Column overrides.
     * @return int Rule id.
     */
    private function make_users_rule(array $overrides = []): int {
        return $this->make_rule($overrides + [
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
    }

    /**
     * Create a user with an Atlassian account.
     *
     * @param string $accountid Account id.
     * @return \stdClass
     */
    private function make_person(string $accountid): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_confluencebridge_account', (object) [
            'userid' => $user->id, 'siteid' => $this->site->id, 'accountid' => $accountid, 'source' => 'manual',
            'timecreated' => time()]);
        return $user;
    }

    /**
     * First run: space, page and link are created.
     */
    public function test_creates_space_page_and_link(): void {
        global $DB;
        $this->make_rule();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1', 'fullname' => 'Analysis I']);
        $result = sync_manager::run($course->id);
        $this->assertSame('ok', $result['status']);
        $link = $DB->get_record('local_confluencebridge_link', ['courseid' => $course->id], '*', MUST_EXIST);
        $this->assertSame('M' . $course->id, $link->spacekey);
        $this->assertSame('1234', $link->rootpageid);
        $this->assertCount(1, $this->fake->sent('POST', '/wiki/rest/api/space'));
        $pagebody = json_decode($this->fake->sent('POST', '/wiki/api/v2/pages')[0]['body'], true);
        $this->assertSame('Analysis I (C1)', $pagebody['title']);
    }

    /**
     * A second run with unchanged content does not create a new page version.
     */
    public function test_second_run_changes_nothing(): void {
        $this->make_rule();
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1']);
        sync_manager::run($course->id);
        $result = sync_manager::run($course->id);
        $this->assertSame('ok', $result['status']);
        $this->assertCount(1, $this->fake->sent('POST', '/wiki/api/v2/pages'));
        $this->assertCount(0, $this->fake->sent('PUT'));
    }

    /**
     * A sync that changes nothing needs the same number of queries for one learner and for many.
     */
    public function test_unchanged_permissions_need_no_query_each(): void {
        global $DB;
        $this->make_users_rule();
        $reads = [];
        foreach ([1, 20] as $count) {
            $course = $this->getDataGenerator()->create_course();
            $this->permissions = [];
            $this->spaceexists = false;
            for ($i = 0; $i < $count; $i++) {
                $person = $this->make_person(sprintf('acc-%d-%06d', $count, $i));
                $this->getDataGenerator()->enrol_user($person->id, $course->id, 'student');
            }
            sync_manager::run((int) $course->id);
            $before = $DB->perf_get_reads();
            sync_manager::run((int) $course->id);
            $reads[] = $DB->perf_get_reads() - $before;
        }
        $this->assertLessThanOrEqual($reads[0] + 3, $reads[1]);
    }

    /**
     * Dry run reads but never writes.
     */
    public function test_dry_run_writes_nothing(): void {
        global $DB;
        set_config('dryrun', 1, 'local_confluencebridge');
        $this->make_rule();
        $course = $this->getDataGenerator()->create_course();
        $result = sync_manager::run($course->id);
        $this->assertSame('dryrun', $result['status']);
        $this->assertCount(0, $this->fake->sent('POST'));
        $this->assertCount(0, $this->fake->sent('PUT'));
        $this->assertCount(0, $this->fake->sent('DELETE'));
        $this->assertFalse($DB->record_exists('local_confluencebridge_link', ['courseid' => $course->id]));
    }

    /**
     * Without a rule nothing happens.
     */
    public function test_no_rule_skips(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame('skipped', sync_manager::run($course->id)['status']);
        $this->assertSame([], $this->fake->requests);
    }

    /**
     * A switched-off site is skipped.
     */
    public function test_disabled_site_skips(): void {
        global $DB;
        $this->make_rule();
        $DB->set_field('local_confluencebridge_site', 'enabled', 0, ['id' => $this->site->id]);
        $course = $this->getDataGenerator()->create_course();
        $this->assertSame('skipped', sync_manager::run($course->id)['status']);
    }

    /**
     * Groups mode grants the level to the named group and remembers the grant.
     */
    public function test_groups_mode_grants_to_group(): void {
        global $DB;
        $this->make_rule([
            'permmode' => 'groups',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => 'moodle-{shortname}-students']]),
        ]);
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1']);
        $result = sync_manager::run($course->id);
        $this->assertSame('ok', $result['status']);
        $this->assertCount(1, $this->permissions);
        $this->assertSame(['type' => 'group', 'identifier' => 'g-students'], $this->permissions[0]['subject']);
        $this->assertSame(1, $DB->count_records('local_confluencebridge_grant'));
    }

    /**
     * A group that does not exist only produces a warning.
     */
    public function test_missing_group_is_a_warning(): void {
        $this->make_rule([
            'permmode' => 'groups',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => 'no-such-group']]),
        ]);
        $course = $this->getDataGenerator()->create_course();
        $result = sync_manager::run($course->id);
        $this->assertSame('warning', $result['status']);
        $this->assertCount(0, $this->permissions);
    }

    /**
     * Users mode: matched users get access, unenrolled users lose what Moodle granted, nothing else is touched.
     */
    public function test_users_mode_follows_enrolment_and_spares_human_grants(): void {
        global $DB;
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $DB->insert_record('local_confluencebridge_account', (object) [
            'userid' => $user->id, 'siteid' => $this->site->id, 'accountid' => 'acc-lena', 'source' => 'manual',
            'timecreated' => time()]);
        // A permission some human set in Confluence by hand.
        $this->permissions[] = ['id' => '1', 'subject' => ['type' => 'group', 'identifier' => 'confluence-admins'],
            'operation' => ['key' => 'administer', 'target' => 'space']];

        sync_manager::run($course->id);
        $this->assertCount(2, $this->permissions);

        $enrol = enrol_get_plugin('manual');
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $enrol->unenrol_user($instance, $user->id);
        sync_manager::run($course->id);
        $this->assertCount(1, $this->permissions);
        $this->assertSame('confluence-admins', $this->permissions[0]['subject']['identifier']);
        $this->assertSame(0, $DB->count_records('local_confluencebridge_grant'));
    }

    /**
     * Users without an Atlassian account get no access and the admin is told.
     */
    public function test_unmatched_users_are_reported(): void {
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
        set_config('resolveemail', 0, 'local_confluencebridge');
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $result = sync_manager::run($course->id);
        $this->assertSame('warning', $result['status']);
        $this->assertSame([], $this->permissions);
    }

    /**
     * A custom profile field that holds the Atlassian account id is used directly, with no lookup.
     */
    public function test_profile_field_with_account_id(): void {
        global $DB;
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
        $DB->update_record('local_confluencebridge_site', (object) [
            'id' => $this->site->id, 'identityfield' => 'profile_field_atlassianid', 'identitymode' => 'accountid']);
        $this->getDataGenerator()->create_custom_profile_field([
            'datatype' => 'text', 'shortname' => 'atlassianid', 'name' => 'Atlassian ID']);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['profile_field_atlassianid' => '5b10ac8d82e05b22cc7d4ef5']);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');

        sync_manager::run($course->id);

        $this->assertCount(1, $this->permissions);
        $this->assertSame(['type' => 'user', 'identifier' => '5b10ac8d82e05b22cc7d4ef5'], $this->permissions[0]['subject']);
        $this->assertCount(0, $this->fake->sent('GET', '/wiki/rest/api/search/user'));
        $this->assertSame('field', $DB->get_field('local_confluencebridge_account', 'source', ['userid' => $user->id]));
    }

    /**
     * Changing the field value makes the stored match stale, so it is looked up again.
     */
    public function test_changed_field_value_refreshes_the_match(): void {
        global $DB;
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
        $DB->update_record('local_confluencebridge_site', (object) [
            'id' => $this->site->id, 'identityfield' => 'idnumber', 'identitymode' => 'accountid']);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['idnumber' => 'aaaaaaaaaaaaaaaaaaaa']);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        sync_manager::run($course->id);
        $this->assertSame('aaaaaaaaaaaaaaaaaaaa', $this->permissions[0]['subject']['identifier']);

        $DB->set_field('user', 'idnumber', 'bbbbbbbbbbbbbbbbbbbb', ['id' => $user->id]);
        sync_manager::run($course->id);
        $identifiers = array_column(array_column($this->permissions, 'subject'), 'identifier');
        $this->assertSame(['bbbbbbbbbbbbbbbbbbbb'], $identifiers);
    }

    /**
     * A manual or OAuth mapping beats whatever the identity field says.
     */
    public function test_personal_connection_beats_the_field(): void {
        global $DB;
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => '']]),
        ]);
        $DB->update_record('local_confluencebridge_site', (object) [
            'id' => $this->site->id, 'identityfield' => 'idnumber', 'identitymode' => 'accountid']);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user(['idnumber' => 'ffffffffffffffffffff']);
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $DB->insert_record('local_confluencebridge_account', (object) [
            'userid' => $user->id, 'siteid' => $this->site->id, 'accountid' => 'oauth-account-0001', 'source' => 'oauth',
            'timecreated' => time()]);
        sync_manager::run($course->id);
        $this->assertSame('oauth-account-0001', $this->permissions[0]['subject']['identifier']);
    }

    /**
     * The plugin never overwrites a page it did not create.
     */
    public function test_existing_page_with_same_title_is_not_overwritten(): void {
        $this->make_rule(['linkmode' => 'sharedspace', 'sharedspacekey' => 'ALLCOURSES', 'parentpageid' => '4711']);
        // The first matching route wins, so this answer goes in before the usual script.
        $fake = new fake_transport();
        $fake->json('GET /wiki/api/v2/spaces/900/pages', ['results' => [['id' => '55']]]);
        $this->fake = $fake;
        site_repository::set_transport($fake);
        $this->script_confluence();
        $this->spaceexists = true;
        $course = $this->getDataGenerator()->create_course();
        $result = sync_manager::run($course->id);
        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('never overwrites pages', $result['messages'][0]);
        $this->assertCount(0, $fake->sent('POST', '/wiki/api/v2/pages'));
        $this->assertCount(0, $fake->sent('PUT'));
    }

    /**
     * A Confluence error is logged, remembered on the link, and does not throw.
     */
    public function test_api_errors_are_logged(): void {
        global $DB;
        $this->make_rule();
        $fake = new fake_transport();
        $fake->on('GET /wiki', new response(401, '{}'));
        $this->fake = $fake;
        site_repository::set_transport($fake);
        $course = $this->getDataGenerator()->create_course();
        $result = sync_manager::run($course->id);
        $this->assertSame('error', $result['status']);
        $this->assertTrue($DB->record_exists('local_confluencebridge_log', ['courseid' => $course->id, 'status' => 'error']));
    }

    /**
     * Shared space mode needs the space to exist and puts the page under the parent.
     */
    public function test_shared_space_mode_uses_parent_page(): void {
        $this->make_rule(['linkmode' => 'sharedspace', 'sharedspacekey' => 'ALLCOURSES', 'parentpageid' => '4711']);
        $this->spaceexists = true;
        $course = $this->getDataGenerator()->create_course();
        $result = sync_manager::run($course->id);
        $this->assertSame('ok', $result['status']);
        $this->assertCount(0, $this->fake->sent('POST', '/wiki/rest/api/space'));
        $body = json_decode($this->fake->sent('POST', '/wiki/api/v2/pages')[0]['body'], true);
        $this->assertSame('4711', $body['parentId']);
    }

    /**
     * A course whose name leads to the key of somebody else's space does not get that space.
     */
    public function test_existing_space_is_not_taken_over(): void {
        global $DB;
        $this->make_users_rule(['spacekeytemplate' => '{shortname}']);
        $this->otherspaces = ['HR' => '77'];
        $course = $this->getDataGenerator()->create_course(['shortname' => 'HR']);
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        $result = sync_manager::run($course->id);
        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('HR already exists', $result['messages'][0]);
        $this->assertFalse($DB->record_exists('local_confluencebridge_link', ['courseid' => $course->id]));
        $this->assertSame([], $this->permissions);
        $this->assertCount(0, $this->fake->sent('POST'));
    }

    /**
     * A linked course keeps its space when its name changes.
     */
    public function test_renamed_course_keeps_its_space(): void {
        global $DB;
        $this->make_users_rule(['spacekeytemplate' => '{shortname}']);
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1']);
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        $this->assertSame('ok', sync_manager::run($course->id)['status']);

        $this->otherspaces = ['HR' => '77'];
        $DB->set_field('course', 'shortname', 'HR', ['id' => $course->id]);
        $this->assertSame('ok', sync_manager::run($course->id)['status']);
        $link = $DB->get_record('local_confluencebridge_link', ['courseid' => $course->id], '*', MUST_EXIST);
        $this->assertSame('C1', $link->spacekey);
        $this->assertSame('900', $link->spaceid);
        $this->assertSame(['C1'], array_column($this->permissions, 'space'));
    }

    /**
     * An administrator can connect an existing space with a rule. It does not become the course's own space by that.
     */
    public function test_existing_space_is_connected_by_rule(): void {
        global $DB;
        $ruleid = $this->make_rule(['linkmode' => 'existing', 'sharedspacekey' => 'HR', 'spacekeytemplate' => '{shortname}']);
        $this->otherspaces = ['HR' => '77'];
        $course = $this->getDataGenerator()->create_course(['shortname' => 'HR']);
        $this->assertSame('ok', sync_manager::run($course->id)['status']);
        $this->assertSame('HR', $DB->get_field('local_confluencebridge_link', 'spacekey', ['courseid' => $course->id]));

        $DB->set_field('local_confluencebridge_rule', 'linkmode', 'ownspace', ['id' => $ruleid]);
        $this->assertSame('error', sync_manager::run($course->id)['status']);
    }

    /**
     * Ways in which a rule can stop giving access to a space.
     *
     * @return array
     */
    public static function rule_change_provider(): array {
        return [
            'permissions switched off' => [['permmode' => 'none']],
            'rule switched off' => [['enabled' => 0]],
            'another space' => [['linkmode' => 'existing', 'sharedspacekey' => 'OTHER']],
        ];
    }

    /**
     * Permissions Moodle gave are taken back when the rule no longer gives them.
     *
     * @dataProvider rule_change_provider
     * @param array $change New values of the rule.
     */
    public function test_rule_change_takes_permissions_back(array $change): void {
        global $DB;
        $ruleid = $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        sync_manager::run($course->id);
        $this->assertSame(['M' . $course->id], array_column($this->permissions, 'space'));

        $this->otherspaces = ['OTHER' => '77'];
        $DB->update_record('local_confluencebridge_rule', (object) (['id' => $ruleid] + $change));
        sync_manager::run($course->id);
        (new revoke_access())->execute();
        $this->assertNotContains('M' . $course->id, array_column($this->permissions, 'space'));
        $this->assertFalse($DB->record_exists('local_confluencebridge_grant', ['spacekey' => 'M' . $course->id]));
    }

    /**
     * A dry run only says that permissions would be taken back.
     */
    public function test_dry_run_takes_nothing_back(): void {
        global $DB;
        $ruleid = $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        sync_manager::run($course->id);

        set_config('dryrun', 1, 'local_confluencebridge');
        $DB->delete_records('local_confluencebridge_rule', ['id' => $ruleid]);
        $result = sync_manager::run($course->id);
        $this->assertStringContainsString('would take back 1 permission(s)', implode(' ', $result['messages']));
        (new revoke_access())->execute();
        $this->assertCount(1, $this->permissions);
        $this->assertSame(1, $DB->count_records('local_confluencebridge_grant', ['timereleased' => 0]));
    }

    /**
     * Deleting a course takes its permissions back. They are not forgotten while Confluence fails.
     */
    public function test_deleted_course_takes_permissions_back(): void {
        global $DB;
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        $this->permissions[] = ['id' => '1', 'subject' => ['type' => 'group', 'identifier' => 'confluence-admins'],
            'operation' => ['key' => 'administer', 'target' => 'space']];
        sync_manager::run($course->id);
        $this->assertCount(2, $this->permissions);

        delete_course($course, false);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(revoke_access::class));
        $this->removestatus = 500;
        (new revoke_access())->execute();
        $this->assertCount(2, $this->permissions);
        $this->assertSame(1, $DB->count_records('local_confluencebridge_grant'));

        $this->removestatus = 204;
        // An answer that cannot be read, or without permissions, does not mean that there are none.
        foreach (['<html>Maintenance</html>', '{"key":"M1"}'] as $body) {
            $this->listanswer = new response(200, $body);
            (new revoke_access())->execute();
            $this->assertSame(1, $DB->count_records('local_confluencebridge_grant'));
        }
        $this->listanswer = null;
        (new revoke_access())->execute();
        $this->assertCount(1, $this->permissions);
        $this->assertSame('confluence-admins', $this->permissions[0]['subject']['identifier']);
        $this->assertSame(0, $DB->count_records('local_confluencebridge_grant'));
    }

    /**
     * A permission in a shared space stays until the last course that needs it gives it up.
     */
    public function test_permission_shared_by_courses(): void {
        global $DB;
        $this->make_users_rule(['linkmode' => 'existing', 'sharedspacekey' => 'ALLCOURSES']);
        $this->spaceexists = true;
        $user = $this->make_person('acc-lena');
        $first = $this->getDataGenerator()->create_course();
        $second = $this->getDataGenerator()->create_course();
        foreach ([$first, $second] as $course) {
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            sync_manager::run($course->id);
        }
        $this->assertCount(1, $this->permissions);

        $instance = $DB->get_record('enrol', ['courseid' => $first->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $user->id);
        sync_manager::run($first->id);
        $this->assertCount(1, $this->permissions);

        delete_course($second, false);
        (new revoke_access())->execute();
        $this->assertSame([], $this->permissions);
    }

    /**
     * The nightly task includes hidden courses that are linked, but creates nothing for others.
     */
    public function test_access_ends_in_hidden_courses(): void {
        global $DB;
        $this->make_users_rule(['autocreate' => 1]);
        $hidden = $this->getDataGenerator()->create_course(['visible' => 0]);
        $linked = $this->getDataGenerator()->create_course();
        $user = $this->make_person('acc-lena');
        $this->getDataGenerator()->enrol_user($user->id, $linked->id, 'student');
        sync_manager::run($linked->id);
        $this->assertCount(1, $this->permissions);

        // Hiding the course takes nothing away.
        course_change_visibility($linked->id, false);
        sync_manager::run($linked->id);
        $this->assertCount(1, $this->permissions);

        // The enrolment runs out, which triggers no event.
        $DB->set_field('user_enrolments', 'timeend', time() - HOURSECS, ['userid' => $user->id]);
        $this->expectOutputRegex('/queued 1 course sync/');
        (new sync_all())->execute();
        $courseids = [];
        foreach (\core\task\manager::get_adhoc_tasks(sync_course::class) as $task) {
            $courseids[] = (int) $task->get_custom_data()->courseid;
        }
        $this->assertContains((int) $linked->id, $courseids);
        $this->assertNotContains((int) $hidden->id, $courseids);
        sync_manager::run($linked->id);
        $this->assertSame([], $this->permissions);
    }

    /**
     * A sync of a hidden course opens the space for its teachers, but not yet for learners and groups.
     */
    public function test_hidden_course_gives_no_early_access(): void {
        $this->make_rule([
            'permmode' => 'users',
            'rolemap' => json_encode([
                ['role' => 'student', 'level' => 'view', 'group' => ''],
                ['role' => 'editingteacher', 'level' => 'view', 'group' => ''],
            ]),
        ]);
        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $this->getDataGenerator()->enrol_user($this->make_person('acc-lena')->id, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($this->make_person('acc-james')->id, $course->id, 'editingteacher');
        $people = fn() => array_map(static fn($p) => $p['subject']['identifier'], $this->permissions);

        $result = sync_manager::run($course->id);
        $this->assertSame(['acc-james'], $people());
        $this->assertStringContainsString('1 user(s) or group(s) get access once it is visible', implode(' ', $result['messages']));
        $this->assertCount(0, $this->fake->sent('POST', '/wiki/api/v2/pages'));

        course_change_visibility($course->id, true);
        sync_manager::run($course->id);
        $this->assertEqualsCanonicalizing(['acc-james', 'acc-lena'], $people());
    }

    /**
     * Groups wait for the course to become visible, because their members are not known here.
     */
    public function test_hidden_course_gives_groups_no_early_access(): void {
        $this->make_rule([
            'permmode' => 'groups',
            'rolemap' => json_encode([['role' => 'student', 'level' => 'view', 'group' => 'moodle-{shortname}-students']]),
        ]);
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C1', 'visible' => 0]);
        sync_manager::run($course->id);
        $this->assertSame([], $this->permissions);
        course_change_visibility($course->id, true);
        sync_manager::run($course->id);
        $this->assertCount(1, $this->permissions);
    }

    /**
     * A problem with the page does not stop access from ending.
     */
    public function test_access_ends_when_the_page_fails(): void {
        global $DB;
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->make_person('acc-lena');
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        sync_manager::run($course->id);
        $this->assertCount(1, $this->permissions);

        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $user->id);
        $DB->set_field('course', 'fullname', 'New name', ['id' => $course->id]);
        $this->updatestatus = 400;
        $this->assertSame('error', sync_manager::run($course->id)['status']);
        $this->assertSame([], $this->permissions);
    }

    /**
     * Nobody gets access before the enrolment starts.
     */
    public function test_future_enrolment_gives_no_access(): void {
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user(
            $this->make_person('acc-lena')->id,
            $course->id,
            'student',
            'manual',
            time() + WEEKSECS
        );
        $this->assertSame('ok', sync_manager::run($course->id)['status']);
        $this->assertSame([], $this->permissions);
    }

    /**
     * Messages of a sync come from the language file.
     */
    public function test_messages(): void {
        $course = $this->getDataGenerator()->create_course(['shortname' => 'C9', 'fullname' => 'A & B']);
        $this->assertSame([get_string('sync_norule', 'local_confluencebridge')], sync_manager::run((int) $course->id)['messages']);
        $this->make_rule();
        $key = 'M' . $course->id;
        set_config('dryrun', 1, 'local_confluencebridge');
        $this->assertSame(
            [get_string('sync_createspacedry', 'local_confluencebridge', ['key' => $key, 'name' => 'A & B'])],
            sync_manager::run((int) $course->id)['messages']
        );
    }

    /**
     * After "too many requests" the sync stops at once, and the rest follows by itself after the time Confluence asks for.
     */
    public function test_rate_limit(): void {
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        foreach (['acc-a', 'acc-b', 'acc-c', 'acc-d'] as $accountid) {
            $this->getDataGenerator()->enrol_user($this->make_person($accountid)->id, $course->id, 'student');
        }
        $this->limit = 1;
        $this->expectOutputRegex('/Stopped/');
        $task = new sync_course();
        $task->set_custom_data(['courseid' => $course->id]);
        $task->execute();
        $this->assertCount(1, $this->permissions);
        $this->assertCount(2, $this->fake->sent('POST', '/permission'));
        $waiting = \core\task\manager::get_adhoc_tasks(sync_course::class);
        $this->assertCount(1, $waiting);
        $again = reset($waiting);
        $this->assertGreaterThan(time() + 100, $again->get_next_run_time());

        $this->limit = null;
        $again->execute();
        $this->assertCount(4, $this->permissions);
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(sync_course::class));
    }

    /**
     * The same when access is taken back.
     */
    public function test_rate_limit_when_access_ends(): void {
        global $DB;
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        foreach (['acc-a', 'acc-b', 'acc-c'] as $accountid) {
            $this->getDataGenerator()->enrol_user($this->make_person($accountid)->id, $course->id, 'student');
        }
        sync_manager::run($course->id);
        delete_course($course, false);
        $DB->delete_records('task_adhoc');
        $this->removestatus = 429;
        (new revoke_access())->execute();
        $this->assertCount(1, $this->fake->sent('DELETE'));
        $this->assertSame(3, $DB->count_records('local_confluencebridge_grant'));
        $waiting = \core\task\manager::get_adhoc_tasks(revoke_access::class);
        $this->assertCount(1, $waiting);
        $this->removestatus = 204;
        reset($waiting)->execute();
        $this->assertSame([], $this->permissions);
        $this->assertSame(0, $DB->count_records('local_confluencebridge_grant'));
    }

    /**
     * People behind the first 200 without an account are looked up in the next run, not never.
     */
    public function test_lookups_go_on(): void {
        global $DB;
        $this->make_users_rule();
        $course = $this->getDataGenerator()->create_course();
        for ($i = 1; $i <= 203; $i++) {
            $user = $this->getDataGenerator()->create_user(['firstname' => 'P' . $i, 'email' => "p$i@acme.test"]);
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        }
        $this->fake->on('GET /wiki/rest/api/search/user', function (array $r): response {
            $hit = ['user' => ['email' => 'p203@acme.test', 'accountId' => 'acc-203']];
            return new response(200, json_encode(['results' => str_contains(urldecode($r['url']), '"P203 ') ? [$hit] : []]));
        });
        $result = sync_manager::run((int) $course->id);
        $this->assertSame([], $this->permissions);
        $this->assertCount(200, $this->fake->sent('GET', '/search/user'));
        $this->assertContains(get_string('sync_lookuplater', 'local_confluencebridge', 3), $result['messages']);
        $this->assertContains(get_string('sync_unmatched', 'local_confluencebridge', 200), $result['messages']);

        $result = sync_manager::run((int) $course->id, null, $result['again']['after']);
        $this->assertCount(203, $this->fake->sent('GET', '/search/user'));
        $this->assertSame('acc-203', $this->permissions[0]['subject']['identifier']);
        $this->assertNull($result['again']);
        $this->assertSame(1, $DB->count_records('local_confluencebridge_account'));
    }

    /**
     * A course page that somebody deleted in Confluence is written again.
     */
    public function test_deleted_page_is_written_again(): void {
        $this->make_rule();
        $course = $this->getDataGenerator()->create_course();
        sync_manager::run($course->id);
        $this->pagestatus = 'trashed';
        $result = sync_manager::run($course->id);
        $this->assertSame('ok', $result['status']);
        $this->assertContains(get_string('sync_pagegone', 'local_confluencebridge'), $result['messages']);
        $this->assertCount(2, $this->fake->sent('POST', '/wiki/api/v2/pages'));
        $this->assertCount(0, $this->fake->sent('PUT'));
    }
}
