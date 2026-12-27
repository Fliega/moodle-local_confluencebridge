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

use local_confluencebridge\http\response;
use local_confluencebridge\http\transport;

/**
 * A transport for tests: plays back canned answers and remembers every request.
 *
 * Answers are matched by "METHOD path-prefix". The first match wins; unmatched requests get a 404.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_transport implements transport {
    /** @var array Recorded requests: method, url, headers, body. */
    public array $requests = [];
    /** @var callable|null Called with every request before it is answered. */
    public $before = null;
    /** @var callable|null Called with every request and its answer, returns the answer that arrives. */
    public $after = null;
    /** @var array Canned answers: [pattern, response|callable]. */
    private array $routes = [];

    /**
     * Add a canned answer.
     *
     * @param string $pattern "METHOD /path/prefix", the path is matched against the start of the path and query.
     * @param response|callable $answer A response, or a callable receiving the request array.
     * @return self
     */
    public function on(string $pattern, $answer): self {
        $this->routes[] = [$pattern, $answer];
        return $this;
    }

    /**
     * Shortcut for a JSON answer.
     *
     * @param string $pattern Route pattern.
     * @param array $data Body.
     * @param int $status Status.
     * @return self
     */
    public function json(string $pattern, array $data, int $status = 200): self {
        return $this->on($pattern, new response($status, json_encode($data)));
    }

    #[\Override]
    public function request(string $method, string $url, array $headers, ?string $body, int $timeout = 20): response {
        $request = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $this->requests[] = $request;
        if ($this->before) {
            ($this->before)($request);
        }
        $answer = $this->answer($method, $url, $request);
        return $this->after ? ($this->after)($request, $answer) : $answer;
    }

    /**
     * The canned answer for a request.
     *
     * @param string $method HTTP method.
     * @param string $url Address.
     * @param array $request The request as it is remembered.
     * @return response
     */
    private function answer(string $method, string $url, array $request): response {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);
        $target = $path . ($query ? '?' . $query : '');
        foreach ($this->routes as [$pattern, $answer]) {
            [$routemethod, $routepath] = explode(' ', $pattern, 2);
            if ($routemethod === $method && strpos($target, $routepath) === 0) {
                return is_callable($answer) ? $answer($request) : $answer;
            }
        }
        return new response(404, '{"message":"no canned answer for ' . $method . ' ' . $target . '"}');
    }

    /**
     * Requests with the given method whose URL contains a fragment.
     *
     * @param string $method HTTP method.
     * @param string $fragment Part of the URL.
     * @return array
     */
    public function sent(string $method, string $fragment = ''): array {
        return array_values(array_filter($this->requests, fn($r) => $r['method'] === $method
            && ($fragment === '' || strpos($r['url'], $fragment) !== false)));
    }
}
