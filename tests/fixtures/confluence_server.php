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
 * Stand-in for Confluence Cloud on a test site: spaces, pages, permissions, groups and the user search.
 *
 * It answers like the documented interface and keeps its data in a JSON file. A second file, fail.json, makes single
 * requests go wrong. How to start it is described in docs/TEST_PLAN.md.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

if (empty($CFG->debugdeveloper)) {
    cli_error('Only for test sites: switch on developer debugging first.');
}
[$options] = cli_get_params(['host' => '127.0.0.1', 'port' => 8444, 'cert' => '', 'data' => $CFG->tempdir . '/confluence',
    'help' => false]);
if ($options['help'] || !is_readable($options['cert'])) {
    cli_writeln('php confluence_server.php --cert=<file with certificate and key> [--host=127.0.0.1]
        [--port=8444] [--data=<folder>]');
    exit($options['help'] ? 0 : 1);
}
check_dir_exists($options['data']);

/**
 * Reads or writes one of the data files.
 *
 * @param string $file
 * @param array|null $data to write, null to read
 * @return array
 */
function local_confluencebridge_server_data(string $file, ?array $data = null): array {
    global $options;
    $path = $options['data'] . '/' . $file;
    if ($data !== null) {
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $data;
    }
    return is_readable($path) ? (array) json_decode(file_get_contents($path), true) : [];
}

/**
 * Answers a request that shall go wrong.
 *
 * The rules in fail.json look like {"method": "GET", "path": "group", "do": 429, "retry": 90, "after": 10}: from the
 * eleventh matching request on, the answer is 429. "do" is a status, "hang", "html", "broken", "cut" or "lost": the
 * request is carried out, but a gateway answers with 504. With "chance": 20, only 20 of 100 matching requests go wrong.
 *
 * @param string $method
 * @param string $path
 * @return array|null status, body and headers, or null when no rule matches
 */
function local_confluencebridge_server_failure(string $method, string $path): ?array {
    $rules = local_confluencebridge_server_data('fail.json');
    foreach ($rules as $i => $rule) {
        if (($rule['method'] ?? $method) !== $method || !str_contains($path, $rule['path'] ?? '')) {
            continue;
        }
        if (mt_rand(1, 100) > ($rule['chance'] ?? 100)) {
            continue;
        }
        if (($rule['after'] ?? 0) > 0) {
            $rules[$i]['after']--;
            local_confluencebridge_server_data('fail.json', $rules);
            continue;
        }
        switch ($rule['do']) {
            case 'hang':
                sleep(60);
                return [0, '', []];
            case 'html':
                return [200, '<html><body>Down for maintenance</body></html>', []];
            case 'broken':
                return [200, '{"results":[{"id":"1","na', []];
            case 'cut':
                return [200, '{"results":[', ['Content-Length' => 5000]];
            case 'lost':
                return [504, '', [], 'lost'];
            default:
                $headers = isset($rule['retry']) ? ['Retry-After' => $rule['retry']] : [];
                return [(int) $rule['do'], json_encode(['message' => $rule['message'] ?? 'Problem']), $headers];
        }
    }
    return null;
}

/**
 * Checks a page like Confluence does.
 *
 * @param array $in
 * @return bool
 */
function local_confluencebridge_server_valid_page(array $in): bool {
    $xml = '<r xmlns:ac="a" xmlns:ri="b">' . $in['body']['value'] . '</r>';
    return core_text::strlen($in['title']) <= 255 && @simplexml_load_string($xml) !== false;
}

/**
 * Answers a request from the stored data.
 *
 * @param string $method
 * @param string $path
 * @param array $query
 * @param array $in the body
 * @return array status and data
 */
function local_confluencebridge_server_answer(string $method, string $path, array $query, array $in): array {
    $s = local_confluencebridge_server_data('data.json') + ['next' => 1000, 'spaces' => [], 'pages' => [], 'groups' => [],
        'users' => []];
    $space = fn(array $x) => ['id' => $x['id'], 'key' => $x['key'], 'name' => $x['name']];
    $bykey = fn(string $key) => array_values(array_filter($s['spaces'], fn($x) => strcasecmp($x['key'], $key) === 0))[0] ?? null;

    if ($path === '/wiki/api/v2/spaces') {
        $found = array_filter($s['spaces'], fn($x) => !isset($query['keys']) || $x['key'] === $query['keys']);
        return [200, ['results' => array_map($space, array_values($found))]];
    }
    if (preg_match('~^/wiki/api/v2/spaces/(\d+)$~', $path, $m)) {
        return isset($s['spaces'][$m[1]]) ? [200, $space($s['spaces'][$m[1]])] : [404, []];
    }
    if (preg_match('~^/wiki/api/v2/spaces/(\d+)/pages$~', $path, $m)) {
        $found = array_filter($s['pages'], fn($x) => $x['spaceId'] === $m[1] && $x['status'] === 'current'
            && (!isset($query['title']) || $x['title'] === $query['title']));
        return [200, ['results' => array_values($found)]];
    }
    if ($path === '/wiki/rest/api/space' && $method === 'POST') {
        if (!preg_match('/^[A-Za-z0-9]{1,255}$/', $in['key'] ?? '') || core_text::strlen($in['name']) > 200) {
            return [400, ['message' => 'Space name or key not valid']];
        }
        if ($bykey($in['key'])) {
            return [409, ['message' => 'A space already exists with this key']];
        }
        $id = (string) ++$s['next'];
        $s['spaces'][$id] = ['id' => $id, 'key' => $in['key'], 'name' => $in['name'], 'permissions' => []];
        local_confluencebridge_server_data('data.json', $s);
        return [200, $space($s['spaces'][$id])];
    }
    if ($path === '/wiki/api/v2/pages' && $method === 'POST') {
        if (!local_confluencebridge_server_valid_page($in)) {
            return [400, ['errors' => [['title' => 'Title too long or text not valid']]]];
        }
        $id = (string) ++$s['next'];
        $s['pages'][$id] = ['id' => $id, 'title' => $in['title'], 'spaceId' => $in['spaceId'], 'status' => 'current',
            'version' => ['number' => 1], 'body' => ['view' => ['value' => $in['body']['value']]]];
        local_confluencebridge_server_data('data.json', $s);
        return [200, $s['pages'][$id]];
    }
    if (preg_match('~^/wiki/api/v2/pages/(\d+)$~', $path, $m)) {
        $page = $s['pages'][$m[1]] ?? null;
        if (!$page || ($method === 'PUT' && $page['status'] !== 'current')) {
            return [404, ['errors' => [['code' => 'NOT_FOUND']]]];
        }
        if ($method === 'PUT') {
            if (!local_confluencebridge_server_valid_page($in)) {
                return [400, ['errors' => [['title' => 'Title too long or text not valid']]]];
            }
            if ($in['version']['number'] !== $page['version']['number'] + 1) {
                return [409, ['errors' => [['title' => 'Version must be incremented']]]];
            }
            $page['title'] = $in['title'];
            $page['version']['number']++;
            $page['body']['view']['value'] = $in['body']['value'];
            $s['pages'][$m[1]] = $page;
            local_confluencebridge_server_data('data.json', $s);
        }
        return [200, $page];
    }
    if (preg_match('~^/wiki/rest/api/space/([^/]+)(/permission(?:/(\d+))?)?$~', $path, $m)) {
        $found = $bykey($m[1]);
        if (!$found) {
            return [404, ['message' => 'No space with this key']];
        }
        if (empty($m[2])) {
            return [200, $space($found) + ['permissions' => array_values($found['permissions'])]];
        }
        if ($method === 'DELETE') {
            unset($s['spaces'][$found['id']]['permissions'][$m[3]]);
            local_confluencebridge_server_data('data.json', $s);
            return [204, []];
        }
        $id = (string) ++$s['next'];
        $type = $in['subject']['type'];
        $who = $in['subject']['identifier'];
        $s['spaces'][$found['id']]['permissions'][$id] = [
            'id' => $id,
            'subjects' => [$type => ['results' => [$type === 'user' ? ['accountId' => $who] : ['id' => $who, 'name' => $who]]]],
            'operation' => ['operation' => $in['operation']['key'], 'targetType' => $in['operation']['target']],
        ];
        local_confluencebridge_server_data('data.json', $s);
        return [200, ['id' => (int) $id]];
    }
    if ($path === '/wiki/rest/api/group') {
        $groups = array_slice($s['groups'], (int) ($query['start'] ?? 0), min(200, (int) ($query['limit'] ?? 200)));
        return [200, ['results' => array_map(fn($name) => ['name' => $name, 'id' => 'g' . md5($name)], $groups)]];
    }
    if ($path === '/wiki/rest/api/search/user') {
        $name = preg_match('/"(.*)"/', $query['cql'] ?? '', $m) ? $m[1] : '';
        $found = array_filter($s['users'], fn($user) => str_replace('"', '', $user['displayName']) === $name);
        return [200, ['results' => array_map(fn($user) => ['user' => $user], array_slice(array_values($found), 0, 25))]];
    }
    return [404, ['message' => 'Unknown address']];
}

$context = stream_context_create(['ssl' => ['local_cert' => $options['cert'], 'verify_peer' => false]]);
$flags = STREAM_SERVER_BIND | STREAM_SERVER_LISTEN;
$server = stream_socket_server('tcp://' . $options['host'] . ':' . (int) $options['port'], $errno, $error, $flags, $context);
if (!$server) {
    cli_error($error);
}
$address = $options['host'] . ':' . (int) $options['port'];
cli_writeln('Listening on ' . $address . ', data in ' . $options['data'] . '. Stop with Ctrl+C.');
while (true) {
    $connection = @stream_socket_accept($server, 3600);
    if (!$connection) {
        continue;
    }
    stream_set_timeout($connection, 5);
    if (!@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fclose($connection);
        continue;
    }
    $request = explode(' ', (string) fgets($connection));
    $headers = [];
    while (($line = trim((string) fgets($connection))) !== '') {
        [$name, $value] = explode(':', $line, 2) + [1 => ''];
        $headers[strtolower($name)] = trim($value);
    }
    if (count($request) < 3) {
        fclose($connection);
        continue;
    }
    $body = '';
    $length = (int) ($headers['content-length'] ?? 0);
    while (strlen($body) < $length && !feof($connection)) {
        // Asking for more than there is would wait for the time limit.
        $body .= fread($connection, $length - strlen($body));
    }
    [$method, $address] = $request;
    file_put_contents($options['data'] . '/requests.log', date('H:i:s') . " $method $address\n", FILE_APPEND);
    $answer = local_confluencebridge_server_failure($method, $address);
    if (!$answer || isset($answer[3])) {
        if (str_starts_with($headers['authorization'] ?? '', 'Basic ')) {
            parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
            $path = urldecode((string) parse_url($address, PHP_URL_PATH));
            [$status, $data] = local_confluencebridge_server_answer($method, $path, $query, (array) json_decode($body, true));
        } else {
            [$status, $data] = [401, ['message' => 'Unauthorized']];
        }
        $answer ??= [$status, $status === 204 ? '' : json_encode($data, JSON_UNESCAPED_UNICODE), []];
    }
    [$status, $body, $extra] = $answer;
    if ($status) {
        $out = "HTTP/1.1 $status Answer\r\nContent-Type: application/json\r\nConnection: close\r\n";
        foreach ($extra + ['Content-Length' => strlen($body)] as $name => $value) {
            $out .= "$name: $value\r\n";
        }
        foreach (str_split($out . "\r\n" . $body, 8192) as $part) {
            if (@fwrite($connection, $part) === false) {
                break;
            }
        }
    }
    @fclose($connection);
}
