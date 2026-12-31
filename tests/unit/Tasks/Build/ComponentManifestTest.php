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

class ComponentManifestTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-component-' . uniqid('', true);
        $adminDir     = $this->tmpDir . '/src/administrator/components/com_foo';
        mkdir($adminDir, 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = package\n");
        file_put_contents($adminDir . '/foo.php', '<?php');
        file_put_contents($adminDir . '/foo.xml', <<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <extension type="component" method="upgrade">
                <name>com_foo</name>
                <version>##VERSION##</version>
                <media folder="media/com_foo" destination="com_foo">##MEDIA_FILES##</media>
                <files folder="components/com_foo">##FRONTEND_COMPONENT_FILES##</files>
                <languages folder="language">##FRONTEND_LANGUAGE_FILES##</languages>
                <api>
                    <files folder="api/components/com_foo">##API_COMPONENT_FILES##</files>
                </api>
                <administration>
                    <files folder="administrator/components/com_foo">##BACKEND_COMPONENT_FILES##</files>
                    <languages folder="administrator/language">##BACKEND_LANGUAGE_FILES##</languages>
                </administration>
            </extension>
            XML);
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

    public function testPlaceholdersOfMissingPartsAreRemoved()
    {
        $result = $this->buildComponent('foo', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $manifest = file_get_contents($this->tmpDir . '/dist/foo-1.0.0/foo.xml');

        $this->assertStringNotContainsString('##', $manifest);
        $this->assertStringContainsString('<file>foo.php</file>', $manifest);
    }
}
