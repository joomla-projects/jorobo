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
use Robo\Collection\CollectionBuilder;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class LanguageTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        // Work on a copy, the build writes into <base>/dist
        $this->tmpDir = sys_get_temp_dir() . '/jorobo-build-language-' . uniqid('', true);
        (new Filesystem())->mirror(JPATH_BASE . '/tests/fixtures/build-language', $this->tmpDir);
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
     * Run the language build for an extension, starting with empty (static) language file lists
     */
    private function runBuild(string $extension, array $params = []): CollectionBuilder
    {
        $language = $this->buildLanguage($extension, ['base' => $this->tmpDir] + $params);
        $language->resetFiles();

        $result = $language->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        return $language;
    }

    /**
     * Sort a language file list, the order depends on the filesystem
     */
    private function sorted(array $files): array
    {
        usort($files, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));

        return $files;
    }

    public function testComponentLanguage(): void
    {
        $language = $this->runBuild('com_acme');

        $this->assertFileEquals(
            $this->tmpDir . '/src/administrator/language/en-GB/com_acme.ini',
            $this->buildFolder() . '/administrator/language/en-GB/com_acme.ini'
        );
        $this->assertFileExists($this->buildFolder() . '/administrator/language/en-GB/com_acme.sys.ini');
        $this->assertFileEquals(
            $this->tmpDir . '/src/language/en-GB/com_acme.ini',
            $this->buildFolder() . '/language/en-GB/com_acme.ini'
        );

        $this->assertSame(
            $this->sorted([['en-GB' => 'com_acme.ini'], ['en-GB' => 'com_acme.sys.ini']]),
            $this->sorted($language->getFiles('backendLanguage'))
        );
        $this->assertSame([['en-GB' => 'com_acme.ini']], $language->getFiles('frontendLanguage'));
    }

    public function testOtherExtensionsFilesAreNotCopied(): void
    {
        $this->runBuild('com_acme');

        $this->assertFileDoesNotExist($this->buildFolder() . '/administrator/language/en-GB/mod_backend.ini');
        $this->assertFileDoesNotExist($this->buildFolder() . '/language/en-GB/tpl_acme.ini');
    }

    public function testSiteModuleLanguage(): void
    {
        $language = $this->runBuild('mod_acme');

        $target = $this->buildFolder() . '/modules/mod_acme/language/en-GB';

        $this->assertFileEquals($this->tmpDir . '/src/language/en-GB/mod_acme.ini', $target . '/mod_acme.ini');
        $this->assertFileExists($target . '/mod_acme.sys.ini');

        $this->assertSame(
            $this->sorted([['en-GB' => 'mod_acme.ini'], ['en-GB' => 'mod_acme.sys.ini']]),
            $this->sorted($language->getFiles('frontendLanguage'))
        );
        $this->assertSame([], $language->getFiles('backendLanguage'), 'A site module ignores administrator language files');
    }

    public function testAdminModuleLanguage(): void
    {
        $language = $this->runBuild('mod_backend', ['basepath' => $this->tmpDir . '/src/administrator/modules']);

        $target = $this->buildFolder() . '/administrator/modules/mod_backend/language/en-GB';

        $this->assertFileEquals(
            $this->tmpDir . '/src/administrator/language/en-GB/mod_backend.ini',
            $target . '/mod_backend.ini'
        );
        $this->assertFileExists($target . '/mod_backend.sys.ini');

        $this->assertSame(
            $this->sorted([['en-GB' => 'mod_backend.ini'], ['en-GB' => 'mod_backend.sys.ini']]),
            $this->sorted($language->getFiles('backendLanguage'))
        );
        $this->assertSame([], $language->getFiles('frontendLanguage'));
    }

    public function testPluginLanguage(): void
    {
        $language = $this->runBuild('plg_system_acme');

        $target = $this->buildFolder() . '/plugins/system/acme/administrator/language/en-GB';

        $this->assertFileExists($target . '/plg_system_acme.ini');
        $this->assertFileExists($target . '/plg_system_acme.sys.ini');

        $this->assertSame(
            $this->sorted([['en-GB' => 'plg_system_acme.ini'], ['en-GB' => 'plg_system_acme.sys.ini']]),
            $this->sorted($language->getFiles('backendLanguage'))
        );
    }

    public function testLibraryLanguage(): void
    {
        $language = $this->runBuild('lib_acme');

        $this->assertFileExists($this->buildFolder() . '/libraries/acme/administrator/language/en-GB/lib_acme.sys.ini');
        $this->assertSame([['en-GB' => 'lib_acme.sys.ini']], $language->getFiles('backendLanguage'));
    }

    public function testTemplateLanguage(): void
    {
        $language = $this->runBuild('tpl_acme');

        $target = $this->buildFolder() . '/templates/acme/language/en-GB';

        $this->assertFileExists($target . '/tpl_acme.ini');
        $this->assertFileExists($target . '/tpl_acme.sys.ini');

        $this->assertSame(
            $this->sorted([['en-GB' => 'tpl_acme.ini'], ['en-GB' => 'tpl_acme.sys.ini']]),
            $this->sorted($language->getFiles('frontendLanguage'))
        );
    }

    public function testExtensionWithoutLanguageFiles(): void
    {
        $language = $this->runBuild('com_other');

        $this->assertSame([], $language->getFiles('backendLanguage'));
        $this->assertSame([], $language->getFiles('frontendLanguage'));
        $this->assertDirectoryDoesNotExist($this->buildFolder());
    }
}
