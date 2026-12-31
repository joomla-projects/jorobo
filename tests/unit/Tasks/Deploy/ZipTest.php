<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Zip;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ZipTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-zip-' . uniqid('', true);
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

    /**
     * Copies a fixture project from tests/fixtures/deploy-zip to the temporary directory
     */
    private function useFixture(string $name): void
    {
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/deploy-zip/' . $name, $this->tmpDir);
    }

    /**
     * Returns the names of all files in the zip (folder entries are left out), sorted
     *
     * @return  string[]
     */
    private function zipFiles(string $path): array
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path), 'Could not open ' . $path);

        $files = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            if (substr($name, -1) !== '/') {
                $files[] = $name;
            }
        }

        $zip->close();
        sort($files);

        return $files;
    }

    public function testComponentIsZippedFromTheBuildFolderRoot(): void
    {
        $this->useFixture('component');

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame(
            [
                'administrator/components/com_foo/foo.php',
                'administrator/components/com_foo/sql/install.mysql.utf8.sql',
                'components/com_foo/foo.php',
                'foo.xml',
                'media/com_foo/js/foo.js',
                'script.php',
            ],
            $this->zipFiles($this->tmpDir . '/dist/com_foo-1.0.0.zip')
        );
    }

    public function testZippedFilesKeepTheirContent(): void
    {
        $this->useFixture('component');

        (new Zip(['base' => $this->tmpDir]))->run();

        $zip = new \ZipArchive();
        $zip->open($this->tmpDir . '/dist/com_foo-1.0.0.zip');

        $this->assertSame(
            file_get_contents($this->tmpDir . '/dist/com_foo-1.0.0/foo.xml'),
            $zip->getFromName('foo.xml')
        );
        $this->assertSame(
            file_get_contents($this->tmpDir . '/dist/com_foo-1.0.0/administrator/components/com_foo/foo.php'),
            $zip->getFromName('administrator/components/com_foo/foo.php')
        );

        $zip->close();
    }

    public function testModuleIsZippedFromItsModuleFolder(): void
    {
        $this->useFixture('module');

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame(
            ['mod_foo.php', 'mod_foo.xml', 'tmpl/default.php'],
            $this->zipFiles($this->tmpDir . '/dist/mod_foo-1.0.0.zip')
        );
    }

    public function testPluginIsZippedFromItsPluginFolder(): void
    {
        $this->useFixture('plugin');

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame(
            ['foo.xml', 'services/provider.php', 'src/Extension/Foo.php'],
            $this->zipFiles($this->tmpDir . '/dist/plg_system_foo-1.0.0.zip')
        );
    }

    public function testSeveralExtensionsWithoutRootManifestFail(): void
    {
        $this->useFixture('several');

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('package', $result->getMessage());
    }

    public function testAnExistingZipIsReplaced(): void
    {
        $this->useFixture('module');

        $stale = new \ZipArchive();
        $stale->open($this->tmpDir . '/dist/mod_foo-1.0.0.zip', \ZipArchive::CREATE);
        $stale->addFromString('stale.txt', 'left over from an earlier build');
        $stale->close();

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertNotContains('stale.txt', $this->zipFiles($this->tmpDir . '/dist/mod_foo-1.0.0.zip'));
    }
}
