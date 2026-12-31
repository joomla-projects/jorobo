<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks;

use Joomla\Jorobo\Tasks\JTask;
use Joomla\Jorobo\Tasks\Map;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the error handling of Map and its copy fallback on Windows. The symlink capabilities and the OS are
 * simulated, so these tests run everywhere.
 */
class MapFallbackTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;
    private string $joomlaDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $base            = sys_get_temp_dir() . '/jorobo-map-fallback-' . uniqid('', true);
        $this->tmpDir    = $base . '/repo';
        $this->joomlaDir = $base . '/joomla';

        mkdir($this->tmpDir . '/src/modules/mod_test/tmpl', 0777, true);
        file_put_contents($this->tmpDir . '/src/modules/mod_test/mod_test.xml', '<extension/>');
        file_put_contents($this->tmpDir . '/src/modules/mod_test/tmpl/default.php', 'new');
        mkdir($this->tmpDir . '/src/administrator/language/en-GB', 0777, true);
        file_put_contents($this->tmpDir . '/src/administrator/language/en-GB/mod_test.ini', 'KEY="value"');

        // An installed version of the module that the mapping replaces
        mkdir($this->joomlaDir . '/modules/mod_test/tmpl', 0777, true);
        file_put_contents($this->joomlaDir . '/modules/mod_test/tmpl/default.php', 'installed');
        file_put_contents($this->joomlaDir . '/modules/mod_test/stale.php', 'stale');
        mkdir($this->joomlaDir . '/administrator/language/en-GB', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = test\nversion = 1.0.0\nsource = src\ntarget = package\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->tmpDir));
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    private function newTask(bool $canSymlink, bool $createSymlink, bool $windows): Map
    {
        return new class ($this->joomlaDir, ['base' => $this->tmpDir], $canSymlink, $createSymlink, $windows) extends Map {
            public function __construct($target, $params, private bool $probe, private bool $link, private bool $windows)
            {
                parent::__construct($target, $params);
            }

            protected function canSymlink()
            {
                return $this->probe;
            }

            protected function createSymlink($source, $target)
            {
                return $this->link && parent::createSymlink($source, $target);
            }

            protected function isWindows()
            {
                return $this->windows;
            }
        };
    }

    public function testWindowsWithoutSymlinkRightsCopiesTheFiles(): void
    {
        $result = $this->newTask(false, false, true)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertStringContainsString('copying', $result->getMessage());

        $module = $this->joomlaDir . '/modules/mod_test';

        $this->assertFalse(is_link($module));
        $this->assertSame('new', file_get_contents($module . '/tmpl/default.php'));
        $this->assertFileExists($module . '/mod_test.xml');
        // The old folder is replaced, not merged
        $this->assertFileDoesNotExist($module . '/stale.php');
        $this->assertSame('KEY="value"', file_get_contents($this->joomlaDir . '/administrator/language/en-GB/mod_test.ini'));
    }

    public function testWithoutSymlinkRightsElsewhereNothingIsDeleted(): void
    {
        $result = $this->newTask(false, false, false)->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('Symlinks can\'t be created', $result->getMessage());
        $this->assertSame('installed', file_get_contents($this->joomlaDir . '/modules/mod_test/tmpl/default.php'));
        $this->assertFileExists($this->joomlaDir . '/modules/mod_test/stale.php');
    }

    public function testFailedSymlinkIsReported(): void
    {
        $result = $this->newTask(true, false, false)->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('mod_test', $result->getMessage());
    }

    public function testFailedSymlinkOnWindowsFallsBackToCopy(): void
    {
        $result = $this->newTask(true, false, true)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame('new', file_get_contents($this->joomlaDir . '/modules/mod_test/tmpl/default.php'));
    }

    public function testSymlinkProbeLeavesNothingBehind(): void
    {
        $method = new \ReflectionMethod(Map::class, 'canSymlink');
        $method->invoke(new Map($this->joomlaDir, ['base' => $this->tmpDir]));

        $this->assertSame([], glob($this->joomlaDir . '/.jorobo-symlink-probe-*') ?: []);
    }
}
