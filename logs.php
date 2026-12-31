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

/**
 * Activity log.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_confluencebridge\local\logger;

admin_externalpage_setup('local_confluencebridge_logs');

$status = optional_param('status', '', PARAM_ALPHA);
$url = new moodle_url('/local/confluencebridge/logs.php');
$output = $PAGE->get_renderer('core');

$where = $status !== '' ? 'status = :status' : '1 = 1';
$rows = $DB->get_records_select('local_confluencebridge_log', $where, ['status' => $status], 'id DESC', '*', 0, 200);

// The log keeps numbers. A course that was deleted since has only its number.
$courses = $DB->get_records_list('course', 'id', array_unique(array_column($rows, 'courseid')), '', 'id, fullname');

$table = new html_table();
$table->head = [get_string('time'), get_string('status'), get_string('course'), get_string('action'),
    get_string('message', 'local_confluencebridge')];
foreach ($rows as $row) {
    $course = $row->courseid ? html_writer::link(
        new moodle_url('/local/confluencebridge/course.php', ['id' => $row->courseid]),
        isset($courses[$row->courseid])
            ? format_string($courses[$row->courseid]->fullname, true, ['context' => context_course::instance($row->courseid)])
            : (string) $row->courseid
    ) : '';
    $table->data[] = [userdate($row->timecreated), s(logger::label('status', $row->status)), $course,
        s(logger::label('action', $row->action)), s($row->message)];
}

echo $output->header();
echo $output->heading(get_string('page_logs', 'local_confluencebridge'));
$links = [];
$filters = ['' => get_string('all')];
foreach ([logger::OK, logger::WARNING, logger::ERROR, logger::DRYRUN] as $key) {
    $filters[$key] = logger::label('status', $key);
}
foreach ($filters as $key => $label) {
    $links[] = html_writer::link(new moodle_url($url, ['status' => $key]), $label);
}
echo html_writer::tag('p', implode(' | ', $links));
echo $table->data ? html_writer::table($table) : $output->notification(get_string('nologs', 'local_confluencebridge'), 'info');
echo $output->footer();
