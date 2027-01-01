<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_confluencebridge;

use local_confluencebridge\api\api_exception;
use local_confluencebridge\api\client;
use local_confluencebridge\api\connection;
use local_confluencebridge\http\moodle_transport;

/**
 * Tests of the real transport against a small server on this computer.
 *
 * @package    local_confluencebridge
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_confluencebridge\http\moodle_transport
 */
final class moodle_transport_test extends \advanced_testcase {
    /** @var resource|null The server. */
    private $process = null;
    /** @var array Its input and output. */
    private array $pipes = [];

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');
    }

    #[\Override]
    protected function tearDown(): void {
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Start the server.
     *
     * @param string $certificate File with certificate and key, empty for a server without encryption.
     * @return string Its address.
     */
    private function start(string $certificate = ''): string {
        $command = [PHP_BINARY, __DIR__ . '/fixtures/stub_server.php', $certificate];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        return ($certificate ? 'https' : 'http') . '://127.0.0.1:' . trim(fgets($this->pipes[1]));
    }

    /**
     * Send a request with a token and return the message of the failure.
     *
     * @param string $url Address.
     * @return string
     */
    private function failure(string $url): string {
        try {
            (new moodle_transport())->request('GET', $url, ['Authorization' => 'Basic plum'], null, 2);
        } catch (api_exception $e) {
            $this->assertTrue($e->is_outage());
            $this->assertStringNotContainsString('plum', $e->getMessage() . $e->debuginfo);
            return $e->getMessage();
        }
        $this->fail('The request has worked.');
    }

    /**
     * Headers and body arrive as they were given.
     */
    public function test_request_arrives(): void {
        $address = $this->start();
        $headers = ['Authorization' => 'Basic plum', 'Content-Type' => 'application/json'];
        $answer = (new moodle_transport())->request('PUT', "$address/wiki?a=1&b=2", $headers, '{"title":"Zoë & p<0.05"}');
        $this->assertSame(200, $answer->status);
        $seen = $answer->json();
        $this->assertStringStartsWith('PUT /wiki?a=1&b=2 ', $seen['head']);
        $this->assertStringContainsString('Authorization: Basic plum', $seen['head']);
        $this->assertStringContainsString('Content-Type: application/json', $seen['head']);
        $this->assertSame('{"title":"Zoë & p<0.05"}', $seen['body']);
    }

    /**
     * A certificate that nobody vouches for ends the connection before the token is sent.
     */
    public function test_unknown_certificate(): void {
        $file = make_request_directory() . '/server.pem';
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($file, $certificate . $private);
        $this->assertStringContainsString('certificate', $this->failure($this->start($file) . '/echo'));
    }

    /**
     * After a redirect to another server, the token stays behind.
     */
    public function test_redirect_to_another_server(): void {
        $address = $this->start();
        $answer = (new moodle_transport())->request('GET', "$address/elsewhere", ['Authorization' => 'Basic plum'], null);
        $this->assertStringContainsString('Host: localhost', $answer->json()['head']);
        $this->assertStringNotContainsString('plum', $answer->body);
    }

    /**
     * The time that Confluence asks for is read from the answer, whatever the case of its name.
     */
    public function test_request_limit(): void {
        $client = new client(
            new connection($this->start(), connection::AUTH_APITOKEN, 'wiki@example.com', 'plum'),
            new moodle_transport()
        );
        try {
            $client->request('GET', '/limit');
            $this->fail('The limit was not noticed.');
        } catch (api_exception $e) {
            $this->assertSame(429, $e->status);
            $this->assertSame(120, $e->wait());
        }
    }

    /**
     * An answer that breaks off and one that never comes are failures of the connection, not empty answers.
     */
    public function test_broken_connections(): void {
        $address = $this->start();
        $this->failure("$address/cut");
        $start = microtime(true);
        $this->failure("$address/silent");
        $this->assertLessThan(10, microtime(true) - $start);
    }

    /**
     * An address in the own network is refused as long as Moodle blocks it.
     */
    public function test_blocked_address(): void {
        $address = $this->start();
        set_config('curlsecurityblockedhosts', '127.0.0.0/8');
        $message = $this->failure("$address/echo");
        $this->assertDebuggingCalled();
        $this->assertStringContainsString((new \core\files\curl_security_helper())->get_blocked_url_string(), $message);
    }
}
