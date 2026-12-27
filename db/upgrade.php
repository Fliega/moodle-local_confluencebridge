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

/**
 * Upgrade steps for local_confluencebridge.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Changes the database for newer versions.
 *
 * @param int $oldversion Installed version.
 * @return bool
 */
function xmldb_local_confluencebridge_upgrade($oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026122300) {
        $table = new xmldb_table('local_confluencebridge_link');
        $field = new xmldb_field('ownspace', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'spacekey');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('local_confluencebridge_grant');
        $fields = [
            new xmldb_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'linkid'),
            new xmldb_field('siteid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'courseid'),
            new xmldb_field('spacekey', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'siteid'),
            new xmldb_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'spacekey'),
            new xmldb_field('timereleased', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timecreated'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['courseid', 'userid'] as $name) {
            $index = new xmldb_index($name, XMLDB_INDEX_NOTUNIQUE, [$name]);
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }

        // Earlier versions did not record whether a space was created or already there, so the rule has to do.
        $select = "spaceid IS NOT NULL AND ruleid IN (SELECT id FROM {local_confluencebridge_rule} WHERE linkmode = 'ownspace')";
        $DB->set_field_select('local_confluencebridge_link', 'ownspace', 1, $select);

        // Permissions were recorded without the space and the person.
        $links = $DB->get_recordset('local_confluencebridge_link', null, 'id', 'id, courseid, siteid, spacekey');
        foreach ($links as $link) {
            $DB->execute('UPDATE {local_confluencebridge_grant} SET courseid = ?, siteid = ?, spacekey = ? WHERE linkid = ?', [
                $link->courseid, $link->siteid, $link->spacekey, $link->id]);
        }
        $links->close();
        $accounts = $DB->get_recordset('local_confluencebridge_account', null, 'id', 'id, userid, siteid, accountid');
        foreach ($accounts as $account) {
            $DB->set_field('local_confluencebridge_grant', 'userid', $account->userid, [
                'subjecttype' => 'user', 'siteid' => $account->siteid, 'identifier' => $account->accountid]);
        }
        $accounts->close();

        upgrade_plugin_savepoint(true, 2026122300, 'local', 'confluencebridge');
    }

    if ($oldversion < 2026122700) {
        // Connections of sites that were deleted. The panel of these courses could not be opened.
        \local_confluencebridge\local\site_repository::delete_links(
            'siteid NOT IN (SELECT id FROM {local_confluencebridge_site})'
        );

        upgrade_plugin_savepoint(true, 2026122700, 'local', 'confluencebridge');
    }

    return true;
}
