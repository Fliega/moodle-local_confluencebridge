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

namespace local_confluencebridge;

use local_confluencebridge\local\page_linker;
use local_confluencebridge\local\page_reader;
use local_confluencebridge\local\site_repository;

/**
 * Tests for linking and reading extra pages, especially the scope checks.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\page_linker
 * @covers     \local_confluencebridge\local\page_reader
 */
final class page_linker_test extends \advanced_testcase {
    /** @var fake_transport Fake Confluence. */
    private fake_transport $fake;
    /** @var \stdClass Course. */
    private \stdClass $course;

    #[\Override]
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        require_once(__DIR__ . '/fixtures/fake_transport.php');
        $this->resetAfterTest();
        $this->fake = new fake_transport();
        site_repository::set_transport($this->fake);
        $this->course = $this->getDataGenerator()->create_course();
        $now = time();
        $siteid = $DB->insert_record('local_confluencebridge_site', (object) [
            'name' => 'Acme', 'siteurl' => 'https://acme.atlassian.net', 'authtype' => 'apitoken', 'email' => 'b@acme.test',
            'secret' => '', 'cloudid' => '', 'issuerid' => null, 'enabled' => 1, 'timecreated' => $now, 'timemodified' => $now]);
        $ruleid = $DB->insert_record('local_confluencebridge_rule', (object) [
            'siteid' => $siteid, 'name' => 'r', 'scopetype' => 0, 'scopeid' => 0, 'enabled' => 1, 'priority' => 0,
            'linkmode' => 'ownspace', 'autocreate' => 0, 'permmode' => 'none', 'allowedspaces' => 'POLICY',
            'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('local_confluencebridge_link', (object) [
            'courseid' => $this->course->id, 'siteid' => $siteid, 'ruleid' => $ruleid, 'spaceid' => '10', 'spacekey' => 'OWN',
            'lastsync' => 0, 'laststatus' => 'ok', 'timecreated' => $now, 'timemodified' => $now]);
    }

    #[\Override]
    protected function tearDown(): void {
        site_repository::set_transport(null);
        parent::tearDown();
    }

    /**
     * Run link() and return the error code, or '' on success.
     *
     * @param string $url URL to link.
     * @return string
     */
    private function try_link(string $url): string {
        $teacher = $this->getDataGenerator()->create_user();
        try {
            page_linker::link($this->course->id, $url, $teacher->id);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * A page in the course's own space can be linked.
     */
    public function test_page_in_own_space(): void {
        global $DB;
        $this->fake->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'Exam rules', 'spaceId' => '10']);
        $this->assertSame('', $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/777/Exam+rules'));
        $this->assertSame('Exam rules', $DB->get_field('local_confluencebridge_page', 'title', ['pageid' => '777']));
    }

    /**
     * A page is taken off its own course only, and nothing is sent to Confluence.
     */
    public function test_unlink(): void {
        global $DB, $USER;
        $this->fake->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'Exam rules', 'spaceId' => '10']);
        $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/777/Exam+rules');
        $requests = count($this->fake->requests);
        $other = $this->getDataGenerator()->create_course();
        $this->assertFalse(page_linker::unlink($other->id, '777', $USER->id));
        $this->assertFalse(page_linker::unlink($this->course->id, '778', $USER->id));
        $this->assertSame(1, $DB->count_records('local_confluencebridge_page'));
        $this->assertTrue(page_linker::unlink($this->course->id, '777', $USER->id));
        $this->assertSame(0, $DB->count_records('local_confluencebridge_page'));
        $this->assertSame(1, $DB->count_records('local_confluencebridge_log', ['action' => 'unlinkpage', 'status' => 'ok']));
        $this->assertCount($requests, $this->fake->requests);
    }

    /**
     * A page in an allowed extra space can be linked.
     */
    public function test_page_in_allowed_space(): void {
        $this->fake
            ->json('GET /wiki/api/v2/spaces?keys=POLICY', ['results' => [['id' => '20', 'key' => 'POLICY']]])
            ->json('GET /wiki/api/v2/pages/888', ['id' => '888', 'title' => 'Policy', 'spaceId' => '20']);
        $this->assertSame('', $this->try_link('https://acme.atlassian.net/wiki/spaces/POLICY/pages/888'));
    }

    /**
     * A space nobody listed is refused before Confluence is even asked.
     */
    public function test_space_outside_scope_is_refused(): void {
        $this->assertSame('error_outofscope', $this->try_link('https://acme.atlassian.net/wiki/spaces/HR/pages/1'));
        $this->assertSame([], $this->fake->requests);
    }

    /**
     * The URL cannot lie about the space: the page itself must live there.
     */
    public function test_url_cannot_smuggle_a_page_from_another_space(): void {
        $this->fake->json('GET /wiki/api/v2/pages/999', ['id' => '999', 'title' => 'Secret', 'spaceId' => '77']);
        $this->assertSame('error_outofscope', $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/999'));
    }

    /**
     * Another Confluence site is refused.
     */
    public function test_other_site_is_refused(): void {
        $this->assertSame('error_otherhost', $this->try_link('https://evil.atlassian.net/wiki/spaces/OWN/pages/1'));
    }

    /**
     * Garbage is refused with a helpful error.
     */
    public function test_bad_url(): void {
        $this->assertSame('error_badurl', $this->try_link('not a url'));
        $this->assertSame('error_badurl', $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/overview'));
    }

    /**
     * Pages the service account cannot read give a readable error.
     */
    public function test_unreadable_page(): void {
        $this->fake->on('GET /wiki/api/v2/pages/5', new http\response(404, '{}'));
        $this->assertSame('error_pagenotreadable', $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/5'));
    }

    /**
     * Linking twice does not create a second row.
     */
    public function test_linking_twice_is_harmless(): void {
        global $DB;
        $this->fake->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'T', 'spaceId' => '10']);
        $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/777');
        $this->try_link('https://acme.atlassian.net/wiki/spaces/OWN/pages/777');
        $this->assertSame(1, $DB->count_records('local_confluencebridge_page'));
    }

    /**
     * A course that was never linked cannot link pages.
     */
    public function test_unlinked_course(): void {
        $other = $this->getDataGenerator()->create_course();
        try {
            page_linker::link($other->id, 'https://acme.atlassian.net/wiki/spaces/OWN/pages/1', 2);
            $this->fail('expected exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nolink', $e->errorcode);
        }
    }

    /**
     * Read a page and return the error code, or '' on success.
     *
     * @param string $pageid Page id.
     * @return string
     */
    private function try_read(string $pageid): string {
        global $DB;
        $link = $DB->get_record('local_confluencebridge_link', ['courseid' => $this->course->id], '*', MUST_EXIST);
        try {
            page_reader::read($link, $pageid);
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * A page in the course's own space is shown, also from the cache. A page that has moved elsewhere is not.
     */
    public function test_reading_checks_the_space(): void {
        $this->fake
            ->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'T', 'spaceId' => '10'])
            ->json('GET /wiki/api/v2/pages/999', ['id' => '999', 'title' => 'Moved', 'spaceId' => '77'])
            ->json('GET /wiki/api/v2/spaces/77', ['id' => '77', 'key' => 'HR']);
        $this->assertSame('', $this->try_read('777'));
        $this->assertSame('', $this->try_read('777'));
        $this->assertCount(1, $this->fake->sent('GET', '/pages/777'));
        $this->assertSame('error_pageoutofscope', $this->try_read('999'));
        $this->assertSame('error_pageoutofscope', $this->try_read('999'));
    }

    /**
     * A page is no longer shown once the administrator takes its space off the list.
     */
    public function test_reading_follows_the_list_of_spaces(): void {
        global $DB;
        $this->fake
            ->json('GET /wiki/api/v2/pages/888', ['id' => '888', 'title' => 'Policy', 'spaceId' => '20'])
            ->json('GET /wiki/api/v2/spaces/20', ['id' => '20', 'key' => 'POLICY']);
        $this->assertSame('', $this->try_read('888'));
        $DB->set_field('local_confluencebridge_rule', 'allowedspaces', 'HANDBOOK');
        $this->assertSame('error_pageoutofscope', $this->try_read('888'));
        $DB->set_field('local_confluencebridge_rule', 'allowedspaces', '');
        $this->assertSame('error_pageoutofscope', $this->try_read('888'));
    }

    /**
     * The address with only the number of a page works as well, inside the allowed spaces.
     */
    public function test_address_with_page_number(): void {
        $this->fake
            ->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'Exam rules', 'spaceId' => '10'])
            ->json('GET /wiki/api/v2/pages/999', ['id' => '999', 'title' => 'Salaries', 'spaceId' => '77'])
            ->json('GET /wiki/api/v2/spaces/10', ['id' => '10', 'key' => 'OWN'])
            ->json('GET /wiki/api/v2/spaces/77', ['id' => '77', 'key' => 'HR']);
        $this->assertSame('', $this->try_link('https://acme.atlassian.net/wiki/pages/viewpage.action?pageId=777'));
        $this->assertSame('error_outofscope', $this->try_link('https://acme.atlassian.net/wiki/pages/viewpage.action?pageId=999'));
    }

    /**
     * Links inside Confluence lead to Confluence, everything else stays.
     */
    public function test_links_in_a_page(): void {
        $html = '<a class="x" href="/wiki/spaces/OWN/pages/1">a</a><a href="#top">b</a><a href="//cdn.test/">c</a>'
            . '<a href="https://moodle.org/">d</a><img src="/wiki/x.png">';
        $this->fake->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'T', 'spaceId' => '10',
            'body' => ['view' => ['value' => $html]]]);
        $page = page_reader::read(page_linker::current_link((int) $this->course->id), '777');
        $this->assertSame(str_replace('href="/wiki/', 'href="https://acme.atlassian.net/wiki/', $html), $page['html']);
    }

    /**
     * A course that was moved to another site uses the newer connection.
     */
    public function test_current_link(): void {
        global $DB;
        $old = page_linker::current_link((int) $this->course->id);
        $new = $DB->insert_record('local_confluencebridge_link', (object) ['courseid' => $this->course->id,
            'siteid' => $old->siteid + 1, 'timemodified' => $old->timemodified + 1]);
        $this->assertEquals($new, page_linker::current_link((int) $this->course->id)->id);
        $DB->set_field('local_confluencebridge_link', 'timemodified', $old->timemodified + 2, ['id' => $old->id]);
        $this->assertEquals($old->id, page_linker::current_link((int) $this->course->id)->id);
        $this->assertNull(page_linker::current_link(0));
    }

    /**
     * Drafts and pages in the trash cannot be read in Confluence, so Moodle does not show them either.
     *
     * @dataProvider unpublished_provider
     * @param string $status Status in Confluence.
     */
    public function test_unpublished_pages(string $status): void {
        global $DB;
        $page = ['id' => '777', 'title' => 'Exam questions', 'spaceId' => '10', 'status' => $status,
            'body' => ['view' => ['value' => 'Question 1']]];
        $this->fake->json('GET /wiki/api/v2/pages/777', $page);
        $address = 'https://acme.atlassian.net/wiki/spaces/OWN/pages/777';
        $this->assertSame('error_pagenotpublished', $this->try_link($address));
        $this->assertSame(0, $DB->count_records('local_confluencebridge_page'));
        $this->assertSame('error_pagenotpublished', $this->try_read('777'));
    }

    /**
     * States of a page that nobody can read.
     *
     * @return array
     */
    public static function unpublished_provider(): array {
        return ['in the trash' => ['trashed'], 'draft' => ['draft'], 'deleted' => ['deleted']];
    }

    /**
     * An archived page can still be read in Confluence, and in Moodle.
     */
    public function test_archived_page(): void {
        $this->fake->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'T', 'spaceId' => '10',
            'status' => 'archived']);
        $this->assertSame('', $this->try_read('777'));
    }

    /**
     * The link to Confluence is an address on the web, whatever the answer says.
     */
    public function test_address_in_confluence(): void {
        $this->fake
            ->json('GET /wiki/api/v2/pages/1', ['id' => '1', 'spaceId' => '10',
                '_links' => ['base' => 'javascript:alert(1)//', 'webui' => '/spaces/OWN/pages/1']])
            ->json('GET /wiki/api/v2/pages/2', ['id' => '2', 'spaceId' => '10',
                '_links' => ['base' => 'https://wiki.acme.test/wiki', 'webui' => '/spaces/OWN/pages/2']]);
        $link = page_linker::current_link((int) $this->course->id);
        $this->assertSame('https://acme.atlassian.net/wiki/spaces/OWN/pages/1', page_reader::read($link, '1')['external']);
        $this->assertSame('https://wiki.acme.test/wiki/spaces/OWN/pages/2', page_reader::read($link, '2')['external']);
    }

    /**
     * A failure is not kept: the page is shown as soon as Confluence answers again.
     */
    public function test_failure_is_not_kept(): void {
        $answers = [new http\response(503, ''), new http\response(200, '{"id": "777", "spaceId": "10", "title": "T"}')];
        $this->fake->on('GET /wiki/api/v2/pages/777', function () use (&$answers) {
            return array_shift($answers);
        });
        $this->assertSame('apierror', $this->try_read('777'));
        $this->assertSame('', $this->try_read('777'));
    }

    /**
     * Two courses with the same page: each one is checked for itself, also when the page comes from the cache.
     */
    public function test_cached_page_of_another_course(): void {
        global $DB;
        $this->fake
            ->json('GET /wiki/api/v2/pages/777', ['id' => '777', 'title' => 'T', 'spaceId' => '10'])
            ->json('GET /wiki/api/v2/spaces/10', ['id' => '10', 'key' => 'OWN']);
        $this->assertSame('', $this->try_read('777'));
        $other = clone page_linker::current_link((int) $this->course->id);
        unset($other->id);
        $other->courseid = $this->getDataGenerator()->create_course()->id;
        $other->spaceid = '11';
        $other->spacekey = 'OTHER';
        $other->id = $DB->insert_record('local_confluencebridge_link', $other);
        $this->expectExceptionMessage(get_string('error_pageoutofscope', 'local_confluencebridge'));
        page_reader::read($other, '777');
    }
}
