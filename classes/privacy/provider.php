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

namespace local_confluencebridge\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_confluencebridge\local\grant_store;
use local_confluencebridge\local\logger;

/**
 * Privacy provider.
 *
 * Personal data lives in four tables, all stored in the system context, and flows to Confluence.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_confluencebridge_account', [
            'userid' => 'privacy:metadata:account:userid',
            'accountid' => 'privacy:metadata:account:accountid',
            'sourcehash' => 'privacy:metadata:account:sourcehash',
            'source' => 'privacy:metadata:account:source',
            'timecreated' => 'privacy:metadata:account:timecreated',
        ], 'privacy:metadata:account');
        $collection->add_database_table('local_confluencebridge_page', [
            'addedby' => 'privacy:metadata:page:addedby',
            'title' => 'privacy:metadata:page:title',
            'timecreated' => 'privacy:metadata:page:timecreated',
        ], 'privacy:metadata:page');
        $collection->add_database_table(grant_store::TABLE, [
            'userid' => 'privacy:metadata:grant:userid',
            'identifier' => 'privacy:metadata:grant:identifier',
            'spacekey' => 'privacy:metadata:grant:spacekey',
            'operation' => 'privacy:metadata:grant:operation',
            'target' => 'privacy:metadata:grant:target',
            'timecreated' => 'privacy:metadata:grant:timecreated',
            'timereleased' => 'privacy:metadata:grant:timereleased',
        ], 'privacy:metadata:grant');
        $collection->add_database_table('local_confluencebridge_log', [
            'userid' => 'privacy:metadata:log:userid',
            'message' => 'privacy:metadata:log:message',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_external_location_link('confluence', [
            'accountid' => 'privacy:metadata:confluence:accountid',
            'fullname' => 'privacy:metadata:confluence:fullname',
            'coursedata' => 'privacy:metadata:confluence:coursedata',
        ], 'privacy:metadata:confluence');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        $has = $DB->record_exists('local_confluencebridge_account', ['userid' => $userid])
            || $DB->record_exists('local_confluencebridge_page', ['addedby' => $userid])
            || $DB->record_exists(grant_store::TABLE, ['userid' => $userid])
            || $DB->record_exists('local_confluencebridge_log', ['userid' => $userid]);
        if ($has) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_confluencebridge_account}', []);
        $userlist->add_from_sql('addedby', 'SELECT addedby FROM {local_confluencebridge_page}', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_confluencebridge_grant} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_confluencebridge_log} WHERE userid IS NOT NULL', []);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        $context = \context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $data = [
            'accounts' => array_values($DB->get_records(
                'local_confluencebridge_account',
                ['userid' => $userid],
                'id',
                'id, siteid, accountid, source, timecreated'
            )),
            'linkedpages' => array_values($DB->get_records(
                'local_confluencebridge_page',
                ['addedby' => $userid],
                'id',
                'id, pageid, title, timecreated'
            )),
            'permissions' => array_values($DB->get_records(
                grant_store::TABLE,
                ['userid' => $userid],
                'id',
                'id, siteid, spacekey, identifier, operation, target, timecreated, timereleased'
            )),
            'log' => array_values($DB->get_records(
                'local_confluencebridge_log',
                ['userid' => $userid],
                'id',
                'id, action, status, message, timecreated'
            )),
        ];
        writer::with_context($context)->export_data([get_string('pluginname', 'local_confluencebridge')], (object) $data);
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->delete_records('local_confluencebridge_account');
            $DB->delete_records('local_confluencebridge_log');
            $DB->set_field('local_confluencebridge_page', 'addedby', 0);
            grant_store::release_users(null);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        self::forget_accounts('= :userid', ['userid' => $userid]);
        $DB->delete_records('local_confluencebridge_account', ['userid' => $userid]);
        $DB->delete_records('local_confluencebridge_log', ['userid' => $userid]);
        $DB->set_field('local_confluencebridge_page', 'addedby', 0, ['addedby' => $userid]);
        grant_store::release_users([(int) $userid]);
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        self::forget_accounts($insql, $params);
        $DB->delete_records_select('local_confluencebridge_account', "userid $insql", $params);
        $DB->delete_records_select('local_confluencebridge_log', "userid $insql", $params);
        $DB->set_field_select('local_confluencebridge_page', 'addedby', 0, "addedby $insql", $params);
        grant_store::release_users($userlist->get_userids());
    }

    /**
     * Take the accounts of people out of log messages that belong to somebody else or to nobody.
     *
     * @param string $condition SQL condition for the user id.
     * @param array $params Its parameters.
     * @return void
     */
    private static function forget_accounts(string $condition, array $params): void {
        global $DB;
        $people = "subjecttype = 'user' AND userid $condition";
        logger::forget_accounts(array_merge(
            $DB->get_fieldset_select('local_confluencebridge_account', 'accountid', "userid $condition", $params),
            $DB->get_fieldset_select(grant_store::TABLE, 'DISTINCT identifier', $people, $params)
        ));
    }
}
