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
 * Reads a pasted Confluence page URL.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class url_parser {
    /**
     * Extract host, space key and page id from a Confluence Cloud URL.
     *
     * Understands /wiki/spaces/KEY/pages/ID/Title, /wiki/spaces/KEY/overview and
     * /wiki/pages/viewpage.action?pageId=ID. Short links (/wiki/x/...) cannot be resolved
     * without a network call and return null.
     *
     * @param string $url The URL.
     * @return array|null With host, spacekey (may be null) and pageid (may be null), or null.
     */
    public static function parse(string $url): ?array {
        $parts = parse_url(trim($url));
        if (!$parts || empty($parts['host']) || empty($parts['path'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if ($scheme !== 'https') {
            return null;
        }
        $path = $parts['path'];
        if (strpos($path, '/wiki/') !== 0) {
            return null;
        }
        $result = ['host' => strtolower($parts['host']), 'spacekey' => null, 'pageid' => null];
        if (preg_match('#^/wiki/spaces/([A-Za-z0-9~._-]+)(?:/pages/(\d+))?#', $path, $m)) {
            $result['spacekey'] = $m[1];
            $result['pageid'] = $m[2] ?? null;
            return $result;
        }
        if ($path === '/wiki/pages/viewpage.action' && !empty($parts['query'])) {
            parse_str($parts['query'], $query);
            if (!empty($query['pageId']) && ctype_digit((string) $query['pageId'])) {
                $result['pageid'] = (string) $query['pageId'];
                return $result;
            }
        }
        return null;
    }
}
