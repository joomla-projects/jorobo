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

class ComponentNameCaseTest extends TestCase
{
    use TestTasksTrait;
    use Tasks;

    private string $tmpDir;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->tmpDir = sys_get_temp_dir() . '/jorobo-component-' . uniqid('', true);
        $adminDir     = $this->tmpDir . '/src/administrator/components/com_MyComp';
        mkdir($adminDir, 0777, true);
        mkdir($this->tmpDir . '/src/components/com_MyComp', 0777, true);

        file_put_contents($this->tmpDir . '/jorobo.ini', "extension = mycomp\nversion = 1.0.0\nsource = src\ntarget = package\n");
        file_put_contents($adminDir . '/mycomp.php', '<?php');
        file_put_contents($this->tmpDir . '/src/components/com_MyComp/mycomp.php', '<?php');
        file_put_contents($adminDir . '/MyComp.xml', <<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <extension type="component" method="upgrade">
                <name>com_mycomp</name>
                <version>##VERSION##</version>
                <files folder="components/com_MyComp">##FRONTEND_COMPONENT_FILES##</files>
                <administration>
                    <files folder="administrator/components/com_MyComp">##BACKEND_COMPONENT_FILES##</files>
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

    public function testMixedCaseComponentNameIsKept()
    {
        $result = $this->buildComponent('MyComp', ['base' => $this->tmpDir])->run();
        $this->assertTrue($result->wasSuccessful(), $result->getMessage());

        $buildFolder = $this->tmpDir . '/dist/mycomp-1.0.0';

        // scandir() returns the real case of the names, also on case-insensitive file systems
        $this->assertContains('com_MyComp', scandir($buildFolder . '/administrator/components'));
        $this->assertContains('com_MyComp', scandir($buildFolder . '/components'));
        $this->assertContains('MyComp.xml', scandir($buildFolder));

        $manifest = file_get_contents($buildFolder . '/MyComp.xml');

        $this->assertStringContainsString('<version>1.0.0</version>', $manifest);
        $this->assertStringContainsString('<file>mycomp.php</file>', $manifest);
    }
}
