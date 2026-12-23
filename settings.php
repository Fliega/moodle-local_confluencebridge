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

/**
 * Admin menu entries and global settings.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_confluencebridge',
        get_string('pluginname', 'local_confluencebridge')
    ));

    $pages = [
        'sites' => 'sites.php',
        'rules' => 'rules.php',
        'logs' => 'logs.php',
    ];
    foreach ($pages as $name => $file) {
        $ADMIN->add('local_confluencebridge', new admin_externalpage(
            'local_confluencebridge_' . $name,
            get_string('page_' . $name, 'local_confluencebridge'),
            new moodle_url('/local/confluencebridge/' . $file),
            'local/confluencebridge:manage'
        ));
    }

    $settings = new admin_settingpage(
        'local_confluencebridge_settings',
        get_string('settings', 'local_confluencebridge'),
        'local/confluencebridge:manage'
    );
    $settings->add(new admin_setting_configcheckbox(
        'local_confluencebridge/dryrun',
        get_string('dryrun', 'local_confluencebridge'),
        get_string('dryrun_desc', 'local_confluencebridge'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'local_confluencebridge/resolveemail',
        get_string('resolveemail', 'local_confluencebridge'),
        get_string('resolveemail_desc', 'local_confluencebridge'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'local_confluencebridge/loglifetime',
        get_string('loglifetime', 'local_confluencebridge'),
        get_string('loglifetime_desc', 'local_confluencebridge'),
        90,
        PARAM_INT
    ));
    $ADMIN->add('local_confluencebridge', $settings);
}
