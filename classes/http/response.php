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

namespace local_confluencebridge\http;

/**
 * A finished HTTP response. Small on purpose, so tests can build one by hand.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class response {
    /** @var int HTTP status code. */
    public int $status;
    /** @var string Raw body. */
    public string $body;
    /** @var array Headers, lower-cased name => value. */
    public array $headers;

    /**
     * Constructor.
     *
     * @param int $status HTTP status.
     * @param string $body Raw body.
     * @param array $headers Headers, any case.
     */
    public function __construct(int $status, string $body = '', array $headers = []) {
        $this->status = $status;
        $this->body = $body;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * Was this a 2xx answer?
     *
     * @return bool
     */
    public function ok(): bool {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Decode the body as JSON.
     *
     * @return array|null Null when the body is empty or not valid JSON.
     */
    public function json(): ?array {
        if ($this->body === '') {
            return null;
        }
        $data = json_decode($this->body, true);
        return is_array($data) ? $data : null;
    }

    /**
     * Read a header.
     *
     * @param string $name Header name, any case.
     * @return string|null
     */
    public function header(string $name): ?string {
        return $this->headers[strtolower($name)] ?? null;
    }
}
