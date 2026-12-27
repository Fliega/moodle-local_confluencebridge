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

use local_confluencebridge\local\site_repository;

/**
 * Tests for storing sites.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\site_repository
 */
final class site_repository_test extends \advanced_testcase {
    /**
     * Insert a site with a stored token.
     *
     * @return int Site id.
     */
    private function make_site(): int {
        global $DB;
        return $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'Acme', 'siteurl' => 'https://acme.atlassian.net', 'authtype' => 'apitoken', 'email' => 'bot@acme.test',
            'secret' => 'stored', 'cloudid' => '', 'enabled' => 1, 'timecreated' => 1, 'timemodified' => 1]);
    }

    /**
     * New addresses, and whether they lead to the same server.
     *
     * @return array
     */
    public static function address_provider(): array {
        return [
            'same' => ['https://acme.atlassian.net', true],
            'written differently' => ['https://ACME.atlassian.net/', true],
            'other host' => ['https://acme.example.com', false],
            'other port' => ['https://acme.atlassian.net:8443', false],
        ];
    }

    /**
     * A stored token is kept only for the server it was entered for.
     *
     * @dataProvider address_provider
     * @param string $siteurl New address.
     * @param bool $same Whether it is the same server.
     */
    public function test_token_stays_with_its_address(string $siteurl, bool $same): void {
        $this->resetAfterTest();
        $id = $this->make_site();
        $this->assertSame(!$same, site_repository::needs_secret($id, $siteurl));
        site_repository::save((object) ['id' => $id, 'name' => 'Acme', 'siteurl' => $siteurl, 'authtype' => 'apitoken',
            'email' => 'bot@acme.test', 'secret' => '', 'enabled' => 1]);
        $this->assertSame($same ? 'stored' : '', site_repository::get($id)->secret);
    }

    /**
     * A new site always needs a token.
     */
    public function test_new_site_needs_a_token(): void {
        $this->assertTrue(site_repository::needs_secret(0, 'https://acme.atlassian.net'));
    }

    /**
     * Deleting a site removes the account ids stored for it.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $keep = $this->make_site();
        $delete = $this->make_site();
        foreach ([$keep, $delete] as $siteid) {
            $DB->insert_record('local_confluencebridge_account', (object) [
                'userid' => 2, 'siteid' => $siteid, 'accountid' => 'acc-1', 'source' => 'manual', 'timecreated' => 1]);
            $DB->insert_record('local_confluencebridge_grant', (object) [
                'linkid' => 1, 'courseid' => 1, 'siteid' => $siteid, 'spacekey' => 'M1', 'subjecttype' => 'user',
                'identifier' => 'acc-1', 'operation' => 'read', 'target' => 'space', 'timecreated' => 1]);
        }
        $links = [];
        foreach ([$keep, $delete] as $siteid) {
            $links[$siteid] = $DB->insert_record('local_confluencebridge_link', (object) ['courseid' => 1, 'siteid' => $siteid]);
            $DB->insert_record('local_confluencebridge_page', (object) [
                'linkid' => $links[$siteid], 'pageid' => '5', 'title' => 'x', 'addedby' => 2]);
        }
        site_repository::delete($delete);
        $this->assertEquals([$links[$keep]], $DB->get_fieldset_select('local_confluencebridge_page', 'linkid', '1 = 1'));
        foreach (['local_confluencebridge_account', 'local_confluencebridge_grant', 'local_confluencebridge_link'] as $table) {
            $this->assertFalse($DB->record_exists($table, ['siteid' => $delete]));
            $this->assertTrue($DB->record_exists($table, ['siteid' => $keep]));
        }
        $this->assertFalse($DB->record_exists('local_confluencebridge_site', ['id' => $delete]));
    }
}
