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
 * The "exclude" setting takes glob patterns, matched by name on every level or by path relative to the source folder
 */
class ExcludePatternsTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    private string $module;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-excludeglob-' . uniqid('', true);
        $this->module = $this->tmpDir . '/dist/foo-1.0.0/modules/mod_foo';

        $this->writeFile('src/modules/mod_foo/mod_foo.xml', '<extension type="module"><files>##MODULE_FILES##</files></extension>');
        $this->writeFile('src/modules/mod_foo/mod_foo.php', '<?php');
        $this->writeFile('src/modules/mod_foo/notes.md', '');
        $this->writeFile('src/modules/mod_foo/tests/ModuleTest.php', '<?php');
        $this->writeFile('src/modules/mod_foo/tmpl/default.php', '<?php');
        $this->writeFile('src/modules/mod_foo/tmpl/default.php.bak', '');
        $this->writeFile('src/modules/mod_foo/tmpl/drafts/draft.php', '<?php');
        $this->writeFile('src/modules/mod_foo/src/Helper/FooHelper.php', '<?php');
        $this->writeFile('src/modules/mod_foo/src/Helper/scss/foo.scss', '');
        $this->writeFile('src/modules/mod_foo/src/node_modules/package/index.js', '');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testGlobPatternsMatchNamesOnEveryLevel()
    {
        $this->build('*.md, *.bak, node_modules, scss');

        $this->assertFileExists($this->module . '/mod_foo.php');
        $this->assertFileExists($this->module . '/tmpl/default.php');
        $this->assertFileExists($this->module . '/src/Helper/FooHelper.php');

        $this->assertFileDoesNotExist($this->module . '/notes.md');
        $this->assertFileDoesNotExist($this->module . '/tmpl/default.php.bak');
        $this->assertDirectoryDoesNotExist($this->module . '/src/node_modules');
        $this->assertDirectoryDoesNotExist($this->module . '/src/Helper/scss');

        $files = file_get_contents($this->module . '/mod_foo.xml');

        $this->assertStringNotContainsString('notes.md', $files);
        $this->assertStringContainsString('<folder>tmpl</folder>', $files);
    }

    public function testPatternsWithSlashMatchThePathInTheSourceFolder()
    {
        $this->build('modules/*/tests, modules/mod_foo/tmpl/drafts, tmpl/*.bak');

        $this->assertDirectoryDoesNotExist($this->module . '/tests');
        $this->assertDirectoryDoesNotExist($this->module . '/tmpl/drafts');

        // The path is relative to the source folder, not to the extension folder
        $this->assertFileExists($this->module . '/tmpl/default.php.bak');
        $this->assertFileExists($this->module . '/tmpl/default.php');

        $this->assertStringNotContainsString('<folder>tests</folder>', file_get_contents($this->module . '/mod_foo.xml'));
    }

    private function build(string $exclude): void
    {
        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\nexclude = \"{$exclude}\"\n");

        $result = $this->buildModule('mod_foo', ['base' => $this->tmpDir])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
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
