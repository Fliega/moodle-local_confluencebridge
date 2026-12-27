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

/**
 * Sign-in at Atlassian that answers without a network. Everything about tokens is done by the class of Moodle.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class fake_oauth_client extends \core\oauth2\client {
    /** @var string What Atlassian says about the person. */
    public string $me = '{"account_id":"712020:first-account"}';
    /** @var int Requests for tokens so far. */
    public int $tokens = 0;

    #[\Override]
    public function post($url, $params = '', $options = []) {
        $this->tokens++;
        $this->info = ['http_code' => 200];
        return json_encode(['access_token' => 'access' . $this->tokens, 'refresh_token' => 'refresh' . $this->tokens,
            'expires_in' => 3600]);
    }

    #[\Override]
    public function get($url, $params = [], $options = []) {
        return $this->me;
    }
}
