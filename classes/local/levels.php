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

/**
 * The four access levels an admin can hand out, and what each means in Confluence terms.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class levels {
    /** @var string Read pages. */
    public const VIEW = 'view';
    /** @var string Read and comment. */
    public const COMMENT = 'comment';
    /** @var string Read, comment, create pages and attachments. */
    public const EDIT = 'edit';
    /** @var string Edit plus delete content and manage the space. */
    public const ADMIN = 'admin';

    /**
     * Levels from weakest to strongest.
     *
     * @return string[]
     */
    public static function all(): array {
        return [self::VIEW, self::COMMENT, self::EDIT, self::ADMIN];
    }

    /**
     * Is this a known level?
     *
     * @param string $level Level name.
     * @return bool
     */
    public static function valid(string $level): bool {
        return in_array($level, self::all(), true);
    }

    /**
     * Confluence operations that make up a level.
     *
     * @param string $level A level.
     * @return array List of [operation, target] pairs; empty for unknown levels.
     */
    public static function operations(string $level): array {
        $view = [['read', 'space']];
        $comment = array_merge($view, [['create', 'comment']]);
        $edit = array_merge($comment, [['create', 'page'], ['create', 'attachment']]);
        $admin = array_merge($edit, [
            ['delete', 'page'], ['delete', 'comment'], ['delete', 'attachment'],
            ['archive', 'page'], ['administer', 'space'],
        ]);
        return match ($level) {
            self::VIEW => $view,
            self::COMMENT => $comment,
            self::EDIT => $edit,
            self::ADMIN => $admin,
            default => [],
        };
    }

    /**
     * Pick the strongest of several levels. A user with two roles gets the higher one.
     *
     * @param string[] $levels Level names; unknown ones are ignored.
     * @return string|null Null when none is valid.
     */
    public static function strongest(array $levels): ?string {
        $best = null;
        $bestrank = -1;
        foreach ($levels as $level) {
            $rank = array_search($level, self::all(), true);
            if ($rank !== false && $rank > $bestrank) {
                $best = $level;
                $bestrank = $rank;
            }
        }
        return $best;
    }
}
