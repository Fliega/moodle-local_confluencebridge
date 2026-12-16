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

use local_confluencebridge\local\levels;

/**
 * Tests for the access levels.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\levels
 */
final class levels_test extends \basic_testcase {
    /**
     * Every level includes the one below it.
     */
    public function test_levels_build_on_each_other(): void {
        $previous = [];
        foreach (levels::all() as $level) {
            $ops = levels::operations($level);
            foreach ($previous as $op) {
                $this->assertContains($op, $ops, "{$level} must include everything the level below has");
            }
            $this->assertGreaterThan(count($previous), count($ops));
            $previous = $ops;
        }
    }

    /**
     * View is read-only.
     */
    public function test_view_is_read_only(): void {
        $this->assertSame([['read', 'space']], levels::operations(levels::VIEW));
    }

    /**
     * Only admin may administer or delete.
     */
    public function test_only_admin_can_administer(): void {
        $this->assertContains(['administer', 'space'], levels::operations(levels::ADMIN));
        $this->assertNotContains(['administer', 'space'], levels::operations(levels::EDIT));
        $this->assertNotContains(['delete', 'page'], levels::operations(levels::EDIT));
    }

    /**
     * The strongest level wins, unknown ones are ignored.
     */
    public function test_strongest(): void {
        $this->assertSame('edit', levels::strongest(['view', 'edit', 'comment']));
        $this->assertSame('view', levels::strongest(['nonsense', 'view']));
        $this->assertNull(levels::strongest([]));
        $this->assertNull(levels::strongest(['nonsense']));
    }

    /**
     * Unknown levels grant nothing.
     */
    public function test_unknown_level_grants_nothing(): void {
        $this->assertSame([], levels::operations('superuser'));
        $this->assertFalse(levels::valid('superuser'));
        $this->assertTrue(levels::valid('comment'));
    }
}
