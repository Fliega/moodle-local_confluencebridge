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
 * Event observers.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\core\event\course_created', 'callback' => '\local_confluencebridge\event\observer::course_changed'],
    ['eventname' => '\core\event\course_updated', 'callback' => '\local_confluencebridge\event\observer::course_changed'],
    ['eventname' => '\core\event\course_module_created', 'callback' => '\local_confluencebridge\event\observer::course_changed'],
    ['eventname' => '\core\event\course_module_deleted', 'callback' => '\local_confluencebridge\event\observer::course_changed'],
    ['eventname' => '\core\event\course_deleted', 'callback' => '\local_confluencebridge\event\observer::course_deleted'],
    ['eventname' => '\core\event\user_enrolment_created', 'callback' => '\local_confluencebridge\event\observer::people_changed'],
    ['eventname' => '\core\event\user_enrolment_updated', 'callback' => '\local_confluencebridge\event\observer::people_changed'],
    ['eventname' => '\core\event\user_enrolment_deleted', 'callback' => '\local_confluencebridge\event\observer::people_changed'],
    ['eventname' => '\core\event\role_assigned', 'callback' => '\local_confluencebridge\event\observer::people_changed'],
    ['eventname' => '\core\event\role_unassigned', 'callback' => '\local_confluencebridge\event\observer::people_changed'],
];
