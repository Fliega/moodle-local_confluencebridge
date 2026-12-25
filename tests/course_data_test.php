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

namespace local_confluencebridge;

use local_confluencebridge\local\content_builder;
use local_confluencebridge\local\course_data;

/**
 * Tests for the course information that is published.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\course_data
 */
final class course_data_test extends \advanced_testcase {
    /**
     * Only announcements that everybody in the course can read now are published.
     */
    public function test_announcements(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $user = $gen->create_user();
        $group = $gen->create_group(['courseid' => $course->id]);
        $forum = $gen->create_module('forum', ['course' => $course->id, 'type' => 'news']);
        $hidden = $gen->create_module('forum', ['course' => $course->id, 'type' => 'news', 'visible' => 0]);
        $posts = [
            ['name' => 'Everybody'],
            ['name' => 'Group', 'groupid' => $group->id],
            ['name' => 'Later', 'timestart' => time() + DAYSECS],
            ['name' => 'Over', 'timeend' => time() - DAYSECS],
            ['name' => 'Hidden forum', 'forum' => $hidden->id],
        ];
        foreach ($posts as $post) {
            $gen->get_plugin_generator('mod_forum')->create_discussion($post + [
                'course' => $course->id, 'forum' => $forum->id, 'userid' => $user->id]);
        }
        $data = course_data::collect(get_course($course->id), ['announcements' => true]);
        $this->assertSame(['Everybody'], array_column($data['announcements'], 'subject'));
    }

    /**
     * Names are plain text, because the page body escapes them.
     */
    public function test_names_are_escaped_once(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Biology & Chemistry', 'numsections' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'section' => 1]);
        $DB->set_field('course_sections', 'name', 'Cells & tissue', ['course' => $course->id, 'section' => 1]);
        rebuild_course_cache($course->id, true);
        $data = course_data::collect(get_course($course->id), ['activities' => true]);
        $this->assertSame('Biology & Chemistry', $data['fullname']);
        $this->assertSame('Cells & tissue', $data['activities'][0]['section']);
        $html = content_builder::course_page($data, ['activities' => true]);
        $this->assertStringContainsString('Biology &amp; Chemistry', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    /**
     * Without announcements forum there is nothing to list.
     */
    public function test_no_forum(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $data = course_data::collect(get_course($course->id), ['announcements' => true]);
        $this->assertSame([], $data['announcements']);
    }

    /**
     * Only activities that everybody sees on the course page are listed.
     */
    public function test_activities(): void {
        $this->resetAfterTest();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['numsections' => 2]);
        $restriction = json_encode(\core_availability\tree::get_root_json([
            \availability_date\condition::get_json(\availability_date\condition::DIRECTION_FROM, time() + DAYSECS)]));
        $gen->create_module('page', ['course' => $course->id, 'name' => 'Open', 'section' => 1]);
        $gen->create_module('page', ['course' => $course->id, 'name' => 'Hidden', 'section' => 1, 'visible' => 0]);
        $stealth = $gen->create_module('page', ['course' => $course->id, 'name' => 'Stealth', 'section' => 1]);
        set_config('allowstealth', 1);
        set_coursemodule_visible($stealth->cmid, 1, 0);
        $gen->create_module('page', ['course' => $course->id, 'name' => 'Restricted', 'section' => 1,
            'availability' => $restriction]);
        $gen->create_module('page', ['course' => $course->id, 'name' => 'In a restricted section', 'section' => 2]);
        $section = get_fast_modinfo($course->id)->get_section_info(2);
        course_update_section($course->id, $section, ['availability' => $restriction]);

        $data = course_data::collect(get_course($course->id), ['activities' => true]);
        $this->assertSame(['Open'], array_column($data['activities'], 'name'));
    }
}
