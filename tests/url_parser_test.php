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

use local_confluencebridge\local\url_parser;

/**
 * Tests for the Confluence URL parser.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\url_parser
 */
final class url_parser_test extends \basic_testcase {
    /**
     * The normal page URL.
     */
    public function test_page_url(): void {
        $r = url_parser::parse('https://Acme.atlassian.net/wiki/spaces/ANALYSIS1/pages/12345/Exam+rules');
        $this->assertSame(['host' => 'acme.atlassian.net', 'spacekey' => 'ANALYSIS1', 'pageid' => '12345'], $r);
    }

    /**
     * A space overview has no page.
     */
    public function test_space_overview(): void {
        $r = url_parser::parse('https://acme.atlassian.net/wiki/spaces/POLICY/overview');
        $this->assertSame('POLICY', $r['spacekey']);
        $this->assertNull($r['pageid']);
    }

    /**
     * Old style viewpage URL.
     */
    public function test_viewpage_action(): void {
        $r = url_parser::parse('https://acme.atlassian.net/wiki/pages/viewpage.action?pageId=987');
        $this->assertSame('987', $r['pageid']);
        $this->assertNull($r['spacekey']);
    }

    /**
     * Fragments and query strings do not confuse it.
     */
    public function test_fragment_and_query_ignored(): void {
        $r = url_parser::parse('https://acme.atlassian.net/wiki/spaces/A1/pages/5/T?focusedCommentId=9#comment-9');
        $this->assertSame('5', $r['pageid']);
    }

    /**
     * Things that must be rejected.
     */
    public function test_rejects_bad_input(): void {
        $bad = [
            '', 'nonsense', 'http://acme.atlassian.net/wiki/spaces/A/pages/1',
            'https://acme.atlassian.net/jira/browse/X-1', 'https://acme.atlassian.net/wiki/x/AbCd',
            'https://acme.atlassian.net/wiki/pages/viewpage.action?pageId=abc',
            'javascript:alert(1)',
        ];
        foreach ($bad as $url) {
            $this->assertNull(url_parser::parse($url), $url);
        }
    }
}
