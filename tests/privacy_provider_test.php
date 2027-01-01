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

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use local_confluencebridge\privacy\provider;

/**
 * Privacy provider tests.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Give a user an account mapping, a permission and two log rows.
     *
     * @param \stdClass $user The user.
     */
    private function add_data(\stdClass $user): void {
        global $DB;
        $now = time();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'A', 'siteurl' => 'https://a.atlassian.net', 'authtype' => 'apitoken', 'email' => 'x@y.test', 'secret' => '',
            'cloudid' => '', 'issuerid' => null, 'enabled' => 1, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('local_confluencebridge_account', (object) [
            'userid' => $user->id, 'siteid' => $siteid, 'accountid' => 'acc-1', 'source' => 'oauth', 'timecreated' => $now]);
        $DB->insert_record('local_confluencebridge_grant', (object) [
            'linkid' => 1, 'courseid' => 1, 'siteid' => $siteid, 'spacekey' => 'M1', 'userid' => $user->id,
            'subjecttype' => 'user', 'identifier' => 'acc-1', 'operation' => 'read', 'target' => 'space', 'timecreated' => $now]);
        foreach (['x', 'y'] as $message) {
            $DB->insert_record('local_confluencebridge_log', (object) [
                'userid' => $user->id, 'action' => 'sync', 'status' => 'ok', 'message' => $message, 'timecreated' => $now]);
        }
    }

    /**
     * What goes to Confluence is declared: the lookup sends the name, not the e-mail address.
     */
    public function test_metadata(): void {
        $items = provider::get_metadata(new \core_privacy\local\metadata\collection('local_confluencebridge'))->get_collection();
        $external = array_values(array_filter($items, static fn($item) => $item->get_name() === 'confluence'));
        $this->assertCount(1, $external);
        $this->assertSame(['accountid', 'fullname', 'coursedata'], array_keys($external[0]->get_privacy_fields()));
        foreach ($external[0]->get_privacy_fields() as $identifier) {
            $this->assertTrue(get_string_manager()->string_exists($identifier, 'local_confluencebridge'));
        }
    }

    /**
     * Users with data get the system context, others get none.
     */
    public function test_contexts(): void {
        $this->resetAfterTest();
        $with = $this->getDataGenerator()->create_user();
        $without = $this->getDataGenerator()->create_user();
        $this->add_data($with);
        $this->assertCount(1, provider::get_contexts_for_userid($with->id)->get_contextids());
        $this->assertCount(0, provider::get_contexts_for_userid($without->id)->get_contextids());
    }

    /**
     * Export contains the account mapping, the permissions and every log row.
     */
    public function test_export(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->add_data($user);
        $context = \context_system::instance();
        provider::export_user_data(new approved_contextlist($user, 'local_confluencebridge', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'local_confluencebridge')]);
        $this->assertSame('acc-1', $data->accounts[0]->accountid);
        $this->assertSame('M1', $data->permissions[0]->spacekey);
        $this->assertSame(['x', 'y'], array_column($data->log, 'message'));
    }

    /**
     * Deleting a user's data removes the mapping and the log rows, and leaves other users alone.
     */
    public function test_delete_for_user(): void {
        global $DB;
        $this->resetAfterTest();
        $a = $this->getDataGenerator()->create_user();
        $b = $this->getDataGenerator()->create_user();
        $this->add_data($a);
        $this->add_data($b);
        provider::delete_data_for_user(new approved_contextlist(
            $a,
            'local_confluencebridge',
            [\context_system::instance()->id]
        ));
        $this->assertFalse($DB->record_exists('local_confluencebridge_account', ['userid' => $a->id]));
        $this->assertTrue($DB->record_exists('local_confluencebridge_account', ['userid' => $b->id]));
        // The permission is no longer tied to the person, and waits to be removed from Confluence.
        $this->assertFalse($DB->record_exists('local_confluencebridge_grant', ['userid' => $a->id]));
        $this->assertSame(1, $DB->count_records_select('local_confluencebridge_grant', 'timereleased > 0'));
        $this->assertTrue($DB->record_exists('local_confluencebridge_grant', ['userid' => $b->id, 'timereleased' => 0]));
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\local_confluencebridge\task\revoke_access::class));
    }

    /**
     * Messages of the sync name accounts. After the deletion they no longer do, and messages about others stay complete.
     */
    public function test_delete_cleans_messages(): void {
        global $DB;
        $this->resetAfterTest();
        $users = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        array_map([$this, 'add_data'], $users);
        $DB->set_field('local_confluencebridge_account', 'accountid', '712020:ada_1', ['userid' => $users[0]->id]);
        $DB->set_field('local_confluencebridge_grant', 'identifier', '712020:old', ['userid' => $users[0]->id]);
        $messages = ['user 712020:ada_1: refused', 'user 712020:old: refused', 'user 712020:adaX1: refused'];
        foreach ($messages as $message) {
            \local_confluencebridge\local\logger::log('sync', 'warning', $message);
        }
        $context = \context_system::instance();
        provider::delete_data_for_users(new \core_privacy\local\request\approved_userlist(
            $context,
            'local_confluencebridge',
            [$users[0]->id]
        ));
        $left = $DB->get_fieldset_select('local_confluencebridge_log', 'message', "action = 'sync' AND userid IS NULL");
        sort($left);
        $this->assertSame(['user -: refused', 'user -: refused', 'user 712020:adaX1: refused'], $left);
    }
}
