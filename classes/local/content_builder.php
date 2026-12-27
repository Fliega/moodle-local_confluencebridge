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
 * Builds Confluence "storage format" XHTML from plain Moodle data.
 *
 * Everything from Moodle is escaped. Nothing here touches the database.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_builder {
    /**
     * Escape text for XML.
     *
     * @param string $text Text.
     * @return string
     */
    public static function esc(string $text): string {
        // Control characters, for example from a word processor, are not allowed in XML: Confluence would refuse the whole page.
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', fix_utf8($text));
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * An info panel that tells editors this page is written by Moodle.
     *
     * @param string $message Text inside the panel.
     * @return string
     */
    public static function info_panel(string $message): string {
        return '<ac:structured-macro ac:name="info" ac:schema-version="1"><ac:rich-text-body><p>' .
            self::esc($message) . '</p></ac:rich-text-body></ac:structured-macro>';
    }

    /**
     * The page that is created for a course.
     *
     * Expected keys in $data: fullname, summary, courseurl, notice, and optionally
     * activities (list of section, name, type, url), participantcount and announcements
     * (list of subject, date, url).
     *
     * @param array $data Course data.
     * @param array $options Switches: activities, participants, announcements (all bool).
     * @return string
     */
    public static function course_page(array $data, array $options = []): string {
        $html = self::info_panel($data['notice'] ?? '');
        $html .= '<h2>' . self::esc($data['fullname'] ?? '') . '</h2>';
        if (!empty($data['summary'])) {
            $html .= '<p>' . nl2br(self::esc($data['summary'])) . '</p>';
        }
        if (!empty($data['courseurl'])) {
            $html .= '<p><a href="' . self::esc($data['courseurl']) . '">Open the course in Moodle</a></p>';
        }
        if (!empty($options['participants']) && isset($data['participantcount'])) {
            $html .= '<p>Participants: ' . (int) $data['participantcount'] . '</p>';
        }
        if (!empty($options['activities']) && !empty($data['activities'])) {
            $html .= '<h3>Activities</h3>' . self::activities_table($data['activities']);
        }
        if (!empty($options['announcements']) && !empty($data['announcements'])) {
            $html .= '<h3>Announcements</h3>' . self::announcements_list($data['announcements']);
        }
        return $html;
    }

    /**
     * Table of activities.
     *
     * @param array $activities List of arrays with section, name, type and url.
     * @return string
     */
    public static function activities_table(array $activities): string {
        $html = '<table><tbody><tr><th>Section</th><th>Activity</th><th>Type</th></tr>';
        foreach ($activities as $activity) {
            $name = self::esc($activity['name'] ?? '');
            if (!empty($activity['url'])) {
                $name = '<a href="' . self::esc($activity['url']) . '">' . $name . '</a>';
            }
            $html .= '<tr><td>' . self::esc($activity['section'] ?? '') . '</td><td>' . $name . '</td><td>' .
                self::esc($activity['type'] ?? '') . '</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * Bullet list of announcements.
     *
     * @param array $posts List of arrays with subject, date and url.
     * @return string
     */
    public static function announcements_list(array $posts): string {
        $html = '<ul>';
        foreach ($posts as $post) {
            $subject = self::esc($post['subject'] ?? '');
            if (!empty($post['url'])) {
                $subject = '<a href="' . self::esc($post['url']) . '">' . $subject . '</a>';
            }
            $html .= '<li>' . $subject . ' (' . self::esc($post['date'] ?? '') . ')</li>';
        }
        return $html . '</ul>';
    }

    /**
     * Short hash used to skip updates when nothing changed.
     *
     * @param string $storage Storage-format body.
     * @return string
     */
    public static function hash(string $storage): string {
        return sha1($storage);
    }
}
