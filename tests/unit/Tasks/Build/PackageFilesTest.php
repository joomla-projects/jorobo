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
 * ##PACKAGE_FILES## lists every extension of the build in the package manifest
 */
class PackageFilesTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-pkgfiles-' . uniqid('', true);

        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
        $this->writeFile('src/administrator/manifests/packages/pkg_foo.xml', <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <extension type="package" method="upgrade">
                <packagename>foo</packagename>
                <version>##VERSION##</version>
                <files>
                    ##PACKAGE_FILES##
                </files>
            </extension>
            XML);

        $this->writeFile('src/administrator/components/com_foo/foo.xml', '<extension type="component"/>');
        $this->writeFile('src/modules/mod_foo/mod_foo.xml', '<extension type="module"/>');
        $this->writeFile('src/administrator/modules/mod_bar/mod_bar.xml', '<extension type="module"/>');
        $this->writeFile('src/plugins/system/foo/foo.xml', '<extension type="plugin"/>');
        $this->writeFile('src/plugins/content/bar/bar.xml', '<extension type="plugin"/>');
        $this->writeFile('src/templates/foo/templateDetails.xml', '<extension type="template"/>');
        $this->writeFile('src/libraries/foo/foo.xml', '<extension type="library"/>');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testPackageManifestListsAllBuiltExtensions()
    {
        $result = $this->buildExtension(['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $manifest = $this->tmpDir . '/dist/foo-1.0.0/administrator/manifests/packages/pkg_foo.xml';
        $xml      = simplexml_load_file($manifest);

        $this->assertNotFalse($xml);

        $files = [];

        foreach ($xml->files->file as $file) {
            $attributes = [];

            foreach ($file->attributes() as $name => $value) {
                $attributes[$name] = (string) $value;
            }

            $files[] = [(string) $file, $attributes];
        }

        $this->assertSame(
            [
                ['lib_foo.zip', ['type' => 'library', 'id' => 'foo']],
                ['com_foo.zip', ['type' => 'component', 'id' => 'com_foo']],
                ['mod_foo.zip', ['type' => 'module', 'id' => 'mod_foo', 'client' => 'site']],
                ['mod_bar.zip', ['type' => 'module', 'id' => 'mod_bar', 'client' => 'administrator']],
                ['plg_content_bar.zip', ['type' => 'plugin', 'id' => 'bar', 'group' => 'content']],
                ['plg_system_foo.zip', ['type' => 'plugin', 'id' => 'foo', 'group' => 'system']],
                ['tpl_foo.zip', ['type' => 'template', 'id' => 'foo', 'client' => 'site']],
            ],
            $files
        );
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
