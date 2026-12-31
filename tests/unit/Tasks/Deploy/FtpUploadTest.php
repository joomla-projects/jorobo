<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\FtpUpload;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

#[RequiresPhpExtension('ftp')]
class FtpUploadTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-ftp-' . uniqid('', true);

        mkdir($this->tmpDir . '/src', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setValue(null, null);
    }

    private function createTask(array $ftpSection): FtpUpload
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", array_merge([
            'extension = foo',
            'version = 1.0.0',
            'source = src',
            'target = zip ftp',
        ], $ftpSection)));

        return new FtpUpload(['base' => $this->tmpDir]);
    }

    public function testMissingFtpSectionIsReported(): void
    {
        $result = $this->createTask([])->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('The [ftp] section is missing in jorobo.ini', $result->getMessage());
    }

    public function testMissingHostIsReported(): void
    {
        $result = $this->createTask(['[ftp]', 'user = user', 'password = secret', 'target = /downloads'])->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('The setting "host" is missing in the [ftp] section of jorobo.ini', $result->getMessage());
    }
}
