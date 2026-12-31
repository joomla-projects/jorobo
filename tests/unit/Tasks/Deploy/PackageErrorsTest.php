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

class PackageErrorsTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-package-' . uniqid('', true);

        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist/current/modules/mod_foo', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = foo',
            'version = 1.0.0',
            'source = src',
            'target = package',
        ]));
        file_put_contents($this->tmpDir . '/dist/current/modules/mod_foo/mod_foo.xml', '<extension type="module"/>');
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

    private function addPackageManifest(): void
    {
        mkdir($this->tmpDir . '/dist/current/administrator/manifests/packages', 0777, true);
        file_put_contents($this->tmpDir . '/dist/current/administrator/manifests/packages/pkg_foo.xml', '<extension type="package"/>');
    }

    public function testPackageIsCreated(): void
    {
        $this->addPackageManifest();

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->tmpDir . '/dist/pkg-foo-1.0.0.zip'));
        $this->assertNotFalse($zip->locateName('pkg_foo.xml'));
        $this->assertNotFalse($zip->locateName('mod_foo.zip'));
        $zip->close();
    }

    public function testMissingPackageManifestIsAnError(): void
    {
        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('pkg_foo.xml does not exist', $result->getMessage());
    }

    public function testMissingComponentManifestIsAnError(): void
    {
        $this->addPackageManifest();
        mkdir($this->tmpDir . '/src/administrator/components/com_foo', 0777, true);
        mkdir($this->tmpDir . '/dist/current/administrator/components/com_foo', 0777, true);
        file_put_contents($this->tmpDir . '/dist/current/administrator/components/com_foo/foo.php', '<?php');

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('foo.xml of com_foo does not exist', $result->getMessage());
    }

    public function testUnwritablePackageIsAnError(): void
    {
        $this->addPackageManifest();

        // A folder in place of the package zip can't be opened as zip file
        mkdir($this->tmpDir . '/dist/pkg-foo-1.0.0.zip');

        $result = (new Package(['base' => $this->tmpDir]))->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('pkg-foo-1.0.0.zip', $result->getMessage());
    }
}
