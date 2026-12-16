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

/**
 * Works out which Confluence space permissions to add and which to remove.
 *
 * The rule that keeps this safe: the plugin only ever removes permissions it granted
 * itself earlier. Anything a human set in Confluence is left alone.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class permission_planner {
    /**
     * Expand "this subject gets this level" into single permission rows.
     *
     * @param string $subjecttype user or group.
     * @param string $identifier Account id or group id.
     * @param string $level A level from the levels class.
     * @return array Rows with subjecttype, identifier, operation and target.
     */
    public static function expand(string $subjecttype, string $identifier, string $level): array {
        $rows = [];
        foreach (levels::operations($level) as [$operation, $target]) {
            $rows[] = [
                'subjecttype' => $subjecttype,
                'identifier' => $identifier,
                'operation' => $operation,
                'target' => $target,
            ];
        }
        return $rows;
    }

    /**
     * Unique string for a permission row.
     *
     * @param array $row Row with subjecttype, identifier, operation and target.
     * @return string
     */
    public static function key(array $row): string {
        return implode('|', [$row['subjecttype'], $row['identifier'], $row['operation'], $row['target']]);
    }

    /**
     * Compare what we want with what exists.
     *
     * @param array $desired Rows we want to exist.
     * @param array $actual Rows that exist now, each with an id.
     * @param array $managed Rows this plugin granted earlier.
     * @return array With "add" (rows), "remove" (actual rows incl. id) and "keep" (count).
     */
    public static function plan(array $desired, array $actual, array $managed): array {
        $desiredkeys = [];
        foreach ($desired as $row) {
            $desiredkeys[self::key($row)] = $row;
        }
        $actualkeys = [];
        foreach ($actual as $row) {
            $actualkeys[self::key($row)] = $row;
        }
        $managedkeys = [];
        foreach ($managed as $row) {
            $managedkeys[self::key($row)] = $row;
        }

        $add = [];
        $keep = 0;
        foreach ($desiredkeys as $key => $row) {
            if (isset($actualkeys[$key])) {
                $keep++;
            } else {
                $add[] = $row;
            }
        }
        $remove = [];
        foreach ($managedkeys as $key => $row) {
            if (!isset($desiredkeys[$key]) && isset($actualkeys[$key])) {
                $remove[] = $actualkeys[$key];
            }
        }
        return ['add' => $add, 'remove' => $remove, 'keep' => $keep];
    }
}
