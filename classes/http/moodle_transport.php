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

use local_confluencebridge\api\api_exception;

/**
 * Transport that uses Moodle's own curl wrapper, so the site proxy and the
 * "blocked hosts" security settings are honoured.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moodle_transport implements transport {
    #[\Override]
    public function request(string $method, string $url, array $headers, ?string $body, int $timeout = 20): response {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $options = [
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_TIMEOUT' => $timeout,
            'CURLOPT_HTTPHEADER' => $lines,
            // Moodle does not check certificates unless it is asked to. Without the check, anybody in between could read the token.
            'CURLOPT_SSL_VERIFYPEER' => 1,
            'CURLOPT_SSL_VERIFYHOST' => 2,
        ];
        $curl = new \curl();
        $method = strtoupper($method);
        if ($method === 'GET') {
            $raw = $curl->get($url, null, $options);
        } else {
            $options['CURLOPT_CUSTOMREQUEST'] = $method;
            $raw = $curl->post($url, $body ?? '', $options);
        }
        if ($curl->get_errno()) {
            throw new api_exception(get_string('api_network', 'local_confluencebridge', $curl->error));
        }
        $info = $curl->get_info();
        if (empty($info['http_code'])) {
            // Moodle has not sent the request, because its settings block the address. The reason comes instead of an answer.
            throw new api_exception(get_string('api_network', 'local_confluencebridge', (string) $raw));
        }
        $responseheaders = [];
        foreach ((array) $curl->get_raw_response() as $line) {
            if (strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $responseheaders[trim($k)] = trim($v);
            }
        }
        return new response((int) ($info['http_code'] ?? 0), (string) $raw, $responseheaders);
    }
}
