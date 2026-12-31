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

class LanguageTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-language-' . uniqid('', true);
        mkdir($this->tmpDir . '/src', 0777, true);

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

    private function createLanguageFile(string $path): void
    {
        $file = $this->tmpDir . '/src/' . $path;

        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }

        file_put_contents($file, 'KEY="Value"');
    }

    public function testOnlyLanguageFoldersWithFilesOfTheExtensionAreCreated()
    {
        $this->createLanguageFile('administrator/language/en-GB/com_foo.ini');
        $this->createLanguageFile('administrator/language/en-GB/com_foo.sys.ini');
        $this->createLanguageFile('administrator/language/de-DE/com_foobar.ini');
        $this->createLanguageFile('language/en-GB/com_foobar.ini');

        $result = $this->buildLanguage('com_foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $buildFolder = $this->tmpDir . '/dist/foo-1.0.0';

        $this->assertFileExists($buildFolder . '/administrator/language/en-GB/com_foo.ini');
        $this->assertFileExists($buildFolder . '/administrator/language/en-GB/com_foo.sys.ini');
        $this->assertDirectoryDoesNotExist($buildFolder . '/administrator/language/de-DE');
        $this->assertDirectoryDoesNotExist($buildFolder . '/language');
    }
}
