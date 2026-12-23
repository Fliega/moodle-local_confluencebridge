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

/**
 * Tests that events queue syncs only when they should.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\event\observer
 */
final class observer_test extends \advanced_testcase {
    /**
     * Add a system rule.
     *
     * @param int $autocreate Auto-create flag.
     */
    private function make_rule(int $autocreate): void {
        global $DB;
        $now = time();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'A', 'siteurl' => 'https://a.atlassian.net', 'authtype' => 'apitoken', 'email' => 'x@y.test', 'secret' => '',
            'cloudid' => '', 'issuerid' => null, 'enabled' => 1, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('local_confluencebridge_rule', (object) [
            'siteid' => $siteid, 'name' => 'r', 'scopetype' => 0, 'scopeid' => 0, 'enabled' => 1, 'priority' => 0,
            'linkmode' => 'ownspace', 'autocreate' => $autocreate, 'permmode' => 'none', 'timecreated' => $now,
            'timemodified' => $now]);
    }

    /**
     * Count queued sync tasks.
     *
     * @return int
     */
    private function queued(): int {
        return count(\core\task\manager::get_adhoc_tasks(\local_confluencebridge\task\sync_course::class));
    }

    /**
     * An auto-create rule queues a sync for a new course.
     */
    public function test_new_course_with_autocreate_rule_is_queued(): void {
        $this->resetAfterTest();
        $this->make_rule(1);
        $this->getDataGenerator()->create_course();
        $this->assertSame(1, $this->queued());
    }

    /**
     * Nothing is created for a hidden course.
     */
    public function test_hidden_course_with_autocreate_rule_is_ignored(): void {
        $this->resetAfterTest();
        $this->make_rule(1);
        $this->getDataGenerator()->create_course(['visible' => 0]);
        $this->assertSame(0, $this->queued());
    }

    /**
     * A course that no rule covers any more is synced once more, to take back its permissions.
     */
    public function test_course_without_rule_gives_up_permissions(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $DB->insert_record('local_confluencebridge_grant', (object) [
            'linkid' => 1, 'courseid' => $course->id, 'siteid' => 1, 'spacekey' => 'OLD', 'subjecttype' => 'user',
            'identifier' => 'acc-1', 'operation' => 'read', 'target' => 'space', 'timecreated' => time()]);
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->assertSame(1, $this->queued());
    }

    /**
     * Without auto-create a new course is left alone.
     */
    public function test_new_course_without_autocreate_is_ignored(): void {
        $this->resetAfterTest();
        $this->make_rule(0);
        $this->getDataGenerator()->create_course();
        $this->assertSame(0, $this->queued());
    }

    /**
     * Without any rule nothing is queued.
     */
    public function test_no_rule_no_task(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_course();
        $this->assertSame(0, $this->queued());
    }

    /**
     * Several changes in a row queue only one task per course.
     */
    public function test_changes_are_deduplicated(): void {
        $this->resetAfterTest();
        $this->make_rule(1);
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $this->assertSame(1, $this->queued());
    }

    /**
     * Deleting a course removes our rows but leaves Confluence alone.
     */
    public function test_course_deleted_cleans_up(): void {
        global $DB;
        $this->resetAfterTest();
        $this->make_rule(0);
        $course = $this->getDataGenerator()->create_course();
        $siteid = $DB->get_field('local_confluencebridge_site', 'id', []);
        $DB->insert_record('local_confluencebridge_link', (object) [
            'courseid' => $course->id, 'siteid' => $siteid, 'lastsync' => 0, 'laststatus' => 'ok', 'timecreated' => 1,
            'timemodified' => 1]);
        delete_course($course, false);
        $this->assertSame(0, $DB->count_records('local_confluencebridge_link'));
    }
}
