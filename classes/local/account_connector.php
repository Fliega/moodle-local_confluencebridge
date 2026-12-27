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

use core\oauth2\client as oauth_client;
use local_confluencebridge\event\observer;

/**
 * Connects the Atlassian account of the current user to a site, and disconnects it.
 *
 * Only the account id is needed. The sign-in at Atlassian is forgotten as soon as it is known, so nothing is left that could
 * connect the account again without the person asking for it.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class account_connector {
    /** @var string Table name. */
    private const TABLE = 'local_confluencebridge_account';

    /** @var \stdClass Site row. */
    private \stdClass $site;
    /** @var oauth_client Sign-in at Atlassian for the current user. */
    private oauth_client $client;

    /**
     * Constructor.
     *
     * @param \stdClass $site Site row with an OAuth 2 service.
     * @param oauth_client|null $client Sign-in for the current user, null for the one of the service of the site.
     */
    public function __construct(\stdClass $site, ?oauth_client $client = null) {
        $this->site = $site;
        // Moodle only comes back from a sign-in to an address with the session key.
        $this->client = $client ?? \core\oauth2\api::get_user_oauth_client(
            \core\oauth2\api::get_issuer((int) $site->issuerid),
            new \moodle_url('/local/confluencebridge/connect.php', ['siteid' => $site->id, 'sesskey' => sesskey()]),
            'read:me'
        );
    }

    /**
     * Where the person signs in at Atlassian.
     *
     * @return \moodle_url
     */
    public function login_url(): \moodle_url {
        return $this->client->get_login_url();
    }

    /**
     * The stored account of the current user.
     *
     * @return \stdClass|null
     */
    public function account(): ?\stdClass {
        global $DB, $USER;
        return $DB->get_record(self::TABLE, ['userid' => $USER->id, 'siteid' => $this->site->id]) ?: null;
    }

    /**
     * Store the account with which the person has just signed in at Atlassian. Only for the way back from there.
     *
     * @return void
     * @throws \moodle_exception When Atlassian does not tell who it is.
     */
    public function connect(): void {
        global $DB, $USER;
        // An earlier sign-in may belong to another account.
        $this->forget_sign_in();
        try {
            $answer = $this->client->is_logged_in() ? (string) $this->client->get($this->me_url()) : '';
        } finally {
            $this->forget_sign_in();
        }
        $me = json_decode($answer, true);
        $accountid = is_string($me['account_id'] ?? null) ? identity::normalise($me['account_id'], identity::MODE_ACCOUNTID) : null;
        if ($accountid === null) {
            throw new \moodle_exception('error_connectfailed', 'local_confluencebridge');
        }
        $DB->delete_records(self::TABLE, ['userid' => $USER->id, 'siteid' => $this->site->id]);
        $DB->insert_record(self::TABLE, (object) ['userid' => $USER->id, 'siteid' => $this->site->id, 'accountid' => $accountid,
            'source' => 'oauth', 'timecreated' => time()]);
        logger::log('connect', logger::OK, 'User connected an Atlassian account.', null, (int) $this->site->id, (int) $USER->id);
        $this->sync_courses();
    }

    /**
     * Forget the account that the person has connected, and let their courses take back what it was given.
     *
     * @return void
     */
    public function disconnect(): void {
        global $DB, $USER;
        $this->forget_sign_in();
        $DB->delete_records(self::TABLE, ['userid' => $USER->id, 'siteid' => $this->site->id, 'source' => 'oauth']);
        logger::log('connect', logger::OK, 'User disconnected an Atlassian account.', null, (int) $this->site->id, (int) $USER->id);
        $this->sync_courses();
    }

    /**
     * The profile field by which Moodle finds an account of the person without their own connection.
     *
     * @return string|null Name of the field, null if there is no such way.
     */
    public function other_way(): ?string {
        global $USER;
        $field = $this->site->identityfield ?: 'email';
        $mode = $this->site->identitymode ?: identity::MODE_EMAIL;
        if ($mode === identity::MODE_EMAIL && get_config('local_confluencebridge', 'resolveemail') === '0') {
            return null;
        }
        $value = identity::values_for([(int) $USER->id], $field)[$USER->id] ?? '';
        return identity::normalise($value, $mode) === null ? null : (identity::field_options()[$field] ?? $field);
    }

    /**
     * Address that tells who has signed in, from the endpoints of the OAuth 2 service.
     *
     * @return string
     */
    private function me_url(): string {
        return (string) ($this->client->get_issuer()->get_endpoint_url('userinfo') ?: 'https://api.atlassian.com/me');
    }

    /**
     * End the sign-in at Atlassian, also the one for later visits.
     *
     * @return void
     */
    private function forget_sign_in(): void {
        global $DB, $USER;
        $this->client->log_out();
        $DB->delete_records('oauth2_refresh_token', ['userid' => $USER->id, 'issuerid' => $this->site->issuerid]);
    }

    /**
     * Queue a sync for the courses of the person, as after a change of the enrolment.
     *
     * @return void
     */
    private function sync_courses(): void {
        global $DB, $USER;
        $courseids = array_keys(enrol_get_all_users_courses($USER->id, true, 'id'));
        $select = 'userid = ? AND siteid = ? AND timereleased = 0';
        $given = $DB->get_fieldset_select(grant_store::TABLE, 'DISTINCT courseid', $select, [$USER->id, $this->site->id]);
        foreach (array_unique(array_map('intval', [...$courseids, ...$given])) as $courseid) {
            observer::queue_if_relevant($courseid);
        }
    }
}
