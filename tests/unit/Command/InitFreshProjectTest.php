<?php

/**
 * @package    JoRobo
 *
 * @copyright  Copyright (C) 2005 - 2026 Open Source Matters, Inc. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Jorobo\Tests\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs `jorobo init` on an empty project and checks that PHPUnit and PHPStan work with the files it creates.
 *
 * The command runs in a subprocess (it relies on the JPATH_ROOT constant) with a fake `composer`
 * first in the PATH, so nothing is downloaded. The project uses JoRobo's own vendor folder instead.
 */
class InitFreshProjectTest extends TestCase
{
    private string $tmpDir;

    private string $projectDir;

    private string $root;

    protected function setUp(): void
    {
        $this->root       = dirname(__DIR__, 3);
        $this->tmpDir     = sys_get_temp_dir() . '/jorobo-init-' . uniqid('', true);
        $this->projectDir = $this->tmpDir . '/project';
        $binDir           = $this->tmpDir . '/bin';

        mkdir($this->projectDir . '/vendor/phpstan', 0777, true);
        mkdir($binDir, 0777, true);
        file_put_contents($this->projectDir . '/composer.json', '{}');

        if (\DIRECTORY_SEPARATOR === '\\') {
            file_put_contents($binDir . '/composer.bat', "@echo off\r\nexit /b 0\r\n");
        } else {
            file_put_contents($binDir . '/composer', "#!/bin/sh\nexit 0\n");
            chmod($binDir . '/composer', 0755);
        }

        file_put_contents($this->tmpDir . '/run.php', '<?php
require ' . var_export($this->root . '/vendor/autoload.php', true) . ';
define("JPATH_ROOT", ' . var_export($this->projectDir, true) . ');
define("JOROBO_ROOT", ' . var_export($this->root, true) . ');
$application = new Symfony\Component\Console\Application();
$application->add(new Joomla\Jorobo\Command\InitCommand());
$application->run();
');

        // Prepend the fake composer to the PATH, using the variable name the OS uses (e.g. "Path" on Windows)
        $pathName = 'PATH';

        foreach (array_keys(getenv()) as $name) {
            if (strcasecmp($name, 'PATH') === 0) {
                $pathName = $name;
            }
        }

        $init = new Process(
            [PHP_BINARY, $this->tmpDir . '/run.php', 'init', '--no-interaction'],
            $this->projectDir,
            [$pathName => $binDir . PATH_SEPARATOR . getenv($pathName)]
        );
        $init->run();
        $this->assertSame(0, $init->getExitCode(), $init->getOutput() . $init->getErrorOutput());

        // What "composer require" would have installed: use JoRobo's dependencies
        file_put_contents(
            $this->projectDir . '/vendor/autoload.php',
            '<?php return require ' . var_export($this->root . '/vendor/autoload.php', true) . ';'
        );
        (new Filesystem())->mirror(
            $this->root . '/vendor/phpstan/phpstan-deprecation-rules',
            $this->projectDir . '/vendor/phpstan/phpstan-deprecation-rules'
        );

        file_put_contents($this->projectDir . '/src/Example.php', "<?php\n\nclass Example\n{\n}\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
    }

    private function runTool(string ...$command): Process
    {
        // Use our own temp folder, so the tools' caches don't interfere with other runs
        mkdir($this->tmpDir . '/tmp');

        $process = new Process(
            array_merge([PHP_BINARY, '-d', 'sys_temp_dir=' . $this->tmpDir . '/tmp'], $command),
            $this->projectDir
        );
        $process->run();

        return $process;
    }

    public function testInitCreatesTheTestBootstrap(): void
    {
        $phpunitXml = simplexml_load_file($this->projectDir . '/phpunit.xml.dist');

        $this->assertFileExists($this->projectDir . '/' . $phpunitXml['bootstrap']);
    }

    public function testPhpunitRunsInTheFreshProject(): void
    {
        file_put_contents(
            $this->projectDir . '/tests/unit/ExampleTest.php',
            "<?php\n\nclass ExampleTest extends PHPUnit\\Framework\\TestCase\n{\n    public function testExample(): void\n    {\n        \$this->assertTrue(true);\n    }\n}\n"
        );

        $process = $this->runTool($this->root . '/vendor/phpunit/phpunit/phpunit', '--no-progress');

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }

    public function testPhpstanRunsInTheFreshProject(): void
    {
        $process = $this->runTool($this->root . '/vendor/phpstan/phpstan/phpstan', 'analyse', '--no-progress');

        $this->assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());
    }
}
