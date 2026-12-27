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
 * The Confluence panel of a course: what is linked, sync now, link another page.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_confluencebridge\form\link_form;
use local_confluencebridge\local\logger;
use local_confluencebridge\local\page_linker;
use local_confluencebridge\local\site_repository;
use local_confluencebridge\task\sync_course;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
$PAGE->set_url('/local/confluencebridge/course.php', ['id' => $courseid]);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/confluencebridge:viewpages', $context);

$url = new moodle_url('/local/confluencebridge/course.php', ['id' => $courseid]);
$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursenav', 'local_confluencebridge'));
$PAGE->set_heading(format_string($course->fullname));

$cansync = has_capability('local/confluencebridge:synccourse', $context);
$canlink = has_capability('local/confluencebridge:linkpages', $context);

if ($cansync && optional_param('sync', 0, PARAM_BOOL) && confirm_sesskey()) {
    sync_course::queue($courseid, $USER->id);
    redirect($url, get_string('syncqueued', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
}

$remove = optional_param('remove', '', PARAM_ALPHANUM);
if ($canlink && $remove !== '' && confirm_sesskey()) {
    $removed = page_linker::unlink($courseid, $remove, $USER->id);
    redirect($url, $removed ? get_string('pageunlinked', 'local_confluencebridge') : '');
}

$form = null;
if ($canlink) {
    $form = new link_form($url, ['courseid' => $courseid]);
    if ($data = $form->get_data()) {
        try {
            page_linker::link($courseid, $data->pageurl, $USER->id);
            redirect($url, get_string('pagelinked', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), 0, \core\output\notification::NOTIFY_ERROR);
        }
    }
}

$link = page_linker::current_link($courseid);
$pageurl = function ($pageid) use ($courseid): string {
    return (new moodle_url('/local/confluencebridge/page.php', ['id' => $courseid, 'pageid' => $pageid]))->out(false);
};
$panel = [
    'haslink' => (bool) $link,
    'cansync' => $cansync,
    'canlink' => $canlink,
    'courseid' => $courseid,
    'courseurl' => $url->out_omit_querystring(),
    'sesskey' => sesskey(),
    'syncurl' => (new moodle_url($url, ['sync' => 1, 'sesskey' => sesskey()]))->out(false),
];
if ($link) {
    $site = site_repository::get((int) $link->siteid);
    $panel += [
        'sitename' => $site->name,
        'spacekey' => $link->spacekey,
        'spaceurl' => $site->siteurl . '/wiki/spaces/' . rawurlencode((string) $link->spacekey),
        'hasroot' => !empty($link->rootpageid),
        'rooturl' => $link->rooturl,
        'rootviewurl' => !empty($link->rootpageid) ? $pageurl($link->rootpageid) : '',
        'laststatus' => logger::label('status', $link->laststatus),
        'lastsync' => $link->lastsync ? userdate($link->lastsync) : get_string('never'),
        'lasterror' => $cansync ? (string) $link->lasterror : '',
        'statusok' => $link->laststatus === 'ok',
        'statuserror' => $link->laststatus === 'error',
    ];
    $panel['pages'] = [];
    foreach ($DB->get_records('local_confluencebridge_page', ['linkid' => $link->id], 'title') as $page) {
        $panel['pages'][] = [
            'title' => $page->title,
            'viewurl' => $pageurl($page->pageid),
            'externalurl' => $page->url,
            'pageid' => $page->pageid,
        ];
    }
    $panel['haspages'] = !empty($panel['pages']);
}
$panel['formhtml'] = $form ? $form->render() : '';

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursenav', 'local_confluencebridge'));
echo $OUTPUT->render_from_template('local_confluencebridge/course_panel', $panel);
echo $OUTPUT->footer();
