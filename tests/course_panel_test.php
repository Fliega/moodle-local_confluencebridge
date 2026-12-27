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

use local_confluencebridge\local\logger;

/**
 * Tests for what people see: the course panel and the names of the capabilities.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class course_panel_test extends \advanced_testcase {
    /**
     * Text from Confluence and from administrators is escaped in the course panel.
     */
    public function test_panel_is_escaped(): void {
        global $OUTPUT, $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/local/confluencebridge/course.php');
        $bad = '"><script>alert(1)</script>';
        $html = $OUTPUT->render_from_template('local_confluencebridge/course_panel', [
            'haslink' => true, 'cansync' => true, 'canlink' => false, 'syncurl' => $bad, 'sitename' => $bad, 'spacekey' => $bad,
            'spaceurl' => $bad, 'hasroot' => true, 'rooturl' => $bad, 'rootviewurl' => $bad, 'laststatus' => $bad,
            'statusok' => true, 'statuserror' => false, 'lastsync' => $bad, 'lasterror' => $bad, 'haspages' => true,
            'pages' => [['title' => $bad, 'viewurl' => $bad, 'externalurl' => $bad]],
        ]);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**
     * Every status and action that is stored has a word people can read.
     */
    public function test_labels(): void {
        foreach (['ok', 'warning', 'error', 'dryrun', 'new'] as $status) {
            $this->assertNotSame($status, logger::label('status', $status));
        }
        foreach (['sync', 'revoke', 'connect', 'linkpage', 'unlinkpage'] as $action) {
            $this->assertNotSame($action, logger::label('action', $action));
        }
        $this->assertSame('older', logger::label('action', 'older'));
    }

    /**
     * Every capability has a name.
     */
    public function test_capabilities_have_names(): void {
        $capabilities = load_capability_def('local_confluencebridge');
        $this->assertNotEmpty($capabilities);
        foreach (array_keys($capabilities) as $capability) {
            $this->assertTrue(get_string_manager()->string_exists(
                substr($capability, strlen('local/')),
                'local_confluencebridge'
            ), $capability);
        }
    }
}
