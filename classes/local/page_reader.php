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
 * Reads linked Confluence pages with the site's service account.
 *
 * Administrators can shorten the list of spaces, and pages can move, so the space is checked again when a page is shown.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_reader {
    /**
     * Read a page that is linked to a course.
     *
     * @param \stdClass $link Link row of the course.
     * @param string $pageid Page id, already checked with scope_guard::page_allowed().
     * @return array With title, html and external (address in Confluence).
     * @throws \moodle_exception When the page cannot be read, or is in a space the course may not use.
     */
    public static function read(\stdClass $link, string $pageid): array {
        $site = site_repository::get((int) $link->siteid);
        $cache = \cache::make('local_confluencebridge', 'pagecontent');
        $data = $cache->get($site->id . '_' . $pageid);
        if ($data === false) {
            $page = site_repository::client_for($site)->get_page($pageid, 'view');
            if (!self::is_published($page)) {
                throw new \moodle_exception('error_pagenotpublished', 'local_confluencebridge');
            }
            $base = (string) ($page['_links']['base'] ?? '');
            $base = preg_match('~^https://~i', $base) ? $base : $site->siteurl . '/wiki';
            $data = json_encode([
                'title' => $page['title'] ?? $pageid,
                'html' => self::complete_links((string) ($page['body']['view']['value'] ?? ''), $site->siteurl),
                'external' => $base . ($page['_links']['webui'] ?? ''),
                'spaceid' => (string) ($page['spaceId'] ?? ''),
            ]);
            $cache->set($site->id . '_' . $pageid, $data);
        }
        $page = json_decode($data, true);
        // Moodle writes the course's own page itself.
        if ($pageid !== (string) $link->rootpageid && !self::space_allowed($link, $site, $page['spaceid'])) {
            throw new \moodle_exception('error_pageoutofscope', 'local_confluencebridge');
        }
        return $page;
    }

    /**
     * Whether a page can be read in Confluence. Its interface also returns drafts and pages in the trash.
     *
     * @param array $page Page as Confluence returns it.
     * @return bool
     */
    public static function is_published(array $page): bool {
        return in_array($page['status'] ?? 'current', ['current', 'archived'], true);
    }

    /**
     * Links inside Confluence have no server name. In Moodle they would lead to a page that does not exist there.
     *
     * @param string $html Page as shown in Confluence.
     * @param string $siteurl Address of the site.
     * @return string
     */
    private static function complete_links(string $html, string $siteurl): string {
        $server = s(preg_replace('~^(https://[^/]+).*$~i', '$1', $siteurl));
        return preg_replace_callback('~<a\s[^>]*>~i', static fn(array $tag): string => preg_replace(
            '~(\shref\s*=\s*["\'])/(?!/)~i',
            '${1}' . $server . '/',
            $tag[0]
        ), $html) ?? $html;
    }

    /**
     * Is this the course's own space or one that the rule lists?
     *
     * @param \stdClass $link Link row of the course.
     * @param \stdClass $site Site row.
     * @param string $spaceid Id of the space that holds the page.
     * @return bool
     */
    private static function space_allowed(\stdClass $link, \stdClass $site, string $spaceid): bool {
        global $DB;
        if (!ctype_digit($spaceid)) {
            return false;
        }
        if ($spaceid === (string) $link->spaceid) {
            return true;
        }
        $list = (string) $DB->get_field('local_confluencebridge_rule', 'allowedspaces', ['id' => $link->ruleid]);
        $allowed = array_filter(array_map('trim', explode(',', $list)));
        if (!$allowed) {
            return false;
        }
        $cache = \cache::make('local_confluencebridge', 'pagecontent');
        $key = $cache->get("space_{$site->id}_{$spaceid}");
        if ($key === false) {
            $key = (string) (site_repository::client_for($site)->get_space($spaceid)['key'] ?? '');
            $cache->set("space_{$site->id}_{$spaceid}", $key);
        }
        return scope_guard::space_allowed($key, '', $allowed);
    }
}
