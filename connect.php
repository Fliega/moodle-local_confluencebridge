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
 * Lets a user connect their own Atlassian account, so permissions can be matched to the right person.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login();
require_capability('local/confluencebridge:connectaccount', context_system::instance());

$siteid = optional_param('siteid', 0, PARAM_INT);
$url = new moodle_url('/local/confluencebridge/connect.php', ['siteid' => $siteid]);
$PAGE->set_url($url);
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('connectaccount', 'local_confluencebridge'));
$PAGE->set_heading(get_string('connectaccount', 'local_confluencebridge'));

$sites = $DB->get_records_select('local_confluencebridge_site', 'enabled = 1 AND issuerid IS NOT NULL', null, 'name');
if (!$sites) {
    throw new moodle_exception('error_nooauthsite', 'local_confluencebridge');
}
if (!$siteid || !isset($sites[$siteid])) {
    $siteid = (int) reset($sites)->id;
}
$site = $sites[$siteid];
$issuer = \core\oauth2\api::get_issuer((int) $site->issuerid);
$client = \core\oauth2\api::get_user_oauth_client($issuer, $url, 'read:me offline_access', true);

if (optional_param('disconnect', 0, PARAM_BOOL) && confirm_sesskey()) {
    $DB->delete_records('local_confluencebridge_account', ['userid' => $USER->id, 'siteid' => $siteid]);
    redirect($url, get_string('disconnected', 'local_confluencebridge'), 0, \core\output\notification::NOTIFY_SUCCESS);
}

if (!$client->is_logged_in()) {
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('connectaccount', 'local_confluencebridge'));
    echo html_writer::tag('p', get_string('connectaccount_intro', 'local_confluencebridge', s($site->name)));
    echo $OUTPUT->single_button($client->get_login_url(), get_string('connectnow', 'local_confluencebridge'), 'get');
    echo $OUTPUT->footer();
    exit;
}

$me = json_decode((string) $client->get('https://api.atlassian.com/me'), true);
$accountid = $me['account_id'] ?? '';
if ($accountid === '') {
    throw new moodle_exception('error_connectfailed', 'local_confluencebridge');
}
$DB->delete_records('local_confluencebridge_account', ['userid' => $USER->id, 'siteid' => $siteid]);
$DB->insert_record('local_confluencebridge_account', (object) [
    'userid' => $USER->id, 'siteid' => $siteid, 'accountid' => $accountid, 'source' => 'oauth', 'timecreated' => time()]);
\local_confluencebridge\local\logger::log('connect', 'ok', 'User connected an Atlassian account.', null, $siteid, $USER->id);

echo $OUTPUT->header();
echo $OUTPUT->notification(
    get_string('connected', 'local_confluencebridge', s($site->name)),
    \core\output\notification::NOTIFY_SUCCESS
);
echo $OUTPUT->single_button(
    new moodle_url($url, ['disconnect' => 1, 'sesskey' => sesskey()]),
    get_string('disconnect', 'local_confluencebridge'),
    'post'
);
echo $OUTPUT->footer();
