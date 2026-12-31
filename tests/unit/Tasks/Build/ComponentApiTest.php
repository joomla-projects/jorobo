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
 * The API part of a component is copied and listed in the <api> section of the manifest
 */
class ComponentApiTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-api-' . uniqid('', true);

        $this->writeFile('jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = zip\n");
        $this->writeFile('src/administrator/components/com_foo/foo.xml', <<<XML
            <?xml version="1.0" encoding="utf-8"?>
            <extension type="component" method="upgrade">
                <name>com_foo</name>
                <version>##VERSION##</version>
                <administration>
                    <files folder="administrator/components/com_foo">
                        ##BACKEND_COMPONENT_FILES##
                    </files>
                </administration>
                <api>
                    <files folder="api/components/com_foo">
                        ##API_COMPONENT_FILES##
                    </files>
                </api>
            </extension>
            XML);
        $this->writeFile('src/administrator/components/com_foo/services/provider.php', '<?php');
        $this->writeFile('src/api/components/com_foo/src/Controller/FooController.php', '<?php');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        $this->resetJConfig();
    }

    public function testApiFilesAreCopiedAndListedInTheApiSection()
    {
        $result = $this->buildComponent('foo', ['base' => $this->tmpDir])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $build = $this->tmpDir . '/dist/foo-1.0.0';

        $this->assertFileExists($build . '/api/components/com_foo/src/Controller/FooController.php');

        $xml = simplexml_load_file($build . '/foo.xml');

        $this->assertNotFalse($xml);
        $this->assertSame(['src'], array_map('strval', $xml->xpath('/extension/api/files/folder')));
        $this->assertSame('1.0.0', (string) $xml->version);
        $this->assertStringNotContainsString('##', file_get_contents($build . '/foo.xml'));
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
