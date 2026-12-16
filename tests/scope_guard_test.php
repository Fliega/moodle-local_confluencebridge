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

use local_confluencebridge\local\scope_guard;

/**
 * Tests for the scope guard.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\scope_guard
 */
final class scope_guard_test extends \basic_testcase {
    /**
     * Own space and listed spaces pass, case does not matter.
     */
    public function test_space_allowed(): void {
        $this->assertTrue(scope_guard::space_allowed('ana1', 'ANA1', []));
        $this->assertTrue(scope_guard::space_allowed('policy', 'ANA1', ['POLICY', ' HANDBOOK ']));
        $this->assertTrue(scope_guard::space_allowed('HANDBOOK', 'ANA1', ['POLICY', ' HANDBOOK ']));
    }

    /**
     * Everything else is outside the scope.
     */
    public function test_space_denied(): void {
        $this->assertFalse(scope_guard::space_allowed('HR', 'ANA1', ['POLICY']));
        $this->assertFalse(scope_guard::space_allowed('', 'ANA1', ['POLICY']));
        $this->assertFalse(scope_guard::space_allowed('X', '', []));
    }

    /**
     * An empty own key must not allow an empty space key.
     */
    public function test_empty_keys_never_match(): void {
        $this->assertFalse(scope_guard::space_allowed('', '', ['']));
    }

    /**
     * Only the course page and teacher-linked pages may be shown.
     */
    public function test_page_allowed(): void {
        $this->assertTrue(scope_guard::page_allowed('5', '5', []));
        $this->assertTrue(scope_guard::page_allowed('7', '5', ['6', 7]));
        $this->assertFalse(scope_guard::page_allowed('8', '5', ['6', '7']));
        $this->assertFalse(scope_guard::page_allowed('5', null, []));
        $this->assertFalse(scope_guard::page_allowed('', '', ['']));
        $this->assertFalse(scope_guard::page_allowed('5; DROP', '5; DROP', []));
    }
}
