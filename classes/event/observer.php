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

namespace local_confluencebridge\event;

use local_confluencebridge\local\grant_store;
use local_confluencebridge\local\rule_repository;
use local_confluencebridge\task\sync_course;

/**
 * Reacts to Moodle events by queueing a sync. The observers do almost nothing themselves,
 * so a slow Confluence never slows down a Moodle page.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Course or activity changed.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function course_changed(\core\event\base $event): void {
        self::queue_if_relevant((int) $event->courseid);
    }

    /**
     * Course deleted: take back the permissions and forget our rows. The Confluence space is never deleted automatically.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function course_deleted(\core\event\base $event): void {
        global $DB;
        grant_store::release((int) $event->courseid);
        $links = $DB->get_fieldset_select('local_confluencebridge_link', 'id', 'courseid = ?', [$event->courseid]);
        foreach ($links as $linkid) {
            $DB->delete_records('local_confluencebridge_page', ['linkid' => $linkid]);
        }
        $DB->delete_records('local_confluencebridge_link', ['courseid' => $event->courseid]);
    }

    /**
     * Enrolment or role changed.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function people_changed(\core\event\base $event): void {
        self::queue_if_relevant((int) $event->courseid);
    }

    /**
     * Queue a sync when a rule applies and the course is linked or auto-created. Nothing is created for hidden courses.
     *
     * @param int $courseid Course id.
     * @return void
     */
    private static function queue_if_relevant(int $courseid): void {
        global $DB;
        if ($courseid <= SITEID) {
            return;
        }
        $course = $DB->get_record('course', ['id' => $courseid], 'id, category, visible');
        if (!$course) {
            return;
        }
        $rule = rule_repository::for_course($course);
        if (!$rule) {
            // The course may have left the scope of a rule that gave permissions.
            if (grant_store::count_unwanted($courseid)) {
                sync_course::queue($courseid);
            }
            return;
        }
        $create = !empty($rule['autocreate']) && $course->visible;
        if ($create || $DB->record_exists('local_confluencebridge_link', ['courseid' => $courseid])) {
            sync_course::queue($courseid);
        }
    }
}
