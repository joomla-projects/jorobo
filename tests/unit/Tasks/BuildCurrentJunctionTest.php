<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks;

use Joomla\Jorobo\Tasks\JTask;
use Joomla\Jorobo\Tasks\Tasks;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class BuildCurrentJunctionTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'jorobo-build-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\n");
    }

    protected function tearDown(): void
    {
        // Remove the junction itself first, so its target isn't touched through it
        $current = $this->tmpDir . '\dist\current';

        if (is_dir($current) || @readlink($current) !== false) {
            rmdir($current);
        }

        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    public function testBrokenCurrentJunctionIsReplacedOnWindows()
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
            $this->markTestSkipped('Junctions only exist on Windows');
        }

        // A junction to a build folder that has been deleted since
        mkdir($this->tmpDir . '/dist/foo-0.9.0');
        exec('mklink /J "' . $this->tmpDir . '\dist\current" "' . $this->tmpDir . '\dist\foo-0.9.0" 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
        rmdir($this->tmpDir . '/dist/foo-0.9.0');

        $result = $this->taskBuild(['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        clearstatcache();
        $this->assertDirectoryExists($this->tmpDir . '\dist\current');
        $this->assertSame(realpath($this->tmpDir . '/dist/foo-1.0.0'), realpath($this->tmpDir . '\dist\current'));
    }
}
