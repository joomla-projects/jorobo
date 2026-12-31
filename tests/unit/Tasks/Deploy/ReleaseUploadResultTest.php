<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Release;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Result;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ReleaseUploadResultTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    /** @var resource|null */
    private $server;

    private int $port;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-release-upload-' . uniqid('', true);
        mkdir($this->tmpDir . '/dist', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = testextension',
            'version = 1.0.0',
            'source = src',
            'target = zip',
        ]));
        file_put_contents($this->tmpDir . '/dist/testextension-1.0.0.zip', 'zip content');
    }

    protected function tearDown(): void
    {
        if (\is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setValue(null, null);
    }

    private function startServer(): void
    {
        // Let the OS pick a free port
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name   = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->port = (int) substr($name, strrpos($name, ':') + 1);

        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $this->port, JPATH_BASE . '/tests/fixtures/github-upload-status/router.php'],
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

    private function upload(int $status): mixed
    {
        $this->startServer();

        $uploadUrl = 'http://127.0.0.1:' . $this->port . '/' . $status . '/repos/o/r/releases/1/assets{?name,label}';
        $release   = new Release(['base' => $this->tmpDir]);
        $method    = new \ReflectionMethod($release, 'uploadToGithub');

        return $method->invoke($release, '1.0.0', 'token', $uploadUrl);
    }

    public function testSuccessfulUploadReturnsSuccess(): void
    {
        $result = $this->upload(201);

        $this->assertInstanceOf(Result::class, $result);
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testRejectedUploadReturnsAnError(): void
    {
        $result = $this->upload(422);

        $this->assertInstanceOf(Result::class, $result);
        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('422', $result->getMessage());
        $this->assertStringContainsString('Validation Failed', $result->getMessage());
    }

    public function testUnauthorizedUploadReturnsAnError(): void
    {
        $result = $this->upload(401);

        $this->assertInstanceOf(Result::class, $result);
        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('401', $result->getMessage());
    }

    public function testMissingPackageReturnsAnError(): void
    {
        unlink($this->tmpDir . '/dist/testextension-1.0.0.zip');

        $release = new Release(['base' => $this->tmpDir]);
        $method  = new \ReflectionMethod($release, 'uploadToGithub');
        $result  = $method->invoke($release, '1.0.0', 'token', 'http://127.0.0.1:1/assets{?name,label}');

        $this->assertInstanceOf(Result::class, $result);
        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('does not exist', $result->getMessage());
    }
}
