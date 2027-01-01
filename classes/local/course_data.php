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
 * Collects the Moodle facts that get published to Confluence.
 *
 * Only course-level information is read. No grades and no names of students.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_data {
    /**
     * Gather the data for one course, in the language of the course or else of the site.
     *
     * The language of the person who started the sync does not count: the page is for everybody, and it would be written
     * again each time that somebody with another language, or the nightly task, comes along.
     *
     * @param \stdClass $course Course record.
     * @param array $options Publish options (activities, participants, announcements).
     * @return array
     */
    public static function collect(\stdClass $course, array $options): array {
        return self::in_language_of($course, static fn(): array => self::read($course, $options));
    }

    /**
     * Do something in the language of the course or else of the site.
     *
     * @param \stdClass $course Course record.
     * @param \Closure $work What to do.
     * @return array What it returns.
     */
    public static function in_language_of(\stdClass $course, \Closure $work): array {
        global $CFG;
        $before = force_current_language(!empty($course->lang) ? $course->lang : $CFG->lang);
        try {
            return $work();
        } finally {
            force_current_language($before);
        }
    }

    /**
     * A name in the current language, as plain text.
     *
     * The filters run only for names in several languages, because they cut others such as "p<0.05" at the sign.
     *
     * @param string $name Name as it is stored.
     * @param int $courseid Course it belongs to.
     * @return string
     */
    public static function name(string $name, int $courseid): string {
        if (preg_match('~<(?:span|lang)\b|\{mlang\b~i', $name)) {
            $name = format_string($name, true, ['context' => \context_course::instance($courseid)]);
        }
        return self::plain($name);
    }

    /**
     * Read the data for one course in the current language.
     *
     * @param \stdClass $course Course record.
     * @param array $options Publish options (activities, participants, announcements).
     * @return array
     */
    private static function read(\stdClass $course, array $options): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $data = [
            'fullname' => self::name($course->fullname, (int) $course->id),
            'shortname' => $course->shortname,
            'summary' => trim(content_to_text($course->summary ?? '', (int) ($course->summaryformat ?? FORMAT_HTML))),
            'courseurl' => (new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false),
            'notice' => get_string('pagenotice', 'local_confluencebridge'),
            'labels' => [
                'open' => get_string('pageopencourse', 'local_confluencebridge'),
                'participants' => get_string('participants'),
                'activities' => get_string('activities'),
                'announcements' => get_string('namenews', 'forum'),
                'section' => get_string('section'),
                'activity' => get_string('activity'),
                'type' => get_string('pagetype', 'local_confluencebridge'),
            ],
        ];
        if (!empty($options['participants'])) {
            $context = \context_course::instance($course->id);
            $data['participantcount'] = count_enrolled_users($context);
        }
        if (!empty($options['activities'])) {
            $data['activities'] = [];
            $modinfo = get_fast_modinfo($course);
            foreach ($modinfo->get_cms() as $cm) {
                if (!self::is_public($cm)) {
                    continue;
                }
                $data['activities'][] = [
                    'section' => self::plain(get_section_name($course, $cm->sectionnum)),
                    'name' => self::name($cm->name, (int) $course->id),
                    'type' => $cm->get_module_type_name(),
                    'url' => $cm->url ? $cm->url->out(false) : '',
                ];
            }
        }
        if (!empty($options['announcements'])) {
            $data['announcements'] = [];
            $forums = array_filter(get_fast_modinfo($course)->get_instances_of('forum'), [self::class, 'is_public']);
            // Without public forums nothing is found: no forum has the id 0.
            [$insql, $params] = $DB->get_in_or_equal(array_keys($forums) ?: [0], SQL_PARAMS_NAMED);
            // Only what everybody in the course can read now, not posts for a group or for later.
            $sql = "SELECT d.id, d.name, d.timemodified
                      FROM {forum_discussions} d
                      JOIN {forum} f ON f.id = d.forum
                     WHERE f.id $insql AND f.type = 'news' AND d.groupid = -1
                           AND d.timestart <= :started AND (d.timeend = 0 OR d.timeend > :now)
                  ORDER BY d.timemodified DESC, d.id DESC";
            $params += ['started' => time(), 'now' => time()];
            foreach ($DB->get_records_sql($sql, $params, 0, 5) as $post) {
                $data['announcements'][] = [
                    'subject' => self::name($post->name, (int) $course->id),
                    'date' => userdate($post->timemodified, '%d %B %Y', \core_date::get_server_timezone()),
                    'url' => (new \moodle_url('/mod/forum/discuss.php', ['d' => $post->id]))->out(false),
                ];
            }
        }
        return $data;
    }

    /**
     * Whether everybody in the course can see an activity on the course page.
     *
     * @param \cm_info $cm Activity.
     * @return bool
     */
    private static function is_public(\cm_info $cm): bool {
        global $CFG;
        $section = $cm->get_section_info();
        if (!$cm->visible || !$cm->visibleoncoursepage || $cm->deletioninprogress || !$section->visible) {
            return false;
        }
        if (!empty($CFG->enableavailability) && ($cm->availability || $section->availability)) {
            return false;
        }
        // A subsection is as public as the activity it belongs to.
        if ($section->component === 'mod_subsection') {
            $subsection = $cm->get_modinfo()->get_instances_of('subsection')[$section->itemid] ?? null;
            return $subsection && self::is_public($subsection);
        }
        return true;
    }

    /**
     * Plain text of a name that Moodle has already escaped. The page body escapes everything itself.
     *
     * @param string $html
     * @return string
     */
    public static function plain(string $html): string {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
