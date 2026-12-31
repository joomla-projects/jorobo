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
 * The extension build replaces ##VERSION##, ##DATE## and ##YEAR## in code, layouts, forms, access.xml and asset files
 */
class ExtensionReplacementsTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private const CONTENT = 'version=##VERSION## date=##DATE## year=##YEAR##';

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-replace-' . uniqid('', true);

        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.2.3\nsource = src\ntarget = zip\n");
        $this->writeFile('src/administrator/components/com_foo/foo.xml', '<extension type="component"><version>##VERSION##</version></extension>');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testPlaceholdersAreReplacedInAllTextFiles()
    {
        $files = [
            'administrator/components/com_foo/access.xml',
            'administrator/components/com_foo/forms/foo.xml',
            'administrator/components/com_foo/tmpl/foo/default.php',
            'components/com_foo/layouts/foo.php',
            'media/com_foo/joomla.asset.json',
            'media/com_foo/js/foo.js',
        ];

        foreach ($files as $file) {
            $this->writeFile('src/' . $file, self::CONTENT);
        }

        $result = $this->buildExtension(['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $expected = 'version=1.2.3 date=' . date('Y-m-d') . ' year=' . date('Y');

        foreach ($files as $file) {
            $this->assertStringEqualsFile($this->tmpDir . '/dist/foo-1.2.3/' . $file, $expected, $file);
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
