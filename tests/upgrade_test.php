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

/**
 * Tests for the upgrade steps.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::xmldb_local_confluencebridge_upgrade
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * Permissions recorded by earlier versions get their course, site, space and person, so that they can be taken back.
     */
    public function test_earlier_permissions_are_completed(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $links = $grants = [];
        foreach (['ownspace' => 'M7', 'sharedspace' => 'ALLCOURSES'] as $mode => $spacekey) {
            $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
                'name' => $mode, 'siteurl' => "https://{$mode}.atlassian.net", 'secret' => '']);
            $ruleid = $DB->insert_record('local_confluencebridge_rule', (object) [
                'siteid' => $siteid, 'name' => $mode, 'linkmode' => $mode]);
            $links[$mode] = $DB->insert_record('local_confluencebridge_link', (object) [
                'courseid' => 7, 'siteid' => $siteid, 'ruleid' => $ruleid, 'spaceid' => '900', 'spacekey' => $spacekey]);
            $grants[$mode] = $DB->insert_record('local_confluencebridge_grant', (object) [
                'linkid' => $links[$mode], 'subjecttype' => 'user', 'identifier' => 'acc-1', 'operation' => 'read',
                'target' => 'space', 'timecreated' => 1]);
        }
        // The person is known on the first site only.
        $firstsite = $DB->get_field('local_confluencebridge_link', 'siteid', ['id' => $links['ownspace']]);
        $DB->insert_record('local_confluencebridge_account', (object) [
            'userid' => $user->id, 'siteid' => $firstsite, 'accountid' => 'acc-1', 'source' => 'manual', 'timecreated' => 1]);

        set_config('version', 2026120600, 'local_confluencebridge');
        $this->assertTrue(xmldb_local_confluencebridge_upgrade(2026120600));

        $this->assertEquals(1, $DB->get_field('local_confluencebridge_link', 'ownspace', ['id' => $links['ownspace']]));
        $this->assertEquals(0, $DB->get_field('local_confluencebridge_link', 'ownspace', ['id' => $links['sharedspace']]));
        $own = $DB->get_record('local_confluencebridge_grant', ['id' => $grants['ownspace']]);
        $this->assertEquals(
            [7, $firstsite, 'M7', $user->id, 0],
            [$own->courseid, $own->siteid, $own->spacekey, $own->userid, $own->timereleased]
        );
        $shared = $DB->get_record('local_confluencebridge_grant', ['id' => $grants['sharedspace']]);
        $this->assertEquals([7, 'ALLCOURSES', 0], [$shared->courseid, $shared->spacekey, $shared->userid]);
    }

    /**
     * Connections of deleted sites are removed, also when the step runs again.
     */
    public function test_connections_of_deleted_sites(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once(__DIR__ . '/../db/upgrade.php');
        $this->resetAfterTest();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'A', 'siteurl' => 'https://a.atlassian.net', 'secret' => '']);
        foreach ([$siteid, $siteid + 1] as $id) {
            $linkid = $DB->insert_record('local_confluencebridge_link', (object) ['courseid' => 7, 'siteid' => $id]);
            $DB->insert_record('local_confluencebridge_page', (object) [
                'linkid' => $linkid, 'pageid' => '5', 'title' => 'x', 'addedby' => 2]);
        }
        for ($i = 0; $i < 2; $i++) {
            set_config('version', 2026122600, 'local_confluencebridge');
            $this->assertTrue(xmldb_local_confluencebridge_upgrade(2026122600));
            $this->assertEquals([$siteid], $DB->get_fieldset_select('local_confluencebridge_link', 'siteid', '1 = 1'));
            $this->assertSame(1, $DB->count_records('local_confluencebridge_page'));
        }
    }
}
