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

namespace local_confluencebridge\local;

use local_confluencebridge\api\api_exception;
use local_confluencebridge\api\client;
use local_confluencebridge\task\revoke_access;

/**
 * The record of the space permissions Moodle gave, and the way to take them back.
 *
 * A permission that is no longer wanted because its course, rule or space is gone is first marked as released. Its row
 * is deleted only after Confluence has removed the permission, so nothing is forgotten while Confluence cannot be reached.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grant_store {
    /** @var string Table name. */
    public const TABLE = 'local_confluencebridge_grant';

    /** @var int Seconds after which a space that cannot be found is taken as deleted. */
    private const GIVE_UP = 30 * DAYSECS;

    /** @var int Seconds in which Confluence may still carry out a request whose answer got lost. */
    public const LATE = HOURSECS;

    /**
     * Condition for the permissions of a course that are in use, except those in the space to keep.
     *
     * @param int $courseid Course id.
     * @param int|null $keepsiteid Site to keep, null for none.
     * @param string|null $keepspacekey Space to keep on that site, null for all.
     * @return array SQL and parameters.
     */
    private static function unwanted(int $courseid, ?int $keepsiteid, ?string $keepspacekey): array {
        $select = 'courseid = :courseid AND timereleased = 0';
        $params = ['courseid' => $courseid];
        if ($keepsiteid !== null) {
            $params['siteid'] = $keepsiteid;
            if ($keepspacekey === null) {
                $select .= ' AND siteid <> :siteid';
            } else {
                $select .= ' AND (siteid <> :siteid OR spacekey IS NULL OR spacekey <> :spacekey)';
                $params['spacekey'] = $keepspacekey;
            }
        }
        return [$select, $params];
    }

    /**
     * How many permissions of a course release() would give up.
     *
     * @param int $courseid Course id.
     * @param int|null $keepsiteid Site to keep, null for none.
     * @param string|null $keepspacekey Space to keep on that site, null for all.
     * @return int
     */
    public static function count_unwanted(int $courseid, ?int $keepsiteid = null, ?string $keepspacekey = null): int {
        global $DB;
        [$select, $params] = self::unwanted($courseid, $keepsiteid, $keepspacekey);
        return $DB->count_records_select(self::TABLE, $select, $params);
    }

    /**
     * Give up the permissions of a course, except those in the space to keep. A task removes them from Confluence.
     *
     * @param int $courseid Course id.
     * @param int|null $keepsiteid Site to keep, null for none.
     * @param string|null $keepspacekey Space to keep on that site, null for all.
     * @return int Number of permissions.
     */
    public static function release(int $courseid, ?int $keepsiteid = null, ?string $keepspacekey = null): int {
        global $DB;
        $count = self::count_unwanted($courseid, $keepsiteid, $keepspacekey);
        if ($count) {
            [$select, $params] = self::unwanted($courseid, $keepsiteid, $keepspacekey);
            $DB->set_field_select(self::TABLE, 'timereleased', time(), $select, $params);
            revoke_access::queue();
        }
        return $count;
    }

    /**
     * Give up the permissions of courses that no longer exist. A sync that was running when its course was deleted records
     * more of them afterwards.
     *
     * @return void
     */
    public static function release_deleted_courses(): void {
        global $DB;
        $select = 'timereleased = 0 AND NOT EXISTS (SELECT 1 FROM {course} c WHERE c.id = {' . self::TABLE . '}.courseid)';
        $courseids = $DB->get_fieldset_select(self::TABLE, 'DISTINCT courseid', $select);
        foreach ($courseids as $courseid) {
            self::release((int) $courseid);
        }
    }

    /**
     * Give up the permissions of people whose data is erased. The account id stays until Confluence has removed them.
     *
     * @param int[]|null $userids User ids, null for everybody.
     * @return void
     */
    public static function release_users(?array $userids): void {
        global $DB;
        if ($userids === []) {
            return;
        }
        [$select, $params] = ["subjecttype = 'user'", []];
        if ($userids !== null) {
            [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $select .= " AND userid $insql";
        }
        if (!$DB->record_exists_select(self::TABLE, $select, $params)) {
            return;
        }
        $DB->set_field_select(self::TABLE, 'timereleased', time(), "$select AND timereleased = 0", $params);
        $DB->set_field_select(self::TABLE, 'userid', 0, $select, $params);
        revoke_access::queue();
    }

    /**
     * Is there anything the task has to remove from Confluence?
     *
     * @return bool
     */
    public static function has_released(): bool {
        global $DB;
        return $DB->record_exists_select(self::TABLE, 'timereleased > 0');
    }

    /**
     * Record a permission for a course.
     *
     * @param \stdClass $link Link row.
     * @param array $row Permission with subjecttype, identifier, operation and target, and userid for a person.
     * @return void
     */
    public static function add(\stdClass $link, array $row): void {
        global $DB;
        $record = self::fields($row) + ['linkid' => $link->id, 'timereleased' => 0];
        if (!$DB->record_exists(self::TABLE, $record)) {
            $DB->insert_record(self::TABLE, (object) ($record + [
                'courseid' => $link->courseid,
                'siteid' => $link->siteid,
                'spacekey' => $link->spacekey,
                'userid' => $row['userid'] ?? 0,
                'timecreated' => time(),
            ]));
        }
    }

    /**
     * Forget a permission that Confluence has refused to give.
     *
     * @param \stdClass $link Link row.
     * @param array $row Permission.
     * @return void
     */
    public static function forget(\stdClass $link, array $row): void {
        global $DB;
        $DB->delete_records(self::TABLE, self::fields($row) + ['linkid' => $link->id, 'timereleased' => 0]);
    }

    /**
     * Keys of all permissions in a space that Moodle gave, for any course.
     *
     * @param int $siteid Site id.
     * @param string $spacekey Space key.
     * @return array Permission key => true.
     */
    public static function given(int $siteid, string $spacekey): array {
        global $DB;
        $keys = [];
        foreach ($DB->get_records(self::TABLE, ['siteid' => $siteid, 'spacekey' => $spacekey]) as $row) {
            $keys[permission_planner::key((array) $row)] = true;
        }
        return $keys;
    }

    /**
     * Take back a permission that a course no longer needs. It stays in Confluence if another course needs it.
     *
     * @param client $client API client.
     * @param \stdClass $link Link row.
     * @param array $row Permission as Confluence lists it.
     * @return void
     * @throws api_exception
     */
    public static function remove(client $client, \stdClass $link, array $row): void {
        $select = 'siteid = :siteid AND spacekey = :spacekey AND timereleased = 0 AND linkid <> :linkid';
        if (!self::in_use($select, ['siteid' => $link->siteid, 'spacekey' => $link->spacekey, 'linkid' => $link->id], $row)) {
            self::remove_from_space($client, (string) $link->spacekey, $row);
        }
        self::forget($link, $row);
    }

    /**
     * Remove all released permissions from Confluence. What fails is tried again the next time.
     *
     * @return int Seconds after which the rest should follow because Confluence limits the number of requests, otherwise 0.
     */
    public static function revoke_released(): int {
        global $DB;
        $wait = 0;
        $guards = [];
        $stopped = [];
        $spaces = [];
        foreach ($DB->get_records_select(self::TABLE, 'timereleased > 0', null, 'id') as $row) {
            $spaces[$row->siteid . '|' . $row->spacekey][] = $row;
        }
        // Another order every time, so that lasting failures do not always stand before the same others.
        shuffle($spaces);
        foreach ($spaces as $rows) {
            $siteid = $rows[0]->siteid;
            if (isset($stopped[$siteid])) {
                continue;
            }
            $site = $DB->get_record('local_confluencebridge_site', ['id' => $rows[0]->siteid]);
            if (!$site) {
                $DB->delete_records_list(self::TABLE, 'id', array_column($rows, 'id'));
            } else if (get_config('local_confluencebridge', 'dryrun')) {
                $message = get_string('sync_revokedry', 'local_confluencebridge', [
                    'count' => count($rows),
                    'space' => $rows[0]->spacekey,
                ]);
                logger::log('revoke', logger::DRYRUN, $message, null, (int) $site->id);
            } else if ($site->enabled) {
                $guards[$siteid] ??= new outage_guard();
                $problem = self::revoke_in_space($site, (string) $rows[0]->spacekey, $rows, $guards[$siteid]);
                if ($problem) {
                    $stopped[$siteid] = true;
                    $wait = max($wait, $problem->status === 429 ? $problem->wait() : 0);
                }
            }
        }
        return $wait;
    }

    /**
     * Remove released permissions from one space.
     *
     * @param \stdClass $site Site row.
     * @param string $spacekey Space key.
     * @param \stdClass[] $rows Released rows of this space.
     * @param outage_guard $guard Failures of the whole site.
     * @return api_exception|null The problem that also stops the work for the other spaces of the site.
     */
    private static function revoke_in_space(
        \stdClass $site,
        string $spacekey,
        array $rows,
        outage_guard $guard
    ): ?api_exception {
        global $DB;
        $actual = [];
        try {
            $client = site_repository::client_for($site);
            foreach ($client->get_space_permissions($spacekey) as $permission) {
                $actual[permission_planner::key($permission)] = $permission;
            }
            $guard->answered();
        } catch (\Throwable $e) {
            $message = get_string('sync_revokeerror', 'local_confluencebridge', [
                'space' => $spacekey,
                'problem' => $e->getMessage(),
            ]);
            $oldest = min(array_column($rows, 'timereleased'));
            if ($e instanceof api_exception && $e->status === 404 && $oldest < time() - self::GIVE_UP) {
                $DB->delete_records_list(self::TABLE, 'id', array_column($rows, 'id'));
                $message .= ' ' . get_string('sync_revokegiveup', 'local_confluencebridge');
            }
            logger::log('revoke', logger::WARNING, $message, null, (int) $site->id);
            return $e instanceof api_exception && $guard->stops($e) ? $e : null;
        }
        $removed = $failed = 0;
        $problem = null;
        $gone = [];
        shuffle($rows);
        foreach ($rows as $done => $row) {
            $permission = (array) $row;
            $key = permission_planner::key($permission);
            $select = 'siteid = :siteid AND spacekey = :spacekey AND timereleased = 0';
            $wanted = self::in_use($select, ['siteid' => $site->id, 'spacekey' => $spacekey], $permission);
            if (!isset($actual[$key]) && !isset($gone[$key]) && !$wanted && $row->timecreated >= time() - self::LATE) {
                // Its request may still be carried out. The nightly task looks again.
                continue;
            }
            if (isset($actual[$key]) && !$wanted) {
                try {
                    self::remove_from_space($client, $spacekey, $actual[$key]);
                    $guard->answered();
                    unset($actual[$key]);
                    $gone[$key] = true;
                    $removed++;
                } catch (api_exception $e) {
                    if ($guard->stops($e)) {
                        $failed += count($rows) - $done;
                        $problem = $e;
                        break;
                    }
                    $failed++;
                    continue;
                }
            }
            $DB->delete_records(self::TABLE, ['id' => $row->id]);
        }
        $message = get_string('sync_revoked', 'local_confluencebridge', ['count' => $removed, 'space' => $spacekey]);
        if ($failed) {
            $message .= ' ' . get_string('sync_revokefailed', 'local_confluencebridge', $failed);
        }
        logger::log('revoke', $failed ? logger::WARNING : logger::OK, $message, null, (int) $site->id);
        return $problem;
    }

    /**
     * Remove a permission. If Confluence does not know it any more, that is fine too.
     *
     * @param client $client API client.
     * @param string $spacekey Space key.
     * @param array $row Permission as Confluence lists it.
     * @return void
     * @throws api_exception
     */
    private static function remove_from_space(client $client, string $spacekey, array $row): void {
        try {
            $client->remove_space_permission($spacekey, (string) $row['id']);
        } catch (api_exception $e) {
            if ($e->status !== 404) {
                throw $e;
            }
            // The account may also have lost its view of the space, so look whether the permission is really gone.
            $left = array_map([permission_planner::class, 'key'], $client->get_space_permissions($spacekey));
            if (in_array(permission_planner::key($row), $left, true)) {
                throw $e;
            }
        }
    }

    /**
     * Whether a permission is recorded in rows that meet a condition.
     *
     * @param string $select SQL with named parameters.
     * @param array $params Parameters.
     * @param array $row Permission.
     * @return bool
     */
    private static function in_use(string $select, array $params, array $row): bool {
        global $DB;
        $select .= ' AND subjecttype = :subjecttype AND identifier = :identifier AND operation = :operation AND target = :target';
        return $DB->record_exists_select(self::TABLE, $select, $params + self::fields($row));
    }

    /**
     * The fields that identify a permission in a space.
     *
     * @param array $row Permission.
     * @return array
     */
    private static function fields(array $row): array {
        return array_intersect_key($row, array_flip(['subjecttype', 'identifier', 'operation', 'target']));
    }
}
