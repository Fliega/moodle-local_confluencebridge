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

/**
 * Tests for the storage format builder.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\content_builder
 */
final class content_builder_test extends \basic_testcase {
    /**
     * Everything from Moodle is escaped.
     */
    public function test_escaping(): void {
        $html = content_builder::course_page([
            'fullname' => '<script>alert(1)</script>', 'summary' => 'a & b "q"', 'notice' => 'n']);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('a &amp; b &quot;q&quot;', $html);
    }

    /**
     * The info panel uses the Confluence macro.
     */
    public function test_info_panel(): void {
        $html = content_builder::info_panel('Managed by Moodle');
        $this->assertStringContainsString('ac:name="info"', $html);
        $this->assertStringContainsString('Managed by Moodle', $html);
    }

    /**
     * Options switch sections on and off.
     */
    public function test_options(): void {
        $data = [
            'fullname' => 'Analysis', 'notice' => 'n', 'participantcount' => 31,
            'activities' => [['section' => 'Week 1', 'name' => 'Quiz', 'type' => 'Quiz',
                'url' => 'https://m.test/mod/quiz/view.php?id=1']],
            'announcements' => [['subject' => 'Hello', 'date' => '1 May', 'url' => '']],
        ];
        $none = content_builder::course_page($data, []);
        $this->assertStringNotContainsString('Participants', $none);
        $this->assertStringNotContainsString('<table>', $none);
        $all = content_builder::course_page($data, ['activities' => true, 'participants' => true, 'announcements' => true]);
        $this->assertStringContainsString('Participants: 31', $all);
        $this->assertStringContainsString('<table>', $all);
        $this->assertStringContainsString('Hello', $all);
    }

    /**
     * Links keep their ampersands valid XML.
     */
    public function test_urls_are_escaped(): void {
        $html = content_builder::activities_table([
            ['section' => 's', 'name' => 'n', 'type' => 't', 'url' => 'https://x/y?a=1&b=2']]);
        $this->assertStringContainsString('a=1&amp;b=2', $html);
    }

    /**
     * The output is well-formed once the Confluence namespace is declared.
     */
    public function test_output_is_well_formed_xml(): void {
        $html = content_builder::course_page([
            'fullname' => 'A & B', 'summary' => "line1\nline2", 'courseurl' => 'https://m.test/c?id=1&x=2', 'notice' => 'Hi',
            'activities' => [['section' => 'S', 'name' => 'N<>', 'type' => 'T', 'url' => 'https://m.test/?a=1&b=2']],
        ], ['activities' => true]);
        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML('<root xmlns:ac="urn:ac">' . $html . '</root>'));
    }

    /**
     * The hash changes when content changes.
     */
    public function test_hash(): void {
        $this->assertSame(content_builder::hash('a'), content_builder::hash('a'));
        $this->assertNotEquals(content_builder::hash('a'), content_builder::hash('b'));
    }

    /**
     * Control characters from a word processor would make Confluence refuse the page.
     */
    public function test_control_characters(): void {
        $this->assertSame("one two\nthree ü 𝑥", content_builder::esc("one\x0b two\nth\x02ree ü 𝑥"));
    }
}
