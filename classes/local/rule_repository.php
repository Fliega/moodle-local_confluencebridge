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
 * Loads rules and finds the one that applies to a course.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_repository {
    /**
     * All rules as arrays, with JSON columns decoded.
     *
     * @return array
     */
    public static function all(): array {
        global $DB;
        $rules = [];
        foreach ($DB->get_records('local_confluencebridge_rule', null, 'id ASC') as $record) {
            $rule = (array) $record;
            $rule['publish'] = json_decode((string) $record->publishoptions, true) ?: [];
            $rule['roles'] = json_decode((string) $record->rolemap, true) ?: [];
            $rule['allowed'] = array_values(array_filter(array_map('trim', explode(',', (string) $record->allowedspaces))));
            $rules[] = $rule;
        }
        return $rules;
    }

    /**
     * The rule that applies to a course.
     *
     * @param \stdClass $course Course record.
     * @return array|null
     */
    public static function for_course(\stdClass $course): ?array {
        $path = [];
        $category = \core_course_category::get($course->category, IGNORE_MISSING, true);
        if ($category) {
            // The parents come top-level first, the course's own category goes last.
            $path = array_map('intval', array_merge($category->get_parents(), [$category->id]));
        }
        return rule_matcher::best(self::all(), (int) $course->id, $path);
    }
}
