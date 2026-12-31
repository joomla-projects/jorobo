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
 * The module manifest has to name the module element, otherwise Joomla can't install it.
 */
class ModuleElementTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $base;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base = sys_get_temp_dir() . '/jorobo-module-element-' . uniqid('', true);

        mkdir($this->base . '/src/modules', 0777, true);
        file_put_contents($this->base . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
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

    /**
     * Creates a module with the given files and folders and a manifest with the ##MODULE_FILES## placeholder
     */
    private function createModule(string $name, array $files, array $folders): void
    {
        $path = $this->base . '/src/modules/' . $name;

        mkdir($path, 0777, true);

        foreach ($folders as $folder) {
            mkdir($path . '/' . $folder);
            file_put_contents($path . '/' . $folder . '/index.html', '');
        }

        foreach ($files as $file) {
            file_put_contents($path . '/' . $file, '<?php');
        }

        file_put_contents(
            $path . '/' . $name . '.xml',
            '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<extension type="module" client="site" method="upgrade"><name>' . $name . '</name>'
            . '<files>##MODULE_FILES##</files></extension>'
        );
    }

    private function buildManifest(string $name): \SimpleXMLElement
    {
        $result = $this->buildModule($name, ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        return simplexml_load_file($this->base . '/dist/foo-1.0.0/modules/' . $name . '/' . $name . '.xml');
    }

    public function testServicesFolderNamesTheModuleElement(): void
    {
        $this->createModule('mod_foo', [], ['services', 'src', 'tmpl']);

        $manifest = $this->buildManifest('mod_foo');
        $services = $manifest->xpath('/extension/files/folder[.="services"]');

        $this->assertCount(1, $services);
        $this->assertSame('mod_foo', (string) $services[0]['module']);

        foreach ($manifest->xpath('/extension/files/folder[.!="services"]') as $folder) {
            $this->assertSame('', (string) $folder['module'], 'Only the services folder names the module');
        }
    }

    public function testLegacyEntryFileStillNamesTheModuleElement(): void
    {
        $this->createModule('mod_foo', ['mod_foo.php', 'helper.php'], ['tmpl']);

        $manifest = $this->buildManifest('mod_foo');
        $entry    = $manifest->xpath('/extension/files/file[.="mod_foo.php"]');

        $this->assertCount(1, $entry);
        $this->assertSame('mod_foo', (string) $entry[0]['module']);
    }
}
