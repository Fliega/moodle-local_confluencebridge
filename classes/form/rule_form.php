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

namespace local_confluencebridge\form;

use local_confluencebridge\local\levels;
use local_confluencebridge\local\rolemap_parser;
use local_confluencebridge\local\rule_matcher;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to add or edit a rule.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_form extends \moodleform {
    #[\Override]
    protected function definition() {
        global $DB;
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('header', 'h_where', get_string('rule_where', 'local_confluencebridge'));
        $mform->addElement('text', 'name', get_string('rulename', 'local_confluencebridge'), ['size' => 50]);
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement(
            'select',
            'siteid',
            get_string('site', 'local_confluencebridge'),
            array_map('s', $DB->get_records_menu('local_confluencebridge_site', null, 'name', 'id, name'))
        );

        $mform->addElement('select', 'scopetype', get_string('scope', 'local_confluencebridge'), [
            rule_matcher::SCOPE_SYSTEM => get_string('scope_system', 'local_confluencebridge'),
            rule_matcher::SCOPE_CATEGORY => get_string('scope_category', 'local_confluencebridge'),
            rule_matcher::SCOPE_COURSE => get_string('scope_course', 'local_confluencebridge'),
        ]);
        $mform->addHelpButton('scopetype', 'scope', 'local_confluencebridge');

        $mform->addElement('select', 'categoryid', get_string('category'), \core_course_category::make_categories_list());
        $mform->hideIf('categoryid', 'scopetype', 'neq', rule_matcher::SCOPE_CATEGORY);

        $mform->addElement('text', 'courseid', get_string('courseid', 'local_confluencebridge'), ['size' => 10]);
        $mform->setType('courseid', PARAM_INT);
        $mform->hideIf('courseid', 'scopetype', 'neq', rule_matcher::SCOPE_COURSE);

        $mform->addElement('text', 'priority', get_string('priority', 'local_confluencebridge'), ['size' => 5]);
        $mform->setType('priority', PARAM_INT);
        $mform->setDefault('priority', 0);
        $mform->addHelpButton('priority', 'priority', 'local_confluencebridge');

        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', 'local_confluencebridge'));
        $mform->setDefault('enabled', 1);

        $mform->addElement('header', 'h_space', get_string('rule_space', 'local_confluencebridge'));
        $mform->addElement('select', 'linkmode', get_string('linkmode', 'local_confluencebridge'), [
            'ownspace' => get_string('linkmode_ownspace', 'local_confluencebridge'),
            'sharedspace' => get_string('linkmode_sharedspace', 'local_confluencebridge'),
            'existing' => get_string('linkmode_existing', 'local_confluencebridge'),
        ]);
        $mform->addHelpButton('linkmode', 'linkmode', 'local_confluencebridge');

        $mform->addElement('text', 'spacekeytemplate', get_string('spacekeytemplate', 'local_confluencebridge'), ['size' => 30]);
        $mform->setType('spacekeytemplate', PARAM_RAW_TRIMMED);
        $mform->setDefault('spacekeytemplate', 'M{id}');
        $mform->addHelpButton('spacekeytemplate', 'spacekeytemplate', 'local_confluencebridge');
        $mform->hideIf('spacekeytemplate', 'linkmode', 'neq', 'ownspace');

        $mform->addElement('text', 'spacenametemplate', get_string('spacenametemplate', 'local_confluencebridge'), ['size' => 40]);
        $mform->setType('spacenametemplate', PARAM_TEXT);
        $mform->setDefault('spacenametemplate', '{fullname}');
        $mform->hideIf('spacenametemplate', 'linkmode', 'neq', 'ownspace');

        $mform->addElement('text', 'sharedspacekey', get_string('sharedspacekey', 'local_confluencebridge'), ['size' => 20]);
        $mform->setType('sharedspacekey', PARAM_RAW_TRIMMED);
        $mform->hideIf('sharedspacekey', 'linkmode', 'eq', 'ownspace');

        $mform->addElement('text', 'parentpageid', get_string('parentpageid', 'local_confluencebridge'), ['size' => 20]);
        $mform->setType('parentpageid', PARAM_RAW_TRIMMED);
        $mform->hideIf('parentpageid', 'linkmode', 'neq', 'sharedspace');

        $mform->addElement(
            'text',
            'pagetitletemplate',
            get_string('pagetitletemplate', 'local_confluencebridge'),
            ['size' => 40]
        );
        $mform->setType('pagetitletemplate', PARAM_TEXT);
        $mform->setDefault('pagetitletemplate', '{fullname} ({shortname})');
        $mform->hideIf('pagetitletemplate', 'linkmode', 'eq', 'existing');

        $mform->addElement('advcheckbox', 'autocreate', get_string('autocreate', 'local_confluencebridge'));
        $mform->addHelpButton('autocreate', 'autocreate', 'local_confluencebridge');

        $mform->addElement('text', 'allowedspaces', get_string('allowedspaces', 'local_confluencebridge'), ['size' => 50]);
        $mform->setType('allowedspaces', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('allowedspaces', 'allowedspaces', 'local_confluencebridge');

        $mform->addElement('header', 'h_publish', get_string('rule_publish', 'local_confluencebridge'));
        foreach (['activities', 'participants', 'announcements'] as $option) {
            $mform->addElement('advcheckbox', 'publish_' . $option, get_string('publish_' . $option, 'local_confluencebridge'));
        }
        $mform->setDefault('publish_activities', 1);

        $mform->addElement('header', 'h_perms', get_string('rule_permissions', 'local_confluencebridge'));
        $mform->addElement('select', 'permmode', get_string('permmode', 'local_confluencebridge'), [
            'none' => get_string('permmode_none', 'local_confluencebridge'),
            'groups' => get_string('permmode_groups', 'local_confluencebridge'),
            'users' => get_string('permmode_users', 'local_confluencebridge'),
        ]);
        $mform->addHelpButton('permmode', 'permmode', 'local_confluencebridge');
        $mform->addElement('textarea', 'rolemap', get_string('rolemap', 'local_confluencebridge'), ['rows' => 6, 'cols' => 60]);
        $mform->setType('rolemap', PARAM_RAW);
        $mform->addHelpButton('rolemap', 'rolemap', 'local_confluencebridge');
        $mform->hideIf('rolemap', 'permmode', 'eq', 'none');

        // As long as the columns of the table.
        $lengths = ['name' => 255, 'spacekeytemplate' => 100, 'spacenametemplate' => 255, 'sharedspacekey' => 100,
            'parentpageid' => 40, 'pagetitletemplate' => 255];
        foreach ($lengths as $field => $length) {
            $mform->addRule($field, get_string('maximumchars', '', $length), 'maxlength', $length, 'client');
        }
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        global $DB;
        $errors = parent::validation($data, $files);
        $courseid = $data['courseid'] ?? 0;
        if ((int) $data['scopetype'] === rule_matcher::SCOPE_COURSE && !$DB->record_exists('course', ['id' => $courseid])) {
            $errors['courseid'] = get_string('error_nocourse', 'local_confluencebridge');
        }
        if ($data['linkmode'] !== 'ownspace' && trim($data['sharedspacekey'] ?? '') === '') {
            $errors['sharedspacekey'] = get_string('required');
        }
        // The browser does not send fields that are hidden for the chosen settings.
        $parent = trim($data['parentpageid'] ?? '');
        if ($data['linkmode'] === 'sharedspace' && $parent !== '' && !ctype_digit($parent)) {
            $errors['parentpageid'] = get_string('error_pageid', 'local_confluencebridge');
        }
        if ($data['permmode'] !== 'none') {
            $parsed = rolemap_parser::parse($data['rolemap'] ?? '', $data['permmode']);
            if (!$parsed['entries'] && !$parsed['errors']) {
                $errors['rolemap'] = get_string('required');
            } else if ($parsed['errors']) {
                $errors['rolemap'] = implode(' ', $parsed['errors']);
            } else {
                foreach ($parsed['entries'] as $entry) {
                    if (!$DB->record_exists('role', ['shortname' => $entry['role']])) {
                        $errors['rolemap'] = get_string('error_norole', 'local_confluencebridge', $entry['role']);
                    }
                }
            }
        }
        return $errors;
    }
}
