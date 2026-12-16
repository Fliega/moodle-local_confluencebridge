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

namespace local_confluencebridge\task;

use local_confluencebridge\local\rule_repository;

/**
 * Nightly task: queue a sync for every course that has a link or whose rule says "auto create".
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_all extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_syncall', 'local_confluencebridge');
    }

    #[\Override]
    public function execute() {
        global $DB;
        $linked = $DB->get_fieldset_select('local_confluencebridge_link', 'DISTINCT courseid', '1 = 1');
        $linked = array_flip($linked);
        $queued = 0;
        foreach ($DB->get_recordset('course', ['visible' => 1], 'id', 'id, category') as $course) {
            if ($course->id == SITEID) {
                continue;
            }
            $rule = rule_repository::for_course($course);
            if ($rule && (isset($linked[$course->id]) || !empty($rule['autocreate']))) {
                sync_course::queue((int) $course->id);
                $queued++;
            }
        }
        mtrace("local_confluencebridge: queued {$queued} course sync(s).");
    }
}
