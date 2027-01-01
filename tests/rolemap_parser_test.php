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

use local_confluencebridge\local\rolemap_parser;

/**
 * Tests for the role map parser.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\rolemap_parser
 */
final class rolemap_parser_test extends \basic_testcase {
    /**
     * Users mode lines.
     */
    public function test_users_mode(): void {
        $r = rolemap_parser::parse("# staff\neditingteacher:edit\n\nstudent : view\n", 'users');
        $this->assertSame([], $r['errors']);
        $this->assertSame([
            ['role' => 'editingteacher', 'level' => 'edit', 'group' => ''],
            ['role' => 'student', 'level' => 'view', 'group' => ''],
        ], $r['entries']);
    }

    /**
     * Groups mode needs a group and keeps placeholders.
     */
    public function test_groups_mode(): void {
        $r = rolemap_parser::parse('student:view:moodle-{shortname}-students', 'groups');
        $this->assertSame([], $r['errors']);
        $this->assertSame('moodle-{shortname}-students', $r['entries'][0]['group']);
        $this->assertCount(1, rolemap_parser::parse('student:view', 'groups')['errors']);
    }

    /**
     * Mixing the modes is an error.
     */
    public function test_users_mode_rejects_group_part(): void {
        $this->assertCount(1, rolemap_parser::parse('student:view:somegroup', 'users')['errors']);
    }

    /**
     * Bad roles and levels are reported with their line number.
     */
    public function test_errors_name_the_line(): void {
        $r = rolemap_parser::parse("student:view\nTeacher Role:edit\nstudent:godmode", 'users');
        $this->assertCount(2, $r['errors']);
        $this->assertStringContainsString('Line 2', $r['errors'][0]);
        $this->assertStringContainsString('Line 3', $r['errors'][1]);
        $this->assertCount(1, $r['entries']);
    }

    /**
     * Format and parse are inverse.
     */
    public function test_round_trip(): void {
        $text = "teacher:edit:grp-{id}\nstudent:view:grp2";
        $parsed = rolemap_parser::parse($text, 'groups');
        $this->assertSame($text, rolemap_parser::format($parsed['entries']));
    }

    /**
     * Moodle allows hyphens in the short names of roles.
     */
    public function test_role_with_a_hyphen(): void {
        $r = rolemap_parser::parse('teaching-assistant:comment', 'users');
        $this->assertSame([], $r['errors']);
        $this->assertSame('teaching-assistant', $r['entries'][0]['role']);
    }
}
