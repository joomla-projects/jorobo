<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks;

use Joomla\Jorobo\Tasks\Build;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Result;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class BuildTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-project', $this->tmpDir);
    }

    protected function tearDown(): void
    {
        $fs = new Filesystem();

        // Remove the dist/current link (a junction on Windows) first, so its target is not traversed
        $current = $this->tmpDir . '/dist/current';

        if (@readlink($current) !== false) {
            // A junction is removed with rmdir(), a symlink with unlink()
            @rmdir($current) || @unlink($current);
        }

        $fs->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    private function writeConfig(string $target, string $source = 'src'): void
    {
        file_put_contents(
            $this->tmpDir . '/jorobo.ini',
            "extension = acme\nversion = 1.2.3\nsource = " . $source . "\ntarget = " . $target . "\n"
        );
    }

    private function runBuild(): Result
    {
        return $this->task(Build::class, ['base' => $this->tmpDir])->run();
    }

    private function buildFolder(): string
    {
        return $this->tmpDir . '/dist/acme-1.2.3';
    }

    public function testMissingSourceFolderFails(): void
    {
        $this->writeConfig('', 'missing');

        $result = $this->runBuild();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('checkFolders failed', $result->getMessage());
        $this->assertDirectoryDoesNotExist($this->tmpDir . '/dist');
    }

    public function testBuildWithoutDeployTarget(): void
    {
        $this->writeConfig('');

        $result = $this->runBuild();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame('Build successful', $result->getMessage());
        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.xml');
        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.php');
        $this->assertFileDoesNotExist($this->tmpDir . '/dist/acme-1.2.3.zip');
    }

    public function testCurrentPointsToTheBuild(): void
    {
        $this->writeConfig('');

        $result = $this->runBuild();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->tmpDir . '/dist/current/plugins/system/acme/acme.xml');
    }

    public function testBuildFolderIsCleanedBeforeTheBuild(): void
    {
        $this->writeConfig('');

        mkdir($this->buildFolder() . '/stale', 0777, true);
        file_put_contents($this->buildFolder() . '/stale/file.txt', 'stale');

        $result = $this->runBuild();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/stale');
        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.xml');
    }

    public function testDeployTargetIsRun(): void
    {
        // The target name is case-insensitive
        $this->writeConfig('ZIP');

        $result = $this->runBuild();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->tmpDir . '/dist/acme-1.2.3.zip');

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->tmpDir . '/dist/acme-1.2.3.zip'));
        $this->assertNotFalse($zip->locateName('acme.xml'));
        $zip->close();
    }

    public function testUnknownDeployTargetFails(): void
    {
        $this->writeConfig('foo');

        $result = $this->runBuild();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('Unknown deployment target: foo', $result->getMessage());
    }

    public function testDeployTargetsRunInOrderUntilOneFails(): void
    {
        $this->writeConfig('zip foo');

        $result = $this->runBuild();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('Unknown deployment target: foo', $result->getMessage());
        $this->assertFileExists($this->tmpDir . '/dist/acme-1.2.3.zip');
    }

    public function testFailedDeployResultIsReturned(): void
    {
        // A second plugin makes the build contain several extensions, which the zip target refuses
        (new Filesystem())->mirror(
            $this->tmpDir . '/src/plugins/system/acme',
            $this->tmpDir . '/src/plugins/content/acme'
        );

        $this->writeConfig('zip');

        $result = $this->runBuild();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('several extensions', $result->getMessage());
    }
}
