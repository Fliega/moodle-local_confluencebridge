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
 * Manage Confluence sites (tenants).
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_confluencebridge\api\api_exception;
use local_confluencebridge\form\site_form;
use local_confluencebridge\local\grant_store;
use local_confluencebridge\local\site_repository;

admin_externalpage_setup('local_confluencebridge_sites');

$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/local/confluencebridge/sites.php');
$output = $PAGE->get_renderer('core');

if ($action === 'edit') {
    // As a text: a form drops the parameters of a moodle_url, and after a login in between another form would open.
    $form = new site_form((new moodle_url($url, ['action' => 'edit'] + ($id ? ['id' => $id] : [])))->out(false));
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($data = $form->get_data()) {
        site_repository::save($data);
        redirect($url, get_string('saved', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($id) {
        $site = site_repository::get($id);
        unset($site->secret);
        $form->set_data($site);
    }
    echo $output->header();
    echo $output->heading(get_string($id ? 'editsite' : 'addsite', 'local_confluencebridge'));
    $form->display();
    echo $output->footer();
    exit;
}

if ($action === 'delete' && $id) {
    $site = site_repository::get($id);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        if ($DB->record_exists('local_confluencebridge_rule', ['siteid' => $id])) {
            redirect(
                $url,
                get_string('error_siteinuse', 'local_confluencebridge'),
                0,
                \core\output\notification::NOTIFY_ERROR
            );
        }
        site_repository::delete($id);
        redirect($url, get_string('deleted', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
    }
    $question = get_string('confirmdeletesite', 'local_confluencebridge', s($site->name));
    if ($grants = $DB->count_records(grant_store::TABLE, ['siteid' => $id])) {
        $question .= ' ' . get_string('confirmdeletesite_grants', 'local_confluencebridge', $grants);
    }
    echo $output->header();
    echo $output->confirm(
        $question,
        new moodle_url($url, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $output->footer();
    exit;
}

$testresult = '';
if ($action === 'test' && $id && confirm_sesskey()) {
    try {
        site_repository::client_for(site_repository::get($id))->ping();
        $testresult = $output->notification(
            get_string('testok', 'local_confluencebridge'),
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (api_exception $e) {
        $testresult = $output->notification(get_string('testfailed', 'local_confluencebridge', $e->getMessage()) .
            ' ' . s($e->debuginfo ?? ''), \core\output\notification::NOTIFY_ERROR);
    } catch (moodle_exception $e) {
        $testresult = $output->notification($e->getMessage(), \core\output\notification::NOTIFY_ERROR);
    }
}

$table = new html_table();
$table->head = [get_string('sitename', 'local_confluencebridge'), get_string('siteurl', 'local_confluencebridge'),
    get_string('authtype', 'local_confluencebridge'), get_string('enabled', 'local_confluencebridge'), ''];
foreach ($DB->get_records('local_confluencebridge_site', null, 'name') as $site) {
    $actions = [
        html_writer::link(
            new moodle_url($url, ['action' => 'test', 'id' => $site->id, 'sesskey' => sesskey()]),
            get_string('testconnection', 'local_confluencebridge')
        ),
        html_writer::link(new moodle_url($url, ['action' => 'edit', 'id' => $site->id]), get_string('edit')),
        html_writer::link(new moodle_url($url, ['action' => 'delete', 'id' => $site->id]), get_string('delete')),
    ];
    $table->data[] = [s($site->name), s($site->siteurl), get_string('auth_' . $site->authtype, 'local_confluencebridge'),
        $site->enabled ? get_string('yes') : get_string('no'), implode(' | ', $actions)];
}

echo $output->header();
echo $output->heading(get_string('page_sites', 'local_confluencebridge'));
echo $testresult;
echo html_writer::tag('p', get_string('sites_intro', 'local_confluencebridge'));
echo html_writer::div(
    $output->single_button(new moodle_url($url, ['action' => 'edit']), get_string('addsite', 'local_confluencebridge'), 'get'),
    'mb-3'
);
echo $table->data ? html_writer::table($table) : $output->notification(get_string('nosites', 'local_confluencebridge'), 'info');
echo $output->footer();
