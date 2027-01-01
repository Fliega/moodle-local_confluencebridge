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
 * Show a linked Confluence page inside the course.
 *
 * Moodle fetches the page with the site's service account, so Moodle itself enforces who may read it:
 * only people who can view the course, and only pages that are linked to the course.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_confluencebridge\api\api_exception;
use local_confluencebridge\local\page_linker;
use local_confluencebridge\local\page_reader;
use local_confluencebridge\local\scope_guard;

$courseid = required_param('id', PARAM_INT);
$pageid = required_param('pageid', PARAM_ALPHANUM);
$course = get_course($courseid);
$PAGE->set_url('/local/confluencebridge/page.php', ['id' => $courseid, 'pageid' => $pageid]);
require_login($course);
$context = context_course::instance($courseid);
require_capability('local/confluencebridge:viewpages', $context);

$link = page_linker::current_link($courseid);
if (!$link) {
    throw new moodle_exception('error_nolink', 'local_confluencebridge');
}
$linked = $DB->get_fieldset_select('local_confluencebridge_page', 'pageid', 'linkid = ?', [$link->id]);
if (!scope_guard::page_allowed($pageid, $link->rootpageid, $linked)) {
    throw new moodle_exception('error_pagenotlinked', 'local_confluencebridge');
}

$PAGE->set_context($context);
$PAGE->set_course($course);
$PAGE->set_pagelayout('incourse');

// The menus of the page keep things in the session, so they are built before it is closed.
$PAGE->navigation->initialise();
$PAGE->settingsnav->initialise();
// Confluence can take long to answer: other pages of the same person must not wait for it.
\core\session\manager::write_close();
try {
    $page = page_reader::read($link, $pageid);
} catch (moodle_exception $e) {
    // Only people who link pages can do something about the reason. It can name servers and settings.
    $message = match (true) {
        !has_capability('local/confluencebridge:linkpages', $context)
            => get_string('error_pageunavailable', 'local_confluencebridge'),
        $e instanceof api_exception => get_string('error_pagenotreadable', 'local_confluencebridge', $e->getMessage()),
        default => $e->getMessage(),
    };
    $PAGE->set_title(get_string('coursenav', 'local_confluencebridge'));
    echo $OUTPUT->header();
    echo $OUTPUT->notification($message, \core\output\notification::NOTIFY_ERROR);
    echo $OUTPUT->footer();
    exit;
}
$PAGE->set_title(s($page['title']));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->heading(s($page['title']));
echo html_writer::div(
    format_text($page['html'], FORMAT_HTML, ['context' => $context, 'noclean' => false]),
    'local-confluencebridge-page'
);
echo html_writer::tag('p', html_writer::link(
    $page['external'],
    get_string('openinconfluence', 'local_confluencebridge'),
    ['target' => '_blank', 'rel' => 'noopener noreferrer']
));
echo html_writer::tag('p', html_writer::link(
    new moodle_url('/local/confluencebridge/course.php', ['id' => $courseid]),
    get_string('backtocourse', 'local_confluencebridge')
));
echo $OUTPUT->footer();
