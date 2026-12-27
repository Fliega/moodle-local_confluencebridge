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

use local_confluencebridge\local\key_generator;

/**
 * Tests for the key and title generator.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\key_generator
 */
final class key_generator_test extends \basic_testcase {
    /**
     * Placeholders are replaced, unknown ones stay visible.
     */
    public function test_render(): void {
        $vars = ['shortname' => 'ANA1', 'id' => '7'];
        $this->assertSame('ANA1 / 7', key_generator::render('{shortname} / {id}', $vars));
        $this->assertSame('x {typo} y', key_generator::render('x {typo} y', $vars));
        $this->assertSame('ANA1', key_generator::render('  {shortname}  ', $vars));
    }

    /**
     * Keys are upper case letters and digits.
     */
    public function test_space_key_is_clean(): void {
        $this->assertSame('ANA1W26', key_generator::space_key('{shortname}', ['shortname' => 'ana-1 w/26', 'id' => '5']));
    }

    /**
     * Umlauts are transliterated, not dropped.
     */
    public function test_umlauts(): void {
        $this->assertSame('UEBUNG', key_generator::space_key('{shortname}', ['shortname' => 'Übung', 'id' => '5']));
    }

    /**
     * A key never starts with a digit.
     */
    public function test_key_starts_with_letter(): void {
        $this->assertSame('C101', key_generator::space_key('{shortname}', ['shortname' => '101', 'id' => '5']));
    }

    /**
     * Empty results fall back to MDL plus the course id.
     */
    public function test_empty_falls_back(): void {
        $this->assertSame('MDL12', key_generator::space_key('{shortname}', ['shortname' => '---', 'id' => '12']));
    }

    /**
     * Long keys are shortened but keep the course id, so they stay unique.
     */
    public function test_long_keys_keep_the_id(): void {
        $long = str_repeat('A', 60);
        $a = key_generator::space_key('{shortname}', ['shortname' => $long, 'id' => '123']);
        $b = key_generator::space_key('{shortname}', ['shortname' => $long, 'id' => '124']);
        $this->assertSame(key_generator::MAX_KEY, strlen($a));
        $this->assertSame('123', substr($a, -3));
        $this->assertNotEquals($a, $b);
    }

    /**
     * Long names of courses are shortened, the rest of the template stays.
     */
    public function test_long_names(): void {
        $vars = ['fullname' => str_repeat('Größe ', 60), 'shortname' => 'MATH1'];
        $title = key_generator::render_name('{fullname} ({shortname})', $vars, key_generator::MAX_TITLE);
        $this->assertGreaterThan(245, mb_strlen($title));
        $this->assertTrue(mb_strlen($title) <= 255);
        $this->assertStringContainsString('... (MATH1)', $title);
        $short = ['fullname' => 'Short'] + $vars;
        $this->assertSame('Short (MATH1)', key_generator::render_name('{fullname} ({shortname})', $short, 255));
        $this->assertSame(200, mb_strlen(key_generator::render_name(str_repeat('x', 300), $vars, key_generator::MAX_NAME)));
    }
}
