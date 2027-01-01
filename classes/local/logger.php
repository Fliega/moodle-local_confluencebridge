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
 * Writes the activity log that admins read on the "Activity log" page.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class logger {
    /** @var string Everything went as planned. */
    public const OK = 'ok';
    /** @var string Worked, but something deserves attention. */
    public const WARNING = 'warning';
    /** @var string The action failed. */
    public const ERROR = 'error';
    /** @var string Dry run: nothing was changed. */
    public const DRYRUN = 'dryrun';

    /**
     * The word people read for a status or an action. Unknown ones, for example of an earlier version, are shown as stored.
     *
     * @param string $kind 'status' or 'action'.
     * @param string $value Stored value.
     * @return string
     */
    public static function label(string $kind, string $value): string {
        $key = $kind . '_' . $value;
        return get_string_manager()->string_exists($key, 'local_confluencebridge')
            ? get_string($key, 'local_confluencebridge') : $value;
    }

    /**
     * Add a log row.
     *
     * @param string $action Short action name such as publish or permissions.
     * @param string $status One of the status constants.
     * @param string $message Human readable message.
     * @param int|null $courseid Course id.
     * @param int|null $siteid Site id.
     * @param int|null $userid User who caused it.
     * @return void
     */
    public static function log(
        string $action,
        string $status,
        string $message,
        ?int $courseid = null,
        ?int $siteid = null,
        ?int $userid = null
    ): void {
        global $DB;
        $DB->insert_record('local_confluencebridge_log', (object) [
            'siteid' => $siteid,
            'courseid' => $courseid,
            'userid' => $userid,
            'action' => substr($action, 0, 50),
            'status' => $status,
            'message' => \core_text::substr(fix_utf8($message), 0, 4000),
            'timecreated' => time(),
        ]);
    }

    /**
     * Take account ids out of the messages. Failures name the account a permission was meant for.
     *
     * @param string[] $accountids Account ids.
     * @return void
     */
    public static function forget_accounts(array $accountids): void {
        global $DB;
        $select = $DB->sql_like('message', ':id');
        foreach (array_unique(array_filter($accountids)) as $accountid) {
            $rows = $DB->get_records_select(
                'local_confluencebridge_log',
                $select,
                ['id' => '%' . $DB->sql_like_escape($accountid) . '%'],
                '',
                'id, message'
            );
            foreach ($rows as $row) {
                $row->message = str_replace($accountid, '-', $row->message);
                $DB->update_record('local_confluencebridge_log', $row);
            }
        }
    }

    /**
     * Delete log rows older than the configured lifetime.
     *
     * @param int $days Days to keep.
     * @return void
     */
    public static function purge(int $days): void {
        global $DB;
        $DB->delete_records_select('local_confluencebridge_log', 'timecreated < :t', ['t' => time() - $days * DAYSECS]);
    }
}
