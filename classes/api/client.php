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

namespace local_confluencebridge\api;

use local_confluencebridge\http\response;
use local_confluencebridge\http\transport;

/**
 * Small client for the parts of the Confluence Cloud REST API this plugin needs.
 *
 * Pages and spaces use REST v2. Space permissions and group lookups only exist in v1.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class client {
    /** @var int Never follow more than this many result pages. */
    private const MAX_PAGES = 20;
    /** @var int Groups are read completely, up to 100,000 of them. */
    private const MAX_GROUP_PAGES = 500;
    /** @var int Seconds for which groups of a site are remembered between the courses of a run. */
    private const GROUPS_LIFETIME = 10 * MINSECS;
    /** @var array Groups read so far by site address, with "ids" by name in lower case, "start", "requests", "complete" and "time". */
    private static array $groups = [];
    /** @var bool Whether this client itself began the list of groups. Only such a list tells that a group does not exist. */
    private bool $groupsread = false;

    /** @var connection The site we talk to. */
    private connection $connection;
    /** @var transport How requests are sent. */
    private transport $transport;

    /**
     * Constructor.
     *
     * @param connection $connection Site connection.
     * @param transport $transport Transport.
     */
    public function __construct(connection $connection, transport $transport) {
        $this->connection = $connection;
        $this->transport = $transport;
    }

    /**
     * Send a request and return the decoded JSON.
     *
     * @param string $method HTTP method.
     * @param string $path Path starting with /wiki/.
     * @param array $query Query parameters.
     * @param array|null $json Body, sent as JSON.
     * @return array Decoded response; empty array for empty answers.
     * @throws api_exception On any non-2xx answer.
     */
    public function request(string $method, string $path, array $query = [], ?array $json = null): array {
        $url = $this->connection->base_url() . $path;
        if ($query) {
            $url .= (strpos($path, '?') === false ? '?' : '&') . http_build_query($query, '', '&');
        }
        $headers = [
            'Authorization' => $this->connection->auth_header(),
            'Accept' => 'application/json',
        ];
        $body = null;
        if ($json !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $response = $this->transport->request($method, $url, $headers, $body);
        if (!$response->ok()) {
            throw $this->error_from($response, $method, $path);
        }
        $data = $response->json();
        if ($data === null && ($method === 'GET' || trim($response->body) !== '')) {
            // For example the page of a proxy, a login or a maintenance. It must not pass for "nothing found" or "removed".
            throw new api_exception(
                get_string('api_notjson', 'local_confluencebridge'),
                $response->status,
                null,
                $method . ' ' . $path
            );
        }
        return $data ?? [];
    }

    /**
     * Build an exception that a human can act on.
     *
     * @param response $response The failed response.
     * @param string $method Method used.
     * @param string $path Path used.
     * @return api_exception
     */
    private function error_from(response $response, string $method, string $path): api_exception {
        $status = $response->status;
        $hint = match (true) {
            $status === 401 => get_string('api_401', 'local_confluencebridge'),
            $status === 403 => get_string('api_403', 'local_confluencebridge'),
            $status === 404 => get_string('api_404', 'local_confluencebridge'),
            $status === 429 => get_string('api_429', 'local_confluencebridge'),
            $status >= 500 => get_string('api_5xx', 'local_confluencebridge', $status),
            default => get_string('api_other', 'local_confluencebridge', $status),
        };
        $retry = $response->header('retry-after');
        $detail = $method . ' ' . $path . ' -> ' . $status . ' ' . \core_text::substr(fix_utf8($response->body), 0, 500);
        return new api_exception($hint, $status, $retry !== null ? (int) $retry : null, $detail);
    }

    /**
     * Follow v2 cursor pagination and return all results.
     *
     * @param string $path First path.
     * @param array $query Query for the first call.
     * @return array All items.
     */
    public function paginate(string $path, array $query = []): array {
        $items = [];
        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $data = $this->request('GET', $path, $query);
            $items = array_merge($items, $data['results'] ?? []);
            $next = $data['_links']['next'] ?? null;
            if (!$next) {
                break;
            }
            $path = $next;
            $query = [];
        }
        return $items;
    }

    /**
     * Cheap call that proves URL and credentials work.
     *
     * @return bool True when Confluence answered 2xx.
     */
    public function ping(): bool {
        $this->request('GET', '/wiki/api/v2/spaces', ['limit' => 1]);
        return true;
    }

    /**
     * Find a space by its key.
     *
     * @param string $key Space key.
     * @return array|null Space data (id, key, name, ...) or null.
     */
    public function get_space_by_key(string $key): ?array {
        $data = $this->request('GET', '/wiki/api/v2/spaces', ['keys' => $key, 'limit' => 1]);
        return self::results($data)[0] ?? null;
    }

    /**
     * Get a space by its id.
     *
     * @param string $spaceid Space id.
     * @return array
     */
    public function get_space(string $spaceid): array {
        return $this->request('GET', '/wiki/api/v2/spaces/' . rawurlencode($spaceid));
    }

    /**
     * Create a global space.
     *
     * @param string $key Space key (letters and digits).
     * @param string $name Display name.
     * @param string $description Plain text description.
     * @return array Space data with at least id and key.
     */
    public function create_space(string $key, string $name, string $description = ''): array {
        $data = $this->request('POST', '/wiki/rest/api/space', [], [
            'key' => $key,
            'name' => $name,
            'description' => ['plain' => ['value' => $description, 'representation' => 'plain']],
        ]);
        return $data;
    }

    /**
     * Get a page with its body.
     *
     * @param string $pageid Page id.
     * @param string $format Body format: storage (editable XHTML) or view (rendered HTML).
     * @return array Page data.
     */
    public function get_page(string $pageid, string $format = 'storage'): array {
        return $this->request('GET', '/wiki/api/v2/pages/' . rawurlencode($pageid), ['body-format' => $format]);
    }

    /**
     * Find a page by exact title in a space.
     *
     * @param string $spaceid Space id.
     * @param string $title Title.
     * @return array|null
     */
    public function find_page_by_title(string $spaceid, string $title): ?array {
        $data = $this->request('GET', '/wiki/api/v2/spaces/' . rawurlencode($spaceid) . '/pages', [
            'title' => $title,
            'limit' => 1,
            'body-format' => 'storage',
        ]);
        return $data['results'][0] ?? null;
    }

    /**
     * Create a page.
     *
     * @param string $spaceid Space id.
     * @param string $title Title.
     * @param string $storagebody Storage-format XHTML (inner content, no body tag).
     * @param string|null $parentid Parent page id.
     * @return array Page data.
     */
    public function create_page(string $spaceid, string $title, string $storagebody, ?string $parentid = null): array {
        $payload = [
            'spaceId' => $spaceid,
            'status' => 'current',
            'title' => $title,
            'body' => ['representation' => 'storage', 'value' => $storagebody],
        ];
        if ($parentid !== null && $parentid !== '') {
            $payload['parentId'] = $parentid;
        }
        return $this->request('POST', '/wiki/api/v2/pages', [], $payload);
    }

    /**
     * Update a page. Confluence needs the next version number.
     *
     * @param string $pageid Page id.
     * @param string $title Title.
     * @param string $storagebody Storage-format body.
     * @param int $currentversion The version number the page has right now.
     * @param string $message Version message shown in page history.
     * @return array Page data.
     */
    public function update_page(
        string $pageid,
        string $title,
        string $storagebody,
        int $currentversion,
        string $message = ''
    ): array {
        return $this->request('PUT', '/wiki/api/v2/pages/' . rawurlencode($pageid), [], [
            'id' => $pageid,
            'status' => 'current',
            'title' => $title,
            'body' => ['representation' => 'storage', 'value' => $storagebody],
            'version' => ['number' => $currentversion + 1, 'message' => $message],
        ]);
    }

    /**
     * List the permissions of a space in a flat shape.
     *
     * @param string $spacekey Space key.
     * @return array List of [id, subjecttype, identifier, operation, target].
     */
    public function get_space_permissions(string $spacekey): array {
        $data = $this->request('GET', '/wiki/rest/api/space/' . rawurlencode($spacekey), ['expand' => 'permissions']);
        if (!isset($data['permissions'])) {
            // Confluence leaves them out for accounts that may not see them. That is not the same as a space without permissions.
            throw new api_exception(get_string('api_nopermissions', 'local_confluencebridge', $spacekey), 403);
        }
        return self::flatten_permissions($data['permissions']);
    }

    /**
     * Turn Confluence's nested permission list into one row per subject and operation.
     *
     * @param array $permissions The "permissions" array of a space.
     * @return array
     */
    public static function flatten_permissions(array $permissions): array {
        $rows = [];
        foreach ($permissions as $permission) {
            $op = $permission['operation']['operation'] ?? ($permission['operation']['key'] ?? '');
            $target = $permission['operation']['targetType'] ?? ($permission['operation']['target'] ?? '');
            foreach (($permission['subjects']['user']['results'] ?? []) as $user) {
                $rows[] = ['id' => (string) ($permission['id'] ?? ''), 'subjecttype' => 'user',
                    'identifier' => (string) ($user['accountId'] ?? ''), 'operation' => $op, 'target' => $target];
            }
            foreach (($permission['subjects']['group']['results'] ?? []) as $group) {
                $rows[] = ['id' => (string) ($permission['id'] ?? ''), 'subjecttype' => 'group',
                    'identifier' => (string) ($group['id'] ?? ($group['name'] ?? '')), 'operation' => $op, 'target' => $target];
            }
        }
        return $rows;
    }

    /**
     * Grant one operation to one subject on a space.
     *
     * @param string $spacekey Space key.
     * @param string $subjecttype user or group.
     * @param string $identifier Account id or group id.
     * @param string $operation Operation key, for example read.
     * @param string $target Target type, for example space.
     * @return array Raw answer.
     */
    public function add_space_permission(
        string $spacekey,
        string $subjecttype,
        string $identifier,
        string $operation,
        string $target
    ): array {
        return $this->request('POST', '/wiki/rest/api/space/' . rawurlencode($spacekey) . '/permission', [], [
            'subject' => ['type' => $subjecttype, 'identifier' => $identifier],
            'operation' => ['key' => $operation, 'target' => $target],
        ]);
    }

    /**
     * Remove a permission entry from a space.
     *
     * @param string $spacekey Space key.
     * @param string $permissionid Permission id as returned by get_space_permissions().
     * @return void
     */
    public function remove_space_permission(string $spacekey, string $permissionid): void {
        $this->request('DELETE', '/wiki/rest/api/space/' . rawurlencode($spacekey) . '/permission/' .
            rawurlencode($permissionid));
    }

    /**
     * Find the id of a Confluence group by its name.
     *
     * @param string $name Group name, compared case-insensitively.
     * @return string|null Group id, or null when there is no such group.
     */
    public function find_group_id(string $name): ?string {
        $name = \core_text::strtolower($name);
        $site = $this->connection->base_url();
        $time = self::$groups[$site]['time'] ?? 0;
        if (!$this->groupsread && $time > time() - self::GROUPS_LIFETIME) {
            $id = $this->read_groups($site, $name);
            if ($id !== null) {
                return $id;
            }
            // Another course began this list. The group may be new since then, or have moved to a page that was read before.
        }
        if (!$this->groupsread) {
            unset(self::$groups[$site]);
            $this->groupsread = true;
        }
        return $this->read_groups($site, $name);
    }

    /**
     * Read groups page by page until one is found, and remember them.
     *
     * @param string $site Site address.
     * @param string $name Group name in lower case.
     * @return string|null Group id.
     */
    private function read_groups(string $site, string $name): ?string {
        $known = self::$groups[$site] ?? ['ids' => [], 'start' => 0, 'requests' => 0, 'complete' => false, 'time' => time()];
        while (!isset($known['ids'][$name]) && !$known['complete']) {
            $data = $this->request('GET', '/wiki/rest/api/group', ['start' => $known['start'], 'limit' => 200]);
            $results = self::results($data);
            foreach ($results as $group) {
                $known['ids'] += [\core_text::strtolower((string) ($group['name'] ?? '')) => (string) ($group['id'] ?? '')];
            }
            // Confluence may give fewer groups at a time than it was asked for. Then a short answer is not the last one.
            $known['start'] += count($results);
            $known['requests']++;
            $more = $results && (count($results) >= (int) ($data['limit'] ?? 200) || !empty($data['_links']['next']));
            $known['complete'] = !$more || $known['requests'] >= self::MAX_GROUP_PAGES;
            self::$groups[$site] = $known;
        }
        return $known['ids'][$name] ?? null;
    }

    /**
     * Forget the groups of all sites.
     *
     * @return void
     */
    public static function forget_groups(): void {
        self::$groups = [];
    }

    /**
     * The list in an answer. An answer without one says nothing about what exists.
     *
     * @param array $data Decoded answer.
     * @return array
     * @throws api_exception
     */
    private static function results(array $data): array {
        if (!isset($data['results']) || !is_array($data['results'])) {
            throw new api_exception(get_string('api_notjson', 'local_confluencebridge'), 200);
        }
        return $data['results'];
    }

    /**
     * Try to find a user's account id by e-mail.
     *
     * Atlassian hides e-mail addresses unless the account owner or the organisation
     * makes them visible, so this only returns a hit when the address is exposed and
     * matches exactly. Everything else stays unresolved on purpose.
     *
     * @param string $email E-mail address.
     * @param string $fullname Name used to narrow the search.
     * @return string|null Account id or null.
     */
    public function find_account_id_by_email(string $email, string $fullname): ?string {
        $data = $this->request('GET', '/wiki/rest/api/search/user', [
            // Both signs would change the meaning of the query.
            'cql' => 'user.fullname ~ "' . str_replace(['"', '\\'], '', $fullname) . '"',
            'limit' => 25,
        ]);
        foreach (self::results($data) as $hit) {
            $user = $hit['user'] ?? [];
            if (!empty($user['email']) && strcasecmp($user['email'], $email) === 0 && !empty($user['accountId'])) {
                return (string) $user['accountId'];
            }
        }
        return null;
    }
}
