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

use local_confluencebridge\api\client;
use local_confluencebridge\api\connection;
use local_confluencebridge\http\moodle_transport;
use local_confluencebridge\http\transport;

/**
 * Loads sites and builds API clients. Secrets are stored encrypted.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_repository {
    /** @var transport|null Transport override, set by tests. */
    private static ?transport $transport = null;

    /**
     * Use another transport (tests only).
     *
     * @param transport|null $transport The transport, or null to reset.
     * @return void
     */
    public static function set_transport(?transport $transport): void {
        client::forget_groups();
        self::$transport = $transport;
    }

    /**
     * Get a site row.
     *
     * @param int $id Site id.
     * @return \stdClass
     */
    public static function get(int $id): \stdClass {
        global $DB;
        return $DB->get_record('local_confluencebridge_site', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Does a new site address lead to another server than the stored one?
     *
     * @param int $id Site id.
     * @param string $siteurl New address.
     * @return bool
     */
    private static function address_changed(int $id, string $siteurl): bool {
        $server = fn(string $url): string => strtolower(parse_url(trim($url), PHP_URL_HOST) . ':'
            . (parse_url(trim($url), PHP_URL_PORT) ?: 443));
        return $server($siteurl) !== $server(self::get($id)->siteurl);
    }

    /**
     * Does the API token have to be entered to save a site? Yes for a new site, a new address or if none is stored.
     *
     * @param int $id Site id, 0 for a new site.
     * @param string $siteurl New address.
     * @return bool
     */
    public static function needs_secret(int $id, string $siteurl): bool {
        return !$id || (string) self::get($id)->secret === '' || self::address_changed($id, $siteurl);
    }

    /**
     * Delete a site and what belongs to it. Nothing changes in Confluence.
     *
     * @param int $id Site id.
     * @return void
     */
    public static function delete(int $id): void {
        global $DB;
        $DB->delete_records('local_confluencebridge_account', ['siteid' => $id]);
        $DB->delete_records(grant_store::TABLE, ['siteid' => $id]);
        // Without the site, the panel of a connected course could not be opened any more.
        self::delete_links('siteid = ?', [$id]);
        $DB->delete_records('local_confluencebridge_site', ['id' => $id]);
    }

    /**
     * Removes connections of courses and the pages linked in them.
     *
     * @param string $select Condition for the table of connections.
     * @param array $params Its values.
     * @return void
     */
    public static function delete_links(string $select, array $params = []): void {
        global $DB;
        $pages = "linkid IN (SELECT id FROM {local_confluencebridge_link} WHERE $select)";
        $DB->delete_records_select('local_confluencebridge_page', $pages, $params);
        $DB->delete_records_select('local_confluencebridge_link', $select, $params);
    }

    /**
     * Save a site; the plain secret is encrypted here.
     *
     * @param \stdClass $data Form data. An empty secret keeps the stored one.
     * @return int Site id.
     */
    public static function save(\stdClass $data): int {
        global $DB;
        $now = time();
        $record = (object) [
            'name' => $data->name,
            'siteurl' => rtrim(trim($data->siteurl), '/'),
            'authtype' => $data->authtype,
            'email' => $data->email ?? '',
            'cloudid' => trim($data->cloudid ?? ''),
            'issuerid' => !empty($data->issuerid) ? (int) $data->issuerid : null,
            'identityfield' => $data->identityfield ?? 'email',
            'identitymode' => $data->identitymode ?? identity::MODE_EMAIL,
            'enabled' => empty($data->enabled) ? 0 : 1,
            'timemodified' => $now,
        ];
        if (!empty($data->secret)) {
            $record->secret = \core\encryption::encrypt($data->secret);
        } else if (!empty($data->id) && self::address_changed((int) $data->id, $data->siteurl)) {
            // The token belongs to the old address and must not be sent anywhere else.
            $record->secret = '';
        }
        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record('local_confluencebridge_site', $record);
            return $record->id;
        }
        $record->timecreated = $now;
        if (!isset($record->secret)) {
            $record->secret = '';
        }
        return $DB->insert_record('local_confluencebridge_site', $record);
    }

    /**
     * Build a client for a site.
     *
     * @param \stdClass $site Site row.
     * @return client
     */
    public static function client_for(\stdClass $site): client {
        if ($site->authtype === connection::AUTH_OAUTH) {
            $issuer = \core\oauth2\api::get_issuer((int) $site->issuerid);
            $oauth = \core\oauth2\api::get_system_oauth_client($issuer);
            if (!$oauth || !($token = $oauth->get_accesstoken())) {
                throw new \moodle_exception('oauthnotconnected', 'local_confluencebridge');
            }
            $connection = new connection($site->siteurl, connection::AUTH_OAUTH, '', $token->token, $site->cloudid);
        } else {
            $secret = $site->secret === '' ? '' : \core\encryption::decrypt($site->secret);
            $connection = new connection($site->siteurl, connection::AUTH_APITOKEN, $site->email, $secret);
        }
        return new client($connection, self::$transport ?? new moodle_transport());
    }
}
