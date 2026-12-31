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

class TemplateTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-template-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-template', $this->tmpDir);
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
        return $this->tmpDir . '/dist/acme-1.2.3/templates/acme';
    }

    private function runBuild(): void
    {
        $result = $this->buildTemplate('acme', ['base' => $this->tmpDir])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testBuildCopiesTheTemplateFiles(): void
    {
        $this->runBuild();

        $this->assertFileExists($this->buildFolder() . '/templateDetails.xml');
        $this->assertFileExists($this->buildFolder() . '/index.php');
        $this->assertFileExists($this->buildFolder() . '/html/mod_menu/default.php');
    }

    public function testManifestListsTheTemplateFiles(): void
    {
        $this->runBuild();

        $manifest = file_get_contents($this->buildFolder() . '/templateDetails.xml');

        $this->assertStringNotContainsString('##TEMPLATE_FILES##', $manifest);
        $this->assertStringContainsString('<file>templateDetails.xml</file>', $manifest);
        $this->assertStringContainsString('<file>index.php</file>', $manifest);
        $this->assertStringContainsString('<folder>html</folder>', $manifest);
        $this->assertStringNotContainsString('<folder>mod_menu</folder>', $manifest, 'Only top-level entries are listed');
    }

    public function testManifestPlaceholdersAreReplaced(): void
    {
        $this->runBuild();

        $manifest = file_get_contents($this->buildFolder() . '/templateDetails.xml');

        $this->assertStringContainsString('<version>1.2.3</version>', $manifest);
        $this->assertStringContainsString('<creationDate>' . date('Y-m-d') . '</creationDate>', $manifest);
        $this->assertStringContainsString('(C) ' . date('Y') . ' Acme', $manifest);
        $this->assertStringNotContainsString('##', $manifest);
    }

    public function testHiddenFilesAreNotCopied(): void
    {
        file_put_contents($this->tmpDir . '/src/templates/acme/.hidden', 'hidden');

        $this->runBuild();

        $this->assertFileDoesNotExist($this->buildFolder() . '/.hidden');
        $this->assertStringNotContainsString('.hidden', file_get_contents($this->buildFolder() . '/templateDetails.xml'));
    }
}
