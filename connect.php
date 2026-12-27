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

use local_confluencebridge\local\account_connector;
use local_confluencebridge\local\logger;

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
$name = s($site->name);
$connector = new account_connector($site);

if (optional_param('disconnect', 0, PARAM_BOOL)) {
    require_sesskey();
    $connector->disconnect();
    redirect($url, get_string('disconnected', 'local_confluencebridge'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if (optional_param('error', '', PARAM_RAW) !== '') {
    // Atlassian sends people back like this when they do not allow it.
    redirect($url, get_string('error_connectdeclined', 'local_confluencebridge'), null, \core\output\notification::NOTIFY_WARNING);
}
if (optional_param('oauth2code', '', PARAM_RAW) !== '') {
    require_sesskey();
    try {
        $connector->connect();
    } catch (moodle_exception $e) {
        logger::log('connect', logger::ERROR, $e->getMessage(), null, (int) $site->id, (int) $USER->id);
        redirect($url, get_string('error_connectfailed', 'local_confluencebridge'), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('connected', 'local_confluencebridge', $name), null, \core\output\notification::NOTIFY_SUCCESS);
}

$account = $connector->account();
$byperson = $account && $account->source === 'oauth';
$field = $connector->other_way();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('connectaccount', 'local_confluencebridge'));
if ($byperson) {
    echo html_writer::tag('p', get_string('connected', 'local_confluencebridge', $name));
    echo html_writer::tag('p', $field === null ? get_string('disconnect_end', 'local_confluencebridge')
        : get_string('disconnect_field', 'local_confluencebridge', s($field)));
    echo $OUTPUT->single_button(
        new moodle_url($url, ['disconnect' => 1, 'sesskey' => sesskey()]),
        get_string('disconnect', 'local_confluencebridge'),
        'post'
    );
} else {
    echo html_writer::tag('p', get_string('connectaccount_intro', 'local_confluencebridge', $name));
    if ($account && $account->source === 'manual') {
        echo html_writer::tag('p', get_string('account_manual', 'local_confluencebridge'));
    } else if ($field !== null) {
        echo html_writer::tag('p', get_string('account_field', 'local_confluencebridge', s($field)));
    }
    echo $OUTPUT->single_button($connector->login_url(), get_string('connectnow', 'local_confluencebridge'), 'get');
}
echo $OUTPUT->footer();
