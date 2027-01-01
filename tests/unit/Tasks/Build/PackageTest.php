<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Build;

use Joomla\Jorobo\Tasks\Build\Tasks;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class PackageTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-package-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-package', $this->tmpDir);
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

    private function buildFolder(): string
    {
        return $this->tmpDir . '/dist/acme-1.2.3/administrator/manifests/packages';
    }

    private function runBuild(): void
    {
        $result = $this->buildPackage(['base' => $this->tmpDir])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testManifestIsCopiedAndPlaceholdersAreReplaced(): void
    {
        $this->runBuild();

        $this->assertFileExists($this->buildFolder() . '/pkg_acme.xml');

        $manifest = file_get_contents($this->buildFolder() . '/pkg_acme.xml');

        $this->assertStringContainsString('<version>1.2.3</version>', $manifest);
        $this->assertStringContainsString('<creationDate>' . date('Y-m-d') . '</creationDate>', $manifest);
        $this->assertStringContainsString('(C) ' . date('Y') . ' Acme', $manifest);
        $this->assertStringContainsString('<file type="component" id="com_acme">com_acme.zip</file>', $manifest);
        $this->assertStringNotContainsString('##', $manifest);
    }

    public function testScriptIsCopiedAndPlaceholdersAreReplaced(): void
    {
        $this->runBuild();

        $this->assertFileExists($this->buildFolder() . '/acme/script.php');

        $script = file_get_contents($this->buildFolder() . '/acme/script.php');

        $this->assertStringContainsString('@version    1.2.3', $script);
        $this->assertStringContainsString('@since      ' . date('Y-m-d'), $script);
        $this->assertStringContainsString('(C) ' . date('Y') . ' Acme', $script);
        $this->assertStringNotContainsString('##', $script);
    }

    public function testPackageWithoutScript(): void
    {
        (new Filesystem())->remove($this->tmpDir . '/src/administrator/manifests/packages/acme');

        $this->runBuild();

        $this->assertFileExists($this->buildFolder() . '/pkg_acme.xml');
        $this->assertFileDoesNotExist($this->buildFolder() . '/acme/script.php');
    }
}
