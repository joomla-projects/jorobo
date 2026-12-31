<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Deploy;

use Joomla\Jorobo\Tasks\Deploy\Zip;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

class ZipTest extends TestCase
{
    use TestTasksTrait;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-zip-' . uniqid('', true);

        mkdir($this->tmpDir . '/src', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', implode("\n", [
            'extension = foo',
            'version = 1.0.0',
            'source = src',
            'target = zip',
        ]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    private function resetJConfig(): void
    {
        $prop = (new \ReflectionClass(JTask::class))->getProperty('jConfig');
        $prop->setValue(null, null);
    }

    public function testEmptyFoldersAreKept(): void
    {
        // A component build with its manifest in the root and an empty folder the manifest refers to
        $build = $this->tmpDir . '/dist/foo-1.0.0';

        mkdir($build . '/administrator/components/com_foo/sql/updates/mysql', 0777, true);
        file_put_contents($build . '/foo.xml', '<extension type="component"/>');
        file_put_contents($build . '/administrator/components/com_foo/foo.php', '<?php');

        $result = (new Zip(['base' => $this->tmpDir]))->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->tmpDir . '/dist/foo-1.0.0.zip'));

        $this->assertNotFalse($zip->locateName('foo.xml'));
        $this->assertNotFalse($zip->locateName('administrator/components/com_foo/foo.php'));
        $this->assertNotFalse($zip->locateName('administrator/components/com_foo/sql/updates/mysql/'));

        $zip->close();
    }
}
