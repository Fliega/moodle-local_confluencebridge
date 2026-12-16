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

namespace local_confluencebridge\local;

/**
 * Chooses which rule applies to a course. The most specific scope wins.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_matcher {
    /** @var int Rule applies to the whole site. */
    public const SCOPE_SYSTEM = 0;
    /** @var int Rule applies to a category and everything below it. */
    public const SCOPE_CATEGORY = 1;
    /** @var int Rule applies to one course. */
    public const SCOPE_COURSE = 2;

    /**
     * Find the best matching rule.
     *
     * Order: course rule, then the deepest matching category, then the site rule.
     * Inside the same specificity a higher priority wins, then the lower id.
     *
     * @param array $rules Rules as arrays with id, scopetype, scopeid, enabled and priority.
     * @param int $courseid Course id.
     * @param int[] $categorypath Category ids from the top category down to the course's own category.
     * @return array|null The rule or null when none applies.
     */
    public static function best(array $rules, int $courseid, array $categorypath): ?array {
        $candidates = [];
        foreach ($rules as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }
            $rank = self::rank($rule, $courseid, $categorypath);
            if ($rank !== null) {
                $candidates[] = [$rank, (int) ($rule['priority'] ?? 0), (int) $rule['id'], $rule];
            }
        }
        if (!$candidates) {
            return null;
        }
        usort($candidates, function (array $a, array $b): int {
            return [$b[0], $b[1], $a[2]] <=> [$a[0], $a[1], $b[2]];
        });
        return $candidates[0][3];
    }

    /**
     * Specificity of a rule for a course.
     *
     * @param array $rule The rule.
     * @param int $courseid Course id.
     * @param int[] $categorypath Category path, top first.
     * @return int|null Null when the rule does not apply.
     */
    private static function rank(array $rule, int $courseid, array $categorypath): ?int {
        $scope = (int) $rule['scopetype'];
        if ($scope === self::SCOPE_COURSE) {
            return (int) $rule['scopeid'] === $courseid ? 1000 : null;
        }
        if ($scope === self::SCOPE_CATEGORY) {
            $position = array_search((int) $rule['scopeid'], array_map('intval', $categorypath), true);
            return $position === false ? null : 100 + (int) $position;
        }
        return $scope === self::SCOPE_SYSTEM ? 0 : null;
    }
}
