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
use local_confluencebridge\local\grant_store;
use local_confluencebridge\local\permission_planner;
use local_confluencebridge\local\site_repository;
use local_confluencebridge\task\revoke_access;
use local_confluencebridge\task\sync_all;
use local_confluencebridge\task\sync_course;

/**
 * People join and leave while Confluence fails at random. The goal: whoever left loses access, whoever belongs keeps it.
 *
 * The number of rounds can be raised for a long trial: CONFLUENCEBRIDGE_ROUNDS=2000 vendor/bin/phpunit --filter random_failures
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\sync_manager
 * @covers     \local_confluencebridge\local\grant_store
 * @covers     \local_confluencebridge\local\outage_guard
 * @covers     \local_confluencebridge\task\sync_course
 * @covers     \local_confluencebridge\task\revoke_access
 */
final class random_failures_test extends \advanced_testcase {
    /** @var array[] Permissions in the simulated Confluence: space => key => id. */
    private array $spaces = ['TEAM' => [], 'LAB' => []];
    /** @var int Last permission id. */
    private int $lastid = 0;
    /** @var string[] Account ids by e-mail address in Confluence. */
    private array $accounts = [];
    /** @var int So many of 100 requests fail. */
    private int $failing = 0;
    /** @var int Number of failures. */
    private int $failures = 0;

    #[\Override]
    protected function tearDown(): void {
        site_repository::set_transport(null);
        parent::tearDown();
    }

    /**
     * Carries out a request and returns what arrives.
     *
     * @param array $request
     * @return response
     */
    private function answer(array $request): response {
        if (mt_rand(1, 100) > $this->failing) {
            return $this->carry_out($request);
        }
        $this->failures++;
        if (mt_rand(0, 1)) {
            // The request reaches Confluence, only the answer gets lost.
            $this->carry_out($request);
            $status = [0, 200, 500, 502][mt_rand(0, 3)];
        } else {
            $status = [0, 200, 401, 403, 404, 429, 500, 503][mt_rand(0, 7)];
        }
        return new response($status, $status === 200 ? '<html>Down for maintenance</html>' : '');
    }

    /**
     * The simulated Confluence.
     *
     * @param array $request
     * @return response
     */
    private function carry_out(array $request): response {
        $path = parse_url($request['url'], PHP_URL_PATH);
        parse_str((string) parse_url($request['url'], PHP_URL_QUERY), $query);
        $json = fn(array $data) => new response(200, json_encode($data));
        if ($path === '/wiki/api/v2/spaces') {
            return $json(['results' => [['id' => strlen($query['keys']), 'key' => $query['keys']]]]);
        }
        if ($path === '/wiki/rest/api/search/user') {
            $hits = [];
            foreach ($this->accounts as $email => $accountid) {
                $hits[] = ['user' => ['email' => $email, 'accountId' => $accountid]];
            }
            return $json(['results' => $hits]);
        }
        $parts = explode('/', $path);
        $space = &$this->spaces[$parts[5]];
        if ($request['method'] === 'GET') {
            $permissions = [];
            foreach ($space as $key => $id) {
                [$type, $who, $operation, $target] = explode('|', $key);
                $permissions[] = ['id' => $id, 'subjects' => [$type => ['results' => [['accountId' => $who]]]],
                    'operation' => ['operation' => $operation, 'targetType' => $target]];
            }
            return $json(['permissions' => $permissions]);
        }
        if ($request['method'] === 'POST') {
            $in = json_decode($request['body'], true);
            $key = implode('|', [$in['subject']['type'], $in['subject']['identifier'], $in['operation']['key'],
                $in['operation']['target']]);
            $space[$key] ??= (string) ++$this->lastid;
            return $json(['id' => 1]);
        }
        $space = array_diff($space, [$parts[7]]);
        return new response(204, '');
    }

    /**
     * Runs everything that waits, whatever its time.
     */
    private function cron(): void {
        global $DB;
        for ($i = 0; $i < 10 && $tasks = $DB->get_records('task_adhoc', null, 'id'); $i++) {
            foreach ($tasks as $record) {
                $task = \core\task\manager::adhoc_task_from_record($record);
                $DB->delete_records('task_adhoc', ['id' => $record->id]);
                if ($task instanceof sync_course || $task instanceof revoke_access) {
                    $task->execute();
                }
            }
        }
    }

    /**
     * People in each course as "course|account" => true.
     *
     * @param array $members User ids by course id.
     * @param array $accountids Account ids by user id.
     * @return array
     */
    private static function entitled(array $members, array $accountids): array {
        $entitled = [];
        foreach ($members as $courseid => $people) {
            foreach (array_keys($people) as $userid) {
                foreach (permission_planner::expand('user', $accountids[$userid], 'comment') as $row) {
                    $entitled[$courseid . '|' . permission_planner::key($row)] = true;
                }
            }
        }
        return $entitled;
    }

    /**
     * Permissions that a course has recorded for its present people: space => "course|permission" => permission.
     *
     * @param array $members User ids by course id.
     * @param array $keys Space keys by course id.
     * @param array $accountids Account ids by user id.
     * @return array
     */
    private function held(array $members, array $keys, array $accountids): array {
        global $DB;
        $held = ['TEAM' => [], 'LAB' => []];
        $entitled = self::entitled($members, $accountids);
        $rows = $DB->get_records_sql('SELECT g.*, l.courseid
                                        FROM {local_confluencebridge_grant} g
                                        JOIN {local_confluencebridge_link} l ON l.id = g.linkid
                                       WHERE g.timereleased = 0');
        foreach ($rows as $row) {
            $key = permission_planner::key((array) $row);
            if (isset($entitled[$row->courseid . '|' . $key])) {
                $held[$keys[$row->courseid]][$row->courseid . '|' . $key] = ['key' => $key];
            }
        }
        return $held;
    }

    /**
     * Permissions that should exist now: space => keys.
     *
     * @param array $members User ids by course id.
     * @param array $keys Space keys by course id.
     * @param array $accountids Account ids by user id.
     * @return array
     */
    private static function expected(array $members, array $keys, array $accountids): array {
        $expected = ['TEAM' => ['user|human|read|space'], 'LAB' => []];
        foreach ($members as $courseid => $people) {
            foreach (array_keys($people) as $userid) {
                foreach (permission_planner::expand('user', $accountids[$userid], 'comment') as $row) {
                    $expected[$keys[$courseid]][] = permission_planner::key($row);
                }
            }
        }
        return array_map(static function (array $list): array {
            $list = array_values(array_unique($list));
            sort($list);
            return $list;
        }, $expected);
    }

    /**
     * Beginnings of the random numbers and the share of requests that fail.
     *
     * @return array[]
     */
    public static function seeds(): array {
        return ['few failures' => [1, 5], 'some' => [2, 20], 'many' => [3, 45], 'most' => [4, 70]];
    }

    /**
     * After every round nobody has lost access without leaving, and Moodle knows every permission it gave.
     * At the end, without failures, exactly the right permissions exist.
     *
     * @dataProvider seeds
     * @param int $seed Beginning of the random numbers.
     * @param int $failing So many of 100 requests fail.
     */
    public function test_random_failures(int $seed, int $failing): void {
        global $DB;
        $this->resetAfterTest();
        require_once(__DIR__ . '/fixtures/fake_transport.php');
        $fake = new fake_transport();
        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $fake->on("$method /wiki/", fn(array $request) => $this->answer($request));
        }
        site_repository::set_transport($fake);
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) ['name' => 'Test',
            'siteurl' => 'https://confluence.test', 'authtype' => 'apitoken', 'email' => 'bot@confluence.test',
            'secret' => '', 'cloudid' => '', 'enabled' => 1,
            'timecreated' => 0, 'timemodified' => 0]);
        $generator = $this->getDataGenerator();
        $keys = $members = $accountids = [];
        // Two courses share a space.
        foreach (['TEAM', 'TEAM', 'LAB'] as $i => $key) {
            $course = $generator->create_course();
            $keys[$course->id] = $key;
            $members[$course->id] = [];
            $DB->insert_record('local_confluencebridge_rule', (object) ['siteid' => $siteid, 'name' => 'R' . $i, 'scopetype' => 2,
                'scopeid' => $course->id, 'enabled' => 1, 'priority' => 0, 'linkmode' => 'existing', 'spacekeytemplate' => '',
                'spacenametemplate' => '', 'sharedspacekey' => $key, 'parentpageid' => '', 'pagetitletemplate' => '',
                'autocreate' => 1, 'publishoptions' => '{}', 'permmode' => 'users', 'allowedspaces' => '', 'timecreated' => 0,
                'rolemap' => '[{"role":"student","level":"comment","group":""}]', 'timemodified' => 0]);
        }
        for ($i = 0; $i < 12; $i++) {
            $user = $generator->create_user(['email' => "p$i@acme.test"]);
            $accountids[$user->id] = 'account' . $i;
            $this->accounts["p$i@acme.test"] = 'account' . $i;
        }
        $this->spaces['TEAM']['user|human|read|space'] = '0';
        $this->expectOutputRegex('/course/');
        $manual = enrol_get_plugin('manual');
        $rounds = (int) (getenv('CONFLUENCEBRIDGE_ROUNDS') ?: 40);
        mt_srand($seed);
        $this->failing = $failing;
        for ($round = 1; $round <= $rounds; $round++) {
            $before = $this->spaces;
            $held = $this->held($members, $keys, $accountids);
            for ($i = mt_rand(1, 4); $i > 0; $i--) {
                $courseid = array_rand($members);
                $userid = array_rand($accountids);
                $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'manual'], '*', MUST_EXIST);
                if (!mt_rand(0, 5)) {
                    // The person has a new address, also in Confluence.
                    $address = "p$userid.$round.$i@acme.test";
                    $DB->set_field('user', 'email', $address, ['id' => $userid]);
                    $this->accounts = array_diff($this->accounts, [$accountids[$userid]]) + [$address => $accountids[$userid]];
                } else if (isset($members[$courseid][$userid])) {
                    $manual->unenrol_user($instance, $userid);
                    unset($members[$courseid][$userid]);
                } else {
                    $generator->enrol_user($userid, $courseid, 'student');
                    $members[$courseid][$userid] = true;
                }
            }
            if ($round === intdiv($rounds, 2)) {
                $gone = array_key_first($members);
                delete_course($gone, false);
                unset($members[$gone]);
            }
            $this->cron();
            if (!mt_rand(0, 4)) {
                (new sync_all())->execute();
                $this->cron();
            }
            $entitled = self::entitled($members, $accountids);
            foreach ($this->spaces as $space => $permissions) {
                // What a course had recorded for people who were in it before and still are.
                $stay = array_column(array_intersect_key($held[$space], $entitled), 'key');
                $stay = array_intersect($stay, array_keys($before[$space]));
                $this->assertSame([], array_values(array_diff($stay, array_keys($permissions))), "Round $round: lost in $space");
                $known = grant_store::given($siteid, $space) + ['user|human|read|space' => true];
                $this->assertSame([], array_diff_key($permissions, $known), "Round $round: not recorded in $space");
            }
        }
        $this->assertGreaterThan(0, $this->failures);
        $this->failing = 0;
        // Records of requests that never arrived are kept for an hour.
        $DB->set_field('local_confluencebridge_grant', 'timecreated', time() - DAYSECS);
        (new sync_all())->execute();
        $this->cron();
        $found = array_map(static function (array $permissions): array {
            $list = array_keys($permissions);
            sort($list);
            return $list;
        }, $this->spaces);
        $this->assertSame(self::expected($members, $keys, $accountids), $found);
        $this->assertFalse(grant_store::has_released());
        $this->assertSameSize($found['LAB'], grant_store::given($siteid, 'LAB'));
        // One permission of this space was given by hand.
        $this->assertCount(count($found['TEAM']) - 1, grant_store::given($siteid, 'TEAM'));
    }
}
