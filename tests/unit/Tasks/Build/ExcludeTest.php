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
 * Hidden files and the names in the "exclude" setting are left out of the build on every folder level.
 */
class ExcludeTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    private string $module;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base   = sys_get_temp_dir() . '/jorobo-exclude-' . uniqid('', true);
        $this->module = $this->base . '/dist/foo-1.0.0/modules/mod_foo';

        $this->write('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\nexclude = node_modules, tests\n");
        $this->write('src/modules/mod_foo/mod_foo.xml', '<extension type="module"><files>##MODULE_FILES##</files></extension>');
        $this->write('src/modules/mod_foo/services/provider.php', '<?php');
        $this->write('src/modules/mod_foo/tmpl/default.php', '<?php');
        $this->write('src/modules/mod_foo/tmpl/.DS_Store', '');
        $this->write('src/modules/mod_foo/tmpl/partials/.gitkeep', '');
        $this->write('src/modules/mod_foo/tmpl/partials/item.php', '<?php');
        $this->write('src/modules/mod_foo/src/.git/HEAD', '');
        $this->write('src/modules/mod_foo/src/Helper/FooHelper.php', '<?php');
        $this->write('src/modules/mod_foo/src/Helper/tests/FooHelperTest.php', '<?php');
        $this->write('src/modules/mod_foo/src/node_modules/package/index.js', '');
        $this->write('src/modules/mod_foo/tests/ModuleTest.php', '<?php');
        $this->write('src/modules/mod_foo/node_modules/package/index.js', '');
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

    private function build(): void
    {
        $result = $this->buildModule('mod_foo', ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
    }

    public function testRegularFilesAreCopied(): void
    {
        $this->build();

        $this->assertFileExists($this->module . '/services/provider.php');
        $this->assertFileExists($this->module . '/tmpl/default.php');
        $this->assertFileExists($this->module . '/tmpl/partials/item.php');
        $this->assertFileExists($this->module . '/src/Helper/FooHelper.php');
    }

    public function testExcludeEntriesAreTrimmed(): void
    {
        $this->build();

        // "tests" is listed after a comma and a space
        $this->assertDirectoryDoesNotExist($this->module . '/tests');
        $this->assertStringNotContainsString('<folder>tests</folder>', file_get_contents($this->module . '/mod_foo.xml'));
    }

    public function testExcludedNamesAreLeftOutInSubfolders(): void
    {
        $this->build();

        $this->assertDirectoryDoesNotExist($this->module . '/node_modules');
        $this->assertDirectoryDoesNotExist($this->module . '/src/node_modules');
        $this->assertDirectoryDoesNotExist($this->module . '/src/Helper/tests');
    }

    public function testHiddenFilesAreLeftOutInSubfolders(): void
    {
        $this->build();

        $this->assertFileDoesNotExist($this->module . '/tmpl/.DS_Store');
        $this->assertFileDoesNotExist($this->module . '/tmpl/partials/.gitkeep');
        $this->assertDirectoryDoesNotExist($this->module . '/src/.git');
    }
}
