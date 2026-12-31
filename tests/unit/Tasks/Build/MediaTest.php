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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class MediaTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-media-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-media', $this->tmpDir);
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

    /**
     * Sort the result files, the order depends on the filesystem
     */
    private function sorted(array $files): array
    {
        usort($files, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));

        return $files;
    }

    public static function targetProvider(): array
    {
        return [
            'component'    => ['media/com_acme', 'com_acme', [], 'media/com_acme'],
            'site module'  => ['media/mod_acme', 'mod_acme', [], 'modules/mod_acme/media/mod_acme'],
            'admin module' => ['media/mod_acme', 'mod_acme', ['basepath' => 'administrator/modules'], 'administrator/modules/mod_acme/media/mod_acme'],
            'plugin'       => ['media/plg_system_acme', 'plg_system_acme', [], 'plugins/system/acme/media/plg_system_acme'],
            'library'      => ['media/lib_acme', 'lib_acme', [], 'libraries/acme/media/lib_acme'],
            'template'     => ['media/templates/site/acme', 'tpl_acme', [], 'templates/acme/media/templates/site/acme'],
        ];
    }

    #[DataProvider('targetProvider')]
    public function testMediaIsCopiedToTheExtensionTarget(string $folder, string $extName, array $params, string $target): void
    {
        $result = $this->buildMedia($folder, $extName, ['base' => $this->tmpDir] + $params)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileEquals(
            $this->tmpDir . '/src/' . $folder . '/js/script.js',
            $this->buildFolder() . '/' . $target . '/js/script.js'
        );
    }

    public function testResultFilesListTheTopLevelEntries(): void
    {
        $media = $this->buildMedia('media/com_acme', 'com_acme', ['base' => $this->tmpDir]);
        $media->run();

        $this->assertSame(
            $this->sorted([['folder' => 'css'], ['file' => 'joomla.asset.json'], ['folder' => 'js']]),
            $this->sorted($media->getResultFiles())
        );
        $this->assertFileExists($this->buildFolder() . '/media/com_acme/css/style.css');
        $this->assertFileExists($this->buildFolder() . '/media/com_acme/joomla.asset.json');
    }

    public function testHiddenFilesAreSkipped(): void
    {
        file_put_contents($this->tmpDir . '/src/media/com_acme/.hidden', 'hidden');

        $media = $this->buildMedia('media/com_acme', 'com_acme', ['base' => $this->tmpDir]);
        $media->run();

        $this->assertFileDoesNotExist($this->buildFolder() . '/media/com_acme/.hidden');
        $this->assertNotContains(['file' => '.hidden'], $media->getResultFiles());
    }

    public function testMissingMediaFolderIsNotAnError(): void
    {
        $media  = $this->buildMedia('media/com_missing', 'com_missing', ['base' => $this->tmpDir]);
        $result = $media->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertSame([], $media->getResultFiles());
        $this->assertDirectoryDoesNotExist($this->buildFolder() . '/media/com_missing');
    }
}
