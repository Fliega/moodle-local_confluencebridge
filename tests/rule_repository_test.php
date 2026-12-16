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

use local_confluencebridge\local\rule_repository;

/**
 * Tests rule lookup against real course categories.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\rule_repository
 */
final class rule_repository_test extends \advanced_testcase {
    /**
     * Insert a rule.
     *
     * @param string $name Name.
     * @param int $scope Scope type.
     * @param int $scopeid Scope id.
     * @return int
     */
    private function rule(string $name, int $scope, int $scopeid = 0): int {
        global $DB;
        $now = time();
        $siteid = $DB->get_field('local_confluencebridge_site', 'id', [], IGNORE_MULTIPLE);
        if (!$siteid) {
            $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
                'name' => 'A', 'siteurl' => 'https://a.atlassian.net', 'authtype' => 'apitoken', 'email' => 'x@y.test',
                'secret' => '', 'cloudid' => '', 'issuerid' => null, 'enabled' => 1, 'timecreated' => $now,
                'timemodified' => $now]);
        }
        return $DB->insert_record('local_confluencebridge_rule', (object) [
            'siteid' => $siteid, 'name' => $name, 'scopetype' => $scope, 'scopeid' => $scopeid, 'enabled' => 1, 'priority' => 0,
            'linkmode' => 'ownspace', 'autocreate' => 0, 'permmode' => 'none', 'publishoptions' => '{"activities":true}',
            'rolemap' => '[]', 'allowedspaces' => 'A, B', 'timecreated' => $now, 'timemodified' => $now]);
    }

    /**
     * A rule on a parent category covers courses in its sub-categories; a course rule wins over it.
     */
    public function test_category_inheritance_and_course_override(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $parent = $gen->create_category();
        $child = $gen->create_category(['parent' => $parent->id]);
        $other = $gen->create_category();
        $deep = $gen->create_course(['category' => $child->id]);
        $outside = $gen->create_course(['category' => $other->id]);

        $siterule = $this->rule('site', 0);
        $catrule = $this->rule('cat', 1, $parent->id);
        $this->assertSame($catrule, (int) rule_repository::for_course($deep)['id']);
        $this->assertSame($siterule, (int) rule_repository::for_course($outside)['id']);

        $courserule = $this->rule('course', 2, $deep->id);
        $this->assertSame($courserule, (int) rule_repository::for_course($deep)['id']);
    }

    /**
     * JSON columns come back decoded and allowed spaces as a clean list.
     */
    public function test_decoding(): void {
        $this->resetAfterTest();
        $this->rule('site', 0);
        $rule = rule_repository::all()[0];
        $this->assertSame(['activities' => true], $rule['publish']);
        $this->assertSame(['A', 'B'], $rule['allowed']);
    }
}
