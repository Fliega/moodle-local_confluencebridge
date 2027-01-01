<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_confluencebridge;

use local_confluencebridge\form\rule_form;

/**
 * Tests for the rule form.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\form\rule_form
 */
final class rule_form_test extends \advanced_testcase {
    /**
     * Fields that are hidden for the chosen settings are not sent by the browser.
     */
    public function test_hidden_fields_are_optional(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => '<b>Wiki</b>', 'siteurl' => 'https://a.atlassian.net', 'secret' => '']);
        $form = new rule_form();
        $data = ['name' => 'All courses', 'scopetype' => 0, 'linkmode' => 'ownspace', 'permmode' => 'none'];
        $this->assertSame([], $form->validation($data, []));
        rule_form::mock_submit(['name' => 'Tests with p<0.05', 'scopetype' => 0, 'permmode' => 'none', 'linkmode' => 'ownspace',
            'siteid' => $siteid]);
        $form = new rule_form();
        $this->assertSame('Tests with p<0.05', $form->get_data()->name);
        $this->assertStringContainsString('&lt;b&gt;Wiki&lt;/b&gt;', $form->render());
        $this->assertStringNotContainsString('<b>Wiki', $form->render());
        $this->assertArrayHasKey('sharedspacekey', $form->validation(['linkmode' => 'existing'] + $data, []));
        $this->assertArrayHasKey('rolemap', $form->validation(['permmode' => 'users'] + $data, []));
    }

    /**
     * Texts that do not fit into the table are refused in the form, instead of ending in an error of the database.
     */
    public function test_long_values(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'Wiki', 'siteurl' => 'https://a.atlassian.net', 'secret' => '']);
        $data = ['name' => 'All courses', 'scopetype' => 0, 'permmode' => 'none', 'linkmode' => 'sharedspace', 'siteid' => $siteid,
            'sharedspacekey' => 'BIO', 'parentpageid' => '12'];
        $long = ['name' => 256, 'sharedspacekey' => 101, 'parentpageid' => 41, 'pagetitletemplate' => 256];
        foreach ($long as $field => $length) {
            foreach ([$length - 1 => true, $length => false] as $size => $fits) {
                rule_form::mock_submit([$field => str_repeat('1', $size)] + $data);
                $this->assertSame($fits, (bool) (new rule_form())->get_data(), "$field $size");
            }
        }
    }
}
