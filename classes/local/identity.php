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
 * Decides which Moodle user field identifies a person on the Confluence side.
 *
 * The field can be a standard one (e-mail, username, ID number, ...) or any custom profile field.
 * What the field holds is described by the mode: an e-mail address to look up in Confluence,
 * or the Atlassian account id itself.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class identity {
    /** @var string The field holds an e-mail address; Confluence is asked who has it. */
    public const MODE_EMAIL = 'email';
    /** @var string The field holds the Atlassian account id; no lookup needed. */
    public const MODE_ACCOUNTID = 'accountid';
    /** @var string Prefix of custom profile field names in the setting. */
    public const PROFILE_PREFIX = 'profile_field_';
    /** @var string[] Standard user columns that may be used. */
    public const STANDARD_FIELDS = ['email', 'username', 'idnumber', 'phone1', 'phone2', 'institution', 'department'];

    /**
     * Is this an allowed field setting?
     *
     * @param string $field For example email or profile_field_atlassianid.
     * @return bool
     */
    public static function valid_field(string $field): bool {
        return in_array($field, self::STANDARD_FIELDS, true)
            || (bool) preg_match('/^' . self::PROFILE_PREFIX . '[A-Za-z0-9_]+$/', $field);
    }

    /**
     * Is the field a custom profile field?
     *
     * @param string $field Field setting.
     * @return bool
     */
    public static function is_profile_field(string $field): bool {
        return strpos($field, self::PROFILE_PREFIX) === 0 && self::valid_field($field);
    }

    /**
     * Short name of a custom profile field.
     *
     * @param string $field Field setting such as profile_field_atlassianid.
     * @return string The short name, here atlassianid.
     */
    public static function profile_shortname(string $field): string {
        return substr($field, strlen(self::PROFILE_PREFIX));
    }

    /**
     * Clean up a raw value so it can be compared or sent.
     *
     * @param string $value What the user field holds.
     * @param string $mode MODE_EMAIL or MODE_ACCOUNTID.
     * @return string|null Null when the value cannot be used in this mode.
     */
    public static function normalise(string $value, string $mode): ?string {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($mode === self::MODE_ACCOUNTID) {
            // Not longer than the columns that keep it: one wrong value would stop the sync of the whole course.
            return preg_match('/^[A-Za-z0-9:_-]{10,100}$/D', $value) ? $value : null;
        }
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? strtolower($value) : null;
    }

    /**
     * Fingerprint of "which field, which value, which mode". When it changes, the stored match is stale.
     *
     * @param string $field Field setting.
     * @param string $mode Mode.
     * @param string $value Normalised value.
     * @return string
     */
    public static function fingerprint(string $field, string $mode, string $value): string {
        return sha1($field . '|' . $mode . '|' . $value);
    }

    /**
     * Value of a standard field for one user.
     *
     * @param \stdClass $user User row.
     * @param string $field Standard field name.
     * @return string
     */
    public static function standard_value(\stdClass $user, string $field): string {
        return in_array($field, self::STANDARD_FIELDS, true) ? trim((string) ($user->{$field} ?? '')) : '';
    }

    /**
     * Values of a custom profile field for many users, in one query.
     *
     * @param int[] $userids User ids.
     * @param string $shortname Profile field short name.
     * @return array userid => value
     */
    public static function profile_values(array $userids, string $shortname): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['shortname'] = $shortname;
        $sql = "SELECT d.userid, d.data
                  FROM {user_info_data} d
                  JOIN {user_info_field} f ON f.id = d.fieldid
                 WHERE f.shortname = :shortname AND d.userid $insql";
        return $DB->get_records_sql_menu($sql, $params);
    }

    /**
     * Raw values of the chosen field for many users.
     *
     * @param int[] $userids User ids.
     * @param string $field Field setting.
     * @return array userid => raw value
     */
    public static function values_for(array $userids, string $field): array {
        global $DB;
        if (!$userids || !self::valid_field($field)) {
            return [];
        }
        if (self::is_profile_field($field)) {
            return array_map('trim', self::profile_values($userids, self::profile_shortname($field)));
        }
        $values = [];
        foreach ($DB->get_records_list('user', 'id', $userids, '', 'id, ' . $field) as $user) {
            $values[$user->id] = self::standard_value($user, $field);
        }
        return $values;
    }

    /**
     * The choices for the "identify people by" menu: standard fields and every custom profile field.
     *
     * @return array field setting => label
     */
    public static function field_options(): array {
        global $DB;
        $options = [
            'email' => get_string('email'),
            'username' => get_string('username'),
            'idnumber' => get_string('idnumber'),
            'phone1' => get_string('phone1'),
            'phone2' => get_string('phone2'),
            'institution' => get_string('institution'),
            'department' => get_string('department'),
        ];
        foreach ($DB->get_records('user_info_field', null, 'name', 'id, shortname, name') as $field) {
            $options[self::PROFILE_PREFIX . $field->shortname] =
                get_string('identity_profilefield', 'local_confluencebridge', format_string($field->name));
        }
        return $options;
    }
}
