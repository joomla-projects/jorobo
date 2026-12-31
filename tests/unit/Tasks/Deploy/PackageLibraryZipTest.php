<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Package;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class PackageLibraryZipTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-deploy-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);
        mkdir($this->tmpDir . '/dist/zips', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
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

    private function createLibrary(string $name): void
    {
        $dir = $this->tmpDir . '/dist/current/libraries/' . $name;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/' . $name . '.xml', '<extension type="library"></extension>');
    }

    public static function libraryNames(): array
    {
        return [
            'plain name'              => ['foo', 'lib_foo.zip'],
            'name starting with lib'  => ['libravatar', 'lib_libravatar.zip'],
            'name starting with lib_' => ['lib_foo', 'lib_foo.zip'],
        ];
    }

    #[DataProvider('libraryNames')]
    public function testLibraryZipIsPrefixed(string $name, string $zip)
    {
        $this->createLibrary($name);

        (new Package(['base' => $this->tmpDir]))->createLibraryZips();

        $this->assertSame([$zip], array_values(array_diff(scandir($this->tmpDir . '/dist/zips'), ['.', '..'])));
    }
}
