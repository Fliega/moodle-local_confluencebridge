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
     * Queue a sync for a course, once. If one is already waiting nothing is added.
     *
     * @param int $courseid Course id.
     * @param int|null $userid User who asked for it.
     * @return void
     */
    public static function queue(int $courseid, ?int $userid = null): void {
        $task = new self();
        $task->set_custom_data(['courseid' => $courseid]);
        if ($userid) {
            $task->set_userid($userid);
        }
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        $result = sync_manager::run((int) $data->courseid, $this->get_userid(), (int) ($data->after ?? 0));
        $attempt = (int) ($data->attempt ?? 0) + 1;
        if (!empty($result['again']) && $attempt <= self::MAX_ATTEMPTS) {
            $task = new self();
            $task->set_custom_data(['courseid' => $data->courseid, 'after' => $result['again']['after'], 'attempt' => $attempt]);
            $task->set_userid($this->get_userid());
            $task->set_next_run_time(time() + $result['again']['delay']);
            \core\task\manager::queue_adhoc_task($task);
        }
        mtrace('local_confluencebridge course ' . $data->courseid . ': ' . $result['status'] . ' - ' .
            implode(' | ', $result['messages']));
    }
}
