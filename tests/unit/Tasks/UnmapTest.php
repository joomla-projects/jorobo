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
use Joomla\Jorobo\Tasks\Unmap;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class UnmapTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;
    private string $joomlaDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $base            = sys_get_temp_dir() . '/jorobo-unmap-' . uniqid('', true);
        $this->tmpDir    = $base . '/repo';
        $this->joomlaDir = $base . '/joomla';

        mkdir($this->tmpDir . '/src', 0777, true);

        foreach (['/administrator/components', '/administrator/language/en-GB', '/components', '/modules', '/media'] as $dir) {
            mkdir($this->joomlaDir . $dir, 0777, true);
        }

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = testextension\nversion = 1.0.0\nsource = src\ntarget = package\n");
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

    private function requireSymlinks(): void
    {
        $link = \dirname($this->tmpDir) . '/symlink-probe';

        if (!@symlink($this->tmpDir, $link)) {
            $this->markTestSkipped('Creating symlinks is not permitted in this environment');
        }

        @unlink($link) || @rmdir($link);
    }

    private function createSource(string $relativeFile): void
    {
        $file = $this->tmpDir . '/src/' . $relativeFile;

        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0777, true);
        }

        file_put_contents($file, 'content');
    }

    public function testUnmapRemovesTheLinksCreatedByMap(): void
    {
        $this->requireSymlinks();

        $this->createSource('components/com_test/test.php');
        $this->createSource('administrator/components/com_test/test.xml');
        $this->createSource('administrator/language/en-GB/com_test.ini');
        $this->createSource('modules/mod_test/mod_test.php');
        $this->createSource('media/com_test/js/test.js');

        $this->assertTrue((new Map($this->joomlaDir, ['base' => $this->tmpDir]))->run()->wasSuccessful());
        $this->assertTrue(is_link($this->joomlaDir . '/components/com_test'));

        $result = (new Unmap($this->joomlaDir, ['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertStringContainsString('Removed 5 link(s)', $result->getMessage());

        foreach (
            [
                '/components/com_test',
                '/administrator/components/com_test',
                '/administrator/language/en-GB/com_test.ini',
                '/modules/mod_test',
                '/media/com_test',
            ] as $path
        ) {
            $this->assertFalse(is_link($this->joomlaDir . $path) || file_exists($this->joomlaDir . $path), $path . ' still exists');
        }

        // The Joomla folders and the extension source stay untouched
        $this->assertDirectoryExists($this->joomlaDir . '/components');
        $this->assertDirectoryExists($this->joomlaDir . '/administrator/language/en-GB');
        $this->assertFileExists($this->tmpDir . '/src/components/com_test/test.php');
        $this->assertFileExists($this->tmpDir . '/src/administrator/language/en-GB/com_test.ini');
        $this->assertFileExists($this->tmpDir . '/src/media/com_test/js/test.js');
    }

    public function testUnmapKeepsRealFolders(): void
    {
        $this->createSource('components/com_test/test.php');
        mkdir($this->joomlaDir . '/components/com_test');
        file_put_contents($this->joomlaDir . '/components/com_test/installed.php', 'installed');

        $result = (new Unmap($this->joomlaDir, ['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful());
        $this->assertFileExists($this->joomlaDir . '/components/com_test/installed.php');
    }

    public function testUnmapKeepsLinksToOtherLocations(): void
    {
        $this->requireSymlinks();

        $this->createSource('modules/mod_test/mod_test.php');
        $other = \dirname($this->tmpDir) . '/other/mod_test';
        mkdir($other, 0777, true);
        symlink($other, $this->joomlaDir . '/modules/mod_test');

        $result = (new Unmap($this->joomlaDir, ['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful());
        $this->assertTrue(is_link($this->joomlaDir . '/modules/mod_test'));
    }

    public function testUnmapFailsWhenSourceFolderDoesNotExist(): void
    {
        rmdir($this->tmpDir . '/src');

        $this->assertFalse((new Unmap($this->joomlaDir, ['base' => $this->tmpDir]))->run()->wasSuccessful());
    }
}
