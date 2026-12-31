<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks;

use Joomla\Jorobo\Tasks\AssetJSON;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class JTaskTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-jtask-' . uniqid('', true);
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
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    public function testBuildFolderIsInsideDist()
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\n");

        $task = new AssetJSON(['base' => $this->tmpDir]);

        $this->assertSame($this->tmpDir . '/dist/foo-1.0.0', $task->getBuildFolder());
    }

    public function testBuildFolderWithoutExtensionIsInsideDist()
    {
        file_put_contents($this->tmpDir . '/jorobo.ini', "version = 1.0.0\nsource = src\n");

        $task = new AssetJSON(['base' => $this->tmpDir]);

        $this->assertSame($this->tmpDir . '/dist/unnamed-1.0.0', $task->getBuildFolder());
    }
}
