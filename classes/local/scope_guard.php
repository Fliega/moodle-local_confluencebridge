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
 * Decides which Confluence spaces a course may link to. This is the scope check.
 *
 * A course may reach its own space plus the spaces its rule lists under "allowed spaces".
 * Nothing else, however the URL was typed.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scope_guard {
    /**
     * Is this space inside the course's scope?
     *
     * @param string $spacekey Space key from the URL.
     * @param string $ownspacekey The course's own space key (may be empty).
     * @param string[] $allowed Extra space keys from the rule.
     * @return bool
     */
    public static function space_allowed(string $spacekey, string $ownspacekey, array $allowed): bool {
        $spacekey = strtolower(trim($spacekey));
        if ($spacekey === '') {
            return false;
        }
        $keys = array_map(fn($k) => strtolower(trim($k)), array_merge([$ownspacekey], $allowed));
        return in_array($spacekey, array_filter($keys), true);
    }

    /**
     * May a page be shown inside a course?
     *
     * Only the course's own page and pages a teacher linked explicitly.
     *
     * @param string $pageid Page id requested.
     * @param string|null $rootpageid The course's own page.
     * @param string[] $linkedpageids Pages linked by teachers.
     * @return bool
     */
    public static function page_allowed(string $pageid, ?string $rootpageid, array $linkedpageids): bool {
        if ($pageid === '' || !ctype_digit($pageid)) {
            return false;
        }
        return ($rootpageid !== null && $rootpageid !== '' && $pageid === (string) $rootpageid)
            || in_array($pageid, array_map('strval', $linkedpageids), true);
    }
}
