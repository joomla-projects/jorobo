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
 * The language files of a component are built no matter which of the language folders exist.
 */
class ComponentLanguageTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    private string $build;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base  = sys_get_temp_dir() . '/jorobo-component-language-' . uniqid('', true);
        $this->build = $this->base . '/dist/foo-1.0.0';

        $this->write('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
        $this->write(
            'src/administrator/components/com_foo/foo.xml',
            '<extension type="component"><files folder="components/com_foo">##FRONTEND_COMPONENT_FILES##</files>'
            . '<languages folder="language">##FRONTEND_LANGUAGE_FILES##</languages>'
            . '<administration><files folder="administrator/components/com_foo">##BACKEND_COMPONENT_FILES##</files>'
            . '<languages folder="administrator/language">##BACKEND_LANGUAGE_FILES##</languages></administration></extension>'
        );
        $this->write('src/administrator/components/com_foo/services/provider.php', '<?php');
        $this->write('src/components/com_foo/tmpl/default.php', '<?php');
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

    private function buildManifest(): string
    {
        $result = $this->buildComponent('foo', ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        return file_get_contents($this->build . '/administrator/components/com_foo/foo.xml');
    }

    public function testSiteLanguageIsBuiltWithoutAdministratorLanguageFolder(): void
    {
        $this->write('src/language/en-GB/com_foo.ini', '');

        $manifest = $this->buildManifest();

        $this->assertFileExists($this->build . '/language/en-GB/com_foo.ini');
        $this->assertStringContainsString('<language tag="en-GB">en-GB/com_foo.ini</language>', $manifest);
        $this->assertStringNotContainsString('##FRONTEND_LANGUAGE_FILES##', $manifest);
    }

    public function testSiteAndAdministratorLanguageAreBuilt(): void
    {
        $this->write('src/language/en-GB/com_foo.ini', '');
        $this->write('src/administrator/language/en-GB/com_foo.sys.ini', '');

        $manifest = $this->buildManifest();

        $this->assertFileExists($this->build . '/language/en-GB/com_foo.ini');
        $this->assertFileExists($this->build . '/administrator/language/en-GB/com_foo.sys.ini');
        $this->assertStringContainsString('<language tag="en-GB">en-GB/com_foo.ini</language>', $manifest);
        $this->assertStringContainsString('<language tag="en-GB">en-GB/com_foo.sys.ini</language>', $manifest);
    }
}
