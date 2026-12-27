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

use local_confluencebridge\local\grant_store;
use local_confluencebridge\local\waiting_tasks;

/**
 * Ad hoc task: remove permissions from Confluence that belong to a deleted course, a former rule or a former space.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class revoke_access extends \core\task\adhoc_task {
    /** @var int After so many runs in a row, the rest waits for the nightly task. */
    private const MAX_ATTEMPTS = 50;

    /**
     * Queue the task, once. If one is already waiting nothing is added, also when it waits for the end of a request limit. One
     * that is running does not count, because it may have read the list before.
     *
     * @return void
     */
    public static function queue(): void {
        if (!waiting_tasks::exist(self::class)) {
            \core\task\manager::queue_adhoc_task(new self());
        }
    }

    #[\Override]
    public function execute() {
        $attempt = (int) ($this->get_custom_data()->attempt ?? 0) + 1;
        $wait = grant_store::revoke_released();
        if ($wait && $attempt <= self::MAX_ATTEMPTS && !waiting_tasks::exist(self::class)) {
            $task = new self();
            $task->set_custom_data(['attempt' => $attempt]);
            $task->set_next_run_time(time() + $wait);
            \core\task\manager::queue_adhoc_task($task);
        }
    }
}
