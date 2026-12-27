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
 * Turns the templates admins type ("{shortname}-wiki") into space keys, titles and group names.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class key_generator {
    /** @var int Confluence takes names of spaces up to this length. */
    public const MAX_NAME = 200;
    /** @var int Confluence takes titles of pages up to this length. */
    public const MAX_TITLE = 255;
    /** @var int Longest space key we create. */
    public const MAX_KEY = 25;

    /**
     * Replace {placeholders} in a template.
     *
     * Known placeholders: shortname, fullname, idnumber, id, category. Unknown ones stay as typed,
     * so a typo is visible in the result instead of silently vanishing.
     *
     * @param string $template Template.
     * @param array $vars Placeholder => value.
     * @return string
     */
    public static function render(string $template, array $vars): string {
        $out = preg_replace_callback('/\{([a-z]+)\}/', function (array $m) use ($vars): string {
            return array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0];
        }, $template);
        return trim((string) $out);
    }

    /**
     * Replace {placeholders}, and shorten the full name of the course when the result is too long for Confluence.
     *
     * @param string $template Template.
     * @param array $vars Placeholder => value.
     * @param int $max Largest number of characters.
     * @return string
     */
    public static function render_name(string $template, array $vars, int $max): string {
        $name = self::render($template, $vars);
        $excess = \core_text::strlen($name) - $max;
        if ($excess > 0 && isset($vars['fullname'])) {
            $length = max(0, \core_text::strlen($vars['fullname']) - $excess - 3);
            $vars['fullname'] = trim(\core_text::substr($vars['fullname'], 0, $length)) . '...';
            $name = self::render($template, $vars);
        }
        return \core_text::substr($name, 0, $max);
    }

    /**
     * Build a valid space key.
     *
     * Letters and digits only, upper case, starts with a letter, at most MAX_KEY long.
     * When shortening, the course id stays at the end so two long names do not collide.
     *
     * @param string $template Key template.
     * @param array $vars Placeholder values; "id" is used as the collision-proof suffix.
     * @return string
     */
    public static function space_key(string $template, array $vars): string {
        $raw = self::render($template, $vars);
        $key = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', self::ascii($raw)));
        $id = preg_replace('/[^0-9]/', '', (string) ($vars['id'] ?? ''));
        if ($key === '') {
            $key = 'MDL' . $id;
        }
        if (ctype_digit($key[0])) {
            $key = 'C' . $key;
        }
        if (strlen($key) > self::MAX_KEY) {
            $key = substr($key, 0, self::MAX_KEY - strlen($id)) . $id;
        }
        return $key;
    }

    /**
     * Best-effort transliteration so "Analysis Ü1" gives a usable key.
     *
     * @param string $text Any text.
     * @return string
     */
    private static function ascii(string $text): string {
        $map = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss'];
        $text = strtr($text, $map);
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                $text = $converted;
            }
        }
        return $text;
    }
}
