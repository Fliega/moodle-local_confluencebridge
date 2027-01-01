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

/**
 * Links an extra Confluence page to a course, after checking scope.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_linker {
    /**
     * Key of the space that holds a page.
     *
     * @param \stdClass $site Site row.
     * @param string $pageid Page id.
     * @return string
     * @throws \moodle_exception
     */
    private static function space_of_page(\stdClass $site, string $pageid): string {
        $client = site_repository::client_for($site);
        try {
            $spaceid = (string) ($client->get_page($pageid)['spaceId'] ?? '');
            return (string) ($client->get_space($spaceid)['key'] ?? '');
        } catch (api_exception $e) {
            throw new \moodle_exception('error_pagenotreadable', 'local_confluencebridge', '', $e->getMessage());
        }
    }

    /**
     * The connection a course uses now. A course has one for each site it was connected to; the last one synchronised counts.
     *
     * @param int $courseid Course id.
     * @return \stdClass|null
     */
    public static function current_link(int $courseid): ?\stdClass {
        global $DB;
        $newest = 'timemodified DESC, id DESC';
        $links = $DB->get_records('local_confluencebridge_link', ['courseid' => $courseid], $newest, '*', 0, 1);
        return reset($links) ?: null;
    }

    /**
     * Link a page.
     *
     * @param int $courseid Course id.
     * @param string $url Page URL pasted by the teacher.
     * @param int $userid Teacher id.
     * @return \stdClass The page row.
     * @throws \moodle_exception With a language string key that explains what is wrong.
     */
    public static function link(int $courseid, string $url, int $userid): \stdClass {
        global $DB;
        $parsed = url_parser::parse($url);
        if (!$parsed || empty($parsed['pageid'])) {
            throw new \moodle_exception('error_badurl', 'local_confluencebridge');
        }
        $link = self::current_link($courseid);
        if (!$link) {
            throw new \moodle_exception('error_nolink', 'local_confluencebridge');
        }
        $site = site_repository::get((int) $link->siteid);
        $sitehost = strtolower((string) parse_url($site->siteurl, PHP_URL_HOST));
        if ($parsed['host'] !== $sitehost) {
            throw new \moodle_exception('error_otherhost', 'local_confluencebridge', '', $sitehost);
        }
        if (empty($parsed['spacekey'])) {
            // The address with only the number of the page.
            $parsed['spacekey'] = self::space_of_page($site, (string) $parsed['pageid']);
        }
        $rule = $DB->get_record('local_confluencebridge_rule', ['id' => $link->ruleid]);
        $allowed = $rule ? array_filter(array_map('trim', explode(',', (string) $rule->allowedspaces))) : [];
        if (!scope_guard::space_allowed((string) $parsed['spacekey'], (string) $link->spacekey, $allowed)) {
            throw new \moodle_exception('error_outofscope', 'local_confluencebridge', '', strtoupper((string) $parsed['spacekey']));
        }
        $client = site_repository::client_for($site);
        try {
            $page = $client->get_page($parsed['pageid']);
            $space = strcasecmp((string) $parsed['spacekey'], (string) $link->spacekey) === 0
                ? ['id' => $link->spaceid] : $client->get_space_by_key((string) $parsed['spacekey']);
        } catch (api_exception $e) {
            throw new \moodle_exception('error_pagenotreadable', 'local_confluencebridge', '', $e->getMessage());
        }
        // The URL only claims a space. The page itself must really live in it.
        if (!$space || (string) ($page['spaceId'] ?? '') !== (string) $space['id']) {
            throw new \moodle_exception('error_outofscope', 'local_confluencebridge', '', strtoupper((string) $parsed['spacekey']));
        }
        if (!page_reader::is_published($page)) {
            throw new \moodle_exception('error_pagenotpublished', 'local_confluencebridge');
        }
        $existing = $DB->get_record('local_confluencebridge_page', ['linkid' => $link->id, 'pageid' => $parsed['pageid']]);
        if ($existing) {
            return $existing;
        }
        $record = (object) [
            'linkid' => $link->id,
            'pageid' => (string) $parsed['pageid'],
            'title' => (string) ($page['title'] ?? $parsed['pageid']),
            'url' => $url,
            'addedby' => $userid,
            'timecreated' => time(),
        ];
        $record->id = $DB->insert_record('local_confluencebridge_page', $record);
        logger::log(
            'linkpage',
            logger::OK,
            get_string('sync_pagelinked', 'local_confluencebridge', ['id' => $record->pageid, 'title' => $record->title]),
            $courseid,
            (int) $site->id,
            $userid
        );
        return $record;
    }

    /**
     * Take a linked page off a course. The page in Confluence stays as it is.
     *
     * @param int $courseid Course id.
     * @param string $pageid Page id in Confluence.
     * @param int $userid Teacher id.
     * @return bool Whether the page was linked to the course.
     */
    public static function unlink(int $courseid, string $pageid, int $userid): bool {
        global $DB;
        $link = self::current_link($courseid);
        $page = $link ? $DB->get_record('local_confluencebridge_page', ['linkid' => $link->id, 'pageid' => $pageid]) : false;
        if (!$page) {
            return false;
        }
        $DB->delete_records('local_confluencebridge_page', ['id' => $page->id]);
        logger::log(
            'unlinkpage',
            logger::OK,
            get_string('sync_pageunlinked', 'local_confluencebridge', ['id' => $page->pageid, 'title' => $page->title]),
            $courseid,
            (int) $link->siteid,
            $userid
        );
        return true;
    }
}
