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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps that put a connected course into the database. Confluence itself is not asked.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_confluencebridge extends behat_base {
    /**
     * Connects a course to a space, with one linked page.
     *
     * @Given the course :shortname is connected to the Confluence space :space with the page :title
     * @param string $shortname Short name of the course.
     * @param string $space Key of the space.
     * @param string $title Title of the linked page.
     */
    public function the_course_is_connected(string $shortname, string $space, string $title): void {
        global $DB;
        $times = ['timecreated' => time(), 'timemodified' => time()];
        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) ($times + [
            'name' => 'Test & wiki', 'siteurl' => 'https://confluence.invalid', 'authtype' => 'apitoken',
            'email' => 'wiki@example.com', 'secret' => '', 'enabled' => 1]));
        $ruleid = $DB->insert_record('local_confluencebridge_rule', (object) ($times + [
            'siteid' => $siteid, 'name' => 'All courses', 'scopetype' => 0, 'scopeid' => 0, 'enabled' => 1, 'priority' => 0,
            'linkmode' => 'ownspace', 'autocreate' => 0, 'permmode' => 'none']));
        $linkid = $DB->insert_record('local_confluencebridge_link', (object) ($times + [
            'courseid' => $courseid, 'siteid' => $siteid, 'ruleid' => $ruleid, 'spaceid' => '10', 'spacekey' => $space,
            'lastsync' => time(), 'laststatus' => 'ok']));
        $DB->insert_record('local_confluencebridge_page', (object) ['linkid' => $linkid, 'pageid' => '777', 'title' => $title,
            'url' => 'https://confluence.invalid/wiki/spaces/' . $space . '/pages/777', 'addedby' => 2, 'timecreated' => time()]);
        \local_confluencebridge\local\logger::log('sync', 'warning', 'One person was not found.', $courseid, $siteid, null);
    }

    /**
     * Sets what Confluence has answered for the linked page a moment ago, so that Moodle does not ask again.
     *
     * @Given the linked Confluence page has the title :title and the content:
     * @param string $title Title of the page.
     * @param \Behat\Gherkin\Node\PyStringNode $html Page as HTML.
     */
    public function the_linked_page_has_the_content(string $title, \Behat\Gherkin\Node\PyStringNode $html): void {
        global $DB;
        $link = $DB->get_record('local_confluencebridge_link', [], '*', MUST_EXIST);
        \cache::make('local_confluencebridge', 'pagecontent')->set($link->siteid . '_777', json_encode([
            'title' => $title, 'html' => $html->getRaw(), 'spaceid' => $link->spaceid,
            'external' => 'https://confluence.invalid/wiki/spaces/' . $link->spacekey . '/pages/777']));
    }

    /**
     * Ends the session of a person on the server, as after a long break.
     *
     * @When the session of :username ends for Confluence Bridge
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }
}
