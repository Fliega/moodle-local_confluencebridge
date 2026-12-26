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
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_linker {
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
        $link = $DB->get_record('local_confluencebridge_link', ['courseid' => $courseid]);
        if (!$link) {
            throw new \moodle_exception('error_nolink', 'local_confluencebridge');
        }
        $site = site_repository::get((int) $link->siteid);
        $sitehost = strtolower((string) parse_url($site->siteurl, PHP_URL_HOST));
        if ($parsed['host'] !== $sitehost) {
            throw new \moodle_exception('error_otherhost', 'local_confluencebridge', '', $sitehost);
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
}
