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
 * checksums.txt lists every file with the path it is installed to, media files included.
 */
class ChecksumTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    private string $build;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base  = sys_get_temp_dir() . '/jorobo-checksum-' . uniqid('', true);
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

    /**
     * @return  array  Path => checksum
     */
    private function readChecksums(string $file): array
    {
        $this->assertFileExists($file);

        $checksums = [];

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            [$checksum, $path] = explode('  ', $line, 2);
            $checksums[$path] = $checksum;
        }

        return $checksums;
    }

    public function testModuleChecksumsListTheMediaFiles(): void
    {
        $this->write('src/modules/mod_foo/mod_foo.xml', '<extension type="module"><files>##MODULE_FILES##</files><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/modules/mod_foo/tmpl/default.php', '<?php');
        $this->write('src/media/mod_foo/js/foo.js', 'console.log("foo");');

        $result = $this->buildModule('mod_foo', ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $checksums = $this->readChecksums($this->build . '/modules/mod_foo/checksums.txt');

        $this->assertArrayHasKey('modules/mod_foo/tmpl/default.php', $checksums);
        $this->assertArrayHasKey('media/mod_foo/js/foo.js', $checksums);
        $this->assertSame(hash('sha256', 'console.log("foo");'), $checksums['media/mod_foo/js/foo.js']);
        $this->assertArrayNotHasKey('modules/mod_foo/media/mod_foo/js/foo.js', $checksums);
    }

    public function testAdminModuleChecksumsListTheMediaFiles(): void
    {
        $this->write('src/administrator/modules/mod_foo/mod_foo.xml', '<extension type="module"><files>##MODULE_FILES##</files><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/administrator/modules/mod_foo/tmpl/default.php', '<?php');
        $this->write('src/media/mod_foo/js/foo.js', '');

        $params = ['base' => $this->base, 'basepath' => $this->base . '/src/administrator/modules'];
        $result = $this->buildModule('mod_foo', $params)->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $checksums = $this->readChecksums($this->build . '/administrator/modules/mod_foo/checksums.txt');

        $this->assertArrayHasKey('administrator/modules/mod_foo/tmpl/default.php', $checksums);
        $this->assertArrayHasKey('media/mod_foo/js/foo.js', $checksums);
        $this->assertArrayNotHasKey('administrator/modules/mod_foo/media/mod_foo/js/foo.js', $checksums);
    }

    public function testPluginChecksumsListTheMediaFiles(): void
    {
        $this->write('src/plugins/system/foo/foo.xml', '<extension type="plugin"><files>##FILES##</files><media>##MEDIA_FILES##</media></extension>');
        $this->write('src/plugins/system/foo/services/provider.php', '<?php');
        $this->write('src/media/plg_system_foo/js/foo.js', '');

        $result = $this->buildPlugin('system', 'foo', ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $checksums = $this->readChecksums($this->build . '/plugins/system/foo/checksums.txt');

        $this->assertArrayHasKey('plugins/system/foo/services/provider.php', $checksums);
        $this->assertArrayHasKey('media/plg_system_foo/js/foo.js', $checksums);
        $this->assertArrayNotHasKey('plugins/system/foo/media/plg_system_foo/js/foo.js', $checksums);
    }
}
