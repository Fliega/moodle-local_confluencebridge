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

/**
 * Everything needed to talk to one Confluence Cloud site (one tenant).
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class connection {
    /** @var string Authentication by e-mail + API token (basic auth). */
    public const AUTH_APITOKEN = 'apitoken';
    /** @var string Authentication by an OAuth 2.0 (3LO) access token. */
    public const AUTH_OAUTH = 'oauth';

    /** @var string Site URL, for example https://acme.atlassian.net. */
    private string $siteurl;
    /** @var string One of the AUTH_ constants. */
    private string $authtype;
    /** @var string Atlassian account e-mail (API token mode). */
    private string $email;
    /** @var string API token, or OAuth access token. */
    private string $secret;
    /** @var string Atlassian cloud id (OAuth mode). */
    private string $cloudid;

    /**
     * Constructor.
     *
     * @param string $siteurl Site URL.
     * @param string $authtype AUTH_APITOKEN or AUTH_OAUTH.
     * @param string $email Account e-mail (API token mode).
     * @param string $secret Token.
     * @param string $cloudid Cloud id (OAuth mode).
     */
    public function __construct(string $siteurl, string $authtype, string $email, string $secret, string $cloudid = '') {
        $this->siteurl = rtrim(trim($siteurl), '/');
        $this->authtype = $authtype;
        $this->email = $email;
        $this->secret = $secret;
        $this->cloudid = $cloudid;
    }

    /**
     * Base URL all API paths are appended to.
     *
     * With OAuth the calls go through the Atlassian gateway, not the site host.
     *
     * @return string
     */
    public function base_url(): string {
        if ($this->authtype === self::AUTH_OAUTH) {
            return 'https://api.atlassian.com/ex/confluence/' . $this->cloudid;
        }
        return $this->siteurl;
    }

    /**
     * The Authorization header value.
     *
     * @return string
     */
    public function auth_header(): string {
        if ($this->authtype === self::AUTH_OAUTH) {
            return 'Bearer ' . $this->secret;
        }
        return 'Basic ' . base64_encode($this->email . ':' . $this->secret);
    }

    /**
     * Host name of the site, lower case.
     *
     * @return string
     */
    public function host(): string {
        return strtolower((string) parse_url($this->siteurl, PHP_URL_HOST));
    }

    /**
     * The site URL without trailing slash.
     *
     * @return string
     */
    public function site_url(): string {
        return $this->siteurl;
    }
}
