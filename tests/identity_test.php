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

use local_confluencebridge\local\identity;

/**
 * Tests for the identity field helper (pure parts).
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\local\identity
 */
final class identity_test extends \basic_testcase {
    /**
     * Standard fields and custom profile fields are valid, everything else is not.
     */
    public function test_valid_field(): void {
        foreach (['email', 'username', 'idnumber', 'profile_field_atlassianid', 'profile_field_Work_Mail2'] as $ok) {
            $this->assertTrue(identity::valid_field($ok), $ok);
        }
        foreach (['', 'password', 'id; DROP TABLE', 'profile_field_', 'profile_field_a b', 'PROFILE_FIELD_x'] as $bad) {
            $this->assertFalse(identity::valid_field($bad), $bad);
        }
    }

    /**
     * The short name of a profile field is cut out.
     */
    public function test_profile_shortname(): void {
        $this->assertTrue(identity::is_profile_field('profile_field_atlassianid'));
        $this->assertFalse(identity::is_profile_field('email'));
        $this->assertSame('atlassianid', identity::profile_shortname('profile_field_atlassianid'));
    }

    /**
     * E-mail mode: valid addresses are lower-cased, junk is rejected.
     */
    public function test_normalise_email(): void {
        $this->assertSame('lena@acme.test', identity::normalise('  Lena@Acme.test ', identity::MODE_EMAIL));
        $this->assertNull(identity::normalise('not an email', identity::MODE_EMAIL));
        $this->assertNull(identity::normalise('', identity::MODE_EMAIL));
    }

    /**
     * Account id mode accepts Atlassian id shapes and keeps them unchanged.
     */
    public function test_normalise_accountid(): void {
        $this->assertSame('5b10ac8d82e05b22cc7d4ef5', identity::normalise('5b10ac8d82e05b22cc7d4ef5', identity::MODE_ACCOUNTID));
        $this->assertSame(
            '712020:1a2b3c4d-1111-2222',
            identity::normalise(' 712020:1a2b3c4d-1111-2222 ', identity::MODE_ACCOUNTID)
        );
        $this->assertNull(identity::normalise('short', identity::MODE_ACCOUNTID));
        $this->assertNull(identity::normalise('has spaces in it 123', identity::MODE_ACCOUNTID));
        $this->assertNull(identity::normalise('x"; DROP', identity::MODE_ACCOUNTID));
    }

    /**
     * The fingerprint changes with field, mode and value.
     */
    public function test_fingerprint(): void {
        $base = identity::fingerprint('email', 'email', 'a@b.test');
        $this->assertSame($base, identity::fingerprint('email', 'email', 'a@b.test'));
        $this->assertNotEquals($base, identity::fingerprint('username', 'email', 'a@b.test'));
        $this->assertNotEquals($base, identity::fingerprint('email', 'accountid', 'a@b.test'));
        $this->assertNotEquals($base, identity::fingerprint('email', 'email', 'c@d.test'));
    }

    /**
     * Standard values are read only from allowed columns.
     */
    public function test_standard_value(): void {
        $user = (object) ['email' => ' a@b.test ', 'username' => 'lena', 'password' => 'secret'];
        $this->assertSame('a@b.test', identity::standard_value($user, 'email'));
        $this->assertSame('lena', identity::standard_value($user, 'username'));
        $this->assertSame('', identity::standard_value($user, 'password'));
        $this->assertSame('', identity::standard_value($user, 'idnumber'));
    }

    /**
     * An account id longer than its column is no account id. It would stop the sync of the whole course.
     */
    public function test_accountid_fits_the_table(): void {
        $this->assertSame(str_repeat('a', 100), identity::normalise(str_repeat('a', 100), identity::MODE_ACCOUNTID));
        $this->assertNull(identity::normalise(str_repeat('a', 101), identity::MODE_ACCOUNTID));
    }
}
