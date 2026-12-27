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

/**
 * Creates the data for the real test in docs/TEST_PLAN.md: a course with many people, and the content of the stand-in
 * for Confluence. Only for test sites.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

[$options, $unknown] = cli_get_params(
    ['learners' => 300, 'groups' => 5000, 'password' => '', 'data' => $CFG->tempdir . '/confluence', 'remove' => false,
        'help' => false],
    ['h' => 'help']
);
if ($unknown || $options['help'] || !$options['remove'] && $options['password'] === '') {
    cli_writeln('Options: --password=TEXT [--learners=300] [--groups=5000] [--data=FOLDER], or --remove');
    exit($options['help'] ? 0 : 1);
}
if (empty($CFG->debugdeveloper)) {
    cli_error('This script is only for test sites with developer debugging.');
}
\core\session\manager::set_user(get_admin());

if ($options['remove']) {
    foreach ($DB->get_records_select('course', $DB->sql_like('shortname', '?'), ['cbreal%']) as $course) {
        delete_course($course, false);
    }
    foreach ($DB->get_records_select('user', $DB->sql_like('username', '?'), ['cbreal%']) as $user) {
        delete_user($user);
    }
    remove_dir($options['data']);
    cli_writeln('Removed.');
    exit(0);
}

$generator = new testing_data_generator();
$course = $generator->create_course(['shortname' => 'cbreal', 'fullname' => 'Cells & Tissue: p<0.05',
    'summary' => '<p>Structure of the <strong>cell</strong>, part 1 &amp; 2</p>', 'format' => 'topics', 'numsections' => 4]);
$long = str_repeat('Introduction to the methods of cell biology ', 5);
$generator->create_course(['shortname' => 'cbreallong', 'fullname' => core_text::substr($long, 0, 215)]);

$people = [];
$password = hash_internal_user_password($options['password']);
for ($i = 0; $i <= $options['learners']; $i++) {
    // Every fourth person has a name with letters that have to be escaped or are more than one byte long.
    $user = $generator->create_user([
        'username' => $i ? "cbreal$i" : 'cbrealteacher',
        'firstname' => $i % 4 ? "Learner $i" : "Zoë \"$i\"",
        'lastname' => $i % 4 ? 'Miller' : 'Müller & Søn',
        'email' => "cbreal$i@example.com",
    ]);
    $DB->set_field('user', 'password', $password, ['id' => $user->id]);
    $generator->enrol_user($user->id, $course->id, $i ? 'student' : 'editingteacher');
    // The last five have no account in Confluence.
    if ($i <= $options['learners'] - 5) {
        $people[] = ['accountId' => 'acc-' . $i, 'displayName' => fullname($user), 'email' => $user->email];
    }
}

// Activities for everybody, and three that must not be named on the page in Confluence.
$group = $generator->create_group(['courseid' => $course->id, 'name' => 'Laboratory A']);
$onlygroup = json_encode(\core_availability\tree::get_root_json([
    \availability_group\condition::get_json($group->id)], '&', false));
$generator->create_module('page', ['course' => $course->id, 'name' => 'Reading: membranes & walls', 'section' => 1]);
$generator->create_module('assign', ['course' => $course->id, 'name' => 'Laboratory report', 'section' => 2]);
$generator->create_module('page', ['course' => $course->id, 'name' => 'HIDDEN solutions', 'section' => 2, 'visible' => 0]);
$generator->create_module('page', ['course' => $course->id, 'name' => 'GROUP notes', 'section' => 3,
    'availability' => $onlygroup]);
$news = $DB->get_record('forum', ['course' => $course->id, 'type' => 'news'])
    ?: $generator->create_module('forum', ['course' => $course->id, 'type' => 'news']);
$forum = $generator->get_plugin_generator('mod_forum');
$teacherid = $DB->get_field('user', 'id', ['username' => 'cbrealteacher'], MUST_EXIST);
$forum->create_discussion(['course' => $course->id, 'forum' => $news->id, 'userid' => $teacherid,
    'name' => 'Room changed']);
$forum->create_discussion(['course' => $course->id, 'forum' => $news->id, 'userid' => $teacherid,
    'name' => 'LATER exam date', 'timestart' => time() + WEEKSECS]);

// What is in Confluence already: a space with a page full of things that must not run in Moodle.
$html = '<h2>Safety</h2><p onclick="alert(1)">Wear goggles.</p><script>alert(1)</script>'
    . '<iframe src="https://example.com"></iframe><svg onload="alert(1)"></svg>'
    . '<p><a href="/wiki/spaces/HANDBOOK/pages/502">Next page</a> <a href="javascript:alert(1)">x</a></p>'
    . '<table><tr>' . str_repeat('<th>Column heading</th>', 12) . '</tr></table>';
$page = fn(string $id, string $title, string $spaceid, string $html) => ['id' => $id, 'title' => $title,
    'spaceId' => $spaceid, 'status' => 'current', 'version' => ['number' => 1], 'body' => ['view' => ['value' => $html]]];
check_dir_exists($options['data']);
file_put_contents($options['data'] . '/data.json', json_encode([
    'next' => 1000,
    'spaces' => [
        '11' => ['id' => '11', 'key' => 'HANDBOOK', 'name' => 'Handbook', 'permissions' => []],
        '12' => ['id' => '12', 'key' => 'STAFF', 'name' => 'Staff only', 'permissions' => []],
    ],
    'pages' => [
        '501' => $page('501', 'Safety <b>rules</b> & p<0.05', '11', $html),
        '502' => $page('502', 'Large page', '11', str_repeat('<p>The cell membrane separates the inside.</p>', 60000)),
        '503' => $page('503', 'Salaries', '12', '<p>Secret</p>'),
    ],
    'groups' => array_map(fn($i) => "moodle-group-$i", range(1, max(1, $options['groups']))),
    'users' => $people,
], JSON_UNESCAPED_UNICODE));
chmod($options['data'] . '/data.json', $CFG->filepermissions);

cli_writeln("Course: {$CFG->wwwroot}/course/view.php?id={$course->id}");
cli_writeln('People: cbrealteacher, cbreal1 to cbreal' . $options['learners']);
cli_writeln('Data for tests/fixtures/confluence_server.php: ' . $options['data']);
