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
 * Media and language files have to be read from the project given with --base, not from JoRobo's own folder.
 */
class BaseParamTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    private string $build;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base  = sys_get_temp_dir() . '/jorobo-base-param-' . uniqid('', true);
        $this->build = $this->base . '/dist/foo-1.0.0';

        $this->write('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->base);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setAccessible(true);
        $prop->setValue(null, null);
    }

    private function write(string $path, string $content): void
    {
        $path = $this->base . '/' . $path;

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $content);
    }

    private function params(): array
    {
        return ['base' => $this->base];
    }

    public function testPluginUsesMediaAndLanguageOfTheBaseProject(): void
    {
        $this->write('src/plugins/system/foo/foo.xml', '<extension><files>##FILES##</files><languages>##LANGUAGE_FILES##</languages><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/media/plg_system_foo/js/foo.js', '');
        $this->write('src/administrator/language/en-GB/plg_system_foo.ini', '');

        $result = $this->buildPlugin('system', 'foo', $this->params())->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->build . '/plugins/system/foo/media/plg_system_foo/js/foo.js');

        $manifest = file_get_contents($this->build . '/plugins/system/foo/foo.xml');

        $this->assertStringContainsString('<folder>js</folder>', $manifest);
        $this->assertStringContainsString('en-GB/plg_system_foo.ini', $manifest);
    }

    public function testTemplateUsesMediaAndLanguageOfTheBaseProject(): void
    {
        $this->write('src/templates/bar/templateDetails.xml', '<extension><files>##TEMPLATE_FILES##</files><languages>##LANGUAGE_FILES##</languages><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/media/templates/site/bar/css/template.css', '');
        $this->write('src/language/en-GB/tpl_bar.ini', '');

        $result = $this->buildTemplate('bar', $this->params())->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->build . '/templates/bar/media/templates/site/bar/css/template.css');

        $manifest = file_get_contents($this->build . '/templates/bar/templateDetails.xml');

        $this->assertStringContainsString('<folder>css</folder>', $manifest);
        $this->assertStringContainsString('en-GB/tpl_bar.ini', $manifest);
    }

    public function testPackageUsesLanguageOfTheBaseProject(): void
    {
        $this->write('src/administrator/manifests/packages/pkg_foo.xml', '<extension><languages folder="language">##LANGUAGE_FILES##</languages></extension>');
        $this->write('src/language/en-GB/pkg_foo.sys.ini', '');

        $result = $this->buildPackage($this->params())->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->build . '/administrator/manifests/packages/pkg_foo/language/en-GB/pkg_foo.sys.ini');
        $this->assertStringContainsString(
            'en-GB/pkg_foo.sys.ini',
            file_get_contents($this->build . '/administrator/manifests/packages/pkg_foo.xml')
        );
    }

    public function testLibraryUsesMediaAndLanguageOfTheBaseProject(): void
    {
        $this->write('src/libraries/foo/foo.xml', '<extension><files>##LIBRARYFILES##</files><languages>##BACKEND_LANGUAGE_FILES##</languages><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/media/lib_foo/js/foo.js', '');
        $this->write('src/administrator/language/en-GB/lib_foo.sys.ini', '');

        $result = $this->buildLibrary('foo', $this->params(), true)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->build . '/libraries/foo/media/lib_foo/js/foo.js');

        $manifest = file_get_contents($this->build . '/libraries/foo/foo.xml');

        $this->assertStringContainsString('<folder>js</folder>', $manifest);
        $this->assertStringContainsString('en-GB/lib_foo.sys.ini', $manifest);
    }
}
