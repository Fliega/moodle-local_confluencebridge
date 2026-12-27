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

use local_confluencebridge\local\account_connector;
use local_confluencebridge\task\sync_course;

/**
 * Tests for the Atlassian account that people connect themselves.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\account_connector
 */
final class account_connector_test extends \advanced_testcase {
    /** @var \stdClass Site row. */
    private \stdClass $site;
    /** @var \core\oauth2\issuer OAuth 2 service. */
    private \core\oauth2\issuer $issuer;

    #[\Override]
    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        require_once(__DIR__ . '/fixtures/fake_oauth_client.php');
    }

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->issuer = \core\oauth2\api::create_issuer((object) ['name' => 'Atlassian', 'image' => '', 'clientid' => 'id',
            'clientsecret' => 'secret', 'loginscopes' => 'read:me', 'loginscopesoffline' => 'read:me', 'baseurl' => '',
            'loginparams' => '', 'loginparamsoffline' => '', 'alloweddomains' => '', 'enabled' => 1, 'showonloginpage' => 0,
            'basicauth' => 0]);
        foreach (['authorization_endpoint', 'token_endpoint'] as $name) {
            \core\oauth2\api::create_endpoint((object) ['issuerid' => $this->issuer->get('id'), 'name' => $name,
                'url' => 'https://auth.atlassian.test/' . $name]);
        }
        $id = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'Wiki', 'siteurl' => 'https://confluence.test', 'authtype' => 'oauth', 'email' => '', 'secret' => '',
            'cloudid' => 'c', 'issuerid' => $this->issuer->get('id'), 'enabled' => 1, 'timecreated' => 0, 'timemodified' => 0]);
        $this->site = $DB->get_record('local_confluencebridge_site', ['id' => $id]);
        $DB->insert_record('local_confluencebridge_rule', (object) [
            'siteid' => $id, 'name' => 'r', 'scopetype' => 0, 'scopeid' => 0, 'enabled' => 1, 'priority' => 0,
            'linkmode' => 'ownspace', 'autocreate' => 1, 'permmode' => 'users', 'timecreated' => 0, 'timemodified' => 0]);
    }

    #[\Override]
    protected function tearDown(): void {
        unset($_GET['oauth2code']);
        parent::tearDown();
    }

    /**
     * A sign-in for the current user, as a new request gets it.
     *
     * @return fake_oauth_client
     */
    private function client(): fake_oauth_client {
        return new fake_oauth_client($this->issuer, new \moodle_url('/'), 'read:me offline_access', false, true);
    }

    /**
     * Courses with a waiting sync.
     *
     * @return int[]
     */
    private function queued(): array {
        global $DB;
        $data = $DB->get_fieldset_select('task_adhoc', 'customdata', 'classname = ?', ['\\' . sync_course::class]);
        $ids = array_map(static fn($json) => json_decode($json)->courseid, $data);
        sort($ids);
        return $ids;
    }

    /**
     * Nothing connects the account again after the person has disconnected it.
     */
    public function test_connect_and_disconnect(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $user = $generator->create_user();
        $courses = [$generator->create_course(), $generator->create_course()];
        $former = $generator->create_course();
        $generator->create_course();
        foreach ($courses as $course) {
            $generator->enrol_user($user->id, $course->id, 'student');
        }
        $DB->insert_record('local_confluencebridge_grant', (object) ['linkid' => 1, 'courseid' => $former->id,
            'siteid' => $this->site->id, 'spacekey' => 'M1', 'userid' => $user->id, 'subjecttype' => 'user', 'identifier' => 'x',
            'operation' => 'read', 'target' => 'space', 'timecreated' => 1]);
        $DB->delete_records('task_adhoc');
        $this->setUser($user);

        // Opening the page does nothing.
        $connector = new account_connector($this->site, $this->client());
        $this->assertNull($connector->account());

        $_GET['oauth2code'] = 'code' . random_string(8);
        $connector->connect();
        $this->assertSame('712020:first-account', $connector->account()->accountid);
        $this->assertSame('oauth', $connector->account()->source);
        $expected = [(int) $courses[0]->id, (int) $courses[1]->id, (int) $former->id];
        $this->assertSame($expected, $this->queued());
        // The sign-in is not kept.
        $this->assertSame(0, $DB->count_records('oauth2_refresh_token'));
        unset($_GET['oauth2code']);
        $this->assertFalse($this->client()->is_logged_in());

        // Earlier releases kept it. It ends with the connection, and only for this person.
        foreach ([$user->id, get_admin()->id] as $userid) {
            $DB->insert_record('oauth2_refresh_token', (object) ['userid' => $userid, 'issuerid' => $this->issuer->get('id'),
                'token' => 'old', 'scopehash' => 'h', 'timecreated' => 1, 'timemodified' => 1]);
        }
        $this->assertTrue($this->client()->is_logged_in());
        $DB->delete_records('task_adhoc');
        $connector = new account_connector($this->site, $this->client());
        $connector->disconnect();
        $this->assertNull($connector->account());
        $this->assertSame($expected, $this->queued());
        $this->assertFalse($this->client()->is_logged_in());
        $this->assertSame([(string) get_admin()->id], $DB->get_fieldset_select('oauth2_refresh_token', 'userid', '1 = 1'));
    }

    /**
     * The account of the new sign-in counts, not the one of a sign-in before.
     */
    public function test_connect_another_account(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $_GET['oauth2code'] = 'code' . random_string(8);
        $client = $this->client();
        $this->assertTrue($client->is_logged_in());
        $_GET['oauth2code'] = 'code' . random_string(8);
        $client = $this->client();
        $client->me = '{"account_id":"712020:second-account"}';
        $connector = new account_connector($this->site, $client);
        $connector->connect();
        $this->assertSame(1, $client->tokens);
        $this->assertSame('712020:second-account', $connector->account()->accountid);
    }

    /**
     * Answers that do not say who it is.
     *
     * @return array[]
     */
    public static function unusable_provider(): array {
        return ['page' => ['<html>'], 'nothing' => ['{}'], 'list' => ['{"account_id":["a"]}'], 'text' => ['{"account_id":"<b>x"}']];
    }

    /**
     * Without a usable answer, the account from before stays.
     *
     * @dataProvider unusable_provider
     * @param string $me Answer of Atlassian.
     */
    public function test_unusable_answer(string $me): void {
        global $DB, $USER;
        $this->setUser($this->getDataGenerator()->create_user());
        $DB->insert_record('local_confluencebridge_account', (object) ['userid' => $USER->id, 'siteid' => $this->site->id,
            'accountid' => 'before', 'source' => 'oauth', 'timecreated' => 1]);
        $_GET['oauth2code'] = 'code' . random_string(8);
        $client = $this->client();
        $client->me = $me;
        $connector = new account_connector($this->site, $client);
        try {
            $connector->connect();
            $this->fail('expected an exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_connectfailed', $e->errorcode);
        }
        $this->assertSame('before', $connector->account()->accountid);
        $this->assertSame(0, $DB->count_records('oauth2_refresh_token'));
    }

    /**
     * People are told when Moodle finds their account without the connection.
     */
    public function test_other_way(): void {
        $user = $this->getDataGenerator()->create_user(['email' => 'ada@acme.test', 'idnumber' => '712020:ada-account']);
        $this->setUser($user);
        $way = fn(array $site) => (new account_connector((object) ($site + (array) $this->site), $this->client()))->other_way();
        $this->assertSame(get_string('email'), $way(['identityfield' => 'email', 'identitymode' => 'email']));
        $this->assertSame(get_string('idnumber'), $way(['identityfield' => 'idnumber', 'identitymode' => 'accountid']));
        $this->assertNull($way(['identityfield' => 'department', 'identitymode' => 'accountid']));
        set_config('resolveemail', 0, 'local_confluencebridge');
        $this->assertNull($way(['identityfield' => 'email', 'identitymode' => 'email']));
        $this->assertNotNull($way(['identityfield' => 'idnumber', 'identitymode' => 'accountid']));
    }
}
