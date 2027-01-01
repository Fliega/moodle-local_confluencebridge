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

use local_confluencebridge\api\connection;
use local_confluencebridge\local\identity;
use local_confluencebridge\local\site_repository;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to add or edit a Confluence site.
 *
 * @package    local_confluencebridge
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'name', get_string('sitename', 'local_confluencebridge'), ['size' => 40]);
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->addRule('name', null, 'required', null, 'client');

        $mform->addElement('text', 'siteurl', get_string('siteurl', 'local_confluencebridge'), ['size' => 50]);
        $mform->setType('siteurl', PARAM_URL);
        $mform->addRule('siteurl', null, 'required', null, 'client');
        $mform->addHelpButton('siteurl', 'siteurl', 'local_confluencebridge');

        $mform->addElement('select', 'authtype', get_string('authtype', 'local_confluencebridge'), [
            connection::AUTH_APITOKEN => get_string('auth_apitoken', 'local_confluencebridge'),
            connection::AUTH_OAUTH => get_string('auth_oauth', 'local_confluencebridge'),
        ]);
        $mform->addHelpButton('authtype', 'authtype', 'local_confluencebridge');

        $mform->addElement('text', 'email', get_string('accountemail', 'local_confluencebridge'), ['size' => 40]);
        $mform->setType('email', PARAM_RAW_TRIMMED);
        $mform->hideIf('email', 'authtype', 'neq', connection::AUTH_APITOKEN);

        $mform->addElement('passwordunmask', 'secret', get_string('apitoken', 'local_confluencebridge'), ['size' => 50]);
        $mform->setType('secret', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('secret', 'apitoken', 'local_confluencebridge');
        $mform->hideIf('secret', 'authtype', 'neq', connection::AUTH_APITOKEN);

        $issuers = [0 => get_string('choosedots')];
        foreach (\core\oauth2\api::get_all_issuers() as $issuer) {
            $issuers[$issuer->get('id')] = $issuer->get('name');
        }
        $mform->addElement('select', 'issuerid', get_string('issuer', 'local_confluencebridge'), $issuers);
        $mform->hideIf('issuerid', 'authtype', 'neq', connection::AUTH_OAUTH);

        $mform->addElement('text', 'cloudid', get_string('cloudid', 'local_confluencebridge'), ['size' => 40]);
        $mform->setType('cloudid', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('cloudid', 'cloudid', 'local_confluencebridge');
        $mform->hideIf('cloudid', 'authtype', 'neq', connection::AUTH_OAUTH);

        $mform->addElement('header', 'h_identity', get_string('identity', 'local_confluencebridge'));
        $mform->addElement(
            'select',
            'identityfield',
            get_string('identityfield', 'local_confluencebridge'),
            identity::field_options()
        );
        $mform->setDefault('identityfield', 'email');
        $mform->addHelpButton('identityfield', 'identityfield', 'local_confluencebridge');
        $mform->addElement('select', 'identitymode', get_string('identitymode', 'local_confluencebridge'), [
            identity::MODE_EMAIL => get_string('identitymode_email', 'local_confluencebridge'),
            identity::MODE_ACCOUNTID => get_string('identitymode_accountid', 'local_confluencebridge'),
        ]);
        $mform->addHelpButton('identitymode', 'identitymode', 'local_confluencebridge');

        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', 'local_confluencebridge'));
        $mform->setDefault('enabled', 1);

        // As long as the columns of the table.
        foreach (['name' => 255, 'siteurl' => 255, 'email' => 255, 'cloudid' => 100] as $field => $length) {
            $mform->addRule($field, get_string('maximumchars', '', $length), 'maxlength', $length, 'client');
        }
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!identity::valid_field($data['identityfield'])) {
            $errors['identityfield'] = get_string('error_identityfield', 'local_confluencebridge');
        }
        $url = parse_url($data['siteurl']);
        if (empty($url['scheme']) || $url['scheme'] !== 'https' || empty($url['host'])) {
            $errors['siteurl'] = get_string('error_https', 'local_confluencebridge');
        }
        if ($data['authtype'] === connection::AUTH_APITOKEN) {
            if (!validate_email($data['email'])) {
                $errors['email'] = get_string('error_email', 'local_confluencebridge');
            }
            $id = (int) ($data['id'] ?? 0);
            if (trim($data['secret']) === '' && site_repository::needs_secret($id, $data['siteurl'])) {
                $errors['secret'] = $id ? get_string('error_newaddress', 'local_confluencebridge') : get_string('required');
            }
        } else {
            if (empty($data['issuerid'])) {
                $errors['issuerid'] = get_string('required');
            }
            if (trim($data['cloudid']) === '') {
                $errors['cloudid'] = get_string('required');
            }
        }
        return $errors;
    }
}
