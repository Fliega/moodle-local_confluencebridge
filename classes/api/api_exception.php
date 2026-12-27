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
 * Raised when Confluence answers with an error or cannot be reached.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_exception extends \moodle_exception {
    /** @var int HTTP status, 0 when there was none (network error). */
    public int $status;
    /** @var int|null Seconds Confluence asked us to wait. */
    public ?int $retryafter;

    /**
     * Constructor.
     *
     * @param string $message Short explanation for humans.
     * @param int $status HTTP status.
     * @param int|null $retryafter Retry-After seconds.
     * @param string|null $detail Extra detail for the debug info.
     */
    public function __construct(string $message, int $status = 0, ?int $retryafter = null, ?string $detail = null) {
        $this->status = $status;
        $this->retryafter = $retryafter;
        parent::__construct('apierror', 'local_confluencebridge', '', $message, $detail);
    }

    /**
     * How long to wait after too many requests: as long as Confluence asks for, at least a minute, at most an hour.
     *
     * @return int Seconds.
     */
    public function wait(): int {
        return min(HOURSECS, max(MINSECS, (int) $this->retryafter));
    }

    /**
     * Whether the next request would most likely fail as well: no connection, wrong credentials, too many requests or an
     * outage. The outage_guard decides when the work has to stop, instead of waiting for each of hundreds of requests.
     *
     * @return bool
     */
    public function concerns_all(): bool {
        return in_array($this->status, [401, 429], true) || $this->is_outage();
    }

    /**
     * No answer, or one that Confluence itself did not give. The request may have been carried out all the same.
     *
     * @return bool
     */
    public function is_outage(): bool {
        return in_array($this->status, [0, 408], true) || $this->status >= 200 && $this->status < 300 || $this->status >= 500;
    }
}
