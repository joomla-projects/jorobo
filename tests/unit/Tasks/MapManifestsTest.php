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

class MapManifestsTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;
    private string $joomlaDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $base            = sys_get_temp_dir() . '/jorobo-map-manifests-' . uniqid('', true);
        $this->tmpDir    = $base . '/repo';
        $this->joomlaDir = $base . '/joomla';

        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->joomlaDir . '/administrator/manifests/packages', 0777, true);
        // A manifest of another extension that must survive the mapping
        file_put_contents($this->joomlaDir . '/administrator/manifests/packages/pkg_other.xml', '<extension/>');

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");

        $link = $base . '/symlink-probe';

        if (!@symlink($this->tmpDir, $link)) {
            $this->markTestSkipped('Creating symlinks is not permitted in this environment');
        }

        @unlink($link) || @rmdir($link);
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

    private function createSource(string $relativeFile): void
    {
        $file = $this->tmpDir . '/src/' . $relativeFile;

        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0777, true);
        }

        file_put_contents($file, '<extension/>');
    }

    private function runMap(): void
    {
        $result = (new Map($this->joomlaDir, ['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testPackageManifestAndScriptFolderAreMapped(): void
    {
        $this->createSource('administrator/manifests/packages/pkg_foo.xml');
        $this->createSource('administrator/manifests/packages/foo/script.php');

        $this->runMap();

        $manifest = $this->joomlaDir . '/administrator/manifests/packages/pkg_foo.xml';

        $this->assertTrue(is_link($manifest));
        $this->assertSame(realpath($this->tmpDir . '/src/administrator/manifests/packages/pkg_foo.xml'), realpath($manifest));
        $this->assertTrue(is_link($this->joomlaDir . '/administrator/manifests/packages/foo'));
        $this->assertFileExists($this->joomlaDir . '/administrator/manifests/packages/foo/script.php');

        // The folder itself is not replaced by a link, so other manifests stay in place
        $this->assertFalse(is_link($this->joomlaDir . '/administrator/manifests/packages'));
        $this->assertFileExists($this->joomlaDir . '/administrator/manifests/packages/pkg_other.xml');
    }

    public function testFileAndLibraryManifestsAreMapped(): void
    {
        $this->createSource('administrator/manifests/files/foo.xml');
        $this->createSource('administrator/manifests/libraries/foo.xml');

        $this->runMap();

        // The target type folders don't exist in the installation yet and are created
        $this->assertTrue(is_link($this->joomlaDir . '/administrator/manifests/files/foo.xml'));
        $this->assertTrue(is_link($this->joomlaDir . '/administrator/manifests/libraries/foo.xml'));
    }

    public function testComponentManifestIsReachableThroughTheComponentLink(): void
    {
        $this->createSource('administrator/components/com_foo/foo.xml');
        mkdir($this->joomlaDir . '/administrator/components', 0777, true);

        $this->runMap();

        $this->assertFileExists($this->joomlaDir . '/administrator/components/com_foo/foo.xml');
    }
}
