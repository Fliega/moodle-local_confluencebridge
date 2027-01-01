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
 * Manage rules.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_confluencebridge\form\rule_form;
use local_confluencebridge\local\rolemap_parser;
use local_confluencebridge\local\rule_matcher;

admin_externalpage_setup('local_confluencebridge_rules');

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/local/confluencebridge/rules.php');
$output = $PAGE->get_renderer('core');

if ($action === 'edit') {
    if (!$DB->count_records('local_confluencebridge_site')) {
        redirect(new moodle_url('/local/confluencebridge/sites.php'), get_string('addsitefirst', 'local_confluencebridge'));
    }
    // As a text: a form drops the parameters of a moodle_url, and after a login in between another form would open.
    $form = new rule_form((new moodle_url($url, ['action' => 'edit'] + ($id ? ['id' => $id] : [])))->out(false));
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        // The browser does not send fields that are hidden for the chosen settings.
        $data = (object) ((array) $data + array_fill_keys(['categoryid', 'courseid', 'spacekeytemplate', 'spacenametemplate',
            'sharedspacekey', 'parentpageid', 'pagetitletemplate', 'rolemap'], ''));
        $scope = (int) $data->scopetype;
        $parsed = rolemap_parser::parse($data->rolemap ?? '', $data->permmode);
        $record = (object) [
            'siteid' => $data->siteid,
            'name' => $data->name,
            'scopetype' => $scope,
            'scopeid' => $scope === rule_matcher::SCOPE_CATEGORY ? (int) $data->categoryid :
                ($scope === rule_matcher::SCOPE_COURSE ? (int) $data->courseid : 0),
            'enabled' => (int) $data->enabled,
            'priority' => (int) $data->priority,
            'linkmode' => $data->linkmode,
            'spacekeytemplate' => $data->spacekeytemplate,
            'spacenametemplate' => $data->spacenametemplate,
            'sharedspacekey' => trim($data->sharedspacekey),
            'parentpageid' => trim($data->parentpageid),
            'pagetitletemplate' => $data->pagetitletemplate,
            'autocreate' => (int) $data->autocreate,
            'publishoptions' => json_encode([
                'activities' => (bool) $data->publish_activities,
                'participants' => (bool) $data->publish_participants,
                'announcements' => (bool) $data->publish_announcements,
            ]),
            'permmode' => $data->permmode,
            'rolemap' => json_encode($data->permmode === 'none' ? [] : $parsed['entries']),
            'allowedspaces' => implode(',', array_filter(array_map('trim', explode(',', $data->allowedspaces)))),
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = $data->id;
            $DB->update_record('local_confluencebridge_rule', $record);
        } else {
            $record->timecreated = time();
            $DB->insert_record('local_confluencebridge_rule', $record);
        }
        redirect($url, get_string('saved', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($id) {
        $rule = $DB->get_record('local_confluencebridge_rule', ['id' => $id], '*', MUST_EXIST);
        $publish = json_decode((string) $rule->publishoptions, true) ?: [];
        $rule->categoryid = $rule->scopetype == rule_matcher::SCOPE_CATEGORY ? $rule->scopeid : 0;
        $rule->courseid = $rule->scopetype == rule_matcher::SCOPE_COURSE ? $rule->scopeid : 0;
        $rule->publish_activities = !empty($publish['activities']);
        $rule->publish_participants = !empty($publish['participants']);
        $rule->publish_announcements = !empty($publish['announcements']);
        $rule->rolemap = rolemap_parser::format(json_decode((string) $rule->rolemap, true) ?: []);
        $form->set_data($rule);
    }
    echo $output->header();
    echo $output->heading(get_string($id ? 'editrule' : 'addrule', 'local_confluencebridge'));
    $form->display();
    echo $output->footer();
    exit;
}

if ($action === 'delete' && $id) {
    require_sesskey();
    $DB->delete_records('local_confluencebridge_rule', ['id' => $id]);
    redirect($url, get_string('deleted', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
}

$scopelabel = function (stdClass $rule): string {
    global $DB;
    if ($rule->scopetype == rule_matcher::SCOPE_COURSE) {
        $course = $DB->get_record('course', ['id' => $rule->scopeid], 'id, shortname');
        return get_string('scope_course', 'local_confluencebridge') . ': ' . ($course ? s($course->shortname) : '?');
    }
    if ($rule->scopetype == rule_matcher::SCOPE_CATEGORY) {
        $category = core_course_category::get($rule->scopeid, IGNORE_MISSING, true);
        return get_string('scope_category', 'local_confluencebridge') . ': ' . ($category ? $category->get_formatted_name() : '?');
    }
    return get_string('scope_system', 'local_confluencebridge');
};

$table = new html_table();
$table->head = [get_string('rulename', 'local_confluencebridge'), get_string('scope', 'local_confluencebridge'),
    get_string('site', 'local_confluencebridge'), get_string('linkmode', 'local_confluencebridge'),
    get_string('permmode', 'local_confluencebridge'), get_string('enabled', 'local_confluencebridge'), ''];
$sites = $DB->get_records_menu('local_confluencebridge_site', null, '', 'id, name');
foreach ($DB->get_records('local_confluencebridge_rule', null, 'scopetype DESC, priority DESC, id') as $rule) {
    $actions = html_writer::link(new moodle_url($url, ['action' => 'edit', 'id' => $rule->id]), get_string('edit')) . ' | ' .
        html_writer::link(
            new moodle_url($url, ['action' => 'delete', 'id' => $rule->id, 'sesskey' => sesskey()]),
            get_string('delete')
        );
    $table->data[] = [s($rule->name), $scopelabel($rule), s($sites[$rule->siteid] ?? '?'),
        get_string('linkmode_' . $rule->linkmode, 'local_confluencebridge'),
        get_string('permmode_' . $rule->permmode, 'local_confluencebridge'),
        $rule->enabled ? get_string('yes') : get_string('no'), $actions];
}

echo $output->header();
echo $output->heading(get_string('page_rules', 'local_confluencebridge'));
echo html_writer::tag('p', get_string('rules_intro', 'local_confluencebridge'));
echo html_writer::div(
    $output->single_button(new moodle_url($url, ['action' => 'edit']), get_string('addrule', 'local_confluencebridge'), 'get'),
    'mb-3'
);
echo $table->data ? html_writer::table($table) : $output->notification(get_string('norules', 'local_confluencebridge'), 'info');
echo $output->footer();
