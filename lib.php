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
 * Library callbacks for local_confluencebridge.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Add a "Confluence" entry to the course navigation when the course is linked, or when the user may sync it.
 *
 * @param navigation_node $navigation The course navigation node.
 * @param stdClass $course The course.
 * @param context_course $context The course context.
 * @return void
 */
function local_confluencebridge_extend_navigation_course(navigation_node $navigation, stdClass $course,
        context_course $context): void {
    global $DB;
    if (!has_capability('local/confluencebridge:viewpages', $context)) {
        return;
    }
    $linked = $DB->record_exists('local_confluencebridge_link', ['courseid' => $course->id]);
    if (!$linked && !has_capability('local/confluencebridge:synccourse', $context)) {
        return;
    }
    $navigation->add(
        get_string('coursenav', 'local_confluencebridge'),
        new moodle_url('/local/confluencebridge/course.php', ['id' => $course->id]),
        navigation_node::TYPE_CUSTOM,
        null,
        'local_confluencebridge',
        new pix_icon('i/external', '')
    );
}

/**
 * Add "Connect my Atlassian account" to the user's preferences when an OAuth site exists.
 *
 * @param navigation_node $parentnode The preferences node.
 * @param stdClass $user The user whose preferences are shown.
 * @param context_user $context User context.
 * @param stdClass $course Course.
 * @param context_course $coursecontext Course context.
 * @return void
 */
function local_confluencebridge_extend_navigation_user_settings(navigation_node $parentnode, stdClass $user,
        context_user $context, stdClass $course, context_course $coursecontext): void {
    global $DB, $USER;
    if ($user->id != $USER->id || !has_capability('local/confluencebridge:connectaccount', context_system::instance())) {
        return;
    }
    if (!$DB->record_exists_select('local_confluencebridge_site', 'enabled = 1 AND issuerid IS NOT NULL')) {
        return;
    }
    $parentnode->add(
        get_string('connectaccount', 'local_confluencebridge'),
        new moodle_url('/local/confluencebridge/connect.php'),
        navigation_node::TYPE_SETTING
    );
}
