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

use local_confluencebridge\local\permission_planner;

/**
 * Tests for the permission planner.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\permission_planner
 */
final class permission_planner_test extends \basic_testcase {
    /**
     * Build an "actual" row like the API returns.
     *
     * @param string $id Permission id.
     * @param string $type Subject type.
     * @param string $who Identifier.
     * @param string $op Operation.
     * @param string $target Target.
     * @return array
     */
    private function row(string $id, string $type, string $who, string $op = 'read', string $target = 'space'): array {
        return ['id' => $id, 'subjecttype' => $type, 'identifier' => $who, 'operation' => $op, 'target' => $target];
    }

    /**
     * A new subject gets all operations of its level added.
     */
    public function test_adds_missing_permissions(): void {
        $desired = permission_planner::expand('user', 'acc1', 'comment');
        $plan = permission_planner::plan($desired, [], []);
        $this->assertCount(2, $plan['add']);
        $this->assertSame([], $plan['remove']);
        $this->assertSame(0, $plan['keep']);
    }

    /**
     * What already exists is kept, not added twice.
     */
    public function test_existing_permissions_are_kept(): void {
        $desired = permission_planner::expand('user', 'acc1', 'view');
        $actual = [$this->row('p1', 'user', 'acc1')];
        $plan = permission_planner::plan($desired, $actual, []);
        $this->assertSame([], $plan['add']);
        $this->assertSame(1, $plan['keep']);
    }

    /**
     * Permissions we granted and no longer want are removed.
     */
    public function test_removes_managed_permissions_no_longer_wanted(): void {
        $actual = [$this->row('p9', 'user', 'gone')];
        $managed = [$this->row('', 'user', 'gone')];
        $plan = permission_planner::plan([], $actual, $managed);
        $this->assertCount(1, $plan['remove']);
        $this->assertSame('p9', $plan['remove'][0]['id']);
    }

    /**
     * The safety rule: permissions a human set are never removed.
     */
    public function test_never_removes_permissions_it_did_not_grant(): void {
        $actual = [$this->row('p1', 'group', 'confluence-admins', 'administer'), $this->row('p2', 'user', 'human')];
        $plan = permission_planner::plan([], $actual, []);
        $this->assertSame([], $plan['remove']);
    }

    /**
     * A managed grant that someone already removed by hand is not removed again.
     */
    public function test_managed_but_already_gone_is_ignored(): void {
        $managed = [$this->row('', 'user', 'x')];
        $plan = permission_planner::plan([], [], $managed);
        $this->assertSame([], $plan['remove']);
    }

    /**
     * Downgrade: edit to view removes the extra operations only.
     */
    public function test_downgrade_removes_only_the_difference(): void {
        $managed = permission_planner::expand('user', 'acc1', 'edit');
        $actual = [];
        foreach ($managed as $i => $m) {
            $actual[] = $this->row('p' . $i, 'user', 'acc1', $m['operation'], $m['target']);
        }
        $desired = permission_planner::expand('user', 'acc1', 'view');
        $plan = permission_planner::plan($desired, $actual, $managed);
        $this->assertSame([], $plan['add']);
        $this->assertCount(count($managed) - 1, $plan['remove']);
        $this->assertSame(1, $plan['keep']);
    }

    /**
     * Two subjects with the same operation do not clash.
     */
    public function test_keys_are_unique_per_subject(): void {
        $a = permission_planner::key($this->row('1', 'user', 'a'));
        $b = permission_planner::key($this->row('1', 'group', 'a'));
        $this->assertNotEquals($a, $b);
    }
}
