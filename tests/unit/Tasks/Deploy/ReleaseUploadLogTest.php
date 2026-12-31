<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseUploadLogTest extends TestCase
{
    private const TOKEN = 'ghp_jorobotesttoken0123456789';

    private string $tmpDir;

    /** @var resource|null */
    private $server;

    private int $port;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-upload-' . uniqid('', true);
        mkdir($this->tmpDir . '/dist', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = testextension',
            'version = 1.0.0',
            'source = src',
            'target = zip',
        ]));
        file_put_contents($this->tmpDir . '/dist/testextension-1.0.0.zip', 'zip content');

        $this->startServer();
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        (new Filesystem())->remove($this->tmpDir);
    }

    private function startServer(): void
    {
        // Let the OS pick a free port
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name   = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->port = (int) substr($name, strrpos($name, ':') + 1);

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, JPATH_BASE . '/tests/fixtures/github-upload/router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $this->tmpDir . '/server.log', 'a'], 2 => ['file', $this->tmpDir . '/server.log', 'a']],
            $pipes
        );

        for ($i = 0; $i < 50; $i++) {
            $connection = @fsockopen('127.0.0.1', $this->port);

            if ($connection) {
                fclose($connection);

                return;
            }

            usleep(100000);
        }

        $this->markTestSkipped('Could not start the PHP built-in web server');
    }

    public function testUploadDoesNotWriteTheTokenToTheLog(): void
    {
        $uploadUrl = 'http://127.0.0.1:' . $this->port . '/repos/o/r/releases/1/assets{?name,label}';

        $process = proc_open(
            [PHP_BINARY, JPATH_BASE . '/tests/fixtures/github-upload/upload.php', $this->tmpDir, $uploadUrl, self::TOKEN],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, $stdout . $stderr);
        $this->assertStringContainsString('uploaded', $stdout . $stderr, 'The upload did not reach the test server');
        $this->assertStringNotContainsString(self::TOKEN, $stdout);
        $this->assertStringNotContainsString(self::TOKEN, $stderr);
    }
}
