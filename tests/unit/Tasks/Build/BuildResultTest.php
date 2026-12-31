<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Tasks\Build;

use Joomla\Jorobo\Tasks\Build;
use Joomla\Jorobo\Tasks\Build\Extension;
use Joomla\Jorobo\Tasks\JTask;
use PHPUnit\Framework\TestCase;
use Robo\Result;
use Robo\Task\BaseTask;
use Robo\Traits\TestTasksTrait;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A failing sub-build has to fail the whole build.
 */
class BuildResultTest extends TestCase
{
    use TestTasksTrait;

    private string $base;

    protected function setUp(): void
    {
        $this->initTestTasksTrait();
        $this->resetJConfig();

        $this->base = sys_get_temp_dir() . '/jorobo-build-result-' . uniqid('', true);

        mkdir($this->base . '/src/plugins/system/foo', 0777, true);
        mkdir($this->base . '/src/templates/bar', 0777, true);
        file_put_contents($this->base . '/jorobo.ini', "extension = foo\nversion = 1.0.0\nsource = src\ntarget = zip\n");
        file_put_contents($this->base . '/src/plugins/system/foo/foo.xml', '<extension type="plugin" group="system"><files>##FILES##</files></extension>');
        file_put_contents($this->base . '/src/templates/bar/templateDetails.xml', '<extension type="template"><files>##TEMPLATE_FILES##</files></extension>');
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

    public function testExtensionReturnsTheFailedSubBuild(): void
    {
        $result = $this->task(FailingPluginExtension::class, ['base' => $this->base])->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('Plugin build failed', $result->getMessage());

        // The build stops at the failed plugin, the template after it isn't built
        $this->assertDirectoryDoesNotExist($this->base . '/dist/foo-1.0.0/templates/bar');
    }

    public function testExtensionSucceedsWhenAllSubBuildsSucceed(): void
    {
        $result = $this->task(Extension::class, ['base' => $this->base])->run();

        $this->assertTrue($result->wasSuccessful(), $result->getMessage());
        $this->assertFileExists($this->base . '/dist/foo-1.0.0/templates/bar/templateDetails.xml');
    }

    public function testBuildStopsBeforeDeployingWhenTheExtensionBuildFails(): void
    {
        $result = $this->task(FailingExtensionBuild::class, ['base' => $this->base])->run();

        $this->assertFalse($result->wasSuccessful());
        $this->assertSame('Extension build failed', $result->getMessage());
        $this->assertFileDoesNotExist($this->base . '/dist/foo-1.0.0.zip');
    }
}

/**
 * Task that always fails
 */
class FailingTask extends BaseTask
{
    public function __construct(private string $message)
    {
    }

    public function run()
    {
        return Result::error($this, $this->message);
    }
}

/**
 * Extension build whose plugin build fails
 */
class FailingPluginExtension extends Extension
{
    protected function buildPlugin($type, $name, $params = [])
    {
        return new FailingTask('Plugin build failed');
    }
}

/**
 * Build whose extension build fails
 */
class FailingExtensionBuild extends Build
{
    protected function buildExtension($params = [])
    {
        return new FailingTask('Extension build failed');
    }
}
