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

/**
 * ##EXTENSION_LANGUAGE_FILES## lists the language files inside the extension folder
 */
class ExtensionLanguageFilesTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-extlang-' . uniqid('', true);

        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testModuleListsItsOwnLanguageFiles()
    {
        $this->writeExtension('src/modules/mod_foo', 'mod_foo.xml', 'mod_foo');

        $result = $this->buildModule('mod_foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertLanguages('mod_foo', $this->tmpDir . '/dist/foo-1.0.0/modules/mod_foo/mod_foo.xml');
    }

    public function testPluginListsItsOwnLanguageFiles()
    {
        $this->writeExtension('src/plugins/system/foo', 'foo.xml', 'plg_system_foo');

        $result = $this->buildPlugin('system', 'foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertLanguages('plg_system_foo', $this->tmpDir . '/dist/foo-1.0.0/plugins/system/foo/foo.xml');
    }

    public function testTemplateListsItsOwnLanguageFiles()
    {
        $this->writeExtension('src/templates/foo', 'templateDetails.xml', 'tpl_foo');

        $result = $this->buildTemplate('foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $this->assertLanguages('tpl_foo', $this->tmpDir . '/dist/foo-1.0.0/templates/foo/templateDetails.xml');
    }

    private function writeExtension(string $folder, string $manifest, string $element): void
    {
        $this->writeFile($folder . '/' . $manifest, <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <extension method="upgrade">
                <version>##VERSION##</version>
                <languages folder="language">
                    ##EXTENSION_LANGUAGE_FILES##
                </languages>
            </extension>
            XML);
        $this->writeFile($folder . '/language/en-GB/' . $element . '.ini', 'A="a"');
        $this->writeFile($folder . '/language/en-GB/' . $element . '.sys.ini', 'A="a"');
        $this->writeFile($folder . '/language/de-DE/' . $element . '.ini', 'A="a"');
    }

    private function assertLanguages(string $element, string $manifest): void
    {
        $xml = simplexml_load_file($manifest);

        $this->assertNotFalse($xml);

        $languages = [];

        foreach ($xml->languages->language as $language) {
            $languages[] = [(string) $language['tag'], (string) $language];
        }

        $this->assertSame(
            [
                ['de-DE', 'de-DE/' . $element . '.ini'],
                ['en-GB', 'en-GB/' . $element . '.ini'],
                ['en-GB', 'en-GB/' . $element . '.sys.ini'],
            ],
            $languages
        );

        // The files are shipped in the language folder the manifest points to
        foreach ($languages as [, $path]) {
            $this->assertFileExists(dirname($manifest) . '/language/' . $path);
        }
    }

    private function writeFile(string $relativePath, string $content): void
    {
        $path = $this->tmpDir . '/' . $relativePath;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $content);
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }
}
