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

use local_confluencebridge\local\sync_manager;

/**
 * Ad hoc task: sync one course. Queued by events, the nightly task and the "Sync now" button.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_course extends \core\task\adhoc_task {
    /** @var int After so many runs in a row, the rest waits for the nightly task. */
    private const MAX_ATTEMPTS = 50;

    /**
     * Queue a sync for a course, once. If one is already waiting nothing is added. One that is running does not count, because
     * it may have read the people before the change.
     *
     * @param int $courseid Course id.
     * @param int|null $userid User who asked for it.
     * @return void
     */
    public static function queue(int $courseid, ?int $userid = null): void {
        if (self::is_waiting(json_encode(['courseid' => $courseid]), $userid)) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid]);
        if ($userid) {
            $task->set_userid($userid);
        }
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Whether a task is waiting that has not started yet. One that failed for good stays in the table and does not count.
     *
     * @param string $data Beginning of its data.
     * @param int|null $userid Only of this user.
     * @return bool
     */
    private static function is_waiting(string $data, ?int $userid = null): bool {
        global $DB;
        $select = 'classname = :classname AND timestarted IS NULL AND (attemptsavailable > 0 OR attemptsavailable IS NULL) AND '
            . $DB->sql_like('customdata', ':data');
        $params = ['classname' => '\\' . self::class, 'data' => $DB->sql_like_escape($data) . '%'];
        if ($userid) {
            $select .= ' AND userid = :userid';
            $params['userid'] = $userid;
        }
        return $DB->record_exists_select('task_adhoc', $select, $params);
    }

    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        $courseid = (int) $data->courseid;
        $after = (int) ($data->after ?? 0);
        $attempt = (int) ($data->attempt ?? 0);
        $lock = \core\lock\lock_config::get_lock_factory('local_confluencebridge')->get_lock('sync_' . $courseid, 0, HOURSECS);
        if (!$lock) {
            mtrace('local_confluencebridge course ' . $courseid . ': another sync is running, this one follows in a minute.');
            $this->follow($courseid, $after, $attempt, MINSECS);
            return;
        }
        try {
            $result = sync_manager::run($courseid, $this->get_userid(), $after);
        } finally {
            $lock->release();
        }
        if (!empty($result['again']) && $attempt < self::MAX_ATTEMPTS) {
            $this->follow($courseid, $result['again']['after'], $attempt + 1, $result['again']['delay']);
        }
        mtrace('local_confluencebridge course ' . $courseid . ': ' . $result['status'] . ' - ' .
            implode(' | ', $result['messages']));
    }

    /**
     * Queue the run that goes on with this one, unless one is waiting already.
     *
     * @param int $courseid Course id.
     * @param int $after Look up accounts of people after this user id.
     * @param int $attempt Runs so far.
     * @param int $delay Seconds.
     * @return void
     */
    private function follow(int $courseid, int $after, int $attempt, int $delay): void {
        if (self::is_waiting(substr(json_encode(['courseid' => $courseid, 'after' => 0]), 0, -2))) {
            return;
        }
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid, 'after' => $after, 'attempt' => $attempt]);
        $task->set_userid($this->get_userid());
        $task->set_next_run_time(time() + $delay);
        \core\task\manager::queue_adhoc_task($task);
    }
}
