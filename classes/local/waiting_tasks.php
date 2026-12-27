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
 * Tells whether an ad hoc task is still going to run.
 *
 * The check of Moodle itself also counts tasks that are running, and in Moodle 4.5 those that failed for good. They stay in
 * the table for weeks.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class waiting_tasks {
    /**
     * Whether a task is waiting that has not started yet and has attempts left.
     *
     * @param string $class Class of the task.
     * @param string $data Beginning of its data, empty for any.
     * @param int|null $userid Only of this user.
     * @return bool
     */
    public static function exist(string $class, string $data = '', ?int $userid = null): bool {
        global $DB;
        $select = 'classname = :classname AND timestarted IS NULL AND (attemptsavailable > 0 OR attemptsavailable IS NULL)';
        $params = ['classname' => '\\' . $class];
        if ($data !== '') {
            $select .= ' AND ' . $DB->sql_like('customdata', ':data');
            $params['data'] = $DB->sql_like_escape($data) . '%';
        }
        if ($userid) {
            $select .= ' AND userid = :userid';
            $params['userid'] = $userid;
        }
        return $DB->record_exists_select('task_adhoc', $select, $params);
    }
}
