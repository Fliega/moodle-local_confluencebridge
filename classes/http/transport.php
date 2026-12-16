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
 * Sends one HTTP request. The production class wraps Moodle's curl, tests use a fake.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface transport {
    /**
     * Send a request.
     *
     * @param string $method GET, POST, PUT or DELETE.
     * @param string $url Absolute URL.
     * @param array $headers Header name => value.
     * @param string|null $body Request body.
     * @param int $timeout Seconds.
     * @return response
     */
    public function request(string $method, string $url, array $headers, ?string $body, int $timeout = 20): response;
}
