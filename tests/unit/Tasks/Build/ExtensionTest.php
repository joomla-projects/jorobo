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

class ExtensionTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-extension-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-extension', $this->tmpDir);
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
        return $this->tmpDir . '/dist/acme-1.2.3';
    }

    private function runBuild(): void
    {
        $result = $this->buildExtension(['base' => $this->tmpDir])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testBuildsEveryExtensionOfTheProject(): void
    {
        $this->runBuild();

        // Component, with its manifest copied to the build root
        $this->assertFileExists($this->buildFolder() . '/acme.xml');
        $this->assertFileExists($this->buildFolder() . '/administrator/components/com_acme/acme.xml');
        $this->assertFileExists($this->buildFolder() . '/administrator/components/com_acme/services/provider.php');
        $this->assertFileExists($this->buildFolder() . '/components/com_acme/tmpl/default.php');
        $this->assertFileExists($this->buildFolder() . '/media/com_acme/js/acme.js');

        // Site and administrator modules
        $this->assertFileExists($this->buildFolder() . '/modules/mod_acme/mod_acme.xml');
        $this->assertFileExists($this->buildFolder() . '/modules/mod_acme/mod_acme.php');
        $this->assertFileExists($this->buildFolder() . '/administrator/modules/mod_backend/mod_backend.xml');
        $this->assertFileExists($this->buildFolder() . '/administrator/modules/mod_backend/mod_backend.php');

        // Plugin
        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.xml');
        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.php');

        // Template
        $this->assertFileExists($this->buildFolder() . '/templates/acme/templateDetails.xml');
        $this->assertFileExists($this->buildFolder() . '/templates/acme/index.php');
    }

    public function testManifestsAreFilled(): void
    {
        $this->runBuild();

        $manifests = [
            '/acme.xml',
            '/modules/mod_acme/mod_acme.xml',
            '/administrator/modules/mod_backend/mod_backend.xml',
            '/plugins/system/acme/acme.xml',
            '/templates/acme/templateDetails.xml',
        ];

        foreach ($manifests as $manifest) {
            $content = file_get_contents($this->buildFolder() . $manifest);

            $this->assertStringContainsString('<version>1.2.3</version>', $content, $manifest);
            $this->assertStringNotContainsString('##', $content, $manifest);
        }

        $this->assertStringContainsString(
            '<file plugin="acme">acme.php</file>',
            file_get_contents($this->buildFolder() . '/plugins/system/acme/acme.xml')
        );
        $this->assertStringContainsString(
            '<file module="mod_acme">mod_acme.php</file>',
            file_get_contents($this->buildFolder() . '/modules/mod_acme/mod_acme.xml')
        );
        $this->assertStringContainsString(
            '<file>index.php</file>',
            file_get_contents($this->buildFolder() . '/templates/acme/templateDetails.xml')
        );
    }

    public function testPlaceholdersInPhpAndJsFilesAreReplaced(): void
    {
        $this->runBuild();

        $files = [
            '/administrator/components/com_acme/services/provider.php',
            '/plugins/system/acme/acme.php',
            '/media/com_acme/js/acme.js',
        ];

        foreach ($files as $file) {
            $content = file_get_contents($this->buildFolder() . $file);

            $this->assertStringContainsString('1.2.3', $content, $file);
            $this->assertStringNotContainsString('##VERSION##', $content, $file);
        }
    }

    public function testProjectWithOnlyAPlugin(): void
    {
        $fs = new Filesystem();
        $fs->remove([
            $this->tmpDir . '/src/administrator',
            $this->tmpDir . '/src/components',
            $this->tmpDir . '/src/media',
            $this->tmpDir . '/src/modules',
            $this->tmpDir . '/src/templates',
        ]);

        $this->runBuild();

        $this->assertFileExists($this->buildFolder() . '/plugins/system/acme/acme.xml');
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/administrator');
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/components');
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/modules');
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/templates');
    }
}
