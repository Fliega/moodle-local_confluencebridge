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

use local_confluencebridge\api\api_exception;
use local_confluencebridge\api\client;
use local_confluencebridge\api\connection;
use local_confluencebridge\http\response;

/**
 * Tests for the API client, using a fake transport.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\api\client
 * @covers     \local_confluencebridge\api\connection
 * @covers     \local_confluencebridge\http\response
 */
final class client_test extends \basic_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        client::forget_groups();
    }

    /**
     * Load the fake transport.
     */
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/fixtures/fake_transport.php');
        parent::setUpBeforeClass();
    }

    /**
     * Build a client on a fake transport.
     *
     * @param fake_transport $fake The transport.
     * @param string $auth Auth type.
     * @return client
     */
    private function client(fake_transport $fake, string $auth = connection::AUTH_APITOKEN): client {
        $connection = new connection('https://acme.atlassian.net/', $auth, 'bot@acme.test', 'tok', 'cloud-1');
        return new client($connection, $fake);
    }

    /**
     * API token mode: basic auth against the site host.
     */
    public function test_apitoken_requests(): void {
        $fake = (new fake_transport())->json('GET /wiki/api/v2/spaces', ['results' => []]);
        $this->client($fake)->ping();
        $request = $fake->requests[0];
        $this->assertSame('https://acme.atlassian.net/wiki/api/v2/spaces?limit=1', $request['url']);
        $this->assertSame('Basic ' . base64_encode('bot@acme.test:tok'), $request['headers']['Authorization']);
    }

    /**
     * OAuth mode goes through the Atlassian gateway with a bearer token.
     */
    public function test_oauth_requests(): void {
        $fake = (new fake_transport())->json('GET /ex/confluence/cloud-1/wiki/api/v2/spaces', ['results' => []]);
        $this->client($fake, connection::AUTH_OAUTH)->ping();
        $this->assertSame('https://api.atlassian.com/ex/confluence/cloud-1/wiki/api/v2/spaces?limit=1', $fake->requests[0]['url']);
        $this->assertSame('Bearer tok', $fake->requests[0]['headers']['Authorization']);
    }

    /**
     * Finding a space.
     */
    public function test_get_space_by_key(): void {
        $fake = (new fake_transport())->json('GET /wiki/api/v2/spaces?keys=ABC', ['results' => [['id' => '9', 'key' => 'ABC']]]);
        $this->assertSame('9', $this->client($fake)->get_space_by_key('ABC')['id']);
        $empty = (new fake_transport())->json('GET /wiki/api/v2/spaces', ['results' => []]);
        $this->assertNull($this->client($empty)->get_space_by_key('NOPE'));
    }

    /**
     * Creating a page sends the v2 payload.
     */
    public function test_create_page_payload(): void {
        $fake = (new fake_transport())->json('POST /wiki/api/v2/pages', ['id' => '55']);
        $page = $this->client($fake)->create_page('9', 'Title', '<p>x</p>', '12');
        $this->assertSame('55', $page['id']);
        $body = json_decode($fake->requests[0]['body'], true);
        $this->assertSame('9', $body['spaceId']);
        $this->assertSame('12', $body['parentId']);
        $this->assertSame('current', $body['status']);
        $this->assertSame(['representation' => 'storage', 'value' => '<p>x</p>'], $body['body']);
    }

    /**
     * A page without parent leaves parentId out.
     */
    public function test_create_page_without_parent(): void {
        $fake = (new fake_transport())->json('POST /wiki/api/v2/pages', ['id' => '55']);
        $this->client($fake)->create_page('9', 'T', 'b');
        $this->assertArrayNotHasKey('parentId', json_decode($fake->requests[0]['body'], true));
    }

    /**
     * Updating needs the next version number.
     */
    public function test_update_page_bumps_version(): void {
        $fake = (new fake_transport())->json('PUT /wiki/api/v2/pages/55', ['id' => '55']);
        $this->client($fake)->update_page('55', 'T', 'b', 4, 'msg');
        $body = json_decode($fake->requests[0]['body'], true);
        $this->assertSame(5, $body['version']['number']);
        $this->assertSame('msg', $body['version']['message']);
    }

    /**
     * Permission grant payload.
     */
    public function test_add_space_permission(): void {
        $fake = (new fake_transport())->json('POST /wiki/rest/api/space/ABC/permission', ['id' => 1]);
        $this->client($fake)->add_space_permission('ABC', 'group', 'g-1', 'read', 'space');
        $this->assertSame(['subject' => ['type' => 'group', 'identifier' => 'g-1'],
            'operation' => ['key' => 'read', 'target' => 'space']], json_decode($fake->requests[0]['body'], true));
    }

    /**
     * Nested permission structure becomes flat rows.
     */
    public function test_flatten_permissions(): void {
        $rows = client::flatten_permissions([
            ['id' => 11, 'operation' => ['operation' => 'read', 'targetType' => 'space'],
                'subjects' => ['user' => ['results' => [['accountId' => 'a1'], ['accountId' => 'a2']]],
                    'group' => ['results' => [['id' => 'g1', 'name' => 'staff']]]]],
        ]);
        $this->assertCount(3, $rows);
        $this->assertSame(
            ['id' => '11', 'subjecttype' => 'user', 'identifier' => 'a1', 'operation' => 'read', 'target' => 'space'],
            $rows[0]
        );
        $this->assertSame('g1', $rows[2]['identifier']);
    }

    /**
     * Group lookup ignores case and finds the id.
     */
    public function test_find_group_id(): void {
        $fake = (new fake_transport())->json('GET /wiki/rest/api/group', [
            'results' => [['id' => 'g7', 'name' => 'Moodle-ANA1-Students']]]);
        $this->assertSame('g7', $this->client($fake)->find_group_id('moodle-ana1-students'));
        $this->assertNull($this->client($fake)->find_group_id('other'));
    }

    /**
     * E-mail lookup only accepts an exact visible match.
     */
    public function test_find_account_by_email_requires_exact_match(): void {
        $fake = (new fake_transport())->json('GET /wiki/rest/api/search/user', ['results' => [
            ['user' => ['accountId' => 'nope', 'email' => 'other@acme.test']],
            ['user' => ['accountId' => 'hidden']],
            ['user' => ['accountId' => 'yes', 'email' => 'Lena@Acme.test']],
        ]]);
        $this->assertSame('yes', $this->client($fake)->find_account_id_by_email('lena@acme.test', 'Lena H'));
        $none = (new fake_transport())->json('GET /wiki/rest/api/search/user', ['results' => [['user' => ['accountId' => 'x']]]]);
        $this->assertNull($this->client($none)->find_account_id_by_email('lena@acme.test', 'Lena H'));
    }

    /**
     * Moodle 4.5 sets the separator of PHP to "&amp;". Confluence needs a plain "&".
     */
    public function test_query_separator(): void {
        $this->iniSet('arg_separator.output', '&amp;');
        $fake = (new fake_transport())->json('GET /wiki/api/v2/spaces', ['results' => []]);
        $this->client($fake)->request('GET', '/wiki/api/v2/spaces', ['keys' => 'BIO', 'limit' => 5]);
        $this->assertSame('https://acme.atlassian.net/wiki/api/v2/spaces?keys=BIO&limit=5', $fake->requests[0]['url']);
    }

    /**
     * Pagination follows the next link.
     */
    public function test_paginate(): void {
        $fake = (new fake_transport())
            ->json('GET /wiki/api/v2/pages?cursor=2', ['results' => [['id' => 3]]])
            ->json('GET /wiki/api/v2/pages', ['results' => [['id' => 1], ['id' => 2]],
                '_links' => ['next' => '/wiki/api/v2/pages?cursor=2']]);
        $items = $this->client($fake)->paginate('/wiki/api/v2/pages', ['limit' => 2]);
        $this->assertCount(3, $items);
    }

    /**
     * Errors carry the status and a hint a human can use.
     */
    public function test_errors(): void {
        $cases = [401 => 'credentials', 403 => 'permissions', 404 => 'Not found', 429 => 'rate limiting', 503 => 'problem'];
        foreach ($cases as $status => $word) {
            $answer = new response($status, '{"x":1}', ['Retry-After' => '30']);
            $fake = (new fake_transport())->on('GET /wiki/api/v2/spaces', $answer);
            try {
                $this->client($fake)->ping();
                $this->fail("expected an exception for {$status}");
            } catch (api_exception $e) {
                $this->assertSame($status, $e->status);
                $this->assertSame(30, $e->retryafter);
            }
        }
    }

    /**
     * An empty 204 answer is fine.
     */
    public function test_empty_answer_is_ok(): void {
        $fake = (new fake_transport())->on('DELETE /wiki/rest/api/space/ABC/permission/5', new response(204, ''));
        $this->client($fake)->remove_space_permission('ABC', '5');
        $this->assertCount(1, $fake->sent('DELETE'));
    }

    /**
     * Special characters in path parts are encoded.
     */
    public function test_path_parts_are_encoded(): void {
        $fake = (new fake_transport())->json('GET /wiki/api/v2/pages/', ['id' => '1']);
        $this->client($fake)->get_page('1/../2');
        $this->assertStringContainsString('1%2F..%2F2', $fake->requests[0]['url']);
    }

    /**
     * The response helper decodes JSON and reads headers case-insensitively.
     */
    public function test_response_helpers(): void {
        $response = new response(200, '{"a":1}', ['Content-Type' => 'application/json']);
        $this->assertTrue($response->ok());
        $this->assertSame(['a' => 1], $response->json());
        $this->assertSame('application/json', $response->header('content-type'));
        $this->assertNull((new response(200, 'not json'))->json());
        $this->assertFalse((new response(500))->ok());
    }

    /**
     * A page of a proxy or cut text is an error and not an empty list. Neither is a space whose permissions are withheld.
     */
    public function test_unreadable_answers(): void {
        foreach (['<html>Maintenance</html>', '{"results":[{"id', ''] as $body) {
            $fake = (new fake_transport())->on('GET /wiki/', new response(200, $body));
            $calls = ['ping' => [], 'get_space_by_key' => ['ABC'], 'get_space_permissions' => ['ABC'], 'find_group_id' => ['x']];
            foreach ($calls as $method => $arguments) {
                try {
                    $this->client($fake)->$method(...$arguments);
                    $this->fail("expected an exception from {$method}");
                } catch (api_exception $e) {
                    $this->assertTrue($e->concerns_all());
                }
            }
        }
        $fake = (new fake_transport())->json('GET /wiki/rest/api/space/ABC', ['key' => 'ABC']);
        try {
            $this->client($fake)->get_space_permissions('ABC');
            $this->fail('expected an exception');
        } catch (api_exception $e) {
            $this->assertSame(403, $e->status);
            $this->assertFalse($e->concerns_all());
        }
    }

    /**
     * Groups are found behind thousands of others, and read only once.
     */
    public function test_many_groups(): void {
        $fake = (new fake_transport())->on('GET /wiki/rest/api/group', function (array $request) {
            parse_str(parse_url($request['url'], PHP_URL_QUERY), $query);
            $results = [];
            for ($i = $query['start']; $i < min(4500, $query['start'] + 200); $i++) {
                $results[] = ['name' => "Group $i", 'id' => "id$i"];
            }
            return new response(200, json_encode(['results' => $results]));
        });
        $client = $this->client($fake);
        $this->assertSame('id4499', $client->find_group_id('group 4499'));
        $this->assertNull($client->find_group_id('group 4500'));
        $this->assertCount(23, $fake->sent('GET'));
    }

    /**
     * Groups are read up to the one that is needed. Other courses of the run use them too, but look again for a missing one.
     */
    public function test_groups_are_read_once_for_all_courses(): void {
        $count = 1000;
        $fake = (new fake_transport())->on('GET /wiki/rest/api/group', function (array $request) use (&$count) {
            parse_str(parse_url($request['url'], PHP_URL_QUERY), $query);
            $results = [];
            for ($i = $query['start']; $i < min($count, $query['start'] + 200); $i++) {
                $results[] = ['name' => "Group $i", 'id' => "id$i"];
            }
            return new response(200, json_encode(['results' => $results]));
        });
        $this->assertSame('id250', $this->client($fake)->find_group_id('group 250'));
        $this->assertCount(2, $fake->sent('GET'));
        $this->assertSame('id100', $this->client($fake)->find_group_id('group 100'));
        $this->assertCount(2, $fake->sent('GET'));
        $this->assertSame('id999', $this->client($fake)->find_group_id('group 999'));
        $this->assertCount(5, $fake->sent('GET'));
        $this->assertNull($this->client($fake)->find_group_id('group 1000'));
        $count = 1001;
        $this->assertSame('id1000', $this->client($fake)->find_group_id('group 1000'));
    }

    /**
     * Another course has read the groups before two new ones came. Both are found, whether or not an older one is needed first.
     */
    public function test_new_groups_after_a_shared_list(): void {
        $names = array_map(static fn($i) => "Group $i", range(0, 299));
        $fake = (new fake_transport())->on('GET /wiki/rest/api/group', function (array $request) use (&$names) {
            parse_str(parse_url($request['url'], PHP_URL_QUERY), $query);
            $page = array_slice($names, $query['start'], 200);
            $results = array_map(static fn($name) => ['name' => $name, 'id' => "id-$name"], $page);
            return new response(200, json_encode(['results' => $results]));
        });
        $this->assertNull($this->client($fake)->find_group_id('missing'));
        // New ones are listed first and move all others.
        $names = array_merge(['New 1', 'New 2'], $names);
        $client = $this->client($fake);
        $this->assertSame('id-Group 5', $client->find_group_id('Group 5'));
        $this->assertSame('id-New 1', $client->find_group_id('New 1'));
        $this->assertSame('id-New 2', $client->find_group_id('New 2'));
        // What is not in its own list does not exist, and nothing is read again.
        $this->assertNull($client->find_group_id('missing'));
        $count = count($fake->sent('GET'));
        $this->assertNull($client->find_group_id('also missing'));
        $this->assertCount($count, $fake->sent('GET'));
    }

    /**
     * After these answers, a permission may exist all the same.
     */
    public function test_outage(): void {
        foreach ([0, 200, 201, 408, 500, 503] as $status) {
            $this->assertTrue((new api_exception('x', $status))->is_outage(), (string) $status);
        }
        foreach ([400, 401, 403, 404, 429] as $status) {
            $this->assertFalse((new api_exception('x', $status))->is_outage(), (string) $status);
        }
    }

    /**
     * The page of a proxy is an error whatever was asked for. An empty answer is fine where nothing has to be returned.
     */
    public function test_unreadable_answers_to_changes(): void {
        $calls = ['remove_space_permission' => ['ABC', '7'], 'add_space_permission' => ['ABC', 'user', 'a', 'read', 'space'],
            'update_page' => ['1', 'T', 'B', 1], 'create_page' => ['1', 'T', 'B']];
        foreach ($calls as $method => $arguments) {
            $all = fn($body) => (new fake_transport())->on('DELETE /wiki/', new response(200, $body))
                ->on('POST /wiki/', new response(200, $body))->on('PUT /wiki/', new response(200, $body));
            foreach (['', "\n", '{}'] as $body) {
                $this->client($all($body))->$method(...$arguments);
            }
            try {
                $this->client($all('<html>Maintenance</html>'))->$method(...$arguments);
                $this->fail("expected an exception from {$method}");
            } catch (api_exception $e) {
                $this->assertTrue($e->is_outage());
            }
        }
    }

    /**
     * The answer in the message is cut between characters, else it could not be saved.
     */
    public function test_long_answer_stays_valid(): void {
        $fake = (new fake_transport())->on('GET /wiki/', new response(500, 'x' . str_repeat('ä', 600) . "\xff"));
        try {
            $this->client($fake)->ping();
            $this->fail('expected an exception');
        } catch (api_exception $e) {
            $this->assertTrue(mb_check_encoding($e->debuginfo, 'UTF-8'));
        }
    }

    /**
     * Confluence may give fewer groups at a time than asked for. The groups behind the first answer are still found.
     *
     * @dataProvider small_answers_provider
     * @param array $extra What the answer says about its size, besides the groups.
     */
    public function test_groups_in_small_answers(array $extra): void {
        $fake = (new fake_transport())->on('GET /wiki/rest/api/group', function (array $request) use ($extra) {
            parse_str(parse_url($request['url'], PHP_URL_QUERY), $query);
            $results = [];
            for ($i = $query['start']; $i < min(120, $query['start'] + 50); $i++) {
                $results[] = ['name' => "Group $i", 'id' => "id$i"];
            }
            $extra = $query['start'] + 50 < 120 ? $extra : array_diff_key($extra, ['_links' => 1]);
            return new response(200, json_encode(['results' => $results] + $extra));
        });
        $client = $this->client($fake);
        $this->assertSame('id119', $client->find_group_id('Group 119'));
        $this->assertNull($client->find_group_id('Group 120'));
        $this->assertCount(3, $fake->sent('GET'));
    }

    /**
     * How Confluence tells that an answer is not complete.
     *
     * @return array
     */
    public static function small_answers_provider(): array {
        return [
            'by its own limit' => [['limit' => 50]],
            'by the address of the next part' => [['_links' => ['next' => '/rest/api/group?start=50']]],
        ];
    }

    /**
     * Signs that have a meaning in the query language do not get into the search for a person.
     */
    public function test_name_cannot_change_the_search(): void {
        $fake = (new fake_transport())->json('GET /wiki/rest/api/search/user', ['results' => []]);
        $this->client($fake)->find_account_id_by_email('zoe@example.com', 'Zoë "4" Müller\\');
        parse_str(parse_url($fake->requests[0]['url'], PHP_URL_QUERY), $query);
        $this->assertSame('user.fullname ~ "Zoë 4 Müller"', $query['cql']);
    }

    /**
     * Neither the message nor the details of a failure hold the token.
     */
    public function test_failures_do_not_name_the_token(): void {
        $fake = (new fake_transport())->on('GET /wiki/api/v2/spaces', new response(401, '{"message":"bad"}'));
        try {
            $this->client($fake)->ping();
            $this->fail('No failure.');
        } catch (api_exception $e) {
            $all = $e->getMessage() . $e->debuginfo;
            $this->assertStringContainsString('401', $all);
            $this->assertStringNotContainsString('tok', str_replace('API token', '', $all));
            $this->assertStringNotContainsString(base64_encode('bot@acme.test:tok'), $all);
        }
    }
}
