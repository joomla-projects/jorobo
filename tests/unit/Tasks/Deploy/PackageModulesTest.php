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

class PackageModulesTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-package-modules-' . uniqid('', true);

        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist/current/administrator/manifests/packages', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = foo',
            'version = 1.0.0',
            'source = src',
            'target = package',
        ]));
        file_put_contents($this->tmpDir . '/dist/current/administrator/manifests/packages/pkg_foo.xml', '<extension type="package"/>');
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

    private function addModule(string $folder, string $name, string $client): void
    {
        mkdir($this->tmpDir . '/dist/current/' . $folder . '/' . $name, 0777, true);
        file_put_contents(
            $this->tmpDir . '/dist/current/' . $folder . '/' . $name . '/' . $name . '.xml',
            '<extension type="module" client="' . $client . '"/>'
        );
        file_put_contents($this->tmpDir . '/dist/current/' . $folder . '/' . $name . '/' . $client . '.php', '<?php');
    }

    /**
     * @return  string[]  The names of the files in the zip
     */
    private function zipEntries(string $file): array
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($file), 'Could not open ' . $file);

        $names = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $zip->close();
        sort($names);

        return $names;
    }

    public function testSiteAndAdministratorModuleWithTheSameNameGetTheirOwnZip(): void
    {
        $this->addModule('modules', 'mod_foo', 'site');
        $this->addModule('administrator/modules', 'mod_foo', 'administrator');

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertSame(['mod_foo.xml', 'site.php'], $this->zipEntries($this->tmpDir . '/dist/zips/mod_foo.zip'));
        $this->assertSame(
            ['administrator.php', 'mod_foo.xml'],
            $this->zipEntries($this->tmpDir . '/dist/zips/mod_foo_administrator.zip')
        );
    }

    public function testAdministratorModuleWithoutSiteModuleKeepsItsZipName(): void
    {
        $this->addModule('modules', 'mod_bar', 'site');
        $this->addModule('administrator/modules', 'mod_foo', 'administrator');

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertSame(['mod_bar.xml', 'site.php'], $this->zipEntries($this->tmpDir . '/dist/zips/mod_bar.zip'));
        $this->assertSame(['administrator.php', 'mod_foo.xml'], $this->zipEntries($this->tmpDir . '/dist/zips/mod_foo.zip'));
    }
}
