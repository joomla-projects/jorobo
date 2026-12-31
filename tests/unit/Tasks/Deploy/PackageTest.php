<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Package;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class PackageTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-package-' . uniqid('', true);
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
     * Copies a fixture project from tests/fixtures/deploy-package to the temporary directory and runs the task
     */
    private function runFixture(string $name): void
    {
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/deploy-package/' . $name, $this->tmpDir);

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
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

    public function testPackageContainsOneZipPerExtensionAndThePackageManifest(): void
    {
        $this->runFixture('full');

        $files = $this->zipFiles($this->tmpDir . '/dist/pkg-foo-1.0.0.zip');

        foreach (
            [
                'com_foo.zip',
                'lib_foo.zip',
                'mod_foo.zip',
                'mod_foo_admin.zip',
                'plg_system_foo.zip',
                'tpl_foo.zip',
                'pkg_foo.xml',
                'script.php',
                'language/en-GB/en-GB.pkg_foo.sys.ini',
            ] as $expected
        ) {
            $this->assertContains($expected, $files);
        }
    }

    public function testComponentZipContainsAllComponentParts(): void
    {
        $this->runFixture('full');

        $this->assertSame(
            [
                'administrator/components/com_foo/foo.php',
                'administrator/components/com_foo/script.php',
                'administrator/language/en-GB/com_foo.ini',
                'administrator/language/en-GB/com_foo.sys.ini',
                'api/components/com_foo/foo.php',
                'components/com_foo/foo.php',
                'foo.xml',
                'language/en-GB/com_foo.ini',
                'media/com_foo/js/foo.js',
                'script.php',
            ],
            $this->zipFiles($this->tmpDir . '/dist/zips/com_foo.zip')
        );
    }

    public function testExtensionZipsHaveTheirManifestInTheRoot(): void
    {
        $this->runFixture('full');

        $zips = $this->tmpDir . '/dist/zips/';

        $this->assertSame(['mod_foo.php', 'mod_foo.xml'], $this->zipFiles($zips . 'mod_foo.zip'));
        $this->assertSame(['mod_foo_admin.php', 'mod_foo_admin.xml'], $this->zipFiles($zips . 'mod_foo_admin.zip'));
        $this->assertSame(['foo.php', 'foo.xml'], $this->zipFiles($zips . 'plg_system_foo.zip'));
        $this->assertSame(['index.php', 'templateDetails.xml'], $this->zipFiles($zips . 'tpl_foo.zip'));
        $this->assertSame(['foo.xml', 'src/Foo.php'], $this->zipFiles($zips . 'lib_foo.zip'));
    }

    public function testPackageManifestKeepsItsContent(): void
    {
        $this->runFixture('full');

        $zip = new \ZipArchive();
        $zip->open($this->tmpDir . '/dist/pkg-foo-1.0.0.zip');

        $this->assertSame(
            file_get_contents($this->tmpDir . '/dist/current/administrator/manifests/packages/pkg_foo.xml'),
            $zip->getFromName('pkg_foo.xml')
        );

        $zip->close();
    }

    public function testOnlyExistingExtensionTypesArePackaged(): void
    {
        $this->runFixture('plugin-only');

        $this->assertSame(
            ['pkg_foo.xml', 'plg_system_foo.zip'],
            $this->zipFiles($this->tmpDir . '/dist/pkg-foo-1.0.0.zip')
        );
    }

    public function testZipsFromAnEarlierRunAreRemoved(): void
    {
        mkdir($this->tmpDir . '/dist/zips', 0777, true);
        file_put_contents($this->tmpDir . '/dist/zips/mod_old.zip', 'stale');

        $this->runFixture('plugin-only');

        $this->assertFileDoesNotExist($this->tmpDir . '/dist/zips/mod_old.zip');
        $this->assertNotContains('mod_old.zip', $this->zipFiles($this->tmpDir . '/dist/pkg-foo-1.0.0.zip'));
    }

    public function testAnExistingPackageOfTheSameVersionIsReplaced(): void
    {
        mkdir($this->tmpDir . '/dist', 0777, true);

        $stale = new \ZipArchive();
        $stale->open($this->tmpDir . '/dist/pkg-foo-1.0.0.zip', \ZipArchive::CREATE);
        $stale->addFromString('stale.txt', 'left over from an earlier build');
        $stale->close();

        $this->runFixture('plugin-only');

        $this->assertNotContains('stale.txt', $this->zipFiles($this->tmpDir . '/dist/pkg-foo-1.0.0.zip'));
    }
}
