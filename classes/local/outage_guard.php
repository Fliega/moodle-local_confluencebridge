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

use local_confluencebridge\api\api_exception;

/**
 * Decides when a series of requests has to stop.
 *
 * Wrong credentials and too many requests stop it at once. A single request can fail for its own reasons, so an outage is
 * only assumed after several failures in a row.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class outage_guard {
    /** @var int So many failures in a row count as an outage. */
    private const MAX_IN_A_ROW = 3;

    /** @var int Failures since the last request that Confluence answered. */
    private int $failures = 0;

    /**
     * A request was answered.
     *
     * @return void
     */
    public function answered(): void {
        $this->failures = 0;
    }

    /**
     * A request failed.
     *
     * @param api_exception $e What happened.
     * @return bool Whether to stop.
     */
    public function stops(api_exception $e): bool {
        if (!$e->concerns_all()) {
            $this->failures = 0;
            return false;
        }
        return !$e->is_outage() || ++$this->failures >= self::MAX_IN_A_ROW;
    }
}
