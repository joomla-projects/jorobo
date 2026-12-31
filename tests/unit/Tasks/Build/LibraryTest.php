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

class LibraryTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-library-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-library', $this->tmpDir);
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
        return $this->tmpDir . '/dist/acme-1.2.3/libraries/acme';
    }

    public function testMissingLibraryFails(): void
    {
        $result = $this->buildLibrary('missing', ['base' => $this->tmpDir], true)->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertStringContainsString('libraries/missing does not exist', $result->getMessage());
    }

    public function testBuildLibraryAlongsideAComponent(): void
    {
        $result = $this->buildLibrary('acme', ['base' => $this->tmpDir], true)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->buildFolder() . '/acme.xml');
        $this->assertFileExists($this->buildFolder() . '/src/Helper.php');

        $manifest = file_get_contents($this->buildFolder() . '/acme.xml');

        $this->assertStringContainsString('<version>1.2.3</version>', $manifest);
        $this->assertStringContainsString('<creationDate>' . date('Y-m-d') . '</creationDate>', $manifest);
        $this->assertStringContainsString('(C) ' . date('Y') . ' Acme', $manifest);
        $this->assertStringContainsString('<file>acme.xml</file>', $manifest);
        $this->assertStringContainsString('<folder>src</folder>', $manifest);
        $this->assertStringNotContainsString('##', $manifest);
    }
}
