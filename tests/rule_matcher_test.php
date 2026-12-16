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

use local_confluencebridge\local\rule_matcher;

/**
 * Tests for rule selection.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\rule_matcher
 */
final class rule_matcher_test extends \basic_testcase {
    /**
     * Shortcut to make a rule.
     *
     * @param int $id Rule id.
     * @param int $scope Scope type.
     * @param int $scopeid Scope id.
     * @param int $priority Priority.
     * @param bool $enabled Enabled.
     * @return array
     */
    private function rule(int $id, int $scope, int $scopeid = 0, int $priority = 0, bool $enabled = true): array {
        return ['id' => $id, 'scopetype' => $scope, 'scopeid' => $scopeid, 'priority' => $priority, 'enabled' => $enabled];
    }

    /**
     * Course beats category beats site.
     */
    public function test_most_specific_scope_wins(): void {
        $rules = [
            $this->rule(1, rule_matcher::SCOPE_SYSTEM),
            $this->rule(2, rule_matcher::SCOPE_CATEGORY, 10),
            $this->rule(3, rule_matcher::SCOPE_COURSE, 99),
        ];
        $this->assertSame(3, rule_matcher::best($rules, 99, [5, 10])['id']);
        $this->assertSame(2, rule_matcher::best($rules, 98, [5, 10])['id']);
        $this->assertSame(1, rule_matcher::best($rules, 98, [5, 11])['id']);
    }

    /**
     * A deeper category beats a higher one.
     */
    public function test_deeper_category_wins(): void {
        $rules = [$this->rule(1, rule_matcher::SCOPE_CATEGORY, 5), $this->rule(2, rule_matcher::SCOPE_CATEGORY, 10)];
        $this->assertSame(2, rule_matcher::best($rules, 1, [5, 10])['id']);
    }

    /**
     * Disabled rules are skipped.
     */
    public function test_disabled_rules_are_ignored(): void {
        $rules = [$this->rule(1, rule_matcher::SCOPE_COURSE, 7, 0, false), $this->rule(2, rule_matcher::SCOPE_SYSTEM)];
        $this->assertSame(2, rule_matcher::best($rules, 7, [])['id']);
    }

    /**
     * No rule, no result.
     */
    public function test_null_when_nothing_matches(): void {
        $this->assertNull(rule_matcher::best([], 1, []));
        $this->assertNull(rule_matcher::best([$this->rule(1, rule_matcher::SCOPE_COURSE, 2)], 1, []));
        $this->assertNull(rule_matcher::best([$this->rule(1, rule_matcher::SCOPE_CATEGORY, 2)], 1, [3]));
    }

    /**
     * Same specificity: priority decides, then the lower id.
     */
    public function test_priority_then_id_break_ties(): void {
        $rules = [
            $this->rule(1, rule_matcher::SCOPE_SYSTEM, 0, 0),
            $this->rule(2, rule_matcher::SCOPE_SYSTEM, 0, 5),
            $this->rule(3, rule_matcher::SCOPE_SYSTEM, 0, 5),
        ];
        $this->assertSame(2, rule_matcher::best($rules, 1, [])['id']);
    }

    /**
     * Category ids are compared as numbers, not as text.
     */
    public function test_category_path_can_hold_strings(): void {
        $rules = [$this->rule(1, rule_matcher::SCOPE_CATEGORY, 10)];
        $this->assertSame(1, rule_matcher::best($rules, 1, ['10'])['id']);
    }
}
