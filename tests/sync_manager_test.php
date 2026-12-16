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

/**
 * Tests for the sync manager. A fake Confluence plays the other side.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\sync_manager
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
                $found = $this->spaceexists ? [['id' => '900', 'key' => $q['keys']]] : [];
                return new response(200, json_encode(['results' => $found]));
            })
            ->on('POST /wiki/rest/api/space/', function (array $r) {
                $body = json_decode($r['body'], true);
                $this->permissions[] = ['id' => (string) (count($this->permissions) + 100), 'subject' => $body['subject'],
                    'operation' => $body['operation']];
                return new response(200, '{}');
            })
            ->on('POST /wiki/rest/api/space', function (array $r) {
                $this->spaceexists = true;
                $key = json_decode($r['body'], true)['key'];
                return new response(200, json_encode(['id' => 900, 'key' => $key]));
            })
            ->json('GET /wiki/api/v2/spaces/900/pages', ['results' => []])
            ->json('POST /wiki/api/v2/pages', ['id' => '1234'])
            ->json('PUT /wiki/api/v2/pages/1234', ['id' => '1234'])
            ->json('GET /wiki/api/v2/pages/1234', ['id' => '1234', 'version' => ['number' => 1]])
            ->json('GET /wiki/rest/api/group', ['results' => [['id' => 'g-students', 'name' => 'moodle-C1-students']]])
            ->on('GET /wiki/rest/api/space/', function () {
                $out = [];
                foreach ($this->permissions as $p) {
                    $out[] = ['id' => $p['id'], 'operation' => ['operation' => $p['operation']['key'],
                        'targetType' => $p['operation']['target']],
                        'subjects' => [$p['subject']['type'] => ['results' => [$p['subject']['type'] === 'user' ?
                            ['accountId' => $p['subject']['identifier']] : ['id' => $p['subject']['identifier']]]]]];
                }
                return new response(200, json_encode(['permissions' => $out]));
            })
            ->on('DELETE /wiki/rest/api/space/', function (array $r) {
                $id = basename(parse_url($r['url'], PHP_URL_PATH));
                $this->permissions = array_values(array_filter($this->permissions, fn($p) => $p['id'] !== $id));
                return new response(204, '');
            });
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
        $this->make_rule();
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
}
