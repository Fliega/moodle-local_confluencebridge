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
 * Reads the "role map" an admin types into a rule, one line per role.
 *
 * Line format:  rolename:level            (users mode)
 *               rolename:level:groupname  (groups mode, group name may contain {shortname} etc.)
 * Empty lines and lines starting with # are ignored.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rolemap_parser {
    /**
     * Parse the text.
     *
     * @param string $text What the admin typed.
     * @param string $permmode "users" or "groups".
     * @return array With "entries" (role, level, group) and "errors" (messages with line numbers).
     */
    public static function parse(string $text, string $permmode): array {
        $entries = [];
        $errors = [];
        $lines = preg_split('/\R/', $text);
        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $row = $number + 1;
            $parts = array_map('trim', explode(':', $line, 3));
            $role = $parts[0];
            $level = $parts[1] ?? '';
            $group = $parts[2] ?? '';
            if (!preg_match('/^[a-z0-9_]+$/', $role)) {
                $errors[] = get_string('rolemap_role', 'local_confluencebridge', $row);
                continue;
            }
            if (!levels::valid($level)) {
                $errors[] = get_string('rolemap_level', 'local_confluencebridge', [
                    'line' => $row,
                    'levels' => implode(', ', levels::all()),
                ]);
                continue;
            }
            if ($permmode === 'groups' && $group === '') {
                $errors[] = get_string('rolemap_nogroup', 'local_confluencebridge', $row);
                continue;
            }
            if ($permmode === 'users' && $group !== '') {
                $errors[] = get_string('rolemap_group', 'local_confluencebridge', $row);
                continue;
            }
            $entries[] = ['role' => $role, 'level' => $level, 'group' => $group];
        }
        return ['entries' => $entries, 'errors' => $errors];
    }

    /**
     * Turn entries back into the text format, for editing.
     *
     * @param array $entries Entries with role, level and group.
     * @return string
     */
    public static function format(array $entries): string {
        $lines = [];
        foreach ($entries as $entry) {
            $line = $entry['role'] . ':' . $entry['level'];
            if (!empty($entry['group'])) {
                $line .= ':' . $entry['group'];
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }
}
